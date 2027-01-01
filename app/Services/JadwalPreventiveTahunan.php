<?php

namespace App\Services;

use App\Models\DiesPreventiveLog;
use App\Models\PreventiveSchedule;
use App\Models\PreventiveScheduleItem;
use App\Models\TransaksiProduksi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Jadwal preventive dies setahun, per customer, per minggu (W1-W4).
 *
 * Bulan yang jadwal bulanannya sudah dibuat memakai tanggal PLAN tersimpan;
 * sesudahnya PERKIRAAN dari laju stroke. Hanya membaca — tidak ada rencana
 * tahunan yang disimpan, jadi isinya selalu mengikuti jadwal bulanan terakhir.
 */
class JadwalPreventiveTahunan
{
    public const HARI_LAJU = 90;

    /** Umur produksi minimum sebagai pembagi: dies yang baru jalan beberapa hari belum punya laju yang layak. */
    private const HARI_LAJU_MIN = 30;

    public function __construct(private MaintenanceDiesDashboardService $dies) {}

    /**
     * plan & act berkunci "bulan-minggu" (mis. "3-2" = Maret W2).
     *
     * @return array{
     *     baris: list<array{customer: ?string, nama: ?string, kode: ?string, proses: string, stroke_bulan: int, plan: array<string, string>, act: list<string>}>,
     *     total: array<string, int>,
     *     tanpa_pm: int,
     * }
     */
    public function susun(int $tahun, string $customer): array
    {
        $hariIni = Carbon::parse(now()->timezone('Asia/Jakarta')->toDateString());
        $siklus = collect($this->dies->computeCurrentCycle(null, $customer))->keyBy('id_part_proses');
        $ids = $siklus->keys();
        $laju = $this->laju($ids, $hariIni);
        $log = DiesPreventiveLog::whereIn('id_part_proses', $ids)->get(['id_part_proses', 'tanggal_preventive'])->groupBy('id_part_proses');
        $jadwal = PreventiveScheduleItem::whereIn('id_part_proses', $ids)->whereNotNull('tanggal_rencana')
            ->get(['id_part_proses', 'tanggal_rencana'])->groupBy('id_part_proses');
        $batasTerjadwal = $this->batasTerjadwal($hariIni);

        $baris = $siklus->map(function (array $r, int $id) use ($tahun, $hariIni, $laju, $log, $jadwal, $batasTerjadwal) {
            $tglAct = ($log[$id] ?? collect())->map(fn ($l) => $l->tanggal_preventive);
            $plan = [];
            $reset = [];

            foreach ($jadwal[$id] ?? [] as $item) {
                $tgl = $item->tanggal_rencana;
                $selesai = $tglAct->contains(fn (Carbon $a) => $a->isSameMonth($tgl));
                $telat = ! $selesai && $tgl->toDateString() < $hariIni->toDateString();
                if ($tgl->year === $tahun) {
                    $plan[self::kunciMinggu($tgl)] = $telat ? 'terlambat' : 'rencana';
                }
                // PLAN bulan ini/nanti yang belum dikerjakan dianggap dikerjakan pada
                // tanggalnya; yang sudah lewat, paling cepat hari ini.
                if (! $selesai && $tgl->toDateString() >= $hariIni->copy()->startOfMonth()->toDateString()) {
                    $reset[max($tgl->toDateString(), $hariIni->toDateString())] = true;
                }
            }

            foreach ($this->perkiraan($r['current_stroke'], $laju[$id] ?? 0.0, $r['threshold'], $hariIni, $batasTerjadwal, $tahun, $reset) as $tgl) {
                $plan[self::kunciMinggu($tgl)] ??= 'perkiraan';
            }
            uksort($plan, self::urutMinggu(...));

            $act = $tglAct->filter(fn (Carbon $a) => $a->year === $tahun)->map(self::kunciMinggu(...))->unique()->all();
            usort($act, self::urutMinggu(...));

            return [
                'customer' => $r['customer'],
                'nama' => $r['nama_mesin'],
                'kode' => $r['kode_mesin'],
                'proses' => trim("{$r['id_proses']} – {$r['nama_proses']}", ' –'),
                'stroke_bulan' => self::bulatkanRibuan(($laju[$id] ?? 0.0) * 30),
                'plan' => $plan,
                'act' => $act,
            ];
        });

        $tampil = $baris->filter(fn ($b) => $b['plan'] || $b['act'])
            ->sort(fn ($a, $b) => self::urutMinggu(array_key_first($a['plan']) ?? $a['act'][0], array_key_first($b['plan']) ?? $b['act'][0])
                ?: [$a['nama'], $a['kode'], $a['proses']] <=> [$b['nama'], $b['kode'], $b['proses']])
            ->values();

        $total = [];
        foreach ($tampil as $b) {
            foreach (array_keys($b['plan']) as $minggu) {
                $total[$minggu] = ($total[$minggu] ?? 0) + 1;
            }
        }
        uksort($total, self::urutMinggu(...));

        return ['baris' => $tampil->all(), 'total' => $total, 'tanpa_pm' => $baris->count() - $tampil->count()];
    }

