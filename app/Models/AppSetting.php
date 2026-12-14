<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Site-wide operator switches, held in a single row.
 *
 * @property bool $registration_enabled
 */
class AppSetting extends Model
{
    protected $fillable = ['registration_enabled'];

    protected function casts(): array
    {
        return ['registration_enabled' => 'boolean'];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], ['registration_enabled' => true]);
    }
}
