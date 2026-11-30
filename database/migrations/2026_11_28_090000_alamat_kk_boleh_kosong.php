<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KK hasil Import Excel hanya membawa alamat domisili; alamat sesuai KK dilengkapi warga
 * sendiri lewat Ajukan Perubahan KK. Karena itu keluarga.alamat boleh kosong.
 * Migrasi aditif: tidak ada data yang diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('keluarga', function (Blueprint $t) {
            $t->text('alamat')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Kolom tidak disempitkan kembali karena KK tanpa alamat sesuai KK mungkin sudah ada.
    }
};
