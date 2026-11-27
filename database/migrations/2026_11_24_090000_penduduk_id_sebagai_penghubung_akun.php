<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NIK tidak lagi wajib (alasan keamanan data KTP). Karena itu penghubung antar data tidak boleh
 * lagi memakai NIK:
 * - users.penduduk_id     : akun -> data penduduk (menggantikan users.nik = penduduk.nik),
 * - keluarga.pemegang_akun_id : penduduk pemegang akun keluarga (menggantikan nik_pemegang_akun),
 * - umkm_usaha.user_id    : pemilik usaha (menggantikan umkm_usaha.nik = users.nik).
 * Kolom NIK lama tetap ada (boleh kosong) dan diisi bila NIK diketahui.
 * Data diri yang wajib lewat formulir dibuat boleh kosong di database agar KK hasil impor
 * (hanya No KK, nama kepala keluarga, alamat, No WA) dapat disimpan dan dilengkapi kemudian.
 * Migrasi ini aditif: tidak ada data yang dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        // FK yang merujuk/memakai kolom NIK dilepas sementara agar kolomnya bisa diubah.
        Schema::table('pejabat', fn (Blueprint $t) => $t->dropForeign('pejabat_penduduk_nik_foreign'));
        Schema::table('surat_pengajuans', fn (Blueprint $t) => $t->dropForeign('surat_pengajuans_nik_foreign'));
        Schema::table('umkm_usaha', fn (Blueprint $t) => $t->dropForeign('umkm_usaha_nik_foreign'));

        Schema::table('penduduk', function (Blueprint $t) {
            $t->string('nik', 16)->nullable()->change();
            $t->enum('jenis_kelamin', ['L', 'P'])->nullable()->change();
            $t->string('tempat_lahir', 50)->nullable()->change();
            $t->date('tanggal_lahir')->nullable()->change();
            $t->string('agama', 20)->nullable()->change();
            $t->string('pekerjaan', 50)->nullable()->change();
            $t->string('status_perkawinan', 20)->nullable()->change();
        });
        Schema::table('keluarga', function (Blueprint $t) {
            $t->string('nik_kepala_keluarga', 16)->nullable()->change();
            $t->foreignUuid('pemegang_akun_id')->nullable()->after('nik_pemegang_akun')
                ->constrained('penduduk')->nullOnDelete();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignUuid('penduduk_id')->nullable()->unique()->after('nik')
                ->constrained('penduduk')->nullOnDelete();
        });
        Schema::table('umkm_usaha', function (Blueprint $t) {
            $t->string('nik')->nullable()->change();
            $t->foreignUuid('user_id')->nullable()->after('nik')->constrained('users')->cascadeOnDelete();
        });

        Schema::table('pejabat', fn (Blueprint $t) => $t->foreign('penduduk_nik')->references('nik')->on('penduduk')->cascadeOnUpdate()->cascadeOnDelete());
        Schema::table('surat_pengajuans', fn (Blueprint $t) => $t->foreign('nik')->references('nik')->on('penduduk')->cascadeOnUpdate()->cascadeOnDelete());
        Schema::table('umkm_usaha', fn (Blueprint $t) => $t->foreign('nik')->references('nik')->on('users')->cascadeOnUpdate()->cascadeOnDelete());

        // Isi penghubung baru dari data NIK yang sudah ada.
        DB::statement('UPDATE users u JOIN penduduk p ON p.nik = u.nik SET u.penduduk_id = p.id WHERE u.nik IS NOT NULL');
        DB::statement('UPDATE keluarga k JOIN penduduk p ON p.nik = COALESCE(k.nik_pemegang_akun, k.nik_kepala_keluarga) AND p.keluarga_id = k.id SET k.pemegang_akun_id = p.id');
        DB::statement('UPDATE umkm_usaha m JOIN users u ON u.nik = m.nik SET m.user_id = u.id WHERE m.nik IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('umkm_usaha', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->dropForeign(['penduduk_id']);
            $t->dropUnique(['penduduk_id']);
            $t->dropColumn('penduduk_id');
        });
        Schema::table('keluarga', function (Blueprint $t) {
            $t->dropConstrainedForeignId('pemegang_akun_id');
        });
        // Kolom tidak disempitkan kembali karena data tanpa NIK/data diri mungkin sudah ada.
    }
};
