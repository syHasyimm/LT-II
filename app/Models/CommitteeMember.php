<?php

namespace App\Models;

use App\Enums\Gender;
use Carbon\CarbonImmutable;
use Database\Factories\CommitteeMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Panitia perkemahan yang menerima ID Card panitia. Bukan pengguna sistem
 * dan tidak terikat ke gudep. Nomor seri diberikan saat dibuat dan tidak
 * pernah berubah (lihat SaveCommitteeMember).
 *
 * @property int $id
 * @property string $name
 * @property string $position
 * @property Gender $gender
 * @property string|null $photo_path
 * @property string $serial_number
 * @property int $sequence
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'position', 'gender', 'photo_path'])]
class CommitteeMember extends Model
{
    /** @use HasFactory<CommitteeMemberFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'sequence' => 'integer',
        ];
    }
}
