<?php

namespace App\Services\Keluarga;

use App\Models\Keluarga;
use App\Models\Penduduk;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Mendaftarkan satu keluarga (KK) baru beserta anggotanya dan akun Warga untuk pemegang akun.
 * Dipakai form Tambah Keluarga dan Import KK oleh Ketua RT.
 *
 * Akun dibuat berstatus Unverified dengan token aktivasi sekali pakai; warga menetapkan
 * username dan password sendiri lewat link aktivasi. Akun dihubungkan ke penduduk lewat
 * penduduk_id, sehingga NIK boleh kosong.
 */
class PendaftaranKeluarga
{
    /**
     * @param  array<string, mixed>  $keluarga  kolom tabel keluarga (no_kk, alamat, no_wa, ...)
     * @param  array<int, array<string, mixed>>  $anggota  kolom tabel penduduk per anggota
     * @param  int  $pemegangIdx  index anggota yang menjadi pemegang akun
     * @return array{keluarga: Keluarga, akun: User, token: string}
     */
    public function daftarkan(array $keluarga, array $anggota, int $pemegangIdx, string $rtId, string $statusWarga): array
    {
        return DB::transaction(function () use ($keluarga, $anggota, $pemegangIdx, $rtId, $statusWarga) {
            $kepala = collect($anggota)->firstWhere('status_hubungan_keluarga', 'Kepala Keluarga');

            $kk = Keluarga::create(array_merge($keluarga, [
                'nik_kepala_keluarga' => filled($kepala['nik'] ?? null) ? $kepala['nik'] : null,
                'pemilik_rumah' => (bool) ($keluarga['pemilik_rumah'] ?? false),
                'status_warga' => $statusWarga,
                'rt_id' => $rtId,
                'status_aktivasi' => 'Unverified',
            ]));

            $pemegang = null;
            foreach ($anggota as $i => $data) {
                $penduduk = Penduduk::create(array_merge($data, [
                    'keluarga_id' => $kk->id,
                    'kewarganegaraan' => $data['kewarganegaraan'] ?? 'WNI',
                    'status_warga' => in_array($data['status_warga'] ?? null, ['tetap', 'tidak_tetap'], true)
                        ? $data['status_warga'] : $statusWarga,
                ]));
                if ($i === $pemegangIdx) {
                    $pemegang = $penduduk;
                }
            }

            $kk->update(['pemegang_akun_id' => $pemegang->id, 'nik_pemegang_akun' => $pemegang->nik]);

            $token = Str::random(40);
            $akun = new User;
            $akun->fill([
                'penduduk_id' => $pemegang->id,
                // Username sementara unik; warga menetapkan username final saat aktivasi.
                'username' => 'warga_'.Str::lower(Str::random(12)),
                'role' => 'Warga',
                // Password sementara acak; warga menetapkan sendiri saat aktivasi.
                'password' => Str::random(32),
                'status_akun' => 'Unverified',
                'activation_token' => $token,
                'activation_token_created_at' => now(),
                'rt_id' => $rtId,
            ]);
            $akun->save();

            try {
                Role::findOrCreate('Warga', 'web');
                $akun->syncRoles(['Warga']);
            } catch (\Throwable $e) {
                // Tabel permission belum ada (mis. instalasi awal): kolom role tetap terisi.
            }

            return ['keluarga' => $kk, 'akun' => $akun, 'token' => $token];
        });
    }
}
