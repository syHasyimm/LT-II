<?php

namespace App\Services\Templates;

use App\Enums\TemplateTarget;
use App\Enums\TemplateType;
use App\Models\Template;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Template bawaan. ID Card meniru desain FigCraft ("03 · ID Card & Sertifikat"),
 * sertifikat memakai desain Canva "Piagam Penghargaan" Kwarran Kepenuhan.
 * Latar disimpan tanpa lapisan dinamis (resources/templates), posisi field
 * dikonversi dari piksel desain ke mm.
 */
class DefaultTemplates
{
    /** Buat template bawaan bila belum ada satu pun template. */
    public static function install(): void
    {
        if (Template::query()->exists()) {
            return;
        }

        foreach (self::definitions() as $definition) {
            self::create($definition);
        }
    }

    /**
     * Hapus semua template sertifikat lama beserta gambar latarnya, lalu pasang
     * sertifikat bawaan sebagai satu-satunya template sertifikat aktif.
     * Tidak melakukan apa-apa bila belum ada template sertifikat sama sekali
     * (instalasi baru memakai install()).
     *
     * @return int jumlah template lama yang dihapus
     */
    public static function replaceCertificates(): int
    {
        $old = Template::query()->where('type', TemplateType::Certificate)->get();

        if ($old->isEmpty()) {
            return 0;
        }

        $disk = Storage::disk((string) config('camp.private_disk'));

        foreach ($old as $template) {
            if ($template->background_path && $disk->exists($template->background_path)) {
                $disk->delete($template->background_path);
            }

            // generated_files.template_id otomatis menjadi null (nullOnDelete).
            $template->delete();
        }

        foreach (self::definitions() as $definition) {
            if ($definition['type'] === TemplateType::Certificate) {
                self::create($definition);
            }
        }

        return $old->count();
    }

    /**
     * Ubah ukuran semua template ID Card ke ukuran di config('camp.id_card_mm').
     * Posisi dan ukuran field diskalakan sebanding (termasuk hasil editan admin),
     * ukuran font dan radius memakai skala terkecil agar tetap muat, dan QR
     * tetap persegi. Template yang sudah berukuran benar dilewati.
     *
     * @return int jumlah template yang diubah
     */
    public static function resizeIdCards(): int
    {
        $card = config('camp.id_card_mm');
        $width = (float) $card['width'];
        $height = (float) $card['height'];
        $changed = 0;

        foreach (Template::query()->where('type', TemplateType::IdCard)->get() as $template) {
            if (abs($template->width_mm - $width) < 0.01 && abs($template->height_mm - $height) < 0.01) {
                continue;
            }

            $sx = $width / $template->width_mm;
            $sy = $height / $template->height_mm;
            $s = min($sx, $sy);

            $fields = array_map(function (array $field) use ($sx, $sy, $s) {
                $field['x'] = round($field['x'] * $sx, 2);
                $field['y'] = round($field['y'] * $sy, 2);

                if (($field['kind'] ?? null) === 'qr') {
                    $field['w'] = $field['h'] = round($field['w'] * $s, 2);
                } else {
                    $field['w'] = round($field['w'] * $sx, 2);
                    $field['h'] = round($field['h'] * $sy, 2);
                }

                foreach (['size', 'radius'] as $key) {
                    if (isset($field[$key]) && is_numeric($field[$key])) {
                        $field[$key] = round($field[$key] * $s, 2);
                    }
                }

                return $field;
            }, $template->fields);

            $template->forceFill(['width_mm' => $width, 'height_mm' => $height, 'fields' => $fields])->save();
            $changed++;
        }

        return $changed;
    }

    /**
     * Pasang template ID Card panitia (latar merah) pada instalasi yang sudah
     * punya template tetapi belum punya template panitia. Instalasi kosong
     * memakai install().
     *
     * @return bool true bila template panitia dibuat
     */
    public static function installCommitteeTemplate(): bool
    {
        if (! Template::query()->exists()) {
            return false;
        }

        $exists = Template::query()
            ->where('type', TemplateType::IdCard)
            ->where('applies_to', TemplateTarget::Panitia)
            ->exists();

        if ($exists) {
            return false;
        }

        foreach (self::definitions() as $definition) {
            if ($definition['applies_to'] === TemplateTarget::Panitia) {
                self::create($definition);
            }
        }

        return true;
    }

    /** @param  array<string, mixed>  $definition */
    private static function create(array $definition): Template
    {
        $background = $definition['background'];
        unset($definition['background']);

        $path = 'templates/'.Str::uuid().'.png';
        Storage::disk((string) config('camp.private_disk'))->put($path, (string) file_get_contents(resource_path("templates/{$background}")));

        return Template::query()->create([...$definition, 'background_path' => $path, 'is_active' => true]);
    }

