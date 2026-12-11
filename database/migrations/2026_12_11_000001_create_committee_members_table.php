<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Panitia perkemahan: penerima ID Card panitia, terpisah dari anggota gudep. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('position', 60);
            $table->string('gender', 1);
            $table->string('photo_path')->nullable();
            $table->string('serial_number', 40)->unique();
            $table->unsignedInteger('sequence');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('committee_members');
    }
};
