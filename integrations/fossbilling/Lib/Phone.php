<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

/** A client's number as WhatsApp wants it: the calling code and the number, digits only. */
class Phone
{
    /** @return string '' when it is not a phone number */
    public static function of(?string $callingCode, ?string $number): string
    {
        $number = trim((string) $number);
        $digits = (string) preg_replace('/\D+/', '', $number);
        $code = ltrim((string) preg_replace('/\D+/', '', (string) $callingCode), '0');
        if ($digits === '' || preg_match('/[a-z]/i', $number)) {
            return '';
        }
        if ($number[0] !== '+' && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif ($number[0] !== '+') {
            if ($code === '') {
                return '';
            }
            // Italy keeps its 0. Some clients write the calling code again in the number's own box.
            $local = $code === '39' ? $digits : ltrim($digits, '0');
            $whole = str_starts_with($digits, $code) && strlen($digits) >= strlen($code) + 8;
            $digits = $whole ? $digits : $code . $local;
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : '';
    }
}
