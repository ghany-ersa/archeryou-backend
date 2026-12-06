<?php

use App\Filament\Resources\ClubMemberships\Pages\ManageClubMemberships;
use App\Filament\Resources\Divisions\Pages\ManageDivisions;
use App\Filament\Resources\Ends\EndResource;
use App\Filament\Resources\Ends\Pages\ManageEnds;
use App\Filament\Resources\RoundTemplates\Pages\ManageRoundTemplates;
use App\Filament\Resources\ScoreAuditLogs\Pages\ManageScoreAuditLogs;
use App\Filament\Resources\ScoreAuditLogs\ScoreAuditLogResource;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Widgets\ProductMetricsWidget;
use App\Models\Club;
use App\Models\ClubMembership;
use App\Models\Division;
use App\Models\End;
use App\Models\RoundTemplate;
use App\Models\ScoreAuditLog;
use App\Models\ScoringProfile;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

it('renders admin resource pages', function (string $path) {
    seedClubFixture();

    $this->actingAs(User::where('role', 'admin')->first())->get("/admin/$path")->assertOk();
})->with(['scoring-profiles', 'round-templates', 'clubs', 'athletes', 'users']);

it('allows panel access by role', function (string $role, int $status) {
    $club = Club::create(['name' => 'Klub A']);

    $this->actingAs(User::factory()->create(['role' => $role, 'club_id' => $club->id]))
        ->get('/admin/athletes')->assertStatus($status);
})->with([['admin', 200], ['club_admin', 200], ['coach', 403], ['athlete', 403]]);

it('forbids non-admin users from the admin panel', function () {
    $this->actingAs(User::factory()->create())->get('/admin/clubs')->assertForbidden();
});

it('limits club admins to their own club', function () {
    seedClubFixture();
    $clubAdmin = User::where('role', 'club_admin')->first();
    $other = Club::create(['name' => 'Klub Lain']);
    $foreign = RoundTemplate::create([
        'code' => 'lain_18m', 'name' => 'Lain', 'scoring_profile_id' => ScoringProfile::first()->id, 'club_id' => $other->id,
        'face_cm' => 40, 'distance_m' => 18, 'arrows_per_end' => 3, 'ends' => 10,
    ]);
    $global = RoundTemplate::where('code', 'horsebow_5m')->first();
    $own = RoundTemplate::where('code', 'klub_demo_18m')->first();
    $this->actingAs($clubAdmin);

    $this->get('/admin/clubs')->assertForbidden();

    Livewire::test(ManageRoundTemplates::class)
        // More templates than one page holds; the assertions are about scoping, not paging.
        ->set('tableRecordsPerPage', 50)
        ->assertCanSeeTableRecords([$global, $own])
        ->assertCanNotSeeTableRecords([$foreign])
        ->assertActionHidden(TestAction::make('edit')->table($global))
        ->assertActionVisible(TestAction::make('edit')->table($own))
        ->callAction(CreateAction::class, [
            'code' => 'baru_18m', 'name' => 'Baru', 'scoring_profile_id' => $own->scoring_profile_id,
            'face_cm' => 60, 'distance_m' => 18, 'arrows_per_end' => 3, 'ends' => 10, 'verified' => false,
        ])
        ->assertHasNoActionErrors();

    Livewire::test(ManageUsers::class)
        ->assertCanSeeTableRecords(User::whereIn('role', ['coach', 'athlete'])->get())
        ->assertCanNotSeeTableRecords(User::whereIn('role', ['admin', 'club_admin'])->get())
        ->callAction(CreateAction::class, ['name' => 'Admin Palsu', 'email' => 'x@example.com', 'password' => 'secret', 'role' => 'admin'])
        ->assertHasActionErrors(['role']);

    expect(RoundTemplate::where('code', 'baru_18m')->value('club_id'))->toBe($clubAdmin->club_id);
});

it('renders the new master data and score pages', function (string $path) {
    seedClubFixture();

    $this->actingAs(User::where('role', 'admin')->first())->get("/admin/$path")->assertOk();
})->with(['divisions', 'age-classes', 'target-faces', 'score-audit-logs', 'ends']);

it('lets club admins read master data but not change it', function () {
    seedClubFixture();
    $clubAdmin = User::where('role', 'club_admin')->first();
    $division = Division::where('code', 'horsebow')->first();
    $this->actingAs($clubAdmin);

    Livewire::test(ManageDivisions::class)
        ->assertCanSeeTableRecords([$division])
        ->assertActionHidden(CreateAction::class)
        ->assertActionHidden(TestAction::make('edit')->table($division))
        ->assertActionHidden(TestAction::make('delete')->table($division));
});

it('lets admins change master data', function () {
    seedClubFixture();
    $this->actingAs(User::where('role', 'admin')->first());

    Livewire::test(ManageDivisions::class)
        ->callAction(CreateAction::class, ['code' => 'longbow', 'name' => 'Longbow', 'sort_order' => 60])
        ->assertHasNoActionErrors();

    expect(Division::where('code', 'longbow')->exists())->toBeTrue();
});

