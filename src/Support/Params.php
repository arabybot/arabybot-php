<?php

declare(strict_types=1);

namespace ArabyBot\Support;

use ArabyBot\ArabyBotException;

/**
 * @internal
 */
final class Params
{
    /**
     * @param array<string, mixed> $params
     */
    public static function required(array $params, string $name): string
    {
        return self::value($params[$name] ?? null, $name);
    }

    /**
     * @param mixed $value
     */
    public static function value($value, string $name): string
    {
        if ($value === null || ! is_scalar($value) || trim((string) $value) === '') {
            throw new ArabyBotException($name . ' is required.', 'MISSING_PARAMETER');
        }

        return trim((string) $value);
    }

    /**
     * A value placed in a URL path.
     *
     * @param mixed $value
     */
    public static function segment($value, string $name): string
    {
        return rawurlencode(self::value($value, $name));
    }
}
