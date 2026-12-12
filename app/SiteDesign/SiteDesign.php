<?php

namespace App\SiteDesign;

use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;

class SiteDesign
{
    public const DEFAULT_THEME = [
        'accent' => '#702323',
        'surface' => '#ffffff',
        'headingFont' => 'serif',
        'bodyFont' => 'sans',
    ];

    public const FONTS = ['serif', 'sans', 'mono'];

    /**
     * @param  array<string, mixed>  $document
     * @return array{siteId: int, theme: array<string, string>, images: list<array{id: string, name: string, archived: bool, url: string}>}
     */
    public static function forDocument(Site $site, array $document, bool $editing = false): array
    {
        $ids = self::imageIds($document);
        $images = $site->images()->where(function (Builder $query) use ($ids, $editing): void {
            $query->whereIn('id', $ids);
            if ($editing) {
                $query->orWhereNull('archived_at');
            }
        })->orderBy('name')->get(['id', 'name', 'archived_at']);

        return [
            'siteId' => $site->id,
            'theme' => $site->theme ?? self::DEFAULT_THEME,
            'images' => array_values($images->map(fn ($image) => [
                'id' => $image->id,
                'name' => $image->name,
                'archived' => $image->archived_at !== null,
                'url' => route('site-media.show', [$site, $image], absolute: false),
            ])->all()),
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function imageIds(array $document): array
    {
        return array_values(array_unique(array_filter(
            array_column(array_column($document['content'], 'props'), 'assetId'),
            is_string(...),
        )));
    }
}
