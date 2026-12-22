<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Api;

/** What the module's admin page reads and saves. */
class Admin extends \FOSSBilling\Api\AbstractApi
{
    /** Everything the page shows: settings without the API key, messages, templates and the last 50 messages. */
    public function page(array $data): array
    {
        $this->checkPermissions('arabybot', 'manage_settings');

        return $this->getService()->page()->show();
    }

    /**
     * Save the connection and the days. An empty API key keeps the saved one.
     *
     * @optional string $api_key - starts with abk_
     * @optional string $from - the number to send from, when the key has more than one
     * @optional string $hours - for example 9-21
     * @optional string $before_days - for example 3,1
     * @optional string $after_days - for example 1,5
     * @optional string $domain_days - for example 30,7,1
     * @optional string $consent_field - custom_1 to custom_20
     */
    public function save_settings(array $data): bool
    {
        $this->checkPermissions('arabybot', 'manage_settings');
        $this->getService()->page()->saveSettings($data);

        return true;
    }

    /**
     * Choose the template and the values of each message.
     *
     * @optional array $rule - by message: on, ar, en and fields
     */
    public function save_rules(array $data): bool
    {
        $this->checkPermissions('arabybot', 'manage_settings');
        $this->getService()->page()->saveRules(is_array($data['rule'] ?? null) ? $data['rule'] : []);

        return true;
    }

    /**
     * Send one message with example values.
     *
     * @optional string $event - which message
     * @optional string $side - ar or en
     * @optional string $phone - with its country code
     */
    public function test(array $data): bool
    {
        $this->checkPermissions('arabybot', 'manage_settings');
        $this->getService()->page()->test($data);

        return true;
    }
}
