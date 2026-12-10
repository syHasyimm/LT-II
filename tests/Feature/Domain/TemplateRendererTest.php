<?php

use App\Enums\TemplateType;
use App\Models\Gudep;
use App\Models\Member;
use App\Models\Template;
use App\Services\Pdf\QrCodeService;
use App\Services\Pdf\RenderSubject;
use App\Services\Pdf\TemplateRenderer;
use App\Services\Pdf\TextFit;
use App\Services\Templates\DefaultTemplates;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    DefaultTemplates::install();
});

it('mengisi placeholder dengan data anggota', function () {
    $gudep = Gudep::factory()->complete()->create([
        'name' => 'Gudep 07.041',
        'institution' => 'SMPN 3 Sleman',
        'npsn' => '20404123',
        'pic_name' => 'Drs. Sumarno, M.Pd.',
        'address' => 'Jl. Magelang KM 5, Sleman',
    ]);
    $member = $gudep->peserta()->first();

    $subject = RenderSubject::fromMember($member, 'LT2-2026-ID-0001');

    expect($subject->interpolate('{nama} · {peran} · {gudep} – {sekolah}, {alamat} · {kwartir} · {npsn} · {penanggung_jawab} · {nomor_seri}'))
        ->toBe("{$member->name} · Peserta · Regu Putra · Gudep 07.041 – SMPN 3 Sleman, Jl. Magelang KM 5, Sleman · Jl. Magelang KM 5, Sleman · 20404123 · Drs. Sumarno, M.Pd. · LT2-2026-ID-0001")
        ->and($subject->qrContent)->toBe(route('verify.show', 'LT2-2026-ID-0001'));
});

it('mengisi peran singkat untuk pita sebagai di sertifikat', function () {
    $gudep = Gudep::factory()->complete()->create();
    $pembina = Member::factory()->for($gudep)->pembina()->create();

    expect(RenderSubject::fromMember($gudep->peserta()->first(), 'S-1')->interpolate('{sebagai}'))->toBe('Peserta')
        ->and(RenderSubject::fromMember($pembina, 'S-2')->interpolate('{sebagai}'))->toBe('Pembina Pendamping')
        ->and(RenderSubject::sample()->interpolate('{sebagai}'))->toBe('Peserta');
});

it('merender sertifikat dengan font Raleway', function () {
    $template = Template::query()->where('type', TemplateType::Certificate)->sole();

    $html = app(TemplateRenderer::class)->html($template, [RenderSubject::sample()]);

    expect($html)->toContain('Raleway_500Medium.ttf')
        ->and($html)->toContain('Aisyah Putri Ramadhani')
        ->and($html)->toContain('>Peserta<');
});

it('membuat QR sebagai gambar PNG', function () {
    $uri = app(QrCodeService::class)->pngDataUri('https://contoh.id/verify/LT2-2026-CERT-0001');
    $image = imagecreatefromstring(base64_decode(substr($uri, strlen('data:image/png;base64,'))));

    expect($uri)->toStartWith('data:image/png;base64,')
        ->and(imagesx($image))->toBe(imagesy($image));
});

it('merender ID Card ke PDF seukuran template', function () {
    $template = Template::query()->where('name', 'ID Card Peserta 2026')->sole();

    $output = app(TemplateRenderer::class)->pdf($template, [RenderSubject::sample()])->output();

    expect($output)->toStartWith('%PDF')
        // 80 × 124 mm = 226,8 × 351,5 pt
        ->and($output)->toMatch('/MediaBox \[0(\.0+)? 0(\.0+)? 226\.7\d* 351\.4\d*\]/');
});

it('menyusun 4 kartu (2 × 2) berjarak per lembar A4 dengan tanda potong', function () {
    $template = Template::query()->where('name', 'ID Card Peserta 2026')->sole();
    $subjects = array_fill(0, 10, RenderSubject::sample());

    $html = app(TemplateRenderer::class)->html($template, $subjects, 'sheet');

    expect(substr_count($html, 'class="card"'))->toBe(10)
        ->and(substr_count($html, 'class="page'))->toBe(3)
        ->and($html)->toContain('class="cut"')
        // Kartu berjarak 6 mm: 22 + 80 + 6 = 108 mm, 21,5 + 124 + 6 = 151,5 mm.
        ->and($html)->toContain('class="card" style="left: 22mm; top: 21.5mm;"')
        ->and($html)->toContain('class="card" style="left: 108mm; top: 21.5mm;"')
        ->and($html)->toContain('class="card" style="left: 22mm; top: 151.5mm;"');
});

it('memperkecil font nama yang terlalu panjang agar muat satu baris', function () {
    $field = DefaultTemplates::text('Nama', '{nama}', x: 2.67, y: 45.67, w: 49.67, h: 4.67, font: 'display', weight: 700, size: 9.9);

    expect(TextFit::size('Lantar Mansur', $field))->toBe(9.9)
        ->and(TextFit::size('Michelle Agnes Mayasari S.Kom', $field))->toBeLessThan(9.9)->toBeGreaterThanOrEqual(5.94)
        ->and(TextFit::size("Baris satu\nBaris dua", $field))->toBe(9.9);
});

it('memperkecil teks panjang di pita sertifikat sampai 40% ukuran asli', function () {
    $field = DefaultTemplates::text('Sebagai', '{sebagai}', x: 107.5, y: 110, w: 83, h: 21.5, font: 'raleway', weight: 500, size: 38);

    expect(TextFit::size('Peserta', $field))->toBe(38.0)
        ->and(TextFit::size('Pembina Pendamping', $field))->toBeLessThan(38.0)->toBeGreaterThan(15.2)
        ->and(TextFit::size(str_repeat('Sangat Panjang ', 10), $field))->toBe(15.2);
});

it('menggeser teks yang diperkecil agar tetap di tengah barisnya', function () {
    $field = DefaultTemplates::text('Sebagai', '{sebagai}', x: 107.5, y: 110, w: 83, h: 21.5, font: 'raleway', weight: 500, size: 38);

    expect(TextFit::offset('Peserta', $field))->toBe(0.0)
        ->and(TextFit::offset('Pembina Pendamping', $field))->toBeGreaterThan(0.0)
        ->and(TextFit::offset('Pembina Pendamping', [...$field, 'bg' => '#DDB77B']))->toBe(0.0);
});
