<?php

/**
 * Runs the module against a real database with WHMCS's own table names and a pretend ArabyBot.
 *
 *   php tests/run.php <path to a vendor/autoload.php that has illuminate/database>
 */
namespace WHMCS\Database {
    require $argv[1];
    class Capsule extends \Illuminate\Database\Capsule\Manager {}
}

namespace {
    use WHMCS\Database\Capsule;
    use WHMCS\Module\Addon\Arabybot\AdminPage;
    use WHMCS\Module\Addon\Arabybot\Api;
    use WHMCS\Module\Addon\Arabybot\Phone;
    use WHMCS\Module\Addon\Arabybot\Queue;
    use WHMCS\Module\Addon\Arabybot\Settings;
    use WHMCS\Module\Addon\Arabybot\Store;

    error_reporting(E_ALL);
    set_error_handler(function ($no, $text, $file, $line) {
        throw new ErrorException($text, 0, $no, $file, $line);
    });
    date_default_timezone_set('Africa/Cairo');
    define('WHMCS', true);
    define('ROOTDIR', sys_get_temp_dir() . '/whmcs-root-' . getmypid());
    mkdir(ROOTDIR . '/resources/country', 0700, true);
    file_put_contents(ROOTDIR . '/resources/country/dist.countries.json', '{"EG":{"name":"Egypt","callingCode":"20"},"SA":{"name":"Saudi Arabia","callingCode":"966"},"IT":{"name":"Italy","callingCode":"39"}}');

    $db = new Capsule();
    $db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $db->setAsGlobal();
    $s = Capsule::schema();
    $tables = [
        'tbladdonmodules' => ['module', 'setting', 'value'], 'tblconfiguration' => ['setting', 'value'],
        'tblclients' => ['id', 'firstname', 'lastname', 'phonenumber', 'country', 'language', 'currency', 'status'], 'tblcurrencies' => ['id', 'code'],
        'tblinvoices' => ['id', 'userid', 'invoicenum', 'subtotal', 'credit', 'total', 'duedate', 'status'],
        'tblhosting' => ['id', 'userid', 'packageid', 'domain', 'domainstatus', 'nextduedate', 'suspendreason'], 'tblproducts' => ['id', 'name'],
        'tbldomains' => ['id', 'userid', 'domain', 'expirydate', 'status'], 'tbltickets' => ['id', 'tid', 'c', 'userid', 'title', 'status'],
        'tblcustomfields' => ['id', 'type', 'fieldname'], 'tblcustomfieldsvalues' => ['fieldid', 'relid', 'value'],
    ];
    foreach ($tables as $name => $columns) {
        $s->create($name, function ($t) use ($columns) {
            foreach ($columns as $c) {
                $t->string($c)->nullable();
            }
        });
    }

    $hooks = [];
    function add_hook($name, $priority, $work)
    {
        global $hooks;
        $hooks[$name][] = $work;
    }
    function fire($name, array $vars = [])
    {
        global $hooks;
        foreach ($hooks[$name] as $work) {
            $work($vars);
        }
    }
    $activity = [];
    function logActivity($text)
    {
        global $activity;
        $activity[] = $text;
    }

    require __DIR__ . '/../modules/addons/arabybot/arabybot.php';
    require __DIR__ . '/../modules/addons/arabybot/hooks.php';

    // ---- a pretend ArabyBot: keeps references like the real one
    $sent    = [];
    $answer  = null;
    $calls   = 0;
    $catalog = [];
    Api::$transport = function ($method, $path, $body, $key) use (&$sent, &$answer, &$calls, &$catalog) {
        $calls++;
        if ($key !== 'abk_test') {
            return [401, json_encode(['success' => false, 'error_code' => 'INVALID_KEY', 'message_en' => 'The API key is wrong or was revoked.'])];
        }
        if ($path === '/me') {
            return [200, json_encode(['success' => true, 'key' => 'whmcs', 'numbers' => [['number' => '201000000000', 'name' => 'Example <b>Host</b>', 'default' => true]]])];
        }
        if (strpos($path, '/templates') === 0) {
            return [200, json_encode(['success' => true, 'templates' => $catalog])];
        }
        if ($answer) {
            return $answer;
        }
        if (isset($sent[$body['reference']])) {
            return [200, json_encode(['success' => true, 'duplicate' => true, 'id' => 1, 'status' => 'accepted'])];
        }
        $sent[$body['reference']] = $body;

        return [200, json_encode(['success' => true, 'id' => 9000 + count($sent), 'status' => 'accepted'])];
    };

