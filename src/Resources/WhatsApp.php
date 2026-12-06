<?php

declare(strict_types=1);

namespace ArabyBot\Resources;

use ArabyBot\ArabyBotException;
use ArabyBot\Http\Transport;
use ArabyBot\Support\Params;

/**
 * WhatsApp send API — key `abk_…` from «Developer tools» in the ArabyBot dashboard.
 */
final class WhatsApp
{
    /** @var Transport */
    private $transport;

    /** @var string|null */
    private $key;

    public function __construct(Transport $transport, ?string $key)
    {
        $this->transport = $transport;
        $this->key       = $key;
    }

    /**
     * The key's name and the WhatsApp numbers it can send from.
     *
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->call('GET', '/me');
    }

    /**
     * The account's templates with their status, body and a ready request example.
     *
     * @return array<string, mixed>
     */
    public function templates(?string $from = null): array
    {
        return $this->call('GET', '/templates', ['from' => $from]);
    }

    /**
     * Send an approved template.
     *
     * @param array{to: string, template: string, language?: string, variables?: array<mixed>, header?: string, buttons?: array<string>, from?: string, reference?: string} $params
     *
     * @return array<string, mixed> id, status (accepted), duplicate
     */
    public function sendTemplate(array $params): array
    {
        Params::required($params, 'to');
        Params::required($params, 'template');

        return $this->call('POST', '/messages/template', null, $params, ! empty($params['reference']));
    }

    /**
     * Send a text inside the 24 hours after the customer's last message.
     *
     * @param array{to: string, text: string, from?: string, reference?: string} $params
     *
     * @return array<string, mixed>
     */
    public function sendText(array $params): array
    {
        Params::required($params, 'to');
        Params::required($params, 'text');

        return $this->call('POST', '/messages/text', null, $params, ! empty($params['reference']));
    }

    /**
     * Where a message is: accepted, queued, sent, delivered, read or failed.
     *
     * @param int|string $id
     *
     * @return array<string, mixed>
     */
    public function message($id): array
    {
        return $this->call('GET', '/messages/' . Params::segment($id, 'id'));
    }

    /**
     * @param array<string, mixed>|null $query
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $query = null, ?array $body = null, ?bool $idempotent = null): array
    {
        $key = $this->key;

        return $this->transport->request($method, '/api/v1' . $path, $query, $body, static function () use ($key): array {
            if ($key === null || $key === '') {
                throw new ArabyBotException('No WhatsApp send key: pass send_key (abk_…) or set ARABYBOT_SEND_KEY.', 'NO_KEY');
            }

            return ['Authorization' => 'Bearer ' . $key];
        }, true, $idempotent);
    }
}
