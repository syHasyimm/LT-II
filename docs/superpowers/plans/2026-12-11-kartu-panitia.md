# ID Card Panitia Perkemahan Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admin dapat mengelola data panitia perkemahan (impor Excel Nama/Jabatan/Jenis Kelamin, foto per orang) dan mencetak ID Card panitia berlatar merah dengan nomor seri, QR verifikasi, dan vektor pembina putra/putri bila tanpa foto.

**Architecture:** Tabel `committee_members` terpisah dari gudep. Kartu dirender langsung saat dicetak lewat `TemplateRenderer` yang ada, memakai template ID Card dengan sasaran baru `TemplateTarget::Panitia` dan `RenderSubject::fromCommittee()`. Halaman admin baru "Panitia" (Inertia React) untuk daftar, form, impor, dan cetak; halaman verifikasi publik ikut mengenali nomor seri panitia.

**Tech Stack:** Laravel 13, Inertia React + TypeScript, Wayfinder (`@/routes/...`), dompdf, Pest (SQLite in-memory), SimpleXLSXGen, Imagick/GD.

**Spec:** `docs/superpowers/specs/2026-12-11-kartu-panitia-design.md`

## Global Constraints

- Ukuran kartu 80 × 124 mm dari `config('camp.id_card_mm')`; lembar A4 2 × 2 berjarak 6 mm (`TemplateRenderer::SHEET_GAP_MM`). Jangan ubah keduanya.
- Nomor seri panitia: `LT2-2026-PNT-0001`, dibentuk dari `config('camp.serial_prefix')`, `config('camp.event_year')`, kode `PNT`, urutan 4 digit; penghitung `serial_counters` bertipe `panitia`.
- Foto: JPG/PNG maks. 2 MB, dari `config('camp.photo_mimes')` dan `config('camp.max_photo_kb')`.
- Impor maks. 100 baris per file (`ImportCommittee::MAX_ROWS = 100`), file `.xlsx/.csv` maks. 1 MB.
- Semua teks antarmuka dan pesan validasi berbahasa Indonesia.
- Data panitia tidak boleh memengaruhi query, statistik, atau ekspor gudep/anggota.
- Halaman verifikasi panitia hanya menampilkan nama, jabatan, keterangan panitia, tanggal terbit, status sah. Tanpa jenis kelamin dan foto.
- Server produksi (folder kerja ini) **tidak punya Node.js**: frontend tidak bisa di-build atau di-typecheck di sini; build terjadi di GitHub Actions. Tulis TypeScript konservatif mengikuti pola file yang ada.
- Folder kerja ini adalah situs live: **jangan jalankan `php artisan migrate`** atau perintah yang menulis ke database produksi. Tes memakai SQLite in-memory (`php artisan test`).
- Commit dengan `git -c user.name='Syarif Hasyim' -c user.email='syhasyimm@gmail.com' commit ...` (server tidak punya identitas git). Jangan push.

## Review Focus

1. Excel dengan variasi jenis kelamin (`LAKI-LAKI`, `Pria`, `pr`, `Wanita`, sel kosong) → yang dikenali diimpor, sel kosong/tidak dikenali dilewati dengan alasan "Jenis kelamin tidak dikenali". Tes di Task 5.
2. Baris judul tidak di baris pertama, kolom ekstra, dan baris kosong di akhir → judul tetap ditemukan, baris kosong diabaikan tanpa dilaporkan. Tes di Task 5.
3. Dua baris identik dalam satu file → baris kedua dilewati sebagai ganda. Tes di Task 5.
4. `photo_path` tersimpan tetapi berkasnya hilang dari disk → kartu memakai vektor, tidak error. Tes di Task 3.
5. Cetak saat belum ada panitia / template panitia nonaktif → kembali ke halaman dengan pesan, bukan PDF kosong atau error 500. Tes di Task 4.

---

### Task 1: Data panitia dan nomor seri

