<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SitePolicy
{
    public function view(User $user, Site $site): Response
    {
        return (int) $site->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Site $site): Response
    {
        return $this->view($user, $site);
    }

    public function delete(User $user, Site $site): Response
    {
        return $this->view($user, $site);
    }
}
