<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kepengurusan (pejabat) ditautkan ke penduduk lewat penduduk_id, bukan NIK, sehingga
 * pengurus tidak wajib punya NIK (sejalan dengan NIK opsional). Kolom penduduk_nik tetap
 * ada sebagai salinan (boleh kosong). Migrasi aditif: data pejabat lama ditautkan dari NIK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pejabat', function (Blueprint $t) {
            $t->dropForeign('pejabat_penduduk_nik_foreign');
        });
        Schema::table('pejabat', function (Blueprint $t) {
            $t->string('penduduk_nik', 16)->nullable()->change();
            $t->foreignUuid('penduduk_id')->nullable()->after('rt_id')->constrained('penduduk')->cascadeOnDelete();
            $t->foreign('penduduk_nik')->references('nik')->on('penduduk')->cascadeOnUpdate()->nullOnDelete();
        });

        DB::statement('UPDATE pejabat j JOIN penduduk p ON p.nik = j.penduduk_nik SET j.penduduk_id = p.id WHERE j.penduduk_nik IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('pejabat', function (Blueprint $t) {
            $t->dropConstrainedForeignId('penduduk_id');
        });
        // Kolom penduduk_nik tidak disempitkan kembali: pejabat tanpa NIK mungkin sudah ada.
    }
};
