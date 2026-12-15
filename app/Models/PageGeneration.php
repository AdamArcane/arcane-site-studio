<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to write one page with AI. The finished page is saved as an
 * ordinary private draft, so there is nothing to review or apply here.
 *
 * @property int $id
 * @property int $site_id
 * @property int|null $page_id
 * @property string $idempotency_key
 * @property string $title
 * @property string $slug
 * @property string|null $instruction
 * @property string $status
 */
#[Fillable(['idempotency_key', 'title', 'slug', 'instruction', 'status', 'page_id'])]
class PageGeneration extends Model
{
    public const QUEUED = 'queued';

    public const GENERATING = 'generating';

    public const READY = 'ready';

    public const FAILED = 'failed';

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class)->withTrashed();
    }
}
