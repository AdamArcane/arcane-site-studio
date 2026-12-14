<?php

namespace App\Jobs;

use App\Publishing\Domains\DomainProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RemoveCustomHostname implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $providerId) {}

    public function handle(DomainProvider $provider): void
    {
        $provider->remove($this->providerId);
    }
}
