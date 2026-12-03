<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Market;
use App\Services\UsernameService;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class DiscordController extends Controller
{
    public function redirectToDiscord()
    {
        session(['market.login_world' => Market::world()]);

        return Socialite::driver('discord')->redirect();
    }

    public function handleDiscordCallback()
    {
        $world = session()->pull('market.login_world') === 2005 && Market::hasSplit() ? 2005 : 2004;

        try {
            $discordUser = Socialite::driver('discord')->user();

            $user = User::where('discord_id', $discordUser->id)->first()
                ?? User::where('email', $discordUser->email)->first();

            $attributes = [
                'name' => $discordUser->name ?? $discordUser->nickname,
                'email' => $discordUser->email,
                'discord_id' => $discordUser->id,
            ];

            if ($user) {
                $user->update($attributes);
            } else {
                $user = User::create($attributes);
            }

            Auth::login($user, true);

            try {
                UsernameService::updateUsernamesForUser($user, $world);
            } catch (\Exception $e) {
                report($e);

                return to_route(Market::routeName('listings.index', $world))->error('An error occurred while updating your usernames');
            }

            return to_route(Market::routeName('listings.index', $world))->success('You have successfully logged in');

        } catch (\Exception $e) {
            return to_route(Market::routeName('login', $world))->error('An error occurred while logging in with Discord');
        }
    }
}