it('logs an admin score edit with its reason and bumps the version', function () {
    seedClubFixture();
    $admin = User::where('role', 'admin')->first();
    $end = End::with('arrows')->first();
    $before = $end->arrows->pluck('label')->all();
    $this->actingAs($admin);

    Livewire::test(ManageEnds::class)
        ->callAction(TestAction::make('edit')->table($end), [
            'arrows' => [['label' => '10'], ['label' => '8']],
            'reason' => 'Koreksi salah catat di lembar skor',
        ])
        ->assertHasNoActionErrors();

    $end->refresh()->load('arrows');
    $log = ScoreAuditLog::where('action', 'admin_edit')->sole();

    expect($end->arrows->pluck('label')->all())->toBe(['10', '8'])
        ->and($end->arrows->pluck('value')->all())->toBe([10, 8])
        ->and($log->source)->toBe('admin')
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->reason)->toBe('Koreksi salah catat di lembar skor')
        ->and(array_column($log->old_value['arrows'], 'label'))->toBe($before)
        ->and(array_column($log->new_value['arrows'], 'label'))->toBe(['10', '8'])
        ->and($log->new_value['version'])->toBe($log->old_value['version'] + 1);
});

it('requires a reason for an admin score edit', function () {
    seedClubFixture();
    $end = End::first();
    $this->actingAs(User::where('role', 'admin')->first());

    Livewire::test(ManageEnds::class)
        ->callAction(TestAction::make('edit')->table($end), ['arrows' => [['label' => '10']]])
        ->assertHasActionErrors(['reason']);

    expect(ScoreAuditLog::where('action', 'admin_edit')->count())->toBe(0);
});

it('scopes scores and audit logs to the club admin own club', function () {
    seedCatalog();
    $clubA = Club::create(['name' => 'Klub A']);
    $clubAdmin = User::factory()->create(['role' => 'club_admin', 'club_id' => $clubA->id]);
    $own = makeEnd(makeAthlete($clubA->id));
    $foreign = makeEnd(makeAthlete(Club::create(['name' => 'Klub B'])->id));

    $this->actingAs($clubAdmin);

    Livewire::test(ManageEnds::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);

    $mine = ScoreAuditLog::create(['end_id' => $own->id, 'action' => 'admin_edit', 'source' => 'admin']);
    $theirs = ScoreAuditLog::create(['end_id' => $foreign->id, 'action' => 'admin_edit', 'source' => 'admin']);

    Livewire::test(ManageScoreAuditLogs::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);

    expect(ScoreAuditLogResource::getCreateAuthorizationResponse()->allowed())->toBeFalse()
        ->and(ScoreAuditLogResource::getEditAuthorizationResponse($mine)->allowed())->toBeFalse()
        ->and(ScoreAuditLogResource::getDeleteAuthorizationResponse($mine)->allowed())->toBeFalse()
        ->and(EndResource::getCreateAuthorizationResponse()->allowed())->toBeFalse()
        ->and(EndResource::getDeleteAuthorizationResponse($own)->allowed())->toBeFalse();
});

it('shows membership history and lets admins decide join requests (AR-026)', function () {
    seedClubFixture();
    $club = Club::first();
    $other = Club::create(['name' => 'Klub Lain']);
    $budi = makeAthlete();
    $sari = makeAthlete();
    $foreign = makeAthlete();
    $request = ClubMembership::create(['athlete_id' => $budi->id, 'club_id' => $club->id, 'status' => 'pending', 'requested_at' => now()]);
    $toReject = ClubMembership::create(['athlete_id' => $sari->id, 'club_id' => $club->id, 'status' => 'pending', 'requested_at' => now()]);
    $elsewhere = ClubMembership::create(['athlete_id' => $foreign->id, 'club_id' => $other->id, 'status' => 'pending', 'requested_at' => now()]);

    $this->actingAs(User::where('role', 'club_admin')->first());
    Livewire::test(ManageClubMemberships::class)
        ->assertCanSeeTableRecords([$request, $toReject])
        ->assertCanNotSeeTableRecords([$elsewhere])
        ->callAction(TestAction::make('approve')->table($request))
        ->callAction(TestAction::make('reject')->table($toReject), ['note' => 'Bukan anggota'])
        ->assertActionHidden(TestAction::make('approve')->table($request->refresh()));

    expect($budi->refresh()->club_id)->toBe($club->id)
        ->and($toReject->refresh())->status->toBe('rejected')->note->toBe('Bukan anggota');

    $this->actingAs(User::where('role', 'admin')->first())->get('/admin/club-memberships')->assertOk();
});

it('shows the product metrics on the admin dashboard only (AR-021)', function () {
    seedClubFixture();

    // Widgets load lazily, so render the widget itself rather than the dashboard HTML.
    $this->actingAs(User::where('role', 'admin')->first())->get('/admin')->assertOk();
    expect(ProductMetricsWidget::canView())->toBeTrue();
    Livewire::test(ProductMetricsWidget::class)
        ->assertSee('Metrik produk, 7 hari terakhir')->assertSee('Atlet aktif mingguan')->assertSee('Waktu input keypad');

    $this->actingAs(User::where('role', 'club_admin')->first());
    expect(ProductMetricsWidget::canView())->toBeFalse();

    expect(ProductMetricsWidget::format(['value' => 66.67, 'unit' => '%']))->toBe('66,67%')
        ->and(ProductMetricsWidget::format(['value' => 2.0, 'unit' => 'latihan/atlet']))->toBe('2 latihan/atlet')
        ->and(ProductMetricsWidget::format(['value' => null, 'unit' => '%']))->toBe('Belum ada data');
});
