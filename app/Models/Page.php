<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed> $content
 * @property string|null $seo_title
 * @property string|null $seo_description
 */
#[Fillable(['title', 'slug', 'content', 'seo_title', 'seo_description'])]
class Page extends Model
{
    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return HasMany<PageEditProposal, $this> */
    public function editProposals(): HasMany
    {
        return $this->hasMany(PageEditProposal::class);
    }

    /** @return HasMany<PageRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array', 'draft_version' => 'integer'];
    }
}
