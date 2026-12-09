<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ShopifyService
{
    private function cacheKey(): string { return 'shopify_access_token_'.sha1(strtolower((string) config('services.shopify.store_domain'))); }

    private function validateConfiguration(): string
    {
        if (! config('services.shopify.enabled')) throw new RuntimeException('Shopify integration is disabled.');
        $domain = strtolower(trim((string) config('services.shopify.store_domain')));
        if (! preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $domain)) throw new RuntimeException('Shopify store domain must be a valid .myshopify.com domain.');
        if (! filled(config('services.shopify.client_id'))) throw new RuntimeException('Shopify client ID is not configured.');
        if (! filled(config('services.shopify.client_secret'))) throw new RuntimeException('Shopify client secret is not configured.');
        return $domain;
    }

    public function getAccessToken(): string
    {
        $domain = $this->validateConfiguration();
        $key = $this->cacheKey();
        $token = Cache::get($key);
        if (is_string($token) && $token !== '') return $token;
        return Cache::lock($key.':lock', 30)->block(10, function () use ($key, $domain): string {
            $token = Cache::get($key);
            if (is_string($token) && $token !== '') return $token;
            try {
                $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(15)
                    ->post('https://'.$domain.'/admin/oauth/access_token', [
                        'grant_type' => 'client_credentials', 'client_id' => config('services.shopify.client_id'),
                        'client_secret' => config('services.shopify.client_secret'),
                    ]);
                if (! $response->successful()) throw new RuntimeException('Shopify rejected the client credentials grant. Confirm the app and store belong to the same Shopify organization; otherwise a different authentication method is required.');
                $body = $response->json();
                if (! is_array($body) || ! is_string($body['access_token'] ?? null) || ($body['access_token'] ?? '') === '' || ! is_numeric($body['expires_in'] ?? null)) throw new RuntimeException('Shopify returned an invalid token response.');
                $ttl = max(1, (int) $body['expires_in'] - 300);
                Cache::put($key, $body['access_token'], now()->addSeconds($ttl));
                Log::info('Shopify access token generated and cached.', ['expires_in' => (int) $body['expires_in']]);
                return $body['access_token'];
            } catch (\Throwable $e) {
                Log::warning('Shopify access token generation failed.', ['error' => class_basename($e)]);
                throw $e instanceof RuntimeException ? $e : new RuntimeException('Shopify authentication request failed or timed out.');
            }
        });
    }

    public function clearAccessToken(): void { Cache::forget($this->cacheKey()); }

    public function getGraphqlClient(array $payload): array
    {
        $domain = $this->validateConfiguration();
        $url = 'https://'.$domain.'/admin/api/'.config('services.shopify.api_version', '2026-10').'/graphql.json';
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = $this->getAccessToken();
            try {
                $response = Http::withHeaders(['X-Shopify-Access-Token' => $token, 'Accept' => 'application/json'])->connectTimeout(5)->timeout(20)->post($url, $payload);
            } catch (\Throwable $e) {
                Log::warning('Shopify GraphQL request failed.', ['error' => class_basename($e)]);
                throw new RuntimeException('Shopify GraphQL request failed or timed out.');
            }
            if ($response->status() === 401 && $attempt === 0) {
                $this->clearAccessToken();
                Log::notice('Shopify access token rejected; refreshing and retrying once.');
                continue;
            }
            if (! $response->successful()) {
                Log::warning('Shopify GraphQL request returned an HTTP error.', ['status' => $response->status()]);
                throw new RuntimeException($response->status() === 401 ? 'Shopify authentication failed after token refresh.' : ($response->status() === 429 ? 'Shopify rate limit exceeded.' : 'Shopify returned an HTTP error.'));
            }
            $body = $response->json();
            if (! is_array($body)) throw new RuntimeException('Shopify returned invalid JSON.');
            if (! empty($body['errors'])) {
                Log::warning('Shopify GraphQL query returned errors.', ['error_count' => count($body['errors'])]);
                throw new RuntimeException('Shopify GraphQL query failed.');
            }
            return $body;
        }
        throw new RuntimeException('Shopify authentication failed.');
    }

    public function orders(string $start, string $end): array
    {
        $query = <<<'GRAPHQL'
query DailyOrders($cursor: String, $query: String!) {
  orders(first: 100, after: $cursor, query: $query, sortKey: CREATED_AT) {
    pageInfo { hasNextPage endCursor }
    nodes {
      id name createdAt currencyCode displayFinancialStatus displayFulfillmentStatus paymentGatewayNames
      totalPriceSet { shopMoney { amount currencyCode } } subtotalPriceSet { shopMoney { amount currencyCode } }
      totalDiscountsSet { shopMoney { amount currencyCode } } totalRefundedSet { shopMoney { amount currencyCode } }
      lineItems(first: 100) { nodes { title variantTitle quantity discountedTotalSet { shopMoney { amount currencyCode } } originalTotalSet { shopMoney { amount currencyCode } } } }
    }
  }
}
GRAPHQL;
        $filter = 'created_at:>='.$start.' created_at:<'.$end;
        $orders = []; $cursor = null;
        do {
            $body = $this->getGraphqlClient(['query' => $query, 'variables' => ['cursor' => $cursor, 'query' => $filter]]);
            $connection = data_get($body, 'data.orders');
            if (! is_array($connection)) throw new RuntimeException('Shopify response did not contain orders.');
            $orders = [...$orders, ...($connection['nodes'] ?? [])];
            $page = $connection['pageInfo'] ?? [];
            $cursor = ($page['hasNextPage'] ?? false) ? ($page['endCursor'] ?? null) : null;
            if (($page['hasNextPage'] ?? false) && ! $cursor) throw new RuntimeException('Shopify pagination cursor is missing.');
        } while ($cursor !== null);
        return $orders;
    }
}
