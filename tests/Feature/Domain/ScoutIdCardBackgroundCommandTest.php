<?php

use App\Enums\TemplateTarget;
use App\Enums\TemplateType;
use App\Models\Template;
use App\Services\Templates\DefaultTemplates;
use Illuminate\Support\Facades\Storage;

it('mengganti latar semua template ID Card dan membiarkan sertifikat', function () {
    Storage::fake('local');
    $idCard = Template::factory()->create(['type' => TemplateType::IdCard, 'name' => 'Kartu A', 'background_path' => 'templates/lama.png']);
    $certificate = Template::factory()->create(['type' => TemplateType::Certificate, 'background_path' => 'templates/sertifikat.png']);

    $this->artisan('app:latar-idcard-pramuka')
        ->expectsOutputToContain('✓ Kartu A')
        ->assertSuccessful();

    $idCard->refresh();
    expect($idCard->background_path)->not->toBe('templates/lama.png')
        ->and($certificate->refresh()->background_path)->toBe('templates/sertifikat.png');
    Storage::disk('local')->assertExists($idCard->background_path);
    expect(Storage::disk('local')->get($idCard->background_path))
        ->toBe(file_get_contents(resource_path('templates/idcard-pramuka.png')));
});

it('memasang template bawaan bila tabel template kosong', function () {
    Storage::fake('local');

    $this->artisan('app:latar-idcard-pramuka')
        ->expectsOutputToContain('template bawaan dipasang')
        ->assertSuccessful();

    expect(Template::query()->where('type', TemplateType::IdCard)->count())->toBe(3);
});

it('tidak mengganti latar merah template panitia', function () {
    Storage::fake('local');
    DefaultTemplates::install();
    $committee = Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia);
    $redPath = $committee->background_path;

    $this->artisan('app:latar-idcard-pramuka')->assertSuccessful();

    expect($committee->fresh()->background_path)->toBe($redPath)
        ->and(Storage::disk('local')->get($redPath))->toBe(file_get_contents(resource_path('templates/idcard-panitia.png')));
});