**Files:**
- Create: `database/migrations/2026_12_11_000001_create_committee_members_table.php`
- Create: `app/Models/CommitteeMember.php`
- Create: `database/factories/CommitteeMemberFactory.php`
- Create: `app/Actions/Committee/SaveCommitteeMember.php`
- Modify: `app/Services/SerialNumberService.php`
- Test: `tests/Feature/Domain/CommitteeMemberTest.php`

**Interfaces:**
- Produces:
  - Tabel `committee_members`: `id`, `name` string(120), `position` string(60), `gender` string(1) (`Gender` enum: `L`/`P`), `photo_path` nullable string, `serial_number` string(40) unique, `sequence` unsigned int, timestamps.
  - `CommitteeMember` model: fillable `name, position, gender, photo_path`; casts `gender => Gender::class`; `serial_number`/`sequence` diisi lewat `forceFill`.
  - `CommitteeMemberFactory` (state default: nama acak, `position` 'Seksi Acara', gender acak; mengisi `serial_number` unik dan `sequence` lewat `SerialNumberService::nextCommittee()`).
  - `SerialNumberService::nextCommittee(): array{sequence: int, serial: string}` — mengunci `serial_counters` tipe `panitia` seperti `assign()`; dipanggil di dalam transaksi pemanggil.
  - `SerialNumberService::formatCommittee(int $sequence): string` → `LT2-2026-PNT-0001`.
  - `SaveCommitteeMember::handle(?CommitteeMember $member, array{name: string, position: string, gender: string} $data, ?UploadedFile $photo = null): CommitteeMember` — membuat (dengan nomor seri baru) atau memperbarui; foto disimpan lewat `PrivateFileService::store($photo, 'committee-photos')`, foto lama dihapus setelah commit (pola `SaveMember`).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Domain/CommitteeMemberTest.php`:
  - `it('memberi nomor seri panitia berurutan LT2-2026-PNT-0001')`: dua `handle(null, …)` → `serial_number` `LT2-2026-PNT-0001` lalu `LT2-2026-PNT-0002`, `sequence` 1 dan 2.
  - `it('nomor seri tetap saat data panitia diubah')`: ubah nama/jabatan → `serial_number` sama.
  - `it('tidak memakai ulang nomor seri panitia yang dihapus')`: buat 2, hapus yang ke-2, buat baru → `LT2-2026-PNT-0003`.
  - `it('penghitung panitia terpisah dari ID Card peserta')`: setelah `nextCommittee()`, `DB::table('serial_counters')->where('type', 'id_card')->exists()` false dan `SerialNumberService::format(TemplateType::IdCard, 1)` tetap `LT2-2026-ID-0001`.
  - `it('menyimpan foto panitia dan menghapus foto lama saat diganti')`: `Storage::fake('local')`, `UploadedFile::fake()->image('a.jpg')`, lalu ganti → path lama `assertMissing`, baru `assertExists`, path diawali `committee-photos/`.

- [ ] **Step 2: Run tests to verify they fail**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeMemberTest.php`
  Expected: FAIL (class `CommitteeMember` tidak ada).

- [ ] **Step 3: Implement** migration, model, factory, `nextCommittee()`, `formatCommittee()`, dan `SaveCommitteeMember::handle()` sesuai Interfaces.

- [ ] **Step 4: Run tests to verify they pass**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeMemberTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit**
  `git add` file di atas; pesan: `Tambah data panitia dan nomor seri LT2-2026-PNT`.

---

### Task 2: Template ID Card Panitia berlatar merah

**Files:**
- Modify: `app/Enums/TemplateTarget.php` (case `Panitia = 'panitia'`, label `'Panitia'`)
- Modify: `app/Models/Template.php` (method baru)
- Modify: `app/Services/Templates/DefaultTemplates.php`
- Create: `resources/templates/idcard-panitia.png`
- Create: `database/migrations/2026_12_11_000002_install_committee_template.php`
- Modify: `app/Http/Controllers/Admin/TemplateController.php` (`store`)
- Modify: `app/Http/Requests/Admin/UpdateTemplateRequest.php`
- Test: `tests/Feature/Domain/TemplateModelTest.php`, `tests/Feature/Domain/TemplateEditorTest.php`

