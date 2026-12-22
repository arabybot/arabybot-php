<?php

/**
 * Runs the module on a real database with FOSSBilling's own table and column names and a pretend ArabyBot.
 *
 *   php tests/run.php
 */

declare(strict_types=1);

require __DIR__ . '/stubs.php';

use Box\Mod\Arabybot\Lib\Api;
use Box\Mod\Arabybot\Lib\Events;
use Box\Mod\Arabybot\Lib\Phone;
use Box\Mod\Arabybot\Service;

error_reporting(E_ALL);
set_error_handler(static function (int $no, string $text, string $file, int $line): never {
    throw new ErrorException($text, 0, $no, $file, $line);
});
date_default_timezone_set('Africa/Cairo');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Box\Mod\Arabybot\\')) {
        require dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, 17)) . '.php';
    }
});

$checks = 0;
function same(mixed $wanted, mixed $got, string $what): void
{
    global $checks;
    ++$checks;
    if ($wanted !== $got) {
        fwrite(STDERR, "FAILED: $what\n  wanted " . var_export($wanted, true) . "\n  got    " . var_export($got, true) . "\n");
        exit(1);
    }
}
function refuses(callable $work, string $part, string $what): void
{
    try {
        $work();
    } catch (\FOSSBilling\InformationException $e) {
        same(true, str_contains($e->getMessage(), $part), $what . ' (' . $e->getMessage() . ')');

        return;
    }
    same('an exception', 'none', $what);
}

// ---- a pretend FOSSBilling
$db = new TestConnection();
foreach ([
    'client' => 'id, first_name, last_name, phone_cc, phone, lang, status, custom_1',
    'client_order' => 'id, client_id, title, service_type, service_id, status, reason, expires_at',
    'service_domain' => 'id, sld, tld, expires_at',
    'service_hosting' => 'id, sld, tld',
    'support_ticket' => 'id, client_id, subject, status',
    'invoice' => 'id, client_id, status, approved, due_at, created_at, hash, currency, total',
    'extension_meta' => 'extension, meta_key',
] as $table => $columns) {
    $db->executeStatement('CREATE TABLE ' . $table . ' (' . $columns . ')');
}
$config = ['mod_client' => ['custom_fields' => ['custom_1' => ['active' => '1', 'title' => 'WhatsApp messages'], 'custom_2' => ['active' => '0', 'title' => 'Hidden']]]];
$errors = [];
$di = new \Pimple\Container();
$services = [
    'extension' => new TestDouble([
        'getConfig' => static function (string $ext) use (&$config): array {
            return ($config[$ext] ?? []) + ['ext' => $ext];
        },
        'setConfig' => static function (array $data) use (&$config): bool {
            $config[$data['ext']] = json_decode(json_encode($data), true);

            return true;
        },
    ]),
    'system' => new TestDouble(['getCompany' => static fn (): array => ['name' => 'Example  Hosting']]),
    'invoice' => new TestDouble(['toApiArray' => static fn (object $i): array => ['serie_nr' => 'FB' . sprintf('%05d', $i->id)] + (array) $i]),
];
$di['em'] = new TestDouble(['getConnection' => static fn (): TestConnection => $db]);
$di['db'] = new TestDouble(['load' => static function (string $type, int $id) use ($db): object {
    return (object) ($db->fetchAssociative('SELECT * FROM invoice WHERE id = ?', [$id]) ?: ['id' => null]);
}]);
$di['url'] = new TestDouble(['link' => static fn (string $path): string => 'https://example.com/' . $path, 'adminLink' => static fn (string $path): string => 'https://example.com/admin/' . $path]);
$di['cache'] = new TestDouble(['delete' => static fn (): bool => true]);
$di['request'] = new stdClass();
$di['logger'] = new TestDouble(['error' => static function (string $text) use (&$errors): void {
    $errors[] = $text;
}]);
$di['mod_service'] = static function (string $name) use (&$services, $di): object {
    if ($name === 'arabybot') {
        $service = new Service();
        $service->setDi($di);

        return $service;
    }

    return $services[strtolower($name)];
};
$service = $di['mod_service']('arabybot');
$service->install();
$fire = static function (string $event, array $params = []) use ($di): void {
    Service::$event(new Box_Event($di, $params));
};
$message = static fn (string $reference): array => $db->fetchAssociative('SELECT * FROM mod_arabybot_message WHERE reference LIKE ?', [$reference]) ?: [];
$count = static fn (): int => (int) $db->fetchOne('SELECT COUNT(*) FROM mod_arabybot_message');
$day = static fn (int $days): string => date('Y-m-d', strtotime(sprintf('%+d days', $days))) . ' 10:00:00';

