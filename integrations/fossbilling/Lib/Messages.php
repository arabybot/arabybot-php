<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

/**
 * Messages wait in a table and the FOSSBilling cron sends them, so an order, a payment or an admin page is never slowed
 * down or broken by WhatsApp. Each message has one reference, here and at ArabyBot: it can never go twice.
 */
class Messages
{
    public const string TABLE = 'mod_arabybot_message';

    /** After this a message is too old to be useful. */
    private const int HOURS = 36;

    private const int ATTEMPTS = 12;

    /** The log keeps this many days. */
    private const int KEEP = 180;

    /** Seconds one cron run may spend sending. */
    public static int $seconds = 45;

    private readonly Settings $settings;

    public function __construct(private readonly \Pimple\Container $di)
    {
        $this->settings = new Settings($di);
    }

    public function create(): void
    {
        $this->db()->executeStatement('
        CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
        `id` bigint(20) NOT NULL AUTO_INCREMENT,
        `reference` varchar(90) NOT NULL,
        `event` varchar(40) NOT NULL,
        `client_id` bigint(20) NOT NULL DEFAULT 0,
        `subject_id` bigint(20) NOT NULL,
        `status` varchar(12) NOT NULL DEFAULT \'waiting\',
        `attempts` int(11) NOT NULL DEFAULT 0,
        `send_after` datetime NOT NULL,
        `api_id` varchar(40) NOT NULL DEFAULT \'\',
        `note` varchar(250) NOT NULL DEFAULT \'\',
        `created_at` datetime NOT NULL,
        `updated_at` datetime NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `mod_arabybot_message_reference` (`reference`),
        KEY `mod_arabybot_message_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ');
    }

    public function drop(): void
    {
        $this->db()->executeStatement('DROP TABLE IF EXISTS `' . self::TABLE . '`');
    }

    /** @return bool whether a message was added */
    public function add(string $event, int $subjectId, string $occasion = ''): bool
    {
        if ($subjectId <= 0 || !$this->settings->rule($event)['enabled']) {
            return false;
        }
        $reference = $event . '-' . $subjectId . ($occasion !== '' ? '-' . $occasion : '');
        if ($this->db()->fetchOne('SELECT id FROM ' . self::TABLE . ' WHERE reference = ?', [$reference])) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $this->db()->insert(self::TABLE, ['reference' => $reference, 'event' => $event, 'subject_id' => $subjectId, 'send_after' => $now, 'created_at' => $now, 'updated_at' => $now]);

        return true;
    }

    /** Invoices and domains that reach one of the days in the settings. A day the cron missed is caught by the next run. */
    public function addDated(): void
    {
        $day = static fn (int $days): string => date('Y-m-d', strtotime(sprintf('%+d days', $days)));

        if (($days = $this->settings->days('before_days')) && $this->settings->rule('invoice_reminder')['enabled']) {
            // An invoice made today is told about by "new invoice".
            $rows = $this->db()->fetchAllAssociative('SELECT id, due_at FROM invoice WHERE status = \'unpaid\' AND approved = 1 AND due_at >= ? AND due_at < ? AND created_at < ?', [$day(0), $day(end($days) + 1), date('Y-m-d H:i:s', time() - 86400)]);
            foreach ($rows as $row) {
                $this->addStage('invoice_reminder', $row, 'due_at', self::next($days, Values::daysUntil($row['due_at'])));
            }
        }
        if (($days = $this->settings->days('after_days')) && $this->settings->rule('invoice_overdue')['enabled']) {
            // Two days more than the last one, for a cron that was off. Older invoices are left alone.
            $rows = $this->db()->fetchAllAssociative('SELECT id, due_at FROM invoice WHERE status = \'unpaid\' AND approved = 1 AND due_at >= ? AND due_at < ?', [$day(-end($days) - 2), $day(0)]);
            foreach ($rows as $row) {
                $this->addStage('invoice_overdue', $row, 'due_at', self::last($days, -Values::daysUntil($row['due_at'])));
            }
        }
        if (($days = $this->settings->days('domain_days')) && $this->settings->rule('domain_expiring')['enabled']) {
            $rows = $this->db()->fetchAllAssociative('SELECT o.id, d.expires_at FROM client_order o JOIN service_domain d ON d.id = o.service_id WHERE o.service_type = \'domain\' AND o.status = \'active\' AND d.expires_at >= ? AND d.expires_at < ?', [$day(0), $day(end($days) + 1)]);
            foreach ($rows as $row) {
                $this->addStage('domain_expiring', $row, 'expires_at', self::next($days, Values::daysUntil($row['expires_at'])));
            }
        }
    }

    private function addStage(string $event, array $row, string $date, ?int $stage): void
    {
        if ($stage !== null) {
            $this->add($event, (int) $row['id'], str_replace('-', '', substr((string) $row[$date], 0, 10)) . '-' . $stage);
        }
    }

    /** The day in the list that this many days left belongs to: with 3 and 1, two days left is the "3" message. */
    private static function next(array $days, int $left): ?int
    {
        foreach ($days as $day) {
            if ($day >= $left) {
                return $day;
            }
        }

        return null;
    }

    private static function last(array $days, int $passed): ?int
    {
        $found = null;
        foreach ($days as $day) {
            $found = $day <= $passed ? $day : $found;
        }

        return $found;
    }

    /** @return int messages sent */
    public function run(): int
    {
        if ($this->settings->get('api_key') === '') {
            return 0;
        }
        $db = $this->db();
        $ago = static fn (int $seconds): string => date('Y-m-d H:i:s', time() - $seconds);
        $now = $ago(0);
        // A run that died in the middle: sending it again is safe, the reference is the same.
        $db->executeStatement('UPDATE ' . self::TABLE . ' SET status = \'waiting\', updated_at = ? WHERE status = \'sending\' AND updated_at < ?', [$now, $ago(900)]);
        $db->executeStatement('UPDATE ' . self::TABLE . ' SET status = \'skipped\', note = \'It waited too long to be useful.\', updated_at = ? WHERE status = \'waiting\' AND created_at < ?', [$now, $ago(self::HOURS * 3600)]);
        $db->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE created_at < ?', [$ago(self::KEEP * 86400)]);

        [$from, $until] = $this->settings->hours();
        $open = (int) date('G') >= $from && (int) date('G') < $until;
        $any = array_keys(array_filter(Events::ALL, static fn (array $e): bool => $e['anytime']));
        $sql = 'SELECT * FROM ' . self::TABLE . ' WHERE status = \'waiting\' AND send_after <= ? AND id > ?'
            . ($open ? '' : ' AND event IN (\'' . implode('\', \'', $any) . '\')') . ' ORDER BY id LIMIT 1';
        $api = $this->settings->api();
        $end = microtime(true) + self::$seconds;
        $sent = $after = 0;
        while (microtime(true) < $end && ($row = $db->fetchAssociative($sql, [$now, $after]))) {
            $after = (int) $row['id'];
            // Another run may have taken it in the meantime.
            if (!$db->executeStatement('UPDATE ' . self::TABLE . ' SET status = \'sending\', updated_at = ? WHERE id = ? AND status = \'waiting\'', [date('Y-m-d H:i:s'), $after])) {
                continue;
            }
            [$result, $stop] = $this->send($api, $row);
            $db->update(self::TABLE, $result + ['updated_at' => date('Y-m-d H:i:s')], ['id' => $after]);
            $sent += $result['status'] === 'sent' ? 1 : 0;
            if ($stop) {
                break; // The key or the plan: the others would be refused the same way.
            }
        }

        return $sent;
    }

    /** @return array{0: array, 1: bool} what to write in the message's row, and whether to stop this run */
    private function send(Api $api, array $row): array
    {
        $done = static fn (string $status, string $note = '', array $more = []): array => [$more + ['status' => $status, 'note' => mb_substr($note, 0, 240)], false];
        $tries = ['attempts' => (int) $row['attempts'] + 1];

        try {
            $rule = $this->settings->rule($row['event']);
            if (!$rule['enabled']) {
                return $done('skipped', 'This message was turned off.');
            }
            ['client' => $client, 'values' => $values, 'skip' => $skip] = (new Values($this->di))->of($row['event'], (int) $row['subject_id']);
            $who = $client ? ['client_id' => (int) $client['id']] : [];
            if ($skip !== '') {
                return $done('skipped', $skip, $who);
            }
            $consent = $this->settings->get('consent_field');
            if (preg_match('/^custom_\d+$/', $consent) && !in_array(strtolower(trim((string) ($client[$consent] ?? ''))), ['1', 'on', 'yes', 'true', 'نعم'], true)) {
                return $done('skipped', 'The client has not agreed to WhatsApp messages.', $who);
            }
            $phone = Phone::of($client['phone_cc'], $client['phone']);
            if ($phone === '') {
                return $done('failed', 'The client\'s phone number is not valid.', $who);
            }
            $template = self::template($rule, str_starts_with((string) ($client['lang'] ?: \FOSSBilling\Config::getProperty('i18n.locale', 'en_US')), 'ar'));
            if ($template === null) {
                return $done('failed', 'No template is chosen for this message.', $who);
            }
            $variables = array_map(static fn (string $field): string => ($values[$field] ?? '') !== '' ? $values[$field] : '-', $rule['fields']);
            $answer = $api->send($phone, $template[0], $template[1], $variables, $this->install() . $row['reference']);

            return $done('sent', '', $who + $tries + ['api_id' => mb_substr((string) ($answer['id'] ?? ''), 0, 40)]);
        } catch (ApiException $e) {
            if ($e->kind === ApiException::UNCERTAIN) {
                return $done('unknown', $e->getMessage(), $tries);
            }
            if ($e->kind === ApiException::REFUSED || $tries['attempts'] >= self::ATTEMPTS) {
                return $done('failed', $e->getMessage(), $tries);
            }
            // 5, 10, 20, 40 minutes, then every hour.
            $wait = min(3600, 300 * 2 ** min(6, (int) $row['attempts']));
            [$result] = $done('waiting', $e->getMessage(), $tries + ['send_after' => date('Y-m-d H:i:s', time() + $wait)]);

            return [$result, $e->kind === ApiException::ACCOUNT];
        } catch (\Throwable $e) {
            return $done('failed', $e->getMessage(), $tries);
        }
    }

    /** @return array{0: string, 1: string}|null the template's name and language for this client */
    public static function template(array $rule, bool $arabic): ?array
    {
        $chosen = $arabic ? ($rule['ar'] ?: $rule['en']) : ($rule['en'] ?: $rule['ar']);
        $parts = explode('|', $chosen, 2);

        return $chosen !== '' && count($parts) === 2 ? $parts : null;
    }

    /** Two FOSSBilling installations on one ArabyBot account must not share references. */
    public function install(): string
    {
        return 'fossbilling-' . substr(sha1($this->di['url']->link('')), 0, 8) . '-';
    }

    public function latest(int $count): array
    {
        return $this->db()->fetchAllAssociative('SELECT created_at, event, subject_id, client_id, status, note FROM ' . self::TABLE . ' ORDER BY id DESC LIMIT ' . $count);
    }

    private function db(): object
    {
        return $this->di['em']->getConnection();
    }
}
