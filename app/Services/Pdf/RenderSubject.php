<?php

namespace App\Services\Pdf;

use App\Enums\Gender;
use App\Enums\MemberRole;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Services\Files\PrivateFileService;

/** Data satu penerima ID Card / Sertifikat untuk dirender ke template. */
final readonly class RenderSubject
{
    /**
     * @param  array<string, string>  $values  nilai placeholder, misalnya ['nama' => '…']
     */
    public function __construct(
        public array $values,
        public ?string $photoDataUri,
        public string $qrContent,
    ) {}

    public static function fromMember(Member $member, string $serial): self
    {
        $gudep = $member->gudep;
        $isPembina = $member->role === MemberRole::Pembina;
        $group = $member->group?->label();

        return new self(
            values: [
                'nama' => $member->name,
                'peran' => $isPembina ? 'Pembina Pendamping' : "Peserta · Regu {$group}",
                'peran_lengkap' => $isPembina ? 'Pembina Pendamping' : "Peserta Regu {$group}",
                // Peran singkat untuk pita "Sebagai" di sertifikat.
                'sebagai' => $member->role->label(),
                'gudep' => $gudep->name,
                'sekolah' => $gudep->institution,
                'npsn' => $gudep->npsn ?? '',
                'penanggung_jawab' => $gudep->pic_name ?? '',
                'alamat' => $gudep->address ?? '',
                // Alias lama agar template tersimpan yang memakai {kwartir} tetap terisi.
                'kwartir' => $gudep->address ?? '',
                'nomor_seri' => $serial,
                'tahun' => (string) config('camp.event_year'),
            ],
            photoDataUri: self::photo($member),
            qrContent: route('verify.show', $serial),
        );
    }

    /** Data kartu panitia: pita berisi jabatan, foto atau vektor sesuai jenis kelamin. */
    public static function fromCommittee(CommitteeMember $member): self
    {
        return new self(
            values: self::committeeValues($member->name, $member->position, $member->serial_number),
            photoDataUri: self::committeePhoto($member),
            qrContent: route('verify.show', $member->serial_number),
        );
    }

    /** Data contoh untuk pratinjau template panitia. */
    public static function sampleCommittee(string $serial = 'LT2-2026-PNT-0001'): self
    {
        return new self(
            values: self::committeeValues('Budi Santoso', 'Seksi Acara', $serial),
            photoDataUri: self::committeeVector(Gender::L),
            qrContent: route('verify.show', $serial),
        );
    }

    /** Vektor pembina pramuka putra/putri sebagai data URI PNG (dompdf tidak andal merender SVG). */
    public static function committeeVector(Gender $gender): string
    {
        $file = $gender === Gender::P ? 'vektor-pembina-putri.png' : 'vektor-pembina-putra.png';

        return 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path("templates/{$file}")));
    }

    /** @return array<string, string> */
    private static function committeeValues(string $name, string $position, string $serial): array
    {
        return [
            'nama' => $name,
            'jabatan' => $position,
            'peran' => $position,
            'peran_lengkap' => $position,
            'sebagai' => $position,
            'gudep' => 'Panitia Perkemahan',
            'sekolah' => 'Kwarran Kepenuhan',
            'npsn' => '',
            'penanggung_jawab' => '',
            'alamat' => '',
            'kwartir' => '',
            'nomor_seri' => $serial,
            'tahun' => (string) config('camp.event_year'),
        ];
    }

    private static function committeePhoto(CommitteeMember $member): string
    {
        return self::fileDataUri($member->photo_path) ?? self::committeeVector($member->gender);
    }

    /** Data contoh untuk pratinjau template tanpa anggota. */
    public static function sample(string $serial = 'LT2-2026-ID-0021'): self
    {
        return new self(
            values: [
                'nama' => 'Aisyah Putri Ramadhani',
                'peran' => 'Peserta · Regu Putri',
                'peran_lengkap' => 'Peserta Regu Putri',
                'sebagai' => 'Peserta',
                'gudep' => 'Gudep 07.041',
                'sekolah' => 'SMPN 3 Sleman',
                'npsn' => '20404123',
                'penanggung_jawab' => 'Drs. Sumarno, M.Pd.',
                'alamat' => 'Jl. Magelang KM 5, Sleman',
                'kwartir' => 'Jl. Magelang KM 5, Sleman',
                'nomor_seri' => $serial,
                'tahun' => (string) config('camp.event_year'),
            ],
            photoDataUri: null,
            qrContent: route('verify.show', $serial),
        );
    }

    private static function photo(Member $member): ?string
    {
        return self::fileDataUri($member->photo_path);
    }

    private static function fileDataUri(?string $path): ?string
    {
        $files = app(PrivateFileService::class);

        if ($path === null || ! $files->exists($path)) {
            return null;
        }

        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$mime};base64,".base64_encode($files->get($path));
    }

    public function interpolate(string $content): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', fn ($match) => $this->values[$match[1]] ?? $match[0], $content);
    }
}
