<?php

namespace App\SiteDesign;

use Closure;
use InvalidArgumentException;

/**
 * Ready-made pages for common kinds of website, written as ordinary Puck
 * documents so they are editable, validated, and work without any AI service.
 * The copy is guidance for the owner to replace; it makes no claims about the
 * business, and image slots start with generated sample art.
 *
 * @phpstan-type Block array{type: string, props: array<string, mixed>}
 * @phpstan-type TemplatePage array{title: string, slug: string, content: list<Block>}
 */
class StarterTemplates
{
    /**
     * Site types shown when creating a website. The theme is a starting look.
     *
     * @var array<string, array{label: string, description: string, theme: array<string, string>}>
     */
    public const TYPES = [
        'local-service' => [
            'label' => 'Local service business',
            'description' => 'Home, Services, and Contact for trades, repairs, cleaning, and similar work.',
            'theme' => ['accent' => '#2540d9', 'surface' => '#ffffff', 'headingFont' => 'inter', 'bodyFont' => 'inter', 'radius' => 'soft', 'rhythm' => 'alternate'],
        ],
        'food' => [
            'label' => 'Café or restaurant',
            'description' => 'Home, Menu, and Visit us with opening hours and a gallery.',
            'theme' => ['accent' => '#b5461f', 'surface' => '#fbf6ee', 'headingFont' => 'fraunces', 'bodyFont' => 'dm-sans', 'radius' => 'soft', 'rhythm' => 'alternate'],
        ],
        'professional' => [
            'label' => 'Consultant or practice',
            'description' => 'Home, About, and Contact for advisers, therapists, coaches, and studios.',
            'theme' => ['accent' => '#2f6f4f', 'surface' => '#f6f8f3', 'headingFont' => 'playfair', 'bodyFont' => 'dm-sans', 'radius' => 'soft', 'rhythm' => 'alternate'],
        ],
        'portfolio' => [
            'label' => 'Portfolio',
            'description' => 'Home with a gallery, About, and Contact for artists, designers, and photographers.',
            'theme' => ['accent' => '#111111', 'surface' => '#ffffff', 'headingFont' => 'space-grotesk', 'bodyFont' => 'inter', 'radius' => 'sharp', 'rhythm' => 'plain'],
        ],
        'personal' => [
            'label' => 'Personal website',
            'description' => 'Home, About me, and Contact with links to your profiles.',
            'theme' => ['accent' => '#7a3fa0', 'surface' => '#faf7fc', 'headingFont' => 'lora', 'bodyFont' => 'inter', 'radius' => 'round', 'rhythm' => 'alternate'],
        ],
        'community' => [
            'label' => 'Club or community group',
            'description' => 'Home, About, and Get involved for clubs, charities, and local groups.',
            'theme' => ['accent' => '#0f7c8a', 'surface' => '#f4faf9', 'headingFont' => 'manrope', 'bodyFont' => 'manrope', 'radius' => 'round', 'rhythm' => 'alternate'],
        ],
    ];

    /** @return array<string, string> */
    public static function theme(string $type): array
    {
        return (self::TYPES[$type] ?? throw new InvalidArgumentException('Unknown starter template.'))['theme'];
    }

    /**
     * @param  Closure(string): string  $sample  Returns a media library image ID for a sample style.
     * @return list<TemplatePage>
     */
    public static function pages(string $type, string $siteName, Closure $sample): array
    {
        return match ($type) {
            'local-service' => self::localService($siteName, $sample),
            'food' => self::food($siteName, $sample),
            'professional' => self::professional($siteName, $sample),
            'portfolio' => self::portfolio($siteName, $sample),
            'personal' => self::personal($siteName, $sample),
            'community' => self::community($siteName, $sample),
            default => throw new InvalidArgumentException('Unknown starter template.'),
        };
    }

