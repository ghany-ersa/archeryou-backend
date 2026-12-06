<?php

use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubMembership;
use App\Models\ClubSession;
use App\Models\TrainingSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-07 08:00:00');
    seedCatalog();
    $this->club = Club::create(['name' => 'Klub Panahan Arjuna', 'city' => 'Malang']);
    $this->other = Club::create(['name' => 'Klub Lain']);
    $this->coach = staff('coach', $this->club);
    $this->budi = makeAthlete(null, ['name' => 'Budi Santoso', 'birth_year' => 2012, 'birth_place' => 'Malang', 'birth_date' => '2012-05-03']);
    $this->budi->user->update(['phone' => '+6281234561234']);
});

function asUser($user): void
{
    Sanctum::actingAs($user);
}

/** Budi asks to join and the coach approves. */
function joinClub($test, ?Athlete $athlete = null): void
{
    $athlete ??= $test->budi;
    asUser($athlete->user);
    $test->postJson('/api/my/club-requests', ['code' => $test->club->join_code])->assertCreated();
    asUser($test->coach);
    $id = ClubMembership::where('athlete_id', $athlete->id)->where('status', 'pending')->value('id');
    $test->postJson("/api/club/requests/$id/approve")->assertOk();
}

it('gives every club a readable join code', function () {
    expect($this->club->join_code)->toMatch('/^[A-HJKMNP-Z2-9]{6}$/')
        ->and($this->club->join_code)->not->toBe($this->other->join_code);
});

it('joins with a code after the coach approves', function () {
    asUser($this->budi->user);
    $code = $this->club->join_code;

    $this->getJson('/api/clubs/by-code/'.strtolower(substr($code, 0, 3).' '.substr($code, 3)))
        ->assertOk()->assertJsonPath('data', ['name' => 'Klub Panahan Arjuna', 'city' => 'Malang']);
    $this->postJson('/api/my/club-requests', ['code' => $code])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.club.name', 'Klub Panahan Arjuna');

    asUser($this->coach);
    $this->getJson('/api/me')->assertJsonPath('club_requests', 1);
    $request = $this->getJson('/api/club/requests')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.athlete.name', 'Budi Santoso')
        ->assertJsonPath('data.0.athlete.birth_date', '2012-05-03')
        ->assertJsonPath('data.0.athlete.phone_last4', '1234')
        ->json('data.0');
    $this->postJson("/api/club/requests/{$request['id']}/approve")->assertOk()->assertJsonPath('data.status', 'active');
    // A second coach (or a retry) approving the same request changes nothing.
    $this->postJson("/api/club/requests/{$request['id']}/approve")->assertOk();

    expect($this->budi->refresh()->club_id)->toBe($this->club->id)
        ->and($this->budi->user->refresh()->club_id)->toBe($this->club->id)
        ->and(ClubMembership::where('athlete_id', $this->budi->id)->where('status', 'active')->count())->toBe(1);

    asUser($this->budi->user);
    $this->getJson('/api/me')
        ->assertJsonPath('athlete.club_name', 'Klub Panahan Arjuna')
        ->assertJsonPath('athlete.membership.status', 'active')
        ->assertJsonPath('athlete.membership.since', '2026-12-07T08:00:00Z');
    $this->getJson('/api/round-templates')->assertOk();
});

it('keeps one open request and one club per athlete', function () {
    asUser($this->budi->user);
    $this->postJson('/api/my/club-requests', ['code' => $this->other->join_code])->assertCreated();
    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])->assertCreated();
    expect(ClubMembership::where('athlete_id', $this->budi->id)->pluck('status', 'club_id')->all())
        ->toBe([$this->other->id => 'cancelled', $this->club->id => 'pending']);

    joinClub($this);
    asUser($this->budi->user);
    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])
        ->assertConflict()->assertJsonPath('message', 'Kamu sudah anggota Klub Panahan Arjuna.');
    $this->postJson('/api/my/club-requests', ['code' => $this->other->join_code])
        ->assertConflict()->assertJsonPath('message', 'Kamu masih anggota Klub Panahan Arjuna. Keluar dulu untuk pindah klub.');
});

it('hides requests of other clubs and keeps staff out of the athlete flow', function () {
    asUser($this->budi->user);
    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])->assertCreated();
    $id = ClubMembership::where('athlete_id', $this->budi->id)->value('id');

    asUser(staff('coach', $this->other));
    $this->getJson('/api/club/requests')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson("/api/club/requests/$id/approve")->assertNotFound();
    $this->postJson("/api/club/requests/$id/reject")->assertNotFound();
    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])->assertForbidden();

    asUser($this->budi->user);
    $this->getJson('/api/club/requests')->assertForbidden();
});

