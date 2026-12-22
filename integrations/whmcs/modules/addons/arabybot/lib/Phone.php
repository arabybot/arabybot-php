<?php

namespace WHMCS\Module\Addon\Arabybot;

/** A client's number as WhatsApp wants it: the calling code and the number, digits only. */
class Phone
{
    /** @var array<string, string>|null country => calling code, from WHMCS's own list */
    private static $codes;

    /** @return string '' when it is not a phone number */
    public static function of($number, $country)
    {
        $number = trim((string) $number);
        $digits = preg_replace('/\D+/', '', $number);
        if ($digits === '' || preg_match('/[a-z]/i', $number)) {
            return '';
        }
        if ($number[0] === '+') {
            // "+20.01001234567": some clients write the local 0 after the calling code.
            if (preg_match('/^\+\s*(\d{1,4})[.\s]\s*0+(\d+.*)$/', $number, $m) && $m[1] !== '39') {
                $digits = $m[1] . preg_replace('/\D+/', '', $m[2]);
            }
        } elseif (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        } else {
            $code = self::code($country);
            if ($code === '') {
                return '';
            }
            $local  = $code === '39' ? $digits : ltrim($digits, '0');
            $digits = strpos($digits, $code) === 0 && strlen($digits) >= strlen($code) + 8 && $digits[0] !== '0' ? $digits : $code . $local;
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : '';
    }

    private static function code($country)
    {
        if (self::$codes === null) {
            self::$codes = [];
            $root        = defined('ROOTDIR') ? ROOTDIR : dirname(__DIR__, 4);
            foreach (['dist.countries.json', 'countries.json'] as $file) {
                $path = $root . '/resources/country/' . $file;
                $list = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
                foreach (is_array($list) ? $list : [] as $iso => $row) {
                    if (is_array($row) && ! empty($row['callingCode'])) {
                        self::$codes[strtoupper($iso)] = preg_replace('/\D+/', '', (string) $row['callingCode']);
                    }
                }
            }
        }
        $country = strtoupper(trim((string) $country));

        return isset(self::$codes[$country]) ? self::$codes[$country] : '';
    }
}