// ---- a pretend ArabyBot: keeps references like the real one
$sent = [];
$answer = null;
$calls = 0;
$catalog = [];
$template = static fn (string $name, string $language, int $values, string $status = 'APPROVED', string $category = 'UTILITY', array $more = []): array => [
    'name' => $name, 'language' => $language, 'status' => $status, 'category' => $category,
    'example' => ['to' => '201000000000', 'template' => $name, 'language' => $language, 'variables' => array_fill(0, $values, 'x')] + $more,
];
Api::$transport = static function (string $method, string $path, ?array $body, string $key) use (&$sent, &$answer, &$calls, &$catalog): array {
    ++$calls;
    if ($key !== 'abk_test') {
        return [401, json_encode(['success' => false, 'error_code' => 'INVALID_KEY', 'message_en' => 'The API key is wrong or was revoked.'])];
    }
    if ($path === '/me') {
        return [200, json_encode(['success' => true, 'numbers' => [['number' => '201000000000', 'name' => 'Example <b>Host</b>']]])];
    }
    if (str_starts_with($path, '/templates')) {
        return [200, json_encode(['success' => true, 'templates' => $catalog])];
    }
    if ($answer !== null) {
        return $answer;
    }
    $again = isset($sent[$body['reference']]);
    $sent[$body['reference']] ??= $body;

    return [200, json_encode(['success' => true, 'id' => 'msg_' . count($sent), 'duplicate' => $again])];
};

// ---- phone numbers
foreach ([
    ['20', '01001234567', '201001234567'], ['20', '1001234567', '201001234567'], ['+20', '0100 123 4567', '201001234567'],
    ['20', '201001234567', '201001234567'], ['20', '+201001234567', '201001234567'], ['20', '00201001234567', '201001234567'],
    ['966', '0501234567', '966501234567'], ['39', '0612345678', '390612345678'], ['1', '5558352555', '15558352555'],
    ['', '01001234567', ''], [null, null, ''], ['20', 'call me', ''], ['20', '123', ''], ['', '+4915112345678', '4915112345678'],
] as [$code, $number, $wanted]) {
    same($wanted, Phone::of($code, $number), 'phone ' . $code . ' ' . $number);
}

// ---- the page before there is a key
$page = $service->page();
$show = $page->show();
same([false, '', []], [$show['connected'], $show['settings']['key_end'], $show['events']], 'nothing is connected yet');
same(0, $calls, 'and ArabyBot is not asked');
same(['custom_1' => 'WhatsApp messages'], $show['consent_fields'], 'only fields in use can hold the consent');

// ---- settings
$form = ['api_key' => ' abk_test ', 'from' => '', 'hours' => '0 - 24', 'before_days' => '3, 1', 'after_days' => '1,5', 'domain_days' => '30,7,1', 'consent_field' => '', 'ext' => 'mod_other', 'rules' => 'x', 'CSRFToken' => 'y'];
refuses(static fn () => $page->saveSettings(['api_key' => 'sk_live'] + $form), 'abk_', 'a key of something else is refused');
refuses(static fn () => $page->saveSettings(['hours' => '21-9'] + $form), '9-21', 'hours that end before they start are refused');
$page->saveSettings($form);
same(['ext', 'hours', 'from', 'before_days', 'after_days', 'domain_days', 'consent_field', 'api_key', 'rules'], array_keys($config['mod_arabybot']), 'only the module\'s own settings are kept');
$page->saveSettings(['api_key' => ''] + $form);
same('abk_test', $config['mod_arabybot']['api_key'], 'an empty key keeps the saved one');

