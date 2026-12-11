<?php

use App\Actions\Committee\SaveCommitteeMember;
use App\Enums\Gender;
use App\Enums\TemplateType;
use App\Models\CommitteeMember;
use App\Services\SerialNumberService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function committeeData(array $overrides = []): array
{
    return ['name' => 'Budi Santoso', 'position' => 'Seksi Acara', 'gender' => 'L', ...$overrides];
}

it('memberi nomor seri panitia berurutan LT2-2026-PNT-0001', function () {
    $save = app(SaveCommitteeMember::class);

    $first = $save->handle(null, committeeData());
    $second = $save->handle(null, committeeData(['name' => 'Siti Aminah', 'gender' => 'P']));

    expect($first->serial_number)->toBe('LT2-2026-PNT-0001')
        ->and($first->sequence)->toBe(1)
        ->and($second->serial_number)->toBe('LT2-2026-PNT-0002')
        ->and($second->sequence)->toBe(2)
        ->and($second->gender)->toBe(Gender::P);
});

it('nomor seri tetap saat data panitia diubah', function () {
    $save = app(SaveCommitteeMember::class);
    $member = $save->handle(null, committeeData());

    $updated = $save->handle($member, committeeData(['name' => 'Budi S.', 'position' => 'Ketua Panitia']));

    expect($updated->serial_number)->toBe('LT2-2026-PNT-0001')
        ->and($updated->fresh()->name)->toBe('Budi S.')
        ->and($updated->fresh()->position)->toBe('Ketua Panitia');
});

it('tidak memakai ulang nomor seri panitia yang dihapus', function () {
    $save = app(SaveCommitteeMember::class);
    $save->handle(null, committeeData());
    $save->handle(null, committeeData(['name' => 'Kedua']))->delete();

    expect($save->handle(null, committeeData(['name' => 'Ketiga']))->serial_number)->toBe('LT2-2026-PNT-0003');
});

it('penghitung panitia terpisah dari ID Card peserta', function () {
    DB::transaction(fn () => app(SerialNumberService::class)->nextCommittee());

    expect(DB::table('serial_counters')->where('type', 'id_card')->exists())->toBeFalse()
        ->and(DB::table('serial_counters')->where('type', 'panitia')->value('last'))->toBe(1)
        ->and(SerialNumberService::format(TemplateType::IdCard, 1))->toBe('LT2-2026-ID-0001');
});

it('menyimpan foto panitia dan menghapus foto lama saat diganti', function () {
    Storage::fake('local');
    $save = app(SaveCommitteeMember::class);

    $member = $save->handle(null, committeeData(), UploadedFile::fake()->image('a.jpg', 300, 400));
    $oldPath = $member->photo_path;
    $member = $save->handle($member, committeeData(), UploadedFile::fake()->image('b.jpg', 300, 400));

    expect($oldPath)->toStartWith('committee-photos/')
        ->and($member->photo_path)->toStartWith('committee-photos/')
        ->and($member->photo_path)->not->toBe($oldPath);
    Storage::disk('local')->assertMissing($oldPath);
    Storage::disk('local')->assertExists($member->photo_path);
});

it('factory panitia mengisi nomor seri unik', function () {
    $members = CommitteeMember::factory()->count(2)->create();

    expect($members->pluck('serial_number')->all())->toBe(['LT2-2026-PNT-0001', 'LT2-2026-PNT-0002']);
});
