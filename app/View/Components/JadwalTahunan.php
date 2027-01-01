<?php

namespace App\View\Components;

use App\Models\MasterPart;
use App\Models\PreventiveSchedule;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/** Tombol Schedule Tahunan dies: pilih customer dan tahun, lalu cetak PDF. */
class JadwalTahunan extends Component
{
    /** @var Collection<int, string> */
    public Collection $customers;

    /** @var list<int> terbaru dulu */
    public array $tahunTersedia;

    public int $tahunIni;

    public function __construct()
    {
        $this->customers = self::customerTersedia();
        $this->tahunTersedia = self::tahunTersedia();
        $this->tahunIni = now()->timezone('Asia/Jakarta')->year;
    }

    /** @return Collection<int, string> */
    public static function customerTersedia(): Collection
    {
        return MasterPart::whereNotNull('customer')->where('customer', '!=', '')->distinct()->orderBy('customer')->pluck('customer');
    }

    /** @return list<int> tahun yang punya jadwal, tahun ini, dan tahun depan */
    public static function tahunTersedia(): array
    {
        $ini = now()->timezone('Asia/Jakarta')->year;

        return PreventiveSchedule::where('jenis', 'dies')->pluck('bulan')->map->year
            ->push($ini, $ini + 1)->unique()->sortDesc()->values()->all();
    }

    public function render(): View
    {
        return view('components.jadwal-tahunan');
    }
}