// ---- templates and rules
$catalog = [
    $template('fossbilling_invoice_created', 'ar', 5), $template('fossbilling_invoice_created', 'en_US', 5), $template('paid', 'ar', 3), $template('paid', 'en', 2),
    $template('code', 'ar', 1, 'APPROVED', 'AUTHENTICATION'), $template('photo', 'ar', 1, 'APPROVED', 'UTILITY', ['header_image' => 'x']), $template('refused', 'ar', 1, 'REJECTED'),
    $template('one', 'ar', 1, 'PENDING'),
];
foreach (Events::ALL as $event => $about) {
    $catalog[] = $template('t_' . $event, 'ar', count($about['fields']));
    $catalog[] = $template('t_' . $event, 'en', count($about['fields']));
}
$show = $page->show();
same([true, ['+201000000000 (Example <b>Host</b>)'], 'test'], [$show['connected'], $show['numbers'], $show['settings']['key_end']], 'connected, with the end of the key only');
same(false, str_contains(json_encode($show), 'abk_test'), 'the key never reaches the page');
same([], array_intersect(['code|ar', 'photo|ar', 'refused|ar'], array_keys($show['templates'])), 'templates the module cannot fill are left out');
same(['fossbilling_invoice_created|ar', 'fossbilling_invoice_created|en_US', false], [$show['events']['invoice_created']['ar'], $show['events']['invoice_created']['en'], $show['events']['invoice_created']['enabled']], 'the ready template is chosen by itself, and off');
same(Events::ALL['invoice_created']['fields'], $show['events']['invoice_created']['values'], 'with its values in order');
refuses(static fn () => $page->saveRules(['invoice_paid' => ['on' => '1']]), 'choose a template', 'a message needs a template');
refuses(static fn () => $page->saveRules(['invoice_paid' => ['on' => '1', 'ar' => 'paid|ar', 'en' => 'paid|en']]), 'same number', 'two templates need the same values');
$rules = [];
foreach (Events::ALL as $event => $about) {
    $rules[$event] = ['on' => '1', 'ar' => 't_' . $event . '|ar', 'en' => 't_' . $event . '|en', 'fields' => $about['fields']];
}
$page->saveRules(['invoice_created' => ['on' => '1', 'ar' => 'gone|ar', 'en' => 't_invoice_created|en', 'fields' => ['first_name', 'nonsense', ['x']]]] + $rules);
same(['first_name', 'invoice_number', 'invoice_total', 'invoice_due', 'invoice_link'], $config['mod_arabybot']['rules']['invoice_created']['fields'], 'an unknown value falls back to the ready one');
same('', $config['mod_arabybot']['rules']['invoice_created']['ar'], 'a template that is gone is not kept');
$page->saveRules($rules);

