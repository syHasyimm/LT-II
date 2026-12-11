<?php

use App\Enums\MemberRole;
use App\Enums\TemplateTarget;
use App\Enums\TemplateType;
use App\Models\Template;
use App\Services\Templates\DefaultTemplates;
use Illuminate\Support\Facades\Storage;

it('memasang template bawaan ID Card peserta, pembina, panitia, dan sertifikat', function () {
    Storage::fake('local');

    DefaultTemplates::install();

    expect(Template::query()->count())->toBe(4)
        ->and(Template::activeFor(TemplateType::IdCard, MemberRole::Peserta)->name)->toBe('ID Card Peserta 2026')
        ->and(Template::activeFor(TemplateType::IdCard, MemberRole::Pembina)->name)->toBe('ID Card Pembina 2026')
        ->and(Template::activeFor(TemplateType::Certificate, MemberRole::Pembina)->applies_to)->toBe(TemplateTarget::All);

    $idCard = Template::query()->where('type', TemplateType::IdCard)->orderBy('id')->first();
    expect($idCard->width_mm)->toBe(80.0)->and($idCard->height_mm)->toBe(124.0);
    Storage::disk('local')->assertExists($idCard->background_path);
});

it('sertifikat bawaan hanya mengisi nama dan peran di atas latar piagam', function () {
    Storage::fake('local');

    DefaultTemplates::install();

    $certificate = Template::query()->where('type', TemplateType::Certificate)->sole();

    expect($certificate->name)->toBe('Sertifikat Kwarran Kepenuhan 2026')
        ->and($certificate->width_mm)->toBe(297.0)
        ->and($certificate->height_mm)->toBe(210.0)
        ->and(array_column($certificate->fields, 'content'))->toBe(['{nama}', '{sebagai}'])
        ->and(array_unique(array_column($certificate->fields, 'kind')))->toBe(['text']);
    expect(Storage::disk('local')->get($certificate->background_path))
        ->toBe(file_get_contents(resource_path('templates/sertifikat.png')));
});

it('mengganti template sertifikat lama dan membiarkan ID Card', function () {
    Storage::fake('local');
    Storage::disk('local')->put('templates/lama.png', 'png lama');
    $idCard = Template::factory()->create(['type' => TemplateType::IdCard, 'background_path' => 'templates/kartu.png']);
    $old = Template::factory()->create(['type' => TemplateType::Certificate, 'applies_to' => TemplateTarget::All, 'background_path' => 'templates/lama.png']);
    $oldPembina = Template::factory()->create(['type' => TemplateType::Certificate, 'applies_to' => TemplateTarget::Pembina]);

    expect(DefaultTemplates::replaceCertificates())->toBe(2);

    expect(Template::query()->whereKey([$old->id, $oldPembina->id])->exists())->toBeFalse()
        ->and($idCard->refresh()->background_path)->toBe('templates/kartu.png');
    Storage::disk('local')->assertMissing('templates/lama.png');

    $new = Template::query()->where('type', TemplateType::Certificate)->sole();
    expect($new->name)->toBe('Sertifikat Kwarran Kepenuhan 2026')
        ->and($new->is_active)->toBeTrue()
        ->and(Template::activeFor(TemplateType::Certificate, MemberRole::Peserta)->id)->toBe($new->id)
        ->and(Template::activeFor(TemplateType::Certificate, MemberRole::Pembina)->id)->toBe($new->id);
});

it('tidak memasang sertifikat bila belum ada template sertifikat', function () {
    Storage::fake('local');

    expect(DefaultTemplates::replaceCertificates())->toBe(0)
        ->and(Template::query()->count())->toBe(0);
});

it('mendahulukan template dengan sasaran spesifik daripada sasaran semua', function () {
    Template::factory()->create(['applies_to' => TemplateTarget::All, 'name' => 'Umum']);
    Template::factory()->create(['applies_to' => TemplateTarget::Peserta, 'name' => 'Khusus peserta']);

    expect(Template::activeFor(TemplateType::IdCard, MemberRole::Peserta)->name)->toBe('Khusus peserta')
        ->and(Template::activeFor(TemplateType::IdCard, MemberRole::Pembina)->name)->toBe('Umum');
});

