<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @phpstan-type PublishedPage array{id?: int, draft_version?: int, title: string, slug: string, seo_title?: string|null, seo_description?: string|null, show_in_header?: bool, show_in_footer?: bool, document: array<string, mixed>}
 *
 * @phpstan-import-type Chrome from Site
 * @phpstan-import-type Seo from Site
 *
 * @phpstan-type Snapshot array{name: string, theme: array<string, string>, chrome?: Chrome|null, seo?: Seo|null, css?: string|null, homepage: string, pages: list<PublishedPage>, images: array<string, string>}
 *
 * @property int $id
 * @property Snapshot $snapshot
 */
#[Fillable(['snapshot'])]
class SitePublication extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
