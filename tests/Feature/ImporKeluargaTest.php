<?php

namespace Tests\Feature;

use App\Models\Keluarga;
use App\Models\MasterRt;
use App\Models\Penduduk;
use App\Models\PengajuanSurat;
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
 * NIK opsional (penghubung akun = penduduk_id) dan Import KK via Excel oleh Ketua RT.
 */
class ImporKeluargaTest extends TestCase
{
    use RefreshDatabase;

    private MasterRt $rt;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Ketua RT', 'Warga'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        $this->rt = MasterRt::create(['kode_rt' => '03', 'nama_rt' => 'RT 03']);
    }

    private function ketuaRt(?MasterRt $rt = null, string $username = 'ketua_impor'): User
    {
        $user = User::create([
            'username' => $username, 'role' => 'Ketua RT', 'status_akun' => 'Active',
            'rt_id' => ($rt ?? $this->rt)->id, 'password' => 'password123',
        ]);
        $user->syncRoles(['Ketua RT']);

        return $user;
    }

    /** @param array<int, array<int, string>> $baris */
    private function fileExcel(array $baris): UploadedFile
    {
        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet();
        $sheet->fromArray(['No KK', 'Nama Kepala Keluarga', 'Alamat Domisili', 'No WhatsApp', 'Status Warga'], null, 'A1');
        foreach ($baris as $i => $b) {
            $r = $i + 2;
            $sheet->setCellValueExplicit("A{$r}", $b[0], DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", $b[1]);
            $sheet->setCellValue("C{$r}", $b[2]);
            $sheet->setCellValueExplicit("D{$r}", $b[3], DataType::TYPE_STRING);
            // Kolom Status Warga; bawaan "Tetap" bila tidak disebut pada data uji.
            $sheet->setCellValue("E{$r}", $b[4] ?? 'Tetap');
        }
        $path = tempnam(sys_get_temp_dir(), 'kk').'.xlsx';
        (new Xlsx($ss))->save($path);

        return new UploadedFile($path, 'data-kk.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function keluargaTerdaftar(string $noKk, string $noWa, ?string $nik = null): Keluarga
    {
        $k = Keluarga::create([
            'no_kk' => $noKk, 'nik_kepala_keluarga' => $nik, 'alamat' => 'Jl. Lama', 'rt_id' => $this->rt->id,
            'status_warga' => 'tetap', 'status_aktivasi' => 'Active', 'no_wa' => $noWa,
        ]);
        Penduduk::create(['keluarga_id' => $k->id, 'nik' => $nik, 'nama_lengkap' => 'Warga Lama', 'status_hubungan_keluarga' => 'Kepala Keluarga']);

        return $k;
    }

    public function test_template_bisa_diunduh(): void
    {
        $this->actingAs($this->ketuaRt())->get(route('rt.keluarga.impor.template'))
            ->assertOk()->assertDownload('template-import-kk.xlsx');

        // Kolom Status Warga berupa dropdown Tetap / Tidak Tetap.
        $sheet = app(ImporKeluarga::class)->template()->getSheet(0);
        $this->assertSame(['No KK', 'Nama Kepala Keluarga', 'Alamat Domisili', 'No WhatsApp', 'Status Warga'], $sheet->rangeToArray('A1:E1')[0]);
        $validasi = $sheet->getCell('E5')->getDataValidation();
        $this->assertSame(DataValidation::TYPE_LIST, $validasi->getType());
        $this->assertSame('"Tetap,Tidak Tetap"', $validasi->getFormula1());
    }

    public function test_pratinjau_memeriksa_setiap_baris(): void
    {
        $this->keluargaTerdaftar('3217000000000099', '081299990000');
        $file = $this->fileExcel([
            ['3217000000000001', 'Ahmad Baru', 'Jl. Melati 1', '0812 1111 0001'],
            ['3217000000000099', 'KK Sudah Ada', 'Jl. Melati 2', '081211110002'],
            ['12345', 'KK Pendek', 'Jl. Melati 3', '081211110003'],
            ['3217000000000001', 'KK Ganda', 'Jl. Melati 4', '081211110004'],
            ['3217000000000005', '', '', '+62 812-9999-0000'],
            ['3217000000000007', 'Status Kosong', 'Jl. Melati 7', '081211110007', ''],
            ['3217000000000008', 'Status Salah', 'Jl. Melati 8', '081211110008', 'Kontrak'],
            ['3217000000000009', 'Pendatang', 'Jl. Melati 9', '081211110009', 'tidak tetap'],
        ]);

        $res = $this->actingAs($this->ketuaRt())->post(route('rt.keluarga.impor.pratinjau'), ['file' => $file])
            ->assertOk()->assertSee('data-testid="pratinjau-impor"', false);
        $p = $res->viewData('pratinjau');

        $this->assertSame(2, $p['valid']);
        $this->assertSame(6, $p['error']);
        $baris = collect($p['baris'])->keyBy('nomor');
        $this->assertTrue($baris[2]['valid']);
        $this->assertSame('081211110001', $baris[2]['no_wa']);
        $this->assertContains('No KK sudah terdaftar.', $baris[3]['error']);
        $this->assertStringContainsString('16 digit', $baris[4]['error'][0]);
        $this->assertStringContainsString('ganda dengan baris 2', $baris[5]['error'][0]);
        $this->assertContains('Nama kepala keluarga wajib diisi.', $baris[6]['error']);
        $this->assertContains('No WhatsApp sudah dipakai KK lain.', $baris[6]['error']);
        $this->assertContains('Alamat domisili wajib diisi.', $baris[6]['error']);
        $this->assertContains('Status Warga wajib dipilih (Tetap atau Tidak Tetap).', $baris[7]['error']);
        $this->assertContains('Status Warga harus Tetap atau Tidak Tetap.', $baris[8]['error']);
        $this->assertTrue($baris[9]['valid']);
        $this->assertSame('Tidak Tetap', $baris[9]['status_label']);
        $this->assertSame('tidak_tetap', $baris[9]['status_warga']);
        $this->assertSame(1, Keluarga::count(), 'Pratinjau tidak menyimpan apa pun.');
    }

    public function test_simpan_membuat_kk_kepala_keluarga_tanpa_nik_dan_akun_tertaut(): void
    {
        $ketua = $this->ketuaRt();
        $p = $this->actingAs($ketua)->post(route('rt.keluarga.impor.pratinjau'), ['file' => $this->fileExcel([
            ['3217000000000001', 'Ahmad Baru', 'Jl. Melati 1', '081211110001'],
            ['3217000000000002', 'Siti Baru', 'Jl. Melati 2', '081211110002', 'Tidak Tetap'],
            ['salah', 'Baris Salah', 'Jl. Melati 3', '081211110003'],
        ])])->viewData('pratinjau');

        $this->actingAs($ketua)->post(route('rt.keluarga.impor.simpan'), ['kunci' => $p['kunci']])
            ->assertRedirect(route('rt.keluarga.impor'))->assertSessionHas('hasil_impor');

        $hasil = session('hasil_impor');
        $this->assertCount(2, $hasil['disimpan']);
        $this->assertStringContainsString('/aktivasi/t/', $hasil['disimpan'][0]['link']);

        $kk = Keluarga::where('no_kk', '3217000000000001')->firstOrFail();
        $this->assertSame($this->rt->id, $kk->rt_id);
        $this->assertSame('081211110001', $kk->no_wa);
        // Alamat dari file = alamat domisili. Warga tetap: alamat sesuai KK langsung terisi wilayah RW ini.
        $this->assertSame('Jl. Melati 1', $kk->alamat_domisili);
        $this->assertSame('Jl. Melati 1', $kk->alamat);
        $this->assertSame('tetap', $kk->status_warga);
        $this->assertSame(['021', 'Tanimulya', 'Ngamprah', 'Kabupaten Bandung Barat', 'Jawa Barat'], [$kk->rw, $kk->kelurahan, $kk->kecamatan, $kk->kabupaten, $kk->provinsi]);
        $this->assertSame('Jl. Melati 1, RT 003/RW 021, Kel. Tanimulya, Kec. Ngamprah, Kabupaten Bandung Barat, Jawa Barat', $kk->alamatLengkap());
        // Warga tidak tetap: alamat sesuai KK dikosongkan untuk dilengkapi warga.
        $kk2 = Keluarga::where('no_kk', '3217000000000002')->firstOrFail();
        $this->assertSame('tidak_tetap', $kk2->status_warga);
        $this->assertNull($kk2->alamat);
        $this->assertNull($kk2->rw);
        $this->assertNull($kk2->kelurahan);
        $this->assertSame('Jl. Melati 2', $kk2->alamat_domisili);
        $this->assertSame('tidak_tetap', $kk2->kepalaKeluarga->status_warga);
        $this->assertSame('Jl. Melati 2', $kk2->kepalaKeluarga->alamat_domisili);
        $kepala = $kk->kepalaKeluarga;
        $this->assertSame('Ahmad Baru', $kepala->nama_lengkap);
        $this->assertNull($kepala->nik);
        $this->assertFalse($kepala->isDataLengkap());
        $this->assertSame($kepala->id, $kk->pemegang_akun_id);

        $akun = $kk->akunPemegang();
        $this->assertNotNull($akun);
        $this->assertSame($kepala->id, $akun->penduduk_id);
        $this->assertNull($akun->nik);
        $this->assertSame('Unverified', $akun->status_akun);
        $this->assertTrue($akun->hasRole('Warga'));

        // Halaman hasil: daftar link dengan tombol kirim WA ke nomor masing-masing.
        $this->actingAs($ketua)->withSession(['hasil_impor' => $hasil])->get(route('rt.keluarga.impor'))
            ->assertOk()->assertSee('2 KK berhasil didaftarkan')->assertSee('wa.me/6281211110001', false)
            ->assertSee('data-testid="unduh-link-aktivasi"', false);

        // Profil keluarga dan halaman surat warga tetap terbuka walau NIK kosong.
        $akun->forceFill(['status_akun' => 'Active'])->save();
        $this->actingAs($akun)->get(route('warga.keluarga.index'))->assertOk()
            ->assertSee('Ahmad Baru')->assertSee('Belum diisi')->assertSee('data-testid="badge-data-belum-lengkap"', false)
            ->assertDontSee('data-testid="alamat-kk-belum-diisi"', false)->assertSee('RT 003/RW 021, Kel. Tanimulya');
        $this->actingAs($ketua)->get(route('rt.keluarga.show', $kk2->id))->assertOk()
            ->assertSee('data-testid="alamat-kk-belum-diisi"', false)->assertSee('Jl. Melati 2')->assertDontSee('RW 000');
        $this->actingAs($akun)->get(route('warga.surat.index'))->assertOk()->assertSee('data-testid="pemohon-belum-lengkap"', false);

        // Kunci pratinjau sekali pakai.
        $this->actingAs($ketua)->post(route('rt.keluarga.impor.simpan'), ['kunci' => $p['kunci']])
            ->assertSessionHasErrors('file');
        $this->assertSame(2, Keluarga::count());

        // Daftar link bisa diunduh oleh Ketua RT yang mengimpor saja.
        $this->actingAs($ketua)->get(route('rt.keluarga.impor.link', $hasil['kunci_hasil']))->assertOk()->assertDownload();
        $lain = $this->ketuaRt(MasterRt::create(['kode_rt' => '04', 'nama_rt' => 'RT 04']), 'ketua_lain');
        $this->actingAs($lain)->get(route('rt.keluarga.impor.link', $hasil['kunci_hasil']))->assertNotFound();
        $this->actingAs($lain)->post(route('rt.keluarga.impor.simpan'), ['kunci' => str_repeat('a', 32)])->assertSessionHasErrors('file');
    }

    public function test_hanya_ketua_rt_yang_bisa_import(): void
    {
        $warga = User::create(['username' => 'warga_biasa', 'role' => 'Warga', 'status_akun' => 'Active', 'password' => 'password123']);
        $warga->syncRoles(['Warga']);

        // Middleware peran mengalihkan peran lain keluar dari area RT.
        $this->actingAs($warga)->get(route('rt.keluarga.impor'))->assertRedirect()->assertDontSee('form-impor-kk');
        $this->actingAs($warga)->post(route('rt.keluarga.impor.pratinjau'), [
            'file' => $this->fileExcel([['3217000000000061', 'Penyusup', 'Jl. X', '081200000061']]),
        ])->assertRedirect();
        $this->actingAs($warga)->get(route('rt.keluarga.impor.template'))->assertRedirect();
        $this->assertSame(0, Keluarga::count());
    }

    public function test_file_bukan_excel_ditolak(): void
    {
        $this->actingAs($this->ketuaRt())->post(route('rt.keluarga.impor.pratinjau'), [
            'file' => UploadedFile::fake()->create('kk.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('file');
    }

    public function test_akun_tanpa_nik_tidak_tertukar_dengan_penduduk_lain_tanpa_nik(): void
    {
        $a = $this->keluargaTerdaftar('3217000000000011', '081200000011');
        $b = $this->keluargaTerdaftar('3217000000000012', '081200000012');
        $pendudukA = $a->kepalaKeluarga;
        $pendudukB = $b->kepalaKeluarga;
        $akunB = User::create(['username' => 'akun_b', 'role' => 'Warga', 'status_akun' => 'Active', 'password' => 'password123', 'penduduk_id' => $pendudukB->id]);

        $this->assertNull($pendudukA->nik);
        $this->assertNull($pendudukB->nik);
        $this->assertSame($pendudukB->id, $akunB->penduduk->id);
        $this->assertSame($b->id, $akunB->penduduk->keluarga->id);
        $this->assertNull($pendudukA->user);
        $this->assertSame($akunB->id, $pendudukB->user->id);
    }

    public function test_login_dengan_nomor_wa_untuk_akun_tanpa_nik(): void
    {
        $k = $this->keluargaTerdaftar('3217000000000021', '081200000021');
        User::create(['username' => 'warga_tanpa_nik', 'role' => 'Warga', 'status_akun' => 'Active', 'password' => 'rahasia123', 'penduduk_id' => $k->kepalaKeluarga->id]);

        $this->post(route('login'), ['login' => '+62 812-0000-0021', 'password' => 'rahasia123']);
        $this->assertAuthenticated();
        $this->assertSame('warga_tanpa_nik', auth()->user()->username);
    }

    public function test_nik_diisi_belakangan_ikut_tersalin_ke_akun(): void
    {
        $k = $this->keluargaTerdaftar('3217000000000031', '081200000031');
        $kepala = $k->kepalaKeluarga;
        $akun = User::create(['username' => 'warga_isi_nik', 'role' => 'Warga', 'status_akun' => 'Active', 'password' => 'password123', 'penduduk_id' => $kepala->id]);

        $kepala->update(['nik' => '3217000000000331']);

        $this->assertSame('3217000000000331', $akun->fresh()->nik);
        $this->assertSame('3217000000000331', $k->fresh()->nik_kepala_keluarga);
    }

    public function test_surat_ditolak_bila_data_diri_belum_lengkap(): void
    {
        $k = $this->keluargaTerdaftar('3217000000000041', '081200000041');
        $akun = User::create(['username' => 'warga_surat', 'role' => 'Warga', 'status_akun' => 'Active', 'password' => 'password123', 'penduduk_id' => $k->kepalaKeluarga->id]);
        $akun->syncRoles(['Warga']);

        $this->actingAs($akun)->post(route('warga.surat.store'), [
            'tipe_surat' => PengajuanSurat::TIPE_SURAT[0],
            'pernyataan' => '1',
        ])->assertSessionHasErrors('pemohon_id');
        $this->assertDatabaseCount('pengajuan_surat', 0);
        $this->assertStringContainsString('NIK', session('errors')->first('pemohon_id'));
    }

    public function test_surat_ditolak_bila_alamat_kk_belum_diisi(): void
    {
        $k = $this->keluargaTerdaftar('3217000000000071', '081200000071', '3217000000000771');
        $k->update(['alamat' => null, 'alamat_domisili' => 'Jl. Domisili 7']);
        $k->kepalaKeluarga->update([
            'jenis_kelamin' => 'L', 'tempat_lahir' => 'Bandung', 'tanggal_lahir' => '1980-01-01',
            'agama' => 'Islam', 'pekerjaan' => 'Wiraswasta', 'status_perkawinan' => 'Kawin',
        ]);
        $akun = User::create(['username' => 'warga_alamat', 'role' => 'Warga', 'status_akun' => 'Active', 'password' => 'password123', 'penduduk_id' => $k->kepalaKeluarga->id]);
        $akun->syncRoles(['Warga']);

        $this->assertTrue($k->kepalaKeluarga->fresh()->isDataLengkap());
        $this->actingAs($akun)->post(route('warga.surat.store'), [
            'tipe_surat' => PengajuanSurat::TIPE_SURAT[0],
            'pernyataan' => '1',
        ])->assertSessionHasErrors('pemohon_id');
        $this->assertStringContainsString('Alamat sesuai KK', session('errors')->first('pemohon_id'));
        $this->assertDatabaseCount('pengajuan_surat', 0);
    }

    public function test_rt_menambah_keluarga_tanpa_nik_dan_tanpa_upload(): void
    {
        $this->actingAs($this->ketuaRt())->post(route('rt.keluarga.store'), [
            'no_kk' => '3217000000000051',
            'alamat' => 'Jl. Tanpa NIK',
            'penduduk' => [[
                'nik' => '',
                'nama_lengkap' => 'Kepala Tanpa NIK',
                'jenis_kelamin' => 'L', 'tempat_lahir' => 'Bandung', 'tanggal_lahir' => '1980-01-01',
                'agama' => 'Islam', 'pekerjaan' => 'Wiraswasta', 'status_hubungan_keluarga' => 'Kepala Keluarga',
                'status_perkawinan' => 'Kawin', 'no_wa' => '081200000051',
            ]],
            'pemegang_akun' => 0,
        ])->assertRedirect(route('rt.penduduk.index'))->assertSessionHas('activation_link');

        $kk = Keluarga::where('no_kk', '3217000000000051')->firstOrFail();
        $this->assertNull($kk->kepalaKeluarga->nik);
        $this->assertNotNull($kk->akunPemegang());
        $this->assertSame($kk->kepalaKeluarga->id, $kk->akunPemegang()->penduduk_id);
    }
}
