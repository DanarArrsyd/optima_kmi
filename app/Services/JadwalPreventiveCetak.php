<?php

namespace App\Services;

use App\Models\PreventiveSchedule;
use App\Models\PreventiveScheduleItem;
use Illuminate\Support\Carbon;

/**
 * Menyusun isi cetakan Schedule Preventive (mesin & dies) dari jadwal yang
 * TERSIMPAN: urutan baris, status tiap PLAN, antrean, dan ringkasannya. Hanya
 * membaca; pembagian jadwal tetap milik PreventiveScheduleService.
 */
class JadwalPreventiveCetak
{
    /**
     * @return array{
     *     baris: list<array<string, mixed>>,
     *     backlog: list<array<string, mixed>>,
     *     ringkasan: array{terjadwal: int, selesai: int, terlambat: int, menunggu: int, backlog: int},
     * }
     */
    public function susun(
        PreventiveSchedule $schedule,
        string $jenis,
        Carbon $bulan,
        MaintenanceDashboardService|MaintenanceDiesDashboardService $svc,
    ): array {
        $schedule->loadMissing($jenis === 'mesin'
            ? ['items.mesin.preventiveLogs']
            : ['items.partProses.part', 'items.partProses.preventiveLogs']);

        $hariIni = now()->timezone('Asia/Jakarta')->toDateString();
        // Bulan lalu: stroke berjalan sudah milik siklus berikutnya, jadi yang
        // dicetak angka saat jadwalnya dibuat.
        $strokeLive = $bulan->format('Y-m') === substr($hariIni, 0, 7);

        $semua = $schedule->items->map(function (PreventiveScheduleItem $item) use ($jenis, $bulan, $svc, $hariIni, $strokeLive) {
            $target = $jenis === 'mesin' ? $item->mesin : $item->partProses;
            $plan = $item->tanggal_rencana;
            $act = $target?->preventiveLogs->first(fn ($l) => $l->tanggal_preventive->isSameMonth($bulan))?->tanggal_preventive;

            return [
                'kode' => $jenis === 'mesin' ? $target?->id_mesin : $target?->part?->part_no,
                'nama' => $jenis === 'mesin' ? $target?->nama_mesin : $target?->part?->part_name,
                'customer' => $jenis === 'dies' ? $target?->part?->customer : null,
                'proses' => $jenis === 'dies' ? trim("{$target?->id_proses} – {$target?->nama_proses}", ' –') : null,
                'threshold' => (int) $item->threshold_snapshot,
                'stroke' => $strokeLive && $target ? $svc->currentStrokeFor($target) : (int) $item->stroke_snapshot,
                'pct' => (float) $item->pct_snapshot,
                'plan' => $plan?->toDateString(),
                'act' => $act?->toDateString(),
                'status' => match (true) {
                    $act !== null => 'selesai',
                    $plan !== null && $plan->toDateString() < $hariIni => 'terlambat',
                    default => 'menunggu',
                },
                'backlog_since' => $item->backlog_since,
            ];
        });

        $baris = $semua->whereNotNull('plan')->sortBy([['plan', 'asc'], ['pct', 'desc']])->values();
        $backlog = $semua->whereNull('plan')->whereNull('act')->sortByDesc('pct')->values();

        return [
            'baris' => $baris->all(),
            'backlog' => $backlog->all(),
            'ringkasan' => [
                'terjadwal' => $baris->count(),
                'selesai' => $baris->where('status', 'selesai')->count(),
                'terlambat' => $baris->where('status', 'terlambat')->count(),
                'menunggu' => $baris->where('status', 'menunggu')->count(),
                'backlog' => $backlog->count(),
            ],
        ];
    }
}
