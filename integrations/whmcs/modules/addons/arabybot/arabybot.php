<?php

/**
 * ArabyBot for WHMCS: WhatsApp messages about invoices, services, domains and tickets.
 *
 * Messages are approved WhatsApp templates sent through your own number on ArabyBot (https://arabybot.com).
 *
 * @license MIT
 */
if (! defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/load.php';

use WHMCS\Module\Addon\Arabybot\AdminPage;
use WHMCS\Module\Addon\Arabybot\Store;

function arabybot_config()
{
    return [
        'name'        => 'ArabyBot WhatsApp',
        'description' => 'WhatsApp messages to your clients about invoices, renewals, domains, services and tickets, sent from your own number through ArabyBot.',
        'version'     => '0.9.0',
        'author'      => '<a href="https://arabybot.com" target="_blank">ArabyBot</a>',
        'language'    => 'english',
        'fields'      => [
            'ApiKey' => [
                'FriendlyName' => 'ArabyBot API key',
                'Type'         => 'password',
                'Size'         => '50',
                'Description'  => 'Starts with abk_. In the ArabyBot dashboard: Developer Tools.',
            ],
            'From' => [
                'FriendlyName' => 'Send from',
                'Type'         => 'text',
                'Size'         => '20',
                'Description'  => 'Only when your key has more than one WhatsApp number: the number to send from, with its country code.',
            ],
            'Hours' => [
                'FriendlyName' => 'Reminder hours',
                'Type'         => 'text',
                'Size'         => '10',
                'Default'      => '9-21',
                'Description'  => 'Invoices, reminders, suspensions and expiry notices wait for these hours (server time). Answers to something the client just did go at once.',
            ],
            'DomainDays' => [
                'FriendlyName' => 'Domain expiry notices',
                'Type'         => 'text',
                'Size'         => '20',
                'Default'      => '30,7,1',
                'Description'  => 'Days before a domain expires.',
            ],
            'ConsentField' => [
                'FriendlyName' => 'Consent field',
                'Type'         => 'text',
                'Size'         => '30',
                'Description'  => 'Name of a tick box in your client custom fields. When set, only clients who ticked it get messages. WhatsApp requires the client\'s agreement.',
            ],
        ],
    ];
}

function arabybot_activate()
{
    try {
        Store::create();
    } catch (Exception $e) {
        return ['status' => 'error', 'description' => 'The module\'s tables could not be created: ' . $e->getMessage()];
    }

    return ['status' => 'success', 'description' => 'Give your admin role access to the module, save your API key, then choose the messages under Addons > ArabyBot WhatsApp.'];
}

function arabybot_deactivate()
{
    try {
        Store::drop();
    } catch (Exception $e) {
        return ['status' => 'error', 'description' => 'The module\'s tables could not be removed: ' . $e->getMessage()];
    }

    return ['status' => 'success', 'description' => 'ArabyBot messages are off, and the module\'s tables are removed.'];
}

function arabybot_output($vars)
{
    echo (new AdminPage($vars))->show($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : []);
}
