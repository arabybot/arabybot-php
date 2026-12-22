<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

/** Reads what a message says from FOSSBilling at the moment it goes, so it is never out of date. */
class Values
{
    public function __construct(private readonly \Pimple\Container $di)
    {
    }

    /** @return array{client: array|null, values: array<string, string>, skip: string} skip: why the message should not go any more */
    public function of(string $event, int $subjectId): array
    {
        $data = match (Events::ALL[$event]['about']) {
            'invoice' => $this->invoice($event, $subjectId),
            'order' => $this->order($event, $subjectId),
            'domain' => $this->domain($subjectId),
            'ticket' => $this->ticket($subjectId),
        };
        if ($data === null) {
            return ['client' => null, 'values' => [], 'skip' => 'It is no longer in FOSSBilling.'];
        }
        $client = $this->row('SELECT * FROM client WHERE id = ?', $data['client_id']);
        if ($client === null) {
            return ['client' => null, 'values' => [], 'skip' => 'The client is no longer in FOSSBilling.'];
        }
        $skip = $data['skip'];
        if ($skip === '' && $client['status'] !== 'active') {
            $skip = 'The client\'s account is ' . $client['status'] . '.';
        }
        $first = self::text($client['first_name']);
        $full = trim($first . ' ' . self::text($client['last_name']));

        return ['client' => $client, 'skip' => $skip, 'values' => $data['values'] + [
            'first_name' => $first !== '' ? $first : $full,
            'full_name' => $full,
            'company' => self::text($this->di['mod_service']('system')->getCompany()['name'] ?? ''),
            'client_area' => $this->link('dashboard'),
        ]];
    }

    private function invoice(string $event, int $id): ?array
    {
        $model = $this->di['db']->load('Invoice', $id);
        if (!$model || !$model->id) {
            return null;
        }
        // FOSSBilling's own array: the number as the client sees it, the tax, and a link that still works.
        $invoice = $this->di['mod_service']('invoice')->toApiArray($model, true, null);
        $wanted = $event === 'invoice_paid' ? 'paid' : 'unpaid';
        $skip = $invoice['status'] === $wanted ? '' : 'The invoice is ' . $invoice['status'] . ' now.';
        if ($skip === '' && (float) $invoice['total'] <= 0) {
            $skip = 'The invoice is for nothing.';
        }

        return ['client_id' => (int) $invoice['client_id'], 'skip' => $skip, 'values' => [
            'invoice_number' => (string) $invoice['serie_nr'],
            'invoice_total' => trim(number_format((float) $invoice['total'], 2) . ' ' . $invoice['currency']),
            'invoice_due' => self::day($invoice['due_at']),
            'invoice_link' => $this->link('invoice/' . $invoice['hash']),
        ]];
    }

    private function order(string $event, int $id): ?array
    {
        $order = $this->row('SELECT * FROM client_order WHERE id = ?', $id);
        if ($order === null) {
            return null;
        }
        $wanted = $event === 'service_suspended' ? 'suspended' : 'active';
        $name = self::text($order['title']);
        $site = $order['service_type'] === 'hosting' && $order['service_id'] ? $this->row('SELECT sld, tld FROM service_hosting WHERE id = ?', (int) $order['service_id']) : null;
        $domain = $site ? $site['sld'] . $site['tld'] : '';

        return ['client_id' => (int) $order['client_id'], 'skip' => $order['status'] === $wanted ? '' : 'The service is ' . $order['status'] . ' now.', 'values' => [
            'service' => $domain !== '' && !str_contains($name, $domain) ? $name . ' (' . $domain . ')' : $name,
            'service_due' => self::day($order['expires_at']),
            'service_link' => $this->link('order/service/manage/' . $order['id']),
            'suspend_reason' => self::text($order['reason']) ?: '-',
            // A suspended service is brought back from the list of invoices.
            'client_area' => $this->link($event === 'service_suspended' ? 'invoice' : 'dashboard'),
        ]];
    }

    /** @param int $orderId the domain's order: it says whether the domain is still a running service here */
    private function domain(int $orderId): ?array
    {
        $row = $this->row('SELECT o.id, o.client_id, o.status, d.sld, d.tld, d.expires_at FROM client_order o JOIN service_domain d ON d.id = o.service_id WHERE o.id = ? AND o.service_type = \'domain\'', $orderId);
        if ($row === null) {
            return null;
        }
        $days = self::daysUntil((string) $row['expires_at']);
        $skip = match (true) {
            $row['status'] !== 'active' => 'The domain is ' . $row['status'] . ' now.',
            $days < 0 => 'The domain\'s date has passed.',
            default => '',
        };

        return ['client_id' => (int) $row['client_id'], 'skip' => $skip, 'values' => [
            'domain' => $row['sld'] . $row['tld'],
            'domain_expiry' => self::day($row['expires_at']),
            'domain_days' => (string) max(0, $days),
            'service_link' => $this->link('order/service/manage/' . $row['id']),
        ]];
    }

    private function ticket(int $id): ?array
    {
        $row = $this->row('SELECT id, client_id, subject, status FROM support_ticket WHERE id = ?', $id);
        if ($row === null || !$row['client_id']) {
            return null;
        }

        return ['client_id' => (int) $row['client_id'], 'skip' => $row['status'] === 'closed' ? 'The ticket is closed.' : '', 'values' => [
            'ticket_number' => (string) $row['id'],
            'ticket_subject' => self::text($row['subject']),
            'ticket_link' => $this->link('support/ticket/' . $row['id']),
        ]];
    }

    /** Whole days from today to a date: 0 today, -1 yesterday. */
    public static function daysUntil(string $date): int
    {
        return (int) round((strtotime(substr($date, 0, 10) . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400);
    }

    private function row(string $sql, int $id): ?array
    {
        return $this->di['em']->getConnection()->fetchAssociative($sql, [$id]) ?: null;
    }

    private function link(string $path): string
    {
        return $this->di['url']->link($path);
    }

    /** WhatsApp takes no line breaks inside a value. */
    private static function text(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8')));
    }

    private static function day(mixed $date): string
    {
        return preg_match('/^([1-9]\d{3})-(\d\d)-(\d\d)/', (string) $date, $m) ? $m[3] . '/' . $m[2] . '/' . $m[1] : '-';
    }
}
