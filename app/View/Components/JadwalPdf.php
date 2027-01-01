<?php

namespace App\View\Components;

use App\Models\PreventiveSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/** Tombol Schedule PDF berikut pilihan bulan yang jadwalnya tersimpan. */
class JadwalPdf extends Component
{
    /** @var Collection<int, Carbon> terbaru dulu; bulan berjalan selalu ada */
    public Collection $bulanTersedia;

    public function __construct(public string $jenis)
    {
        $this->bulanTersedia = PreventiveSchedule::where('jenis', $jenis)->pluck('bulan')
            ->push(now()->timezone('Asia/Jakarta')->startOfMonth())
            ->unique(fn ($b) => $b->format('Y-m'))
            ->sortByDesc(fn ($b) => $b->format('Y-m'))
            ->values();
    }

    public function render(): View
    {
        return view('components.jadwal-pdf');
    }
}
