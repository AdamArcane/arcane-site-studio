<?php

namespace App\Publishing\Domains;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Cloudflare for SaaS custom hostnames. */
class CloudflareDomainProvider implements DomainProvider
{
    public function __construct(private readonly string $token, private readonly string $zone) {}

    public function add(string $hostname): string
    {
        // An earlier attempt may have registered it without the result being saved.
        $existing = $this->request()->get('custom_hostnames', ['hostname' => $hostname])->throw()->json('result.0.id');

        $id = $existing ?? $this->request()->post('custom_hostnames', [
            'hostname' => $hostname,
            'ssl' => ['method' => 'http', 'type' => 'dv'],
        ])->throw()->json('result.id');

        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Cloudflare did not return a hostname identifier.');
        }

        return $id;
    }

    public function ready(?string $providerId): bool
    {
        if ($providerId === null) {
            return false;
        }

        $result = $this->request()->get('custom_hostnames/'.$providerId)->throw()->json('result');

        return ($result['status'] ?? null) === 'active' && ($result['ssl']['status'] ?? null) === 'active';
    }

    public function remove(string $providerId): void
    {
        $response = $this->request()->delete('custom_hostnames/'.$providerId);

        if ($response->status() !== 404) {
            $response->throw();
        }
    }

    private function request(): PendingRequest
    {
        if ($this->token === '' || $this->zone === '') {
            throw new RuntimeException('Cloudflare custom hostnames are not configured.');
        }

        return Http::baseUrl("https://api.cloudflare.com/client/v4/zones/{$this->zone}")
            ->withToken($this->token)->acceptJson()->timeout(10);
    }
}
