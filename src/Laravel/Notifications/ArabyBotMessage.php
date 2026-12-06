<?php

declare(strict_types=1);

namespace ArabyBot\Laravel\Notifications;

/**
 * What a notification sends over WhatsApp: an approved template, or a text inside the customer's 24-hour window.
 *
 * ```php
 * public function toArabyBot($notifiable): ArabyBotMessage
 * {
 *     return ArabyBotMessage::template('order_shipped')
 *         ->language('ar')
 *         ->variables([$notifiable->name, $this->order->number])
 *         ->reference('order-' . $this->order->id . '-shipped');
 * }
 * ```
 */
final class ArabyBotMessage
{
    /** @var string|null */
    private $template;

    /** @var string|null */
    private $text;

    /** @var array<string, mixed> */
    private $params = [];

    private function __construct()
    {
    }

    public static function template(string $name): self
    {
        $m           = new self();
        $m->template = $name;

        return $m;
    }

    public static function text(string $body): self
    {
        $m       = new self();
        $m->text = $body;

        return $m;
    }

    /** The template's language code, e.g. ar, en, en_US. */
    public function language(string $code): self
    {
        $this->params['language'] = $code;

        return $this;
    }

    /**
     * Values for the template's {{1}}, {{2}}, … in order.
     *
     * @param array<int, string|int|float> $values
     */
    public function variables(array $values): self
    {
        $this->params['variables'] = array_values($values);

        return $this;
    }

    /** The header value of a template with a media or text header (a link for an image, video or document). */
    public function header(string $value): self
    {
        $this->params['header'] = $value;

        return $this;
    }

    /**
     * The values of the template's dynamic URL buttons, in order.
     *
     * @param array<int, string> $values
     */
    public function buttons(array $values): self
    {
        $this->params['buttons'] = array_values($values);

        return $this;
    }

    /** The sending number, when the key can send from more than one. */
    public function from(string $phone): self
    {
        $this->params['from'] = $phone;

        return $this;
    }

    /** Your own id for this message: the same reference is never sent twice. */
    public function reference(string $reference): self
    {
        $this->params['reference'] = $reference;

        return $this;
    }

    /** Send to this phone instead of the notifiable's own number. */
    public function to(string $phone): self
    {
        $this->params['to'] = $phone;

        return $this;
    }

    public function isTemplate(): bool
    {
        return $this->template !== null;
    }

    /**
     * The send API body for this message.
     *
     * @return array<string, mixed>
     */
    public function toArray(string $to, ?string $defaultFrom = null): array
    {
        $body = ['to' => $this->params['to'] ?? $to];
        if ($this->template !== null) {
            $body['template'] = $this->template;
        } else {
            $body['text'] = (string) $this->text;
        }
        foreach ($this->params as $key => $value) {
            if ($key !== 'to') {
                $body[$key] = $value;
            }
        }
        if (! isset($body['from']) && $defaultFrom !== null && $defaultFrom !== '') {
            $body['from'] = $defaultFrom;
        }
        if ($this->template === null) {
            // a text takes no template fields
            unset($body['language'], $body['variables'], $body['header'], $body['buttons']);
        }

        return $body;
    }
}
