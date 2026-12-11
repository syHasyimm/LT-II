<?php

use App\Actions\Committee\SaveCommitteeMember;
use App\Enums\Gender;
use App\Models\CommitteeMember;
use App\Services\Pdf\RenderSubject;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function vectorUri(string $file): string
{
    return 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path("templates/{$file}")));
}

it('mengisi data kartu panitia', function () {
    $member = CommitteeMember::factory()->create(['name' => 'Budi Santoso', 'position' => 'Ketua Panitia', 'gender' => Gender::L]);

    $subject = RenderSubject::fromCommittee($member);

    expect($subject->values['nama'])->toBe('Budi Santoso')
        ->and($subject->values['jabatan'])->toBe('Ketua Panitia')
        ->and($subject->values['peran'])->toBe('Ketua Panitia')
        ->and($subject->values['sebagai'])->toBe('Ketua Panitia')
        ->and($subject->values['gudep'])->toBe('Panitia Perkemahan')
        ->and($subject->values['sekolah'])->toBe('Kwarran Kepenuhan')
        ->and($subject->values['alamat'])->toBe('')
        ->and($subject->values['nomor_seri'])->toBe($member->serial_number)
        ->and($subject->qrContent)->toBe(route('verify.show', $member->serial_number));
});

it('memakai vektor pembina putra atau putri bila tanpa foto', function (Gender $gender, string $file) {
    $member = CommitteeMember::factory()->create(['gender' => $gender]);

    expect(RenderSubject::fromCommittee($member)->photoDataUri)->toBe(vectorUri($file))
        ->and(RenderSubject::committeeVector($gender))->toBe(vectorUri($file));
})->with([
    'putra' => [Gender::L, 'vektor-pembina-putra.png'],
    'putri' => [Gender::P, 'vektor-pembina-putri.png'],
]);

it('memakai foto asli bila ada', function () {
    Storage::fake('local');
    $member = app(SaveCommitteeMember::class)->handle(null, ['name' => 'Siti', 'position' => 'Sekretaris', 'gender' => 'P'], UploadedFile::fake()->image('siti.jpg', 300, 400));

    $photo = RenderSubject::fromCommittee($member)->photoDataUri;

    expect($photo)->toStartWith('data:image/jpeg;base64,')
        ->and($photo)->not->toBe(vectorUri('vektor-pembina-putri.png'));
});

it('memakai vektor bila berkas foto hilang dari disk', function () {
    Storage::fake('local');
    $member = CommitteeMember::factory()->create(['gender' => Gender::P, 'photo_path' => 'committee-photos/hilang.jpg']);

    expect(RenderSubject::fromCommittee($member)->photoDataUri)->toBe(vectorUri('vektor-pembina-putri.png'));
});

it('menyediakan data contoh kartu panitia', function () {
    $subject = RenderSubject::sampleCommittee();

    expect($subject->values['nama'])->toBe('Budi Santoso')
        ->and($subject->values['jabatan'])->toBe('Seksi Acara')
        ->and($subject->values['nomor_seri'])->toBe('LT2-2026-PNT-0001')
        ->and($subject->photoDataUri)->toBe(vectorUri('vektor-pembina-putra.png'));
});
