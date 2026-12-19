<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function fakeDiscordUser(string $id, string $email, string $name = 'Test User'): void
{
    fakeDiscordLogins([[$id, $email, $name]]);
}

function fakeDiscordLogins(array $logins): void
{
    $socialiteUsers = array_map(function ($login) {
        $socialiteUser = new SocialiteUser;
        [$socialiteUser->id, $socialiteUser->email, $socialiteUser->name] = $login;

        return $socialiteUser;
    }, $logins);

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn(...$socialiteUsers);

    Socialite::shouldReceive('driver')->with('discord')->andReturn($provider);
}

beforeEach(function () {
    Http::fake([
        '*' => Http::response(['usernames' => []], 200),
    ]);
});

it('creates a new user when no match exists', function () {
    fakeDiscordUser('111111', 'newuser@example.com', 'NewUser');

    $this->get(route('auth.discord.callback'))->assertRedirect();

    expect(User::count())->toBe(1);
    $this->assertDatabaseHas('users', [
        'discord_id' => '111111',
        'email' => 'newuser@example.com',
        'name' => 'NewUser',
    ]);
});

it('updates the existing user when discord_id already matches', function () {
    $existing = User::create([
        'name' => 'OldName',
        'email' => 'old@example.com',
        'discord_id' => '222222',
    ]);

    fakeDiscordUser('222222', 'updated@example.com', 'UpdatedName');

    $this->get(route('auth.discord.callback'))->assertRedirect();

    expect(User::count())->toBe(1);
    $this->assertDatabaseHas('users', [
        'id' => $existing->id,
        'discord_id' => '222222',
        'email' => 'updated@example.com',
        'name' => 'UpdatedName',
    ]);
});

it('re-links the existing user by email when discord_id changes', function () {
    $existing = User::create([
        'name' => 'BigBadEth',
        'email' => 'yedolf@example.com',
        'discord_id' => 'old-discord-id',
    ]);

    fakeDiscordUser('new-discord-id', 'yedolf@example.com', 'vvvallah');

    $this->get(route('auth.discord.callback'))->assertRedirect();

    expect(User::count())->toBe(1);
    $this->assertDatabaseHas('users', [
        'id' => $existing->id,
        'email' => 'yedolf@example.com',
        'discord_id' => 'new-discord-id',
        'name' => 'vvvallah',
    ]);
});

it('keeps finding usernames under a previous Discord email after the email changes', function () {
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn ($request) => Http::response([
        'usernames' => $request['email'] === 'old@example.com' ? ['godric'] : [],
    ], 200));

    fakeDiscordLogins([['333333', 'old@example.com', 'Godric'], ['333333', 'new@example.com', 'Godric']]);
    $this->get(route('auth.discord.callback'))->assertRedirect();
    $this->get(route('auth.discord.callback'))->assertRedirect();

    $user = User::where('discord_id', '333333')->first();
    expect($user->emails->pluck('email')->sort()->values()->all())->toBe(['new@example.com', 'old@example.com']);
    expect($user->usernames->pluck('username')->all())->toBe(['godric']);

    $this->actingAs($user)->get(route('account'))->assertInertia(fn ($page) => $page
        ->where('emails.0.email', 'old@example.com')
        ->where('emails.0.usernames', ['godric'])
        ->where('emails.1.is_current', true));
});