    /** W1 = tanggal 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-akhir bulan. */
    public static function kunciMinggu(Carbon $tgl): string
    {
        return $tgl->month.'-'.min(4, intdiv($tgl->day - 1, 7) + 1);
    }

    /** Ribuan terdekat: sisa 500 ke atas naik, di bawahnya turun. */
    public static function bulatkanRibuan(float $stroke): int
    {
        return (int) (round($stroke / 1000) * 1000);
    }

    private static function urutMinggu(string $a, string $b): int
    {
        return array_map('intval', explode('-', $a)) <=> array_map('intval', explode('-', $b));
    }

    /**
     * Hari terakhir yang sudah dipegang jadwal bulanan; perkiraan dimulai
     * sesudahnya. Belum ada jadwal bulan ini → perkiraan mulai hari ini.
     */
    private function batasTerjadwal(Carbon $hariIni): Carbon
    {
        $bulan = PreventiveSchedule::where('jenis', 'dies')
            ->where('bulan', '>=', $hariIni->copy()->startOfMonth()->toDateString())
            ->orderByDesc('bulan')->first()?->bulan;

        return $bulan ? $bulan->copy()->endOfMonth()->startOfDay() : $hariIni->copy()->subDay();
    }

    /**
     * Tanggal tiap kali stroke menyentuh batas, dari hari ini sampai akhir tahun.
     *
     * @param  array<string, true>  $reset  tanggal PLAN tersimpan yang mengembalikan hitungan ke 0
     * @return list<Carbon>
     */
    private function perkiraan(float $stroke, float $laju, int $batas, Carbon $hariIni, Carbon $batasTerjadwal, int $tahun, array $reset): array
    {
        $hasil = [];
        $akhir = Carbon::create($tahun, 12, 31);

        for ($d = $hariIni->copy(); $d->lte($akhir); $d->addDay()) {
            if (isset($reset[$d->toDateString()])) {
                $stroke = 0.0;

                continue;
            }
            $stroke += $laju;
            // Selama masih dipegang jadwal bulanan, yang tidak kebagian slot menunggu.
            if ($stroke >= $batas && $d->gt($batasTerjadwal)) {
                if ($d->year === $tahun) {
                    $hasil[] = $d->copy();
                }
                $stroke = 0.0;
            }
        }

        return $hasil;
    }

    /**
     * Stroke per hari kalender, 90 hari terakhir s.d. kemarin. Dies yang
     * produksinya lebih muda dari itu dibagi umurnya, supaya lajunya tidak
     * terlihat lebih pelan dari kenyataan (preventive jadi terlambat).
     *
     * @param  Collection<int, int>  $ids
     * @return array<int, float>
     */
    private function laju(Collection $ids, Carbon $hariIni): array
    {
        $mulai = $hariIni->copy()->subDays(self::HARI_LAJU)->toDateString();

        return TransaksiProduksi::whereIn('id_part_proses', $ids)
            ->where('tanggal_produksi', '<', $hariIni->toDateString())
            ->groupBy('id_part_proses')
            ->selectRaw('id_part_proses, MIN(tanggal_produksi) as pertama, SUM(CASE WHEN tanggal_produksi >= ? THEN qty_aktual + COALESCE(qty_ng,0) ELSE 0 END) as total', [$mulai])
            ->toBase()->get()
            ->mapWithKeys(function ($r) use ($hariIni) {
                $umur = (int) Carbon::parse($r->pertama)->startOfDay()->diffInDays($hariIni);

                return [(int) $r->id_part_proses => (float) $r->total / min(self::HARI_LAJU, max(self::HARI_LAJU_MIN, $umur))];
            })
            ->all();
    }
}
