<?php

namespace App\Builder;

use App\Models\Page;
use App\Rules\PuckDocument;

class DraftHistory
{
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
        $lockedPage->content = PuckDocument::forEditor($document);
        $lockedPage->draft_version++;
        $lockedPage->save();
    }
}
