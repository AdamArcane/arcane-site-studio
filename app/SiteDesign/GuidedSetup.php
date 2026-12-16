<?php

namespace App\SiteDesign;

use App\Models\Page;
use App\Models\Site;
use App\Rules\PuckDocument;
use App\SiteGeneration\WebsiteBrief;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Turns a new owner's answers into a theme and pages built from the ordinary
 * page templates. It needs no provider, so it works on every install.
 *
 * @phpstan-type Answers array{purpose: string, description: string, offerings?: string|null, location?: string|null, differentiators?: string|null, story?: string|null, phone?: string|null, address?: string|null, hours?: string|null, goal: string, pages?: list<string>, theme: array<string, string>}
 * @phpstan-type Block array{type: string, props: array<string, mixed>}
 */
class GuidedSetup
{
    public const GOALS = [
        'message' => 'Send a message',
        'call' => 'Give a call',
        'visit' => 'Come and visit',
        'browse' => 'Look around',
    ];

    /** How each kind of website is worded. Page IDs stay the same for all of them. */
    public const PURPOSES = [
        'work' => [
            'label' => 'My work or small business', 'kind' => 'Business',
            'offer' => 'What’s on offer', 'reason' => 'Why choose us',
            'services' => 'Services', 'portfolio' => 'Portfolio',
        ],
        'hobby' => [
            'label' => 'A hobby, club, or project', 'kind' => 'Other',
            'offer' => 'What we get up to', 'reason' => 'Why we love it',
            'services' => 'Activities', 'portfolio' => 'Photos',
        ],
        'family' => [
            'label' => 'Family, friends, or an event', 'kind' => 'Personal',
            'offer' => 'What you’ll find here', 'reason' => 'Good to know',
            'services' => 'Highlights', 'portfolio' => 'Photos',
        ],
    ];

    /** Pages an owner can add alongside Home. */
    public const PAGES = ['services', 'about', 'contact', 'faq', 'portfolio'];

    /**
     * Setup replaces the starter page, so it is offered only while nothing has
     * been edited, added, or published.
     */
    public static function available(Site $site): bool
    {
        if ($site->publications()->exists()) {
            return false;
        }
        $pages = $site->pages()->withTrashed()->limit(2)->get();

        return $pages->count() === 1 && $pages->sole()->draft_version === 1 && $pages->sole()->slug === 'home';
    }

    /**
     * Call inside a transaction holding a lock on the site, after available().
     *
     * @param  Answers  $answers
     */
    public static function apply(Site $site, array $answers): void
    {
        $chosen = array_values(array_intersect(self::PAGES, $answers['pages'] ?? []));

        $site->theme = $answers['theme'];
        $site->chrome = [
            'logoId' => null, 'logoAlt' => null, 'showNavigation' => true, 'navigation' => [],
            'footerText' => null, 'footerLinks' => [], 'phone' => $answers['phone'] ?? null,
        ];
        $purpose = self::PURPOSES[$answers['purpose']];
        $details = ['kind' => $purpose['kind'], 'goal' => self::GOALS[$answers['goal']]] + array_filter([
            'description' => $answers['description'],
            'location' => $answers['location'] ?? null,
            'offerings' => $answers['offerings'] ?? null,
            'differentiators' => $answers['differentiators'] ?? null,
        ]);
        $site->website_details = $details;
        $site->website_brief = WebsiteBrief::generate($details, $site->name);
        $site->save();

        $home = $site->pages()->lockForUpdate()->sole();
        $home->content = self::validated($site, self::home($site, $answers, $chosen));
        $home->seo_description = Str::limit($answers['description'], 300);
        $home->draft_version = 2;
        $home->save();

        foreach ($chosen as $type) {
            $title = self::title($answers, $type);
            $site->pages()->create([
                'title' => $title,
                'slug' => Str::slug($title),
                'content' => self::validated($site, self::page($site, $type, $answers)),
                'seo_description' => Str::limit(self::summary($site, $type, $answers), 300),
            ]);
        }
    }

    /**
     * @param  Answers  $answers
     * @param  list<string>  $chosen
     * @return list<Block>
     */
    private static function home(Site $site, array $answers, array $chosen): array
    {
        $phone = $answers['phone'] ?? null;
        $purpose = self::PURPOSES[$answers['purpose']];
        $path = fn (string $type) => '/'.Str::slug(self::title($answers, $type));
        $contact = in_array('contact', $chosen, true) ? '/contact' : '#section-contact';
        [$label, $url] = match (true) {
            $answers['goal'] === 'browse' && in_array('services', $chosen, true) => ['Have a look', $path('services')],
            $answers['goal'] === 'browse' && in_array('portfolio', $chosen, true) => ['See the photos', $path('portfolio')],
            $answers['goal'] === 'visit' => ['Find us', $contact],
            default => ['Get in touch', $contact],
        };

        $blocks = [self::block('Hero', 'hero', $site->name, $answers['description'], [
            'layout' => 'split',
            'assetId' => SampleImages::ensure($site, 'waves')->id,
            'alt' => null,
            'linkLabel' => $label,
            'linkUrl' => $url,
        ])];
        if ($answers['goal'] === 'call' && $phone !== null) {
            $blocks[] = ['type' => 'ClickToCall', 'props' => ['id' => 'call', 'label' => 'Call', 'phone' => $phone]];
        }
        if (($items = self::offerings($answers)) !== []) {
            $blocks[] = self::block('Services', 'services', $purpose['offer'], null, ['layout' => 'cards', 'items' => $items]);
        }
        if (($answers['differentiators'] ?? null) !== null) {
            $blocks[] = self::block('Text', 'why-us', $purpose['reason'], $answers['differentiators'], ['layout' => 'centered']);
        }
        if ($answers['goal'] === 'visit' && ($info = self::businessInfo($answers)) !== null) {
            $blocks[] = $info;
        }
        $blocks[] = self::contactForm();

        return $blocks;
    }

