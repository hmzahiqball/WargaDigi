<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\MasterRtSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Akun uji coba di UserSeeder (dipakai DemoSeeder) dapat dipakai masuk dengan peran yang benar. */
class AkunUjiCobaSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_akun_uji_coba_bisa_masuk_dengan_peran_yang_benar(): void
    {
        $this->seed([RoleSeeder::class, MasterRtSeeder::class, UserSeeder::class]);

        $akun = [
            // username, password, peran, kode RT (null = tingkat RW)
            ['sitiaminah',  'password',   'Admin RW',       null],
            ['dedimulyadi', 'password',   'Ketua RW',       null],
            ['sitirahma',   'password',   'Op Keuangan RW', null],
            ['ahmadzaki',   'password',   'Ketua RT',       '01'],
            ['andisaputra', 'password',   'Op Konten RT',   '01'],
            ['dewisartika', 'password',   'Op Keuangan RT', '01'],
            ['budisantoso', 'warga_pass', 'Warga',          '03'],
        ];

        foreach ($akun as [$username, $sandi, $peran, $kodeRt]) {
            $user = User::where('username', $username)->first();
            $this->assertNotNull($user, "Akun {$username} belum dibuat seeder.");
            $this->assertSame('Active', $user->status_akun);
            $this->assertSame([$peran], $user->roleNames(), "Peran {$username} salah.");
            $this->assertSame($kodeRt, $user->rt?->kode_rt, "RT {$username} salah.");

            $this->post(route('login'), ['login' => $username, 'password' => $sandi]);
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'));
            $this->assertGuest();
        }

        // Kata sandi lama budisantoso tidak berlaku lagi.
        $this->post(route('login'), ['login' => 'budisantoso', 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_seeder_aman_dijalankan_ulang(): void
    {
        $this->seed([RoleSeeder::class, MasterRtSeeder::class, UserSeeder::class]);
        $jumlah = User::count();

        $this->seed(UserSeeder::class);

        $this->assertSame($jumlah, User::count());
        $this->assertSame(1, User::where('username', 'sitiaminah')->count());
    }
}
