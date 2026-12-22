<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

/** The module's settings. FOSSBilling keeps them encrypted, the API key among them. */
class Settings
{
    public const string EXT = 'mod_arabybot';

    private const array DEFAULTS = [
        'api_key' => '',
        'from' => '',
        'hours' => '9-21',
        'before_days' => '3,1',
        'after_days' => '1,5',
        'domain_days' => '30,7,1',
        'consent_field' => '',
        'rules' => [],
    ];

    public function __construct(private readonly \Pimple\Container $di)
    {
    }

    public function all(): array
    {
        return array_intersect_key($this->di['mod_service']('extension')->getConfig(self::EXT), self::DEFAULTS) + self::DEFAULTS;
    }

    public function get(string $name): string
    {
        return trim((string) $this->all()[$name]);
    }

    public function save(array $changes): void
    {
        $this->di['mod_service']('extension')->setConfig(['ext' => self::EXT] + array_intersect_key($changes, self::DEFAULTS) + $this->all());
    }

    public function api(): Api
    {
        return new Api($this->get('api_key'), $this->get('from'));
    }

    /** @return array{enabled: bool, ar: string, en: string, fields: string[]} */
    public function rule(string $event): array
    {
        $rules = $this->all()['rules'];
        $rule = is_array($rules) && is_array($rules[$event] ?? null) ? $rules[$event] : [];
        $fields = array_values(array_filter((array) ($rule['fields'] ?? []), static fn ($f): bool => is_string($f) && isset(Events::FIELDS[$f])));

        return [
            'enabled' => !empty($rule['enabled']),
            'ar' => (string) ($rule['ar'] ?? ''),
            'en' => (string) ($rule['en'] ?? ''),
            'fields' => $rule === [] ? Events::ALL[$event]['fields'] : $fields,
        ];
    }

    /** @return array{0: int, 1: int} the first hour and the hour it stops, 0-24 */
    public function hours(): array
    {
        if (preg_match('/^(\d{1,2})\s*-\s*(\d{1,2})$/', $this->get('hours'), $m) && (int) $m[1] < (int) $m[2] && (int) $m[2] <= 24) {
            return [(int) $m[1], (int) $m[2]];
        }

        return [9, 21];
    }

    /** @return int[] the days in one of the lists, smallest first */
    public function days(string $name): array
    {
        preg_match_all('/\d+/', $this->get($name), $m);
        $days = array_values(array_unique(array_filter(array_map(intval(...), $m[0]), static fn (int $d): bool => $d > 0 && $d <= 90)));
        sort($days);

        return $days;
    }
}
