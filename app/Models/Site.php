<?php

namespace App\Models;

use App\Billing\AccountPlan;
use App\Billing\Billing;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property User $user
 * @property string|null $website_brief
 * @property array<string, mixed>|null $website_details
 *
 * @phpstan-type SiteLink array{label: string, url: string}
 * @phpstan-type Chrome array{logoId: string|null, logoAlt: string|null, showNavigation: bool, navigation: list<SiteLink>, footerText: string|null, footerLinks: list<SiteLink>, phone: string|null, headerLayout?: string, headerTone?: string, headerSticky?: bool, headerHidden?: bool, headerTitleHidden?: bool, headerButton?: SiteLink|null, footerLayout?: string, footerTone?: string, footerCopyright?: bool, socialLinks?: list<SiteLink>}
 * @phpstan-type Seo array{faviconId: string|null, description: string|null, shareImageId: string|null, hideFromSearch?: bool}
 *
 * @property array<string, string>|null $theme
 * @property Chrome|null $chrome
 * @property Seo|null $seo
 * @property string|null $custom_css
 * @property string|null $public_subdomain
 * @property int|null $homepage_page_id
 * @property int|null $live_publication_id
 * @property int $publication_version
 * @property Carbon|null $suspended_at
 * @property Carbon|null $archived_at
 * @property bool $custom_domains_enabled
 * @property bool $contact_notifications_enabled
 * @property string|null $contact_notification_email
 * @property Carbon|null $contact_notification_email_verified_at
 * @property SiteDomain|null $domain
 */
#[Fillable(['name', 'website_brief', 'website_details'])]
class Site extends Model
{
    /** Point visitors at a publication, or take the website offline with null. */
    public function makeLive(?int $publicationId): void
    {
        $this->live_publication_id = $publicationId;
        $this->publication_version++;
        $this->save();
    }

    /** Whether an operator has suspended this website or the account that owns it. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null || $this->user->suspended_at !== null;
    }

    /**
     * Where to email new contact messages, or null to send nothing. A chosen
     * address is used once confirmed; until then the account email stands in.
     */
    public function contactNotificationRecipient(): ?string
    {
        // A website created in this request has not loaded the column default.
        if (($this->getAttributes()['contact_notifications_enabled'] ?? true) == false) {
            return null;
        }

        return $this->contactAddress();
    }

    /**
     * The owner's confirmed address: the chosen one once confirmed, else the
     * verified account email. Visitors reply to it, even with notifications off.
     */
    public function contactAddress(): ?string
    {
        if ($this->contact_notification_email !== null && $this->contact_notification_email_verified_at !== null) {
            return $this->contact_notification_email;
        }

        return $this->user->email_verified_at === null ? null : $this->user->email;
    }

    /** Granted by the operator, or paid for with a subscription. */
    public function hasPlus(): bool
    {
        return $this->custom_domains_enabled || (AccountPlan::enabled()
            ? AccountPlan::for($this->user) === 'plus'
            : Billing::subscription($this) !== null);
    }

    public function customDomainsAllowed(): bool
    {
        return $this->hasPlus();
    }

    /**
     * Whether this website gets what Plus sells. An installation that does not
     * sell Plus holds nothing back.
     */
    public function hasPlusFeatures(): bool
    {
        return ! Billing::selling() || $this->hasPlus();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasOne<SiteDomain, $this> */
    public function domain(): HasOne
    {
        return $this->hasOne(SiteDomain::class);
    }

    /** @return HasMany<AiUsageRecord, $this> */
    public function aiUsage(): HasMany
    {
        return $this->hasMany(AiUsageRecord::class);
    }

    /** @return HasMany<AssistantMessage, $this> */
    public function assistantMessages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class);
    }

    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /** @return HasMany<PageGeneration, $this> */
    public function pageGenerations(): HasMany
    {
        return $this->hasMany(PageGeneration::class);
    }

    /** @return HasMany<SiteImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(SiteImage::class);
    }

    /** @return HasMany<ContactSubmission, $this> */
    public function contactSubmissions(): HasMany
    {
        return $this->hasMany(ContactSubmission::class);
    }

    /** @return HasMany<SitePublication, $this> */
    public function publications(): HasMany
    {
        return $this->hasMany(SitePublication::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'theme' => 'array',
            'chrome' => 'array',
            'seo' => 'array',
            'website_details' => 'array',
            'homepage_page_id' => 'integer',
            'live_publication_id' => 'integer',
            'publication_version' => 'integer',
            'suspended_at' => 'datetime',
            'archived_at' => 'datetime',
            'custom_domains_enabled' => 'boolean',
            'contact_notifications_enabled' => 'boolean',
            'contact_notification_email_verified_at' => 'datetime',
        ];
    }
}
