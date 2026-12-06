<?php

namespace App\Support\Metrics;

use App\Models\AppEvent;
use App\Models\Athlete;
use App\Models\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The product metrics of docs/roadmap.md ("Metrik yang dipantau"), from server data.
 *
 * The window is the `$days` calendar days ending on `$asOf`, inclusive. Activity counts training
 * sessions by their training `date` and only sessions with at least one end; deleted sessions do
 * not count. Outbox and card metrics come from `app_events` by `occurred_at`.
 */
final class ProductMetrics
{
    public function __construct(private CarbonImmutable $asOf, private int $days = 7) {}

    /**
     * @return list<array{key: string, label: string, value: float|null, unit: string, target: string, detail: string}>
     */
    public function report(): array
    {
        $to = $this->asOf->startOfDay();
        $from = $to->subDays($this->days - 1);

        // Numerator and denominator use the same population: athletes with a login whose account
        // existed by the end of the window. Athletes without one cannot record anything themselves
        // (demo or imported data), and later accounts are not in the denominator either.
        $sessions = TrainingSession::query()
            ->whereHas('ends')
            ->whereHas('athlete', fn ($q) => $q->whereNotNull('user_id')->where('created_at', '<', $to->addDay()))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
        $sessionCount = (clone $sessions)->count();
        $active = (clone $sessions)->distinct()->pluck('athlete_id');
        $registered = Athlete::whereNotNull('user_id')->where('created_at', '<', $to->addDay())->count();

        // Week-4 cohort: accounts created 28–34 days before the end of the window.
        $cohort = Athlete::whereNotNull('user_id')
            ->whereBetween('created_at', [$to->subDays(34), $to->subDays(28)->endOfDay()])
            ->pluck('id');
        $retained = $cohort->intersect($active)->count();

        $events = AppEvent::whereIn('name', AppEvent::NAMES)
            ->whereBetween('occurred_at', [$from, $to->endOfDay()])
            ->get(['name', 'properties'])
            ->groupBy('name');
        $of = fn (string $name): Collection => $events->get($name, collect());

        $cards = $of('card_shared')->count();
        $sent = $of('outbox_sent');
        $sentWithinDay = $sent->filter(fn (AppEvent $e) => ($e->properties['delay_s'] ?? PHP_INT_MAX) <= 86400)->count();
        // One event can stand for several ends (a refused session refuses all of its ends).
        $ends = fn (AppEvent $e): int => (int) ($e->properties['count'] ?? 1);
        $rejected = $of('outbox_rejected')->sum($ends);
        $discarded = $of('outbox_discarded')->sum($ends);
        $outboxTotal = $sent->count() + $rejected + $discarded;

        // AR-047: seconds per arrow from the first arrow of a new end to saving it, by input method.
        $perArrow = fn (string $method): Collection => $of('end_input')
            ->filter(fn (AppEvent $e) => ($e->properties['method'] ?? null) === $method && ($e->properties['arrows'] ?? 0) > 0)
            ->map(fn (AppEvent $e) => $e->properties['duration_ms'] / 1000 / $e->properties['arrows']);
        $median = fn (Collection $v): ?float => $v->isEmpty() ? null : round((float) $v->median(), 1);
        $target = $perArrow('target');
        $keypad = $perArrow('keypad');

        $percent = fn (int $part, int $whole): ?float => $whole === 0 ? null : round($part / $whole * 100, 1);
        $ratio = fn (int $part, int $whole, int $scale = 1): ?float => $whole === 0 ? null : round($part / $whole * $scale, 2);

        return [
            [
                'key' => 'weekly_active', 'label' => 'Atlet aktif mingguan', 'unit' => '%', 'target' => '≥60%',
                'value' => $percent($active->count(), $registered),
                'detail' => "{$active->count()} dari {$registered} atlet terdaftar mencatat latihan",
            ],
            [
                'key' => 'frequency', 'label' => 'Frekuensi pencatatan', 'unit' => 'latihan/atlet', 'target' => '≥2',
                'value' => $ratio($sessionCount, $active->count()),
                'detail' => "{$sessionCount} latihan oleh {$active->count()} atlet aktif",
            ],
            [
                'key' => 'retention_w4', 'label' => 'Retensi minggu ke-4', 'unit' => '%', 'target' => '≥50%',
                'value' => $percent($retained, $cohort->count()),
                'detail' => "{$retained} dari {$cohort->count()} atlet yang akunnya dibuat 28–34 hari lalu masih aktif",
            ],
            [
                'key' => 'cards_per_10', 'label' => 'Kartu dibagikan', 'unit' => 'per 10 latihan', 'target' => '≥3',
                'value' => $ratio($cards, $sessionCount, 10),
                'detail' => "{$cards} kartu disimpan/dibagikan untuk {$sessionCount} latihan",
            ],
            [
                'key' => 'delivery', 'label' => 'Keberhasilan kirim', 'unit' => '%', 'target' => '≥99%',
                'value' => $percent($sentWithinDay, $outboxTotal),
                'detail' => "{$sentWithinDay} dari {$outboxTotal} rambahan antrean diterima ≤24 jam",
            ],
            [
                'key' => 'input_target', 'label' => 'Waktu input target face', 'unit' => 'detik/panah', 'target' => 'bandingkan dengan keypad',
                'value' => $median($target),
                'detail' => "median dari {$target->count()} rambahan yang dibidik di target face",
            ],
            [
                'key' => 'input_keypad', 'label' => 'Waktu input keypad', 'unit' => 'detik/panah', 'target' => 'bandingkan dengan target face',
                'value' => $median($keypad),
                'detail' => "median dari {$keypad->count()} rambahan lewat keypad",
            ],
            [
                'key' => 'data_loss', 'label' => 'Kehilangan data', 'unit' => 'rambahan', 'target' => '0',
                'value' => (float) ($rejected + $discarded),
                'detail' => "{$rejected} ditolak server, {$discarded} dibuang saat keluar",
            ],
        ];
    }
}
