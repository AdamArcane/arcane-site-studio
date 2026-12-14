<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tokens the AI provider reported for one call. Holds no prompt or output.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $site_id
 * @property string|null $request_key
 * @property string $operation
 * @property string $model
 * @property int $input_tokens
 * @property int $cached_input_tokens Included in input_tokens.
 * @property int $output_tokens
 * @property int $reasoning_tokens Included in output_tokens.
 */
#[Fillable(['user_id', 'site_id', 'request_key', 'operation', 'model', 'input_tokens', 'cached_input_tokens', 'output_tokens', 'reasoning_tokens'])]
class AiUsageRecord extends Model
{
    public const UPDATED_AT = null;

    /** Hidden context key naming the account, website and request behind a call. */
    public const CONTEXT = 'ai_usage';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'site_id' => 'integer',
            'input_tokens' => 'integer',
            'cached_input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
        ];
    }
}
