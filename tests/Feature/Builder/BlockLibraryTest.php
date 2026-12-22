<?php

use App\Models\User;
use App\Publishing\SiteSnapshot;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $owner->sites()->sole();
    $this->home = $this->site->pages()->sole();
    $this->draft = route('pages.draft', [$this->site, $this->home]);
    $this->image = $this->site->images()->create(['name' => 'studio.png', 'mime_type' => 'image/png']);
    Storage::disk('site-media')->put(SiteImageStorage::path($this->site, $this->image->id), 'studio image');
});

function libraryDocument(string $assetId): array
{
    $image = ['assetId' => $assetId, 'alt' => 'Studio shelves'];
    $offer = ['title' => 'Classes', 'body' => 'Six weeks', 'price' => '$120', 'url' => '/home', 'linkLabel' => 'Details'];
    $link = ['url' => 'https://example.com/', 'label' => 'More'];
    $content = [
        'Services' => ['items' => [$offer + $image]],
        'Gallery' => ['items' => [$image + ['caption' => 'Our studio']]],
        'Testimonials' => ['items' => [['quote' => 'Great class', 'name' => 'Alex', 'detail' => 'Student']]],
        'Faq' => ['items' => [['question' => 'When?', 'answer' => 'On Saturdays']]],
        'BusinessInfo' => ['address' => 'Main St', 'hours' => 'Saturday 9–5', 'phone' => '+1 555 0100', 'directions' => 'https://example.com/maps'],
        'Pricing' => ['items' => [$offer]],
        'Team' => ['items' => [['name' => 'Jordan', 'role' => 'Teacher', 'body' => null] + $image]],
        'Video' => ['url' => 'https://www.youtube.com/watch?v=M7lc1UVf-VE'],
        'Map' => ['url' => 'https://www.google.com/maps/embed?pb=!1m18!2m3'],
        'Booking' => ['url' => 'https://calendly.com/studio/lesson'],
    ];
    $sections = [];
    foreach ($content as $type => $props) {
        $sections[] = ['type' => $type, 'props' => ['id' => $type, 'heading' => $type, 'body' => null] + $props];
    }

    return ['root' => [], 'content' => [...$sections,
        ['type' => 'SocialLinks', 'props' => ['id' => 'social', 'items' => [$link]]],
        ['type' => 'Columns', 'props' => [
            'id' => 'columns',
            'width' => 'equal',
            'left' => [
                ['type' => 'Image', 'props' => ['id' => 'nested-photo', 'caption' => null] + $image],
                ['type' => 'ButtonGroup', 'props' => ['id' => 'nested-links', 'items' => [$link]]],
            ],
            'right' => [['type' => 'ClickToCall', 'props' => ['id' => 'nested-call', 'phone' => '555-0100', 'label' => 'Call']]],
        ]],
    ]];
}