**Interfaces:**
- Consumes: —
- Produces:
  - `TemplateTarget::Panitia`.
  - `Template::activeForTarget(TemplateType $type, TemplateTarget $target): ?Template` — hanya template aktif dengan `applies_to` persis `$target` (tanpa jatuh ke `All`; template "Peserta & pembina" tidak dipakai panitia).
  - `DefaultTemplates::definitions()` berisi entri ke-4: `type IdCard`, `applies_to Panitia`, `name 'ID Card Panitia 2026'`, `background 'idcard-panitia.png'`, ukuran `camp.id_card_mm`, `fields => self::committeeFields()`.
  - `DefaultTemplates::committeeFields(): array` — sama dengan `idCardFields(roleBg: '#FFFFFF', roleColor: '#A51C24')` kecuali: pita `Peran` berisi `{jabatan}`, field `Nama gudep` berisi teks tetap `Panitia Perkemahan`, field `Asal sekolah` berisi `Kwarran Kepenuhan`.
  - `DefaultTemplates::installCommitteeTemplate(): bool` — membuat template panitia (aktif) bila belum ada template `IdCard` dengan sasaran `Panitia`; `true` bila dibuat. Dipanggil migration `…install_committee_template` (tidak melakukan apa-apa bila tabel template kosong — instalasi baru memakai `install()`).
  - `idcard-panitia.png`: 1320 × 2040 px, versi merah `idcard-pramuka.png` — area marun gelap (atas, bawah) menjadi merah terang yang jelas berbeda (sekitar `#B3121B`–`#D0202A`); area krem, logo, emas, garis warna tetap.

- [ ] **Step 1: Write the failing tests**
  - TemplateModelTest `it('memasang template ID Card panitia berlatar merah')`: setelah `DefaultTemplates::install()`, `Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia)->name` = `'ID Card Panitia 2026'`, `width_mm` 80.0, `height_mm` 124.0, `array_column($t->fields, 'content')` memuat `'{jabatan}'`, `'Panitia Perkemahan'`, `'Kwarran Kepenuhan'`; isi latar = `file_get_contents(resource_path('templates/idcard-panitia.png'))`.
  - `it('template panitia tidak mengubah pilihan template peserta dan pembina')`: `Template::activeFor(IdCard, MemberRole::Peserta)->name` tetap `'ID Card Peserta 2026'`, Pembina tetap `'ID Card Pembina 2026'`.
  - `it('template Peserta & pembina tidak dipakai untuk panitia')`: hanya ada template IdCard `All` aktif → `activeForTarget(IdCard, Panitia)` null.
  - `it('installCommitteeTemplate hanya memasang sekali')`: setelah install dengan template lama tanpa panitia (buat via factory), `installCommitteeTemplate()` true, panggilan kedua false.
  - TemplateEditorTest `it('menolak sasaran panitia untuk template sertifikat')`: `post(route('admin.templates.store'), ['type' => 'certificate', 'applies_to' => 'panitia', 'name' => 'X'])` → `assertSessionHasErrors('applies_to')`; sama untuk `put(route('admin.templates.update', $certificate))`.
  - `it('template ID Card panitia baru memakai field panitia')`: store `type id_card`, `applies_to panitia` → `fields` memuat `'{jabatan}'`.

- [ ] **Step 2: Run tests to verify they fail**
  Run: `php artisan test --compact tests/Feature/Domain/TemplateModelTest.php tests/Feature/Domain/TemplateEditorTest.php`
  Expected: FAIL.

