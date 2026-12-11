# Rancangan: ID Card Panitia Perkemahan

Tanggal: 11 Desember 2026 · Status: menunggu persetujuan

## Maksud dan alasan

Panitia Perkemahan LT 2 Kwarran Kepenuhan butuh **tanda pengenal** selama
acara. Saat ini ID Card hanya bisa dibuat untuk anggota gudep (peserta dan
pembina pendamping) lewat alur pendaftaran gudep. Panitia bukan anggota gudep,
jadi admin perlu cara sendiri untuk memasukkan data panitia dan mencetak
kartunya.

Kartu panitia memakai **desain ID Card yang sama** (80 × 124 mm, tata letak
sama) tetapi **berlatar merah** supaya mudah dibedakan dari kartu peserta.
Panitia yang tidak punya foto tetap mendapat kartu yang layak dengan **gambar
vektor pembina pramuka** laki-laki atau perempuan sesuai jenis kelaminnya.

## Tujuan

1. Admin bisa **mengimpor data panitia dari Excel** dengan kolom Nama, Jabatan,
   dan Jenis Kelamin.
2. Admin bisa **menambah, mengubah, menghapus** panitia satu per satu dan
   **mengunggah foto** per panitia.
3. Admin bisa **mencetak ID Card panitia** sebagai PDF: satu kartu per halaman
   atau lembar A4 berisi 4 kartu berjarak potong (sama seperti kartu peserta).
4. Kartu panitia punya **nomor seri dan QR** yang membuka halaman verifikasi
   publik yang menyatakan orang itu panitia resmi.
5. Panitia tanpa foto otomatis memakai **vektor pembina putra/putri** sesuai
   jenis kelamin.

## Bukan tujuan

- Panitia **bukan pengguna sistem**: tidak login, tidak punya akun.
- Tidak ada **sertifikat** untuk panitia dalam pekerjaan ini.
- Tidak ada **impor foto massal** (ZIP); foto diunggah satu per satu.
- Tidak mengubah alur gudep, kartu peserta, atau kartu pembina pendamping.

## Anti-tujuan (gagal walau "jalan")

- Data panitia **muncul di statistik, ekspor, atau daftar gudep**, atau
  mengubah angka pendaftaran gudep.
- Nomor seri panitia **bentrok** atau tertukar dengan nomor seri peserta.
- Kartu panitia **sulit dibedakan** dari kartu peserta saat dilihat sekilas.
- Halaman verifikasi QR panitia **membocorkan data** selain nama, jabatan,
  dan status keabsahan.

## Batasan

- Laravel 13 + Inertia React, PDF lewat dompdf (`TemplateRenderer`,
  `resources/views/pdf/template.blade.php`). Pakai mesin yang sama.
- Hosting bersama Hostinger: tidak ada Node.js di server; aset frontend
  di-build di GitHub Actions. Beban server tinggi, jadi render PDF besar harus
  hati-hati dengan batas waktu.
- PHP punya GD dan Imagick (Imagick bisa membaca SVG). dompdf tidak andal
  merender SVG, jadi gambar yang masuk PDF harus PNG/JPEG.
- Ukuran kartu 80 × 124 mm (`config('camp.id_card_mm')`), lembar A4 2 × 2
  dengan jarak 6 mm (`TemplateRenderer::SHEET_GAP_MM`).
- Antarmuka berbahasa Indonesia, mengikuti gaya halaman admin yang ada.

## Pendekatan yang dipertimbangkan

1. **Data panitia terpisah (dipilih).** Tabel dan halaman admin sendiri;
   memakai ulang mesin PDF, tata letak kartu, editor template, nomor seri, dan
   QR. Data tidak tercampur dengan gudep. Pekerjaan paling banyak.
2. **Panitia sebagai "gudep palsu".** Cepat, tetapi "gudep" itu ikut muncul di
   dashboard, ekspor, verifikasi, kuota regu, dan wajib dokumen. Ditolak.
3. **Cetak langsung dari Excel tanpa disimpan.** Tidak ada tempat unggah foto
   dan QR tidak bisa memverifikasi apa pun. Ditolak.

Pengguna memilih pendekatan 1.

## Yang sudah diputuskan pengguna

