<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\User;
use App\Models\UserEmail;
use App\Models\Username;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use LogicException;
use Tymon\JWTAuth\Facades\JWTAuth;

class UsernameService
{
    public static function updateUsernamesForUser(User $user, ?int $world = null): void
    {
        $world ??= Market::world();
        $url = config($world === 2005 ? 'services.username_api.url_2005' : 'services.username_api.url');
        if (! $url) {
            throw new LogicException("Character verification URL is not configured for $world.");
        }

        UserEmail::firstOrCreate(['user_id' => $user->id, 'email' => $user->email]);
        $token = JWTAuth::fromUser($user);
        $emailByUsername = [];

        // Fetch every email before writing so one failed lookup cannot erase other characters.
        foreach ($user->emails()->pluck('email') as $email) {
            $response = Http::withToken($token)->get($url, ['email' => $email])->throw();
            $usernames = Validator::make(['usernames' => $response->json('usernames')], [
                'usernames' => ['present', 'array', 'list'],
                'usernames.*' => ['required', 'string', 'max:12', 'regex:/^(?! )[A-Za-z0-9 _]+(?<! )$/'],
            ])->validate()['usernames'];

            foreach ($usernames as $username) {
                $emailByUsername[$username] = $email;
            }
        }

        DB::transaction(function () use ($user, $world, $emailByUsername) {
            Username::forMarket($world)->where('user_id', $user->id)
                ->whereNotIn('username', array_keys($emailByUsername))->delete();

            foreach ($emailByUsername as $username => $email) {
                $username = (string) $username;
                Username::updateOrCreate(
                    ['world' => $world, 'username' => $username],
                    ['user_id' => $user->id, 'email' => $email],
                );

                Listing::withoutTimestamps(fn () => Listing::withoutGlobalScope('market')
                    ->where('world', $world)
                    ->whereRaw("LOWER(REPLACE(username, ' ', '_')) = LOWER(?)", [$username])
                    ->update(['user_id' => $user->id, 'username' => $username]));
            }
        });
    }

    public static function getAuthenticatedUsernames(): array
    {
        return Auth::check() ? Auth::user()->usernames()->forMarket()->pluck('username')->all() : [];
    }
}
