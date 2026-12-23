<?php

namespace App\Services;

use App\Models\TransaksiProduksi;

/**
 * SATU-SATUNYA definisi achievement produksi (keputusan product owner 28 Nov 2026).
 *
 *   achievement = Σ qty_aktual ÷ Σ (SPH standar × jam kerja) × 100 %
 *
 * dihitung HANYA dari baris yang part-prosesnya punya SPH standar > 0 dan
 * jam kerja > 0. Qty baris tanpa standar dikeluarkan dari pembilang JUGA,
 * bukan cuma dari penyebut — kalau tidak, achievement menggelembung oleh
 * barang yang tidak punya target (cara lama VCB Mesin & Overview). Baris itu
 * dihitung di `sesi_tanpa_std` supaya kelihatan, bukan hilang diam-diam.
 *
 * Dipooling (jumlah ÷ jumlah), BUKAN rata-rata per sesi (cara lama VCB
 * Produksi): sesi 1 jam tidak boleh berbobot sama dengan sesi 7 jam.
 *
 * Dipakai VCB Produksi (Mode 1 & 2), VCB Mesin, Overview, dan ekspornya.
 * Ubah rumus di sini saja.
 */
class AchievementProduksi
{
    /**
     * @param  iterable<TransaksiProduksi>  $rows  baris LHP dengan relasi partProses termuat
     * @return array{pct: float|null, qty_berstandar: int, target: float, jam_berstandar: float, sph_std: int, sph_act: int, sesi_tanpa_std: int}
     */
    public static function hitung(iterable $rows): array
    {
        $qty = 0;
        $target = 0.0;
        $jam = 0.0;
        $tanpaStd = 0;

        foreach ($rows as $r) {
            $std = (float) ($r->partProses?->sph_standar_produksi ?? 0);
            // Menit mentah ÷ 60, BUKAN accessor waktu_kerja_jam: accessor itu
            // dibulatkan 2 desimal per baris (20 menit → 0,33 jam) dan
            // selisihnya menumpuk saat dijumlah.
            $menit = $r->durasi_menit ?? TransaksiProduksi::hitungDurasiMenit($r->jam_start, $r->jam_finish);
            $jamBaris = $menit / 60;

            if ($std <= 0 || $jamBaris <= 0) {
                $tanpaStd++;

                continue;
            }

            $qty += (int) $r->qty_aktual;
            $target += $std * $jamBaris;
            $jam += $jamBaris;
        }

        return [
            // null, bukan 0: "tidak ada target pembanding" ≠ "tercapai 0 %".
            'pct' => $target > 0 ? round($qty / $target * 100, 2) : null,
            'qty_berstandar' => $qty,
            'target' => round($target, 2),
            'jam_berstandar' => round($jam, 2),
            // SPH tertimbang jam, jadi sph_act ÷ sph_std = achievement.
            'sph_std' => $jam > 0 ? (int) round($target / $jam) : 0,
            'sph_act' => $jam > 0 ? (int) round($qty / $jam) : 0,
            'sesi_tanpa_std' => $tanpaStd,
        ];
    }

    /** Untuk tampilan yang butuh float (traffic light, badge): null → 0. */
    public static function pctAtauNol(array $hasil): float
    {
        return (float) ($hasil['pct'] ?? 0);
    }
}