    /**
     * @param  array<string, mixed>  $props
     * @return Block
     */
    private static function block(string $type, string $id, string $heading, ?string $body, array $props = []): array
    {
        return ['type' => $type, 'props' => ['id' => $id, 'heading' => $heading, 'body' => $body] + $props];
    }

    /**
     * @param  list<array{string, string}>  $rows
     * @return list<array<string, mixed>>
     */
    private static function offers(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'title' => $row[0], 'body' => $row[1], 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null,
        ], $rows);
    }

    /**
     * @param  list<array{string, string}>  $rows
     * @return list<array<string, string>>
     */
    private static function questions(array $rows): array
    {
        return array_map(fn (array $row): array => ['question' => $row[0], 'answer' => $row[1]], $rows);
    }

    /** @return Block */
    private static function contactForm(string $heading, string $body): array
    {
        return self::block('ContactForm', 'contact-form', $heading, $body, ['confirmation' => false]);
    }

    /**
     * @param  Closure(string): string  $sample
     * @return list<TemplatePage>
     */
    private static function localService(string $name, Closure $sample): array
    {
        return [
            ['title' => 'Home', 'slug' => 'home', 'content' => [
                self::block('Hero', 'hero', $name, 'Say in a sentence what you do, who you do it for, and where. Visitors decide in seconds whether to keep reading.', [
                    'layout' => 'split', 'eyebrow' => 'Your trade or specialty', 'assetId' => $sample('waves'), 'alt' => null,
                    'linkLabel' => 'Get in touch', 'linkUrl' => '/contact', 'secondaryLabel' => 'See our services', 'secondaryUrl' => '/services',
                ]),
                self::block('Services', 'services', 'What we do', 'Name the jobs people ask you for most, with a line on what each one involves.', [
                    'layout' => 'icons', 'items' => self::offers([
                        ['First service', 'Describe what this includes and who it suits.'],
                        ['Second service', 'Mention anything customers should know before they call.'],
                        ['Third service', 'Keep each description to a sentence or two.'],
                        ['Fourth service', 'Delete any you do not offer.'],
                    ]),
                ]),
                self::block('Text', 'why-us', 'How we work', 'Explain what a customer can expect, from the first message to a finished job. Only state what is true for your business, such as how you quote, how you schedule, or how you tidy up.', ['layout' => 'centered']),
                self::block('Faq', 'faq', 'Common questions', null, ['items' => self::questions([
                    ['How do I get a quote?', 'Explain how people can reach you and what you need to know to price a job.'],
                    ['Which areas do you cover?', 'List the towns or distances you work within.'],
                    ['Are you insured?', 'Answer plainly. Remove this question if you prefer.'],
                ])]),
                self::block('CallToAction', 'cta', 'Ready to talk about your job?', 'Send a few details and we will get back to you.', ['linkLabel' => 'Contact us', 'linkUrl' => '/contact']),
            ]],
            ['title' => 'Services', 'slug' => 'services', 'content' => [
                self::block('Hero', 'hero', 'Our services', 'A little more detail on what you offer and how it works.', ['layout' => 'centered']),
                self::block('Services', 'services', 'Everything we offer', null, [
                    'layout' => 'rows', 'items' => [
                        ['title' => 'First service', 'body' => 'Describe the job in more detail: what you do, how long it usually takes, and what the customer needs to provide.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => $sample('dunes'), 'alt' => null],
                        ['title' => 'Second service', 'body' => 'Add a picture of your own work here when you have one.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => $sample('rings'), 'alt' => null],
                        ['title' => 'Third service', 'body' => 'Say who this service is best for.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => $sample('facets'), 'alt' => null],
                    ],
                ]),
                self::block('CallToAction', 'cta', 'Not sure what you need?', 'Describe the problem and we will point you in the right direction.', ['linkLabel' => 'Ask a question', 'linkUrl' => '/contact']),
            ]],
            ['title' => 'Contact', 'slug' => 'contact', 'content' => [
                self::block('Hero', 'hero', 'Get in touch', 'Tell us what you need and how to reach you.', ['layout' => 'centered']),
                self::contactForm('Send a message', 'We read every message and reply as soon as we can.'),
                self::block('BusinessInfo', 'info', 'Find us', null, ['address' => null, 'hours' => null, 'phone' => null, 'directions' => null]),
            ]],
        ];
    }

    /**
     * @param  Closure(string): string  $sample
     * @return list<TemplatePage>
     */
    private static function food(string $name, Closure $sample): array
    {
        return [
            ['title' => 'Home', 'slug' => 'home', 'content' => [
                self::block('Hero', 'hero', $name, 'Describe the food, the room, and the feeling in a sentence or two.', [
                    'layout' => 'image', 'eyebrow' => 'Open daily', 'assetId' => $sample('aurora'), 'alt' => null,
                    'linkLabel' => 'See the menu', 'linkUrl' => '/menu', 'secondaryLabel' => 'Visit us', 'secondaryUrl' => '/visit',
                ]),
                self::block('ImageText', 'story', 'Our kitchen', 'Share where your ingredients come from, who cooks, and what you are proud of. Keep it to what is true.', ['assetId' => $sample('dunes'), 'alt' => null]),
                self::block('Gallery', 'gallery', 'A look inside', null, ['items' => [
                    ['assetId' => $sample('waves'), 'alt' => null, 'caption' => null],
                    ['assetId' => $sample('rings'), 'alt' => null, 'caption' => null],
                    ['assetId' => $sample('facets'), 'alt' => null, 'caption' => null],
                ]]),
                self::block('CallToAction', 'cta', 'Come and see us', 'Opening hours and directions are on the Visit us page.', ['linkLabel' => 'Plan your visit', 'linkUrl' => '/visit']),
            ]],
            ['title' => 'Menu', 'slug' => 'menu', 'content' => [
                self::block('Hero', 'hero', 'Menu', 'What is on offer right now.', ['layout' => 'centered']),
                self::block('Pricing', 'starters', 'To start', null, ['items' => [
                    ['title' => 'First dish', 'body' => 'A short description, with allergens if you list them.', 'price' => null, 'url' => null, 'linkLabel' => null],
                    ['title' => 'Second dish', 'body' => 'Describe the main ingredients.', 'price' => null, 'url' => null, 'linkLabel' => null],
                ]]),
                self::block('Pricing', 'mains', 'To follow', null, ['items' => [
                    ['title' => 'Third dish', 'body' => 'Add prices once you have settled them.', 'price' => null, 'url' => null, 'linkLabel' => null],
                    ['title' => 'Fourth dish', 'body' => 'Delete any dish you do not serve.', 'price' => null, 'url' => null, 'linkLabel' => null],
                ]]),
            ]],
            ['title' => 'Visit us', 'slug' => 'visit', 'content' => [
                self::block('Hero', 'hero', 'Visit us', 'Everything you need to find a table.', ['layout' => 'centered']),
                self::block('BusinessInfo', 'info', 'Opening hours and address', null, ['address' => null, 'hours' => null, 'phone' => null, 'directions' => null]),
                self::contactForm('Ask about a booking', 'Tell us the date, time, and how many of you are coming.'),
            ]],
        ];
    }

    /**
     * @param  Closure(string): string  $sample
     * @return list<TemplatePage>
     */
    private static function professional(string $name, Closure $sample): array
    {
        return [
            ['title' => 'Home', 'slug' => 'home', 'content' => [
                self::block('Hero', 'hero', $name, 'Explain who you help and the difference you make for them, in plain words.', [
                    'layout' => 'centered', 'eyebrow' => 'Your profession', 'linkLabel' => 'Get in touch', 'linkUrl' => '/contact',
                    'secondaryLabel' => 'About me', 'secondaryUrl' => '/about',
                ]),
                self::block('Services', 'services', 'How I can help', 'Group your work into a few clear offers.', [
                    'layout' => 'cards', 'items' => self::offers([
                        ['First offer', 'Describe what it is and who it is for.'],
                        ['Second offer', 'Say what a client gets from working with you.'],
                        ['Third offer', 'Mention how sessions or projects are arranged.'],
                    ]),
                ]),
                self::block('ImageText', 'approach', 'My approach', 'Describe how you work and what clients can expect from a first conversation.', ['assetId' => $sample('aurora'), 'alt' => null]),
                self::block('Faq', 'faq', 'Before you get in touch', null, ['items' => self::questions([
                    ['What happens in a first meeting?', 'Describe the first step so people know what to expect.'],
                    ['How do you charge?', 'Explain your fees, or say that you quote per project.'],
                ])]),
                self::block('CallToAction', 'cta', 'Start with a conversation', 'Send a short message about what you are looking for.', ['linkLabel' => 'Contact me', 'linkUrl' => '/contact']),
            ]],
            ['title' => 'About', 'slug' => 'about', 'content' => [
                self::block('Hero', 'hero', 'About', null, ['layout' => 'centered']),
                self::block('Text', 'bio', 'Background', 'Share your training, experience, and what drew you to this work. Stick to what you can stand behind.', ['layout' => 'columns']),
                self::block('Team', 'team', 'Who you will work with', null, ['items' => [
                    ['name' => 'Your name', 'role' => 'Your role', 'body' => 'A short introduction.', 'assetId' => null, 'alt' => null],
                ]]),
            ]],
            ['title' => 'Contact', 'slug' => 'contact', 'content' => [
                self::block('Hero', 'hero', 'Contact', 'Tell me a little about what you need.', ['layout' => 'centered']),
                self::contactForm('Send a message', 'I will reply as soon as I can.'),
            ]],
        ];
    }

    /**
     * @param  Closure(string): string  $sample
     * @return list<TemplatePage>
     */
    private static function portfolio(string $name, Closure $sample): array
    {
        return [
            ['title' => 'Home', 'slug' => 'home', 'content' => [
                self::block('Hero', 'hero', $name, 'A line about what you make and who it is for.', [
                    'layout' => 'image', 'assetId' => $sample('facets'), 'alt' => null,
                    'linkLabel' => 'Get in touch', 'linkUrl' => '/contact',
                ]),
                self::block('Gallery', 'work', 'Selected work', 'Replace these with your own pictures and add a caption to each.', ['items' => [
                    ['assetId' => $sample('waves'), 'alt' => null, 'caption' => 'Project one'],
                    ['assetId' => $sample('dunes'), 'alt' => null, 'caption' => 'Project two'],
                    ['assetId' => $sample('rings'), 'alt' => null, 'caption' => 'Project three'],
                    ['assetId' => $sample('dots'), 'alt' => null, 'caption' => 'Project four'],
                ]]),
                self::block('CallToAction', 'cta', 'Have a project in mind?', null, ['linkLabel' => 'Start a conversation', 'linkUrl' => '/contact']),
            ]],
            ['title' => 'About', 'slug' => 'about', 'content' => [
                self::block('Hero', 'hero', 'About', null, ['layout' => 'centered']),
                self::block('ImageText', 'bio', 'About the work', 'Describe your practice, your influences, and how you like to work with clients.', ['assetId' => $sample('aurora'), 'alt' => null]),
                self::block('Services', 'services', 'What I offer', null, ['layout' => 'rows', 'items' => self::offers([
                    ['Commissions', 'Say how people can commission work.'],
                    ['Collaborations', 'Describe the projects you take on.'],
                ])]),
            ]],
            ['title' => 'Contact', 'slug' => 'contact', 'content' => [
                self::block('Hero', 'hero', 'Contact', 'For commissions, collaborations, and questions.', ['layout' => 'centered']),
                self::contactForm('Send a message', 'Tell me about your project.'),
            ]],
        ];
    }

    /**
     * @param  Closure(string): string  $sample
     * @return list<TemplatePage>
     */
    private static function personal(string $name, Closure $sample): array
    {
        return [
            ['title' => 'Home', 'slug' => 'home', 'content' => [
                self::block('Hero', 'hero', $name, 'Introduce yourself in a sentence: who you are and what you are interested in.', [
                    'layout' => 'split', 'assetId' => $sample('aurora'), 'alt' => null,
                    'linkLabel' => 'About me', 'linkUrl' => '/about',
                ]),
                self::block('Text', 'intro', 'Hello', 'Write a few friendly paragraphs about what you do, what you are working on, or what this site is for.', ['layout' => 'centered']),
                ['type' => 'SocialLinks', 'props' => ['id' => 'profiles', 'items' => [
                    ['label' => 'Instagram', 'url' => null, 'icon' => 'instagram'],
                    ['label' => 'LinkedIn', 'url' => null, 'icon' => 'linkedin'],
                    ['label' => 'GitHub', 'url' => null, 'icon' => 'github'],
                ]]],
            ]],
            ['title' => 'About me', 'slug' => 'about', 'content' => [
                self::block('Hero', 'hero', 'About me', null, ['layout' => 'centered']),
                self::block('Text', 'story', 'My story', 'Tell your story in your own words: where you started, what you have learned, and what comes next.', ['layout' => 'columns']),
            ]],
            ['title' => 'Contact', 'slug' => 'contact', 'content' => [
                self::block('Hero', 'hero', 'Say hello', 'The best way to reach me is the form below.', ['layout' => 'centered']),
                self::contactForm('Send a message', 'I read everything and reply when I can.'),
            ]],
        ];
    }

    /**
     * @param  Closure(string): string  $sample
     * @return list<TemplatePage>
     */
    private static function community(string $name, Closure $sample): array
    {
        return [
            ['title' => 'Home', 'slug' => 'home', 'content' => [
                self::block('Hero', 'hero', $name, 'Say who you are, who you serve, and how someone can take part.', [
                    'layout' => 'split', 'eyebrow' => 'Everyone is welcome', 'assetId' => $sample('rings'), 'alt' => null,
                    'linkLabel' => 'Get involved', 'linkUrl' => '/get-involved', 'secondaryLabel' => 'About us', 'secondaryUrl' => '/about',
                ]),
                self::block('Services', 'activities', 'What we do', 'The things members and visitors can look forward to.', [
                    'layout' => 'icons', 'items' => self::offers([
                        ['First activity', 'Describe it and say when and where it happens.'],
                        ['Second activity', 'Mention who it is for.'],
                        ['Third activity', 'Delete any that do not apply.'],
                    ]),
                ]),
                self::block('CallToAction', 'cta', 'Join us', 'Find out how to take part.', ['linkLabel' => 'Get involved', 'linkUrl' => '/get-involved']),
            ]],
            ['title' => 'About', 'slug' => 'about', 'content' => [
                self::block('Hero', 'hero', 'About us', null, ['layout' => 'centered']),
                self::block('ImageText', 'story', 'Why we exist', 'Explain your purpose and how the group started.', ['assetId' => $sample('dunes'), 'alt' => null]),
                self::block('Faq', 'faq', 'Good to know', null, ['items' => self::questions([
                    ['Who can join?', 'Describe who is welcome and any requirements.'],
                    ['Does it cost anything?', 'Explain any membership fees or say that it is free.'],
                ])]),
            ]],
            ['title' => 'Get involved', 'slug' => 'get-involved', 'content' => [
                self::block('Hero', 'hero', 'Get involved', 'Tell us a little about yourself and how you would like to help.', ['layout' => 'centered']),
                self::contactForm('Get in touch', 'Send us a message and someone will reply.'),
                self::block('BusinessInfo', 'info', 'Where and when we meet', null, ['address' => null, 'hours' => null, 'phone' => null, 'directions' => null]),
            ]],
        ];
    }
}
