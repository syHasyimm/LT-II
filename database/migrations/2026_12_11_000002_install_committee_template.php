<?php

use App\Services\Templates\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;

/**
 * Pasang template "ID Card Panitia 2026" (latar merah) bila belum ada.
 * Instalasi baru sudah mendapatkannya lewat DefaultTemplates::install().
 */
return new class extends Migration
{
    public function up(): void
    {
        DefaultTemplates::installCommitteeTemplate();
    }

    public function down(): void
    {
        // Template panitia dibiarkan; hapus lewat halaman Template bila perlu.
    }
};