    /** @return list<array<string, mixed>> */
    public static function definitions(): array
    {
        $card = config('camp.id_card_mm');
        $certificate = config('camp.certificate_mm');

        return [
            [
                'type' => TemplateType::IdCard,
                'applies_to' => TemplateTarget::Peserta,
                'name' => 'ID Card Peserta 2026',
                'background' => 'idcard-pramuka.png',
                'width_mm' => $card['width'],
                'height_mm' => $card['height'],
                'fields' => self::idCardFields(roleBg: '#A51C24', roleColor: '#E8CF8A'),
            ],
            [
                'type' => TemplateType::IdCard,
                'applies_to' => TemplateTarget::Pembina,
                'name' => 'ID Card Pembina 2026',
                'background' => 'idcard-pramuka.png',
                'width_mm' => $card['width'],
                'height_mm' => $card['height'],
                'fields' => self::idCardFields(roleBg: '#C9A24A', roleColor: '#3E070B'),
            ],
            [
                'type' => TemplateType::IdCard,
                'applies_to' => TemplateTarget::Panitia,
                'name' => 'ID Card Panitia 2026',
                'background' => 'idcard-panitia.png',
                'width_mm' => $card['width'],
                'height_mm' => $card['height'],
                'fields' => self::committeeFields(),
            ],
            [
                'type' => TemplateType::Certificate,
                'applies_to' => TemplateTarget::All,
                'name' => 'Sertifikat Kwarran Kepenuhan 2026',
                'background' => 'sertifikat.png',
                'width_mm' => $certificate['width'],
                'height_mm' => $certificate['height'],
                'fields' => self::certificateFields(),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function idCardFields(string $roleBg, string $roleColor): array
    {
        return [
            self::photo('Foto', x: 24, y: 22.36, w: 32, h: 39.87, radius: 3.39, border: '#C9A24A'),
            self::text('Nama', '{nama}', x: 3.88, y: 66.62, w: 72.25, h: 6.81, font: 'display', weight: 700, size: 14.4),
            self::text('Peran', '{peran}', x: 21.57, y: 75.86, w: 36.84, h: 6.32, size: 6.8, weight: 700, color: $roleColor, uppercase: true, letterSpacing: 0.12, bg: $roleBg, radius: 3.16),
            self::text('Nama gudep', '{gudep}', x: 3.88, y: 85.59, w: 72.25, h: 4.38, size: 9.6, weight: 700),
            self::text('Asal sekolah', '{sekolah} · {alamat}', x: 3.88, y: 90.45, w: 72.25, h: 3.5, size: 7.6, color: '#7A6A65'),
            self::text('Nomor seri', '{nomor_seri}', x: 5.34, y: 111.35, w: 43.64, h: 4.62, font: 'mono', weight: 700, size: 11.1, color: '#E8CF8A', align: 'left', letterSpacing: 0.04),
            self::qr('QR verifikasi', x: 60.61, y: 105.04, size: 15.52),
        ];
    }

    /**
     * Kartu panitia: tata letak sama dengan ID Card peserta, pita peran
     * berisi jabatan, dan baris gudep/sekolah diganti keterangan panitia.
     *
     * @return list<array<string, mixed>>
     */
    public static function committeeFields(): array
    {
        return array_map(function (array $field) {
            $content = match ($field['label']) {
                'Peran' => '{jabatan}',
                'Nama gudep' => 'Panitia Perkemahan',
                'Asal sekolah' => 'Kwarran Kepenuhan',
                default => null,
            };

            return $content === null ? $field : [...$field, 'content' => $content];
        }, self::idCardFields(roleBg: '#FFFFFF', roleColor: '#A51C24'));
    }

    /**
     * Sertifikat "Piagam Penghargaan" Kwarran Kepenuhan: nomor, keterangan
     * lomba, tanda tangan, dan stempel sudah tercetak di gambar latar
     * (2000 × 1414 px, ±6,73 px/mm). Hanya nama dan peran yang diisi,
     * masing-masing di tengah pita emasnya.
     *
     * @return list<array<string, mixed>>
     */
    private static function certificateFields(): array
    {
        return [
            self::text('Nama', '{nama}', x: 69.7, y: 70, w: 158, h: 21.5, font: 'raleway', weight: 500, size: 50, color: '#6A0F18'),
            self::text('Sebagai', '{sebagai}', x: 107.5, y: 108.2, w: 83, h: 21.5, font: 'raleway', weight: 500, size: 38, color: '#6A0F18'),
        ];
    }

    /** @return array<string, mixed> */
    public static function text(
        string $label,
        string $content,
        float $x,
        float $y,
        float $w,
        float $h,
        string $font = 'sans',
        int $weight = 400,
        bool $italic = false,
        float $size = 8,
        string $color = '#2A1416',
        string $align = 'center',
        bool $uppercase = false,
        float $letterSpacing = 0,
        ?string $bg = null,
        float $radius = 0,
    ): array {
        return [
            'id' => (string) Str::uuid(),
            'kind' => 'text',
            'label' => $label,
            'enabled' => true,
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
            'content' => $content,
            'font' => $font,
            'weight' => $weight,
            'italic' => $italic,
            'size' => $size,
            'color' => $color,
            'align' => $align,
            'uppercase' => $uppercase,
            'letter_spacing' => $letterSpacing,
            'bg' => $bg,
            'radius' => $radius,
            'border' => null,
        ];
    }

    /** @return array<string, mixed> */
    public static function photo(string $label, float $x, float $y, float $w, float $h, float $radius = 0, ?string $border = null): array
    {
        return [
            'id' => (string) Str::uuid(),
            'kind' => 'photo',
            'label' => $label,
            'enabled' => true,
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
            'radius' => $radius,
            'border' => $border,
        ];
    }

    /** @return array<string, mixed> */
    public static function qr(string $label, float $x, float $y, float $size): array
    {
        return [
            'id' => (string) Str::uuid(),
            'kind' => 'qr',
            'label' => $label,
            'enabled' => true,
            'x' => $x, 'y' => $y, 'w' => $size, 'h' => $size,
            'radius' => 1,
        ];
    }
}
