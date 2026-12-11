<?php

namespace App\Actions\Committee;

use App\Enums\Gender;
use App\Models\CommitteeMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Impor panitia dari Excel/CSV. Kolom dikenali dari judulnya (urutan bebas):
 * Nama, Jabatan, Jenis Kelamin. Baris valid ditambahkan beserta nomor
 * serinya; baris tidak valid atau ganda dilaporkan beserta alasannya.
 * Foto diunggah satu per satu setelah impor.
 */
class ImportCommittee
{
    public const MAX_ROWS = 100;

    private const COLUMNS = [
        'name' => ['nama', 'namalengkap', 'namapanitia'],
        'position' => ['jabatan', 'posisi', 'seksi'],
        'gender' => ['jeniskelamin', 'jk', 'lp', 'gender', 'kelamin'],
    ];

    public function __construct(private readonly SaveCommitteeMember $save) {}

    /**
     * @param  list<list<string>>  $rows  baris mentah dari SpreadsheetReader
     * @return array{added: int, skipped: list<array{row: int, name: string, reason: string}>}
     */
    public function handle(array $rows): array
    {
        [$headerIndex, $columns] = $this->locateHeader($rows);

        $candidates = [];

        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            $values = array_map(fn (int $column) => trim((string) ($row[$column] ?? '')), $columns);

            if (implode('', $values) === '') {
                continue;
            }

            $candidates[] = ['row' => $index + 1, ...$values];
        }

        if ($candidates === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada data panitia di file. Isi mulai baris di bawah judul kolom.']);
        }

        $skipped = [];

        $added = DB::transaction(function () use ($candidates, &$skipped) {
            $seen = CommitteeMember::query()->get(['name', 'position'])
                ->mapWithKeys(fn (CommitteeMember $member) => [$this->identity($member->name, $member->position) => true])
                ->all();
            $added = 0;

            foreach ($candidates as $position => $candidate) {
                $name = Str::squish($candidate['name']);
                $jabatan = Str::squish($candidate['position']);
                $skip = function (string $reason) use (&$skipped, $candidate, $name): void {
                    $skipped[] = ['row' => $candidate['row'], 'name' => $name, 'reason' => $reason];
                };

                if ($position >= self::MAX_ROWS) {
                    $skip('Melebihi batas '.self::MAX_ROWS.' baris per impor.');

                    continue;
                }

                $gender = $this->gender($candidate['gender']);
                $reason = match (true) {
                    $name === '' => 'Nama wajib diisi.',
                    mb_strlen($name) > 120 => 'Nama maksimal 120 karakter.',
                    $jabatan === '' => 'Jabatan wajib diisi.',
                    mb_strlen($jabatan) > 60 => 'Jabatan maksimal 60 karakter.',
                    $gender === null => 'Jenis kelamin tidak dikenali.',
                    isset($seen[$this->identity($name, $jabatan)]) => 'Panitia dengan nama dan jabatan ini sudah ada.',
                    default => null,
                };

                if ($reason !== null) {
                    $skip($reason);

                    continue;
                }

                $this->save->handle(null, ['name' => $name, 'position' => $jabatan, 'gender' => $gender->value]);
                $seen[$this->identity($name, $jabatan)] = true;
                $added++;
            }

            return $added;
        });

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * Cari baris judul kolom di 10 baris pertama.
     *
     * @param  list<list<string>>  $rows
     * @return array{0: int, 1: array{name: int, position: int, gender: int}}
     */
    private function locateHeader(array $rows): array
    {
        foreach (array_slice($rows, 0, 10) as $index => $row) {
            $columns = [];
            $keys = array_map(fn ($cell) => $this->letters((string) $cell), $row);

            // Tiap kolom dicocokkan dengan judul yang persis sama atau berawalan
            // alias ("Jenis Kelamin (L/P)", "Jabatan Panitia"). Kecocokan persis
            // menang, lalu alias terpanjang, agar "Nama Sekolah" tidak mengalahkan
            // "Nama Lengkap".
            foreach (self::COLUMNS as $field => $aliases) {
                $best = null;
                $bestScore = 0;

                foreach ($keys as $column => $key) {
                    if ($key === '' || in_array($column, $columns, true)) {
                        continue;
                    }

                    foreach ($aliases as $alias) {
                        $score = $key === $alias ? 1000 : (str_starts_with($key, $alias) ? strlen($alias) : 0);

                        if ($score > $bestScore) {
                            [$best, $bestScore] = [$column, $score];
                        }
                    }
                }

                if ($best !== null) {
                    $columns[$field] = $best;
                }
            }

            if (isset($columns['name'], $columns['position'], $columns['gender'])) {
                return [$index, ['name' => $columns['name'], 'position' => $columns['position'], 'gender' => $columns['gender']]];
            }
        }

        throw ValidationException::withMessages([
            'file' => 'Judul kolom tidak dikenali. Gunakan template impor: Nama, Jabatan, Jenis Kelamin.',
        ]);
    }

    private function gender(string $value): ?Gender
    {
        return match ($this->letters($value)) {
            'l', 'lk', 'lakilaki', 'laki', 'pria', 'putra', 'pa' => Gender::L,
            'p', 'perempuan', 'wanita', 'putri', 'pi', 'pr' => Gender::P,
            default => null,
        };
    }

    private function letters(string $value): string
    {
        return preg_replace('/[^a-z]/', '', Str::lower(Str::ascii($value))) ?? '';
    }

    private function identity(string $name, string $position): string
    {
        return Str::lower(Str::squish($name)).'|'.Str::lower(Str::squish($position));
    }
}
