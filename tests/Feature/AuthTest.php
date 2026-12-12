<?php

use App\Models\Athlete;
use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('logs in and returns token, user and athlete', function () {
    $user = User::factory()->create(['password' => 'secret123', 'phone' => '081234567890']);
    $athlete = Athlete::create(['user_id' => $user->id, 'name' => 'Budi', 'gender' => 'M', 'birth_year' => 2010, 'division' => 'Recurve']);

    $this->postJson('/api/auth/login', ['phone' => '081234567890', 'password' => 'secret123', 'device_name' => 'test'])
        ->assertOk()
        ->assertJsonStructure(['token'])
        ->assertJsonPath('user', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => '+6281234567890', 'role' => 'athlete', 'club_id' => null, 'club_name' => null])
        ->assertJsonPath('athlete', ['id' => $athlete->id, 'name' => 'Budi', 'club_id' => null, 'club_name' => null, 'club_logo_url' => null,
            'membership' => ['status' => 'none', 'club' => null, 'since' => null, 'rejected' => null]]);
});

it('refreshes the cached profile from /me, picking up a club and athlete added later', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/me')->assertOk()
        ->assertJsonPath('user.role', 'athlete')
        ->assertJsonPath('athlete', null)
        ->assertJsonMissingPath('token');

    $club = Club::create(['name' => 'Klub A']);
    $user->update(['role' => 'coach', 'club_id' => $club->id]);
    $athlete = Athlete::create(['user_id' => $user->id, 'club_id' => $club->id, 'name' => 'Budi', 'gender' => 'M', 'birth_year' => 2010, 'division' => 'Recurve']);
    // The test app keeps one guard instance across requests; real requests resolve the user afresh.
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/me')->assertOk()
        ->assertJsonPath('user.role', 'coach')
        ->assertJsonPath('user.club_name', 'Klub A')
        ->assertJsonPath('athlete.id', $athlete->id)
        ->assertJsonPath('athlete.club_id', $club->id)
        ->assertJsonPath('athlete.club_name', 'Klub A')
        ->assertJsonPath('athlete.membership.status', 'active')
        ->assertJsonPath('athlete.membership.club.name', 'Klub A');
});

it('rejects /me without a token', function () {
    $this->getJson('/api/me')->assertUnauthorized();
});

it('returns role and club_id for staff without athlete profile', function () {
    $club = Club::create(['name' => 'Klub A']);
    $user = User::factory()->create(['password' => 'secret123', 'role' => 'coach', 'club_id' => $club->id, 'phone' => '081298765432']);

    $this->postJson('/api/auth/login', ['phone' => '081298765432', 'password' => 'secret123', 'device_name' => 'test'])
        ->assertOk()
        ->assertJsonPath('user.role', 'coach')
        ->assertJsonPath('user.club_id', $club->id)
        ->assertJsonPath('athlete', null);
});

it('rejects wrong credentials with 422', function () {
    $user = User::factory()->create(['password' => 'secret123', 'phone' => '081234567890']);

    $this->postJson('/api/auth/login', ['phone' => '081234567890', 'password' => 'wrong', 'device_name' => 'test'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'Nomor telepon atau kata sandi salah.');
});

it('no longer signs in by email, even with the right password', function () {
    $user = User::factory()->create(['password' => 'secret123', 'phone' => '081234567890']);

    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123', 'device_name' => 'test'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
});

it('logs out and revokes the token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});

it('sends the club logo URL with the profile (AR-019)', function () {
    $club = Club::create(['name' => 'Klub A', 'logo_path' => 'club-logos/a.png']);
    $athlete = makeAthlete($club->id);
    Sanctum::actingAs($athlete->user);

    $this->getJson('/api/me')->assertJsonPath('athlete.club_logo_url', Storage::disk('public')->url('club-logos/a.png'));
    $club->update(['logo_path' => null]);
    Sanctum::actingAs($athlete->user->fresh()); // the acting user caches its relations
    $this->getJson('/api/me')->assertJsonPath('athlete.club_logo_url', null);
});
