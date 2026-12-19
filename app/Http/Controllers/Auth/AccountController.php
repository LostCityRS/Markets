<?php

namespace App\Http\Controllers\Auth;

use App\Pages\Auth\AccountIndexPage;
use App\Services\UsernameService;
use Illuminate\Http\Request;

class AccountController
{
    public function __invoke(Request $request)
    {
        return inertia('auth/account/index/page', new AccountIndexPage(
            name: $request->user()->name,
            register_date: $request->user()->created_at,
            listing_count: $request->user()->listings()->count(),
            usernames: UsernameService::getAuthenticatedUsernames(),
            emails: $request->user()->emails()->orderBy('id')->pluck('email')->map(fn ($email) => [
                'email' => $email,
                'is_current' => $email === $request->user()->email,
                'usernames' => $request->user()->usernames()->forMarket()->where('email', $email)->pluck('username')->all(),
            ])->all(),
        ));
    }
}