// ---- an invoice
$db->insert('client', ['id' => 7, 'first_name' => 'سارة', 'last_name' => "علي\n", 'phone_cc' => '20', 'phone' => '01001234567', 'lang' => 'ar_EG', 'status' => 'active', 'custom_1' => '']);
$db->insert('client', ['id' => 8, 'first_name' => 'John', 'last_name' => 'Smith', 'phone_cc' => '1', 'phone' => '5558352555', 'lang' => null, 'status' => 'active', 'custom_1' => 'Yes']);
$invoice = static fn (int $id, int $due, array $more = []): int => $db->insert('invoice', $more + ['id' => $id, 'client_id' => 7, 'status' => 'unpaid', 'approved' => 1, 'due_at' => $day($due), 'created_at' => $day(-20), 'hash' => 'h' . $id, 'currency' => 'EGP', 'total' => 1200]);
$invoice(42, 14, ['created_at' => date('Y-m-d H:i:s')]);
$fire('onAfterAdminInvoiceApprove', ['id' => 42, 'serie_nr' => 'FB00042']);
$fire('onAfterAdminInvoiceApprove', ['id' => 42]);
same([1, 0], [$count(), count($sent)], 'approving an invoice adds one message and sends nothing by itself');
$fire('onAfterAdminCronRun');
$reference = 'fossbilling-' . substr(sha1('https://example.com/'), 0, 8) . '-invoice_created-42';
same(['to' => '201001234567', 'template' => 't_invoice_created', 'language' => 'ar', 'variables' => ['سارة', 'FB00042', '1,200.00 EGP', date('d/m/Y', strtotime('+14 days')), 'https://example.com/invoice/h42'], 'reference' => $reference], $sent[$reference], 'the cron sends it in Arabic with the invoice\'s values');
same(['sent', '7', 'msg_1'], [$message('invoice_created-42')['status'], (string) $message('invoice_created-42')['client_id'], $message('invoice_created-42')['api_id']], 'and writes it down');
$fire('onAfterAdminCronRun');
same(1, count($sent), 'a second run sends nothing');

// paid before the message went
$invoice(43, 14, ['created_at' => date('Y-m-d H:i:s')]);
$fire('onAfterAdminInvoiceApprove', ['id' => 43]);
$db->update('invoice', ['status' => 'paid'], ['id' => 43]);
$fire('onAfterAdminInvoicePaymentReceived', ['id' => 43]);
$fire('onAfterAdminCronRun');
same(['skipped', 'The invoice is paid now.', 'sent'], [$message('invoice_created-43')['status'], $message('invoice_created-43')['note'], $message('invoice_paid-43')['status']], 'a paid invoice gets the receipt and is not chased');

// nothing to pay
$invoice(44, 14, ['total' => 0, 'created_at' => date('Y-m-d H:i:s')]);
$fire('onAfterAdminInvoiceApprove', ['id' => 44]);
$fire('onAfterAdminCronRun');
same('skipped', $message('invoice_created-44')['status'], 'an invoice for nothing is not sent');

// ---- days before and after
foreach ([[50, 3], [51, 2], [52, 1], [53, 0], [54, 4], [60, -1], [61, -3], [62, -6], [63, -40]] as [$id, $due]) {
    $invoice($id, $due);
}
$invoice(55, 1, ['created_at' => date('Y-m-d H:i:s')]);
$invoice(56, 1, ['approved' => 0]);
$fire('onAfterAdminCronRun');
$stage = static fn (string $event, int $id): array => array_map(static fn (string $r): string => substr($r, strrpos($r, '-') + 1), array_column($db->fetchAllAssociative('SELECT reference FROM mod_arabybot_message WHERE event = ? AND subject_id = ?', [$event, $id]), 'reference'));
same([['3'], ['3'], ['1'], ['1'], [], [], []], array_map(static fn (int $id): array => $stage('invoice_reminder', $id), [50, 51, 52, 53, 54, 55, 56]), 'reminders on the days chosen, not for a new or unapproved invoice');
same([['1'], ['1'], ['5'], []], array_map(static fn (int $id): array => $stage('invoice_overdue', $id), [60, 61, 62, 63]), 'overdue notices on the days chosen, and old debts are left alone');
$before = $count();
$fire('onAfterAdminCronRun');
same($before, $count(), 'the same day adds nothing twice');

