<?php

namespace App\Policies;

use App\Models\Page;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class PagePolicy
{
    public function view(User $user, Page $page): Response
    {
        return Gate::forUser($user)->inspect('view', $page->site);
    }

    public function update(User $user, Page $page): Response
    {
        return $this->view($user, $page);
    }

    public function delete(User $user, Page $page): Response
    {
        return $this->view($user, $page);
    }
}
