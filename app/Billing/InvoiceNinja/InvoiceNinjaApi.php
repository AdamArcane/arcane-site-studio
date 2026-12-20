<?php

namespace App\Billing\InvoiceNinja;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** The Invoice Ninja v5 API, server-side only. Never retry a create automatically. */
class InvoiceNinjaApi
{
    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function item(string $method, string $path, array $parameters = []): array
    {
        $response = $this->request($method, $path, $parameters);
        $data = $response['data'] ?? null;
        if (! is_array($data) || ! is_string($data['id'] ?? null)) {
            throw new InvoiceNinjaException('Invoice Ninja returned an unexpected record.');
        }

        return $data;
    }

    /**
     * All pages, bounded. An incomplete result must never be interpreted as absence.
     *
     * @param  array<string, mixed>  $parameters
     * @return list<array<string, mixed>>
     */
    public function all(string $path, array $parameters = []): array
    {
        $items = [];
        for ($page = 1; $page <= 50; $page++) {
            $result = $this->request('GET', $path, $parameters + ['page' => $page, 'per_page' => 100]);
            $rows = $result['data'] ?? null;
            $pages = data_get($result, 'meta.pagination.total_pages');
            if (! is_array($rows) || ! is_numeric($pages)) {
                throw new InvoiceNinjaException('Invoice Ninja returned incomplete pagination.');
            }
            foreach ($rows as $row) {
                if (! is_array($row) || ! is_string($row['id'] ?? null)) {
                    throw new InvoiceNinjaException('Invoice Ninja returned an unexpected record.');
                }
                $items[] = $row;
            }
            if ($page >= (int) $pages) {
                return $items;
            }
        }

        throw new InvoiceNinjaException('Too many Invoice Ninja records; reconciliation requires review.');
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $parameters = [], array $headers = []): array
    {
        $base = rtrim((string) config('billing.ninja.url'), '/');
        $token = (string) config('billing.ninja.token');
        if (! str_starts_with($base, 'https://') || $token === '') {
            throw new InvoiceNinjaException('Invoice Ninja is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-API-TOKEN' => $token, 'X-Requested-With' => 'XMLHttpRequest'] + $headers)
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(10)
                ->send($method, $base.'/api/v1/'.ltrim($path, '/'), $method === 'GET' ? ['query' => $parameters] : ['json' => $parameters]);
        } catch (ConnectionException) {
            throw new InvoiceNinjaException('Invoice Ninja could not be reached.');
        }

        if (! $response->successful()) {
            throw new InvoiceNinjaException('Invoice Ninja request failed (HTTP '.$response->status().').');
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new InvoiceNinjaException('Invoice Ninja returned an unexpected response.');
        }

        return $data;
    }

    /** Check against the operator-configured portal origin, never a caller-supplied redirect. */
    public function portalLink(string $url): string
    {
        $expected = parse_url((string) config('billing.ninja.portal_url'));
        $actual = parse_url($url);
        if (! is_array($expected) || ! is_array($actual)
            || ($actual['scheme'] ?? null) !== 'https'
            || ($expected['scheme'] ?? null) !== 'https'
            || ($actual['host'] ?? '') !== ($expected['host'] ?? '')
            || ($actual['port'] ?? 443) !== ($expected['port'] ?? 443)
            || isset($actual['user']) || isset($actual['pass'])
            || empty($actual['host'])) {
            throw new InvoiceNinjaException('Invoice Ninja returned an unexpected portal URL.');
        }

        return $url;
    }

    public function id(string $id): string
    {
        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $id) !== 1) {
            throw new InvoiceNinjaException('Invalid Invoice Ninja identifier.');
        }

        return $id;
    }
}
