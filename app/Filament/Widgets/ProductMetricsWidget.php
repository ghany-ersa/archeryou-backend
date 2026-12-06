<?php

namespace App\Filament\Widgets;

use App\Support\Metrics\ProductMetrics;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The product metrics of the roadmap on the admin dashboard (AR-021), the same numbers as
 * `php artisan metrics:report`. Admins only: they cover every club.
 */
class ProductMetricsWidget extends StatsOverviewWidget
{
    public const DAYS = 7;

    protected static ?int $sort = -1;

    protected ?string $heading = 'Metrik produk, 7 hari terakhir';

    protected ?string $description = 'Dihitung dari data server; sama dengan php artisan metrics:report.';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $rows = (new ProductMetrics(CarbonImmutable::today(), self::DAYS))->report();

        return array_map(fn (array $m) => Stat::make($m['label'], self::format($m))
            ->description("{$m['detail']} · target {$m['target']}")
            ->color($m['key'] === 'data_loss' && $m['value'] > 0 ? 'danger' : null), $rows);
    }

    public static function format(array $metric): string
    {
        if ($metric['value'] === null) {
            return 'Belum ada data';
        }
        $number = rtrim(rtrim(number_format($metric['value'], 2, ',', '.'), '0'), ',');

        return $metric['unit'] === '%' ? "{$number}%" : "{$number} {$metric['unit']}";
    }
}
