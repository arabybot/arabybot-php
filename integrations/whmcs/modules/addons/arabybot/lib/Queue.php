<?php

namespace WHMCS\Module\Addon\Arabybot;

use Exception;
use WHMCS\Database\Capsule;

/**
 * Messages wait in a table and the WHMCS cron sends them, so an order, a payment or an admin page is never slowed
 * down or broken by WhatsApp. Each message has one reference, here and at ArabyBot: it can never go twice.
 */
class Queue
{
    /** After this a message is too old to be useful. */
    const HOURS = 36;

    const ATTEMPTS = 12;

    /** @var int seconds one cron run may spend sending */
    public static $seconds = 45;

    /** @return bool whether a message was added */
    public static function add($event, $subjectId, $occasion = '')
    {
        if ((int) $subjectId <= 0 || ! Store::rule($event)['enabled']) {
            return false;
        }
        $now       = date('Y-m-d H:i:s');
        $reference = $event . '-' . (int) $subjectId . ($occasion !== '' ? '-' . $occasion : '');
        if (Capsule::table(Store::MESSAGES)->where('reference', $reference)->exists()) {
            return false;
        }
        try {
            Capsule::table(Store::MESSAGES)->insert([
                'reference'  => $reference,
                'event'      => $event,
                'subject_id' => (int) $subjectId,
                'send_after' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Exception $e) {
            return false; // The same moment twice: the other one is in.
        }

        return true;
    }

    /** Domains that reach one of the days in the settings. A day the cron missed is caught by the next run. */
    public static function addExpiringDomains()
    {
        $days = Settings::domainDays();
        if ($days === [] || ! Store::rule('domain_expiring')['enabled']) {
            return;
        }
        $rows = Capsule::table('tbldomains')->where('status', 'Active')
            ->whereBetween('expirydate', [date('Y-m-d'), date('Y-m-d', strtotime('+' . $days[0] . ' days'))])
            ->get(['id', 'expirydate']);
        foreach ($rows as $row) {
            $left  = (int) round((strtotime($row->expirydate . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400);
            $stage = min(array_filter($days, function ($d) use ($left) {
                return $d >= $left;
            }));
            self::add('domain_expiring', $row->id, str_replace('-', '', $row->expirydate) . '-' . $stage);
        }
    }

    /** @return int messages sent */
    public static function run()
    {
        if (Settings::key() === '') {
            return 0;
        }
        $table = function () {
            return Capsule::table(Store::MESSAGES);
        };
        $now = date('Y-m-d H:i:s');
        // A run that died in the middle: sending it again is safe, the reference is the same.
        $table()->where('status', 'sending')->where('updated_at', '<', date('Y-m-d H:i:s', time() - 900))->update(['status' => 'waiting', 'updated_at' => $now]);
        $table()->where('status', 'waiting')->where('created_at', '<', date('Y-m-d H:i:s', time() - self::HOURS * 3600))
            ->update(['status' => 'skipped', 'note' => 'It waited too long to be useful.', 'updated_at' => $now]);

        list($from, $until) = Settings::hours();
        $open  = (int) date('G') >= $from && (int) date('G') < $until;
        $any   = array_keys(array_filter(Events::ALL, function ($e) {
            return $e['anytime'];
        }));
        $api   = new Api(Settings::key(), Settings::get('From'));
        $end   = microtime(true) + self::$seconds;
        $sent  = 0;
        $after = 0;
        while (microtime(true) < $end) {
            $next = $table()->where('status', 'waiting')->where('send_after', '<=', $now)->where('id', '>', $after);
            if (! $open) {
                $next->whereIn('event', $any);
            }
            $row = $next->orderBy('id')->first();
            if (! $row) {
                break;
            }
            $after = $row->id;
            // Another run may have taken it in the meantime.
            if (! $table()->where('id', $row->id)->where('status', 'waiting')->update(['status' => 'sending', 'updated_at' => date('Y-m-d H:i:s')])) {
                continue;
            }
            $result = self::send($api, $row);
            $stop   = $result['stop'];
            unset($result['stop']);
            $table()->where('id', $row->id)->update($result + ['updated_at' => date('Y-m-d H:i:s')]);
            $sent += $result['status'] === 'sent' ? 1 : 0;
            if ($stop) {
                break; // The key or the plan: the others would be refused the same way.
            }
        }

        return $sent;
    }

    private static function send(Api $api, $row)
    {
        $done = function ($status, $note = '', $more = []) {
            return $more + ['status' => $status, 'note' => self::cut($note), 'stop' => false];
        };
        try {
            $rule = Store::rule($row->event);
            if (! $rule['enabled']) {
                return $done('skipped', 'This message was turned off.');
            }
            $found = Values::of($row->event, $row->subject_id);
            if ($found['skip'] !== '') {
                return $done('skipped', $found['skip'], $found['client'] ? ['client_id' => $found['client']->id] : []);
            }
            $client = $found['client'];
            $who    = ['client_id' => $client->id];
            if (! self::agreed($client->id)) {
                return $done('skipped', 'The client has not agreed to WhatsApp messages.', $who);
            }
            $phone = Phone::of($client->phonenumber, $client->country);
            if ($phone === '') {
                return $done('failed', 'The client\'s phone number is not valid.', $who);
            }
            $template = self::template($rule, $client->language);
            if ($template === null) {
                return $done('failed', 'No template is chosen for this message.', $who);
            }
            $variables = array_map(function ($field) use ($found) {
                $value = isset($found['values'][$field]) ? $found['values'][$field] : '';

                return $value !== '' ? $value : '-';
            }, $rule['fields']);
            $answer = $api->send($phone, $template[0], $template[1], $variables, self::install() . $row->reference);

            return $done('sent', '', $who + ['api_id' => isset($answer['id']) ? (string) $answer['id'] : '', 'attempts' => $row->attempts + 1]);
        } catch (ApiException $e) {
            $tries = ['attempts' => $row->attempts + 1];
            if ($e->kind === ApiException::UNCERTAIN) {
                return $done('unknown', $e->getMessage(), $tries);
            }
            if ($e->kind === ApiException::REFUSED || $row->attempts + 1 >= self::ATTEMPTS) {
                return $done('failed', $e->getMessage(), $tries);
            }
            // 5, 10, 20, 40 minutes, then every hour.
            $wait = min(3600, 300 * pow(2, min(6, $row->attempts)));

            return ['stop' => $e->kind === ApiException::ACCOUNT] + $done('waiting', $e->getMessage(), $tries + ['send_after' => date('Y-m-d H:i:s', time() + $wait)]);
        } catch (Exception $e) {
            return $done('failed', $e->getMessage(), ['attempts' => $row->attempts + 1]);
        }
    }

    /** @return string[]|null the template's name and language for this client */
    public static function template(array $rule, $language)
    {
        $arabic = stripos((string) ($language ?: Settings::system('Language')), 'arabic') !== false;
        $chosen = $arabic ? ($rule['ar'] ?: $rule['en']) : ($rule['en'] ?: $rule['ar']);
        $parts  = explode('|', $chosen, 2);

        return $chosen !== '' && count($parts) === 2 ? $parts : null;
    }

    private static function agreed($clientId)
    {
        $field = Settings::get('ConsentField');
        if ($field === '') {
            return true;
        }
        $id = Capsule::table('tblcustomfields')->where('type', 'client')->where(function ($q) use ($field) {
            $q->where('fieldname', $field)->orWhere('fieldname', 'like', addcslashes($field, '%_\\') . '|%');
        })->value('id');
        $value = $id ? Capsule::table('tblcustomfieldsvalues')->where('fieldid', $id)->where('relid', $clientId)->value('value') : '';

        return in_array(strtolower(trim((string) $value)), ['on', 'yes', '1', 'نعم'], true);
    }

    /** Two WHMCS installations on one ArabyBot account must not share references. */
    public static function install()
    {
        return 'whmcs-' . substr(sha1(Settings::system('SystemURL')), 0, 8) . '-';
    }

    private static function cut($text)
    {
        return function_exists('mb_substr') ? mb_substr((string) $text, 0, 240, 'UTF-8') : substr((string) $text, 0, 240);
    }
}