// ---- services
$db->insert('service_hosting', ['id' => 3, 'sld' => 'example', 'tld' => '.com']);
$db->insert('client_order', ['id' => 90, 'client_id' => 8, 'title' => 'Business Hosting', 'service_type' => 'hosting', 'service_id' => 3, 'status' => 'active', 'reason' => null, 'expires_at' => $day(365)]);
$fire('onAfterAdminOrderActivate', ['id' => 90]);
$fire('onAfterAdminOrderRenew', ['id' => 90]);
$fire('onAfterAdminCronRun');
$last = static function (string $event) use (&$sent): ?array {
    return array_values(array_filter($sent, static fn (array $m): bool => str_contains($m['reference'], '-' . $event . '-')))[0] ?? null;
};
same([['John', 'Business Hosting (example.com)', 'https://example.com/order/service/manage/90'], 'en', '15558352555'], [$last('service_active')['variables'], $last('service_active')['language'], $last('service_active')['to']], 'an English client gets the English one, with the website of the hosting');
same(date('d/m/Y', strtotime('+365 days')), $last('service_renewed')['variables'][2], 'a renewal says the next date');
$db->update('client_order', ['status' => 'suspended', 'reason' => 'Unpaid invoice'], ['id' => 90]);
$fire('onAfterAdminOrderSuspend', ['id' => 90]);
$fire('onAfterAdminCronRun');
same('https://example.com/invoice', $last('service_suspended')['variables'][2], 'a suspension leads to the invoices');
$fire('onAfterAdminOrderUnsuspend', ['id' => 90]);
$fire('onAfterAdminCronRun');
same(['skipped', 'The service is suspended now.'], [$message('service_back-90-%')['status'], $message('service_back-90-%')['note']], 'what is not true any more is not said');

// ---- domains
foreach ([[91, 5, 'active', 7], [92, 40, 'active', null], [93, 5, 'canceled', null], [94, -2, 'active', null]] as [$id, $left, $status, $wanted]) {
    $db->insert('service_domain', ['id' => $id, 'sld' => 'site' . $id, 'tld' => '.net', 'expires_at' => $day($left)]);
    $db->insert('client_order', ['id' => $id, 'client_id' => 7, 'title' => 'Domain', 'service_type' => 'domain', 'service_id' => $id, 'status' => $status, 'reason' => null, 'expires_at' => $day($left)]);
}
$fire('onAfterAdminCronRun');
same([['7'], [], [], []], array_map(static fn (int $id): array => $stage('domain_expiring', $id), [91, 92, 93, 94]), 'only running domains inside the days');
same(['سارة', 'site91.net', date('d/m/Y', strtotime('+5 days')), '5', 'https://example.com/order/service/manage/91'], $last('domain_expiring')['variables'], 'a domain with its date and the days left');

// ---- tickets
$db->insert('support_ticket', ['id' => 5, 'client_id' => 7, 'subject' => "Email &amp;\n setup", 'status' => 'on_hold']);
$db->insert('support_ticket', ['id' => 6, 'client_id' => null, 'subject' => 'Guest', 'status' => 'on_hold']);
$fire('onAfterAdminReplyTicket', ['id' => 5]);
$fire('onAfterAdminReplyTicket', ['id' => 6]);
$fire('onAfterAdminCronRun');
same(['سارة', '5', 'Email & setup', 'https://example.com/support/ticket/5'], $last('ticket_answered')['variables'], 'a ticket\'s subject in one line');
same('skipped', $message('ticket_answered-6-%')['status'], 'a visitor without an account gets nothing');