- [ ] **Step 3: Implement** enum case, `activeForTarget()`, `committeeFields()`, definisi ke-4, `installCommitteeTemplate()`, migration, aturan validasi (`applies_to` `panitia` hanya bila `type`/template `id_card`; pesan: `Sasaran Panitia hanya untuk template ID Card.`), dan `store()` memilih definisi bawaan yang cocok `type` + `applies_to` (jatuh ke definisi pertama dengan `type` sama).

- [ ] **Step 4: Buat `resources/templates/idcard-panitia.png`** dari `idcard-pramuka.png` dengan Imagick/GD (skrip sekali jalan di scratchpad, bukan di repo). Buka hasilnya dengan alat Read gambar dan pastikan: merah jelas, area krem/logo/emas utuh, ukuran 1320 × 2040.

- [ ] **Step 5: Run tests to verify they pass**
  Run: `php artisan test --compact tests/Feature/Domain/TemplateModelTest.php tests/Feature/Domain/TemplateEditorTest.php`
  Expected: PASS.

- [ ] **Step 6: Commit** — pesan: `Tambah template ID Card panitia berlatar merah`.

---

### Task 3: Vektor pembina dan data render panitia

**Files:**
- Create: `resources/templates/vektor-pembina-putra.svg`, `resources/templates/vektor-pembina-putra.png`
- Create: `resources/templates/vektor-pembina-putri.svg`, `resources/templates/vektor-pembina-putri.png`
- Modify: `app/Services/Pdf/RenderSubject.php`
- Test: `tests/Feature/Domain/CommitteeCardTest.php`

**Interfaces:**
- Consumes: `CommitteeMember` (Task 1).
- Produces:
  - `RenderSubject::fromCommittee(CommitteeMember $member): self` — `values`: `nama`, `jabatan`, `peran` (= jabatan), `peran_lengkap` (= jabatan), `sebagai` (= jabatan), `gudep` = `'Panitia Perkemahan'`, `sekolah` = `'Kwarran Kepenuhan'`, `alamat`/`kwartir`/`npsn`/`penanggung_jawab` = `''`, `nomor_seri`, `tahun`. `photoDataUri` = foto bila berkas ada, selain itu PNG vektor sesuai `gender` (`L` → putra, `P` → putri) sebagai `data:image/png;base64,…`. `qrContent` = `route('verify.show', $member->serial_number)`.
  - `RenderSubject::sampleCommittee(string $serial = 'LT2-2026-PNT-0001'): self` — nama `'Budi Santoso'`, jabatan `'Seksi Acara'`, vektor putra.
  - `RenderSubject::committeeVector(Gender $gender): string` (public static) — data URI PNG vektor.
  - PNG vektor: 600 × 748 px (rasio kotak foto 32 × 39,87 mm), latar polos krem `#F1E6CF`; ilustrasi datar setengah badan, seragam cokelat Pramuka, setangan leher merah-putih; putra baret/peci, putri berjilbab cokelat. SVG sebagai sumber, PNG hasil konversi Imagick.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Domain/CommitteeCardTest.php`:
  - `it('mengisi data kartu panitia')`: `fromCommittee($m)->values` → `nama`, `jabatan`/`peran` = position, `gudep` `'Panitia Perkemahan'`, `sekolah` `'Kwarran Kepenuhan'`, `nomor_seri` = serial; `qrContent` = `route('verify.show', serial)`.
  - `it('memakai vektor pembina putra atau putri bila tanpa foto')` dengan dataset `L`/`P`: `photoDataUri` === `'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('templates/vektor-pembina-putra.png')))` (putri untuk P).
  - `it('memakai foto asli bila ada')`: foto tersimpan → `photoDataUri` diawali `data:image/jpeg;base64,` dan bukan vektor.
  - `it('memakai vektor bila berkas foto hilang dari disk')` (Review Focus 4): `photo_path` diisi path yang tidak ada → vektor sesuai gender.

