<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    /* Kop di-position:fixed supaya berulang di tiap halaman, di dalam margin atas. */
    @page { margin: 62px 15px 28px; }
    body { font-family: Arial, sans-serif; font-size: 9px; color: #111; }
    .header { position: fixed; top: -50px; left: 0; right: 0; display: table; width: 100%; }
    .header .logo { display: table-cell; width: 230px; vertical-align: top; }
    .header .logo img { width: 210px; }
    .header .judul { display: table-cell; text-align: center; vertical-align: middle; font-size: 15px; font-weight: bold; }
    .header .doc-no { display: table-cell; width: 230px; text-align: right; vertical-align: top; }
    .header .doc-no span { border: 1px solid #000; padding: 3px 8px; font-size: 9px; font-weight: bold; }

    table.info { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 8.5px; }
    table.info td { padding: 0; vertical-align: middle; }
    table.info .legenda { text-align: right; padding-right: 6px; }
    .kotak { display: inline-block; width: 11px; height: 9px; line-height: 9px; border: 1px solid #333; text-align: center; font-weight: bold; margin: 0 2px 0 9px; }
    .plan-warna { background: #facc15; }
    .act-warna { background: #86efac; }
    .telat-warna { background: #fb923c; }
    .libur-warna { background: #fca5a5; }

    /* Dikunci ke kelas sendiri: tabel antrean boleh pecah antarhalaman, barisnya tidak. */
    .antrean { margin-top: 16px; }
    .antrean table { width: 100%; border-collapse: collapse; margin-top: 5px; }
    .antrean th, .antrean td { border: 1px solid #333; padding: 2px 4px; text-align: center; }
    .antrean th { background: #e5e7eb; }
    .antrean td.kiri { text-align: left; }
    .antrean tr { page-break-inside: avoid; }

    table.sched { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.sched th, table.sched td { border: 1px solid #333; padding: 2px 3px; text-align: center; overflow: hidden; }
    table.sched th.bulan-head { background: #bfdbfe; }
    table.sched td.hari-libur, table.sched th.hari-libur { background: #fca5a5; }
    table.sched td.plan-cell { background: #facc15; }
    table.sched td.act-cell { background: #86efac; }
    table.sched td.telat-cell { background: #fb923c; font-weight: bold; padding: 0; }
    /* PLAN & ACT satu pasang ber-rowspan: terpotong di batas halaman membuat
       seluruh kolom baris ACT bergeser. */
    table.sched tr.baris-act { page-break-before: avoid; }
    table.sched td.nama-col { text-align: left; }
    table.sched .col-no { width: 3%; }
    table.sched .col-cust { width: 4%; }
    table.sched .col-nama { width: 13%; }
    table.sched .col-id { width: 6%; }
    table.sched .col-std { width: 6%; }
    table.sched .col-act { width: 6%; }
    table.sched .col-sched { width: 5%; }
    table.sched .col-proses { width: 10%; }

    .ketentuan { page-break-inside: avoid; margin-top: 18px; font-size: 9px; line-height: 1.5; }
    .ketentuan ol { margin: 8px 0 0 16px; padding: 0; }
    .ketentuan li { margin-bottom: 7px; }

    .footer-sign { page-break-inside: avoid; margin-top: 24px; font-size: 9px; }
    .footer-sign .tempat-tgl { margin-bottom: 10px; }
    table.sign { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.sign th, table.sign td { border: 0; padding: 3px 6px; text-align: center; overflow: hidden; }
    table.sign thead th { font-weight: normal; padding-bottom: 8px; }
    /* Garis tanda tangan: border-bottom di sel KOSONG ini, bukan teks "(...)" —
       operator butuh GARIS buat pena, bukan tebak-tebak lebar spasi kosong pas
       dicetak fisik. Tinggi 40px ngasih ruang cukup buat tanda tangan asli. */
    table.sign .sign-line td { vertical-align: bottom; }
    table.sign .sign-line td > div { border-bottom: 1px solid #333; height: 34px; }
    table.sign .sign-name td { padding-top: 4px; }

    .printed-at { position: fixed; bottom: -14px; left: 0; font-size: 7px; color: #666; }
</style>
</head>
<body>

@if (! $schedule)
    <p>Belum ada jadwal untuk {{ $bulan->locale('id')->translatedFormat('F Y') }}. Klik "Generate Ulang" di halaman Control Stroke untuk membuat jadwal bulan berjalan.</p>
@else

@php
    ['baris' => $baris, 'backlog' => $backlog, 'ringkasan' => $ringkasan] =
        app(\App\Services\JadwalPreventiveCetak::class)->susun($schedule, $jenis, $bulan, $svc);
@endphp

<div class="header">
    <div class="logo"><img src="{{ public_path('img/kmi-lockup.png') }}"></div>
    <div class="judul">SCHEDULE PREVENTIVE MAINTENANCE {{ mb_strtoupper($jenis) }}</div>
    <div class="doc-no"><span>Nomor Dokumen: {{ $schedule->nomor_dokumen }}</span></div>
</div>

<table class="info">
    <tr>
        <td>
            Terjadwal: <strong>{{ $ringkasan['terjadwal'] }}</strong> &nbsp;|&nbsp;
            Selesai: <strong>{{ $ringkasan['selesai'] }}</strong> &nbsp;|&nbsp;
            Terlambat: <strong>{{ $ringkasan['terlambat'] }}</strong> &nbsp;|&nbsp;
            Belum jatuh tempo: <strong>{{ $ringkasan['menunggu'] }}</strong> &nbsp;|&nbsp;
            Belum kebagian jadwal: <strong>{{ $ringkasan['backlog'] }}</strong>
        </td>
        <td class="legenda">
            <span class="kotak plan-warna"></span>Rencana (PLAN)
            <span class="kotak act-warna"></span>Realisasi (ACT)
            <span class="kotak telat-warna">!</span>Terlambat
            <span class="kotak libur-warna"></span>Libur
        </td>
    </tr>
</table>

@php
    $jumlahHari = $bulan->daysInMonth;
    $namaBulan = mb_strtoupper($bulan->locale('id')->translatedFormat('F Y'));
    $labelKode = $jenis === 'mesin' ? 'ID MESIN' : 'ID DIES';
    $labelNama = $jenis === 'mesin' ? 'NAMA MESIN' : 'NAMA PART/DIES';
    // Satu part_no dies bisa punya BEBERAPA baris (proses beda) dengan Nama/ID Dies
    // yang sama persis — tanpa kolom PROSES, PIC MTC Dies nebak sendiri proses mana
    // yang dimaksud. Mesin nol masalah ini (1 mesin = 1 baris), jadi kolom ini
    // KHUSUS dies.
    $lebarLabel = $jenis === 'dies' ? 53 : 39;
    // Kolom label total $lebarLabel% lebar tabel (lihat .col-* di style), sisanya
    // dibagi RATA ke tiap kolom tanggal — supaya "9" dan "16" sama lebar, bukan
    // angka 1-digit dikempesin.
    $lebarHari = round((100 - $lebarLabel) / $jumlahHari, 3);
    // tanggal => libur?, dihitung sekali untuk seluruh baris.
    $hari = [];
    for ($d = 1; $d <= $jumlahHari; $d++) {
        $tgl = $bulan->copy()->day($d);
        $hari[$tgl->toDateString()] = ! \App\Services\KalenderKerjaService::hariKerja($tgl);
    }
@endphp

<table class="sched">
    <thead>
        <tr>
            <th rowspan="2" class="col-no">NO</th>
            @if ($jenis === 'dies')
                <th rowspan="2" class="col-cust">CUST.</th>
            @endif
            <th rowspan="2" class="col-nama">{{ $labelNama }}</th>
            <th rowspan="2" class="col-id">{{ $labelKode }}</th>
            @if ($jenis === 'dies')
                <th rowspan="2" class="col-proses">PROSES</th>
            @endif
            <th rowspan="2" class="col-std">STANDARD<br>STROKE</th>
            <th rowspan="2" class="col-act">ACTUAL<br>STROKE</th>
            <th rowspan="2" class="col-sched">MASTER<br>SCHED</th>
            <th colspan="{{ $jumlahHari }}" class="bulan-head">{{ $namaBulan }}</th>
        </tr>
        <tr>
            @foreach ($hari as $tgl => $libur)
                <th style="width:{{ $lebarHari }}%" class="{{ $libur ? 'hari-libur' : '' }}">{{ (int) substr($tgl, 8) }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($baris as $i => $r)
            <tr>
                <td rowspan="2" class="col-no">{{ $i + 1 }}</td>
                @if ($jenis === 'dies')
                    <td rowspan="2" class="col-cust">{{ $r['customer'] }}</td>
                @endif
                <td rowspan="2" class="col-nama nama-col">{{ $r['nama'] }}</td>
                <td rowspan="2" class="col-id">{{ $r['kode'] }}</td>
                @if ($jenis === 'dies')
                    <td rowspan="2" class="col-proses">{{ $r['proses'] }}</td>
                @endif
                <td rowspan="2" class="col-std">{{ number_format($r['threshold'], 0, ',', '.') }}<br>STROKE</td>
                <td rowspan="2" class="col-act">{{ number_format($r['stroke'], 0, ',', '.') }}</td>
                <td class="col-sched">PLAN</td>
                @foreach ($hari as $tgl => $libur)
                    @if ($r['plan'] === $tgl && $r['status'] === 'terlambat')
                        <td class="telat-cell">!</td>
                    @else
                        <td class="{{ $r['plan'] === $tgl ? 'plan-cell' : ($libur ? 'hari-libur' : '') }}"></td>
                    @endif
                @endforeach
            </tr>
            <tr class="baris-act">
                <td class="col-sched">ACT</td>
                @foreach ($hari as $tgl => $libur)
                    <td class="{{ $r['act'] === $tgl ? 'act-cell' : ($libur ? 'hari-libur' : '') }}"></td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>

@if ($backlog)
<div class="antrean">
    <strong>BELUM KEBAGIAN JADWAL ({{ count($backlog) }})</strong>: sudah mendekati batas stroke, tetapi slot bulan ini penuh.
    <table>
        <thead>
            <tr>
                <th>NO</th>
                @if ($jenis === 'dies')<th>CUST.</th>@endif
                <th>{{ $labelNama }}</th>
                <th>{{ $labelKode }}</th>
                @if ($jenis === 'dies')<th>PROSES</th>@endif
                <th>STANDARD STROKE</th>
                <th>ACTUAL STROKE</th>
                <th>MENUNGGU SEJAK</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($backlog as $i => $r)
            <tr>
                <td>{{ $i + 1 }}</td>
                @if ($jenis === 'dies')<td>{{ $r['customer'] }}</td>@endif
                <td class="kiri">{{ $r['nama'] }}</td>
                <td>{{ $r['kode'] }}</td>
                @if ($jenis === 'dies')<td>{{ $r['proses'] }}</td>@endif
                <td>{{ number_format($r['threshold'], 0, ',', '.') }}</td>
                <td>{{ number_format($r['stroke'], 0, ',', '.') }}</td>
                <td>{{ $r['backlog_since']?->format('d/m/Y') ?? '-' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

<div class="ketentuan">
    <strong><em>KETENTUAN PREVENTIVE MAINTENANCE*</em></strong>
    <ol>
        <li>Selama Preventive Maintenance (PM) berlangsung, status {{ $jenis === 'mesin' ? 'mesin' : 'dies' }} adalah&nbsp;<strong><em>NON-OPERASIONAL</em></strong>.</li>
        <li>{{ ucfirst($jenis === 'mesin' ? 'Mesin' : 'Dies') }} tidak diperkenankan digunakan untuk aktivitas produksi dalam bentuk apa pun.</li>
        <li>Departemen Maintenance memiliki kewenangan penuh atas {{ $jenis === 'mesin' ? 'mesin' : 'dies' }} selama preventive berlangsung.</li>
        <li>Departemen Produksi, PPIC, Quality, dan departemen terkait lainnya wajib menghentikan seluruh aktivitas yang melibatkan {{ $jenis === 'mesin' ? 'mesin' : 'dies' }} tersebut.</li>
        <li>{{ ucfirst($jenis === 'mesin' ? 'Mesin' : 'Dies') }} harus dalam kondisi aman (lock-out/tag-out).</li>
        <li>{{ ucfirst($jenis === 'mesin' ? 'Mesin' : 'Dies') }} hanya boleh dioperasikan kembali setelah:
            <br>- Preventive dinyatakan selesai oleh Maintenance.
            <br>- Dilakukan pengecekan akhir (final check).
        </li>
    </ol>
</div>

@php
    // Dibuat = departemen yang MENGERJAKAN preventive ini (mesin→MTC Mesin,
    // dies→MTC Dies). Mengetahui numpang departemen SEBELAHNYA yang bukan
    // pengerja — mesin numpang MTC Dies, dies numpang MTC Mesin — supaya
    // nol departemen dobel-muncul di dua kolom sekaligus.
    $mtcDibuat = $jenis === 'mesin' ? 'MTC Mesin' : 'MTC Dies';
    $mtcMengetahui = $jenis === 'mesin' ? 'MTC Dies' : 'MTC Mesin';
    $tandaTangan = [$mtcDibuat, 'Produksi', 'PPIC', 'Quality', $mtcMengetahui, 'Engineering', 'Spv. Produksi', 'Spv. Engineering', 'Direktur'];
@endphp
<div class="footer-sign">
    <div class="tempat-tgl">Bekasi, {{ now()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }}</div>
    <table class="sign">
        <thead>
            <tr>
                <th>Dibuat</th>
                <th colspan="5">Mengetahui</th>
                <th colspan="2">Diperiksa</th>
                <th>Disetujui</th>
            </tr>
        </thead>
        <tbody>
            <tr class="sign-line">
                @for ($k = 0; $k < count($tandaTangan); $k++)
                    <td><div></div></td>
                @endfor
            </tr>
            <tr class="sign-name">
                @foreach ($tandaTangan as $peran)
                    <td>{{ $peran }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>
</div>

@endif

@include('maintenance.partials.jadwal-dicetak')

</body>
</html>
