<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Laravel\Passkeys\Passkeys;
use Symfony\Component\HttpFoundation\Response;

class UsePasskeyOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('passkey.*') || $request->routeIs('passkey.destroy')) {
            return $next($request);
        }

        $origins = Passkeys::allowedOrigins();
        $origin = $request->getSchemeAndHttpHost();

        if (! in_array($origin, $origins, true)) {
            // TLS may terminate at a proxy. Select only from configured origins
            // and let WebAuthn validate the browser's signed origin.
            $matches = array_values(array_filter($origins, fn (string $allowed) => Request::create($allowed)->getHttpHost() === $request->getHttpHost()));
            abort_unless(count($matches) === 1, 403, 'Passkeys are unavailable at this address.');

            $origin = $matches[0];
        }

        $relyingPartyId = Passkeys::relyingPartyId();
        Config::set([
            'passkeys.relying_party_id' => parse_url($origin, PHP_URL_HOST),
            'passkeys.allowed_origins' => [$origin],
        ]);

        try {
            return $next($request);
        } finally {
            Config::set([
                'passkeys.relying_party_id' => $relyingPartyId,
                'passkeys.allowed_origins' => $origins,
            ]);
        }
    }
}