- [ ] **Step 2: Run tests to verify they fail**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeCardTest.php`
  Expected: FAIL.

- [ ] **Step 3: Gambar kedua SVG, konversi ke PNG** (Imagick, 600 × 748), buka PNG dengan alat Read gambar untuk memastikan tampak sebagai pembina pramuka putra/putri yang rapi.

- [ ] **Step 4: Implement** `fromCommittee()`, `sampleCommittee()`, `committeeVector()`.

- [ ] **Step 5: Run tests to verify they pass**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeCardTest.php`
  Expected: PASS.

- [ ] **Step 6: Commit** — pesan: `Tambah vektor pembina dan data render kartu panitia`.

---

### Task 4: Halaman admin Panitia (backend): daftar, simpan, foto, cetak

**Files:**
- Create: `app/Http/Requests/Admin/SaveCommitteeMemberRequest.php`
- Create: `app/Http/Controllers/Admin/CommitteeController.php`
- Modify: `routes/admin.php`
- Test: `tests/Feature/Domain/CommitteeAdminTest.php`

**Interfaces:**
- Consumes: `SaveCommitteeMember` (Task 1), `Template::activeForTarget` (Task 2), `RenderSubject::fromCommittee` (Task 3), `TemplateRenderer::pdf(Template, list<RenderSubject>, string $mode)`.
- Produces (semua di grup admin, prefix nama `admin.`):
  - `GET admin/panitia` → `admin.committee.index` → Inertia `admin/committee/index` dengan props: `members` (list `{id, name, position, gender, gender_label, serial_number, has_photo, photo_url|null}` urut nama), `search` (string, dari query `q`; menyaring nama/jabatan dengan `like`), `template` (`{name}|null` template panitia aktif), `maxUploadMb` (int), `printLimit` (int = 60).
  - `POST admin/panitia` → `admin.committee.store`; `POST admin/panitia/{committeeMember}` (multipart, `_method` tidak dipakai) → `admin.committee.update`; `DELETE admin/panitia/{committeeMember}` → `admin.committee.destroy` (hapus foto juga).
  - `GET admin/panitia/{committeeMember}/foto` → `admin.committee.photo` (stream foto, 404 bila tidak ada).
  - `GET admin/panitia/kartu?mode=single|sheet&ids[]=…` → `admin.committee.print`: PDF dari template panitia aktif untuk `ids` (atau semua bila kosong), maks. 60 kartu.
  - `SaveCommitteeMemberRequest` rules: `name` required string max 120; `position` required string max 60; `gender` required `Rule::enum(Gender::class)`; `photo` nullable image mimes `camp.photo_mimes` max `camp.max_photo_kb`. Pesan format foto sama dengan `SaveMemberRequest`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Domain/CommitteeAdminTest.php` (pakai `User::factory()->admin()`):
  - `it('hanya admin yang bisa membuka halaman panitia')`: pembina (`User::factory()->pembina()`) → 403 pada `admin.committee.index`; tamu → redirect login.
  - `it('menampilkan daftar panitia')`: Inertia `admin/committee/index`, `members` berisi nama, `serial_number`, `has_photo` false.
  - `it('menambah panitia dengan foto')` dan `it('menolak data panitia yang tidak lengkap')` (`assertSessionHasErrors(['name','position','gender'])`).
  - `it('menghapus panitia beserta fotonya')`.
  - `it('mencetak kartu panitia seukuran 80 × 124 mm')`: `get(route('admin.committee.print', ['mode' => 'single']))` → content-type `application/pdf`, body cocok `/MediaBox \[0(\.0+)? 0(\.0+)? 226\.7\d* 351\.4\d*\]/`.
  - `it('mencetak lembar A4 kartu panitia')`: mode `sheet` → MediaBox `595.28 841.89`.
  - `it('membatasi cetak 60 kartu sekaligus')`: 61 panitia tanpa `ids` → redirect back dengan error `ids` berisi `60`.
  - `it('memberi pesan bila belum ada panitia atau template panitia')` (Review Focus 5): tanpa panitia → redirect `admin.committee.index` dengan toast warning; dengan panitia tapi template panitia dinonaktifkan → redirect dengan toast warning.
  - `it('data panitia tidak memengaruhi daftar gudep')`: buat 3 panitia → `Member::query()->count()` tetap 0 dan dashboard admin `stats` sama dengan sebelum panitia dibuat.

- [ ] **Step 2: Run tests to verify they fail**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeAdminTest.php`
  Expected: FAIL.

