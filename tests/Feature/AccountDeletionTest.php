<?php

use App\Models\AppEvent;
use App\Models\Arrow;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubMembership;
use App\Models\ClubSession;
use App\Models\End;
use App\Models\RoundTemplate;
use App\Models\ScoreAuditLog;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    seedCatalog();
    $this->club = Club::create(['name' => 'Klub']);
    $this->athlete = makeAthlete($this->club->id);
    $this->user = $this->athlete->user;
    $this->user->update(['password' => Hash::make('rahasia123')]);
});

it('deletes the account with everything that identifies the athlete (AR-025)', function () {
    $end = makeEnd($this->athlete);
    $trashed = makeSession($this->athlete, '2026-12-01', [['5']]);
    $trashed->delete();
    $pertemuan = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-07']);
    $pertemuan->attendances()->create(['athlete_id' => $this->athlete->id, 'status' => 'present']);
    Sanctum::actingAs($this->user);
    ScoreAuditLog::record($end, 'updated', 'api', $end->snapshot(), null);
    expect(ScoreAuditLog::sole()->user_id)->toBe($this->user->id);
    $plan = $this->postJson('/api/my/round-templates', [
        'distance_m' => 20, 'ends' => 3, 'arrows_per_end' => 3, 'target_face_code' => 'face1_5',
    ])->json('data.code');
    AppEvent::create(['user_id' => $this->user->id, 'athlete_id' => $this->athlete->id, 'name' => 'card_shared', 'occurred_at' => now(), 'properties' => []]);
    $this->user->createToken('lain');

    $this->deleteJson('/api/me', ['password' => 'rahasia123'])->assertNoContent();

    expect(User::find($this->user->id))->toBeNull()
        ->and(Athlete::find($this->athlete->id))->toBeNull()
        ->and(TrainingSession::withTrashed()->count())->toBe(0)
        ->and(End::withTrashed()->count())->toBe(0)
        ->and(Arrow::count())->toBe(0)
        ->and($pertemuan->attendances()->count())->toBe(0)
        ->and(ClubMembership::count())->toBe(0)
        ->and(RoundTemplate::where('code', $plan)->exists())->toBeFalse()
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
    // Kept, without identity.
    expect(ScoreAuditLog::sole()->user_id)->toBeNull()
        ->and(AppEvent::sole())->user_id->toBeNull()->athlete_id->toBeNull();
    expect(ClubSession::find($pertemuan->id))->not->toBeNull();
});

it('needs the right password and is for athletes only', function () {
    Sanctum::actingAs($this->user);
    $this->deleteJson('/api/me', ['password' => 'salah'])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->deleteJson('/api/me')->assertUnprocessable();
    expect(User::find($this->user->id))->not->toBeNull();

    Sanctum::actingAs(staff('coach', $this->club));
    $this->deleteJson('/api/me', ['password' => 'password'])->assertForbidden();
});

it('publishes the privacy policy with deletion steps', function () {
    $this->get('/privacy')->assertOk()->assertSee('Kebijakan privasi')->assertSee('Hapus akun');
    config(['app.privacy_contact' => 'privasi@contoh.id']);
    $this->get('/privacy')->assertSee('privasi@contoh.id');
});