it('tells the athlete about a rejection and lets them cancel or ask again', function () {
    asUser($this->budi->user);
    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])->assertCreated();
    $id = ClubMembership::where('athlete_id', $this->budi->id)->value('id');

    asUser($this->coach);
    $this->postJson("/api/club/requests/$id/reject", ['note' => 'Belum terdaftar di klub'])->assertNoContent();
    $this->postJson("/api/club/requests/$id/approve")->assertConflict();

    asUser($this->budi->user);
    $this->getJson('/api/my/club')
        ->assertJsonPath('data.status', 'none')
        ->assertJsonPath('data.rejected.club_name', 'Klub Panahan Arjuna')
        ->assertJsonPath('data.rejected.note', 'Belum terdaftar di klub');

    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])->assertCreated();
    $this->deleteJson('/api/my/club-requests/current')->assertOk()->assertJsonPath('data.status', 'none');
});

it('expires requests nobody decided on within 30 days', function () {
    asUser($this->budi->user);
    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])->assertCreated();
    $id = ClubMembership::where('athlete_id', $this->budi->id)->value('id');

    $this->travel(31)->days();
    $this->getJson('/api/my/club')->assertJsonPath('data.status', 'none');
    asUser($this->coach);
    $this->getJson('/api/club/requests')->assertJsonCount(0, 'data');
    $this->postJson("/api/club/requests/$id/approve")->assertConflict();
});

it('shows a club only the training created while the athlete was a member', function () {
    $before = makeSession($this->budi, '2026-12-01', [['9', '8']]);
    $this->travel(1)->hours();
    joinClub($this);
    $this->travel(1)->hours();
    $during = makeSession($this->budi, '2026-12-01', [['X', '10']]); // backdated, still counts as during

    asUser($this->coach);
    $this->getJson('/api/club/athletes')->assertJsonPath('data.0.sessions_count', 1);
    $this->getJson("/api/club/athletes/{$this->budi->id}/training-sessions")
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $during->id);
    $this->getJson("/api/club/athletes/{$this->budi->id}/stats")->assertOk()->assertJsonCount(1, 'data.0.sessions');

    // Leaves, trains elsewhere, comes back: the gap stays private.
    asUser($this->budi->user);
    $this->travel(1)->hours();
    $this->postJson('/api/my/club/leave')->assertOk()->assertJsonPath('data.status', 'none');
    asUser($this->coach);
    $this->getJson('/api/club/athletes')->assertJsonCount(0, 'data');
    $this->getJson("/api/club/athletes/{$this->budi->id}/training-sessions")->assertForbidden();

    $this->travel(1)->hours();
    $gap = makeSession($this->budi, '2026-12-07', [['5']]);
    $this->travel(1)->hours();
    joinClub($this);
    $this->travel(1)->hours();
    $again = makeSession($this->budi, '2026-12-07', [['7']]);

    $ids = $this->getJson("/api/club/athletes/{$this->budi->id}/training-sessions")->json('data.*.id');
    expect($ids)->toEqualCanonicalizing([$during->id, $again->id])
        ->not->toContain($before->id)->not->toContain($gap->id);
    expect(ClubMembership::where('athlete_id', $this->budi->id)->orderBy('id')->pluck('status')->all())
        ->toBe(['left', 'active']);
});

it('lets a coach remove a member', function () {
    joinClub($this);
    asUser($this->coach);
    $this->postJson("/api/club/athletes/{$this->budi->id}/remove", ['note' => 'Pindah kota'])->assertNoContent();

    expect($this->budi->refresh()->club_id)->toBeNull()
        ->and(ClubMembership::where('athlete_id', $this->budi->id)->first())
        ->status->toBe('removed')->note->toBe('Pindah kota')->ended_by->toBe($this->coach->id);
    $this->postJson("/api/club/athletes/{$this->budi->id}/remove")->assertForbidden();
});

it('keeps a former member on the pertemuan they attended', function () {
    joinClub($this);
    $attended = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-07']);
    asUser($this->coach);
    $this->putJson("/api/club/sessions/{$attended->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'present'],
    ]])->assertOk();

    $this->travel(2)->days();
    $this->postJson("/api/club/athletes/{$this->budi->id}/remove")->assertNoContent();
    $later = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-09']);

    $this->getJson("/api/club/sessions/{$attended->id}")
        ->assertJsonPath('data.attendance.0.athlete_id', $this->budi->id)
        ->assertJsonPath('data.attendance.0.member', false)
        ->assertJsonPath('data.attendance.0.status', 'present');
    // The list can be saved back as shown.
    $this->putJson("/api/club/sessions/{$attended->id}/attendance", ['entries' => [
        ['athlete_id' => $this->budi->id, 'status' => 'late'],
    ]])->assertOk();
    $this->getJson("/api/club/sessions/{$later->id}")->assertJsonCount(0, 'data.attendance');
});

it('manages the join code', function () {
    asUser($this->coach);
    $old = $this->getJson('/api/club/join-code')->assertOk()->assertJsonPath('data.open', true)->json('data.code');
    $new = $this->postJson('/api/club/join-code/rotate')->assertOk()->json('data.code');
    expect($new)->not->toBe($old);

    asUser($this->budi->user);
    $this->getJson("/api/clubs/by-code/$old")->assertNotFound();
    $this->getJson("/api/clubs/by-code/$new")->assertOk();

    asUser($this->coach);
    $this->patchJson('/api/club/join-code', ['open' => false])->assertOk()->assertJsonPath('data.open', false);
    asUser($this->budi->user);
    $this->postJson('/api/my/club-requests', ['code' => $new])->assertNotFound();
});