- [ ] **Step 3: Implement** request, controller (`index`, `store`, `update`, `destroy`, `photo`, `print`), dan route. Catat `ActivityLog::record('committee.created|updated|deleted', $member)`. Toast mengikuti pola `Inertia::flash('toast', …)`.

- [ ] **Step 4: Run tests to verify they pass**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeAdminTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit** — pesan: `Tambah halaman admin panitia: simpan, foto, cetak kartu`.

---

### Task 5: Impor panitia dari Excel

**Files:**
- Create: `app/Actions/Committee/ImportCommittee.php`
- Create: `app/Http/Controllers/Admin/CommitteeImportController.php`
- Modify: `routes/admin.php`
- Test: `tests/Feature/Domain/CommitteeImportTest.php`

**Interfaces:**
- Consumes: `SaveCommitteeMember` (Task 1), `SpreadsheetReader::rows(UploadedFile $file, string $field = 'file'): list<list<string>>`.
- Produces:
  - `ImportCommittee::handle(list<list<string>> $rows): array{added: int, skipped: list<array{row: int, name: string, reason: string}>}`; `MAX_ROWS = 100`.
  - Judul kolom dinormalisasi seperti `ImportPeserta::locateHeader` (10 baris pertama, huruf a–z saja). Alias: `name` ← `nama`, `namalengkap`, `namapanitia`; `position` ← `jabatan`, `posisi`, `seksi`; `gender` ← `jeniskelamin`, `jk`, `lp`, `gender`, `kelamin`. Gagal → `ValidationException` `file`: `Judul kolom tidak dikenali. Gunakan template impor: Nama, Jabatan, Jenis Kelamin.`
  - Jenis kelamin (huruf a–z, huruf kecil): `l, lakilaki, laki, pria, putra, pa` → `L`; `p, perempuan, wanita, putri, pi, pr` → `P`.
  - Alasan lewati (persis): `Nama wajib diisi.`, `Jabatan wajib diisi.`, `Jenis kelamin tidak dikenali.`, `Panitia dengan nama dan jabatan ini sudah ada.`, `Melebihi batas 100 baris per impor.` Ganda = nama + jabatan sama (tanpa beda besar-kecil huruf/spasi) dengan data tersimpan **atau** baris sebelumnya di file. Baris yang semua selnya kosong diabaikan tanpa dilaporkan.
  - `GET admin/panitia/impor/template` → `admin.committee.import.template` (xlsx `template-impor-panitia.xlsx`, sheet `Panitia` dengan judul `Nama`, `Jabatan`, `Jenis Kelamin` + sheet `Petunjuk` berisi contoh `Budi Santoso | Seksi Acara | Laki-laki` dan `Siti Aminah | Sekretaris | Perempuan`).
  - `POST admin/panitia/impor` → `admin.committee.import.store`: validasi file seperti `MemberImportController::store`; flash `import` = laporan; toast sukses/peringatan; redirect `admin.committee.index`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Domain/CommitteeImportTest.php` (panggil action langsung dengan array baris, plus satu tes HTTP dengan CSV):
  - `it('mengimpor panitia dengan kolom urutan bebas')`: header `['Jenis Kelamin','Nama','Jabatan']` → `added` 2, data tersimpan dengan nomor seri.
  - `it('mengenali variasi jenis kelamin')` (Review Focus 1): `LAKI-LAKI`, `Pria`, `pr`, `Wanita` → L, L, P, P; sel kosong dan `X` → dilewati `Jenis kelamin tidak dikenali.`
  - `it('menemukan judul kolom di bawah baris judul dokumen dan mengabaikan baris kosong')` (Review Focus 2): baris 1 `['Daftar Panitia LT 2']`, baris 2 kosong, baris 3 judul + kolom ekstra `No`, dua baris data, dua baris kosong di akhir → `added` 2, `skipped` [].
  - `it('melewati baris ganda dalam file dan yang sudah tersimpan')` (Review Focus 3): dua baris identik + satu yang sama dengan data tersimpan → `added` 1, dua `skipped` dengan alasan ganda.
  - `it('menolak file tanpa judul kolom yang dikenali')` → `ValidationException` pesan di atas.
  - `it('membatasi 100 baris per impor')`: 101 baris → `added` 100, baris ke-101 alasan batas.
  - `it('admin mengunggah CSV impor panitia')`: `UploadedFile::fake()->createWithContent('panitia.csv', "Nama,Jabatan,Jenis Kelamin\nBudi,Seksi Acara,L\n")` ke `admin.committee.import.store` → redirect `admin.committee.index`, 1 panitia.
  - `it('mengunduh template impor panitia')` → 200, header `content-disposition` memuat `template-impor-panitia.xlsx`.

- [ ] **Step 2: Run tests to verify they fail**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeImportTest.php`
  Expected: FAIL.

