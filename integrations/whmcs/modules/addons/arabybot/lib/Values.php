<?php

namespace WHMCS\Module\Addon\Arabybot;

use WHMCS\Database\Capsule;

/** Reads what a message says from WHMCS at the moment it goes, so it is never out of date. */
class Values
{
    /**
     * @return array{client: object|null, values: array<string, string>, skip: string} skip: why the message should not go any more
     */
    public static function of($event, $subjectId)
    {
        $about = Events::ALL[$event]['about'];
        $data  = self::$about($event, (int) $subjectId);
        if ($data === null) {
            return ['client' => null, 'values' => [], 'skip' => 'It is no longer in WHMCS.'];
        }
        $client = Capsule::table('tblclients')->where('id', $data['client_id'])->first();
        if (! $client) {
            return ['client' => null, 'values' => [], 'skip' => 'The client is no longer in WHMCS.'];
        }
        $skip = $data['skip'];
        if ($skip === '' && $client->status === 'Closed') {
            $skip = 'The client\'s account is closed.';
        }
        $first  = self::text($client->firstname);
        $full   = trim($first . ' ' . self::text($client->lastname));
        $values = $data['values'] + [
            'first_name'  => $first !== '' ? $first : $full,
            'full_name'   => $full,
            'company'     => self::text(Settings::system('CompanyName')),
            'client_area' => Settings::url('clientarea.php'),
        ];

        return ['client' => $client, 'values' => $values, 'skip' => $skip];
    }

    private static function invoice($event, $id)
    {
        $row = Capsule::table('tblinvoices')->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $skip = '';
        if ($event === 'invoice_paid') {
            $skip = $row->status === 'Paid' ? '' : 'The invoice is not paid.';
        } elseif ($row->status !== 'Unpaid') {
            $skip = 'The invoice is ' . strtolower($row->status) . ' now.';
        }
        if ($skip === '' && (float) $row->subtotal <= 0) {
            $skip = 'The invoice is for nothing.';
        }
        $currency = Capsule::table('tblcurrencies')
            ->join('tblclients', 'tblclients.currency', '=', 'tblcurrencies.id')
            ->where('tblclients.id', $row->userid)->value('tblcurrencies.code');

        return ['client_id' => $row->userid, 'skip' => $skip, 'values' => [
            'invoice_number' => (string) ($row->invoicenum !== null && $row->invoicenum !== '' ? $row->invoicenum : $row->id),
            // total is what is left after credit: a paid invoice says what it was for.
            'invoice_total'  => trim(number_format((float) $row->total + ($event === 'invoice_paid' ? (float) $row->credit : 0), 2) . ' ' . $currency),
            'invoice_due'    => self::day($row->duedate),
            'invoice_link'   => Settings::url('viewinvoice.php?id=' . $row->id),
        ]];
    }

    private static function service($event, $id)
    {
        $row = Capsule::table('tblhosting')->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $wanted = $event === 'service_suspended' ? 'Suspended' : 'Active';
        $name   = self::text(Capsule::table('tblproducts')->where('id', $row->packageid)->value('name'));
        $domain = trim((string) $row->domain);

        return ['client_id' => $row->userid, 'skip' => $row->domainstatus === $wanted ? '' : 'The service is ' . strtolower($row->domainstatus) . ' now.', 'values' => [
            'service'        => $domain !== '' ? $name . ' (' . $domain . ')' : $name,
            'service_due'    => self::day($row->nextduedate),
            'suspend_reason' => self::text($row->suspendreason) ?: '-',
        ]];
    }

    private static function domain($event, $id)
    {
        $row = Capsule::table('tbldomains')->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $days = (int) round((strtotime($row->expirydate . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400);
        $skip = '';
        if ($event === 'domain_expiring' && ($row->status !== 'Active' || $days < 0)) {
            $skip = $days < 0 ? 'The domain\'s date has passed.' : 'The domain is ' . strtolower($row->status) . ' now.';
        }

        return ['client_id' => $row->userid, 'skip' => $skip, 'values' => [
            'domain'        => (string) $row->domain,
            'domain_expiry' => self::day($row->expirydate),
            'domain_days'   => (string) max(0, $days),
        ]];
    }

    private static function ticket($event, $id)
    {
        $row = Capsule::table('tbltickets')->where('id', $id)->first();
        if (! $row || (int) $row->userid === 0) {
            return null;
        }

        return ['client_id' => $row->userid, 'skip' => $row->status === 'Closed' ? 'The ticket is closed.' : '', 'values' => [
            'ticket_number'  => (string) $row->tid,
            'ticket_subject' => self::text($row->title),
            'client_area'    => Settings::url('viewticket.php?tid=' . rawurlencode($row->tid) . '&c=' . rawurlencode($row->c)),
        ]];
    }

    /** WHMCS keeps text with HTML entities, and WhatsApp takes no line breaks inside a value. */
    private static function text($value)
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8')));
    }

    private static function day($date)
    {
        return preg_match('/^([1-9]\d{3})-(\d\d)-(\d\d)/', (string) $date, $m) ? $m[3] . '/' . $m[2] . '/' . $m[1] : '-';
    }
}
