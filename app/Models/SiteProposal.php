<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $site_id
 * @property string $brief
 * @property string $status
 * @property int $version
 * @property array<string, array{id: int, title: string, version: int}> $source_pages
 * @property list<array{title: string, slug: string, document: array<string, mixed>, saved_page_id?: int}>|null $pages
 */
#[Fillable(['idempotency_key', 'brief', 'status', 'source_pages', 'pages', 'version'])]
class SiteProposal extends Model
{
    public const QUEUED = 'queued';

    public const GENERATING = 'generating';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const APPLIED = 'applied';

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['source_pages' => 'array', 'pages' => 'array', 'version' => 'integer'];
    }
}
