<?php

namespace App\Actions\Committee;

use App\Models\CommitteeMember;
use App\Services\Files\PrivateFileService;
use App\Services\SerialNumberService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Tambah atau ubah panitia. Panitia baru langsung mendapat nomor seri
 * `LT2-<tahun>-PNT-0001` yang tetap selamanya; foto lama dihapus setelah
 * foto baru tersimpan.
 */
class SaveCommitteeMember
{
    public function __construct(
        private readonly PrivateFileService $files,
        private readonly SerialNumberService $serials,
    ) {}

    /**
     * @param  array{name: string, position: string, gender: string}  $data  sudah tervalidasi
     */
    public function handle(?CommitteeMember $member, array $data, ?UploadedFile $photo = null): CommitteeMember
    {
        $newPhotoPath = $photo ? $this->files->store($photo, 'committee-photos') : null;

        try {
            return DB::transaction(function () use ($member, $data, $newPhotoPath) {
                if ($member === null) {
                    $next = $this->serials->nextCommittee();
                    $member = (new CommitteeMember)->forceFill(['serial_number' => $next['serial'], 'sequence' => $next['sequence']]);
                }

                $oldPhotoPath = $member->photo_path;

                $member->fill([
                    'name' => $data['name'],
                    'position' => $data['position'],
                    'gender' => $data['gender'],
                ]);

                if ($newPhotoPath !== null) {
                    $member->photo_path = $newPhotoPath;
                }

                $member->save();

                if ($newPhotoPath !== null && $oldPhotoPath !== null) {
                    DB::afterCommit(fn () => $this->files->delete($oldPhotoPath));
                }

                return $member;
            });
        } catch (\Throwable $exception) {
            $this->files->delete($newPhotoPath);

            throw $exception;
        }
    }
}
