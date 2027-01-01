<?php

namespace Tests\Feature\Maintenance;

use App\Models\DiesPreventiveLog;
use App\Models\MasterKaryawan;
use App\Models\MasterPart;
use App\Models\MasterPartProses;
use App\Models\PreventiveSchedule;
use App\Models\PreventiveScheduleItem;
use App\Models\User;
use App\Services\JadwalPreventiveCetak;
use App\Services\MaintenanceDiesDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Isi cetakan Schedule Preventive: urutan, status, backlog, dan pilihan bulan. */
class SchedulePdfCetakTest extends TestCase
{
    use RefreshDatabase;

    private MasterKaryawan $pic;

    protected function setUp(): void
    {
        parent::setUp();
        /* 13 Jan 23:30 UTC = 14 Jan 06:30 WIB: "hari ini" wajib hari WIB. */
        $this->travelTo('2027-01-13 23:30:00');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->pic = MasterKaryawan::create(['nik' => 'M1', 'nama_karyawan' => 'BUDI', 'departemen' => 'Maintenance', 'is_aktif' => true]);
    }

    private function jadwal(string $bulan, string $nomor): PreventiveSchedule
    {
        return PreventiveSchedule::create(['bulan' => $bulan, 'jenis' => 'dies', 'nomor_dokumen' => $nomor, 'generated_at' => now()]);
    }

    private function item(PreventiveSchedule $jadwal, string $nama, ?string $plan, float $pct = 90, ?string $act = null): PreventiveScheduleItem
    {
        $part = MasterPart::create(['part_no' => "PN-{$nama}", 'part_name' => $nama]);
        $proses = MasterPartProses::create(['id_part' => $part->id, 'id_proses' => 1, 'nama_proses' => 'BLANK', 'sph_standar_produksi' => 100]);
        if ($act) {
            DiesPreventiveLog::create(['id_part_proses' => $proses->id, 'tanggal_preventive' => $act, 'id_karyawan' => $this->pic->id, 'stroke_at_preventive' => 30000, 'created_by' => auth()->id()]);
        }

        return PreventiveScheduleItem::create([
            'schedule_id' => $jadwal->id, 'id_part_proses' => $proses->id, 'stroke_snapshot' => 27123,
            'pct_snapshot' => $pct, 'threshold_snapshot' => 30000, 'tanggal_rencana' => $plan,
            'minggu_ke' => $plan ? 1 : null, 'backlog_since' => $plan ? null : '2026-12-01',
        ]);
    }

    private function susun(PreventiveSchedule $jadwal): array
    {
        return app(JadwalPreventiveCetak::class)->susun($jadwal->fresh(), 'dies', $jadwal->bulan, app(MaintenanceDiesDashboardService::class));
    }

    private function html(PreventiveSchedule $jadwal): string
    {
        return view('maintenance.preventive-schedule-pdf', [
            'jenis' => 'dies', 'schedule' => $jadwal->fresh(), 'bulan' => $jadwal->bulan,
            'svc' => app(MaintenanceDiesDashboardService::class),
        ])->render();
    }

    public function test_baris_urut_tanggal_plan_lalu_pct_tertinggi(): void
    {
        $j = $this->jadwal('2027-01-01', 'DOK/1');
        $this->item($j, 'AKHIR', '2027-01-25', 120);
        $this->item($j, 'AWAL-RENDAH', '2027-01-05', 85);
        $this->item($j, 'AWAL-TINGGI', '2027-01-05', 110);

        $this->assertSame(['AWAL-TINGGI', 'AWAL-RENDAH', 'AKHIR'], array_column($this->susun($j)['baris'], 'nama'));
    }

