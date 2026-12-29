# ArabyBot PHP & Laravel SDK

[![CI](https://github.com/arabybot/arabybot-php/actions/workflows/ci.yml/badge.svg)](https://github.com/arabybot/arabybot-php/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/arabybot/arabybot-php.svg)](https://packagist.org/packages/arabybot/arabybot-php)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

The official PHP SDK for [ArabyBot](https://arabybot.com), the Arabic-first platform for selling and serving customers on WhatsApp, Messenger, Instagram and TikTok. It works in any PHP project, and in Laravel it adds a facade, a config file and a **WhatsApp notification channel**.

It covers ArabyBot's three public APIs:

- **WhatsApp send API**: send an approved template or a 24-hour text from your own system, and read each message's status.
- **WhatsApp verification codes (OTP)**: send a one-time code over WhatsApp and verify it.
- **Store API**: read orders and products, change an order's status, add tracking, and update stock and prices. It also checks the store's signed webhooks.

It needs PHP 7.4 or newer with the `curl` and `json` extensions, and has no other dependencies.

```bash
composer require arabybot/arabybot-php
```

## Ready integrations

Finished modules built on the same send API live in [`integrations`](integrations). They are not part of the Composer package.

| For | What it does | Guide |
| --- | --- | --- |
| [WHMCS](integrations/whmcs) | WhatsApp messages about invoices, services, domains and tickets | [arabybot.com/integrations/whmcs](https://arabybot.com/integrations/whmcs?lang=en) |
| [FOSSBilling](integrations/fossbilling) | The same for the open source billing system | [arabybot.com/integrations/fossbilling](https://arabybot.com/integrations/fossbilling?lang=en) |

## Keys

| API | Key | Where to get it |
| --- | --- | --- |
| WhatsApp send | `abk_…` | ArabyBot dashboard → Developer tools |
| Verification codes | public key `ab_otp_…` + secret `sk_otp_…` | ArabyBot dashboard → OTP → your app |
| Store | `abst_…` (read or write) | Store settings → Connect other software → API keys |

Pass the keys to the constructor, or set them as environment variables: `ARABYBOT_SEND_KEY`, `ARABYBOT_OTP_PUBLIC_KEY`, `ARABYBOT_OTP_SECRET` and `ARABYBOT_STORE_KEY`. Keep the keys on your server.

```php
use ArabyBot\ArabyBot;

$arabybot = new ArabyBot([
    'send_key'       => getenv('ARABYBOT_SEND_KEY'),
    'store_key'      => getenv('ARABYBOT_STORE_KEY'),
    'otp_public_key' => getenv('ARABYBOT_OTP_PUBLIC_KEY'),
    'otp_secret'     => getenv('ARABYBOT_OTP_SECRET'),
]);
```

## WhatsApp send API

### Send a template

```php
$sent = $arabybot->whatsapp->sendTemplate([
    'to'        => '966501234567',
    'template'  => 'order_shipped',
    'language'  => 'ar',
    'variables' => ['Sara', '1042'],
    'reference' => 'order-1042-shipped',
]);

echo $sent['id'], ' ', $sent['status']; // 9183 accepted
```

`reference` is your own id for the message, up to 100 characters. If you send the same reference again, you get the first message back (`duplicate: true`) and no second message goes out. With a reference, the SDK can also safely try again after a lost answer.

### Send a text, list templates, check a message

```php
// Only inside the 24 hours after the customer's last message.
$arabybot->whatsapp->sendText(['to' => '201001234567', 'text' => 'Your order is on its way.']);

$templates = $arabybot->whatsapp->templates()['templates'];
// [['name' => …, 'language' => …, 'category' => …, 'status' => …, 'body' => …, 'example' => …], …]

$status = $arabybot->whatsapp->message($sent['id'])['status'];
// accepted | queued | sent | delivered | read | failed

$me = $arabybot->whatsapp->me(); // the key's name and the numbers it can send from
```

## Verification codes (OTP)

```php
use ArabyBot\ArabyBotException;

$requestId = $arabybot->otp->send(['phone' => '966501234567', 'lang' => 'ar'])['request_id'];

try {
    $arabybot->otp->verify($requestId, '482913');
    // verified
} catch (ArabyBotException $e) {
    if ($e->getErrorCode() === 'invalid_code') {
        echo 'Tries left: ', $e->getAttemptsRemaining();
    } else {
        throw $e;
    }
}

$arabybot->otp->resend($requestId);
$arabybot->otp->status($requestId); // pending | verified | expired | consumed | failed
$arabybot->otp->ping();             // the app behind the key
```

When the secret is given, every request is signed (`X-Signature: sha256=…`). This matches the app's «Sign requests» setting. The SDK never retries a code limit (`cooldown`, `rate_limit_phone`) on its own: you get the exception with `getRetryAfter()` and decide what to tell the person.

Every field, limit and refusal: the [WhatsApp OTP API](https://arabybot.com/guides/whatsapp-otp-api?lang=en) guide. A whole phone login for Laravel, with its pages: [Laravel WhatsApp OTP](https://arabybot.com/integrations/laravel?lang=en). The same for a site in plain PHP on ordinary hosting: [WhatsApp OTP in PHP](https://arabybot.com/integrations/php?lang=en). Codes can go out from ArabyBot's shared number, with no monthly fee and no Meta account; [how that compares with other WhatsApp OTP providers](https://arabybot.com/guides/whatsapp-otp-providers?lang=en).

## Store API

```php
$store = $arabybot->store->info();

// One page (50 orders, newest first) …
$page = $arabybot->store->orders(['status' => 'new', 'since' => '2026-12-01']);
// $page['orders'], $page['has_more']

// … or every matching order, page after page.
foreach ($arabybot->store->eachOrder(['status' => 'confirmed']) as $order) {
    echo $order['number'], ' ', $order['total'], ' ', $order['currency'], PHP_EOL;
}

$order = $arabybot->store->order('1042')['order'];

// These need a key with write access.
$arabybot->store->updateOrderStatus('1042', ['status' => 'shipped', 'note' => 'Sent with Aramex']);
$arabybot->store->addTracking('1042', ['carrier' => 'Aramex', 'number' => '3456789012', 'url' => 'https://track.example.com/3456789012']);

foreach ($arabybot->store->eachProduct() as $product) {
    echo $product['id'], ' ', $product['name'], ' ', $product['stock'], PHP_EOL;
}
$arabybot->store->updateStock(311, ['delta' => -2]);                    // or ['stock' => 40]
$arabybot->store->updateStock(311, ['stock' => 12, 'variant_id' => 87]); // a product with sizes
$arabybot->store->updatePrice(311, ['price' => 249, 'compare_at_price' => 299]);
```

Order statuses are `new`, `confirmed`, `preparing`, `shipped`, `delivered`, `returned` and `cancelled` (`ArabyBot\Resources\Store::ORDER_STATUSES`).

## Webhooks

The store sends `order.created` and `order.updated` to the addresses you add in its settings. Each request is signed with that webhook's secret. Check the signature against the **raw** body:

```php
use ArabyBot\ArabyBotException;
use ArabyBot\Webhook;

try {
    $event = Webhook::verifyStore(file_get_contents('php://input'), getenv('ARABYBOT_WEBHOOK_SECRET'), getallheaders());
} catch (ArabyBotException $e) {
    http_response_code(400);
    exit;
}

if ($event['event'] === 'order.created') {
    // $event['order']: number, status, total, currency, items, …
}
http_response_code(200);
```

`verifyStore` refuses a timestamp older than 5 minutes; change that with the `$tolerance` argument (seconds, 0 turns it off). `Webhook::verifyOtp()` checks the `otp.verified` event an OTP app sends to its webhook address, signed with the app secret.

## Laravel

The service provider and the `ArabyBot` facade are registered on their own. Add the keys to `.env`:

```dotenv
ARABYBOT_SEND_KEY=abk_…
ARABYBOT_OTP_PUBLIC_KEY=ab_otp_…
ARABYBOT_OTP_SECRET=sk_otp_…
ARABYBOT_STORE_KEY=abst_…
ARABYBOT_WEBHOOK_SECRET=…
```

To change the defaults, publish the config file: `php artisan vendor:publish --tag=arabybot-config`.

```php
use ArabyBot\Laravel\Facades\ArabyBot;

ArabyBot::whatsapp()->sendTemplate(['to' => '966501234567', 'template' => 'welcome', 'language' => 'ar']);
ArabyBot::otp()->send(['phone' => '966501234567']);

// or inject it
public function __construct(\ArabyBot\ArabyBot $arabybot) { … }
```

### WhatsApp notifications

```php
use ArabyBot\Laravel\Notifications\ArabyBotMessage;
use Illuminate\Notifications\Notification;

class OrderShipped extends Notification
{
    public function __construct(private Order $order) {}

    public function via($notifiable): array
    {
        return ['arabybot'];
    }

    public function toArabyBot($notifiable): ArabyBotMessage
    {
        return ArabyBotMessage::template('order_shipped')
            ->language('ar')
            ->variables([$notifiable->name, $this->order->number])
            ->reference('order-' . $this->order->id . '-shipped');
    }
}
```

The channel sends to the number from `routeNotificationForArabybot()` on the notifiable (or `routeNotificationForWhatsapp()`, or its `whatsapp` or `phone` attribute):

```php
class User extends Authenticatable
{
    use Notifiable;

    public function routeNotificationForArabybot($notification): ?string
    {
        return $this->phone; // with the country code, e.g. 966501234567
    }
}

$user->notify(new OrderShipped($order));

// or to any number
Notification::route('arabybot', '966501234567')->notify(new OrderShipped($order));
```

`toArabyBot()` can also return `ArabyBotMessage::text('…')` (inside the 24-hour window) or a plain string. `->from('…')` picks the sending number when the key has more than one; `ARABYBOT_FROM` sets a default.

### Receiving store webhooks in Laravel

```php
use ArabyBot\ArabyBotException;
use ArabyBot\Webhook;
use Illuminate\Http\Request;

Route::post('/arabybot/orders', function (Request $request) {
    try {
        $event = Webhook::verifyStore($request->getContent(), config('arabybot.webhook_secret'), $request->headers->all());
    } catch (ArabyBotException $e) {
        abort(400);
    }
    // dispatch a job with $event …
    return response()->noContent();
});
```

Exclude the route from CSRF protection.

## Errors

Every failure throws `ArabyBot\ArabyBotException`:

```php
try {
    $arabybot->whatsapp->sendTemplate(['to' => '966501234567', 'template' => 'welcome']);
} catch (ArabyBotException $e) {
    $e->getStatus();     // 409
    $e->getErrorCode();  // 'TEMPLATE_NOT_APPROVED'
    $e->getMessage();    // a readable explanation
    $e->getRetryAfter(); // seconds, when ArabyBot asked you to wait
    $e->getBody();       // the full answer
}
```

Common codes:
- `NO_KEY`, `INVALID_KEY` and `unauthorized`: the key is missing or wrong.
- `NOT_IN_PLAN`: the account's plan does not include this API.
- `MONTHLY_LIMIT`: the plan's sending limit is used up.
- `TEMPLATE_NOT_FOUND` and `TEMPLATE_NOT_APPROVED`: a problem with the template.
- `read_only_key`: a store key without write access tried to change something.
- `transition_not_allowed`: that order status change is not allowed.
- `TIMEOUT` and `NETWORK`: no answer arrived.
- `BAD_RESPONSE`: the answer was not JSON.

## Retries and limits

The SDK waits and tries again after a `429` when the wait is 60 seconds or less (`max_retry_wait`). It also tries again after a lost answer or a `502`/`503`/`504`, but only for reads and for sends that carry a `reference`. It never repeats anything else, so a message or an order change is never sent twice. The send API allows 600 requests a minute per key, and the store API allows 120.

```php
new ArabyBot(['timeout' => 15000, 'max_retries' => 3, 'max_retry_wait' => 30, 'app_info' => 'my-shop/2.1']);
```

`timeout` is in milliseconds. The `http` option takes any callable `(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array{status, headers, body}` in place of the built-in cURL client, for tests or for your own HTTP stack.

## Other languages

- Node.js: [`@arabybot/sdk`](https://www.npmjs.com/package/@arabybot/sdk) ([source](https://github.com/arabybot/arabybot-node))
- n8n: [`n8n-nodes-arabybot`](https://www.npmjs.com/package/n8n-nodes-arabybot) ([source](https://github.com/arabybot/n8n-nodes-arabybot))
- OpenAPI: [send](https://arabybot.com/openapi-send.json), [OTP](https://arabybot.com/openapi.json), [store](https://arabybot.com/openapi-store.json)

## Documentation

- Developers: https://arabybot.com/developers
- Send a WhatsApp template: https://arabybot.com/guides/api-send-whatsapp-template
- WhatsApp OTP API: https://arabybot.com/guides/whatsapp-otp-api
- Store API (orders): https://arabybot.com/guides/store-api-orders
- Store webhooks: https://arabybot.com/guides/store-webhooks
- Support: support@arabybot.com

---

<div dir="rtl">

## بالعربي

الحزمة الرسمية لعربي بوت على PHP و Laravel. تبعت منها قوالب ورسائل واتساب من نظامك، وأكواد التحقق على واتساب، وتقرأ طلبات متجرك ومنتجاته وتحدّث الحالة والشحن والمخزون والسعر. وكمان بتتأكد من توقيع تنبيهات المتجر.

في Laravel بتشتغل لوحدها أول ما تنزّلها، ومعاها قناة إشعارات واتساب: أي إشعار في مشروعك يقدر يروح للعميل على واتساب بسطرين.

```bash
composer require arabybot/arabybot-php
```

المفاتيح بتطلّعها من لوحة عربي بوت: «أدوات المطورين» لمفتاح الإرسال، وتطبيق «أكواد التحقق» للمفتاح العام والسر، وإعدادات المتجر لمفتاح المتجر.

الشرح الكامل في صفحة المطورين: https://arabybot.com/developers

</div>

## License

MIT