it('rate limits code lookups', function () {
    asUser($this->budi->user);
    foreach (range(1, 10) as $i) {
        $this->getJson('/api/clubs/by-code/AAAAAA')->assertNotFound();
    }
    $this->getJson('/api/clubs/by-code/AAAAAA')->assertTooManyRequests();
});

it('attaches the account to a profile the club already had (AR-027)', function () {
    $profile = Athlete::create([
        'club_id' => $this->club->id, 'name' => 'Budi S.', 'gender' => 'M', 'birth_year' => 2012, 'division' => 'Horsebow',
    ]);
    $paper = makeSession($profile, '2026-11-20', [['4', '4']]);
    $pertemuan = ClubSession::create(['id' => (string) Str::uuid7(), 'club_id' => $this->club->id, 'date' => '2026-12-06']);
    $pertemuan->attendances()->create(['athlete_id' => $profile->id, 'status' => 'present']);
    Athlete::create(['club_id' => $this->club->id, 'name' => 'Sari', 'gender' => 'F', 'birth_year' => 2012, 'division' => 'Horsebow']);
    $own = makeSession($this->budi, '2026-12-05', [['5']]);
    $newId = $this->budi->id;
    $userId = $this->budi->user_id;

    asUser($this->budi->user);
    $this->postJson('/api/my/club-requests', ['code' => $this->club->join_code])->assertCreated();
    asUser($this->coach);
    $request = $this->getJson('/api/club/requests')->json('data.0');
    expect($request['claimable'])->toBe([
        ['id' => $profile->id, 'name' => 'Budi S.', 'birth_year' => 2012, 'sessions_count' => 1, 'attendances_count' => 1],
    ]);

    $sari = Athlete::where('name', 'Sari')->value('id');
    $this->postJson("/api/club/requests/{$request['id']}/approve", ['claim_athlete_id' => $sari + 1000])->assertUnprocessable();
    $this->postJson("/api/club/requests/{$request['id']}/approve", ['claim_athlete_id' => $profile->id])
        ->assertOk()->assertJsonPath('data.id', $profile->id);

    $profile->refresh();
    expect(Athlete::find($newId))->toBeNull()
        ->and($profile->user_id)->toBe($userId)
        ->and($profile->name)->toBe('Budi Santoso')
        ->and($profile->birth_place)->toBe('Malang')
        ->and($profile->division)->toBe('Horsebow')
        ->and(TrainingSession::where('athlete_id', $profile->id)->pluck('id')->all())->toEqualCanonicalizing([$paper->id, $own->id])
        ->and(ClubMembership::find($request['id']))->status->toBe('claimed')->athlete_id->toBe($profile->id);

    asUser($profile->user);
    $this->getJson('/api/me')
        ->assertJsonPath('athlete.id', $profile->id)
        ->assertJsonPath('athlete.membership.status', 'active');
    $this->getJson('/api/training-sessions')->assertJsonCount(2, 'data');
});

it('records membership when an admin moves an athlete between clubs', function () {
    $this->budi->update(['club_id' => $this->club->id]);
    $this->travel(1)->days();
    $this->budi->update(['club_id' => $this->other->id]);

    expect(ClubMembership::where('athlete_id', $this->budi->id)->orderBy('id')->get(['club_id', 'status'])->toArray())
        ->toBe([
            ['club_id' => $this->club->id, 'status' => 'left'],
            ['club_id' => $this->other->id, 'status' => 'active'],
        ]);
});

it('backfills current members so coaches keep seeing what they saw', function () {
    $migration = require database_path('migrations/2026_12_07_000000_create_club_memberships_table.php');
    $migration->down();

    $clubId = DB::table('clubs')->insertGetId(['name' => 'Klub Lama', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('club_sessions')->insert(['id' => (string) Str::uuid7(), 'club_id' => $clubId, 'date' => '2026-11-01', 'created_at' => now(), 'updated_at' => now()]);
    $athleteId = DB::table('athletes')->insertGetId([
        'club_id' => $clubId, 'name' => 'Lama', 'gender' => 'M', 'birth_year' => 2010, 'division' => 'Horsebow',
        'created_at' => '2026-12-02 10:00:00', 'updated_at' => now(),
    ]);
    DB::table('athletes')->insert(['name' => 'Tanpa klub', 'gender' => 'F', 'birth_year' => 2010, 'division' => 'Horsebow']);

    $migration->up();

    $row = ClubMembership::sole();
    expect($row)->athlete_id->toBe($athleteId)->club_id->toBe($clubId)->status->toBe('active')
        ->and($row->joined_at->toDateString())->toBe('2026-11-01')
        ->and(DB::table('clubs')->where('id', $clubId)->value('join_code'))->toMatch('/^[A-HJKMNP-Z2-9]{6}$/');
});