// ---- trouble
$again = static function (int $id) use ($invoice, $fire, $message, &$sent): array {
    $invoice($id, 14, ['created_at' => date('Y-m-d H:i:s')]);
    $fire('onAfterAdminInvoiceApprove', ['id' => $id]);
    $fire('onAfterAdminCronRun');

    return $message('invoice_created-' . $id);
};
$total = count($sent);
$answer = [0, ''];
$row = $again(100);
same(['waiting', 1, true], [$row['status'], (int) $row['attempts'], strtotime($row['send_after']) - time() > 280], 'no connection: it waits five minutes');
$answer = null;
$fire('onAfterAdminCronRun');
same($total, count($sent), 'and is not tried before that');
$db->update('mod_arabybot_message', ['send_after' => $day(-1)], ['id' => $row['id']]);
$fire('onAfterAdminCronRun');
same(['sent', $total + 1], [$message('invoice_created-100')['status'], count($sent)], 'then it goes');
$answer = [202, json_encode(['success' => false, 'message_en' => 'May have arrived.'])];
same('unknown', $again(101)['status'], 'a message that may have arrived is not repeated');
$answer = [400, json_encode(['success' => false, 'error_code' => 'BAD_NUMBER', 'message_en' => 'Not on WhatsApp.'])];
same(['failed', 'Not on WhatsApp.'], array_values(array_intersect_key($again(102), ['status' => 1, 'note' => 1])), 'a refused message says why');
$answer = [402, json_encode(['success' => false, 'error_code' => 'NOT_IN_PLAN', 'message_en' => 'Not in the plan.'])];
foreach ([103, 104] as $id) {
    $invoice($id, 14, ['created_at' => date('Y-m-d H:i:s')]);
    $fire('onAfterAdminInvoiceApprove', ['id' => $id]);
}
$fire('onAfterAdminCronRun');
same([1, 0], [(int) $message('invoice_created-103')['attempts'], (int) $message('invoice_created-104')['attempts']], 'trouble with the account stops the run after one');
$answer = null;
$db->executeStatement('UPDATE mod_arabybot_message SET created_at = ? WHERE status = ?', [date('Y-m-d H:i:s', time() - 37 * 3600), 'waiting']);
$fire('onAfterAdminCronRun');
same(['skipped', 'skipped'], [$message('invoice_created-103')['status'], $message('invoice_created-104')['status']], 'a message that waited too long is dropped');
$db->executeStatement('UPDATE mod_arabybot_message SET status = ?, updated_at = ? WHERE reference = ?', ['sending', $day(-1), 'invoice_created-100']);
$total = count($sent);
$fire('onAfterAdminCronRun');
same(['sent', $total], [$message('invoice_created-100')['status'], count($sent)], 'a run that died is finished with the same reference');

// ---- hours, consent, closed accounts, turned off
$hour = (int) date('G');
$page->saveSettings(['api_key' => '', 'hours' => $hour >= 12 ? '1-2' : '22-23'] + $form);
same('waiting', $again(110)['status'], 'an invoice waits for the hours');
$db->update('invoice', ['status' => 'paid'], ['id' => 110]);
$fire('onAfterAdminInvoicePaymentReceived', ['id' => 110]);
$fire('onAfterAdminCronRun');
same('sent', $message('invoice_paid-110')['status'], 'a receipt does not');
$page->saveSettings(['api_key' => '', 'consent_field' => 'custom_1'] + $form);
same(['skipped', 'The client has not agreed to WhatsApp messages.'], array_values(array_intersect_key($again(111), ['status' => 1, 'note' => 1])), 'no consent, no message');
$db->update('client', ['custom_1' => ' نعم '], ['id' => 7]);
same('sent', $again(112)['status'], 'with consent it goes');
$db->update('client', ['status' => 'suspended'], ['id' => 7]);
same('The client\'s account is suspended.', $again(113)['note'], 'a suspended account gets nothing');
$db->update('client', ['status' => 'active', 'phone' => 'none'], ['id' => 7]);
same('The client\'s phone number is not valid.', $again(114)['note'], 'nor does a client without a number');
$db->update('client', ['phone' => '01001234567'], ['id' => 7]);
$page->saveRules(['invoice_paid' => $rules['invoice_paid']]);
$before = $count();
$fire('onAfterAdminInvoiceApprove', ['id' => 112]);
$fire('onAfterAdminOrderActivate', ['id' => 90]);
same($before, $count(), 'a message that is off adds nothing');

