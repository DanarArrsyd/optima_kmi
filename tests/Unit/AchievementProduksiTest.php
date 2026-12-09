<?php

namespace Tests\Unit;

use App\Models\MasterKaryawan;
use App\Models\MasterMesin;
use App\Models\MasterPart;
use App\Models\MasterPartProses;
use App\Models\MasterShift;
use App\Models\TransaksiProduksi;
use App\Models\User;
use App\Services\AchievementProduksi;
use App\Services\DashboardService;
use App\Services\OverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Achievement Cara B (keputusan product owner 28 Nov 2026):
 * Σ qty_aktual ÷ Σ (SPH standar × jam kerja), HANYA baris ber-SPH standar.
 * Baris tanpa standar keluar dari pembilang DAN penyebut, lalu dihitung
 * sebagai "sesi tanpa SPH std" supaya tidak hilang diam-diam.
 *
 * Data contoh pembeda tiga cara (SPH std 500):
 *   sesi 1 jam, 600 pcs   → 120 %
 *   sesi 7 jam, 2800 pcs  →  80 %
 *   sesi 1 jam, 50 pcs, part TANPA SPH std
 * Cara A (rata-rata per sesi) = 100 %, Cara C (qty semua ÷ target) = 86,25 %,
 * Cara B = 3400 ÷ 4000 = 85 %.
 */
class AchievementProduksiTest extends TestCase
{
    use RefreshDatabase;

    private function contoh(): void
    {
        $user = User::factory()->create();
        $shift = MasterShift::create(['nama_shift' => 'S1', 'jam_start' => '07:00', 'jam_finish' => '16:00']);
        $op = MasterKaryawan::create(['nik' => 'N1', 'nama_karyawan' => 'Operator A', 'departemen' => 'Produksi', 'is_aktif' => true]);
        $mesin = MasterMesin::create(['id_mesin' => 'A4', 'nama_mesin' => 'Press A4', 'line' => '1', 'tipe_mesin' => 'PROGRESSIVE', 'kapasitas_max_stroke' => 100]);
        $part = MasterPart::create(['part_no' => 'P-1', 'part_name' => 'Part', 'customer' => 'Toyota']);
        $std = MasterPartProses::create(['id_part' => $part->id, 'id_proses' => 1, 'nama_proses' => 'BLANK', 'sph_standar_produksi' => 500, 'sph_standar_qc' => 0]);
        $tanpa = MasterPartProses::create(['id_part' => $part->id, 'id_proses' => 2, 'nama_proses' => 'PIERCE', 'sph_standar_produksi' => 0, 'sph_standar_qc' => 0]);

        foreach ([
            [$std, '07:00', '08:00', 600],
            [$std, '08:00', '15:00', 2800],
            [$tanpa, '15:00', '16:00', 50],
        ] as [$pp, $start, $finish, $qty]) {
            TransaksiProduksi::create([
                'tanggal_produksi' => '2026-07-15', 'id_shift' => $shift->id, 'id_karyawan' => $op->id,
                'id_mesin' => $mesin->id, 'id_part_proses' => $pp->id,
                'jam_start' => $start, 'jam_finish' => $finish, 'qty_aktual' => $qty, 'created_by' => $user->id,
            ]);
        }
    }

    private function tgl(): Carbon
    {
        return Carbon::parse('2026-07-15');
    }

    public function test_rumus_cara_b_hanya_baris_ber_sph_standar(): void
    {
        $this->contoh();

        $h = AchievementProduksi::hitung(TransaksiProduksi::with('partProses')->get());

        $this->assertSame(85.0, $h['pct']);
        $this->assertSame(3400, $h['qty_berstandar']);
        $this->assertSame(4000.0, $h['target']);
        $this->assertSame(8.0, $h['jam_berstandar']);
        $this->assertSame(500, $h['sph_std']);
        $this->assertSame(425, $h['sph_act']);
        $this->assertSame(1, $h['sesi_tanpa_std']);
    }

    public function test_tanpa_satupun_sph_standar_pct_null(): void
    {
        $h = AchievementProduksi::hitung(collect());

        $this->assertNull($h['pct']);
        $this->assertSame(0, $h['sesi_tanpa_std']);
    }

    public function test_vcb_produksi_mode_1_memakai_cara_b(): void
    {
        $this->contoh();

        $rows = (new DashboardService)->getVcbProduksi($this->tgl(), $this->tgl());

        $this->assertSame(85.0, $rows[0]['achievement_pct']);
        $this->assertSame(3450, $rows[0]['total_qty_aktual']);   // output nyata tetap utuh
        $this->assertSame(3400, $rows[0]['qty_berstandar']);
        $this->assertSame(1, $rows[0]['sesi_tanpa_std']);
        $this->assertSame(425, (int) $rows[0]['avg_actual_sph']);
        $this->assertSame(500, (int) $rows[0]['avg_sph_std']);
    }

    public function test_vcb_produksi_mode_2_per_tanggal_memakai_cara_b(): void
    {
        $this->contoh();
        $op = MasterKaryawan::first();

        $hari = (new DashboardService)->getVcbProduksiByDate($this->tgl(), $this->tgl(), $op->id);

        $this->assertSame(85.0, $hari[0]['achievement_pct']);
        $this->assertSame(425, $hari[0]['avg_sph_act']);
        $this->assertSame(500, $hari[0]['avg_sph_std']);
        $this->assertSame(1, $hari[0]['sesi_tanpa_std']);
    }

    public function test_vcb_mesin_memakai_cara_b(): void
    {
        $this->contoh();

        $rows = (new DashboardService)->getVcbMesin($this->tgl(), $this->tgl());

        $this->assertSame(85.0, $rows[0]['achievement_pct']);
        $this->assertSame(3400, $rows[0]['qty_berstandar']);
        $this->assertSame(1, $rows[0]['sesi_tanpa_std']);
    }

    public function test_overview_memakai_cara_b(): void
    {
        $this->contoh();

        $r = (new OverviewService)->achievement($this->tgl(), $this->tgl());

        $this->assertSame(85.0, $r['pct']);
        $this->assertSame(4000.0, $r['target']);
    }

    /**
     * Angka gabungan VCB Produksi dihitung di browser (KPI & footer). PHPUnit
     * tak menjalankan JS, jadi kunci sumbernya: Cara B dari qty_berstandar,
     * bukan rata-rata achievement_pct per operator (Opsi A lama).
     */
    public function test_kpi_dan_footer_vcb_produksi_memakai_cara_b(): void
    {
        $js = file_get_contents(resource_path('views/vcb/produksi.blade.php'));

        $this->assertStringContainsString('r.qty_berstandar', $js);
        $this->assertSame(2, substr_count($js, '= pctCaraB(table);'));
        $this->assertStringNotContainsString('s + r.achievement_pct, 0) / table.length', $js);
    }
}
