# Schedule Preventive Dies Tahunan per Customer

Disetujui Danar, 2 Januari 2027.

## Tujuan

Satu PDF A3 per customer yang menunjukkan kapan tiap dies perlu preventive
selama setahun, untuk perencanaan. Acuan kerja harian tetap jadwal bulanan.

## Perilaku

- Kolom: NO, CUST., NAMA PART/DIES, ID DIES, PROSES, STROKE/BULAN, PM SETAHUN,
  PLAN/ACT, lalu 12 bulan × W1–W4. W1 = tanggal 1–7, W2 = 8–14, W3 = 15–21,
  W4 = 22–akhir bulan.
- STROKE/BULAN dibulatkan ke ribuan terdekat (sisa 500 ke atas naik).
- Bulan yang jadwal bulanannya sudah dibuat memakai tanggal PLAN tersimpan.
  Bulan sesudahnya perkiraan: stroke berjalan ditambah laju harian 90 hari
  terakhir, preventive tiap menyentuh 30.000 stroke, lalu hitungan mulai dari 0.
- Dies yang sudah lewat batas tetapi tidak kebagian jadwal bulanan jatuh di W1
  bulan berikutnya.
- ACT dari log preventive. PLAN lewat tanpa ACT di bulan yang sama = terlambat.
- Baris TOTAL menghitung PLAN per minggu, supaya minggu padat terlihat.
- Customer wajib dipilih. Tahun: yang punya jadwal, tahun ini, dan tahun depan.
- PDF bulanan dies ikut mendapat kolom CUST.; semua PDF jadwal mencetak nama
  user di footer.

## Pendekatan

- **Dipilih:** dihitung dari data yang ada, tanpa tabel baru. Bulan yang sudah
  lewat tetap bisa ditelusuri karena jadwal bulanannya tersimpan.
- Ditolak: menyimpan rencana tahunan. Perlu migrasi, dan isinya basi tiap bulan.
- Ditolak: AI menentukan tanggal. Hasilnya tidak bisa dihitung ulang.

## Batas

Riwayat LHP baru rutin sejak Juni 2026, jadi pola musiman belum terbaca. Uji
balik Sep–Nov 2026: laju 90 hari meleset sekitar 48% per dies.

Revisi 2 Januari 2027 (Danar): teks ringkasan dihapus dan legenda cukup Jadwal
Preventive, Realisasi, Terlambat. Perkiraan tidak dibedakan warnanya.
