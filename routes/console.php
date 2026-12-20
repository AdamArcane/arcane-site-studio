<?php

use App\Analytics\Analytics;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Jobs\ReconcileNinjaSubscription;
use App\Models\NinjaSubscription;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:set {email} {--revoke}', function () {
    $email = $this->argument('email');
    $user = User::query()->where('email', strtolower(is_string($email) ? $email : ''))->first();

    if ($user === null) {
        $this->error('No account uses that email address.');

        return Command::FAILURE;
    }

    $grant = ! $this->option('revoke');
    $user->forceFill(['is_admin' => $grant])->save();
    $this->info($grant ? "{$user->email} is now an admin." : "{$user->email} is no longer an admin.");

    if ($grant && ! $user->hasEnabledTwoFactorAuthentication()) {
        $this->warn('Turn on two-factor authentication under Security settings before opening /admin.');
    }

    return Command::SUCCESS;
})->purpose('Grant or revoke access to the admin area');

Artisan::command('analytics:prune', function () {
    Analytics::prune();
    $this->info('Old visit counts removed.');
})->purpose('Remove visit counts past their history and the previous days\' visitor hashes');

Schedule::command('analytics:prune')->dailyAt('03:10');

Artisan::command('billing:ninja-link {email} {client}', function () {
    $email = $this->argument('email');
    $client = $this->argument('client');
    if (! is_string($email) || ! is_string($client)) {
        $this->error('Specify one verified email and one Invoice Ninja client ID.');

        return Command::FAILURE;
    }
    $user = User::query()->where('email', $email)->firstOrFail();
    try {
        Cache::lock('billing-user-'.$user->id, 300)->block(5, fn () => app(InvoiceNinjaBilling::class)->link($user, $client));
    } catch (InvoiceNinjaException $exception) {
        $this->error($exception->getMessage());

        return Command::FAILURE;
    }
    $this->info('The verified billing contact is linked.');

    return Command::SUCCESS;
})->purpose('Link an existing Invoice Ninja client after confirming ownership and USD settings');

Artisan::command('billing:ninja-reconcile', function () {
    if (! InvoiceNinjaBilling::configured()) {
        $this->warn('Invoice Ninja is not configured.');

        return Command::SUCCESS;
    }
    NinjaSubscription::query()->whereNotNull('recurring_id')
        ->eachById(fn (NinjaSubscription $subscription) => ReconcileNinjaSubscription::dispatch($subscription->id));

    return Command::SUCCESS;
})->purpose('Queue authenticated Invoice Ninja billing reconciliation');

Artisan::command('billing:ninja-review', function () {
    // No provider credentials, personal data, or invitation links in this output.
    $this->table(['Order', 'Site', 'Recurring invoice', 'Status', 'Last synced', 'Issue'],
        NinjaSubscription::query()
            ->where(fn ($query) => $query->whereNotNull('sync_error')->orWhereNull('recurring_id')->orWhere('status', 'review'))
            ->get()->map(fn (NinjaSubscription $subscription) => [
                $subscription->reference, $subscription->site_id, $subscription->recurring_id,
                $subscription->status, $subscription->last_synced_at?->toDateTimeString(), $subscription->sync_error,
            ])->all());
})->purpose('Show Invoice Ninja orders requiring operator review');

Schedule::command('billing:ninja-reconcile')->everyFifteenMinutes()->withoutOverlapping();
