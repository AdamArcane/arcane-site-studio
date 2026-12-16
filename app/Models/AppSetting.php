<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Site-wide operator switches, held in a single row.
 *
 * @property bool $registration_enabled
 * @property string|null $page_model
 * @property string|null $suggestion_model
 * @property list<string>|null $available_models
 */
class AppSetting extends Model
{
    protected $fillable = ['registration_enabled', 'page_model', 'suggestion_model', 'available_models'];

    protected function casts(): array
    {
        return ['registration_enabled' => 'boolean', 'available_models' => 'array'];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], ['registration_enabled' => true]);
    }

    /**
     * The models offered in Admin settings: the list last read from the
     * provider, or the one shipped in config.
     *
     * @return array<string, string> Names by model id.
     */
    public static function availableModels(): array
    {
        $names = (array) config('services.openai.models');
        $ids = self::current()->available_models;

        return $ids === null ? $names : collect($ids)->mapWithKeys(fn (string $id) => [$id => $names[$id] ?? $id])->all();
    }

    /** The model for page generation and page edits. An admin choice wins over the server's. */
    public static function pageModel(): string
    {
        return self::current()->page_model ?: (string) config('services.openai.site_model');
    }

    /** The model for single-field text suggestions. */
    public static function suggestionModel(): string
    {
        return self::current()->suggestion_model ?: (string) config('services.openai.rewrite_model');
    }
}