    /**
     * A template with the owner's answers in place of its guidance. Questions
     * left blank keep the guidance, which the publish checks then point out.
     *
     * @param  Answers  $answers
     * @return list<Block>
     */
    private static function page(Site $site, string $type, array $answers): array
    {
        $blocks = [];
        foreach (PageTemplates::document($type, $site->name)['content'] as $block) {
            $id = $block['props']['id'];
            if ($block['type'] === 'Hero') {
                $block['props']['body'] = null;
                if ($type === 'services' && $answers['purpose'] !== 'work') {
                    $block['props']['heading'] = self::title($answers, $type);
                }
            }
            // Questions about getting started do not suit a family page.
            if ($type === 'services' && $block['type'] === 'Faq' && $answers['purpose'] === 'family') {
                continue;
            }
            if ($block['type'] === 'ContactForm') {
                $block = self::contactForm($block['props']['heading']);
            }
            if ($type === 'services' && $block['type'] === 'Services' && ($items = self::offerings($answers)) !== []) {
                $block['props']['body'] = null;
                $block['props']['items'] = $items;
            }
            if ($type === 'about' && $id === 'story' && ($answers['story'] ?? null) !== null) {
                $block['props']['body'] = $answers['story'];
            }
            if ($type === 'about' && $id === 'approach' && ($answers['differentiators'] ?? null) !== null) {
                $block['props']['body'] = $answers['differentiators'];
                $block['props']['layout'] = 'default';
            }
            if ($block['type'] === 'BusinessInfo') {
                $block = self::businessInfo($answers);
            }
            if ($block !== null) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /** @param  Answers  $answers */
    private static function title(array $answers, string $type): string
    {
        $purpose = self::PURPOSES[$answers['purpose']];

        return match ($type) {
            'services' => $purpose['services'],
            'portfolio' => $purpose['portfolio'],
            default => PageTemplates::TYPES[$type]['label'],
        };
    }

    /**
     * A search description that only repeats what the owner told us.
     *
     * @param  Answers  $answers
     */
    private static function summary(Site $site, string $type, array $answers): string
    {
        $offered = implode(', ', array_column(self::offerings($answers), 'title'));
        $location = $answers['location'] ?? null;

        return match ($type) {
            'services' => $offered !== '' ? "{$site->name}: {$offered}." : "What you’ll find at {$site->name}.",
            'about' => $answers['story'] ?? $answers['description'],
            'contact' => "Contact {$site->name}".($location === null ? '.' : " in {$location}."),
            'faq' => "Common questions about {$site->name}.",
            default => "Photos from {$site->name}.",
        };
    }

    /**
     * One card for each line of the owner's list.
     *
     * @param  Answers  $answers
     * @return list<array<string, string|null>>
     */
    private static function offerings(array $answers): array
    {
        return array_values(collect(preg_split('/\R/', $answers['offerings'] ?? '') ?: [])
            ->map(fn (string $line) => trim($line, " \t-*•"))
            ->filter()
            ->take(12)
            ->map(fn (string $line) => [
                'title' => Str::limit($line, 117), 'body' => null, 'price' => null, 'url' => null,
                'linkLabel' => null, 'assetId' => null, 'alt' => null,
            ])
            ->all());
    }

    /**
     * @param  Answers  $answers
     * @return Block|null
     */
    private static function businessInfo(array $answers): ?array
    {
        $info = [
            'address' => $answers['address'] ?? null, 'hours' => $answers['hours'] ?? null,
            'phone' => $answers['phone'] ?? null, 'directions' => null,
        ];

        return array_filter($info) === [] ? null : self::block('BusinessInfo', 'info', 'Find us', null, $info);
    }

    /** @return Block */
    private static function contactForm(string $heading = 'Get in touch'): array
    {
        return self::block('ContactForm', 'contact', $heading, null, [
            'confirmation' => false, 'presentation' => ['anchor' => 'contact'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return Block
     */
    private static function block(string $type, string $id, string $heading, ?string $body, array $extra = []): array
    {
        return ['type' => $type, 'props' => ['id' => $id, 'heading' => $heading, 'body' => $body] + $extra];
    }

    /**
     * @param  list<Block>  $blocks
     * @return array{root: array{}, content: list<Block>}
     */
    private static function validated(Site $site, array $blocks): array
    {
        $document = ['root' => [], 'content' => $blocks];
        Validator::validate(['document' => $document], ['document' => [new PuckDocument($site)]]);

        return $document;
    }
}