it('saves the library and publishes nested images and the selected header and footer', function () {
    $document = libraryDocument($this->image->id);
    $document['content'][0]['props']['contentStyle'] = ['gridColumns' => '4', 'cardPadding' => 0, 'buttonWidth' => '100%'];
    $document['content'][0]['props']['presentation'] = ['container' => ['backgroundColor' => '#2468ac', 'paddingX' => 0, 'radius' => 20]];
    $document['content'][11]['props']['contentStyle'] = ['columnGap' => 42, 'columnAlignment' => 'center'];
    $document['content'][11]['props']['left'][0]['props']['contentStyle'] = ['mediaRatio' => '1 / 1', 'captionAlignment' => 'right'];
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();
    $chrome = [
        'logoId' => $this->image->id, 'logoAlt' => 'Studio mark', 'showNavigation' => true,
        'navigation' => [['label' => 'Classes', 'url' => '/home']],
        'footerText' => 'Open on Saturdays.', 'footerLinks' => [['label' => 'Privacy', 'url' => 'https://example.com/privacy']], 'phone' => '555-0100',
    ];

    $settings = route('site-chrome.update', $this->site);
    $this->put($settings, $chrome)->assertRedirect(route('site-chrome.edit', $this->site));
    $this->get(route('pages.preview', [$this->site, $this->home]))->assertInertia(fn (Assert $view) => $view
        ->where('design.chrome.settings.logoId', $this->image->id)
        ->where('design.pages.0', ['title' => $this->home->title, 'path' => '/'.$this->home->slug])
        ->where('document.content.0.props.contentStyle.gridColumns', '4')
        ->where('document.content.0.props.presentation.container.backgroundColor', '#2468ac')
        ->where('document.content.11.props.left.0.props.contentStyle.mediaRatio', '1 / 1')
        ->where('document.content.11.props.left.0.props.assetId', $this->image->id));

    $site = $this->site->refresh();
    $this->post(route('publications.store', $site), [
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => 0, 'homepage' => $this->home->id, 'subdomain' => 'studio-blocks',
    ])->assertRedirect();
    $this->put($settings, [...$chrome, 'footerText' => 'New private footer'])->assertRedirect();

    $public = 'http://studio-blocks.sites.example.test';
    $payload = $this->get($public.'/')->assertOk()->viewData('payload');
    expect($payload['design']['pageLinks']['/home'])->toBe('/')
        ->and($payload['design']['chrome']['settings']['footerText'])->toBe('Open on Saturdays.')
        ->and(sortKeys($payload['document']['content'][0]['props']['contentStyle']))->toBe(sortKeys($document['content'][0]['props']['contentStyle']))
        ->and(sortKeys($payload['document']['content'][0]['props']['presentation']))->toBe(sortKeys($document['content'][0]['props']['presentation']))
        ->and(sortKeys($payload['document']['content'][11]['props']['left'][0]['props']['contentStyle']))->toBe(sortKeys($document['content'][11]['props']['left'][0]['props']['contentStyle']))
        ->and($payload['design']['images'][0]['url'])->toBe('/_media/'.$this->image->id);
    $this->get($public.'/_media/'.$this->image->id)->assertOk();
});

it('saves and publishes formatted text inside columns while preserving plain text', function () {
    $plain = ['type' => 'Text', 'props' => ['id' => 'plain', 'heading' => 'Plain', 'body' => "Literal <strong>text</strong>\nNext line"]];
    $html = '<p><strong>Studio</strong> &amp; <em>workshop</em></p><ol start="3"><li><p>Pottery</p></li></ol>';
    $rich = ['type' => 'Text', 'props' => ['id' => 'rich', 'heading' => 'Formatted', 'body' => null, 'bodyHtml' => $html]];
    $columns = ['type' => 'Columns', 'props' => ['id' => 'columns', 'width' => 'equal', 'left' => [$rich], 'right' => []]];
    $document = ['root' => [], 'content' => [$plain, $columns]];

    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();
    $this->get(route('pages.preview', [$this->site, $this->home]))->assertInertia(fn (Assert $view) => $view
        ->where('document.content.0.props.body', $plain['props']['body'])
        ->where('document.content.1.props.left.0.props.bodyHtml', $html));

    $site = $this->site->refresh();
    $this->post(route('publications.store', $site), [
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => 0, 'homepage' => $this->home->id, 'subdomain' => 'formatted-studio',
    ])->assertRedirect();

    $payload = $this->get('http://formatted-studio.sites.example.test/')->assertOk()->viewData('payload');
    expect(sortKeys($payload['document']['content']))->toBe(sortKeys([$plain, $columns]));
});

