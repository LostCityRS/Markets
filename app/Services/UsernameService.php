<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\User;
use App\Models\UserEmail;
use App\Models\Username;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tymon\JWTAuth\Facades\JWTAuth;

class UsernameService
{
    public static function updateUsernamesForUser(User $user): void
    {
        Cache::tags('usernames')->forget('usernames_' . $user->id);

        UserEmail::firstOrCreate(['user_id' => $user->id, 'email' => $user->email]);

        // Fetch every email before writing so one failed lookup can never wipe the others' usernames.
        $jwtToken = JWTAuth::fromUser($user);
        $emailByUsername = [];

        foreach ($user->emails()->pluck('email') as $email) {
            $response = Http::withToken($jwtToken)
                ->get(config('services.username_api.url'), ['email' => $email]);

            if ($response->failed()) {
                throw new \Exception("Failed to fetch usernames for {$email}");
            }

            foreach ($response->json('usernames') as $username) {
                $emailByUsername[$username] = $email;
            }
        }

        Username::where('user_id', $user->id)
            ->whereNotIn('username', array_keys($emailByUsername))
            ->delete();

        foreach ($emailByUsername as $username => $email) {
            $username = (string) $username;

            Username::updateOrCreate(
                ['username' => $username],
                ['user_id' => $user->id, 'email' => $email],
            );

            Listing::withoutTimestamps(function () use ($username, $user) {
                Listing::whereRaw("LOWER(REPLACE(username, ' ', '_')) = LOWER(?)", [$username])
                    ->update(['user_id' => $user->id, 'username' => $username]);
            });
        }
    }

    public static function getAuthenticatedUsernames(): array
    {
        return Cache::tags('usernames')->rememberForever('usernames_' . Auth::id(), function () {
            return Auth::user()?->usernames->pluck('username')->toArray() ?? [];
        });
    }
}
