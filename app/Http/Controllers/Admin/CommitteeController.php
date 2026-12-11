<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Committee\ImportCommittee;
use App\Actions\Committee\SaveCommitteeMember;
use App\Enums\TemplateTarget;
use App\Enums\TemplateType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCommitteeMemberRequest;
use App\Models\ActivityLog;
use App\Models\CommitteeMember;
use App\Models\Template;
use App\Services\Files\PrivateFileService;
use App\Services\Pdf\RenderSubject;
use App\Services\Pdf\TemplateRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Data panitia perkemahan dan cetak ID Card panitia (latar merah). Kartu
 * dirender langsung dari template panitia aktif saat dicetak.
 */
class CommitteeController extends Controller
{
    /** Batas kartu per PDF agar render tidak melewati batas waktu server. */
    public const PRINT_LIMIT = 60;

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $members = CommitteeMember::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('position', 'like', "%{$search}%")))
            ->orderBy('name')
            ->get();

        $template = Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia);

        return Inertia::render('admin/committee/index', [
            'members' => $members->map(fn (CommitteeMember $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'position' => $member->position,
                'gender' => $member->gender->value,
                'gender_label' => $member->gender->label(),
                'serial_number' => $member->serial_number,
                'has_photo' => $member->photo_path !== null,
                'photo_url' => $member->photo_path ? route('admin.committee.photo', ['committeeMember' => $member->id, 'v' => substr(md5($member->photo_path), 0, 8)]) : null,
            ])->values(),
            'total' => CommitteeMember::query()->count(),
            'search' => $search,
            'template' => $template ? ['name' => $template->name] : null,
            'maxUploadMb' => (int) round(config('camp.max_photo_kb') / 1024),
            'printLimit' => self::PRINT_LIMIT,
            'importMaxRows' => ImportCommittee::MAX_ROWS,
        ]);
    }

    public function store(SaveCommitteeMemberRequest $request, SaveCommitteeMember $save): RedirectResponse
    {
        $member = $save->handle(null, $this->data($request), $this->uploadedPhoto($request));

        ActivityLog::record('committee.created', $member, ['name' => $member->name], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Panitia {$member->name} ditambahkan."]);

        return to_route('admin.committee.index');
    }

    public function update(SaveCommitteeMemberRequest $request, CommitteeMember $committeeMember, SaveCommitteeMember $save): RedirectResponse
    {
        $member = $save->handle($committeeMember, $this->data($request), $this->uploadedPhoto($request));

        ActivityLog::record('committee.updated', $member, ['name' => $member->name], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data panitia disimpan.']);

        return to_route('admin.committee.index');
    }

    public function destroy(Request $request, CommitteeMember $committeeMember, PrivateFileService $files): RedirectResponse
    {
        $photo = $committeeMember->photo_path;
        $committeeMember->delete();
        $files->delete($photo);

        ActivityLog::record('committee.deleted', $committeeMember, ['name' => $committeeMember->name], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Panitia {$committeeMember->name} dihapus."]);

        return to_route('admin.committee.index');
    }

    public function photo(CommitteeMember $committeeMember, PrivateFileService $files): StreamedResponse
    {
        abort_unless($files->exists($committeeMember->photo_path), 404);

        /** @var string $path */
        $path = $committeeMember->photo_path;

        return $files->inline($path, 'foto-'.Str::slug($committeeMember->name).'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    public function print(Request $request, TemplateRenderer $renderer): HttpResponse|RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['single', 'sheet'])],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
        ]);
        $mode = $data['mode'] ?? 'single';

        $members = CommitteeMember::query()
            ->when(! empty($data['ids']), fn ($query) => $query->whereIn('id', $data['ids']))
            ->orderBy('name')
            ->get();

        if ($members->isEmpty()) {
            return $this->warn('Belum ada panitia untuk dicetak.');
        }

        if ($members->count() > self::PRINT_LIMIT) {
            throw ValidationException::withMessages([
                'ids' => 'Maksimal '.self::PRINT_LIMIT.' kartu sekali cetak. Pilih panitia yang akan dicetak.',
            ]);
        }

        $template = Template::activeForTarget(TemplateType::IdCard, TemplateTarget::Panitia);

        if ($template === null) {
            return $this->warn('Template ID Card Panitia belum aktif. Aktifkan di halaman Template.');
        }

        $subjects = $members->map(fn (CommitteeMember $member) => RenderSubject::fromCommittee($member))->all();
        $name = 'id-card-panitia'.($mode === 'sheet' ? '-a4' : '').'.pdf';

        return $renderer->pdf($template, array_values($subjects), $mode)->stream($name);
    }

    /** @return array{name: string, position: string, gender: string} */
    private function data(SaveCommitteeMemberRequest $request): array
    {
        /** @var array{name: string, position: string, gender: string} $data */
        $data = $request->safe()->only(['name', 'position', 'gender']);

        return $data;
    }

    private function uploadedPhoto(Request $request): ?UploadedFile
    {
        $photo = $request->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    private function warn(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'warning', 'message' => $message]);

        return to_route('admin.committee.index');
    }
}