it('hanya mengizinkan satu template aktif per jenis dan sasaran', function () {
    $old = Template::factory()->create(['applies_to' => TemplateTarget::Peserta]);
    $other = Template::factory()->create(['applies_to' => TemplateTarget::Pembina]);
    $new = Template::factory()->create(['applies_to' => TemplateTarget::Peserta, 'is_active' => false]);

    $new->activate();

    expect($new->refresh()->is_active)->toBeTrue()
        ->and($old->refresh()->is_active)->toBeFalse()
        ->and($other->refresh()->is_active)->toBeTrue();
});

it('menskalakan template ID Card lama 55 × 85 mm ke ukuran baru', function () {
    $template = Template::factory()->create([
        'type' => TemplateType::IdCard,
        'width_mm' => 55,
        'height_mm' => 85,
        'fields' => [
            DefaultTemplates::text('Nama', '{nama}', x: 11, y: 17, w: 22, h: 8.5, size: 10, radius: 2),
            DefaultTemplates::qr('QR', x: 44, y: 68, size: 11),
        ],
    ]);

    expect(DefaultTemplates::resizeIdCards())->toBe(1)
        ->and(DefaultTemplates::resizeIdCards())->toBe(0);

    $template->refresh();
    [$text, $qr] = $template->fields;

    expect($template->width_mm)->toBe(80.0)->and($template->height_mm)->toBe(124.0)
        ->and([$text['x'], $text['y'], $text['w'], $text['h']])->toEqual([16, 24.8, 32, 12.4])
        ->and($text['size'])->toBe(14.55)
        ->and($qr['w'])->toEqual(16)->and($qr['h'])->toEqual(16)
        ->and([$qr['x'], $qr['y']])->toEqual([64, 99.2]);
});

it('memasang template ID Card panitia berlatar merah', function () {
    Storage::fake('local');

    DefaultTemplates::install();

    $template = Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia);

    expect($template->name)->toBe('ID Card Panitia 2026')
        ->and($template->width_mm)->toBe(80.0)
        ->and($template->height_mm)->toBe(124.0)
        ->and(array_column($template->fields, 'content'))->toContain('{jabatan}', 'Panitia Perkemahan', 'Kwarran Kepenuhan');
    expect(Storage::disk('local')->get($template->background_path))
        ->toBe(file_get_contents(resource_path('templates/idcard-panitia.png')));
});

it('template panitia tidak mengubah pilihan template peserta dan pembina', function () {
    Storage::fake('local');

    DefaultTemplates::install();

    expect(Template::activeFor(TemplateType::IdCard, MemberRole::Peserta)->name)->toBe('ID Card Peserta 2026')
        ->and(Template::activeFor(TemplateType::IdCard, MemberRole::Pembina)->name)->toBe('ID Card Pembina 2026')
        ->and(Template::activeRoles(TemplateType::IdCard))->toBe([MemberRole::Peserta, MemberRole::Pembina]);
});

it('template Peserta & pembina tidak dipakai untuk panitia', function () {
    Template::factory()->create(['type' => TemplateType::IdCard, 'applies_to' => TemplateTarget::All, 'is_active' => true]);

    expect(Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia))->toBeNull();
});

it('installCommitteeTemplate hanya memasang template panitia sekali', function () {
    Storage::fake('local');
    Template::factory()->create(['type' => TemplateType::IdCard, 'applies_to' => TemplateTarget::Peserta, 'is_active' => true]);

    expect(DefaultTemplates::installCommitteeTemplate())->toBeTrue()
        ->and(DefaultTemplates::installCommitteeTemplate())->toBeFalse()
        ->and(Template::query()->where('applies_to', TemplateTarget::Panitia)->count())->toBe(1)
        ->and(Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia)->is_active)->toBeTrue();
});

it('installCommitteeTemplate tidak melakukan apa-apa pada instalasi kosong', function () {
    expect(DefaultTemplates::installCommitteeTemplate())->toBeFalse()
        ->and(Template::query()->count())->toBe(0);
});
