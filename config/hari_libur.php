<?php

/*
|--------------------------------------------------------------------------
| Hari libur pabrik
|--------------------------------------------------------------------------
|
| Tanggal merah nasional dan cuti bersama, format 'Y-m-d'.
|
| Dipakai untuk DUA hal, dan keduanya bergantung pada daftar ini benar:
|   1. Grafik tren di /overview melewati hari ini — tidak lagi menyisakan
|      kolom kosong di sumbu.
|   2. Jam terjadwal (loading time) untuk Availability = 0 pada hari ini,
|      sehingga Availability-nya null, bukan 0% (lihat OverviewService).
|
| HARI MINGGU TIDAK PERLU DIDAFTARKAN. Minggu diturunkan dari tanggalnya
| sendiri lewat OverviewService::hariKerja(). Konsisten dengan master_shift
| yang hanya punya kolom jam Senin–Kamis, Jumat, dan Sabtu — nol kolom
| Minggu, jadi struktur DB memang sudah menyatakan Minggu bukan hari kerja.
|
| ⚠️ DIISI PER TAHUN, tidak pernah ditebak. Tanggal merah adalah keputusan pemerintah yang
| berubah tiap tahun (Idul Fitri bergerak, cuti bersama diputuskan lewat SKB
| tiga menteri). Menebak tanggalnya berbahaya BUKAN karena grafiknya salah,
| tapi karena tanggal yang salah membuat hari produksi NYATA hilang dari
| grafik dan jam terjadwalnya jadi nol — kerugian data yang senyap.
|
| Isi dari kalender resmi, bukan dari ingatan.
|
| Contoh bentuknya:
|
|     '2026-01-01',   // Tahun Baru
|     '2026-03-19',   // Nyepi
|     '2026-12-25',   // Natal
|
| Hari yang TETAP ADA LHP produksinya akan tetap muncul di grafik walau
| terdaftar di sini — lembur di hari libur itu nyata, dan menyembunyikan hari
| yang punya data lebih buruk daripada menampilkan hari libur. Lihat
| OverviewService::tren().
|
*/

return [
    /* 2027: libur nasional, SKB 3 Menteri 15 September 2026.
     * https://setneg.go.id/baca/index/inilah_skb_3_menteri_libur_nasional_dan_cuti_bersama_2027
     * Empat libur yang jatuh di hari Minggu sengaja tidak ditulis. */
    '2027-01-01',   // Tahun Baru
    '2027-01-05',   // Isra Mikraj
    '2027-02-06',   // Imlek
    '2027-03-08',   // Nyepi
    '2027-03-10',   // Idulfitri
    '2027-03-11',   // Idulfitri
    '2027-03-26',   // Wafat Yesus Kristus
    '2027-05-01',   // Hari Buruh
    '2027-05-06',   // Kenaikan Yesus Kristus
    '2027-05-17',   // Iduladha
    '2027-05-20',   // Waisak
    '2027-06-01',   // Hari Lahir Pancasila
    '2027-08-17',   // Kemerdekaan
    '2027-12-25',   // Natal

    /* Cuti bersama 2027: aktifkan hanya yang benar-benar diliburkan pabrik.
     * '2027-02-05',   // Imlek
     * '2027-03-09',   // Idulfitri
     * '2027-03-12',   // Idulfitri
     * '2027-03-15',   // Idulfitri
     * '2027-03-25',   // Wafat Yesus Kristus
     * '2027-05-18',   // Iduladha
     * '2027-05-19',   // Waisak
     * '2027-12-24',   // Natal
     */
];
