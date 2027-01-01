<?php

namespace Tests\Feature\Maintenance;

use App\Models\DiesPreventiveLog;
use App\Models\MasterKaryawan;
use App\Models\MasterMesin;
use App\Models\MasterPart;
use App\Models\MasterPartProses;
use App\Models\MasterShift;
use App\Models\PreventiveSchedule;
use App\Models\PreventiveScheduleItem;
use App\Models\TransaksiProduksi;
use App\Models\User;
use App\Services\JadwalPreventiveTahunan;
use App\Services\MaintenanceDiesDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduleTahunanTest extends TestCase
{
    use RefreshDatabase;

    private array $ref;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 03:00:00');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'name' => 'Rina Admin']));
        $this->ref = [
            'id_shift' => MasterShift::create(['nama_shift' => 'S1', 'jam_start' => '07:00', 'jam_finish' => '15:00'])->id,
            'id_karyawan' => MasterKaryawan::create(['nik' => 'K1', 'nama_karyawan' => 'BUDI', 'departemen' => 'Maintenance', 'is_aktif' => true])->id,
            'id_mesin' => MasterMesin::create(['id_mesin' => 'A1', 'nama_mesin' => 'PRESS', 'line' => 'A', 'tipe_mesin' => 'PROGRESSIVE', 'kapasitas_max_stroke' => 1])->id,
        ];
    }

    private function dies(string $nama, string $customer = 'AMI'): MasterPartProses
    {
        $part = MasterPart::create(['part_no' => "PN-{$nama}", 'part_name' => $nama, 'customer' => $customer]);

        return MasterPartProses::create(['id_part' => $part->id, 'id_proses' => 1, 'nama_proses' => 'BLANK', 'sph_standar_produksi' => 100]);
    }

    private function lhp(MasterPartProses $dies, string $tanggal, int $stroke): void
    {
        TransaksiProduksi::create([...$this->ref, 'tanggal_produksi' => $tanggal, 'id_part_proses' => $dies->id,
            'jam_start' => '07:00', 'jam_finish' => '15:00', 'qty_aktual' => $stroke, 'actual_cycle_time' => 1, 'created_by' => auth()->id()]);
    }

    private function act(MasterPartProses $dies, string $tanggal): void
    {
        DiesPreventiveLog::create(['id_part_proses' => $dies->id, 'tanggal_preventive' => $tanggal,
            'id_karyawan' => $this->ref['id_karyawan'], 'stroke_at_preventive' => 30000, 'created_by' => auth()->id()]);
    }

    /** @param  array<int, string|null>  $plan  id dies => tanggal PLAN */
    private function jadwalBulanan(string $bulan, array $plan): void
    {
        $jadwal = PreventiveSchedule::create(['bulan' => $bulan, 'jenis' => 'dies', 'nomor_dokumen' => "D/{$bulan}", 'generated_at' => now()]);
        foreach ($plan as $id => $tanggal) {
            PreventiveScheduleItem::create(['schedule_id' => $jadwal->id, 'id_part_proses' => $id, 'stroke_snapshot' => 1,
                'pct_snapshot' => 100, 'threshold_snapshot' => 30000, 'tanggal_rencana' => $tanggal]);
        }
    }

    private function susun(int $tahun = 2027, string $customer = 'AMI'): array
    {
        return app(JadwalPreventiveTahunan::class)->susun($tahun, $customer);
    }

    public function test_perkiraan_dari_laju_90_hari(): void
    {
        /* 90.000 stroke lama direset PM 31 Des; laju 9.000/90 = 100 per hari. */
        $d = $this->dies('A');
        $this->lhp($d, '2026-08-01', 90000);
        $this->lhp($d, '2026-12-01', 9000);
        $this->act($d, '2026-12-31');
        $this->jadwalBulanan('2027-01-01', []);

        $baris = $this->susun()['baris'];

        /* 300 hari dari 10 Jan = 5 Nov (W1). Sekali saja di 2027. */
        $this->assertCount(1, $baris);
        $this->assertSame(['11-1' => 'perkiraan'], $baris[0]['plan']);
        $this->assertSame(3000, $baris[0]['stroke_bulan']);
        $this->assertSame('1 – BLANK', $baris[0]['proses']);
    }

    public function test_bulan_terjadwal_memakai_tanggal_jadwal_bulanan(): void
    {
        $d = $this->dies('A');
        $this->lhp($d, '2026-08-01', 1);
        $this->lhp($d, '2026-12-01', 54000); // 600 per hari, sudah lewat batas
        $this->jadwalBulanan('2027-01-01', [$d->id => '2027-01-20']);

        $plan = $this->susun()['baris'][0]['plan'];

        $this->assertSame('rencana', $plan['1-3']);
        /* Hitungan mulai lagi 21 Jan; 50 hari kemudian = 11 Mar (W2). */
        $this->assertSame(['1-3', '3-2'], array_slice(array_keys($plan), 0, 2));
        $this->assertSame('perkiraan', $plan['3-2']);
    }

    public function test_lewat_batas_tanpa_slot_jatuh_di_minggu_pertama_bulan_berikutnya(): void
    {
        $d = $this->dies('A');
        $this->lhp($d, '2026-08-01', 31000);
        $this->jadwalBulanan('2027-01-01', [$d->id => null]);

        $this->assertSame(['2-1' => 'perkiraan'], $this->susun()['baris'][0]['plan']);
    }

    public function test_act_dan_terlambat(): void
    {
        [$selesai, $telat] = [$this->dies('SELESAI'), $this->dies('TELAT')];
        foreach ([$selesai, $telat] as $d) {
            $this->lhp($d, '2026-08-01', 31000);
        }
        $this->act($selesai, '2027-01-08');
        $this->jadwalBulanan('2027-01-01', [$selesai->id => '2027-01-06', $telat->id => '2027-01-07']);

        $baris = array_column($this->susun()['baris'], null, 'nama');

        $this->assertSame(['1-1' => 'rencana'], $baris['SELESAI']['plan']);
        $this->assertSame(['1-2'], $baris['SELESAI']['act']);
        $this->assertSame('terlambat', $baris['TELAT']['plan']['1-1']);
    }

    public function test_hanya_customer_terpilih_dan_total_per_minggu(): void
    {
        foreach (['A', 'B'] as $nama) {
            $this->lhp($this->dies($nama), '2026-08-01', 31000);
        }
        $this->lhp($this->dies('LAIN', 'DPM'), '2026-08-01', 31000);
        $this->lhp($this->dies('JARANG'), '2026-08-01', 10);
        $this->jadwalBulanan('2027-01-01', []);

        $hasil = $this->susun();

        $this->assertSame(['A', 'B'], array_column($hasil['baris'], 'nama'));
        $this->assertSame(['2-1' => 2], $hasil['total']);
    }

    /** Dies baru 30 hari jalan tidak boleh dibagi 90: lajunya jadi sepertiga. */
    public function test_laju_dies_baru_dibagi_umur_produksinya(): void
    {
        $d = $this->dies('BARU');
        $this->lhp($d, '2026-12-01', 1);
        $this->lhp($d, '2026-12-20', 11999);

        $this->assertSame(9000, $this->susun()['baris'][0]['stroke_bulan'], '12.000 / 40 hari x 30');
    }

    #[DataProvider('pembulatan')]
    public function test_stroke_per_bulan_dibulatkan_ke_ribuan(float $asli, int $harap): void
    {
        $this->assertSame($harap, JadwalPreventiveTahunan::bulatkanRibuan($asli));
    }

    public static function pembulatan(): array
    {
        return [[9958, 10000], [1500, 2000], [1499, 1000], [1173, 1000], [500, 1000], [499, 0]];
    }

    #[DataProvider('minggu')]
    public function test_pembagian_minggu(string $tanggal, string $harap): void
    {
        $this->assertSame($harap, JadwalPreventiveTahunan::kunciMinggu(Carbon::parse($tanggal)));
    }

    public static function minggu(): array
    {
        return [['2027-03-01', '3-1'], ['2027-03-07', '3-1'], ['2027-03-08', '3-2'], ['2027-03-21', '3-3'], ['2027-03-22', '3-4'], ['2027-03-31', '3-4']];
    }

    public function test_pdf_tahunan_dan_validasi_pilihan(): void
    {
        $d = $this->dies('A');
        $this->lhp($d, '2026-08-01', 31000);
        $url = fn (array $q) => route('maintenance.control-stroke-dies.schedule-tahunan-pdf', $q);

        $res = $this->get($url(['customer' => 'AMI', 'tahun' => 2027]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('schedule-dies-2027-AMI.pdf', $res->headers->get('content-disposition'));

        $this->get($url(['tahun' => 2027]))->assertSessionHasErrors('customer');
        $this->get($url(['customer' => 'TIDAK-ADA', 'tahun' => 2027]))->assertSessionHasErrors('customer');
        $this->get($url(['customer' => 'AMI', 'tahun' => 2035]))->assertSessionHasErrors('tahun');

        $html = view('maintenance.preventive-schedule-tahunan-pdf', ['tahun' => 2027, 'customer' => 'AMI', ...$this->susun()])->render();
        $this->assertStringContainsString('>CUST.<', $html);
        $this->assertStringContainsString('by Rina Admin', $html);
        $this->assertSame(12, substr_count($html, '>W4<'));
        preg_match_all('/<span class="kotak [^>]*>!?<\/span>([A-Za-z ]+)/', $html, $legenda);
        $this->assertSame(['Jadwal Preventive', 'Realisasi', 'Terlambat'], array_map('trim', $legenda[1]));
        $this->assertStringNotContainsString('Dies terjadwal', $html);
    }

    public function test_hanya_admin_yang_boleh_mencetak(): void
    {
        $this->dies('A');
        foreach (['staff_maintenance', 'manager', 'guest'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('maintenance.control-stroke-dies.schedule-tahunan-pdf', ['customer' => 'AMI', 'tahun' => 2027]))
                ->assertForbidden();
        }
    }

    public function test_pilihan_customer_dan_tahun_tampil_di_control_stroke(): void
    {
        $this->dies('A');

        $this->get(route('maintenance.control-stroke-dies'))->assertOk()
            ->assertSee('Schedule Tahunan')
            ->assertSee('<option value="AMI"', false)
            ->assertSee('<option value="2028"', false);
    }

    public function test_pdf_bulanan_dies_memuat_cust_dan_nama_pencetak(): void
    {
        $d = $this->dies('A');
        $this->jadwalBulanan('2027-01-01', [$d->id => '2027-01-20']);
        $jadwal = PreventiveSchedule::first();
        $html = view('maintenance.preventive-schedule-pdf', ['jenis' => 'dies', 'schedule' => $jadwal, 'bulan' => $jadwal->bulan,
            'svc' => app(MaintenanceDiesDashboardService::class)])->render();

        $this->assertMatchesRegularExpression('/>NO<\/th>\s*<th[^>]*>CUST\.<\/th>\s*<th[^>]*>NAMA PART\/DIES</', $html);
        $this->assertStringContainsString('>AMI<', $html);
        $this->assertStringContainsString('by Rina Admin', $html);
    }
}