    $checks = 0;
    function same($want, $got, $what)
    {
        global $checks;
        $checks++;
        if ($want !== $got) {
            fwrite(STDERR, "FAILED: $what\n  want " . var_export($want, true) . "\n  got  " . var_export($got, true) . "\n");
            exit(1);
        }
    }
    function has($part, $text, $what)
    {
        same(true, strpos($text, $part) !== false, $what . ' (looked for: ' . $part . ')');
    }
    function setting($name, $value)
    {
        Capsule::table('tbladdonmodules')->where('module', 'arabybot')->where('setting', $name)->delete();
        Capsule::table('tbladdonmodules')->insert(['module' => 'arabybot', 'setting' => $name, 'value' => $value]);
        Settings::forget();
    }
    function newest()
    {
        return Capsule::table(Store::MESSAGES)->orderBy('id', 'desc')->first();
    }
    function due()
    {
        Capsule::table(Store::MESSAGES)->update(['send_after' => '2020-01-01 00:00:00']);
    }

    // ---- WHMCS as a client would have it
    foreach (['SystemURL' => 'https://billing.example.com/', 'CompanyName' => 'Nile &amp; Co', 'Language' => 'english'] as $k => $v) {
        Capsule::table('tblconfiguration')->insert(['setting' => $k, 'value' => $v]);
    }
    setting('ApiKey', 'abk_test');
    setting('Hours', '0-24');
    setting('DomainDays', '30, 7, 1');
    Capsule::table('tblcurrencies')->insert(['id' => 1, 'code' => 'EGP']);
    Capsule::table('tblclients')->insert(['id' => 5, 'firstname' => 'Omar', 'lastname' => 'O&#039;Neil', 'phonenumber' => '+20.1001234567', 'country' => 'EG', 'language' => 'arabic', 'currency' => 1, 'status' => 'Active']);
    Capsule::table('tblclients')->insert(['id' => 6, 'firstname' => 'Sara', 'lastname' => 'Ali', 'phonenumber' => '0512345678', 'country' => 'SA', 'language' => '', 'currency' => 1, 'status' => 'Active']);
    Capsule::table('tblinvoices')->insert(['id' => 11, 'userid' => 5, 'invoicenum' => '', 'subtotal' => '1200.00', 'credit' => '0.00', 'total' => '1200.00', 'duedate' => '2027-01-05', 'status' => 'Unpaid']);
    Capsule::table('tblinvoices')->insert(['id' => 12, 'userid' => 6, 'invoicenum' => 'INV-12', 'subtotal' => '300.00', 'credit' => '100.00', 'total' => '200.00', 'duedate' => '2027-01-05', 'status' => 'Unpaid']);
    Capsule::table('tblproducts')->insert(['id' => 1, 'name' => 'Business']);
    Capsule::table('tblhosting')->insert(['id' => 21, 'userid' => 5, 'packageid' => 1, 'domain' => 'omar.com', 'domainstatus' => 'Active', 'nextduedate' => '2027-12-22', 'suspendreason' => '']);
    foreach ([31 => 20, 32 => 7, 33 => 45, 34 => 0] as $id => $days) {
        Capsule::table('tbldomains')->insert(['id' => $id, 'userid' => 5, 'domain' => "d$id.com", 'expirydate' => date('Y-m-d', strtotime("+$days days")), 'status' => 'Active']);
    }
    Capsule::table('tbltickets')->insert(['id' => 41, 'tid' => 'ABC-1', 'c' => 'x y', 'userid' => 5, 'title' => "Email\nsetup", 'status' => 'Answered']);

    // ---- install
    same('success', arabybot_activate()['status'], 'activate');
    same('success', arabybot_activate()['status'], 'activate twice');

