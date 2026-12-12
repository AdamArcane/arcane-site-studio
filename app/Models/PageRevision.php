<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $version
 * @property array<string, mixed> $document
 */
#[Fillable(['version', 'document'])]
class PageRevision extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'document' => 'array'];
    }
}
