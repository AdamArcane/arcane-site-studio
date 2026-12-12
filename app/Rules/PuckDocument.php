<?php

namespace App\Rules;

use App\Builder\BlockSchema;
use App\Models\Site;
use App\SiteDesign\SiteDesign;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;
use stdClass;

class PuckDocument implements ValidationRule
{
    public function __construct(private ?Site $site = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $validator = Validator::make(['document' => $value], [
            'document' => ['required', 'array:root,content,zones'],
            'document.root' => ['present', 'array:props'],
            'document.root.props' => ['sometimes', 'array', 'size:0'],
            'document.zones' => ['sometimes', 'array', 'size:0'],
            'document.content' => ['present', 'array', 'list', 'max:50'],
        ]);

        if ($validator->fails()) {
            $fail($validator->errors()->first());

            return;
        }

        $blockIds = [];
        foreach ($value['content'] as $section) {
            $error = BlockSchema::validate($section, $blockIds);
            if ($error !== null) {
                $fail($error);

                return;
            }
        }

        if (count($blockIds) !== count(array_unique($blockIds)) || count($blockIds) > 50) {
            $fail('A page can contain up to 50 blocks, each with a unique ID.');

            return;
        }

        $ids = SiteDesign::imageIds($value);
        if ($ids !== [] && $this->site !== null) {
            $owned = $this->site->images()->whereIn('id', $ids)->pluck('id')->all();
            if (array_diff($ids, $owned) !== []) {
                $fail('Choose an image from this website’s media library.');
            }
        }
    }

    /** @param array<string, mixed> $document
     * @return array{root: array{props: stdClass}, content: list<array<string, mixed>>}
     */
    public static function forEditor(array $document): array
    {
        // Puck expects an object even when root has no editable properties.
        return [
            'root' => ['props' => new stdClass],
            'content' => $document['content'],
        ];
    }
}
