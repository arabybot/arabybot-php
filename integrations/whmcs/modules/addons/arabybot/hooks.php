<?php

if (! defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/load.php';

use WHMCS\Module\Addon\Arabybot\Queue;

/** A fault here must never reach the order, the payment or the cron that called it. */
function arabybot_quietly($work)
{
    try {
        $work();
    } catch (Throwable $e) {
        if (function_exists('logActivity')) {
            logActivity('ArabyBot: ' . $e->getMessage());
        }
    }
}

add_hook('InvoiceCreated', 5, function ($vars) {
    arabybot_quietly(function () use ($vars) {
        Queue::add('invoice_created', $vars['invoiceid']);
    });
});

add_hook('InvoicePaymentReminder', 5, function ($vars) {
    arabybot_quietly(function () use ($vars) {
        $type = isset($vars['type']) ? strtolower(preg_replace('/[^a-z]/i', '', $vars['type'])) : 'reminder';
        Queue::add($type === '' || $type === 'reminder' ? 'invoice_reminder' : 'invoice_overdue', $vars['invoiceid'], $type . '-' . date('Ymd'));
    });
});

add_hook('InvoicePaid', 5, function ($vars) {
    arabybot_quietly(function () use ($vars) {
        Queue::add('invoice_paid', $vars['invoiceid']);
    });
});

foreach (['AfterModuleCreate' => 'service_active', 'AfterModuleSuspend' => 'service_suspended', 'AfterModuleUnsuspend' => 'service_back'] as $hook => $event) {
    add_hook($hook, 5, function ($vars) use ($event) {
        arabybot_quietly(function () use ($vars, $event) {
            Queue::add($event, $vars['params']['serviceid'], date('Ymd'));
        });
    });
}

foreach (['AfterRegistrarRegistration' => 'domain_registered', 'AfterRegistrarRenewal' => 'domain_renewed'] as $hook => $event) {
    add_hook($hook, 5, function ($vars) use ($event) {
        arabybot_quietly(function () use ($vars, $event) {
            Queue::add($event, $vars['params']['domainid'], date('Ymd'));
        });
    });
}

add_hook('DomainTransferCompleted', 5, function ($vars) {
    arabybot_quietly(function () use ($vars) {
        Queue::add('domain_transferred', $vars['domainId']);
    });
});

add_hook('TicketAdminReply', 5, function ($vars) {
    arabybot_quietly(function () use ($vars) {
        Queue::add('ticket_answered', $vars['ticketid'], (string) $vars['replyid']);
    });
});

add_hook('DailyCronJob', 5, function () {
    arabybot_quietly(function () {
        Queue::addExpiringDomains();
    });
});

add_hook('AfterCronJob', 5, function () {
    arabybot_quietly(function () {
        Queue::run();
    });
});