- Penerima: **panitia perkemahan**; kartu dipakai sebagai **tanda pengenal**.
- Excel berisi **Nama, Jabatan, Jenis Kelamin**.
- Desain sama dengan ID Card yang ada, **versi merah**.
- Tanpa foto: **vektor pembina pramuka** laki-laki / perempuan.
- "Pembina" dan "Panitia" adalah isi kolom **Jabatan**, satu jenis kartu merah
  untuk semua (usulan yang disetujui).
- Ada **nomor seri dan QR verifikasi** (usulan yang disetujui).
- Foto **diunggah admin satu per satu** (usulan yang disetujui).
- Cetak **satuan atau lembar A4** seperti kartu peserta (usulan yang
  disetujui).

## Rancangan

### Data

Tabel baru `committee_members` (model `CommitteeMember`):

| Kolom | Isi |
|---|---|
| `name` | nama lengkap, wajib, maks. 120 |
| `position` | jabatan, wajib, maks. 60 (mis. "Ketua Panitia", "Seksi Acara", "Pembina") |
| `gender` | `Gender` enum yang sudah ada (laki-laki / perempuan), wajib |
| `photo_path` | path foto di disk privat, opsional |
| `serial_number` | nomor seri unik, diberikan saat panitia dibuat |
| `sequence` | urutan nomor seri |
| timestamps | |

Nomor seri: `LT2-2026-PNT-0001`, memakai penghitung `serial_counters`
dengan tipe `panitia` dan pola penguncian yang sama seperti
`SerialNumberService`. Nomor tetap walau data diubah. Menghapus panitia tidak
memakai ulang nomornya.

Kartu dirender langsung saat dicetak dari template aktif (tidak disimpan
sebagai berkas per orang), karena tidak ada alur unduh per anggota atau ZIP
untuk panitia.

### Template kartu

- Tambah `TemplateTarget::Panitia` ("Panitia"). Template ID Card dengan
  sasaran ini dipakai untuk kartu panitia; editor template yang ada dipakai
  untuk mengaturnya.
- Template bawaan **"ID Card Panitia 2026"**: field sama dengan ID Card
  peserta (posisi 80 × 124 mm di `DefaultTemplates::idCardFields`), dengan:
  - pita peran berisi `{jabatan}`;
  - baris nama gudep diganti teks tetap "Panitia Perkemahan";
  - baris asal sekolah diganti "Kwarran Kepenuhan".
- Latar baru `resources/templates/idcard-panitia.png`: versi merah dari
  `idcard-pramuka.png` (1320 × 2040 px). Bagian marun gelap (atas dan bawah
  kartu) menjadi merah yang jelas berbeda dari marun peserta; area krem
  tengah, logo, dan aksen emas tetap.
- Pemasangan: migrasi data yang membuat template panitia bila belum ada
  (pola seperti `replace_certificate_template`), plus masuk ke
  `DefaultTemplates::definitions()` untuk instalasi baru.
- Placeholder untuk panitia di `RenderSubject::fromCommittee()`:
  `{nama}`, `{jabatan}`, `{peran}` (= jabatan), `{sebagai}` (= jabatan),
  `{gudep}` = "Panitia Perkemahan", `{sekolah}` = "Kwarran Kepenuhan",
  `{alamat}` = "", `{nomor_seri}`, `{tahun}`. Placeholder gudep lain kosong.

### Foto dan vektor

- Foto diunggah per panitia: JPG/PNG maks. 2 MB, sama dengan aturan pas foto
  (`camp.photo_mimes`, `camp.max_photo_kb`), memakai komponen
  `PhotoUpload` (yang sudah mengecilkan foto galeri di browser).
- Tanpa foto: kotak foto diisi gambar vektor sesuai `gender`:
  - `resources/templates/vektor-pembina-putra.svg` dan
    `vektor-pembina-putri.svg` sebagai sumber, plus PNG hasil konversi yang
    dipakai di PDF (dompdf). Gambar dalam rasio kotak foto (32 × 39,87 mm),
    berlatar polos yang serasi dengan kartu.
  - Gaya: ilustrasi datar (flat) pembina pramuka berseragam cokelat Pramuka
    dengan setangan leher merah-putih, setengah badan, menghadap depan.
    Putra memakai baret/peci; putri berjilbab cokelat.