- [ ] **Step 3: Implement** action, controller, route.

- [ ] **Step 4: Run tests to verify they pass**
  Run: `php artisan test --compact tests/Feature/Domain/CommitteeImportTest.php`
  Expected: PASS.

- [ ] **Step 5: Commit** — pesan: `Tambah impor panitia dari Excel`.

---

### Task 6: Verifikasi publik dan pratinjau template untuk panitia

**Files:**
- Modify: `app/Http/Controllers/Public/VerifyController.php`
- Modify: `app/Http/Controllers/Admin/TemplateController.php` (`edit`, `preview`)
- Modify: `app/Http/Controllers/Admin/GenerateController.php` (`index`: daftar `templates` per sasaran tanpa `Panitia` untuk sertifikat)
- Test: `tests/Feature/Domain/PublicVerifyTest.php`, `tests/Feature/Domain/TemplateEditorTest.php`

**Interfaces:**
- Consumes: `CommitteeMember`, `RenderSubject::fromCommittee`, `RenderSubject::sampleCommittee`.
- Produces:
  - Verifikasi: bila tidak ada `GeneratedFile` dengan serial itu, cari `CommitteeMember` dengan `serial_number`. Props `result` untuk panitia: `type` `'id_card'`, `type_label` `'ID Card'`, `document_label` `'ID Card Panitia'`, `name`, `gudep` `'Panitia Perkemahan LT 2 · Kwarran Kepenuhan'`, `role` = jabatan, `issued_at` = `created_at` diformat seperti yang ada, `qr`, `kind` `'committee'` (peserta/pembina: `kind` `'member'`).
  - Editor template dengan sasaran `Panitia`: `samples` = contoh `sampleCommittee()` + hingga 40 panitia (`photo_url` = `admin.committee.photo` bila ada foto). `preview?committee={id}` merender panitia itu; tanpa parameter memakai `sampleCommittee()` untuk template panitia.

- [ ] **Step 1: Write the failing tests**
  - PublicVerifyTest `it('menampilkan ID Card panitia yang sah tanpa jenis kelamin')`: panitia dibuat via `SaveCommitteeMember` → `verify.show` serial → 200, `result.document_label` `'ID Card Panitia'`, `result.role` = jabatan, `result.gudep` `'Panitia Perkemahan LT 2 · Kwarran Kepenuhan'`, `result.kind` `'committee'`, `missing('result.gender')`.
  - `it('nomor seri panitia yang dihapus tidak sah')` → 404.
  - TemplateEditorTest `it('pratinjau template panitia memakai data contoh panitia')`: edit template panitia → `samples.0.values.jabatan` `'Seksi Acara'`; `preview` → `application/pdf`.

