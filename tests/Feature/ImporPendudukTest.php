<?php

namespace Tests\Feature;

use App\Models\Keluarga;
use App\Models\MasterRt;
use App\Models\Pejabat;
use App\Models\Penduduk;
use App\Models\User;
use App\Services\Keluarga\ImporKeluarga;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Import KK tingkat RW: format sama dengan Import KK Ketua RT ditambah kolom RT di depan.
 * Juga alur Kepengurusan untuk pengurus tanpa NIK (penghubung penduduk_id).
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

    /** @param array<int, array<int, string>> $baris [RT, No KK, Nama, Alamat Domisili, No WA, Status] */
    private function fileExcel(array $baris): UploadedFile
    {
        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet();
        $sheet->fromArray(ImporKeluarga::kolom(true), null, 'A1');
        foreach ($baris as $i => $b) {
            foreach (array_values($b) as $k => $nilai) {
                $sheet->setCellValueExplicit(chr(65 + $k).($i + 2), $nilai, DataType::TYPE_STRING);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'kkrw').'.xlsx';
        (new Xlsx($ss))->save($path);

        return new UploadedFile($path, 'kk-rw.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function dataContoh(): array
    {
        return [
            ['01', '3217000000000101', 'Ahmad Zaki', 'Jl. Mawar 1', '081200000101', 'Tetap'],
            ['2', '3217000000000102', 'Dedi Mulyadi', 'Perum Asri B2', '0812-0000-0102', 'Tidak Tetap'],
        ];
    }

    public function test_template_sama_dengan_rt_ditambah_kolom_rt(): void
    {
        $this->actingAs($this->akun('Admin RW', 'adminrw'))->get(route('rw.penduduk.impor.template'))
            ->assertOk()->assertDownload('template-import-kk-rw.xlsx');

        $sheet = app(ImporKeluarga::class)->template(true)->getSheet(0);
        $this->assertSame(['RT', 'No KK', 'Nama Kepala Keluarga', 'Alamat Domisili', 'No WhatsApp', 'Status Warga'], $sheet->rangeToArray('A1:F1')[0]);
        $this->assertSame(array_slice($sheet->rangeToArray('A1:F1')[0], 1), ImporKeluarga::KOLOM, 'Kolom selain RT sama persis dengan template RT.');
        $this->assertSame(DataValidation::TYPE_LIST, $sheet->getCell('A9')->getDataValidation()->getType());
        $this->assertSame('"01,02"', $sheet->getCell('A9')->getDataValidation()->getFormula1());
        $this->assertSame('"Tetap,Tidak Tetap"', $sheet->getCell('F9')->getDataValidation()->getFormula1());

        // Template RT tetap tanpa kolom RT.
        $rt = app(ImporKeluarga::class)->template()->getSheet(0);
        $this->assertSame(ImporKeluarga::KOLOM, $rt->rangeToArray('A1:E1')[0]);
    }

    public function test_pratinjau_memeriksa_rt_dan_aturan_yang_sama(): void
    {
        $file = $this->fileExcel(array_merge($this->dataContoh(), [
            ['', '3217000000000103', 'Tanpa RT', 'Jl. A', '081200000103', 'Tetap'],
            ['09', '3217000000000104', 'RT Salah', 'Jl. B', '081200000104', 'Tetap'],
            ['01', '3217000000000101', 'KK Ganda', 'Jl. C', '081200000105', 'Tetap'],
        ]));

        $p = $this->actingAs($this->akun('Admin RW', 'adminrw'))->post(route('rw.penduduk.impor.pratinjau'), ['file' => $file])
            ->assertOk()->assertSee('data-testid="pratinjau-impor-penduduk"', false)->viewData('pratinjau');

        $baris = collect($p['baris'])->keyBy('nomor');
        $this->assertSame(2, $p['valid']);
        $this->assertSame('01', $baris[2]['rt']);
        $this->assertSame('02', $baris[3]['rt'], 'RT "2" dikenali sebagai RT 02.');
        $this->assertSame('081200000102', $baris[3]['no_wa']);
        $this->assertContains('RT wajib dipilih.', $baris[4]['error']);
        $this->assertContains('RT 09 tidak terdaftar.', $baris[5]['error']);
        $this->assertStringContainsString('ganda dengan baris 2', implode(' ', $baris[6]['error']));
        $this->assertSame(0, Keluarga::count(), 'Pratinjau tidak menyimpan apa pun.');
    }

    public function test_simpan_mendaftarkan_kk_ke_rt_masing_masing(): void
    {
        $admin = $this->akun('Admin RW', 'adminrw');
        $p = $this->actingAs($admin)->post(route('rw.penduduk.impor.pratinjau'), ['file' => $this->fileExcel($this->dataContoh())])->viewData('pratinjau');
        $this->actingAs($admin)->post(route('rw.penduduk.impor.simpan'), ['kunci' => $p['kunci']])
            ->assertRedirect(route('rw.penduduk.impor'))->assertSessionHas('hasil_impor_penduduk');

        $hasil = session('hasil_impor_penduduk');
        $this->assertCount(2, $hasil['disimpan']);

        $a = Keluarga::where('no_kk', '3217000000000101')->firstOrFail();
        $this->assertSame($this->rt01->id, $a->rt_id);
        $this->assertSame('Jl. Mawar 1, RT 001/RW 021, Kel. Tanimulya, Kec. Ngamprah, Kabupaten Bandung Barat, Jawa Barat', $a->alamatLengkap());
        $this->assertSame('Ahmad Zaki', $a->akunPemegang()->penduduk->nama_lengkap);

        $b = Keluarga::where('no_kk', '3217000000000102')->firstOrFail();
        $this->assertSame($this->rt02->id, $b->rt_id);
        $this->assertSame('tidak_tetap', $b->status_warga);
        $this->assertNull($b->alamat);

        // Tampil di Manajemen Penduduk RT masing-masing.
        $this->actingAs($this->akun('Ketua RT', 'ketuart01', $this->rt01))->get(route('rt.penduduk.index'))->assertOk()
            ->assertSee('Ahmad Zaki')->assertDontSee('Dedi Mulyadi');

        // Kunci pratinjau sekali pakai; daftar link hanya untuk pengimpor; kunci RW tidak berlaku di RT.
        $this->actingAs($admin)->post(route('rw.penduduk.impor.simpan'), ['kunci' => $p['kunci']])->assertSessionHasErrors('file');
        $this->actingAs($admin)->get(route('rw.penduduk.impor.link', $hasil['kunci_hasil']))->assertOk()->assertDownload();
        $this->actingAs($this->akun('Admin Aplikasi', 'superadmin'))->get(route('rw.penduduk.impor.link', $hasil['kunci_hasil']))->assertNotFound();
    }

    public function test_kunci_pratinjau_rw_tidak_bisa_dipakai_di_import_rt(): void
    {
        $admin = $this->akun('Admin RW', 'adminrw');
        $admin->forceFill(['rt_id' => $this->rt01->id])->save();
        $admin->syncRoles(['Admin RW', 'Ketua RT']);
        $p = $this->actingAs($admin)->withSession([User::ACTIVE_ROLE_SESSION_KEY => 'Admin RW'])
            ->post(route('rw.penduduk.impor.pratinjau'), ['file' => $this->fileExcel($this->dataContoh())])->viewData('pratinjau');

        $this->actingAs($admin)->withSession([User::ACTIVE_ROLE_SESSION_KEY => 'Ketua RT'])
            ->post(route('rt.keluarga.impor.simpan'), ['kunci' => $p['kunci']])->assertSessionHasErrors('file');
        $this->assertSame(0, Keluarga::count());
    }

    public function test_hak_akses_import(): void
    {
        $this->actingAs($this->akun('Admin RW', 'adminrw'))->get(route('rw.penduduk.impor'))->assertOk()->assertSee('data-testid="form-impor-penduduk"', false);
        $this->actingAs($this->akun('Admin Aplikasi', 'superadmin'))->get(route('rw.penduduk.impor'))->assertOk();

        foreach ([['Ketua RW', 'ketuarw'], ['Ketua RT', 'ketuart'], ['Warga', 'warga']] as [$peran, $username]) {
            $u = $this->akun($peran, $username, $this->rt01);
            $this->actingAs($u)->get(route('rw.penduduk.impor'))->assertRedirect();
            $this->actingAs($u)->post(route('rw.penduduk.impor.pratinjau'), ['file' => $this->fileExcel($this->dataContoh())])->assertRedirect();
        }
        $this->assertSame(0, Keluarga::count());

        $this->actingAs(User::where('username', 'adminrw')->first())->get(route('rw.penduduk.index'))->assertSee('data-testid="btn-impor-penduduk"', false);
        $this->actingAs(User::where('username', 'ketuarw')->first())->get(route('rw.penduduk.index'))->assertDontSee('data-testid="btn-impor-penduduk"', false);
    }

    public function test_alur_kepengurusan_setelah_reset_untuk_pengurus_tanpa_nik(): void
    {
        $super = $this->akun('Admin Aplikasi', 'superadmin');
        $this->actingAs($super)->get(route('admin.pejabat.index'))->assertOk()->assertSee('data-testid="pejabat-belum-ada-penduduk"', false);

        // 1) Superadmin mengimpor KK.
        $p = $this->actingAs($super)->post(route('rw.penduduk.impor.pratinjau'), ['file' => $this->fileExcel($this->dataContoh())])->viewData('pratinjau');
        $this->actingAs($super)->post(route('rw.penduduk.impor.simpan'), ['kunci' => $p['kunci']])->assertSessionHas('hasil_impor_penduduk');

        // 2) Menetapkan Dedi (tanpa NIK) sebagai Ketua RW.
        $dedi = Penduduk::where('nama_lengkap', 'Dedi Mulyadi')->firstOrFail();
        $this->assertNull($dedi->nik);
        $this->actingAs($super)->post(route('admin.pejabat.store'), ['jabatan' => 'ketua_rw', 'penduduk_id' => $dedi->id, 'mulai_menjabat' => '2026-01-01'])
            ->assertSessionHas('success');
        $this->assertSame('Dedi Mulyadi', Pejabat::namaKetuaRw());

        // 3) Akun Ketua RW lewat "Ambil dari warga": akun warga hasil import yang belum aktif diambil alih.
        $akunImpor = User::where('penduduk_id', $dedi->id)->firstOrFail();
        $this->assertSame('Unverified', $akunImpor->status_akun);
        $this->actingAs($super)->get(route('admin.manajemen-hak-akses'))->assertOk()->assertSee('akun warga belum aktif');
        $this->actingAs($super)->post(route('admin.manajemen-hak-akses.pengurus.store'), [
            'sumber' => 'warga', 'penduduk_id' => $dedi->id, 'username' => 'dedimulyadi',
            'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => ['Ketua RW'],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $akun = User::where('username', 'dedimulyadi')->firstOrFail();
        $this->assertSame($akunImpor->id, $akun->id, 'Akun warga hasil import dipakai, bukan akun kedua.');
        $this->assertSame('Active', $akun->status_akun);
        $this->assertNull($akun->activation_token);
        $this->assertEqualsCanonicalizing(['Ketua RW', 'Warga'], $akun->roleNames());
        $this->post(route('logout'));
        $this->post(route('login'), ['login' => 'dedimulyadi', 'password' => 'password123']);
        $this->assertAuthenticatedAs($akun);
        $this->post(route('logout'));

        // Peran Ketua RT ditolak untuk penduduk yang bukan pejabat Ketua RT aktif.
        $zaki = Penduduk::where('nama_lengkap', 'Ahmad Zaki')->firstOrFail();
        $this->actingAs($super)->post(route('admin.manajemen-hak-akses.pengurus.store'), [
            'sumber' => 'warga', 'penduduk_id' => $zaki->id, 'username' => 'ahmadzaki', 'rt_id' => $this->rt01->id,
            'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => ['Ketua RT'],
        ])->assertSessionHasErrors('roles');
    }
}
