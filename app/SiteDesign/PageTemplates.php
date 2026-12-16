<?php

namespace App\SiteDesign;

class PageTemplates
{
    /** @var array<string, array{label: string, description: string}> */
    public const TYPES = [
        'home' => ['label' => 'Home', 'description' => 'Introduce your business and highlight what you offer.'],
        'about' => ['label' => 'About', 'description' => 'Share your story, approach, and values.'],
        'services' => ['label' => 'Services', 'description' => 'Describe your services and answer common questions.'],
        'contact' => ['label' => 'Contact', 'description' => 'Invite messages and share your business details.'],
        'faq' => ['label' => 'FAQ', 'description' => 'Answer common questions and invite visitors to get in touch.'],
        'portfolio' => ['label' => 'Portfolio', 'description' => 'Showcase your work with a gallery and an introduction.'],
    ];

    /** @return array{root: array{}, content: list<array{type: string, props: array<string, mixed>}>} */
    public static function document(string $type, string $siteName): array
    {
        $block = fn (string $kind, string $id, string $heading, ?string $body, array $extra = []): array => [
            'type' => $kind, 'props' => ['id' => $id, 'heading' => $heading, 'body' => $body] + $extra,
        ];
        $services = [
            ['title' => 'First service', 'body' => 'Describe what you offer and who it helps.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null],
            ['title' => 'Second service', 'body' => 'Explain what customers can expect.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null],
            ['title' => 'Third service', 'body' => 'Add another offering or remove this item.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null],
        ];
        $content = match ($type) {
            'home' => [
                $block('Hero', 'hero', $siteName, 'Introduce what you do and who you help.', ['layout' => 'centered']),
                $block('Services', 'services', 'What we offer', 'Give visitors a quick overview of your work.', ['layout' => 'cards', 'items' => $services]),
                $block('Text', 'approach', 'How we work', 'Explain what makes your approach helpful and what customers can expect.', ['layout' => 'centered']),
                $block('ContactForm', 'contact', 'Get in touch', 'Invite visitors to send you a message.', ['confirmation' => false]),
            ],
            'about' => [
                $block('Hero', 'hero', 'About us', 'Introduce the people and purpose behind your business.', ['layout' => 'centered']),
                $block('Text', 'story', 'Our story', 'Share how you started and what matters to you.'),
                $block('Text', 'approach', 'Our approach', 'Describe how you work and what customers can expect.', ['layout' => 'columns']),
                $block('ContactForm', 'contact', 'Start a conversation', 'Invite visitors to reach out.', ['confirmation' => false]),
            ],
            'services' => [
                $block('Hero', 'hero', 'Our services', 'Introduce the work you do and who it is for.', ['layout' => 'centered']),
                $block('Services', 'services', 'How we can help', 'Describe each service in your own words.', ['layout' => 'rows', 'items' => $services]),
                $block('Faq', 'faq', 'Common questions', null, ['items' => [
                    ['question' => 'How do I get started?', 'answer' => 'Explain the first step and what information you need.'],
                    ['question' => 'What should I expect?', 'answer' => 'Describe your process and answer a question customers often ask.'],
                ]]),
                $block('ContactForm', 'contact', 'Ask about a service', 'Invite visitors to tell you what they need.', ['confirmation' => false]),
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
                $block('Hero', 'hero', 'Our work', 'Introduce the work you would like to share.', ['layout' => 'centered']),
                $block('Gallery', 'gallery', 'Selected work', 'Add images from your media library to showcase your projects.', ['items' => []]),
                $block('Text', 'approach', 'Our approach', 'Describe your process and what makes your work distinctive.', ['layout' => 'centered']),
                $block('ContactForm', 'contact', 'Start a project', 'Invite visitors to tell you about their ideas.', ['confirmation' => false]),
            ],
            default => throw new \InvalidArgumentException('Unknown page template.'),
        };

        return ['root' => [], 'content' => $content];
    }
}
