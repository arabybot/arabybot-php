<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

use FOSSBilling\InformationException;

/** Extensions > ArabyBot WhatsApp: the connection, which template each message uses, a test and the last messages. */
class Page
{
    private readonly Settings $settings;

    /** @var array<string, string>|null */
    private ?array $words = null;

    public function __construct(private readonly \Pimple\Container $di)
    {
        $this->settings = new Settings($di);
    }

    /** Everything the page shows. The API key itself never leaves the server. */
    public function show(): array
    {
        $key = $this->settings->get('api_key');
        $page = [
            't' => $this->words(),
            'rtl' => $this->arabic(),
            'settings' => array_diff_key($this->settings->all(), ['api_key' => 0, 'rules' => 0]) + ['key_end' => $key !== '' ? substr($key, -4) : ''],
            'consent_fields' => $this->consentFields(),
            'connected' => false,
            'problem' => '',
            'numbers' => [],
            'events' => [],
            'fields' => array_keys(Events::FIELDS),
            'messages' => (new Messages($this->di))->latest(50),
        ];
        if ($key === '') {
            return $page;
        }

        try {
            $me = $this->settings->api()->me();
            $templates = self::usable($this->settings->api()->templates());
        } catch (ApiException $e) {
            return ['problem' => $e->getMessage()] + $page;
        }
        $page['connected'] = true;
        $page['numbers'] = array_map(static fn (array $n): string => '+' . $n['number'] . (($n['name'] ?? '') !== '' ? ' (' . $n['name'] . ')' : ''), $me['numbers'] ?? []);
        $page['templates'] = array_map(static fn (array $t): array => ['name' => $t['name'], 'language' => $t['language'], 'pending' => $t['status'] === 'PENDING'], $templates);
        foreach (Events::ALL as $event => $about) {
            $rule = $this->settings->rule($event);
            $mine = Events::templateName($event);
            $ar = $rule['ar'] ?: self::suggested($templates, $mine, 'ar');
            $en = $rule['en'] ?: self::suggested($templates, $mine, 'en');
            $count = max($templates[$ar]['count'] ?? 0, $templates[$en]['count'] ?? 0);
            $page['events'][$event] = [
                'enabled' => $rule['enabled'],
                'ar' => $ar,
                'en' => $en,
                'values' => array_map(static fn (int $i): string => $rule['fields'][$i] ?? $about['fields'][$i] ?? 'first_name', $count ? range(0, $count - 1) : []),
                'template' => $mine,
                'text_ar' => $about['ar'],
                'text_en' => $about['en'],
                'samples' => array_map(static fn (string $field): string => Events::FIELDS[$field], $about['fields']),
            ];
        }

        return $page;
    }

    public function saveSettings(array $in): void
    {
        $key = trim((string) ($in['api_key'] ?? ''));
        if ($key !== '' && !preg_match('/^abk_\w+$/', $key)) {
            throw new InformationException($this->say('bad_key'));
        }
        if (!preg_match('/^\s*(\d{1,2})\s*-\s*(\d{1,2})\s*$/', (string) ($in['hours'] ?? ''), $m) || (int) $m[1] >= (int) $m[2] || (int) $m[2] > 24) {
            throw new InformationException($this->say('bad_hours'));
        }
        $changes = ['hours' => (int) $m[1] . '-' . (int) $m[2], 'from' => preg_replace('/\D+/', '', (string) ($in['from'] ?? ''))];
        foreach (['before_days', 'after_days', 'domain_days'] as $list) {
            preg_match_all('/\d+/', (string) ($in[$list] ?? ''), $days);
            $changes[$list] = implode(',', $days[0]);
        }
        $consent = (string) ($in['consent_field'] ?? '');
        $changes['consent_field'] = preg_match('/^custom_\d+$/', $consent) ? $consent : '';
        if ($key !== '') {
            $changes['api_key'] = $key; // Left empty, the saved one stays.
        }
        $this->settings->save($changes);
    }