### Halaman admin "Panitia"

Menu baru di sidebar admin, di dekat ID Card:

- **Daftar panitia**: nama, jabatan, jenis kelamin, status foto (ada / vektor),
  nomor seri. Cari nama. Aksi per baris: ubah, unggah/ganti foto, hapus,
  cetak kartu.
- **Tambah / ubah panitia**: form nama, jabatan, jenis kelamin, foto.
- **Impor Excel**: unggah .xlsx/.csv; tombol unduh template Excel (pola
  `MemberImportController::template`, sheet "Panitia" + sheet petunjuk).
  - Kolom dikenali dari judulnya, urutan bebas (pola `ImportPeserta`):
    Nama (`nama`, `namalengkap`), Jabatan (`jabatan`, `posisi`, `seksi`),
    Jenis Kelamin (`jeniskelamin`, `jk`, `lp`, `gender`).
  - Jenis kelamin menerima: Laki-laki/L/Putra/Pria dan Perempuan/P/Putri/Wanita.
  - Baris valid ditambahkan; baris tidak valid atau ganda (nama + jabatan sama
    dengan yang sudah ada) dilewati dan dilaporkan beserta alasannya.
  - Batas baris per impor seperti `ImportPeserta::MAX_ROWS`.
- **Cetak**: semua panitia atau yang dipilih, mode satuan atau lembar A4.
  Tombol pratinjau kartu dengan data contoh lewat editor template yang ada.

### Verifikasi publik

`VerifyController::show` juga mencari nomor seri di `committee_members`.
Bila cocok: tampilkan "ID Card Panitia", nama, jabatan, "Panitia Perkemahan
LT 2 · Kwarran Kepenuhan", tanggal terbit, dan status sah. Tidak menampilkan
jenis kelamin atau foto. Halaman `public/verify` yang ada dipakai; bila perlu
menyesuaikan label "Gudep" menjadi keterangan panitia.

### Teks admin yang terdampak

Halaman template dan generate yang menyebut sasaran (Peserta / Pembina /
Peserta & pembina) ikut menampilkan "Panitia". Pastikan pemilihan template
aktif per sasaran (`Template::activeFor`, `Template::activeRoles`) tetap benar
untuk peserta dan pembina pendamping; panitia memakai pencarian template
aktif berdasarkan sasaran `Panitia`.

## Keputusan kecil (keputusan penulis, bukan pengguna)

- Sasaran **Panitia hanya untuk template ID Card**; disembunyikan/ditolak
  untuk template sertifikat (sertifikat panitia bukan tujuan).
- QR panitia **sah sejak panitia dibuat** dan selama datanya masih ada;
  menghapus panitia membuat QR-nya tidak sah. (Kartu peserta baru sah setelah
  berkasnya dibuat; panitia tidak punya berkas tersimpan.)
- "Tanggal terbit" di halaman verifikasi memakai `created_at` panitia.
- Pratinjau di editor template memakai **data contoh panitia**
  (`RenderSubject::sampleCommittee()`) bila sasaran template Panitia.
- Gaya vektor (seragam cokelat, setangan leher merah-putih, putra
  baret/peci, putri berjilbab) adalah usulan penulis.

## Diserahkan ke pembangun

- Struktur controller, request, route (`/admin/panitia...`), dan komponen
  React, mengikuti pola halaman admin yang ada.
- Cara membuat latar merah (rekolor otomatis dengan GD/Imagick atau
  disunting manual), selama hasilnya jelas merah dan elemen lain utuh.
- Menggambar dua vektor SVG dan mengonversinya ke PNG (Imagick tersedia).
- Cara menjaga cetak massal aman dari batas waktu server (misalnya membatasi
  jumlah kartu per PDF atau memecah unduhan), bila jumlah panitia besar.
- Tes fitur: impor (kolom acak, jenis kelamin variatif, baris ganda/tidak
  valid), nomor seri berurutan dan tetap, render memakai vektor saat tanpa
  foto, verifikasi publik panitia, hak akses hanya admin, data panitia tidak
  muncul di statistik/ekspor gudep.
