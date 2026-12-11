<?php

use App\Actions\Committee\ImportCommittee;
use App\Enums\Gender;
use App\Models\CommitteeMember;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

function importCommittee(array $rows): array
{
    return app(ImportCommittee::class)->handle($rows);
}

it('mengimpor panitia dengan kolom urutan bebas', function () {
    $report = importCommittee([
        ['Jenis Kelamin', 'Nama', 'Jabatan'],
        ['L', 'Budi Santoso', 'Ketua Panitia'],
        ['Perempuan', 'Siti Aminah', 'Sekretaris'],
    ]);

    expect($report)->toBe(['added' => 2, 'skipped' => []]);

    $siti = CommitteeMember::query()->where('name', 'Siti Aminah')->sole();
    expect($siti->position)->toBe('Sekretaris')
        ->and($siti->gender)->toBe(Gender::P)
        ->and($siti->serial_number)->toStartWith('LT2-2026-PNT-');
});

it('mengenali variasi jenis kelamin', function () {
    $report = importCommittee([
        ['Nama', 'Jabatan', 'JK'],
        ['Andi', 'Seksi Acara', 'LAKI-LAKI'],
        ['Bayu', 'Seksi Acara', 'Pria'],
        ['Citra', 'Seksi Acara', 'pr'],
        ['Dewi', 'Seksi Acara', 'Wanita'],
        ['Eko', 'Seksi Acara', ''],
        ['Fajar', 'Seksi Acara', 'X'],
    ]);

    $genders = CommitteeMember::query()->orderBy('name')->pluck('gender', 'name')->map(fn (Gender $gender) => $gender->value)->all();

    expect($report['added'])->toBe(4)
        ->and($genders)->toBe(['Andi' => 'L', 'Bayu' => 'L', 'Citra' => 'P', 'Dewi' => 'P'])
        ->and($report['skipped'])->toBe([
            ['row' => 6, 'name' => 'Eko', 'reason' => 'Jenis kelamin tidak dikenali.'],
            ['row' => 7, 'name' => 'Fajar', 'reason' => 'Jenis kelamin tidak dikenali.'],
        ]);
});

it('menemukan judul kolom di bawah judul dokumen dan mengabaikan baris kosong', function () {
    $report = importCommittee([
        ['Daftar Panitia Perkemahan LT 2'],
        ['', '', ''],
        ['No', 'Nama Lengkap', 'Jabatan', 'Jenis Kelamin'],
        ['1', 'Budi Santoso', 'Ketua Panitia', 'L'],
        ['2', 'Siti Aminah', 'Sekretaris', 'P'],
        ['', '', '', ''],
        ['', '', '', ''],
    ]);

    expect($report)->toBe(['added' => 2, 'skipped' => []]);
});

it('melaporkan nama atau jabatan yang kosong', function () {
    $report = importCommittee([
        ['Nama', 'Jabatan', 'Jenis Kelamin'],
        ['', 'Seksi Acara', 'L'],
        ['Budi', '', 'L'],
    ]);

    expect($report['added'])->toBe(0)
        ->and($report['skipped'])->toBe([
            ['row' => 2, 'name' => '', 'reason' => 'Nama wajib diisi.'],
            ['row' => 3, 'name' => 'Budi', 'reason' => 'Jabatan wajib diisi.'],
        ]);
});

it('melewati baris ganda dalam file dan yang sudah tersimpan', function () {
    CommitteeMember::factory()->create(['name' => 'Siti Aminah', 'position' => 'Sekretaris']);

    $report = importCommittee([
        ['Nama', 'Jabatan', 'Jenis Kelamin'],
        ['Budi Santoso', 'Ketua Panitia', 'L'],
        ['budi  santoso', 'ketua panitia', 'L'],
        ['Siti Aminah', 'Sekretaris', 'P'],
    ]);

    expect($report['added'])->toBe(1)
        ->and($report['skipped'])->toBe([
            ['row' => 3, 'name' => 'budi santoso', 'reason' => 'Panitia dengan nama dan jabatan ini sudah ada.'],
            ['row' => 4, 'name' => 'Siti Aminah', 'reason' => 'Panitia dengan nama dan jabatan ini sudah ada.'],
        ]);
});

it('menolak file tanpa judul kolom yang dikenali', function () {
    importCommittee([['Foo', 'Bar'], ['a', 'b']]);
})->throws(ValidationException::class, 'Judul kolom tidak dikenali. Gunakan template impor: Nama, Jabatan, Jenis Kelamin.');

it('membatasi 100 baris per impor', function () {
    $rows = [['Nama', 'Jabatan', 'Jenis Kelamin']];
    foreach (range(1, 101) as $i) {
        $rows[] = ["Panitia {$i}", 'Seksi Acara', 'L'];
    }

    $report = importCommittee($rows);

    expect($report['added'])->toBe(100)
        ->and($report['skipped'])->toBe([['row' => 102, 'name' => 'Panitia 101', 'reason' => 'Melebihi batas 100 baris per impor.']]);
});

it('admin mengunggah CSV impor panitia', function () {
    $admin = User::factory()->admin()->create();
    $file = UploadedFile::fake()->createWithContent('panitia.csv', "Nama,Jabatan,Jenis Kelamin\nBudi,Seksi Acara,L\n");

    $this->actingAs($admin)
        ->post(route('admin.committee.import.store'), ['file' => $file])
        ->assertRedirect(route('admin.committee.index'))
        ->assertInertiaFlash('import.added', 1);

    expect(CommitteeMember::query()->sole()->name)->toBe('Budi');
});

it('mengunduh template impor panitia', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get(route('admin.committee.import.template'));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('template-impor-panitia.xlsx');
});

it('mengenali judul kolom dengan keterangan tambahan', function () {
    $report = importCommittee([
        ['Nama Sekolah', 'Nama Lengkap Panitia', 'Jabatan Panitia', 'Jenis Kelamin (L/P)'],
        ['SMPN 1', 'Budi Santoso', 'Ketua Panitia', 'Lk'],
        ['SMPN 2', 'Siti Aminah', 'Sekretaris', 'Pr'],
    ]);

    expect($report)->toBe(['added' => 2, 'skipped' => []])
        ->and(CommitteeMember::query()->orderBy('name')->pluck('gender', 'name')->map(fn (Gender $gender) => $gender->value)->all())
        ->toBe(['Budi Santoso' => 'L', 'Siti Aminah' => 'P']);
});

it('mendahulukan judul kolom yang persis sama', function () {
    $report = importCommittee([
        ['Nama Sekolah', 'Nama', 'Jabatan', 'Jenis Kelamin'],
        ['SMPN 1', 'Budi Santoso', 'Ketua Panitia', 'L'],
    ]);

    expect($report['added'])->toBe(1)
        ->and(CommitteeMember::query()->sole()->name)->toBe('Budi Santoso');
});
