<?php

use App\Support\Metrics\ProductMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('metrics:report {--as-of= : Last day of the window (Y-m-d), default today} {--days=7} {--json}', function () {
    $asOf = CarbonImmutable::parse($this->option('as-of') ?? 'today');
    $days = max(1, (int) $this->option('days'));
    $rows = (new ProductMetrics($asOf, $days))->report();

    if ($this->option('json')) {
        $this->line(json_encode(['as_of' => $asOf->toDateString(), 'days' => $days, 'metrics' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return;
    }

    $this->info("Metrik produk {$days} hari s.d. {$asOf->toDateString()}");
    $this->table(
        ['Metrik', 'Nilai', 'Target', 'Rincian'],
        array_map(fn (array $m) => [
            $m['label'],
            $m['value'] === null ? '– (belum ada data)' : rtrim(rtrim(number_format($m['value'], 2, '.', ''), '0'), '.').' '.$m['unit'],
            $m['target'],
            $m['detail'],
        ], $rows),
    );
})->purpose('Product metrics from docs/roadmap.md, computed from server data');
