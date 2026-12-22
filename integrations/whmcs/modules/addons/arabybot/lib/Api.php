<?php

namespace WHMCS\Module\Addon\Arabybot;

/** ArabyBot's WhatsApp send API (https://arabybot.com/developers). */
class Api
{
    const BASE = 'https://app.arabybot.com/api/v1';

    const VERSION = '0.9.0';

    /** @var callable|null for tests: function (string $method, string $path, ?array $body, string $key): array{0: int, 1: string} */
    public static $transport;

    /** @var string */
    private $key;

    /** @var string */
    private $from;

    public function __construct($key, $from = '')
    {
        $this->key  = trim((string) $key);
        $this->from = preg_replace('/\D+/', '', (string) $from);
    }

    /** @return array the key's name and its numbers */
    public function me()
    {
        return $this->call('GET', '/me');
    }

    /** @return array[] name, language, status, body and an example with its variables */
    public function templates()
    {
        $answer = $this->call('GET', '/templates' . ($this->from !== '' ? '?from=' . $this->from : ''));

        return isset($answer['templates']) ? $answer['templates'] : [];
    }

    /**
     * @param string[] $variables
     * @param string   $reference sent twice, the first message comes back and no second one goes out
     *
     * @return array id, status, duplicate
     */
    public function send($to, $template, $language, array $variables, $reference)
    {
        $body = ['to' => $to, 'template' => $template, 'language' => $language, 'variables' => array_values($variables), 'reference' => $reference];
        if ($this->from !== '') {
            $body['from'] = $this->from;
        }

        return $this->call('POST', '/messages/template', $body);
    }

    private function call($method, $path, ?array $body = null)
    {
        if ($this->key === '') {
            throw new ApiException(ApiException::ACCOUNT, 'NO_KEY', 'No API key: save it in the module\'s settings.');
        }
        list($status, $raw) = self::$transport ? call_user_func(self::$transport, $method, $path, $body, $this->key) : $this->http($method, $path, $body);
        $answer = json_decode((string) $raw, true);
        if ($status === 0 || $status === 429 || $status >= 500 || ! is_array($answer)) {
            throw new ApiException(ApiException::LATER, $status === 429 ? 'TOO_MANY' : 'NO_ANSWER', self::say($answer, 'ArabyBot did not answer (' . ($status ? 'HTTP ' . $status : 'no connection') . ').'));
        }
        if ($status === 202) {
            throw new ApiException(ApiException::UNCERTAIN, 'UNCERTAIN', self::say($answer, 'WhatsApp stopped answering: the message may have arrived.'));
        }
        if ($status >= 400 || empty($answer['success'])) {
            $code = isset($answer['error_code']) ? (string) $answer['error_code'] : 'HTTP_' . $status;
            $kind = ApiException::REFUSED;
            if (in_array($status, [401, 402], true) || in_array($code, ['API_OFF', 'NOT_IN_PLAN', 'NO_NUMBER', 'NUMBER_NOT_ALLOWED'], true)) {
                $kind = ApiException::ACCOUNT;
            } elseif ($code === 'TEMPLATE_NOT_APPROVED' && isset($answer['template_status']) && $answer['template_status'] === 'PENDING') {
                $kind = ApiException::LATER;
            }

            throw new ApiException($kind, $code, self::say($answer, 'ArabyBot refused the request (' . $code . ').'));
        }

        return $answer;
    }

    private static function say($answer, $else)
    {
        return is_array($answer) && ! empty($answer['message_en']) ? (string) $answer['message_en'] : $else;
    }

    private function http($method, $path, ?array $body = null)
    {
        $headers = ['Authorization: Bearer ' . $this->key, 'Accept: application/json', 'User-Agent: arabybot-whmcs/' . self::VERSION];
        $options = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20];
        if ($body !== null) {
            $headers[]                    = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $ch = curl_init(self::BASE . $path);
        curl_setopt_array($ch, $options + [CURLOPT_HTTPHEADER => $headers]);
        $raw    = curl_exec($ch);
        $status = $raw === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        unset($ch);

        return [$status, (string) $raw];
    }
}
