<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Committee\ImportCommittee;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Import\SpreadsheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Shuchkin\SimpleXLSXGen;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Impor panitia dari Excel/CSV beserta template unduhannya. */
class CommitteeImportController extends Controller
{
    public function template(): StreamedResponse
    {
        $header = fn (string $label) => '<style bgcolor="#7A1219" color="#FFFFFF"><b>'.$label.'</b></style>';
        $max = ImportCommittee::MAX_ROWS;

        $xlsx = SimpleXLSXGen::create('Template Impor Panitia')
            ->addSheet([[$header('Nama'), $header('Jabatan'), $header('Jenis Kelamin')]], 'Panitia')
            ->freezePanes('A2')
            ->setColWidth(1, 34)
            ->setColWidth(2, 26)
            ->setColWidth(3, 16)
            ->addSheet([
                ['<b>Petunjuk impor panitia</b>'],
                [''],
                ['1. Isi sheet "Panitia" mulai baris ke-2, satu baris per panitia. Jangan ubah judul kolom.'],
                ['2. Jabatan: misalnya Ketua Panitia, Sekretaris, Seksi Acara, Pembina. Jabatan tercetak di pita ID Card.'],
                ['3. Jenis Kelamin: tulis Laki-laki atau Perempuan (boleh juga L / P).'],
                ["4. Maksimal {$max} baris per file. Panitia dengan nama dan jabatan yang sudah ada dilewati."],
                ['5. Foto diunggah satu per satu setelah impor. Panitia tanpa foto memakai gambar pembina putra/putri.'],
                ['6. Simpan sebagai .xlsx (atau .csv), lalu unggah di halaman Panitia → Impor dari Excel.'],
                [''],
                ['<b>Contoh</b>'],
                ['<b>Nama</b>', '<b>Jabatan</b>', '<b>Jenis Kelamin</b>'],
                ['Budi Santoso', 'Seksi Acara', 'Laki-laki'],
                ['Siti Aminah', 'Sekretaris', 'Perempuan'],
            ], 'Petunjuk')
            ->setColWidth(1, 34)
            ->setColWidth(2, 26)
            ->setColWidth(3, 16);

        $content = (string) $xlsx;

        return response()->streamDownload(fn () => print ($content), 'template-impor-panitia.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function store(Request $request, ImportCommittee $import): RedirectResponse
    {
        $request->validate(
            ['file' => ['required', 'file', 'max:1024', 'extensions:xlsx,csv,txt']],
            ['file.extensions' => 'Format file harus .xlsx atau .csv.', 'file.max' => 'Ukuran file maksimal 1 MB.'],
            ['file' => 'file impor'],
        );

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $report = $import->handle(SpreadsheetReader::rows($file));

        /** @var User $user */
        $user = $request->user();
        ActivityLog::record('committee.imported', $user, ['added' => $report['added'], 'skipped' => count($report['skipped'])], $user);

        Inertia::flash('import', $report);
        Inertia::flash('toast', $report['added'] > 0
            ? ['type' => 'success', 'message' => "{$report['added']} panitia berhasil diimpor.".($report['skipped'] !== [] ? ' '.count($report['skipped']).' baris dilewati.' : '')]
            : ['type' => 'warning', 'message' => 'Tidak ada panitia yang diimpor. Periksa baris yang dilewati.']);

        return to_route('admin.committee.index');
    }
}
