# Sertifikat "Piagam Penghargaan" Kwarran Kepenuhan

## Tujuan
Mengganti template sertifikat lama (desain FigCraft: keterangan, dua tanda
tangan, QR, nomor seri) dengan desain Canva dari panitia. Yang berubah per orang
hanya **nama** dan **sebagai**. Teks lain (nomor 002/0803/lT-II/2026, keterangan
lomba, tanda tangan, stempel, logo) sudah tercetak di gambar dan sama untuk semua.

## Keputusan pengguna
- Latar: teks contoh ("Richard Sanchez", "Peserta") dihapus dari gambar yang diupload.
- Sebagai: peserta → "Peserta", pembina → "Pembina Pendamping" (`MemberRole::label()`).
- Nomor sertifikat sama untuk semua orang. QR dan nomor seri tidak dicetak.

## Cara yang dipertimbangkan
1. **Migrasi data + template bawaan diperbarui (dipilih)**: berjalan otomatis
   saat deploy (`migrate --force`), tanpa SSH atau klik di admin.
2. Perintah artisan seperti `app:latar-idcard-pramuka`: harus dijalankan manual.
3. Upload manual lewat editor template: template bawaan tetap memakai desain lama.

## Yang dibuat
- `resources/templates/sertifikat.png`: gambar upload (2000 × 1414 px) dengan
  bagian dalam kedua pita ditutup warna pita `#DDB77B`.
- Font **Raleway** 400/500 (OFL), sama dengan teks di desain. Font key baru
  `raleway` tersedia di PDF, editor, dan validasi.
- Placeholder baru `{sebagai}`.
- `DefaultTemplates::certificateFields()`: dua field Raleway 500, warna `#6A0F18`:
  Nama 50 pt (x 69,7 · y 70 · w 158 · h 21,5 mm), Sebagai 38 pt
  (x 107,5 · y 108,2 · w 83 · h 21,5 mm). Posisi diukur dari render PDF sampai
  sama dengan contoh (selisih ≤ 1 px pada 2000 px).
- `TextFit`: batas pengecilan turun dari 60% ke 40%, agar "Pembina Pendamping" dan
  nama sampai ±38 huruf tetap satu baris. `TextFit::offset()` menggeser teks yang
  diperkecil supaya tetap di tengah baris ukuran aslinya. Konstanta per font diukur
  dari dompdf, yang menaruh baseline lebih rendah daripada browser.
- Migrasi `2026_12_09_000001_replace_certificate_template`: memanggil
  `DefaultTemplates::replaceCertificates()`, yang menghapus semua template
  sertifikat lama beserta latarnya lalu memasang template baru (aktif, untuk
  peserta & pembina). Kalau belum ada template sertifikat, migrasi tidak melakukan apa-apa.

## Setelah deploy
Sertifikat yang sudah pernah dibuat masih memakai desain lama. Admin perlu
**Generate ulang Sertifikat**: nomor seri yang sama dipakai lagi, jadi file lama tertimpa.

## Catatan
Pratinjau di editor dan PDF dompdf memang tidak menaruh teks di tinggi yang
persis sama, karena baseline dompdf lebih rendah untuk semua font. Ini sudah
terjadi sebelum perubahan ini. Hasil PDF adalah acuannya.