    // ---- nothing goes until a message is turned on
    fire('InvoiceCreated', ['invoiceid' => 11]);
    same(null, newest(), 'off by default');

    foreach (array_keys(\WHMCS\Module\Addon\Arabybot\Events::ALL) as $event) {
        Store::saveRule($event, ['enabled' => true, 'ar' => 'whmcs_' . $event . '|ar', 'en' => 'whmcs_' . $event . '|en', 'fields' => \WHMCS\Module\Addon\Arabybot\Events::ALL[$event]['fields']]);
    }

    // ---- a new invoice, to an Arabic client and to another
    fire('InvoiceCreated', ['invoiceid' => 11]);
    fire('InvoiceCreated', ['invoiceid' => 11]);
    fire('InvoiceCreated', ['invoiceid' => 12]);
    same([], $sent, 'a hook only queues');
    fire('AfterCronJob');
    same(2, count($sent), 'the cron sends each once');
    list($a, $b) = array_values($sent);
    same(['201001234567', 'whmcs_invoice_created', 'ar', ['Omar', '11', '1,200.00 EGP', '05/01/2027', 'https://billing.example.com/viewinvoice.php?id=11']], [$a['to'], $a['template'], $a['language'], $a['variables']], 'the Arabic message');
    same(['966512345678', 'en', 'INV-12', '200.00 EGP'], [$b['to'], $b['language'], $b['variables'][1], $b['variables'][2]], 'a local number and an own invoice number');
    fire('AfterCronJob');
    same(2, count($sent), 'a second cron sends nothing again');

    // ---- paid before the reminder goes: no reminder
    fire('InvoicePaymentReminder', ['invoiceid' => 12, 'type' => 'reminder']);
    Capsule::table('tblinvoices')->where('id', 12)->update(['status' => 'Paid']);
    fire('InvoicePaid', ['invoiceid' => 12]);
    fire('AfterCronJob');
    same('skipped', Capsule::table(Store::MESSAGES)->where('event', 'invoice_reminder')->value('status'), 'a paid invoice is not chased');
    same('300.00 EGP', array_values($sent)[2]['variables'][2], 'a paid invoice says what it was for, credit included');
    fire('InvoicePaymentReminder', ['invoiceid' => 11, 'type' => 'secondoverdue']);
    fire('AfterCronJob');
    same('whmcs_invoice_overdue', end($sent)['template'], 'an overdue notice');

    // ---- services
    fire('AfterModuleCreate', ['params' => ['serviceid' => 21]]);
    fire('AfterModuleSuspend', ['params' => ['serviceid' => 21]]);
    fire('AfterCronJob');
    same(['Omar', 'Business (omar.com)', '22/12/2027', 'https://billing.example.com/clientarea.php'], end($sent)['variables'], 'a service that started');
    same('skipped', newest()->status, 'a service running again is not called suspended');

    // ---- domains: 30 and 7 days, the last day, and one that is far
    $before = count($sent);
    fire('DailyCronJob');
    fire('DailyCronJob');
    fire('AfterCronJob');
    same($before + 3, count($sent), 'three domains are near their date');
    same(['d31.com' => '20', 'd32.com' => '7', 'd34.com' => '0'], array_column(array_column(array_slice($sent, $before), 'variables'), 3, 1), 'and the days left are true');
    fire('AfterRegistrarRegistration', ['params' => ['domainid' => 31]]);
    fire('AfterRegistrarRenewal', ['params' => ['domainid' => 31]]);
    fire('DomainTransferCompleted', ['domainId' => 32]);
    fire('TicketAdminReply', ['ticketid' => 41, 'replyid' => 7]);
    fire('AfterCronJob');
    same(['Omar', 'ABC-1', 'Email setup', 'https://billing.example.com/viewticket.php?tid=ABC-1&c=x%20y'], end($sent)['variables'], 'a ticket answer, on one line');