    public function test_status_dan_ringkasan(): void
    {
        $j = $this->jadwal('2027-01-01', 'DOK/1');
        $this->item($j, 'LEWAT', '2027-01-13');
        $this->item($j, 'HARI-INI', '2027-01-14');
        $this->item($j, 'NANTI', '2027-01-20');
        $this->item($j, 'SELESAI', '2027-01-06', act: '2027-01-08');
        $this->item($j, 'ACT-BULAN-LALU', '2027-01-12', act: '2026-12-20');
        $this->item($j, 'ANTRE', null);
        $this->item($j, 'ANTRE-SUDAH-PM', null, act: '2027-01-11');

        $hasil = $this->susun($j);

        $this->assertSame([
            'SELESAI' => 'selesai', 'ACT-BULAN-LALU' => 'terlambat', 'LEWAT' => 'terlambat', 'HARI-INI' => 'menunggu', 'NANTI' => 'menunggu',
        ], array_column($hasil['baris'], 'status', 'nama'));
        $this->assertSame(['ANTRE'], array_column($hasil['backlog'], 'nama'));
        $this->assertSame(['terjadwal' => 5, 'selesai' => 1, 'terlambat' => 2, 'menunggu' => 2, 'backlog' => 1], $hasil['ringkasan']);
    }

    public function test_bulan_lalu_memakai_stroke_saat_jadwal_dibuat(): void
    {
        $lalu = $this->jadwal('2026-12-01', 'DOK/12');
        $this->item($lalu, 'LALU', '2026-12-10');
        $kini = $this->jadwal('2027-01-01', 'DOK/1');
        $this->item($kini, 'KINI', '2027-01-20');

        $this->assertSame(27123, $this->susun($lalu)['baris'][0]['stroke']);
        $this->assertSame(0, $this->susun($kini)['baris'][0]['stroke'], 'bulan berjalan memakai stroke live');
    }

    public function test_cetakan_memuat_judul_jenis_legenda_dan_backlog(): void
    {
        $j = $this->jadwal('2027-01-01', 'DOK/1');
        $this->item($j, 'LEWAT', '2027-01-13');
        $this->item($j, 'ANTRE', null);
        $html = $this->html($j);

        $this->assertStringContainsString('SCHEDULE PREVENTIVE MAINTENANCE DIES', $html);
        $this->assertStringContainsString('BELUM KEBAGIAN JADWAL', $html);
        $this->assertSame(1, preg_match_all('/<td class="telat-cell">!<\/td>/', $html));

        /* PLAN & ACT satu pasang: tanpa aturan ini baris ACT bisa pindah ke
         * halaman berikutnya sendirian dan seluruh kolomnya bergeser. */
        $this->assertStringContainsString('tr.baris-act { page-break-before: avoid; }', $html);
        $this->assertSame(1, substr_count($html, '<tr class="baris-act">'));

        /* Tanpa antrean, judul daftarnya tidak boleh tercetak kosong. */
        PreventiveScheduleItem::whereNull('tanggal_rencana')->delete();
        $this->assertStringNotContainsString('BELUM KEBAGIAN JADWAL', $this->html($j));
    }

    public function test_pdf_bisa_dicetak_untuk_bulan_lalu(): void
    {
        $this->item($this->jadwal('2026-12-01', 'DOK/12'), 'LALU', '2026-12-10');
        $this->item($this->jadwal('2027-01-01', 'DOK/1'), 'KINI', '2027-01-20');
        $url = fn (array $q = []) => route('maintenance.control-stroke-dies.schedule-pdf', $q);

        $this->assertStringContainsString('DOK-1.pdf', $this->get($url())->assertOk()->headers->get('content-disposition'));
        $this->assertStringContainsString('DOK-12.pdf', $this->get($url(['bulan' => '2026-12']))->assertOk()->headers->get('content-disposition'));
        $this->get($url(['bulan' => 'ngawur']))->assertSessionHasErrors('bulan');
        $this->get($url(['bulan' => '2026-13']))->assertSessionHasErrors('bulan');
    }

    public function test_pilihan_bulan_tampil_di_halaman_control_stroke_dan_jadwal(): void
    {
        $this->jadwal('2026-12-01', 'DOK/12');

        foreach (['maintenance.control-stroke-dies', 'maintenance.control-stroke-dies.schedule-edit'] as $rute) {
            $this->get(route($rute))->assertOk()
                ->assertSeeInOrder(['<option value="2027-01"', '<option value="2026-12"'], false);
        }
        $this->get(route('maintenance.control-stroke-mesin'))->assertOk()
            ->assertSee('<option value="2027-01"', false)
            ->assertDontSee('<option value="2026-12"', false);
    }
}
