<?php

declare(strict_types=1);

namespace ArabyBot\Resources;

use ArabyBot\ArabyBotException;
use ArabyBot\Http\Transport;
use ArabyBot\Support\Params;

/**
 * Store API — key `abst_…` (read or write) from the store settings.
 */
final class Store
{
    /** Order statuses ArabyBot uses. */
    public const ORDER_STATUSES = ['new', 'confirmed', 'preparing', 'shipped', 'delivered', 'returned', 'cancelled'];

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
     * The store's name, currency, country, status and address. Also a key test.
     *
     * @return array<string, mixed>
     */
    public function info(): array
    {
        return $this->call('GET', '/store');
    }

    /**
     * One page of orders, newest first, 50 a page.
     *
     * @param array{status?: string, since?: string, page?: int} $params
     *
     * @return array<string, mixed> orders, has_more
     */
    public function orders(array $params = []): array
    {
        return $this->call('GET', '/orders', [
            'status' => $params['status'] ?? null,
            'since'  => $params['since'] ?? null,
            'page'   => $params['page'] ?? null,
        ]);
    }

    /**
     * Every order matching the filter, page after page.
     *
     * @param array{status?: string, since?: string} $params
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function eachOrder(array $params = []): \Generator
    {
        for ($page = 1; $page <= 1000; $page++) {
            $res = $this->orders(['status' => $params['status'] ?? null, 'since' => $params['since'] ?? null, 'page' => $page]);
            foreach ($res['orders'] ?? [] as $order) {
                yield $order;
            }
            if (empty($res['has_more'])) {
                return;
            }
        }
    }

    /**
     * One order by its number.
     *
     * @param int|string $number
     *
     * @return array<string, mixed>
     */
    public function order($number): array
    {
        return $this->call('GET', '/orders/' . Params::segment($number, 'number'));
    }

    /**
     * Move an order to another status (write key).
     *
     * @param int|string $number
     * @param array{status: string, note?: string} $params
     *
     * @return array<string, mixed>
     */
    public function updateOrderStatus($number, array $params): array
    {
        Params::required($params, 'status');

        return $this->call('POST', '/orders/' . Params::segment($number, 'number') . '/status', null, $params);
    }

    /**
     * Add shipping tracking to an order (write key).
     *
     * @param int|string $number
     * @param array{carrier?: string, number?: string, url?: string} $params
     *
     * @return array<string, mixed>
     */
    public function addTracking($number, array $params): array
    {
        return $this->call('POST', '/orders/' . Params::segment($number, 'number') . '/tracking', null, $params);
    }

    /**
     * One page of products with their variants and stock, 100 a page.
     *
     * @return array<string, mixed> products, has_more
     */
    public function products(?int $page = null): array
    {
        return $this->call('GET', '/products', ['page' => $page]);
    }

    /**
     * Every product, page after page.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function eachProduct(): \Generator
    {
        for ($page = 1; $page <= 1000; $page++) {
            $res = $this->products($page);
            foreach ($res['products'] ?? [] as $product) {
                yield $product;
            }
            if (empty($res['has_more'])) {
                return;
            }
        }
    }

    /**
     * Set a product's stock, or change it by a difference (write key).
     *
     * @param int|string $productId
     * @param array{stock?: int, delta?: int, variant_id?: int} $params
     *
     * @return array<string, mixed>
     */
    public function updateStock($productId, array $params): array
    {
        if (! array_key_exists('stock', $params) && ! array_key_exists('delta', $params)) {
            throw new ArabyBotException('stock or delta is required.', 'MISSING_PARAMETER');
        }

        return $this->call('POST', '/products/' . Params::segment($productId, 'productId') . '/stock', null, $params);
    }

    /**
     * Set a product's (or one variant's) price (write key).
     *
     * @param int|string $productId
     * @param array{price: int|float|string, compare_at_price?: int|float|null, variant_id?: int} $params
     *
     * @return array<string, mixed>
     */
    public function updatePrice($productId, array $params): array
    {
        Params::required($params, 'price');

        return $this->call('POST', '/products/' . Params::segment($productId, 'productId') . '/price', null, $params);
    }

    /**
     * @param array<string, mixed>|null $query
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $query = null, ?array $body = null): array
    {
        $key = $this->key;

        return $this->transport->request($method, '/store_api/v1' . $path, $query, $body, static function () use ($key): array {
            if ($key === null || $key === '') {
                throw new ArabyBotException('No store key: pass store_key (abst_…) or set ARABYBOT_STORE_KEY.', 'NO_KEY');
            }

            return ['Authorization' => 'Bearer ' . $key];
        });
    }
}
