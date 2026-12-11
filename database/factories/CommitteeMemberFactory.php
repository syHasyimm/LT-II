<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\CommitteeMember;
use App\Services\SerialNumberService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<CommitteeMember>
 */
class CommitteeMemberFactory extends Factory
{
    public function definition(): array
    {
        $gender = fake()->randomElement(Gender::cases());

        return [
            'name' => fake()->name($gender === Gender::L ? 'male' : 'female'),
            'position' => 'Seksi Acara',
            'gender' => $gender,
            'photo_path' => null,
        ];
    }

    public function configure(): static
    {
        // Nomor seri tidak masuk fillable: diisi lewat penghitung yang sama dengan aplikasi.
        return $this->afterMaking(function (CommitteeMember $member) {
            if (! $member->serial_number) {
                $next = DB::transaction(fn () => app(SerialNumberService::class)->nextCommittee());
                $member->forceFill(['serial_number' => $next['serial'], 'sequence' => $next['sequence']]);
            }
        });
    }
}
