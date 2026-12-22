<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

/** ArabyBot's WhatsApp send API (https://arabybot.com/developers). */
class Api
{
    public const string BASE = 'https://app.arabybot.com/api/v1';

    public const string VERSION = '0.9.0';

    /** @var (callable(string, string, ?array, string): array{0: int, 1: string})|null for tests */
    public static $transport;

    private readonly string $key;

    private readonly string $from;

    public function __construct(string $key, string $from = '')
    {
        $this->key = trim($key);
        $this->from = (string) preg_replace('/\D+/', '', $from);
    }

    /** The key's name and its numbers. */
    public function me(): array
    {
        return $this->call('GET', '/me');
    }

    /** @return array[] name, language, status, category and an example with its variables */
    public function templates(): array
    {
        return $this->call('GET', '/templates' . ($this->from !== '' ? '?from=' . $this->from : ''))['templates'] ?? [];
    }

    /**
     * @param string[] $variables
     * @param string   $reference sent twice, the first message comes back and no second one goes out
     */
    public function send(string $to, string $template, string $language, array $variables, string $reference): array
    {
        $body = ['to' => $to, 'template' => $template, 'language' => $language, 'variables' => array_values($variables), 'reference' => $reference];
        if ($this->from !== '') {
            $body['from'] = $this->from;
        }

        return $this->call('POST', '/messages/template', $body);
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        if ($this->key === '') {
            throw new ApiException(ApiException::ACCOUNT, 'NO_KEY', 'No API key: save it in the module\'s settings.');
        }
        [$status, $raw] = self::$transport ? (self::$transport)($method, $path, $body, $this->key) : $this->http($method, $path, $body);
        $answer = json_decode($raw, true);
        if ($status === 0 || $status === 429 || $status >= 500 || !is_array($answer)) {
            throw new ApiException(ApiException::LATER, $status === 429 ? 'TOO_MANY' : 'NO_ANSWER', self::say($answer, 'ArabyBot did not answer (' . ($status ? 'HTTP ' . $status : 'no connection') . ').'));
        }
        if ($status === 202) {
            throw new ApiException(ApiException::UNCERTAIN, 'UNCERTAIN', self::say($answer, 'WhatsApp stopped answering: the message may have arrived.'));
        }
        if ($status >= 400 || empty($answer['success'])) {
            $code = (string) ($answer['error_code'] ?? 'HTTP_' . $status);
            $kind = match (true) {
                in_array($status, [401, 402], true), in_array($code, ['API_OFF', 'NOT_IN_PLAN', 'NO_NUMBER', 'NUMBER_NOT_ALLOWED'], true) => ApiException::ACCOUNT,
                $code === 'TEMPLATE_NOT_APPROVED' && ($answer['template_status'] ?? '') === 'PENDING' => ApiException::LATER,
                default => ApiException::REFUSED,
            };

            throw new ApiException($kind, $code, self::say($answer, 'ArabyBot refused the request (' . $code . ').'));
        }

        return $answer;
    }

    private static function say(mixed $answer, string $else): string
    {
        return is_array($answer) && !empty($answer['message_en']) ? (string) $answer['message_en'] : $else;
    }

    /** @return array{0: int, 1: string} the status, 0 when there was no connection, and the body */
    private function http(string $method, string $path, ?array $body): array
    {
        $headers = ['Authorization: Bearer ' . $this->key, 'Accept: application/json', 'User-Agent: arabybot-fossbilling/' . self::VERSION];
        $options = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $ch = curl_init(self::BASE . $path);
        curl_setopt_array($ch, $options + [CURLOPT_HTTPHEADER => $headers]);
        $raw = curl_exec($ch);

        return [$raw === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) $raw];
    }
}
