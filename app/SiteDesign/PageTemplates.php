<?php

namespace App\SiteDesign;

class PageTemplates
{
    /** @var array<string, array{label: string, description: string}> */
    public const TYPES = [
        'home' => ['label' => 'Home', 'description' => 'Welcome visitors and show them what is here.'],
        'about' => ['label' => 'About', 'description' => 'Share your story and what matters to you.'],
        'services' => ['label' => 'Services', 'description' => 'Describe what you do or offer and answer common questions.'],
        'contact' => ['label' => 'Contact', 'description' => 'Invite messages and share how to reach you.'],
        'faq' => ['label' => 'FAQ', 'description' => 'Answer common questions and invite visitors to get in touch.'],
        'portfolio' => ['label' => 'Portfolio', 'description' => 'Share your pictures in a gallery with a short introduction.'],
    ];

    /** @return array{root: array{}, content: list<array{type: string, props: array<string, mixed>}>} */
    public static function document(string $type, string $siteName): array
    {
        $block = fn (string $kind, string $id, string $heading, ?string $body, array $extra = []): array => [
            'type' => $kind, 'props' => ['id' => $id, 'heading' => $heading, 'body' => $body] + $extra,
        ];
        $services = [
            ['title' => 'First item', 'body' => 'Say what this is and who it is for.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null],
            ['title' => 'Second item', 'body' => 'Explain what people can expect.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null],
            ['title' => 'Third item', 'body' => 'Add something else or remove this item.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null],
        ];
        $content = match ($type) {
            'home' => [
                $block('Hero', 'hero', $siteName, 'Say what you do and who this is for.', ['layout' => 'centered']),
                $block('Services', 'services', 'What you’ll find', 'Give visitors a quick overview.', ['layout' => 'cards', 'items' => $services]),
                $block('Text', 'approach', 'Good to know', 'Add anything visitors should know before they get in touch.', ['layout' => 'centered']),
                $block('ContactForm', 'contact', 'Get in touch', 'Invite visitors to send you a message.', ['confirmation' => false]),
            ],
            'about' => [
                $block('Hero', 'hero', 'About us', 'Introduce the people behind this website.', ['layout' => 'centered']),
                $block('Text', 'story', 'Our story', 'Share how you started and what matters to you.'),
                $block('Text', 'approach', 'What matters to us', 'Describe what you care about and how you like to do things.', ['layout' => 'columns']),
                $block('ContactForm', 'contact', 'Start a conversation', 'Invite visitors to reach out.', ['confirmation' => false]),
            ],
            'services' => [
                $block('Hero', 'hero', 'What we do', 'Introduce what you do and who it is for.', ['layout' => 'centered']),
                $block('Services', 'services', 'A closer look', 'Describe each one in your own words.', ['layout' => 'rows', 'items' => $services]),
                $block('Faq', 'faq', 'Common questions', null, ['items' => [
                    ['question' => 'How do I get started?', 'answer' => 'Explain the first step and what information you need.'],
                    ['question' => 'What should I expect?', 'answer' => 'Describe what happens next and answer a question people often ask.'],
                ]]),
                $block('ContactForm', 'contact', 'Have a question?', 'Invite visitors to ask you anything.', ['confirmation' => false]),
            ],
            'contact' => [
                $block('Hero', 'hero', 'Get in touch', 'Let visitors know how they can reach you.', ['layout' => 'centered']),
                $block('ContactForm', 'contact', 'Send a message', 'Tell us a little about what you need.', ['confirmation' => false]),
                $block('BusinessInfo', 'info', 'Find us', null, ['address' => null, 'hours' => null, 'phone' => null, 'directions' => null]),
            ],
            'faq' => [
                $block('Hero', 'hero', 'Frequently asked questions', 'Help visitors find the answers they need.', ['layout' => 'centered']),
                $block('Faq', 'getting-started', 'Getting started', 'Replace these examples with questions people ask you.', ['items' => [
                    ['question' => 'How do I get started?', 'answer' => 'Explain the first step and what information you need.'],
                    ['question' => 'Who is this for?', 'answer' => 'Describe who you help and how to tell if your offering is a good fit.'],
                ]]),
                $block('Faq', 'what-to-expect', 'What to expect', null, ['items' => [
                    ['question' => 'How does it work?', 'answer' => 'Describe your process and what happens next.'],
                    ['question' => 'How long does it take?', 'answer' => 'Share a realistic timeframe or explain what affects it.'],
                ]]),
                $block('ContactForm', 'contact', 'Still have a question?', 'Invite visitors to send you a message.', ['confirmation' => false]),
            ],
            'portfolio' => [
                $block('Hero', 'hero', 'Gallery', 'Introduce the pictures you would like to share.', ['layout' => 'centered']),
                $block('Gallery', 'gallery', 'Highlights', 'Add pictures from your media library.', ['items' => []]),
                $block('Text', 'approach', 'Behind the pictures', 'Share the story behind these pictures.', ['layout' => 'centered']),
                $block('ContactForm', 'contact', 'Say hello', 'Invite visitors to tell you what they think.', ['confirmation' => false]),
            ],
            default => throw new \InvalidArgumentException('Unknown page template.'),
        };

        return ['root' => [], 'content' => $content];
    }

    /** Earlier template copy, still flagged on pages created with it. */
    private const RETIRED_GUIDANCE = [
        'Introduce your business and tell visitors what you do.',
        'First service', 'Second service', 'Third service',
        'Describe what you offer and who it helps.', 'Explain what customers can expect.',
        'Add another offering or remove this item.', 'Introduce what you do and who you help.',
        'Give visitors a quick overview of your work.',
        'Explain what makes your approach helpful and what customers can expect.',
        'Introduce the people and purpose behind your business.',
        'Describe how you work and what customers can expect.',
        'Introduce the work you do and who it is for.', 'Describe each service in your own words.',
        'Describe your process and answer a question customers often ask.',
        'Invite visitors to tell you what they need.', 'Introduce the work you would like to share.',
        'Add images from your media library to showcase your projects.',
        'Describe your process and what makes your work distinctive.',
        'Invite visitors to tell you about their ideas.',
    ];

    /** The single block a new website starts with. */
    public const STARTER_BODY = 'Say hello and tell visitors what this website is about.';

    /**
     * Instructional copy that templates put in place of the owner's words.
     *
     * @return list<string>
     */
    public static function guidance(): array
    {
        $strings = [self::STARTER_BODY, ...self::RETIRED_GUIDANCE];
        foreach (array_keys(self::TYPES) as $type) {
            foreach (self::document($type, '')['content'] as $block) {
                $props = $block['props'];
                $strings[] = $props['body'] ?? null;
                foreach ($props['items'] ?? [] as $row) {
                    $strings[] = $row['body'] ?? null;
                    $strings[] = $row['answer'] ?? null;
                    if ($block['type'] === 'Services') {
                        $strings[] = $row['title'];
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($strings, is_string(...))));
    }
}
