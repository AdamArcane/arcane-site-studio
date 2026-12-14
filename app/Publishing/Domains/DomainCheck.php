<?php

namespace App\Publishing\Domains;

use App\Models\SiteDomain;
use App\Publishing\CustomDomains;
use App\Publishing\PublishingHost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Moves a domain from requested, to owned, to serving visitors over HTTPS. */
class DomainCheck
{
    /** The path that shows a hostname reaches this installation over HTTPS. */
    public const PATH = '.well-known/arcane-domain';

    public function __construct(private readonly DnsLookup $dns, private readonly DomainProvider $provider) {}

    public function run(SiteDomain $domain): void
    {
        $record = CustomDomains::TXT_LABEL.'.'.$domain->hostname;

        if ($domain->status === SiteDomain::PENDING) {
            if (! in_array($domain->token, $this->dns->txt($record), true)) {
                $this->save($domain, SiteDomain::PENDING, 'The TXT record is not visible yet. DNS changes can take a while.');

                return;
            }

            $this->claim($domain);
        }

        try {
            if ($domain->provider_id === null) {
                $domain->forceFill(['provider_id' => $this->provider->add($domain->hostname)])->save();
            }
            $ready = $this->provider->ready($domain->provider_id) && $this->reaches($domain);
        } catch (Throwable $exception) {
            report($exception);
            $ready = false;
        }

        if ($ready) {
            $this->save($domain, SiteDomain::ACTIVE, null);

            return;
        }

        // A working domain stays connected through a brief failure.
        if ($domain->status !== SiteDomain::ACTIVE) {
            $this->save($domain, SiteDomain::SECURING, 'HTTPS is not ready yet. Check the CNAME record, then try again in a few minutes.');
        }
    }

    /** Current control of DNS outranks another website's earlier claim. */
    private function claim(SiteDomain $domain): void
    {
        DB::transaction(function () use ($domain): void {
            SiteDomain::query()->where('claimed_hostname', $domain->hostname)->whereKeyNot($domain->id)
                ->update(['claimed_hostname' => null, 'status' => SiteDomain::PENDING, 'provider_id' => null]);
            $domain->forceFill([
                'claimed_hostname' => $domain->hostname,
                'status' => SiteDomain::SECURING,
                'problem' => null,
            ])->save();
        }, 3);
    }

    private function reaches(SiteDomain $domain): bool
    {
        // The owner controls this DNS, so never request a private or reserved address.
        $addresses = $this->dns->addresses($domain->hostname);
        $public = array_filter($addresses, static fn (string $address): bool => filter_var(
            $address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false);

        if ($addresses === [] || count($public) !== count($addresses)) {
            return false;
        }

        $response = Http::withoutRedirecting()->timeout(8)
            ->get(PublishingHost::origin($domain->hostname).'/'.self::PATH);

        return $response->status() === 200 && hash_equals($domain->token, trim($response->body()));
    }

    private function save(SiteDomain $domain, string $status, ?string $problem): void
    {
        $domain->forceFill(['status' => $status, 'problem' => $problem])->save();
    }
}