    // ---- hours: a payment goes at night, a reminder waits
    $hour = (int) date('G');
    setting('Hours', $hour >= 12 ? '1-2' : '20-21');
    Capsule::table('tblinvoices')->insert(['id' => 13, 'userid' => 5, 'invoicenum' => '', 'subtotal' => '10', 'credit' => '0', 'total' => '10', 'duedate' => '2027-01-05', 'status' => 'Unpaid']);
    fire('InvoiceCreated', ['invoiceid' => 13]);
    $before = count($sent);
    fire('TicketAdminReply', ['ticketid' => 41, 'replyid' => 8]);
    fire('AfterCronJob');
    same($before + 1, count($sent), 'only the answer goes outside the hours');
    setting('Hours', '0-24');
    fire('AfterCronJob');
    same($before + 2, count($sent), 'the invoice goes when the hours come');

    // ---- trouble
    $try = function ($id, $response) use (&$answer) {
        Capsule::table('tblinvoices')->insert(['id' => $id, 'userid' => 5, 'invoicenum' => '', 'subtotal' => '10', 'credit' => '0', 'total' => '10', 'duedate' => '2027-01-05', 'status' => 'Unpaid']);
        fire('InvoiceCreated', ['invoiceid' => $id]);
        $answer = $response;
        fire('AfterCronJob');
        $answer = null;

        return newest();
    };
    $row = $try(14, [0, '']);
    same(['waiting', 1], [$row->status, (int) $row->attempts], 'no connection: it waits');
    $before = count($sent);
    fire('AfterCronJob');
    same($before, count($sent), 'not before its time');
    due();
    fire('AfterCronJob');
    same(['sent', ''], [newest()->status, newest()->note], 'and goes later');
    same('failed', $try(15, [422, json_encode(['success' => false, 'error_code' => 'BAD_PHONE', 'message_en' => 'The recipient number is not valid'])])->status, 'a refusal is final');
    same('unknown', $try(16, [202, json_encode(['success' => false, 'error_code' => 'UNCERTAIN', 'message_en' => 'may have arrived'])])->status, 'an uncertain one is not sent again');
    due();
    fire('AfterCronJob');
    same('unknown', newest()->status, 'even later');
    fire('InvoiceCreated', ['invoiceid' => 14]);
    $calls = 0;
    Capsule::table('tblinvoices')->insert(['id' => 18, 'userid' => 5, 'invoicenum' => '', 'subtotal' => '10', 'credit' => '0', 'total' => '10', 'duedate' => '2027-01-05', 'status' => 'Unpaid']);
    fire('InvoiceCreated', ['invoiceid' => 18]);
    same('waiting', $try(17, [402, json_encode(['success' => false, 'error_code' => 'SUBSCRIPTION_EXPIRED', 'message_en' => 'The subscription has ended'])])->status, 'an account problem keeps the messages');
    same(1, $calls, 'and one refusal stops the run');
    Capsule::table(Store::MESSAGES)->where('status', 'waiting')->update(['created_at' => date('Y-m-d H:i:s', time() - 40 * 3600)]);
    due();
    $before = count($sent);
    fire('AfterCronJob');
    same([$before, 'skipped'], [count($sent), newest()->status], 'an old message is dropped');

    // ---- consent
    setting('ConsentField', 'WhatsApp');
    Capsule::table('tblcustomfields')->insert(['id' => 3, 'type' => 'client', 'fieldname' => 'WhatsApp']);
    same('skipped', $try(19, null)->status, 'no consent, no message');
    Capsule::table('tblcustomfieldsvalues')->insert(['fieldid' => 3, 'relid' => 5, 'value' => 'on']);
    same('sent', $try(20, null)->status, 'with consent it goes');
    setting('ConsentField', '');

    // ---- phones
    foreach ([['+20.01001234567', 'EG', '201001234567'], ['00201001234567', 'EG', '201001234567'], ['01001234567', 'EG', '201001234567'], ['201001234567', 'EG', '201001234567'],
        ['+39.0612345678', 'IT', '390612345678'], ['0612345678', 'IT', '390612345678'], ['12', 'EG', ''], ['', 'EG', ''], ['01001234567', 'ZZ', ''], ['call me', 'EG', '']] as $p) {
        same($p[2], Phone::of($p[0], $p[1]), 'phone ' . $p[0]);
    }

