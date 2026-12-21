<?php

use App\Analytics\Analytics;
use App\Billing\AccountPlan;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Billing\SiteLimitGrace;
use App\Jobs\ReconcileNinjaAccount;
use App\Models\NinjaBillingAccount;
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
    NinjaBillingAccount::query()->whereNotNull('client_id')
        ->eachById(fn (NinjaBillingAccount $account) => ReconcileNinjaAccount::dispatch($account->id));

    return Command::SUCCESS;
})->purpose('Queue authenticated account subscription reconciliation');

Artisan::command('billing:ninja-review', function () {
    $this->table(['Account', 'Issue'], NinjaBillingAccount::query()->whereNotNull('sync_error')
        ->get()->map(fn (NinjaBillingAccount $account) => [$account->reference, $account->sync_error])->all());
})->purpose('Show account subscriptions requiring operator review');

Schedule::command('billing:ninja-reconcile')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('billing:site-limit', function () {
    if (! AccountPlan::enabled()) {
        return Command::SUCCESS;
    }
    foreach (SiteLimitGrace::candidates() as $id) {
        $user = User::query()->whereKey($id)->first();
        if ($user !== null) {
            rescue(fn () => SiteLimitGrace::review($user));
        }
    }

    return Command::SUCCESS;
})->purpose('Start or end the grace period for accounts over their website limit');

Schedule::command('billing:site-limit')->dailyAt('03:40')->withoutOverlapping();
