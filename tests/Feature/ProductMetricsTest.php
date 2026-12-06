<?php

use App\Models\AppEvent;
use App\Models\Athlete;
use App\Support\Metrics\ProductMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

function createdDaysAgo(Athlete $athlete, int $days): Athlete
{
    $athlete->forceFill(['created_at' => CarbonImmutable::parse('2026-12-01')->subDays($days)])->save();

    return $athlete;
}

function appEvent(Athlete $athlete, string $name, string $at, ?array $properties = null): void
{
    AppEvent::create([
        'user_id' => $athlete->user_id, 'athlete_id' => $athlete->id,
        'name' => $name, 'properties' => $properties, 'occurred_at' => $at,
    ]);
}

beforeEach(fn () => seedCatalog());

it('accepts whitelisted client events in batches', function () {
    $athlete = makeAthlete();
    Sanctum::actingAs($athlete->user);

    $this->postJson('/api/events', ['events' => [
        ['name' => 'card_shared', 'occurred_at' => '2026-12-01T08:00:00Z', 'properties' => ['kind' => 'session', 'action' => 'share']],
        ['name' => 'outbox_sent', 'occurred_at' => '2026-12-01T08:01:00Z', 'properties' => ['delay_s' => 12]],
    ]])->assertStatus(202)->assertJson(['accepted' => 2]);

    $e = AppEvent::where('name', 'outbox_sent')->sole();
    expect($e->athlete_id)->toBe($athlete->id)
        ->and($e->user_id)->toBe($athlete->user_id)
        ->and($e->properties)->toBe(['delay_s' => 12]);

    $this->postJson('/api/events', ['events' => [['name' => 'session_started', 'occurred_at' => '2026-12-01T08:00:00Z']]])
        ->assertUnprocessable()->assertJsonValidationErrors('events.0.name');
    $this->postJson('/api/events', ['events' => array_fill(0, 51, ['name' => 'card_shared', 'occurred_at' => '2026-12-01'])])
        ->assertUnprocessable()->assertJsonValidationErrors('events');
    expect(AppEvent::count())->toBe(2);
});

it('needs a login to send events', function () {
    $this->postJson('/api/events', ['events' => []])->assertUnauthorized();
});

it('computes the roadmap metrics from server data', function () {
    $a = createdDaysAgo(makeAthlete(), 30); // week-4 cohort, active
    $b = createdDaysAgo(makeAthlete(), 31); // week-4 cohort, inactive this week
    $c = createdDaysAgo(makeAthlete(), 100); // active
    $d = createdDaysAgo(makeAthlete(), 2); // only a deleted session
    $noLogin = createdDaysAgo(makeAthlete()->forceFill(['user_id' => null]), 50); // not "terdaftar"

    $late = createdDaysAgo(makeAthlete(), -1); // account created after the window

    makeSession($noLogin, '2026-11-30', [['9']]); // outside the population on both sides of the ratio
    makeSession($late, '2026-11-30', [['9']]); // backdated session: outside the population as well
    makeSession($a, '2026-11-25', [['10', '9']]); // first day of the window
    makeSession($a, '2026-12-01', [['9']]);
    makeSession($c, '2026-11-28', [['8']]);
    makeSession($c, '2026-11-29', []); // no ends: does not count
    makeSession($b, '2026-11-24', [['7']]); // one day before the window
    makeSession($d, '2026-11-30', [['9']])->delete();

    appEvent($a, 'card_shared', '2026-11-30T10:00:00Z');
    appEvent($a, 'card_shared', '2026-12-01T23:30:00Z');
    appEvent($c, 'card_shared', '2026-11-26T10:00:00Z');
    appEvent($c, 'card_shared', '2026-11-20T10:00:00Z'); // outside
    appEvent($a, 'outbox_sent', '2026-12-01T09:00:00Z', ['delay_s' => 10]);
    appEvent($a, 'outbox_sent', '2026-12-01T09:00:00Z', ['delay_s' => 90_000]); // later than 24 h
    appEvent($c, 'outbox_rejected', '2026-11-29T09:00:00Z', ['status' => 409]);
    appEvent($d, 'outbox_discarded', '2026-11-30T09:00:00Z', ['count' => 2]);

    $m = collect((new ProductMetrics(CarbonImmutable::parse('2026-12-01')))->report())->keyBy('key');

    expect($m['weekly_active']['value'])->toBe(50.0) // a, c of 4 with a login
        ->and($m['frequency']['value'])->toBe(1.5) // 3 sessions / 2 athletes
        ->and($m['retention_w4']['value'])->toBe(50.0) // a of {a, b}
        ->and($m['cards_per_10']['value'])->toBe(10.0) // 3 cards / 3 sessions × 10
        ->and($m['delivery']['value'])->toBe(20.0) // 1 on time / (2 sent + 1 rejected + 2 discarded)
        ->and($m['data_loss']['value'])->toBe(3.0);
});

it('reports missing data as null instead of zero', function () {
    $m = collect((new ProductMetrics(CarbonImmutable::parse('2026-12-01')))->report())->keyBy('key');

    expect($m['weekly_active']['value'])->toBeNull()
        ->and($m['retention_w4']['value'])->toBeNull()
        ->and($m['delivery']['value'])->toBeNull()
        ->and($m['data_loss']['value'])->toBe(0.0);
});

it('prints the report from artisan', function () {
    // The athlete is created "now": pin now to the report day so the result does not depend on
    // the date the suite runs.
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
    makeSession(makeAthlete(), '2026-12-01', [['9']]);

    expect(Artisan::call('metrics:report', ['--as-of' => '2026-12-01']))->toBe(0)
        ->and(Artisan::output())->toContain('Atlet aktif mingguan')->toContain('100 %');

    Artisan::call('metrics:report', ['--as-of' => '2026-12-01', '--json' => true]);
    expect(json_decode(Artisan::output(), true)['metrics'][0]['value'])->toBe(100);
});

it('compares input speed of target face and keypad (AR-047)', function () {
    $a = makeAthlete();
    appEvent($a, 'end_input', '2026-11-30 10:00:00', ['method' => 'target', 'arrows' => 6, 'duration_ms' => 30000]); // 5 s/panah
    appEvent($a, 'end_input', '2026-11-30 10:05:00', ['method' => 'target', 'arrows' => 6, 'duration_ms' => 18000]); // 3
    appEvent($a, 'end_input', '2026-11-30 10:10:00', ['method' => 'target', 'arrows' => 3, 'duration_ms' => 12000]); // 4
    appEvent($a, 'end_input', '2026-11-30 10:15:00', ['method' => 'keypad', 'arrows' => 6, 'duration_ms' => 12000]); // 2
    appEvent($a, 'end_input', '2026-11-30 10:20:00', ['method' => 'mixed', 'arrows' => 6, 'duration_ms' => 60000]);

    $m = collect((new ProductMetrics(CarbonImmutable::parse('2026-12-01')))->report())->keyBy('key');
    expect($m['input_target']['value'])->toBe(4.0)
        ->and($m['input_keypad']['value'])->toBe(2.0)
        ->and($m['input_target']['detail'])->toContain('3 rambahan');
});
