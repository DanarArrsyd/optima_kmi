# Upgrade PDF Schedule Preventive (Mesin & Dies)

Disetujui Danar, 1 Januari 2027.

## Tujuan

PDF yang dicetak bisa menjawab: apa yang di-preventive hari ini, apa yang
terlambat, dan apa yang belum kebagian jadwal. Jadwal lama bisa dicetak ulang.

## Yang berubah

1. Tiap halaman memuat logo, judul dengan MESIN atau DIES, nomor dokumen, dan
   "Halaman X dari Y".
2. Baris diurutkan menurut tanggal PLAN, lalu persentase stroke tertinggi.
3. Ringkasan dan legenda warna di atas tabel: terjadwal, selesai, terlambat,
   belum jatuh tempo, belum kebagian jadwal.
4. Terlambat = tanggal PLAN sudah lewat (WIB) tanpa ACT di bulan itu. Selnya
   bertanda "!" supaya terbaca di cetakan hitam putih.
5. Daftar "belum kebagian jadwal" setelah tabel utama. Yang sudah
   di-preventive bulan itu tidak ikut.
6. `?bulan=YYYY-MM` memilih bulan. Bulan lalu memakai stroke saat jadwal dibuat,
   karena stroke berjalan sudah milik siklus berikutnya.

## Yang tidak berubah

Algoritma pembagian jadwal, kapasitas, format PLAN/ACT, ketentuan, kolom tanda
tangan, hak akses (admin), dan skema database.

## Pendekatan

- **Dipilih:** tetap satu template Blade + dompdf, data disusun di
  `JadwalPreventiveCetak`. Perubahan paling kecil dan dipakai dua jenis.
- Ditolak: mencetak grid HTML lewat browser. Header per halaman dan nomor
  halaman bergantung pada browser masing-masing.

## Terpisah

Daftar libur 2027 (`config/hari_libur.php`) di PR sendiri, menunggu dicocokkan
dengan kalender pabrik, karena ikut mengubah Availability.
