<?php

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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
