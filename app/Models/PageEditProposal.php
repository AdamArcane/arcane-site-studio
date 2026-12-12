<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $instruction
 * @property string $status
 * @property int $source_version
 * @property array<string, mixed> $source_document
 * @property array<string, mixed>|null $document
 * @property int $version
 */
#[Fillable(['request_key', 'instruction', 'status', 'source_version', 'source_document', 'document'])]
class PageEditProposal extends Model
{
    public const QUEUED = 'queued';

    public const GENERATING = 'generating';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const APPLIED = 'applied';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source_version' => 'integer',
            'source_document' => 'array',
            'document' => 'array',
            'version' => 'integer',
        ];
    }
}
