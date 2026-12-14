<?php

namespace App\Builder;

use App\Models\Page;
use App\Models\PageRevision;
use App\Rules\PuckDocument;

class DraftHistory
{
    /** Autosaves this close to the start of an editing session share its revision. */
    public const SESSION_MINUTES = 10;

    /**
     * Save editor changes, keeping one revision of the draft as it was before each session.
     *
     * @param  array<string, mixed>  $document
     */
    public static function autosave(Page $lockedPage, array $document): void
    {
        $latest = $lockedPage->revisions()->latest('id')->first(['id', 'source', 'created_at']);

        // Publishing ends a session so that the published draft stays recoverable.
        $continuesSession = $latest !== null
            && $latest->source === PageRevision::MANUAL
            && $latest->created_at?->gt(now()->subMinutes(self::SESSION_MINUTES))
            && ! $lockedPage->site->publications()->where('created_at', '>=', $latest->created_at)->exists();

        if ($continuesSession) {
            self::write($lockedPage, $document);
        } else {
            self::replace($lockedPage, $document, PageRevision::MANUAL);
        }
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public static function replace(Page $lockedPage, array $document, string $source): void
    {
        $lockedPage->revisions()->create([
            'version' => $lockedPage->draft_version,
            'document' => $lockedPage->content,
            'source' => $source,
        ]);
        self::write($lockedPage, $document);
    }

    /** @param array<string, mixed> $document */
    private static function write(Page $lockedPage, array $document): void
    {
        $lockedPage->content = PuckDocument::forEditor($document);
        $lockedPage->draft_version++;
        $lockedPage->save();
    }
}
