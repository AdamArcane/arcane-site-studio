<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $version
 * @property array<string, mixed> $document
 */
#[Fillable(['version', 'document', 'source'])]
class PageRevision extends Model
{
    public const MANUAL = 'manual';

    public const SITE_PROPOSAL = 'site_proposal';

    public const PAGE_EDIT = 'page_edit';

    public const RESTORE = 'restore';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'document' => 'array'];
    }
}
