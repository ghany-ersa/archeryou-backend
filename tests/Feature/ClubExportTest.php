<?php

use App\Models\Club;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-07 09:00:00');
    seedCatalog();
    $this->club = Club::create(['name' => 'Klub']);
    $this->athlete = makeAthlete($this->club->id, ['name' => 'Budi; "Santoso"']);
    Sanctum::actingAs(staff('coach', $this->club));
});

function csvRows(string $body): array
{
    expect(substr($body, 0, 3))->toBe("\xEF\xBB\xBF");

    return array_map(fn ($line) => str_getcsv($line, ';', '"', ''), array_filter(explode("\n", substr($body, 3))));
}

it('exports the club training per session for Excel (AR-020)', function () {
    makeSession($this->athlete, '2026-12-01', [['X', '9', 'M'], ['10', '8', '7']]);
    makeSession($this->athlete, '2026-08-01', [['5']]); // outside the default 90 days

    $res = $this->get('/api/club/export')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('Content-Disposition', 'attachment; filename="latihan-klub-2026-09-09-2026-12-07.csv"');
    $rows = csvRows($res->getContent());

    expect($rows)->toHaveCount(2)
        ->and($rows[0][0])->toBe('Tanggal')
        ->and($rows[1])->toBe(['2026-12-01', 'Budi; "Santoso"', 'Horsebow 20m (Skor 1–10)', '20', '2', '6', '44', '1', '2', '1', '7,33', '']);
});

it('exports every arrow with its position', function () {
    $end = makeEnd($this->athlete, ['9', '8']);
    $end->arrows()->where('idx', 0)->update(['x' => 0.125, 'y' => -0.15]);

    $rows = csvRows($this->get('/api/club/export?detail=arrows&from=2026-11-01&to=2026-12-31')->getContent());

    expect($rows)->toHaveCount(3)
        ->and($rows[1])->toBe(['2026-11-30', 'Budi; "Santoso"', 'Horsebow 20m (Skor 1–10)', '20', '1', '1', '9', '9', '0', '0,13', '-0,15'])
        ->and($rows[2][9])->toBe('');
});

it('leaves out training the club may not see and is for coaches only', function () {
    $outsider = makeAthlete(null);
    makeSession($outsider, '2026-12-01', [['9']]);

    expect(csvRows($this->get('/api/club/export')->getContent()))->toHaveCount(1);

    Sanctum::actingAs($this->athlete->user);
    $this->get('/api/club/export')->assertForbidden();
});
