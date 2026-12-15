<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Models\User;
use App\Publishing\PublishingHost;
use App\Publishing\SiteSnapshot;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

/**
 * @phpstan-type Example array{name: string, summary: string, heading: string, body: string, alt: string, accent: string, surface: string, sections: array<string, string>}
 */
class PublishMarketingExamples extends Command
{
    protected $signature = 'marketing:publish-examples {email : Verified Studio account that will own the demos}';

    protected $description = 'Publish the three editable marketing example websites';

    public function handle(): int
    {
        $owner = User::query()->where('email', strtolower((string) $this->argument('email')))->first();
        if ($owner === null || ! $owner->hasVerifiedEmail() || $owner->suspended_at !== null) {
            $this->error('Choose an active Studio account with a verified email address.');

            return self::FAILURE;
        }

        /** @var array<string, Example> $examples */
        $examples = config('marketing-examples.examples');
        foreach ($examples as $slug => $example) {
            $label = 'demo-'.$slug;
            $url = PublishingHost::url($label);
            if ($url === null) {
                $this->error("No publishing address is configured for {$label}.");

                return self::FAILURE;
            }

            $existing = Site::query()->where('public_subdomain', $label)->first();
            if ($existing !== null) {
                if ($existing->user_id === $owner->id && $existing->live_publication_id !== null && ! $existing->isSuspended()) {
                    $this->line("Already published: {$url}");

                    continue;
                }

                $this->error("The address {$url} is already assigned. Check that website in Studio.");

                return self::FAILURE;
            }

            $this->publish($owner, $label, $slug, $example);
            $this->info("Published {$example['name']}: {$url}");
        }

        return self::SUCCESS;
    }

    /** @param Example $example */
    private function publish(User $owner, string $label, string $slug, array $example): void
    {
        $image = File::get(database_path('seeders/assets/marketing-examples/'.$slug.'.webp'));
        $disk = Storage::disk('site-media');
        $storedPath = null;

        try {
            DB::transaction(function () use ($owner, $label, $slug, $example, $image, $disk, &$storedPath): void {
                $site = $owner->sites()->create(['name' => $example['name']]);
                $site->forceFill([
                    'public_subdomain' => $label,
                    'contact_notifications_enabled' => false,
                    'theme' => ['accent' => $example['accent'], 'surface' => $example['surface']] + SiteDesign::DEFAULT_THEME,
                    'chrome' => [
                        'logoId' => null,
                        'logoAlt' => null,
                        'showNavigation' => true,
                        'navigation' => [['label' => 'Project notes', 'url' => '#section-notes']],
                        'footerText' => 'A fictional example built with Arcane Site Studio.',
                        'footerLinks' => [],
                        'phone' => null,
                    ],
                ])->save();

                $asset = $site->images()->create(['name' => $slug.'.webp', 'mime_type' => 'image/webp']);
                $storedPath = SiteImageStorage::path($site, $asset->id);
                if (! $disk->put($storedPath, $image)) {
                    throw new RuntimeException("Could not store the demo image for {$label}.");
                }

                $document = $this->document($slug, $example, $asset->id);
                Validator::validate(['document' => $document], ['document' => [new PuckDocument($site)]]);
                $page = $site->pages()->create([
                    'title' => 'Home',
                    'slug' => 'home',
                    'content' => $document,
                    'seo_title' => $example['name'],
                    'seo_description' => $example['summary'],
                ]);
                $snapshot = SiteSnapshot::capture($site, $site->pages()->get(), $page->id);
                $site->makeLive($site->publications()->create(['snapshot' => $snapshot])->id);
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                rescue(fn () => $disk->delete($storedPath));
            }

            throw $exception;
        }
    }

    /** @param Example $example
     * @return array{root: array{}, content: list<array{type: string, props: array<string, mixed>}>}
     */
    private function document(string $slug, array $example, string $imageId): array
    {
        $image = ['assetId' => $imageId, 'alt' => $example['alt']];
        $blocks = [
            $this->block('Hero', 'intro', $example['heading'], $example['body'], [
                'presentation' => ['tone' => 'tint', 'spacing' => 'compact'],
            ]),
            ['type' => 'Image', 'props' => ['id' => 'photo'] + $image],
        ];

        foreach ($example['sections'] as $heading => $body) {
            $blocks[] = $this->block('Text', 'notes', $heading, $body, [
                'presentation' => ['anchor' => 'notes'],
            ]);
        }

        $blocks[] = match ($slug) {
            'kiln-notes' => $this->block('Gallery', 'gallery', 'A few pieces from the kiln', null, [
                'items' => [$image + ['caption' => 'Recent experiments in olive, cream, and rust.']],
            ]),
            'spoke-and-spanner' => $this->block('ContactForm', 'inquiry', 'Ask about a repair', 'This form is part of a fictional demo. Use sample details if you try it.'),
            default => $this->block('CallToAction', 'read-notes', 'See what’s in the notebook', null, [
                'linkLabel' => 'Read the latest notes',
                'linkUrl' => '#section-notes',
            ]),
        };

        return ['root' => [], 'content' => $blocks];
    }

    /** @param array<string, mixed> $props
     * @return array{type: string, props: array<string, mixed>}
     */
    private function block(string $type, string $id, string $heading, ?string $body, array $props = []): array
    {
        return ['type' => $type, 'props' => ['id' => $id, 'heading' => $heading, 'body' => $body] + $props];
    }
}
