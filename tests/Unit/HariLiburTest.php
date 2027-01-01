<?php

namespace Tests\Unit;

use App\Services\KalenderKerjaService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Salah ketik di daftar libur menghapus hari kerja nyata tanpa gejala. */
class HariLiburTest extends TestCase
{
    public function test_daftar_libur_berisi_tanggal_sah_tanpa_kembar_dan_bukan_minggu(): void
    {
        $libur = config('hari_libur');

        $this->assertSame(array_values(array_unique($libur)), $libur);
        foreach ($libur as $tgl) {
            $this->assertSame($tgl, Carbon::createFromFormat('!Y-m-d', $tgl)->toDateString());
            $this->assertFalse(Carbon::parse($tgl)->isSunday(), "{$tgl} hari Minggu, tidak perlu didaftarkan");
        }
    }

    public function test_isra_mikraj_2027_bukan_hari_kerja(): void
    {
        $this->assertFalse(KalenderKerjaService::hariKerja(Carbon::parse('2027-01-05')));
        $this->assertTrue(KalenderKerjaService::hariKerja(Carbon::parse('2027-01-04')));
    }
}