    // ---- the admin page
    foreach (['english', 'arabic'] as $language) {
        $_ADDONLANG = [];
        require __DIR__ . '/../modules/addons/arabybot/lang/' . $language . '.php';
        $words[$language] = $_ADDONLANG;
    }
    same(array_keys($words['english']), array_keys($words['arabic']), 'both languages have the same texts');
    $t = function ($name, $language, $count, $more = [], $status = 'APPROVED') {
        return ['name' => $name, 'language' => $language, 'category' => 'UTILITY', 'status' => $status, 'body' => '', 'example' => ['to' => '20X', 'template' => $name, 'language' => $language] + ($count ? ['variables' => array_fill(0, $count, 'V')] : []) + $more];
    };
    $catalog = [$t('whmcs_invoice_paid', 'ar', 3), $t('whmcs_invoice_paid', 'en_US', 3, [], 'PENDING'), $t('photo', 'ar', 1, ['header' => 'https://example.com/image.jpg']), $t('short', 'en', 1)];
    foreach ($words as $language => $list) {
        $html = (new AdminPage(['_lang' => $list, 'modulelink' => 'addonmodules.php?module=arabybot']))->show([]);
        has('Example &lt;b&gt;Host', $html, 'the number\'s name is escaped');
        same(false, strpos($html, 'photo ·'), 'a template with a picture is not offered');
        same(0, preg_match('/>(event|field|status|col|test|last|ready|needs)_[a-z_]+</', $html), 'every text exists in ' . $language);
        if (isset($argv[2])) {
            file_put_contents($argv[2] . '/' . $language . '.html', $html);
        }
    }
    Capsule::table(Store::RULES)->delete();
    $page = new AdminPage(['_lang' => $words['english']]);
    $html = $page->show([]);
    has('value="whmcs_invoice_paid|ar" selected', $html, 'the ready template is picked by its name');
    has('value="whmcs_invoice_paid|en_US" selected', $html, 'also with a country in its language');
    $html = $page->show(['arabybot_save' => '1', 'rule' => ['invoice_paid' => ['on' => '1', 'ar' => 'whmcs_invoice_paid|ar', 'en' => 'whmcs_invoice_paid|en_US', 'fields' => ['full_name', 'nonsense', 'invoice_total']],
        'invoice_created' => ['on' => '1', 'ar' => '', 'en' => 'made-up|en'], 'domain_renewed' => ['on' => '1', 'ar' => 'whmcs_invoice_paid|ar', 'en' => 'short|en']]]);
    same(['enabled' => true, 'ar' => 'whmcs_invoice_paid|ar', 'en' => 'whmcs_invoice_paid|en_US', 'fields' => ['full_name', 'invoice_number', 'invoice_total']], Store::rule('invoice_paid'), 'saved, with a made-up field put right');
    same(false, Store::rule('invoice_created')['enabled'], 'no template, not on');
    same(false, Store::rule('domain_renewed')['enabled'], 'two templates that differ, not on');
    has('choose a template first', $html, 'and it says so');
    has('alert-success', $page->show(['arabybot_test' => '1', 'event' => 'invoice_paid', 'side' => 'ar', 'phone' => '+20 100 123 4567']), 'a test goes');
    same(['201001234567', ['Sara Ali', '1042', '1,200.00 EGP']], [end($sent)['to'], end($sent)['variables']], 'with example values');
    setting('ApiKey', 'abk_wrong');
    has('wrong or was revoked', (new AdminPage(['_lang' => $words['english']]))->show([]), 'a wrong key says so');

    // ---- a fault stays inside, and removing the module leaves nothing
    same('success', arabybot_deactivate()['status'], 'deactivate');
    same(false, $s->hasTable(Store::MESSAGES), 'the tables are gone');
    fire('InvoicePaid', ['invoiceid' => 12]);
    same(1, count($activity), 'a hook never breaks WHMCS, and the fault is in its activity log');

    unlink(ROOTDIR . '/resources/country/dist.countries.json');
    rmdir(ROOTDIR . '/resources/country');
    rmdir(ROOTDIR . '/resources');
    rmdir(ROOTDIR);
    echo "$checks checks passed\n";
}
