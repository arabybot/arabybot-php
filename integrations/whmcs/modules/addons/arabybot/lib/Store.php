<?php

namespace WHMCS\Module\Addon\Arabybot;

use WHMCS\Database\Capsule;

/** The module's two tables: which template each event uses, and the messages. No message text is kept. */
class Store
{
    const RULES = 'mod_arabybot_rules';

    const MESSAGES = 'mod_arabybot_messages';

    public static function create()
    {
        $schema = Capsule::schema();
        if (! $schema->hasTable(self::RULES)) {
            $schema->create(self::RULES, function ($table) {
                $table->string('event', 40)->primary();
                $table->boolean('enabled')->default(false);
                $table->string('template_ar', 190)->default('');
                $table->string('template_en', 190)->default('');
                $table->string('fields', 500)->default('');
            });
        }
        if (! $schema->hasTable(self::MESSAGES)) {
            $schema->create(self::MESSAGES, function ($table) {
                $table->increments('id');
                $table->string('reference', 90)->unique();
                $table->string('event', 40);
                $table->integer('client_id')->unsigned()->default(0)->index();
                $table->integer('subject_id')->unsigned();
                $table->string('status', 12)->default('waiting')->index();
                $table->integer('attempts')->unsigned()->default(0);
                $table->dateTime('send_after');
                $table->string('api_id', 40)->default('');
                $table->string('note', 250)->default('');
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
            });
        }
    }

    public static function drop()
    {
        Capsule::schema()->dropIfExists(self::MESSAGES);
        Capsule::schema()->dropIfExists(self::RULES);
    }

    /** @return array{enabled: bool, ar: string, en: string, fields: string[]} */
    public static function rule($event)
    {
        $row    = Capsule::table(self::RULES)->where('event', $event)->first();
        $fields = $row && $row->fields !== '' ? explode(',', $row->fields) : Events::ALL[$event]['fields'];

        return [
            'enabled' => $row ? (bool) $row->enabled : false,
            'ar'      => $row ? $row->template_ar : '',
            'en'      => $row ? $row->template_en : '',
            'fields'  => $fields,
        ];
    }

    public static function saveRule($event, array $rule)
    {
        Capsule::table(self::RULES)->updateOrInsert(['event' => $event], [
            'enabled'     => $rule['enabled'] ? 1 : 0,
            'template_ar' => $rule['ar'],
            'template_en' => $rule['en'],
            'fields'      => implode(',', $rule['fields']),
        ]);
    }
}
