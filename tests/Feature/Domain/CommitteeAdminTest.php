<?php

use App\Enums\TemplateTarget;
use App\Enums\TemplateType;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Models\Template;
use App\Models\User;
use App\Services\Templates\DefaultTemplates;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    DefaultTemplates::install();
    $this->admin = User::factory()->admin()->create();
    // Halaman React baru belum ada di build Vite yang tersalin; render tanpa aset.
    $this->withoutVite();
});

it('hanya admin yang bisa membuka halaman panitia', function () {
    $this->get(route('admin.committee.index'))->assertRedirect();

    $this->actingAs(User::factory()->pembina()->create())
        ->get(route('admin.committee.index'))
        ->assertForbidden();
});

it('menampilkan daftar panitia', function () {
    $member = CommitteeMember::factory()->create(['name' => 'Budi Santoso', 'position' => 'Ketua Panitia']);

    $this->actingAs($this->admin)
        ->get(route('admin.committee.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/committee/index')
            ->where('members.0.name', 'Budi Santoso')
            ->where('members.0.position', 'Ketua Panitia')
            ->where('members.0.serial_number', $member->serial_number)
            ->where('members.0.has_photo', false)
            ->where('template.name', 'ID Card Panitia 2026')
            ->where('printLimit', 60)
            ->where('importMaxRows', 100)
            ->where('maxUploadMb', 2));
});

it('mencari panitia berdasarkan nama atau jabatan', function () {
    CommitteeMember::factory()->create(['name' => 'Budi Santoso', 'position' => 'Ketua Panitia']);
    CommitteeMember::factory()->create(['name' => 'Siti Aminah', 'position' => 'Sekretaris']);

    $this->actingAs($this->admin)
        ->get(route('admin.committee.index', ['q' => 'sekre']))
        ->assertInertia(fn ($page) => $page->has('members', 1)->where('members.0.name', 'Siti Aminah')->where('search', 'sekre'));
});

it('menambah panitia dengan foto', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.committee.store'), [
            'name' => 'Siti Aminah',
            'position' => 'Sekretaris',
            'gender' => 'P',
            'photo' => UploadedFile::fake()->image('siti.jpg', 300, 400),
        ])
        ->assertRedirect(route('admin.committee.index'))
        ->assertSessionHasNoErrors();

    $member = CommitteeMember::query()->sole();
    expect($member->serial_number)->toBe('LT2-2026-PNT-0001')
        ->and($member->photo_path)->toStartWith('committee-photos/');

    $this->actingAs($this->admin)->get(route('admin.committee.photo', $member))->assertOk();
});

it('menolak data panitia yang tidak lengkap', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.committee.store'), ['name' => '', 'position' => '', 'gender' => 'X'])
        ->assertSessionHasErrors(['name', 'position', 'gender']);

    expect(CommitteeMember::query()->count())->toBe(0);
});

it('mengubah panitia tanpa mengubah nomor seri', function () {
    $member = CommitteeMember::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.committee.update', $member), ['name' => 'Nama Baru', 'position' => 'Bendahara', 'gender' => 'L'])
        ->assertSessionHasNoErrors();

    expect($member->fresh()->name)->toBe('Nama Baru')
        ->and($member->fresh()->serial_number)->toBe($member->serial_number);
});

it('menghapus panitia beserta fotonya', function () {
    Storage::disk('local')->put('committee-photos/a.jpg', 'foto');
    $member = CommitteeMember::factory()->create(['photo_path' => 'committee-photos/a.jpg']);

    $this->actingAs($this->admin)
        ->delete(route('admin.committee.destroy', $member))
        ->assertRedirect(route('admin.committee.index'));

    expect(CommitteeMember::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing('committee-photos/a.jpg');
});

it('mencetak kartu panitia seukuran 80 × 124 mm', function () {
    CommitteeMember::factory()->count(2)->create();

    $response = $this->actingAs($this->admin)->get(route('admin.committee.print', ['mode' => 'single']));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toMatch('/MediaBox \[0(\.0+)? 0(\.0+)? 226\.7\d* 351\.4\d*\]/');
});

it('mencetak lembar A4 kartu panitia terpilih', function () {
    $members = CommitteeMember::factory()->count(3)->create();

    $response = $this->actingAs($this->admin)->get(route('admin.committee.print', ['mode' => 'sheet', 'ids' => [$members[0]->id, $members[2]->id]]));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toMatch('/MediaBox \[0(\.0+)? 0(\.0+)? 595\.28\d* 841\.89\d*\]/');
});

it('membatasi cetak 60 kartu sekaligus', function () {
    CommitteeMember::factory()->count(61)->create();

    $this->actingAs($this->admin)
        ->from(route('admin.committee.index'))
        ->get(route('admin.committee.print', ['mode' => 'sheet']))
        ->assertRedirect(route('admin.committee.index'))
        ->assertSessionHasErrors(['ids' => 'Maksimal 60 kartu sekali cetak. Pilih panitia yang akan dicetak.']);
});

it('memberi pesan bila belum ada panitia untuk dicetak', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.committee.print', ['mode' => 'single']))
        ->assertRedirect(route('admin.committee.index'))
        ->assertInertiaFlash('toast.type', 'warning')
        ->assertInertiaFlash('toast.message', 'Belum ada panitia untuk dicetak.');
});

it('memberi pesan bila template panitia tidak aktif', function () {
    CommitteeMember::factory()->create();
    Template::query()->where('applies_to', TemplateTarget::Panitia)->update(['is_active' => false]);

    $this->actingAs($this->admin)
        ->get(route('admin.committee.print', ['mode' => 'single']))
        ->assertRedirect(route('admin.committee.index'))
        ->assertInertiaFlash('toast.type', 'warning')
        ->assertInertiaFlash('toast.message', 'Template ID Card Panitia belum aktif. Aktifkan di halaman Template.');
});

it('data panitia tidak memengaruhi data gudep', function () {
    $before = $this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('page')['props'];

    CommitteeMember::factory()->count(3)->create();

    $after = $this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('page')['props'];

    expect(Member::query()->count())->toBe(0)
        ->and(collect($after)->except(['errors', 'flash', 'auth'])->toArray())
        ->toBe(collect($before)->except(['errors', 'flash', 'auth'])->toArray())
        ->and(Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia))->not->toBeNull();
});
