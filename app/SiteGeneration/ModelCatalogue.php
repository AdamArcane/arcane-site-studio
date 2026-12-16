<?php

namespace App\SiteGeneration;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Reads which text models the configured OpenAI account can use. */
class ModelCatalogue
{
    /** Model families that cannot write structured text, and dated snapshots. */
    private const UNSUITABLE = '/audio|realtime|image|tts|transcribe|embedding|search|moderation|instruct|codex|oss|vision|translate|whisper|\d{4}-\d{2}-\d{2}|-\d{4}$/';

    /**
     * The provider does not say what a model supports, so this goes by name.
     *
     * @return list<string>
     */
    public function fetch(): array
    {
        $response = Http::withToken((string) config('services.openai.key'))
            ->connectTimeout(8)
            ->timeout(15)
            ->get('https://api.openai.com/v1/models');

        if (! $response->successful()) {
            throw new RuntimeException('The provider did not return a model list.');
        }

        /** @var array<int, array{id?: mixed}> $data */
        $data = (array) $response->json('data', []);
        $ids = collect($data)
            ->pluck('id')
            ->filter(fn (mixed $id): bool => is_string($id)
                && preg_match('/^(gpt-([5-9]|\d{2})|o\d)[a-z0-9.-]*$/D', $id) === 1
                && preg_match(self::UNSUITABLE, $id) === 0)
            ->sortDesc(SORT_NATURAL)
            ->all();
        $ids = array_values(array_filter($ids, is_string(...)));

        if ($ids === []) {
            throw new RuntimeException('The provider returned no usable models.');
        }

        return $ids;
    }
}