- [ ] **Step 2: Run tests to verify they fail**
  Run: `php artisan test --compact tests/Feature/Domain/PublicVerifyTest.php tests/Feature/Domain/TemplateEditorTest.php`
  Expected: FAIL.

- [ ] **Step 3: Implement** perubahan controller sesuai Interfaces.

- [ ] **Step 4: Run tests to verify they pass** (berkas yang sama) → PASS. Lalu seluruh suite: `php artisan test --compact` → semua PASS.

- [ ] **Step 5: Commit** — pesan: `Verifikasi publik dan pratinjau template untuk panitia`.

---

### Task 7: Antarmuka admin Panitia (React)

**Files:**
- Create: `resources/js/pages/admin/committee/index.tsx`
- Create: `resources/js/components/committee/committee-form-dialog.tsx`
- Create: `resources/js/components/committee/import-committee.tsx`
- Modify: `resources/js/layouts/admin-layout.tsx` (menu `{ href: '/admin/panitia', label: 'Panitia', icon: BadgeCheck }` tepat setelah `ID Card`)
- Modify: `resources/js/pages/public/verify.tsx` (label baris `Gudep` menjadi `Keterangan` dan baris peran menjadi `Jabatan` bila `result.kind === 'committee'`; tambah `kind` ke tipe)
- Modify: `resources/js/pages/admin/templates/index.tsx` dan `resources/js/pages/admin/templates/edit.tsx` (opsi sasaran `panitia` disembunyikan bila jenis template sertifikat)

**Interfaces:**
- Consumes: route Wayfinder `@/routes/admin/committee` (`index`, `store`, `update`, `destroy`, `photo`, `print`) dan `@/routes/admin/committee/import` (`store`, `template`); props `admin/committee/index` dari Task 4; flash `import` dari Task 5.
- Produces: halaman yang dipakai admin.

- [ ] **Step 1: Halaman daftar** `admin/committee/index.tsx` mengikuti gaya `admin/generate.tsx`/`admin/gudeps`: judul "Panitia", ringkasan template aktif (atau peringatan "Template ID Card Panitia belum aktif" dengan tautan ke Template), kotak cari nama, tabel (kotak centang, foto kecil atau badge "Vektor", nama, jabatan, jenis kelamin, nomor seri, aksi Ubah/Hapus/Cetak). Tombol: "Tambah panitia", "Impor dari Excel", "Cetak terpilih" dan "Cetak semua" masing-masing dengan pilihan "Satuan" / "Lembar A4" (buka `print.url({query: {mode, ids}})` di tab baru). Peringatan bila terpilih > `printLimit`.
- [ ] **Step 2: Dialog form** `committee-form-dialog.tsx`: `<Form>` Inertia ke `store`/`update`, field Nama, Jabatan, Jenis Kelamin (Laki-laki/Perempuan), dan `PhotoUpload` (`variant="bar"`, `maxUploadMb`), tampilkan error per field.
- [ ] **Step 3: Dialog impor** `import-committee.tsx`: salin pola `components/gudep/import-peserta.tsx` (unduh template, unggah, laporan baris dilewati) dengan teks panitia.
- [ ] **Step 4: Menu, verifikasi, opsi sasaran template** sesuai daftar Files.
- [ ] **Step 5: Periksa manual** karena Node tidak tersedia: impor yang dipakai ada (`grep` nama ekspor), nama route Wayfinder sesuai `php artisan route:list --name=admin.committee`, props cocok dengan controller Task 4. Jalankan `vendor/bin/pint --dirty` dan `php artisan test --compact` → semua PASS.
- [ ] **Step 6: Commit** — pesan: `Tambah antarmuka admin panitia`.
