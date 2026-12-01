<?php

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Club;
use App\Models\User;
use App\Support\PasswordResetLink;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function phoneUser(): User
{
    return User::factory()->create(['email' => null, 'phone' => '081234567890', 'password' => 'lama-sekali']);
}

it('sets a new password from the link and signs out every device', function () {
    $user = phoneUser();
    $user->createToken('hp');
    $link = PasswordResetLink::for($user);

    $this->get($link)->assertOk()->assertSee('Atur kata sandi baru');
    $this->post($link, ['password' => 'baru-sekali', 'password_confirmation' => 'baru-sekali'])
        ->assertOk()->assertSee('Kata sandi sudah diganti');

    expect(Hash::check('baru-sekali', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('refuses a link that was already used', function () {
    $user = phoneUser();
    $link = PasswordResetLink::for($user);
    $this->post($link, ['password' => 'baru-sekali', 'password_confirmation' => 'baru-sekali'])->assertOk();

    $this->get($link)->assertForbidden();
    $this->post($link, ['password' => 'lain-sekali', 'password_confirmation' => 'lain-sekali'])->assertForbidden();

    expect(Hash::check('baru-sekali', $user->fresh()->password))->toBeTrue();
});

it('refuses an expired or tampered link', function () {
    $user = phoneUser();
    $other = User::factory()->create();
    $link = PasswordResetLink::for($user);

    $this->get(str_replace("/reset-password/{$user->id}?", "/reset-password/{$other->id}?", $link))->assertForbidden();

    $this->travel(PasswordResetLink::TTL_MINUTES + 1)->minutes();
    $this->get($link)->assertForbidden();
});

it('keeps the old password when the new one is rejected', function () {
    $user = phoneUser();

    $this->post(PasswordResetLink::for($user), ['password' => 'pendek', 'password_confirmation' => 'pendek'])
        ->assertSessionHasErrors('password');

    expect(Hash::check('lama-sekali', $user->fresh()->password))->toBeTrue();
});

it('offers the link in the panel to platform admins only', function () {
    $club = Club::create(['name' => 'Klub A']);
    $athlete = User::factory()->create(['club_id' => $club->id]);

    $this->actingAs(User::factory()->create(['role' => 'admin']));
    Livewire::test(ManageUsers::class)
        ->assertActionVisible(TestAction::make('resetLink')->table($athlete))
        ->mountAction(TestAction::make('resetLink')->table($athlete))
        ->assertHasNoActionErrors();

    $this->actingAs(User::factory()->create(['role' => 'club_admin', 'club_id' => $club->id]));
    Livewire::test(ManageUsers::class)->assertActionHidden(TestAction::make('resetLink')->table($athlete));
});

it('lets an admin save a phone-only account without an email', function () {
    $user = phoneUser();
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('edit')->table($user), ['name' => 'Nama Baru'])
        ->assertHasNoFormErrors();

    expect($user->fresh()->only('name', 'email', 'phone'))
        ->toBe(['name' => 'Nama Baru', 'email' => null, 'phone' => '+6281234567890']);
});
