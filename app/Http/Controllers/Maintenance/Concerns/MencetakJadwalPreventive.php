<?php

namespace App\Http\Controllers\Maintenance\Concerns;

use App\Models\PreventiveSchedule;
use App\Services\MaintenanceDashboardService;
use App\Services\MaintenanceDiesDashboardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** PDF Schedule Preventive — satu jalur untuk mesin dan dies. */
trait MencetakJadwalPreventive
{
    /** ?bulan=YYYY-MM memilih bulan; tanpa itu bulan berjalan (WIB). */
    private function cetakJadwal(
        Request $request,
        string $jenis,
        MaintenanceDashboardService|MaintenanceDiesDashboardService $svc,
    ) {
        $request->validate(
            ['bulan' => 'nullable|date_format:Y-m'],
            ['bulan.date_format' => 'Bulan jadwal tidak dikenali. Pilih bulan dari daftar.'],
        );

        $bulan = $request->filled('bulan')
            ? Carbon::createFromFormat('!Y-m', $request->input('bulan'))
            : now()->timezone('Asia/Jakarta')->startOfMonth();
        $schedule = PreventiveSchedule::where('bulan', $bulan->toDateString())->where('jenis', $jenis)->with('items')->first();

        $pdf = Pdf::loadView('maintenance.preventive-schedule-pdf', compact('jenis', 'schedule', 'bulan', 'svc'))
            ->setPaper('a4', 'landscape');

        /* Jumlah halaman baru diketahui setelah render, jadi nomornya ditulis ke
         * kanvas. counter(pages) di CSS selalu 0 di dompdf. */
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(
            768, 577, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('Arial'), 7, [0.3, 0.3, 0.3],
        );

        return $pdf->stream(str_replace('/', '-', $schedule->nomor_dokumen ?? "schedule-{$jenis}").'.pdf');
    }
}
