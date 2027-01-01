<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    /* Kop di-position:fixed supaya berulang di tiap halaman, di dalam margin atas. */
    @page { margin: 66px 20px 32px; }
    body { font-family: Arial, sans-serif; font-size: 9px; color: #111; }
    .header { position: fixed; top: -50px; left: 0; right: 0; display: table; width: 100%; }
    .header .logo, .header .kanan { display: table-cell; width: 260px; vertical-align: middle; }
    .header .logo img { width: 210px; }
    .header .kanan { text-align: right; font-size: 11px; font-weight: bold; }
    .header .judul { display: table-cell; text-align: center; vertical-align: middle; font-size: 18px; font-weight: bold; }

    table.info { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    table.info td { padding: 0; vertical-align: top; line-height: 1.5; }
    table.info .legenda { text-align: right; white-space: nowrap; padding-right: 6px; }
    .kotak { display: inline-block; width: 12px; height: 10px; line-height: 10px; border: 1px solid #333; text-align: center; font-weight: bold; margin: 0 2px 0 10px; }

    table.sched { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.sched th, table.sched td { border: 1px solid #555; padding: 2px 3px; text-align: center; overflow: hidden; }
    table.sched th { background: #f3f4f6; }
    table.sched th.bulan { background: #bfdbfe; }
    table.sched th.minggu { font-size: 7px; padding: 2px 0; }
    table.sched .akhir-bulan { border-right: 2px solid #111; }
    table.sched td.kiri { text-align: left; }
    table.sched td.kanan { text-align: right; }
    table.sched tr.total td { background: #f3f4f6; font-weight: bold; padding: 3px 0; }
    /* PLAN & ACT satu pasang ber-rowspan: terpotong di batas halaman membuat
       seluruh kolom baris ACT bergeser. */
    table.sched tr.baris-act, table.sched tr.total { page-break-before: avoid; }

    /* !important: mengalahkan latar sel bawaan tabel di atas. */
    .rencana { background: #facc15 !important; }
    .perkiraan { background: #fef08a !important; }
    .terlambat { background: #fb923c !important; font-weight: bold; }
    .act { background: #86efac !important; }

    .printed-at { position: fixed; bottom: -18px; left: 0; font-size: 7px; color: #666; }
</style>
</head>
<body>
@php
    $jumlahPlan = array_sum($total);
    $minggu = [];
    for ($b = 1; $b <= 12; $b++) {
        for ($w = 1; $w <= 4; $w++) {
            $minggu["{$b}-{$w}"] = $w === 4 ? 'akhir-bulan' : '';
        }
    }
@endphp

<div class="header">
    <div class="logo"><img src="{{ public_path('img/kmi-lockup.png') }}"></div>
    <div class="judul">SCHEDULE PREVENTIVE MAINTENANCE DIES TAHUN {{ $tahun }}</div>
    <div class="kanan">CUSTOMER: {{ $customer }}</div>
</div>

<table class="info">
    <tr>
        <td>
            Dies terjadwal: <strong>{{ count($baris) }}</strong> &nbsp;|&nbsp;
            Total preventive: <strong>{{ $jumlahPlan }}</strong> &nbsp;|&nbsp;
            Tidak perlu preventive tahun ini: <strong>{{ $tanpa_pm }}</strong><br>
            Perkiraan dihitung dari laju stroke {{ \App\Services\JadwalPreventiveTahunan::HARI_LAJU }} hari terakhir dengan batas {{ number_format(\App\Services\MaintenanceDiesDashboardService::STROKE_THRESHOLD, 0, ',', '.') }} stroke, dan dapat berubah mengikuti produksi.
        </td>
        <td class="legenda">
            <span class="kotak rencana"></span>Jadwal bulanan
            <span class="kotak perkiraan"></span>Perkiraan
            <span class="kotak act"></span>Realisasi (ACT)
            <span class="kotak terlambat">!</span>Terlambat<br>
            W1 = tanggal 1&ndash;7, W2 = 8&ndash;14, W3 = 15&ndash;21, W4 = 22&ndash;akhir bulan
        </td>
    </tr>
</table>

@if (! $baris)
    <p>Tidak ada dies {{ $customer }} yang perlu preventive di tahun {{ $tahun }}.</p>
@else
<table class="sched">
    <thead>
        <tr>
            <th rowspan="2" style="width:2%">NO</th>
            <th rowspan="2" style="width:3.5%">CUST.</th>
            <th rowspan="2" style="width:12.5%">NAMA PART/DIES</th>
            <th rowspan="2" style="width:8%">ID DIES</th>
            <th rowspan="2" style="width:8%">PROSES</th>
            <th rowspan="2" style="width:4.2%">STROKE<br>/BULAN</th>
            <th rowspan="2" style="width:4.3%">PM<br>SETAHUN</th>
            <th rowspan="2" style="width:3.1%">SCHED</th>
            @for ($b = 1; $b <= 12; $b++)
                <th colspan="4" class="bulan akhir-bulan">{{ mb_strtoupper(\Illuminate\Support\Carbon::create($tahun, $b, 1)->locale('id')->translatedFormat('F')) }}</th>
            @endfor
        </tr>
        <tr>
            @foreach ($minggu as $k => $kelas)
                <th class="minggu {{ $kelas }}" style="width:1.133%">W{{ substr($k, -1) }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($baris as $i => $r)
            <tr>
                <td rowspan="2">{{ $i + 1 }}</td>
                <td rowspan="2">{{ $r['customer'] }}</td>
                <td rowspan="2" class="kiri">{{ $r['nama'] }}</td>
                <td rowspan="2">{{ $r['kode'] }}</td>
                <td rowspan="2">{{ $r['proses'] }}</td>
                <td rowspan="2" class="kanan">{{ $r['stroke_bulan'] ? number_format($r['stroke_bulan'], 0, ',', '.') : '< 500' }}</td>
                <td rowspan="2">{{ count($r['plan']) }}x</td>
                <td>PLAN</td>
                @foreach ($minggu as $k => $kelas)
                    <td class="{{ $kelas }} {{ $r['plan'][$k] ?? '' }}">{{ ($r['plan'][$k] ?? '') === 'terlambat' ? '!' : '' }}</td>
                @endforeach
            </tr>
            <tr class="baris-act">
                <td>ACT</td>
                @foreach ($minggu as $k => $kelas)
                    <td class="{{ $kelas }} {{ in_array($k, $r['act'], true) ? 'act' : '' }}"></td>
                @endforeach
            </tr>
        @endforeach
        <tr class="total">
            <td colspan="8">TOTAL PLAN PER MINGGU</td>
            @foreach ($minggu as $k => $kelas)
                <td class="{{ $kelas }}">{{ $total[$k] ?? '' }}</td>
            @endforeach
        </tr>
    </tbody>
</table>
@endif

@include('maintenance.partials.jadwal-dicetak')
</body>
</html>
