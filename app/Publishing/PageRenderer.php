<?php

namespace App\Publishing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Renders a published page's HTML with the built Node bundle, so search engines
 * and link previews see its content. Returns null when it cannot, and the
 * browser renders the page instead. Needs no running service.
 */
class PageRenderer
{
    /** @param array<string, mixed> $payload */
    public function render(array $payload): ?string
    {
        $node = config('publishing.renderer.node');
        $bundle = config('publishing.renderer.bundle');
        if (! is_string($node) || $node === '' || ! is_string($bundle) || ! is_file($bundle)) {
            return null;
        }

        $input = json_encode($payload, JSON_THROW_ON_ERROR);
        // The key covers everything shown and the build, so nothing needs clearing.
        $key = 'published-html:'.hash('sha256', filemtime($bundle).$input);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        try {
            $result = Process::timeout(10)->input($input)->run([$node, $bundle]);
            $html = $result->successful() ? $result->output() : '';
        } catch (Throwable) {
            $html = '';
        }

        if ($html === '') {
            // Customer content stays out of the log.
            Log::warning('A published page could not be rendered on the server.');
        }
        // Failures are remembered briefly so a broken setup does not start Node on every visit.
        Cache::put($key, $html, $html === '' ? now()->addMinute() : now()->addDay());

        return $html === '' ? null : $html;
    }
}
