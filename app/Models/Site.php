<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property array<string, string>|null $theme
 */
#[Fillable(['name'])]
class Site extends Model
{
    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /** @return HasMany<SiteProposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(SiteProposal::class);
    }

    /** @return HasMany<SiteImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(SiteImage::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['theme' => 'array'];
    }
}
