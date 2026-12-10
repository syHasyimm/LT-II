<?php

use App\Services\Templates\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;

/**
 * Ubah ukuran ID Card dari 55 × 85 mm menjadi 80 × 124 mm. Field template
 * yang sudah ada diskalakan sebanding. ID Card yang sudah pernah dibuat perlu
 * di-generate ulang agar memakai ukuran baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        DefaultTemplates::resizeIdCards();
    }

    public function down(): void
    {
        // Ukuran lama tidak dipulihkan.
    }
};
