<?php

use App\Models\User;
use App\Publishing\SiteSnapshot;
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
    $this->putJson($this->draft, ['version' => 1, 'document' => libraryDocument($this->image->id)])->assertOk();
    $chrome = [
        'logoId' => $this->image->id, 'logoAlt' => 'Studio mark', 'showNavigation' => true,
        'navigation' => [['label' => 'Classes', 'url' => '/home']],
        'footerText' => 'Open on Saturdays.', 'footerLinks' => [['label' => 'Privacy', 'url' => 'https://example.com/privacy']], 'phone' => '555-0100',
    ];

    $settings = route('site-chrome.update', $this->site);
    $this->put($settings, $chrome)->assertRedirect(route('site-chrome.edit', $this->site));
    $this->get(route('pages.preview', [$this->site, $this->home]))->assertInertia(fn (Assert $view) => $view
        ->where('design.chrome.settings.logoId', $this->image->id)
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
        ->and($payload['design']['images'][0]['url'])->toBe('/_media/'.$this->image->id);
    $this->get($public.'/_media/'.$this->image->id)->assertOk();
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