it('rejects unsupported markup and conflicting text bodies', function () {
    $block = ['type' => 'Text', 'props' => ['id' => 'rich', 'heading' => 'Formatted', 'body' => null]];

    foreach (['<p class="custom">Studio</p>', '<img src="image.png">', '<p>'.str_repeat('a', 4001).'</p>'] as $html) {
        $block['props']['bodyHtml'] = $html;
        $this->putJson($this->draft, ['version' => 1, 'document' => ['root' => [], 'content' => [$block]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');
    }

    $block['props']['body'] = 'Plain body';
    $block['props']['bodyHtml'] = '<p>Formatted body</p>';
    $this->putJson($this->draft, ['version' => 1, 'document' => ['root' => [], 'content' => [$block]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('document');
    expect($this->home->fresh()->draft_version)->toBe(1);
});

it('validates appearance settings against each block and its outer container', function () {
    $document = libraryDocument($this->image->id);
    foreach ([
        ['gridColumns' => '5'],
        ['gridColumns' => 4],
        ['cardRadius' => -1],
        ['cardColor' => 'currentColor'],
        ['formWidth' => 400],
        ['backgroundColor' => '#000000'],
    ] as $style) {
        $document['content'][0]['props']['contentStyle'] = $style;
        $this->putJson($this->draft, ['version' => 1, 'document' => $document])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
    }

    $document['content'][0]['props']['contentStyle'] = null;
    $document['content'][0]['props']['presentation']['container'] = ['buttonColor' => '#000000'];
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])
        ->assertUnprocessable()->assertJsonValidationErrors('document');

    $document['content'][0]['props']['presentation']['container'] = null;
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();
});

it('saves a custom background image with an overlay and rejects foreign or malformed values', function () {
    $document = libraryDocument($this->image->id);
    $document['content'][0]['props']['presentation'] = [
        'tone' => 'custom',
        'container' => ['backgroundImage' => $this->image->id, 'overlayColor' => '#000000', 'overlayOpacity' => 40],
    ];
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();

    foreach ([
        ['backgroundImage' => '36cc42cf-8876-44fb-8e1f-69b9df787594'],
        ['backgroundImage' => 'not-a-uuid'],
        ['overlayOpacity' => 101],
        ['overlayColor' => 'black'],
    ] as $container) {
        $document['content'][0]['props']['presentation']['container'] = $container;
        $this->putJson($this->draft, ['version' => 1, 'document' => $document])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
    }
});

it('rejects unknown fields, unsafe embeds, duplicate nested IDs and foreign images', function () {
    $document = libraryDocument($this->image->id);
    foreach ([
        function (array &$doc): void {
            $doc['content'][7]['props']['url'] = 'https://youtube.com.evil.test/watch?v=M7lc1UVf-VE';
        },
        function (array &$doc): void {
            $doc['content'][11]['props']['left'][0]['props']['id'] = 'nested-call';
        },
        function (array &$doc): void {
            $doc['content'][1]['props']['items'][0]['assetId'] = '36cc42cf-8876-44fb-8e1f-69b9df787594';
        },
        function (array &$doc): void {
            $doc['content'][0]['props']['items'][0]['html'] = '<script>bad</script>';
        },
        function (array &$doc): void {
            $doc['content'][11]['props']['left'][0] = $doc['content'][7];
        },
        function (array &$doc): void {
            $doc['content'][10]['props']['items'][0]['url'] = '//outside.test';
        },
    ] as $mutate) {
        $invalid = $document;
        $mutate($invalid);
        $this->putJson($this->draft, ['version' => 1, 'document' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
    }

    expect($this->home->refresh()->draft_version)->toBe(1);
});

it('lets rich text have no heading while other blocks still need one', function () {
    $document = libraryDocument($this->image->id);
    $document['content'][] = ['type' => 'Text', 'props' => ['id' => 'plain', 'heading' => '', 'body' => 'Just words']];
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();

    $invalid = libraryDocument($this->image->id);
    $invalid['content'][] = ['type' => 'ImageText', 'props' => ['id' => 'headless', 'heading' => '', 'body' => 'Words', 'assetId' => null, 'alt' => null]];
    $this->putJson($this->draft, ['version' => 1, 'document' => $invalid])
        ->assertUnprocessable()->assertJsonValidationErrors('document');
});

it('allows safe links in rich text and rejects everything else', function () {
    $document = libraryDocument($this->image->id);
    $save = function (string $html, int $version = 1) use ($document) {
        $document['content'][] = ['type' => 'Text', 'props' => ['id' => 'linked', 'heading' => 'Links', 'body' => null, 'bodyHtml' => $html]];

        return $this->putJson($this->draft, ['version' => $version, 'document' => $document]);
    };

    $save('<p>See <a href="https://example.com/a?x=1&amp;y=2">our guide</a>, <a href="/about">about</a>, <a href="#section-faq">FAQ</a> or <a href="https://example.com/join?ref={{query.ref|home}}">join</a>.</p>')->assertOk();

    foreach ([
        '<p><a href="javascript:alert(1)">x</a></p>',
        '<p><a href="&#106;avascript:alert(1)">x</a></p>',
        '<p><a href="ja&Tab;vascript:alert(1)">x</a></p>',
        '<p><a href="http://example.com/">x</a></p>',
        '<p><a href="//outside.test">x</a></p>',
        '<p><a href="https://{{query.host}}.example.com/">x</a></p>',
        '<p><a href="https://example.com/" onclick="x()">x</a></p>',
        '<p><a href="https://example.com/" target="_blank">x</a></p>',
        '<p><a href="https://example.com/"><img src=x></a></p>',
    ] as $html) {
        $save($html, 2)->assertUnprocessable()->assertJsonValidationErrors('document');
    }
});

it('accepts querystring placeholders in copy and after a link host, never in the host', function () {
    $document = libraryDocument($this->image->id);
    $document['content'][0]['props']['items'][0]['title'] = 'Hello {{query.name|there}}';
    $document['content'][10]['props']['items'][0]['url'] = 'https://example.com/join?ref={{query.ref}}#{{query.a|x y}}';
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();

    foreach (['https://{{query.host}}.example.com/', 'https://example.com{{query.p}}', '{{query.url}}', 'https://example.com/{{query.a|<b>}}'] as $url) {
        $invalid = $document;
        $invalid['content'][10]['props']['items'][0]['url'] = $url;
        $this->putJson($this->draft, ['version' => 2, 'document' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
    }
});

it('restricts header and footer settings to the owner and validates logo ownership', function () {
    $input = [
        'logoId' => '36cc42cf-8876-44fb-8e1f-69b9df787594', 'logoAlt' => null, 'showNavigation' => false,
        'navigation' => [], 'footerText' => null, 'footerLinks' => [], 'phone' => null,
    ];
    $this->putJson(route('site-chrome.update', $this->site), $input)->assertUnprocessable()->assertJsonValidationErrors('logoId');
    $this->actingAs(User::factory()->create());
    $this->get(route('site-chrome.edit', $this->site))->assertNotFound();
    $this->putJson(route('site-chrome.update', $this->site), $input)->assertNotFound();
});

it('saves blank social profile presets while keeping button links required', function () {
    $section = ['type' => 'SocialLinks', 'props' => ['id' => 'social', 'iconSize' => 'large', 'items' => [
        ['label' => 'Instagram', 'url' => null],
        ['label' => 'Facebook', 'url' => ''],
        ['label' => 'YouTube', 'url' => 'https://youtube.com/@studio', 'icon' => 'globe'],
    ]]];
    $document = ['root' => [], 'content' => [$section]];
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();
    expect($this->home->refresh()->content['content'][0]['props']['items'][1]['url'])->toBeNull();

    $document['content'][0]['props']['buttonStyle'] = 'brand';
    $document['content'][0]['props']['buttonLayout'] = 'stack';
    $document['content'][0]['props']['labelDisplay'] = 'hide';
    $document['content'][0]['props']['iconShape'] = 'circle';
    $document['content'][0]['props']['iconSize'] = 31;
    $document['content'][0]['props']['iconColor'] = '#123ABC';
    $document['content'][0]['props']['iconBackground'] = '#f8ead2';
    $document['content'][0]['props']['items'][2]['icon'] = 'lucide:Coffee';
    $this->putJson($this->draft, ['version' => 2, 'document' => $document])->assertOk();
    expect($this->home->refresh()->content['content'][0]['props'])->toMatchArray([
        'buttonStyle' => 'brand',
        'buttonLayout' => 'stack',
        'labelDisplay' => 'hide',
        'iconShape' => 'circle',
        'iconSize' => 31,
        'iconColor' => '#123ABC',
        'iconBackground' => '#f8ead2',
    ])->and($this->home->content['content'][0]['props']['items'][2]['icon'])->toBe('lucide:Coffee');

    $document['content'][0]['props']['iconSize'] = 49;
    $this->putJson($this->draft, ['version' => 3, 'document' => $document])
        ->assertUnprocessable()->assertJsonValidationErrors('document');

    $document['content'][0]['props']['iconSize'] = 31;
    $document['content'][0]['props']['iconBackground'] = 'url(https://example.test/image)';
    $this->putJson($this->draft, ['version' => 3, 'document' => $document])
        ->assertUnprocessable()->assertJsonValidationErrors('document');

    $document['content'][0]['props']['iconBackground'] = null;
    $document['content'][0]['props']['items'][2]['icon'] = 'lucide:<svg/>';
    $this->putJson($this->draft, ['version' => 3, 'document' => $document])
        ->assertUnprocessable()->assertJsonValidationErrors('document');

    $document['content'][0]['props'] = $section['props'];
    unset($document['content'][0]['props']['iconSize'], $document['content'][0]['props']['items'][2]['icon']);
    $document['content'][0]['type'] = 'ButtonGroup';
    $this->putJson($this->draft, ['version' => 3, 'document' => $document])
        ->assertUnprocessable()->assertJsonValidationErrors('document');
});

it('publishes section styles, anchors, and styled CTA icons while keeping draft-only blocks and assets private', function () {
    $ctaStyle = [
        'headingSize' => 44, 'bodyFont' => 'sans', 'buttonWidth' => '100%', 'buttonHoverBackground' => '#123abc',
        'buttonBorderStyle' => 'dashed', 'iconDirection' => 'column', 'iconSize' => 32, 'bodyGap' => 0,
    ];
    $document = ['root' => [], 'content' => [
        ['type' => 'CallToAction', 'props' => [
            'id' => 'jump', 'heading' => 'See details', 'body' => null, 'linkLabel' => 'More', 'linkUrl' => '#section-details',
            'linkIcon' => 'lucide:ArrowRight',
            'ctaStyle' => $ctaStyle,
        ]],
        ['type' => 'Text', 'props' => [
            'id' => 'public-copy', 'heading' => 'Details', 'body' => null,
            'presentation' => ['tone' => 'accent', 'alignment' => 'center', 'spacing' => 'compact', 'width' => 'narrow', 'anchor' => 'details', 'visibility' => 'mobile-desktop'],
        ]],
        ['type' => 'Columns', 'props' => [
            'id' => 'columns', 'width' => 'equal',
            'left' => [['type' => 'Image', 'props' => [
                'id' => 'private-photo', 'assetId' => $this->image->id, 'caption' => 'Private example',
                'presentation' => ['visibility' => 'hidden'],
            ]]],
            'right' => [],
        ]],
    ]];

    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertOk();
    $this->get(route('pages.edit', [$this->site, $this->home]))->assertInertia(fn (Assert $view) => $view
        ->where('document.content.0.props.linkIcon', 'lucide:ArrowRight')
        ->where('document.content.0.props.ctaStyle', $ctaStyle)
        ->where('document.content.1.props.presentation.tone', 'accent')
        ->where('document.content.2.props.left.0.props.caption', 'Private example'));

    $site = $this->site->refresh();
    $this->post(route('publications.store', $site), [
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => 0, 'homepage' => $this->home->id, 'subdomain' => 'styled-studio',
    ])->assertRedirect();

    $public = 'http://styled-studio.sites.example.test';
    $payload = $this->get($public.'/')->assertOk()->assertDontSee('Private example')->viewData('payload');
    expect($payload['design']['images'])->toBe([])
        ->and($payload['document']['content'][0]['props']['linkIcon'])->toBe('lucide:ArrowRight')
        ->and(sortKeys($payload['document']['content'][0]['props']['ctaStyle']))->toBe(sortKeys($ctaStyle))
        ->and($payload['document']['content'][1]['props']['presentation']['anchor'])->toBe('details')
        ->and($payload['document']['content'][1]['props']['presentation']['visibility'])->toBe('mobile-desktop')
        ->and($payload['document']['content'][2]['props']['left'])->toBe([]);
    $this->get($public.'/_media/'.$this->image->id)->assertNotFound();

    $document['content'][0]['props']['linkIcon'] = '<svg>';
    $this->putJson($this->draft, ['version' => 2, 'document' => $document])
        ->assertUnprocessable()->assertJsonValidationErrors('document');

    $document['content'][0]['props']['linkIcon'] = null;
    foreach ([
        ['buttonBorderWidth' => 13],
        ['headingSize' => '44'],
        ['buttonColor' => 'var(--site-ink)'],
        ['iconDirection' => 'arbitrary'],
        ['style' => 'display:none'],
    ] as $invalidStyle) {
        $document['content'][0]['props']['ctaStyle'] = $invalidStyle;
        $this->putJson($this->draft, ['version' => 2, 'document' => $document])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
    }
    $document['content'][0]['props']['ctaStyle'] = null;
    $this->putJson($this->draft, ['version' => 2, 'document' => $document])->assertOk();
    $this->get(route('pages.edit', [$this->site, $this->home]))->assertInertia(fn (Assert $view) => $view
        ->where('document.content.0.props.linkIcon', null)
        ->where('document.content.0.props.ctaStyle', null));
});

it('rejects arbitrary styles and duplicate anchors, including inside columns', function () {
    $document = libraryDocument($this->image->id);
    $document['content'][0]['props']['presentation'] = ['tone' => 'custom', 'color' => 'red'];
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])->assertUnprocessable();

    $document['content'][0]['props']['presentation'] = ['anchor' => 'studio'];
    $document['content'][11]['props']['left'][0]['props']['presentation'] = ['anchor' => 'studio'];
    $this->putJson($this->draft, ['version' => 1, 'document' => $document])
        ->assertUnprocessable()->assertJsonValidationErrors('document');
});

it('saves a Hero with a layout, image and buttons, and still accepts a legacy Hero', function () {
    $legacy = ['type' => 'Hero', 'props' => ['id' => 'hero-old', 'heading' => 'Hello', 'body' => null]];
    $hero = ['type' => 'Hero', 'props' => [
        'id' => 'hero-new', 'layout' => 'split', 'eyebrow' => 'Pottery classes',
        'heading' => 'Make something', 'body' => 'Weekly workshops.',
        'assetId' => $this->image->id, 'alt' => 'Studio shelves',
        'linkLabel' => 'Book a class', 'linkUrl' => '/home',
        'secondaryLabel' => 'Learn more', 'secondaryUrl' => 'https://example.com/',
    ]];

    $this->putJson($this->draft, ['version' => 1, 'document' => ['root' => [], 'content' => [$legacy]]])->assertOk();
    $this->putJson($this->draft, ['version' => 2, 'document' => ['root' => [], 'content' => [$hero]]])->assertOk();
});

it('rejects a Hero with an unknown layout, an unsafe link, or an image from outside the site', function (array $props) {
    $hero = ['type' => 'Hero', 'props' => ['id' => 'hero', 'heading' => 'Hello', 'body' => null, ...$props]];

    $this->putJson($this->draft, ['version' => 1, 'document' => ['root' => [], 'content' => [$hero]]])
        ->assertUnprocessable();
})->with([
    'layout' => [['layout' => 'spiral']],
    'link' => [['linkLabel' => 'Go', 'linkUrl' => 'javascript:alert(1)']],
    'image id' => [['assetId' => 'not-a-uuid']],
]);

it('saves Services and Text layout variants and rejects unknown ones', function () {
    $services = ['type' => 'Services', 'props' => [
        'id' => 'services', 'heading' => 'What we do', 'body' => null, 'layout' => 'rows',
        'items' => [['title' => 'Repairs', 'body' => 'Fast fixes.', 'price' => null, 'url' => null, 'linkLabel' => null, 'assetId' => null, 'alt' => null]],
    ]];
    $text = ['type' => 'Text', 'props' => ['id' => 'about', 'heading' => 'About', 'body' => 'Hello', 'layout' => 'columns']];

    $this->putJson($this->draft, ['version' => 1, 'document' => ['root' => [], 'content' => [$services, $text]]])->assertOk();

    foreach ([['Services', 'spiral'], ['Text', 'grid']] as [$type, $layout]) {
        $block = $type === 'Services' ? $services : $text;
        $block['props']['layout'] = $layout;
        $this->putJson($this->draft, ['version' => 2, 'document' => ['root' => [], 'content' => [$block]]])
            ->assertUnprocessable();
    }
});

it('publishes header and footer layout options and rejects unknown ones', function () {
    $settings = route('site-chrome.update', $this->site);
    $chrome = [
        'logoId' => null, 'logoAlt' => null, 'showNavigation' => true, 'navigation' => [],
        'footerText' => null, 'footerLinks' => [], 'phone' => null,
        'headerLayout' => 'middle', 'headerTone' => 'dark', 'headerSticky' => true,
        'headerButton' => ['label' => 'Book now', 'url' => '/home'],
        'footerLayout' => 'columns', 'footerTone' => 'accent', 'footerCopyright' => true,
        'socialLinks' => [['label' => 'Instagram', 'url' => 'https://instagram.com/studio']],
    ];

    $this->put($settings, $chrome)->assertSessionHasNoErrors()->assertRedirect();
    expect(sortKeys($this->site->refresh()->chrome))->toBe(sortKeys($chrome));

    $this->putJson($settings, [
        ...$chrome,
        'headerLayout' => 'floating',
        'footerTone' => 'pink',
        'headerButton' => ['label' => 'Run', 'url' => 'javascript:alert(1)'],
        'socialLinks' => [['label' => 'Bad', 'url' => 'javascript:alert(1)']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['headerLayout', 'footerTone', 'headerButton.url', 'socialLinks.0.url']);

    $this->put($settings, [...$chrome, 'headerButton' => null])->assertSessionHasNoErrors();
    expect($this->site->refresh()->chrome['headerButton'])->toBeNull();
    $this->get(route('site-chrome.edit', $this->site))->assertInertia(fn (Assert $view) => $view->has('pages', 1));
});

it('hides the header or its title, and keeps a header that always has something to show', function () {
    $settings = route('site-chrome.update', $this->site);
    $chrome = [
        'logoId' => null, 'logoAlt' => null, 'showNavigation' => true, 'navigation' => [],
        'footerText' => null, 'footerLinks' => [], 'phone' => null,
    ];

    // Settings saved before these options existed carry neither key.
    $this->put($settings, $chrome)->assertSessionHasNoErrors();
    expect($this->site->refresh()->chrome)->not->toHaveKeys(['headerHidden', 'headerTitleHidden']);

    // Without a logo, hiding the title would leave an empty bar.
    $this->putJson($settings, [...$chrome, 'headerTitleHidden' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('headerTitleHidden');
    $this->putJson($settings, [...$chrome, 'headerHidden' => 'sometimes'])
        ->assertUnprocessable()->assertJsonValidationErrors('headerHidden');
    expect($this->site->refresh()->chrome)->not->toHaveKey('headerTitleHidden');

    $withLogo = [...$chrome, 'logoId' => $this->image->id, 'headerTitleHidden' => true];
    $this->put($settings, $withLogo)->assertSessionHasNoErrors();
    expect($this->site->refresh()->chrome['headerTitleHidden'])->toBeTrue();

    // A logo from another website never counts.
    $other = User::factory()->create()->sites()->create(['name' => 'Other'])
        ->images()->create(['name' => 'other.png', 'mime_type' => 'image/png']);
    $this->putJson($settings, [...$withLogo, 'logoId' => $other->id])
        ->assertUnprocessable()->assertJsonValidationErrors('logoId');

    // A hidden header needs neither; the title choice is then moot.
    $this->put($settings, [...$chrome, 'headerHidden' => true, 'headerTitleHidden' => true])->assertSessionHasNoErrors();
    $saved = $this->site->refresh()->chrome;
    expect($saved['headerHidden'])->toBeTrue()
        ->and(SiteDesign::menus($this->site)['header'])->toBe('hidden');

    $this->put($settings, [...$chrome, 'headerHidden' => false])->assertSessionHasNoErrors();
    expect($this->site->refresh()->chrome['headerHidden'])->toBeFalse()
        ->and(SiteDesign::menus($this->site)['header'])->toBe('pages');
    $this->get(route('site-chrome.edit', $this->site))
        ->assertInertia(fn (Assert $view) => $view->where('chrome.headerHidden', false));
});

it('carries the header options into the published page', function () {
    $settings = route('site-chrome.update', $this->site);
    $this->put($settings, [
        'logoId' => $this->image->id, 'logoAlt' => null, 'showNavigation' => true, 'navigation' => [],
        'footerText' => null, 'footerLinks' => [], 'phone' => null,
        'headerHidden' => true, 'headerTitleHidden' => true,
    ])->assertSessionHasNoErrors();
    $site = $this->site->refresh();
    $this->post(route('publications.store', $site), [
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => 0, 'homepage' => $this->home->id, 'subdomain' => 'studio-header',
    ])->assertSessionHasNoErrors();

    $payload = $this->get('http://studio-header.sites.example.test/')->viewData('payload');
    expect($payload['design']['chrome']['settings'])->toMatchArray(['headerHidden' => true, 'headerTitleHidden' => true]);
});

it('lists pages in the menus their settings choose, once published', function () {
    $about = $this->site->pages()->create(['title' => 'About', 'slug' => 'about', 'content' => ['root' => [], 'content' => []]]);
    $menus = fn (string $url) => collect($this->get($url)->viewData('payload')['navigation'])
        ->map(fn (array $page) => [$page['title'], $page['header'], $page['footer']])->all();
    $site = $this->site->refresh();
    $this->post(route('publications.store', $site), [
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => 0, 'homepage' => $this->home->id, 'subdomain' => 'studio-menus',
    ])->assertSessionHasNoErrors();
    $public = 'http://studio-menus.sites.example.test/';
    // Built now: visiting the public host changes where later routes point.
    $settings = route('pages.update', [$site, $about]);
    $publish = route('publications.store', $site);
    expect($menus($public))->toBe([['Home', true, false], ['About', true, false]]);

    $this->put($settings, [
        'title' => 'About', 'slug' => 'about', 'show_in_header' => '0', 'show_in_footer' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($menus($public))->toBe([['Home', true, false], ['About', true, false]]);

    $site->refresh();
    $pages = $site->pages()->oldest('id')->get();
    expect(SiteSnapshot::changes($site, $site->publications()->find($site->live_publication_id)->snapshot, $pages, $this->home->id))
        ->not->toBeEmpty();
    $this->post($publish, [
        'source' => SiteSnapshot::fingerprint($site, $pages),
        'version' => $site->publication_version, 'homepage' => $this->home->id,
    ])->assertSessionHasNoErrors();
    expect($menus($public))->toBe([['Home', true, false], ['About', false, true]]);
});
