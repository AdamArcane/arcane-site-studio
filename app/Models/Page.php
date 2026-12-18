<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An archived page is soft deleted, so ordinary queries and route bindings skip
 * it. Use forceDelete() to remove a page permanently.
 *
 * @property array<string, mixed> $content
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property bool $show_in_header
 * @property bool $show_in_footer
 */
#[Fillable(['title', 'slug', 'content', 'seo_title', 'seo_description', 'show_in_header', 'show_in_footer'])]
class Page extends Model
{
    use SoftDeletes;

    public const DELETED_AT = 'archived_at';

    /** A new page has these before it is read back from the database. */
    protected $attributes = ['show_in_header' => true, 'show_in_footer' => false];

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return HasMany<AssistantMessage, $this> */
    public function assistantMessages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class);
    }

    /** @return HasMany<PageRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array', 'draft_version' => 'integer', 'show_in_header' => 'boolean', 'show_in_footer' => 'boolean'];
    }
}
