<?php

namespace App\SiteGeneration;

use App\Rules\PuckDocument;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class ProposalPages
{
    /**
     * @param  array<string, mixed>  $output
     * @return list<array{title: string, slug: string, document: array<string, mixed>}>
     */
    public static function fromProvider(array $output): array
    {
        $data = Validator::make($output, [
            'pages' => ['required', 'array', 'list', 'min:2', 'max:5'],
            'pages.*' => ['required', 'array:title,slug,sections'],
            'pages.*.title' => ['required', 'string', 'max:120'],
            'pages.*.slug' => ['required', 'string', 'max:120', 'distinct:strict', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'pages.*.sections' => ['required', 'array', 'list', 'max:6'],
            'pages.*.sections.*' => ['required', 'array:type,heading,body,linkLabel,linkUrl'],
        ])->validate();

        $pages = [];
        foreach ($data['pages'] as $page) {
            $sections = [];
            foreach ($page['sections'] as $section) {
                $type = $section['type'] ?? null;
                $props = [
                    'id' => (string) Str::uuid(),
                    'heading' => $section['heading'] ?? null,
                    'body' => $section['body'] ?? null,
                ];

                if ($type === 'CallToAction') {
                    $props['linkLabel'] = $section['linkLabel'] ?? null;
                    $props['linkUrl'] = $section['linkUrl'] ?? null;
                }

                $sections[] = ['type' => $type, 'props' => $props];
            }

            $document = ['root' => [], 'content' => $sections];
            Validator::make(['document' => $document], ['document' => [new PuckDocument]])->validate();
            $pages[] = [
                'title' => trim($page['title']),
                'slug' => $page['slug'],
                'document' => PuckDocument::forEditor($document),
            ];
        }

        if (! in_array('home', array_column($pages, 'slug'), true)) {
            throw new RuntimeException('The proposal is missing a Home page.');
        }

        return $pages;
    }
}
