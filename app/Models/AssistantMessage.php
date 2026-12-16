<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $site_id
 * @property int $page_id
 * @property string $request_key
 * @property string $message
 * @property string|null $block_id
 * @property bool $can_edit
 * @property string $status
 * @property string|null $reply
 * @property array<string, mixed>|null $source_document
 * @property array<string, mixed>|null $document
 * @property Carbon|null $applied_at
 * @property array<string, mixed>|null $outcome
 * @property Carbon $created_at
 * @property Site $site
 * @property Page|null $page Null while the page is archived.
 */
#[Fillable(['site_id', 'request_key', 'message', 'block_id', 'can_edit', 'status', 'reply', 'source_document', 'document', 'applied_at', 'outcome'])]
class AssistantMessage extends Model
{
    public const QUEUED = 'queued';

    public const GENERATING = 'generating';

    public const READY = 'ready';

    public const FAILED = 'failed';

    /** A turn still unfinished after this long has lost its worker. */
    public const STALE_MINUTES = 5;

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'can_edit' => 'boolean',
            'source_document' => 'array',
            'document' => 'array',
            'applied_at' => 'datetime',
            'outcome' => 'array',
        ];
    }
}
