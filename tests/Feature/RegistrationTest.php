<?php

use App\Filament\Resources\Athletes\Pages\ManageAthletes;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(fn () => config(['app.registration_enabled' => true]));

function registration(array $overrides = []): array
{
    return [
        'name' => 'Sari', 'birth_place' => 'Surabaya', 'birth_date' => '2012-05-17', 'gender' => 'F',
        'phone' => '0812-3456-7890', 'password' => 'rahasia123', 'device_name' => 'test',
        ...$overrides,
    ];
}

it('creates a club-less athlete account and signs it in', function () {
    $response = $this->postJson('/api/auth/register', registration())
        ->assertCreated()
        ->assertJsonStructure(['token'])
        ->assertJsonPath('user.phone', '+6281234567890')
        ->assertJsonPath('user.email', null)
        ->assertJsonPath('user.role', 'athlete')
        ->assertJsonPath('athlete.name', 'Sari')
        ->assertJsonPath('athlete.club_id', null);

    $athlete = Athlete::sole();
    expect($athlete->birth_place)->toBe('Surabaya')
        ->and($athlete->birth_date->toDateString())->toBe('2012-05-17')
        ->and($athlete->birth_year)->toBe(2012)
        ->and($athlete->gender)->toBe('F')
        ->and($athlete->division)->toBeNull();

    $this->withToken($response->json('token'))->getJson('/api/me')->assertOk();
});

it('ignores a role or club sent by the client', function () {
    $club = Club::create(['name' => 'Klub A']);

    $this->postJson('/api/auth/register', registration(['role' => 'admin', 'club_id' => $club->id]))->assertCreated();

    expect(User::sole()->role)->toBe('athlete')
        ->and(User::sole()->club_id)->toBeNull()
        ->and(Athlete::sole()->club_id)->toBeNull();
});

it('treats every way of writing a number as one account', function (string $phone) {
    $this->postJson('/api/auth/register', registration())->assertCreated();

    $this->postJson('/api/auth/register', registration(['phone' => $phone]))
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'Nomor sudah terdaftar, silakan masuk.');

    expect(User::count())->toBe(1)->and(Athlete::count())->toBe(1);
})->with(['081234567890', '6281234567890', '+62 812 3456 7890', '81234567890']);

it('refuses invalid input without creating anything', function (array $overrides, string $field) {
    $this->postJson('/api/auth/register', registration($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(User::count())->toBe(0)->and(Athlete::count())->toBe(0);
})->with([
    [['name' => ''], 'name'],
    [['birth_place' => ''], 'birth_place'],
    [['birth_date' => '2999-01-01'], 'birth_date'],
    [['gender' => 'X'], 'gender'],
    [['phone' => '021555'], 'phone'],
    [['password' => 'pendek'], 'password'],
]);

it('is closed unless registration is enabled', function () {
    config(['app.registration_enabled' => false]);

    $this->postJson('/api/auth/register', registration())->assertForbidden();

    expect(User::count())->toBe(0);
});

it('limits registrations per address', function () {
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/auth/register', [])->assertUnprocessable();
    }

    $this->postJson('/api/auth/register', [])->assertTooManyRequests();
});

it('logs in with a phone number in any format', function () {
    $this->postJson('/api/auth/register', registration())->assertCreated();

    $this->postJson('/api/auth/login', ['phone' => '+62 812-3456-7890', 'password' => 'rahasia123', 'device_name' => 'test'])
        ->assertOk()->assertJsonPath('athlete.name', 'Sari');

    $this->postJson('/api/auth/login', ['phone' => '081234567890', 'password' => 'salah-sandi', 'device_name' => 'test'])
        ->assertUnprocessable()->assertJsonValidationErrors('phone');
});

it('limits password attempts for one account', function () {
    $body = ['phone' => '081234567890', 'password' => 'salah-sandi', 'device_name' => 'test'];
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/auth/login', $body)->assertUnprocessable();
    }

    $this->postJson('/api/auth/login', [...$body, 'phone' => '+6281234567890'])->assertTooManyRequests();
});

it('lets a club-less athlete record a session with a global template', function () {
    $this->seed(DemoSeeder::class);
    $token = $this->postJson('/api/auth/register', registration())->json('token');

    $codes = $this->withToken($token)->getJson('/api/round-templates')->assertOk()->json('data.*.code');
    expect($codes)->toContain('wa_720_70m')->not->toContain('klub_demo_18m');

    $id = (string) Str::uuid();
    $this->withToken($token)->postJson('/api/training-sessions', [
        'id' => $id, 'round_template_code' => 'wa_720_70m', 'date' => '2026-12-01',
    ])->assertCreated();
    $this->withToken($token)->putJson("/api/training-sessions/$id/ends/1", [
        'base_version' => 0, 'arrows' => [['idx' => 0, 'label' => '10']],
    ])->assertCreated();

    $this->withToken($token)->getJson('/api/my/club-sessions')->assertOk()->assertJsonPath('data', []);
});

it('answers malformed input with a validation error', function () {
    $this->postJson('/api/auth/register', registration(['phone' => ['0812']]))->assertUnprocessable();
    $this->postJson('/api/auth/login', ['email' => ['a'], 'password' => 'x', 'device_name' => 'test'])->assertUnprocessable();
});

it('shows a division-less athlete to coaches and in the panel', function () {
    $club = Club::create(['name' => 'Klub A']);
    $this->postJson('/api/auth/register', registration())->assertCreated();
    $athlete = Athlete::sole();
    // An admin assigns the club by hand until joining a club ships.
    $athlete->update(['club_id' => $club->id]);
    $coach = User::factory()->create(['role' => 'coach', 'club_id' => $club->id]);

    $this->actingAs($coach)->getJson('/api/club/athletes')->assertOk()
        ->assertJsonPath('data.0.division', null)
        ->assertJsonPath('data.0.division_code', null);

    $this->actingAs(User::factory()->create(['role' => 'admin']), 'web');
    $this->get('/admin/athletes')->assertOk()->assertSee('Sari');
    Livewire::test(ManageAthletes::class)
        ->callAction(TestAction::make('edit')->table($athlete), ['name' => 'Sari W'])
        ->assertHasNoFormErrors();

    expect($athlete->fresh()->only('name', 'division', 'birth_year'))
        ->toBe(['name' => 'Sari W', 'division' => null, 'birth_year' => 2012]);
});
