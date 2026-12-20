<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $reference
 * @property string|null $client_id
 * @property string|null $contact_id
 * @property Carbon|null $creation_attempted_at
 * @property string|null $sync_error
 */
class NinjaBillingAccount extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['client_id', 'contact_id', 'reference'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['creation_attempted_at' => 'datetime'];
    }
}