    public function saveRules(array $in): void
    {
        $templates = self::usable($this->settings->api()->templates());
        $rules = [];
        foreach (Events::ALL as $event => $about) {
            $row = is_array($in[$event] ?? null) ? $in[$event] : [];
            $rule = ['enabled' => !empty($row['on']), 'fields' => []];
            foreach (['ar', 'en'] as $side) {
                $chosen = is_string($row[$side] ?? null) ? $row[$side] : '';
                $rule[$side] = isset($templates[$chosen]) ? $chosen : '';
            }
            $counts = array_unique(array_map(static fn (string $key): int => $templates[$key]['count'], array_filter([$rule['ar'], $rule['en']])));
            if ($rule['enabled'] && $counts === []) {
                throw new InformationException($this->say('event_' . $event) . ': ' . $this->say('needs_template'));
            }
            if (count($counts) > 1) {
                throw new InformationException($this->say('event_' . $event) . ': ' . $this->say('needs_same'));
            }
            for ($i = 0; $i < ($counts ? max($counts) : 0); ++$i) {
                $field = $row['fields'][$i] ?? '';
                $rule['fields'][] = is_string($field) && isset(Events::FIELDS[$field]) ? $field : ($about['fields'][$i] ?? 'first_name');
            }
            $rules[$event] = $rule;
        }
        $this->settings->save(['rules' => $rules]);
    }

    public function test(array $in): void
    {
        $event = is_string($in['event'] ?? null) && isset(Events::ALL[$in['event']]) ? $in['event'] : '';
        $phone = (string) preg_replace('/\D+/', '', (string) ($in['phone'] ?? ''));
        $rule = $event !== '' ? $this->settings->rule($event) : null;
        $template = $rule ? Messages::template($rule, ($in['side'] ?? '') === 'ar') : null;
        if ($template === null || strlen($phone) < 8) {
            throw new InformationException($this->say('test_missing'));
        }

        try {
            $this->settings->api()->send($phone, $template[0], $template[1], array_map(static fn (string $field): string => Events::FIELDS[$field], $rule['fields']), (new Messages($this->di))->install() . 'test-' . bin2hex(random_bytes(6)));
        } catch (ApiException $e) {
            throw new InformationException($this->say('test_failed') . ' ' . $e->getMessage());
        }
    }

    public function say(string $word): string
    {
        return $this->words()[$word] ?? $word;
    }

    /** @return array<string, string> the page's words in the staff member's language */
    private function words(): array
    {
        return $this->words ??= require dirname(__DIR__) . '/lang/' . ($this->arabic() ? 'ar' : 'en') . '.php';
    }

    private function arabic(): bool
    {
        return str_starts_with(\FOSSBilling\i18n::getActiveLocale($this->di['request'], true), 'ar');
    }

    /** Templates whose only values are numbered ones in the body: those the module can fill. */
    private static function usable(array $all): array
    {
        $list = [];
        foreach ($all as $t) {
            $example = $t['example'] ?? [];
            $variables = $example['variables'] ?? [];
            $extra = array_diff(array_keys($example), ['to', 'template', 'language', 'variables']);
            if ($extra === [] && array_is_list($variables) && strtoupper((string) $t['category']) !== 'AUTHENTICATION' && in_array($t['status'], ['APPROVED', 'PENDING'], true)) {
                $list[$t['name'] . '|' . $t['language']] = $t + ['count' => count($variables)];
            }
        }
        ksort($list);

        return $list;
    }

    /** The ready text's own template, once it is in the account. */
    private static function suggested(array $templates, string $name, string $language): string
    {
        foreach (array_keys($templates) as $key) {
            if (str_starts_with($key, $name . '|' . $language)) {
                return $key;
            }
        }

        return '';
    }

    /** @return array<string, string> the client form's own fields that have a title, by name */
    private function consentFields(): array
    {
        $list = [];
        foreach ($this->di['mod_service']('extension')->getConfig('mod_client')['custom_fields'] ?? [] as $name => $field) {
            if (preg_match('/^custom_\d+$/', (string) $name) && !empty($field['active']) && trim((string) ($field['title'] ?? '')) !== '') {
                $list[$name] = trim((string) $field['title']);
            }
        }

        return $list;
    }
}
