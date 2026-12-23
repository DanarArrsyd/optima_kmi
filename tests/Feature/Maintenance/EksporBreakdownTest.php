<?php

namespace Tests\Feature\Maintenance;

use App\Models\MasterMesin;
use App\Models\MasterPart;
use App\Models\MasterPartProses;
use App\Models\TransaksiBreakdownDies;
use App\Models\TransaksiBreakdownMesin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ekspor Breakdown Mesin & Dies: isi file = isi tabel yang sedang difilter.
 *
 * Laporan user Des 2026: tombol Export Breakdown Dies tidak melakukan apa pun
 * (ia membuka id panel yang tidak ada), dan ekspor Breakdown Mesin mengabaikan
 * filter halaman. Karena itu tautannya diambil dari HTML halaman terfilter,
 * bukan dirakit sendiri di sini: memanggil rutenya langsung akan lulus walau
 * tombolnya mati.
 */
class EksporBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private array $id = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 03:00:00');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $mesin = fn ($kode) => MasterMesin::create(['id_mesin' => $kode, 'nama_mesin' => "MESIN {$kode}", 'line' => 'A', 'tipe_mesin' => 'PROGRESSIVE', 'kapasitas_max_stroke' => 100]);
        $proses = function ($no, $customer) {
            $part = MasterPart::create(['part_no' => $no, 'part_name' => "PART {$no}", 'customer' => $customer]);

            return MasterPartProses::create(['id_part' => $part->id, 'id_proses' => 1, 'nama_proses' => 'BLANK', 'sph_standar_produksi' => 100]);
        };
        [$mA, $mB] = [$mesin('MA'), $mesin('MB')];
        [$pA, $pB] = [$proses('PN-A', 'Honda'), $proses('PN-B', 'Toyota')];
        $this->id = ['mesin' => $mA->id, 'part' => $pA->id_part, 'proses' => $pA->id];

        /* nomor => [tanggal, sasaran A/B, PIC, status] */
        foreach ([
            'OKT' => ['2026-10-15', 'A', 'BUDI', 'Ringan'],
            'NOV-AWAL' => ['2026-11-01', 'A', 'BUDI', 'Ringan'],
            'NOV-AKHIR' => ['2026-11-30', 'B', 'SARI', 'Berat'],
            'DES' => ['2026-12-10', 'A', 'BUDI', 'Ringan'],
        ] as $no => [$tgl, $s, $pic, $status]) {
            $umum = [
                'tanggal_breakdown' => $tgl, 'jam_breakdown' => '08:00',
                'tanggal_mulai_perbaikan' => $tgl, 'jam_mulai_perbaikan' => '08:10',
                'tanggal_selesai_perbaikan' => $tgl, 'jam_selesai_perbaikan' => '09:00',
                'penyebab_breakdown' => 'C', 'tindakan_perbaikan' => 'T', 'status_breakdown' => $status,
                'pic_maintenance' => $pic, 'repair_time' => 0.83, 'total_downtime' => 1,
            ];
            TransaksiBreakdownMesin::create([...$umum, 'no_lkm' => $no, 'id_mesin' => ($s === 'A' ? $mA : $mB)->id, 'problem_mesin' => 'P']);
            TransaksiBreakdownDies::create([...$umum, 'no_lkd' => $no, 'id_part_proses' => ($s === 'A' ? $pA : $pB)->id, 'problem_dies' => 'P']);
        }
    }

    /** Klik "Export Excel" di halaman terfilter; kembalikan kolom nomor laporan. */
    private function nomorTerekspor(string $rute, array $filter): array
    {
        $html = $this->get(route($rute, $filter))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<a href="([^"]+)"[^>]*>\s*<i class="bi bi-file-earmark-excel"><\/i>Export Excel/', $html, $m), 'tombol Export Excel bukan tautan unduh');

        $res = $this->get(html_entity_decode($m[1]))->assertOk()->assertDownload();
        $baris = IOFactory::load($res->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();

        return array_column(array_slice($baris, 1), 0);
    }

    public static function filterUmum(): array
    {
        $nov = ['filter_apply' => 1, 'pakai_tanggal' => 1, 'date_from' => '2026-11-01', 'date_to' => '2026-11-30'];
        $semua = ['filter_apply' => 1];
        $kasus = [
            'bawaan bulan berjalan' => [[], ['DES']],
            'rentang tanggal termasuk kedua ujung' => [$nov, ['NOV-AWAL', 'NOV-AKHIR']],
            'tanggal dimatikan = seluruh riwayat' => [$semua, ['OKT', 'NOV-AWAL', 'NOV-AKHIR', 'DES']],
            'tanggal + PIC' => [[...$nov, 'filter_pic' => 'SARI'], ['NOV-AKHIR']],
            'tanggal + status' => [[...$nov, 'filter_status' => 'Ringan'], ['NOV-AWAL']],
        ];

        $hasil = [];
        foreach (['maintenance.breakdown.index', 'maintenance.breakdown-dies.index'] as $rute) {
            foreach ($kasus as $nama => [$filter, $harap]) {
                $hasil["{$rute}: {$nama}"] = [$rute, $filter, $harap];
            }
        }

        return $hasil;
    }

    #[DataProvider('filterUmum')]
    public function test_isi_file_mengikuti_filter_halaman(string $rute, array $filter, array $harap): void
    {
        $this->assertSame($harap, $this->nomorTerekspor($rute, $filter));
    }

    public function test_ekspor_mesin_mengikuti_filter_mesin(): void
    {
        $this->assertSame(['OKT', 'NOV-AWAL', 'DES'], $this->nomorTerekspor('maintenance.breakdown.index', [
            'filter_apply' => 1, 'mesin_ids' => [$this->id['mesin']],
        ]));
    }

    public function test_ekspor_dies_mengikuti_filter_part_proses_dan_customer(): void
    {
        foreach ([['part_id' => $this->id['part']], ['filter_proses_id' => $this->id['proses']], ['filter_customer' => 'Honda']] as $filter) {
            $this->assertSame(['OKT', 'NOV-AWAL', 'DES'], $this->nomorTerekspor('maintenance.breakdown-dies.index', ['filter_apply' => 1, ...$filter]), json_encode($filter));
        }
    }

    public function test_ekspor_memuat_semua_baris_bukan_satu_halaman(): void
    {
        $contoh = TransaksiBreakdownMesin::where('no_lkm', 'DES')->first();
        for ($i = 1; $i <= 55; $i++) {
            $contoh->replicate()->fill(['no_lkm' => "X{$i}"])->save();
        }

        $this->assertCount(56, $this->nomorTerekspor('maintenance.breakdown.index', ['page' => 2]));
    }
}
