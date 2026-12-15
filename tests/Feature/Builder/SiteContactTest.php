<?php

use App\Jobs\SendContactNotification;
use App\Mail\ConfirmNotificationAddress;
use App\Mail\ContactNotification;
use App\Models\User;
use App\Publishing\SiteSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Pottery Studio']);
    $this->site = $this->owner->sites()->sole();
    $this->page = $this->site->pages()->sole();
    $this->endpoint = 'http://pottery.sites.example.test/_contact/home';
    $this->inbox = route('contact-inbox.index', $this->site);
    $this->settings = route('contact-notifications.update', $this->site);
    $this->publish = route('publications.store', $this->site);
    $this->offline = route('publications.destroy', $this->site);
    $this->document = ['root' => [], 'content' => [[
        'type' => 'ContactForm',
        'props' => ['id' => 'questions', 'heading' => 'Ask about workshops', 'body' => null],
    ]]];
    $this->draft = route('pages.draft', [$this->site, $this->page]);
    $this->putJson($this->draft, ['document' => $this->document, 'version' => 1])->assertOk();
});

function publishContactDraft(): int
{
    $site = test()->site->refresh();

    test()->post(test()->publish, [
        'subdomain' => 'pottery',
        'homepage' => test()->page->id,
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => $site->publication_version,
    ])->assertRedirect();

    return $site->refresh()->live_publication_id;
}

function contactPayload(int $publication): array
{
    return [
        'publication' => $publication,
        'form' => 'questions',
        'name' => 'Alex Visitor',
        'email' => 'alex@example.test',
        'message' => 'Are Saturday workshops available?',
    ];
}

