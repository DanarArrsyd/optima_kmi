<?php

namespace App\Http\Controllers\Maintenance;

use App\Exports\TabelExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Maintenance\Concerns\MencetakJadwalPreventive;
use App\Models\DiesPreventiveLog;
use App\Models\MasterKaryawan;
use App\Models\MasterPartProses;
use App\Models\PreventiveSchedule;
use App\Models\PreventiveScheduleItem;
use App\Services\JadwalPreventiveTahunan;
use App\Services\KalenderKerjaService;
use App\Services\MaintenanceDiesDashboardService;
use App\Services\PreventiveScheduleService;
use App\View\Components\JadwalTahunan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class ControlStrokeDiesController extends Controller
{
    use MencetakJadwalPreventive;

    public function __construct(private MaintenanceDiesDashboardService $svc) {}

    public function index()
    {
        // Opsi filter (part/customer/proses) dibangun di klien dari data yang dimuat — lihat
        // initFilters() di view. Controller cukup mengirim threshold.
        return view('maintenance.control-stroke-dies', [
            'threshold' => MaintenanceDiesDashboardService::STROKE_THRESHOLD,
        ]);
    }

    /** Halaman terpisah — grid kalender jadwal preventive (edit manual tanggal PLAN). Admin-only. */
    public function scheduleEdit()
    {
        abort_if(! auth()->user()->hasRole('admin'), 403);

        $bulan = now()->timezone('Asia/Jakarta')->startOfMonth();
        $schedule = PreventiveSchedule::where('bulan', $bulan->toDateString())
            ->where('jenis', 'dies')
            ->with('items.partProses.part')
            ->first();

        return view('maintenance.control-stroke-dies-schedule', [
            'jenis' => 'dies',
            'schedule' => $schedule,
            'bulan' => $bulan,
            'bolehEdit' => auth()->user()->hasRole('admin'),
        ]);
    }

    public function createPreventive(MasterPartProses $partProses)
    {
        abort_if(! auth()->user()->hasRole(['admin', 'staff_maintenance']), 403);

        return view('maintenance.control-stroke-dies-preventive', [
            'partProses' => $partProses->load('part'),
            'currentStroke' => $this->svc->currentStrokeFor($partProses),
            'threshold' => MaintenanceDiesDashboardService::STROKE_THRESHOLD,
            'karyawanList' => MasterKaryawan::aktif()->where('departemen', 'Maintenance')->orderBy('nama_karyawan')->get(),
        ]);
    }

    /**
     * Export Excel. Halaman ini menyaring & mengurutkan DI KLIEN (render() di
     * view), jadi tombolnya mengirim state filter itu dan saringan yang sama
     * diterapkan di sini: cocok-persis per kolom, q = substring tanpa huruf besar.
     */
    public function export(Request $request)
    {
        $rows = collect($this->data($request)->getData(true)['rows']);

        foreach ([['status', 'status'], ['part', 'kode_mesin'], ['customer', 'customer'], ['proses', 'nama_proses']] as [$param, $kolom]) {
            if ($request->filled($param)) {
                $rows = $rows->filter(fn ($r) => (string) ($r[$kolom] ?? '') === (string) $request->input($param));
            }
        }
        if ($request->filled('q')) {
            $q = mb_strtolower(trim((string) $request->input('q')));
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower(implode(' ', array_map(fn ($k) => (string) ($r[$k] ?? ''), ['kode_mesin', 'nama_mesin', 'nama_proses']))), $q));
        }
        $rows = match ($request->input('sort', 'pct_desc')) {
            'pct_asc' => $rows->sortBy('pct'),
            'kode_asc' => $rows->sortBy('kode_mesin', SORT_NATURAL | SORT_FLAG_CASE),
            'nama_asc' => $rows->sortBy('nama_mesin', SORT_NATURAL | SORT_FLAG_CASE),
            default => $rows->sortByDesc('pct'),
        };

        $baris = $rows->values()->map(fn ($r) => [$r['kode_mesin'], $r['nama_mesin'], $r['customer'], $r['nama_proses'], $r['current_stroke'], $r['threshold'], $r['pct'], $r['running_time_menit'], $r['status'], $r['last_preventive_date'], $r['last_preventive_pic']])->all();

        return Excel::download(new TabelExport(['Part No', 'Nama Dies', 'Customer', 'Proses', 'Stroke Saat Ini', 'Batas Stroke', '% Stroke', 'Running Time (menit)', 'Status', 'Preventive Terakhir', 'PIC Preventive'], $baris, 'Control Stroke Dies'), 'control-stroke-dies-'.now()->format('Ymd').'.xlsx');
    }

    public function data(Request $request)
    {
        $partId = (int) $request->input('part_id', 0) ?: null;
        $customer = trim((string) $request->input('customer', '')) ?: null;
        $rows = $this->svc->computeCurrentCycle($partId, $customer);

        return response()->json([
            'rows' => $rows,
            'summary' => [
                'total_dies' => count($rows),
                'overdue' => collect($rows)->where('status', 'overdue')->count(),
                'warning' => collect($rows)->where('status', 'warning')->count(),
            ],
        ]);
    }

    public function history(MasterPartProses $partProses)
    {
        return view('maintenance.control-stroke-dies-history', [
            'partProses' => $partProses->load('part'),
            'logs' => $partProses->preventiveLogs()
                ->with(['karyawan:id,nama_karyawan', 'createdBy:id,name'])
                ->orderByDesc('tanggal_preventive')
                ->get(),
            'currentStroke' => $this->svc->currentStrokeFor($partProses),
            'threshold' => MaintenanceDiesDashboardService::STROKE_THRESHOLD,
        ]);
    }

    public function storePreventive(MasterPartProses $partProses, Request $request)
    {
        abort_if(! auth()->user()->hasRole(['admin', 'staff_maintenance']), 403);

        $validated = $request->validate([
            'tanggal_preventive' => 'required|date|before_or_equal:today',
            'id_karyawan' => 'required|exists:master_karyawan,id',
            'catatan' => 'nullable|string|max:1000',
            'checksheet' => 'required|file|mimes:pdf|max:2048',
        ]);

        $currentStroke = $this->svc->currentStrokeFor($partProses);

        $checksheetPath = $request->file('checksheet')->storeAs(
            'checksheet/dies-preventive',
            $partProses->id.'_'.now()->format('YmdHis').'.pdf',
            'local'
        );

        DiesPreventiveLog::create([
            'id_part_proses' => $partProses->id,
            'tanggal_preventive' => $validated['tanggal_preventive'],
            'id_karyawan' => $validated['id_karyawan'],
            'stroke_at_preventive' => $currentStroke,
            'catatan' => $validated['catatan'] ?? null,
            'checksheet_path' => $checksheetPath,
            'created_by' => auth()->id(),
        ]);

        $partNo = $partProses->part?->part_no;

        return redirect()->route('maintenance.control-stroke-dies')->with(
            'success',
            "Preventive {$partNo} — {$partProses->nama_proses} tersimpan. Stroke direset dari "
            .number_format($currentStroke, 0, ',', '.').' ke 0.'
        );
    }

    public function showChecksheet(DiesPreventiveLog $diesPreventiveLog)
    {
        abort_if(! auth()->user()->hasRole(['admin', 'staff_maintenance']), 403);

        if (! $diesPreventiveLog->checksheet_path || ! Storage::disk('local')->exists($diesPreventiveLog->checksheet_path)) {
            abort(404, 'Checksheet tidak ditemukan.');
        }

        return response()->file(Storage::disk('local')->path($diesPreventiveLog->checksheet_path));
    }

    /** Admin-only. */
    /** PDF jadwal setahun, satu customer. Perkiraan untuk perencanaan, bukan jadwal kerja. */
    public function scheduleTahunanPdf(Request $request, JadwalPreventiveTahunan $jadwal)
    {
        abort_if(! auth()->user()->hasRole('admin'), 403);

        $pilihan = $request->validate([
            'customer' => ['required', 'string', Rule::in(JadwalTahunan::customerTersedia())],
            'tahun' => ['required', 'integer', Rule::in(JadwalTahunan::tahunTersedia())],
        ], [
            'customer.*' => 'Pilih customer dari daftar.',
            'tahun.*' => 'Pilih tahun dari daftar.',
        ]);
        $tahun = (int) $pilihan['tahun'];
        $customer = $pilihan['customer'];

        $pdf = Pdf::loadView('maintenance.preventive-schedule-tahunan-pdf', [
            'tahun' => $tahun, 'customer' => $customer, ...$jadwal->susun($tahun, $customer),
        ])->setPaper('a3', 'landscape');
        $this->nomoriHalaman($pdf);

        return $pdf->stream("schedule-dies-{$tahun}-".preg_replace('/[^A-Za-z0-9]+/', '-', $customer).'.pdf');
    }

    public function schedulePdf(Request $request)
    {
        abort_if(! auth()->user()->hasRole('admin'), 403);

        return $this->cetakJadwal($request, 'dies', $this->svc);
    }

    public function scheduleGenerate(PreventiveScheduleService $preventiveSvc)
    {
        abort_if(! auth()->user()->hasRole(['admin', 'staff_maintenance']), 403);

        $schedule = $preventiveSvc->generate('dies', now()->timezone('Asia/Jakarta')->startOfMonth());
        $items = $schedule->items;
        $terjadwal = $items->whereNotNull('tanggal_rencana');

        // Angka nyata, bukan "berhasil" saja — operator langsung melihat apakah
        // semua dies SEGERA PREVENTIVE kebagian tanggal PLAN.
        return redirect()->route('maintenance.control-stroke-dies')->with('success', sprintf(
            'Jadwal preventive dies digenerate ulang: %d dies terjadwal (%d segera preventive), %d backlog.',
            $terjadwal->count(),
            $terjadwal->where('pct_snapshot', '>=', 100)->count(),
            $items->whereNull('tanggal_rencana')->count(),
        ));
    }

    public function updateScheduleItem(PreventiveScheduleItem $item, Request $request, PreventiveScheduleService $preventiveSvc)
    {
        abort_if(! auth()->user()->hasRole('admin'), 403);
        abort_unless(Schema::hasColumn('preventive_schedule_items', 'is_manual_override'), 503, 'Fitur belum tersedia, migrasi belum jalan.');

        $item->loadMissing('schedule');
        abort_if($item->schedule->jenis !== 'dies', 422, 'Item ini bukan jadwal dies.');
        abort_if(! $this->scheduleBulanBerjalan($item->schedule), 422, 'Jadwal bulan ini sudah lewat — cuma jadwal bulan berjalan yang bisa diedit manual.');

        $validated = $request->validate(['tanggal_rencana' => 'required|date']);
        $tanggal = Carbon::parse($validated['tanggal_rencana']);
        $bulanSchedule = Carbon::parse($item->schedule->bulan);

        if (! $tanggal->isSameMonth($bulanSchedule)) {
            return response()->json(['message' => 'Tanggal harus dalam bulan yang sama dengan jadwal ini.'], 422);
        }
        if (! KalenderKerjaService::hariKerja($tanggal)) {
            return response()->json(['message' => 'Tanggal itu hari libur / bukan hari kerja.'], 422);
        }
        if (! in_array($tanggal->isoWeekday(), $preventiveSvc->hariDiizinkan('dies'), true)) {
            return response()->json(['message' => 'Tanggal itu di luar hari yang diizinkan untuk dies (Senin-Jumat).'], 422);
        }

        $mingguKe = $preventiveSvc->mingguKeUntuk('dies', $bulanSchedule, $tanggal);
        if ($mingguKe === null) {
            return response()->json(['message' => 'Gagal menentukan minggu untuk tanggal ini.'], 422);
        }

        $item->update([
            'tanggal_rencana' => $tanggal->toDateString(),
            'minggu_ke' => $mingguKe,
            'backlog_since' => null,
            'is_manual_override' => true,
            'overridden_by' => auth()->id(),
            'overridden_at' => now(),
        ]);

        return response()->json(['message' => 'Tanggal berhasil diubah.', 'tanggal_rencana' => $item->tanggal_rencana->toDateString()]);
    }

    public function resetScheduleItem(PreventiveScheduleItem $item)
    {
        abort_if(! auth()->user()->hasRole('admin'), 403);
        abort_unless(Schema::hasColumn('preventive_schedule_items', 'is_manual_override'), 503, 'Fitur belum tersedia, migrasi belum jalan.');

        $item->loadMissing('schedule');
        abort_if($item->schedule->jenis !== 'dies', 422, 'Item ini bukan jadwal dies.');
        abort_if(! $this->scheduleBulanBerjalan($item->schedule), 422, 'Jadwal bulan ini sudah lewat — cuma jadwal bulan berjalan yang bisa diedit manual.');

        $item->update([
            'is_manual_override' => false,
            'tanggal_rencana' => null,
            'minggu_ke' => null,
            'overridden_by' => null,
            'overridden_at' => null,
            'backlog_since' => now()->timezone('Asia/Jakarta')->toDateString(),
        ]);

        return response()->json(['message' => 'Item direset ke otomatis, masuk backlog sampai regenerate berikutnya.']);
    }

    /**
     * Endpoint edit manual cuma boleh nyentuh jadwal bulan BERJALAN (WIB) — tanpa guard ini,
     * ID item lama (schedule bulan lalu, udah dicetak/diedarkan) bisa diketik langsung ke
     * request PATCH/reset meski UI (grid) cuma pernah nampilin bulan ini (audit keamanan
     * 2026-09-03).
     */
    private function scheduleBulanBerjalan(PreventiveSchedule $schedule): bool
    {
        return Carbon::parse($schedule->bulan)->isSameMonth(now()->timezone('Asia/Jakarta')->startOfMonth());
    }
}