// ---- the test message
$page->test(['event' => 'invoice_paid', 'side' => 'ar', 'phone' => '+20 100 123 4567']);
same(['201001234567', ['Sara', 'FB00042', '1,200.00 EGP']], [end($sent)['to'], end($sent)['variables']], 'a test carries example values');
refuses(static fn () => $page->test(['event' => 'service_active', 'side' => 'ar', 'phone' => '201001234567']), 'Save a template', 'a test needs a saved template');
refuses(static fn () => $page->test(['event' => ['x'], 'phone' => '201001234567']), 'Save a template', 'and a real message');
$answer = [401, json_encode(['success' => false, 'error_code' => 'INVALID_KEY', 'message_en' => 'Revoked.'])];
refuses(static fn () => $page->test(['event' => 'invoice_paid', 'side' => 'ar', 'phone' => '201001234567']), 'Revoked.', 'and says what went wrong');
$answer = null;

// ---- nothing that breaks here reaches FOSSBilling
$db->executeStatement('ALTER TABLE mod_arabybot_message RENAME TO away');
$fire('onAfterAdminInvoicePaymentReceived', ['id' => 112]);
$fire('onAfterAdminCronRun');
same([true, true], [count($errors) >= 2, str_starts_with($errors[0], 'ArabyBot WhatsApp: ')], 'trouble is logged, not thrown');
$db->executeStatement('ALTER TABLE away RENAME TO mod_arabybot_message');

// ---- permissions, the menu and the words
$api = new \Box\Mod\Arabybot\Api\Admin();
$api->service = $service;
$api->page([]);
$api->save_settings(['api_key' => ''] + $form);
$api->save_rules(['rule' => $rules]);
$api->test(['event' => 'invoice_paid', 'side' => 'en', 'phone' => '201001234567']);
same(array_fill(0, 4, 'arabybot.manage_settings'), $api->asked, 'every call asks for the permission');
$controller = new \Box\Mod\Arabybot\Controller\Admin();
$controller->setDi($di);
$app = new Box_App();
$controller->register($app);
same([['/arabybot'], 'https://example.com/admin/arabybot'], [array_keys($app->routes), $controller->fetchNavigation()['subpages'][0]['uri']], 'one page, in the extensions menu');
$words = ['en' => require dirname(__DIR__) . '/lang/en.php', 'ar' => require dirname(__DIR__) . '/lang/ar.php'];
same(array_keys($words['en']), array_keys($words['ar']), 'both languages have the same words');
$needed = [...array_map(static fn (string $e): string => 'event_' . $e, array_keys(Events::ALL)), ...array_map(static fn (string $f): string => 'field_' . $f, array_keys(Events::FIELDS))];
preg_match_all('/\bt\.(\w+)/', (string) file_get_contents(dirname(__DIR__) . '/templates/admin/mod_arabybot_index.html.twig'), $used);
same([], array_values(array_diff([...$needed, ...$used[1]], array_keys($words['en']))), 'and no word is missing');
foreach (Events::ALL as $event => $about) {
    foreach (['ar', 'en'] as $side) {
        preg_match_all('/\{\{(\d+)\}\}/', $about[$side], $m);
        same(array_map(strval(...), range(1, count($about['fields']))), $m[1], 'the ready text of ' . $event . ' ' . $side . ' uses its values in order');
        same(0, preg_match('/^\{\{|\}\}\s*$/', $about[$side]), 'and does not start or end with one, which Meta refuses');
    }
}
\FOSSBilling\i18n::$locale = 'ar_EG';
same([true, 'عربي بوت واتساب'], [$service->page()->show()['rtl'], $service->page()->show()['t']['title']], 'staff who use Arabic see it in Arabic');

$service->uninstall();
same(0, (int) $db->fetchOne('SELECT COUNT(*) FROM sqlite_master WHERE name = ?', ['mod_arabybot_message']), 'uninstalling removes the table');
echo $checks . " checks passed\n";
