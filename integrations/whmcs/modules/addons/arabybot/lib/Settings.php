<?php

namespace WHMCS\Module\Addon\Arabybot;

use WHMCS\Database\Capsule;

/** The module's settings and the few WHMCS ones it needs, read once a request. */
class Settings
{
    /** @var array<string, string>|null */
    private static $own;

    /** @var array<string, string> */
    private static $system = [];

    public static function get($name)
    {
        if (self::$own === null) {
            self::$own = [];
            foreach (Capsule::table('tbladdonmodules')->where('module', 'arabybot')->get() as $row) {
                self::$own[$row->setting] = (string) $row->value;
            }
        }

        return isset(self::$own[$name]) ? trim(self::$own[$name]) : '';
    }

    public static function system($name)
    {
        if (! isset(self::$system[$name])) {
            self::$system[$name] = (string) Capsule::table('tblconfiguration')->where('setting', $name)->value('value');
        }

        return self::$system[$name];
    }

    public static function key()
    {
        $key = self::get('ApiKey');
        if ($key !== '' && strpos($key, 'abk_') !== 0 && function_exists('decrypt')) {
            $plain = (string) decrypt($key);

            return strpos($plain, 'abk_') === 0 ? $plain : $key;
        }

        return $key;
    }

    /** @return int[] the first hour and the hour it stops, 0-24 */
    public static function hours()
    {
        if (preg_match('/^(\d{1,2})\s*-\s*(\d{1,2})$/', self::get('Hours'), $m) && $m[1] < $m[2] && $m[2] <= 24) {
            return [(int) $m[1], (int) $m[2]];
        }

        return [9, 21];
    }

    /** @return int[] from the furthest day to the nearest */
    public static function domainDays()
    {
        preg_match_all('/\d+/', self::get('DomainDays'), $m);
        $days = array_values(array_unique(array_filter(array_map('intval', $m[0]), function ($d) {
            return $d > 0 && $d <= 90;
        })));
        rsort($days);

        return $days;
    }

    public static function url($path)
    {
        return rtrim(self::system('SystemURL'), '/') . '/' . $path;
    }

    public static function forget()
    {
        self::$own    = null;
        self::$system = [];
    }
}