it('accepts visitor messages only on a published form and shows them to the site owner', function () {
    $this->postJson($this->endpoint, contactPayload(1))->assertNotFound();
    $publication = publishContactDraft();
    auth()->logout();

    $this->postJson($this->endpoint, contactPayload($publication), ['Origin' => 'https://other.example.test'])->assertForbidden();
    $this->postJson($this->endpoint, [...contactPayload($publication), 'email' => 'invalid'])->assertUnprocessable();
    $this->postJson($this->endpoint, [...contactPayload($publication), 'form' => 'unknown'])->assertNotFound();
    $this->postJson($this->endpoint, [...contactPayload($publication), 'website' => 'spam'])->assertCreated();
    $this->postJson($this->endpoint, contactPayload($publication))->assertCreated()
        ->assertJsonPath('message', 'Message received.')->assertHeaderMissing('Set-Cookie');

    $message = $this->site->contactSubmissions()->sole();
    expect($message->page_title)->toBe('Home')->and($message->publication_id)->toBe($publication);
    $this->get($this->inbox)->assertRedirect();
    $this->actingAs(User::factory()->create())->get($this->inbox)->assertNotFound();
    $response = $this->actingAs($this->owner)->get($this->inbox)
        ->assertInertia(fn (Assert $view) => $view
            ->component('sites/contact-inbox')
            ->where('submissions.data.0.name', 'Alex Visitor')
            ->where('submissions.data.0.message', 'Are Saturday workshops available?'));
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('keeps submissions scoped to the live publication and disables forms after unpublish', function () {
    $original = publishContactDraft();
    $this->putJson($this->draft, ['version' => 2, 'document' => ['root' => [], 'content' => []]])->assertOk();
    $this->postJson($this->endpoint, contactPayload($original))->assertCreated();

    $updated = publishContactDraft();
    $this->postJson($this->endpoint, contactPayload($original))->assertConflict();
    $this->postJson($this->endpoint, contactPayload($updated))->assertNotFound();
    $this->delete($this->offline, ['version' => 2])->assertRedirect();
    $this->postJson($this->endpoint, contactPayload($original))->assertNotFound();
    expect($this->site->contactSubmissions()->count())->toBe(1);
});

it('limits rapid public contact submissions', function () {
    $publication = publishContactDraft();
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $this->postJson($this->endpoint, [...contactPayload($publication), 'website' => 'spam'])->assertCreated();
    }
    $this->postJson($this->endpoint, contactPayload($publication))->assertTooManyRequests();
    expect($this->site->contactSubmissions()->exists())->toBeFalse();
});

it('emails the owner about each new message and lets them reply to the visitor', function () {
    Mail::fake();
    $publication = publishContactDraft();

    $this->postJson($this->endpoint, [...contactPayload($publication), 'website' => 'spam'])->assertCreated();
    Mail::assertNothingOutgoing();
    $this->postJson($this->endpoint, contactPayload($publication))->assertCreated();

    Mail::assertSent(ContactNotification::class, function (ContactNotification $mail) {
        $mail->assertHasTo($this->owner->email)->assertHasReplyTo('alex@example.test')
            ->assertSeeInText('Alex Visitor')->assertSeeInText('Are Saturday workshops available?')
            ->assertSeeInText(rtrim((string) config('app.url'), '/')."/sites/{$this->site->id}/contact-inbox");

        return true;
    });

    // A repeated job does not send again.
    (new SendContactNotification($this->site->contactSubmissions()->sole()->id))->handle();
    Mail::assertSent(ContactNotification::class, 1);
});

it('keeps collecting messages when the owner’s email allowance is used up', function (string $limit) {
    Mail::fake();
    config(["publishing.contact_notifications.{$limit}" => 1]);
    $publication = publishContactDraft();

    $this->postJson($this->endpoint, contactPayload($publication))->assertCreated();
    // Deleting the message does not free up the allowance.
    $this->site->contactSubmissions()->delete();
    $this->postJson($this->endpoint, contactPayload($publication))->assertCreated();

    Mail::assertSent(ContactNotification::class, 1);
    expect($this->site->contactSubmissions()->count())->toBe(1);
})->with(['per_day', 'per_month']);

it('emails no one whose address is unverified', function () {
    Mail::fake();
    $publication = publishContactDraft();
    $this->owner->forceFill(['email_verified_at' => null])->save();

    $this->postJson($this->endpoint, contactPayload($publication))->assertCreated();

    Mail::assertNothingOutgoing();
});

function saveNotifications(bool $enabled, ?string $email): TestResponse
{
    return test()->actingAs(test()->owner)
        ->put(test()->settings, ['enabled' => $enabled, 'email' => $email]);
}

it('sends nothing once the owner turns notifications off', function () {
    Mail::fake();
    $publication = publishContactDraft();
    saveNotifications(false, null)->assertSessionHasNoErrors();

    $this->postJson($this->endpoint, contactPayload($publication))->assertCreated();

    Mail::assertNothingOutgoing();
    expect($this->site->contactSubmissions()->count())->toBe(1);
});

it('uses a chosen address only after it is confirmed from its own inbox', function () {
    Mail::fake();
    $publication = publishContactDraft();
    $send = fn () => $this->postJson($this->endpoint, contactPayload($publication))->assertCreated();
    saveNotifications(true, 'Desk@Example.test')->assertSessionHasNoErrors();

    $link = null;
    Mail::assertSent(ConfirmNotificationAddress::class, function (ConfirmNotificationAddress $mail) use (&$link) {
        $link = $mail->url;

        return $mail->hasTo('desk@example.test');
    });
    $send();
    Mail::assertSent(ContactNotification::class, fn (ContactNotification $mail) => $mail->hasTo($this->owner->email));

    auth()->logout();
    $this->get(Str::before($link, '&signature='))->assertForbidden();
    // Opening the link, as a mail scanner does, confirms nothing.
    $this->get($link)->assertOk()->assertSee('Yes, send them here');
    expect($this->site->refresh()->contact_notification_email_verified_at)->toBeNull();
    $this->post($link)->assertRedirect($link);
    $this->get($link)->assertOk()->assertSee('Address confirmed');

    $send();
    Mail::assertSent(ContactNotification::class, fn (ContactNotification $mail) => $mail->hasTo('desk@example.test'));

    // Saving the confirmed address again keeps it confirmed; a new one does not inherit it.
    saveNotifications(true, 'desk@example.test');
    expect($this->site->refresh()->contactNotificationRecipient())->toBe('desk@example.test');
    Mail::assertSent(ConfirmNotificationAddress::class, 1);
    saveNotifications(true, 'other@example.test');
    expect($this->site->refresh()->contactNotificationRecipient())->toBe($this->owner->email);
    $this->get($link)->assertNotFound();
});

it('treats a blank or account address as the default and sends no confirmation', function (?string $email) {
    Mail::fake();

    saveNotifications(true, $email === 'account' ? Str::upper($this->owner->email) : $email)->assertSessionHasNoErrors();

    expect($this->site->refresh()->contact_notification_email)->toBeNull();
    Mail::assertNothingOutgoing();
})->with([null, '', 'account']);

it('limits confirmation emails and keeps settings to the owner', function () {
    Mail::fake();
    foreach (range(1, 5) as $number) {
        saveNotifications(true, "desk{$number}@example.test")->assertSessionHasNoErrors();
    }
    saveNotifications(true, 'desk6@example.test')->assertSessionHasErrors('email');
    Mail::assertSent(ConfirmNotificationAddress::class, 5);
    saveNotifications(true, 'not an address')->assertSessionHasErrors('email');

    $this->actingAs(User::factory()->create())
        ->put(route('contact-notifications.update', $this->site), ['enabled' => false])
        ->assertNotFound();
    expect($this->site->refresh()->contact_notifications_enabled)->toBeTrue();
});
