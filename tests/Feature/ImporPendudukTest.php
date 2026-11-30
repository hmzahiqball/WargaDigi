<?php

namespace Tests\Feature;

use App\Models\Keluarga;
use App\Models\MasterRt;
use App\Models\Pejabat;
use App\Models\Penduduk;
use App\Models\User;
use App\Services\Keluarga\ImporPenduduk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Import Penduduk tingkat RW (1 baris = 1 orang, RT per baris) dan Kepengurusan yang
 * ditautkan lewat penduduk_id (pengurus tidak wajib punya NIK).
 */
class ImporPendudukTest extends TestCase
{
    use RefreshDatabase;

    private MasterRt $rt01;

    private MasterRt $rt02;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Admin Aplikasi', 'Admin RW', 'Ketua RW', 'Ketua RT', 'Warga'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        $this->rt01 = MasterRt::create(['kode_rt' => '01', 'nama_rt' => 'RT 01']);
        $this->rt02 = MasterRt::create(['kode_rt' => '02', 'nama_rt' => 'RT 02']);
    }

    private function akun(string $peran, string $username, ?MasterRt $rt = null): User
    {
        $u = User::create(['username' => $username, 'role' => $peran, 'status_akun' => 'Active', 'password' => 'password123', 'rt_id' => $rt?->id]);
        $u->syncRoles([$peran]);

        return $u;
    }

    /** @param array<int, array<int, string>> $baris [RT, No KK, Nama, Hubungan, NIK, WA, Alamat, Status] */
    private function fileExcel(array $baris): UploadedFile
    {
        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet();
        $sheet->fromArray(ImporPenduduk::KOLOM, null, 'A1');
        foreach ($baris as $i => $b) {
            foreach (array_values($b) as $k => $nilai) {
                $sheet->setCellValueExplicit(chr(65 + $k).($i + 2), $nilai, DataType::TYPE_STRING);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'pdd').'.xlsx';
        (new Xlsx($ss))->save($path);

        return new UploadedFile($path, 'penduduk.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function dataContoh(): array
    {
        return [
            // KK A, RT 01: kepala + istri tanpa NIK (calon bendahara).
            ['01', '3217000000000101', 'Ahmad Zaki', 'Kepala Keluarga', '3217000000001011', '081200000101', 'Jl. Mawar 1', 'Tetap'],
            ['1', '3217000000000101', 'Dewi Sartika', 'istri', '', '', '', ''],
            // KK B, RT 02, warga tidak tetap.
            ['02', '3217000000000102', 'Dedi Mulyadi', 'Kepala Keluarga', '', '0812-0000-0102', 'Perum Asri B2', 'Tidak Tetap'],
            ['02', '3217000000000102', 'Siti Rahma', 'Anak', '', '', '', ''],
        ];
    }

    public function test_template_berisi_kolom_dan_pilihan(): void
    {
        $this->actingAs($this->akun('Admin RW', 'adminrw'))->get(route('rw.penduduk.impor.template'))
            ->assertOk()->assertDownload('template-import-penduduk.xlsx');

        $sheet = app(ImporPenduduk::class)->template()->getSheet(0);
        $this->assertSame(ImporPenduduk::KOLOM, $sheet->rangeToArray('A1:H1')[0]);
        $this->assertSame(DataValidation::TYPE_LIST, $sheet->getCell('A9')->getDataValidation()->getType());
        $this->assertSame('"01,02"', $sheet->getCell('A9')->getDataValidation()->getFormula1());
        $this->assertStringContainsString('Kepala Keluarga', $sheet->getCell('D9')->getDataValidation()->getFormula1());
        $this->assertSame('"Tetap,Tidak Tetap"', $sheet->getCell('H9')->getDataValidation()->getFormula1());
    }

    public function test_pratinjau_mengelompokkan_per_kk_dan_memeriksa_aturan(): void
    {
        Keluarga::create(['no_kk' => '3217000000000999', 'alamat' => 'Lama', 'rt_id' => $this->rt01->id, 'status_warga' => 'tetap', 'status_aktivasi' => 'Active', 'no_wa' => '081299990000']);
        $file = $this->fileExcel(array_merge($this->dataContoh(), [
            // KK tanpa kepala.
            ['01', '3217000000000103', 'Tanpa Kepala', 'Anak', '', '', '', ''],
            // KK dua kepala + RT campur.
            ['01', '3217000000000104', 'Kepala Satu', 'Kepala Keluarga', '', '081200000104', 'Jl. A', 'Tetap'],
            ['02', '3217000000000104', 'Kepala Dua', 'Kepala Keluarga', '', '081200000105', 'Jl. A', 'Tetap'],
            // RT tidak ada, NIK ganda dengan baris 2, WA kepala kosong, KK sudah terdaftar.
            ['09', '3217000000000106', 'RT Salah', 'Kepala Keluarga', '3217000000001011', '', 'Jl. B', 'Tetap'],
            ['01', '3217000000000999', 'KK Lama', 'Kepala Keluarga', '', '081200000107', 'Jl. C', 'Tetap'],
        ]));

        $p = $this->actingAs($this->akun('Admin RW', 'adminrw'))->post(route('rw.penduduk.impor.pratinjau'), ['file' => $file])
            ->assertOk()->assertSee('data-testid="pratinjau-impor-penduduk"', false)->viewData('pratinjau');

        $kk = collect($p['kk'])->keyBy('no_kk');
        $this->assertSame(2, $p['kk_valid']);
        $this->assertTrue($kk['3217000000000101']['valid']);
        $this->assertCount(2, $kk['3217000000000101']['anggota']);
        $this->assertSame('01', $kk['3217000000000101']['anggota'][1]['rt'], 'RT "1" dikenali sebagai RT 01.');
        $this->assertSame('Istri', $kk['3217000000000101']['anggota'][1]['hubungan']);
        $this->assertTrue($kk['3217000000000102']['valid']);
        $this->assertSame('081200000102', $kk['3217000000000102']['anggota'][0]['no_wa']);
        $this->assertContains('KK ini belum punya baris Kepala Keluarga.', $kk['3217000000000103']['error']);
        $this->assertContains('KK ini punya lebih dari satu Kepala Keluarga.', $kk['3217000000000104']['error']);
        $this->assertContains('Baris dalam satu KK memakai RT yang berbeda.', $kk['3217000000000104']['error']);
        $salah = $kk['3217000000000106']['anggota'][0]['error'];
        $this->assertContains('RT 09 tidak terdaftar.', $salah);
        $this->assertStringContainsString('NIK ganda dengan baris 2', implode(' ', $salah));
        $this->assertContains('No WhatsApp wajib diisi untuk Kepala Keluarga (dipakai untuk masuk).', $salah);
        $this->assertContains('No KK sudah terdaftar.', $kk['3217000000000999']['anggota'][0]['error']);
        $this->assertSame(1, Keluarga::count(), 'Pratinjau tidak menyimpan apa pun.');
    }

    public function test_simpan_mendaftarkan_kk_ke_rt_masing_masing(): void
    {
        $admin = $this->akun('Admin RW', 'adminrw');
        $p = $this->actingAs($admin)->post(route('rw.penduduk.impor.pratinjau'), ['file' => $this->fileExcel($this->dataContoh())])->viewData('pratinjau');
        $this->actingAs($admin)->post(route('rw.penduduk.impor.simpan'), ['kunci' => $p['kunci']])
            ->assertRedirect(route('rw.penduduk.impor'))->assertSessionHas('hasil_impor_penduduk');

        $hasil = session('hasil_impor_penduduk');
        $this->assertCount(2, $hasil['disimpan']);
        $this->assertSame(4, Penduduk::count());

        $a = Keluarga::where('no_kk', '3217000000000101')->firstOrFail();
        $this->assertSame($this->rt01->id, $a->rt_id);
        $this->assertSame('3217000000001011', $a->nik_kepala_keluarga);
        $this->assertSame('Jl. Mawar 1, RT 001/RW 021, Kel. Tanimulya, Kec. Ngamprah, Kabupaten Bandung Barat, Jawa Barat', $a->alamatLengkap());
        $this->assertSame(['Ahmad Zaki', 'Dewi Sartika'], $a->anggota()->orderBy('nama_lengkap')->pluck('nama_lengkap')->all());
        $this->assertNull(Penduduk::where('nama_lengkap', 'Dewi Sartika')->value('nik'));
        $this->assertSame('Ahmad Zaki', $a->akunPemegang()->penduduk->nama_lengkap);

        $b = Keluarga::where('no_kk', '3217000000000102')->firstOrFail();
        $this->assertSame($this->rt02->id, $b->rt_id);
        $this->assertSame('tidak_tetap', $b->status_warga);
        $this->assertNull($b->alamat);
        $this->assertSame('Perum Asri B2', $b->alamat_domisili);

        // Tampil di Manajemen Penduduk RT masing-masing.
        $ketua01 = $this->akun('Ketua RT', 'ketuart01', $this->rt01);
        $this->actingAs($ketua01)->get(route('rt.penduduk.index'))->assertOk()
            ->assertSee('Ahmad Zaki')->assertDontSee('Dedi Mulyadi');

        // Kunci pratinjau sekali pakai; daftar link hanya untuk pengimpor.
        $this->actingAs($admin)->post(route('rw.penduduk.impor.simpan'), ['kunci' => $p['kunci']])->assertSessionHasErrors('file');
        $this->actingAs($admin)->get(route('rw.penduduk.impor.link', $hasil['kunci_hasil']))->assertOk()->assertDownload();
        $this->actingAs($this->akun('Admin Aplikasi', 'superadmin'))->get(route('rw.penduduk.impor.link', $hasil['kunci_hasil']))->assertNotFound();
    }

    public function test_hak_akses_import(): void
    {
        $this->actingAs($this->akun('Admin RW', 'adminrw'))->get(route('rw.penduduk.impor'))->assertOk()->assertSee('data-testid="form-impor-penduduk"', false);
        $this->actingAs($this->akun('Admin Aplikasi', 'superadmin'))->get(route('rw.penduduk.impor'))->assertOk();

        foreach ([['Ketua RW', 'ketuarw'], ['Ketua RT', 'ketuart'], ['Warga', 'warga']] as [$peran, $username]) {
            $this->actingAs($this->akun($peran, $username, $this->rt01))->get(route('rw.penduduk.impor'))->assertRedirect();
            $this->actingAs(User::where('username', $username)->first())
                ->post(route('rw.penduduk.impor.pratinjau'), ['file' => $this->fileExcel($this->dataContoh())])->assertRedirect();
        }
        $this->assertSame(0, Keluarga::count());

        // Tombol hanya untuk Admin RW di Manajemen Penduduk RW.
        $this->actingAs(User::where('username', 'adminrw')->first())->get(route('rw.penduduk.index'))->assertSee('data-testid="btn-impor-penduduk"', false);
        $this->actingAs(User::where('username', 'ketuarw')->first())->get(route('rw.penduduk.index'))->assertDontSee('data-testid="btn-impor-penduduk"', false);
    }

    public function test_alur_kepengurusan_setelah_reset_untuk_pengurus_tanpa_nik(): void
    {
        $super = $this->akun('Admin Aplikasi', 'superadmin');
        $this->actingAs($super)->get(route('admin.pejabat.index'))->assertOk()->assertSee('data-testid="pejabat-belum-ada-penduduk"', false);

        // 1) Superadmin mengimpor penduduk.
        $p = $this->actingAs($super)->post(route('rw.penduduk.impor.pratinjau'), ['file' => $this->fileExcel($this->dataContoh())])->viewData('pratinjau');
        $this->actingAs($super)->post(route('rw.penduduk.impor.simpan'), ['kunci' => $p['kunci']])->assertSessionHas('hasil_impor_penduduk');

        // 2) Menetapkan pejabat: Dedi (Ketua RW, tanpa NIK) dan Dewi (Bendahara RT 01, tanpa NIK).
        $dedi = Penduduk::where('nama_lengkap', 'Dedi Mulyadi')->firstOrFail();
        $dewi = Penduduk::where('nama_lengkap', 'Dewi Sartika')->firstOrFail();
        $this->actingAs($super)->post(route('admin.pejabat.store'), ['jabatan' => 'ketua_rw', 'penduduk_id' => $dedi->id, 'mulai_menjabat' => '2026-01-01'])
            ->assertSessionHas('success');
        $this->actingAs($super)->post(route('admin.pejabat.store'), ['jabatan' => 'bendahara_rt', 'rt_id' => $this->rt01->id, 'penduduk_id' => $dewi->id, 'mulai_menjabat' => '2026-01-01'])
            ->assertSessionHas('success');
        $this->assertSame('Dedi Mulyadi', Pejabat::namaKetuaRw());
        $this->assertSame('Dewi Sartika', Pejabat::namaPada('bendahara_rt', $this->rt01->id));
        $this->assertNull(Pejabat::aktif()->where('jabatan', 'ketua_rw')->value('penduduk_nik'));

        // 3) Akun Ketua RW untuk penduduk tanpa NIK lewat "Ambil dari warga". Dedi kepala keluarga,
        //    jadi sudah punya akun warga hasil import yang belum aktif: akun itu diambil alih.
        $akunImpor = User::where('penduduk_id', $dedi->id)->firstOrFail();
        $this->assertSame('Unverified', $akunImpor->status_akun);
        $this->actingAs($super)->get(route('admin.manajemen-hak-akses'))->assertOk()->assertSee('akun warga belum aktif');
        $this->actingAs($super)->post(route('admin.manajemen-hak-akses.pengurus.store'), [
            'sumber' => 'warga', 'penduduk_id' => $dedi->id, 'username' => 'dedimulyadi',
            'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => ['Ketua RW'],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $akun = User::where('username', 'dedimulyadi')->firstOrFail();
        $this->assertSame($akunImpor->id, $akun->id, 'Akun warga hasil import dipakai, bukan akun kedua.');
        $this->assertSame(1, User::where('penduduk_id', $dedi->id)->count());
        $this->assertSame($dedi->id, $akun->penduduk_id);
        $this->assertNull($akun->nik);
        $this->assertSame('Active', $akun->status_akun);
        $this->assertNull($akun->activation_token);
        $this->assertEqualsCanonicalizing(['Ketua RW', 'Warga'], $akun->roleNames());
        $this->post(route('logout'));
        $this->post(route('login'), ['login' => 'dedimulyadi', 'password' => 'password123']);
        $this->assertAuthenticatedAs($akun);
        $this->post(route('logout'));

        // Dewi (istri, belum punya akun) dibuatkan akun baru sebagai Op Keuangan RT 01.
        $this->actingAs($super)->post(route('admin.manajemen-hak-akses.pengurus.store'), [
            'sumber' => 'warga', 'penduduk_id' => $dewi->id, 'username' => 'dewisartika', 'rt_id' => $this->rt01->id,
            'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => ['Op Keuangan RT'],
        ])->assertSessionHasNoErrors();
        $this->assertSame($dewi->id, User::where('username', 'dewisartika')->value('penduduk_id'));

        // Peran Ketua RT ditolak untuk penduduk yang bukan pejabat Ketua RT aktif.
        $siti = Penduduk::where('nama_lengkap', 'Siti Rahma')->firstOrFail();
        $this->actingAs($super)->post(route('admin.manajemen-hak-akses.pengurus.store'), [
            'sumber' => 'warga', 'penduduk_id' => $siti->id, 'username' => 'sitirahma', 'rt_id' => $this->rt02->id,
            'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => ['Ketua RT'],
        ])->assertSessionHasErrors('roles');
    }
}
