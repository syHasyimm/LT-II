<?php

use App\Services\Templates\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;

/**
 * Ganti template sertifikat lama (desain FigCraft) dengan desain
 * "Piagam Penghargaan" Kwarran Kepenuhan. Sertifikat yang sudah pernah
 * dibuat perlu di-generate ulang agar memakai desain baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        DefaultTemplates::replaceCertificates();
    }

    public function down(): void
    {
        // Template lama tidak dipulihkan.
    }
};
