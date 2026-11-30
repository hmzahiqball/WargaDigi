<?php

namespace App\Services\Keluarga;

use App\Http\Controllers\Rt\KeluargaController;
use App\Models\Keluarga;
use App\Models\MasterRt;
use App\Models\Penduduk;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Import data penduduk tingkat RW (Admin RW / Admin Aplikasi): satu baris = satu orang.
 * Baris dengan No KK yang sama digabung menjadi satu KK; RT dipilih per baris.
 *
 * Tujuan awalnya menyiapkan data kepengurusan (pejabat bisa siapa saja, bukan hanya kepala
 * keluarga), sekaligus mendaftarkan KK warga ke RT masing-masing. Setiap KK mendapat akun
 * Warga untuk kepala keluarga beserta link aktivasi, sama seperti Import KK oleh Ketua RT.
 */
class ImporPenduduk
{
    public const MAKS_BARIS = 1000;

    public const KOLOM = ['RT', 'No KK', 'Nama Lengkap', 'Hubungan Keluarga', 'NIK', 'No WhatsApp', 'Alamat Domisili', 'Status Warga'];

    private const MENIT_CACHE = 30;

    public function __construct(private PendaftaranKeluarga $pendaftaran) {}

    public function template(): Spreadsheet
    {
        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet()->setTitle('Data Penduduk');
        $sheet->fromArray(self::KOLOM, null, 'A1');
        $sheet->getStyle('A1:H1')->getFont()->setBold(true);
        foreach (['A', 'B', 'E', 'F'] as $kolom) {
            $sheet->getStyle("{$kolom}2:{$kolom}2000")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        // Contoh satu KK berisi dua orang; dihapus pengguna sebelum mengunggah.
        $kodeRt = MasterRt::orderBy('kode_rt')->value('kode_rt') ?? '01';
        $contoh = [
            [$kodeRt, '3217000000000000', 'Contoh: Nama Kepala Keluarga', 'Kepala Keluarga', '', '081200000000', 'Contoh: Jl. Melati No. 1', 'Tetap'],
            [$kodeRt, '3217000000000000', 'Contoh: Nama Istri', 'Istri', '', '', '', ''],
        ];
        foreach ($contoh as $i => $baris) {
            $r = $i + 2;
            foreach (array_values($baris) as $k => $nilai) {
                $sheet->setCellValueExplicit(chr(65 + $k).$r, $nilai, DataType::TYPE_STRING);
            }
        }

        $daftarRt = MasterRt::orderBy('kode_rt')->pluck('kode_rt')->all();
        $this->pilihan($sheet, 'A2:A2000', $daftarRt ?: ['01'], 'RT', 'Pilih RT tempat KK terdaftar.');
        $this->pilihan($sheet, 'D2:D2000', KeluargaController::HUBUNGAN, 'Hubungan Keluarga', 'Satu KK wajib punya tepat satu Kepala Keluarga.');
        $this->pilihan($sheet, 'H2:H2000', array_keys(ImporKeluarga::STATUS_WARGA), 'Status Warga', 'Isi pada baris Kepala Keluarga: Tetap atau Tidak Tetap.');

        foreach (['A' => 8, 'B' => 21, 'C' => 32, 'D' => 20, 'E' => 21, 'F' => 17, 'G' => 36, 'H' => 15] as $kolom => $lebar) {
            $sheet->getColumnDimension($kolom)->setWidth($lebar);
        }

        $petunjuk = $ss->createSheet()->setTitle('Petunjuk');
        $petunjuk->fromArray([
            ['Petunjuk pengisian'],
            ['1. Satu baris untuk satu orang. Hapus baris contoh sebelum mengunggah.'],
            ['2. Orang dengan No KK yang sama digabung menjadi satu KK. Semua baris dalam satu KK harus ber-RT sama.'],
            ['3. Setiap KK wajib punya tepat satu baris dengan Hubungan Keluarga = Kepala Keluarga.'],
            ['4. Baris Kepala Keluarga wajib mengisi No WhatsApp (dipakai untuk masuk), Alamat Domisili, dan Status Warga.'],
            ['5. NIK opsional. Bila diisi harus 16 digit dan belum terdaftar.'],
            ['6. No KK harus 16 digit dan belum terdaftar. KK yang sudah ada tidak bisa ditambah anggota lewat import ini.'],
            ['7. Warga Tetap: alamat sesuai KK langsung terisi (alamat domisili + RT/RW/desa). Warga Tidak Tetap: dilengkapi warga sendiri.'],
            ['8. Maksimal '.self::MAKS_BARIS.' baris per file.'],
        ], null, 'A1');
        $petunjuk->getColumnDimension('A')->setWidth(110);
        $ss->setActiveSheetIndex(0);

        return $ss;
    }

    /**
     * @return array{kunci: string, kk: array<int, array<string, mixed>>, baris: int, valid: int, error: int, kk_valid: int}
     */
    public function pratinjau(UploadedFile $file, string $userId): array
    {
        $kk = $this->periksa($this->baca($file));
        $kunci = Str::random(32);
        Cache::put($this->kunciCache($userId, $kunci), $kk, now()->addMinutes(self::MENIT_CACHE));

        $semua = collect($kk)->flatMap(fn ($k) => $k['anggota']);

        return [
            'kunci' => $kunci,
            'kk' => $kk,
            'baris' => $semua->count(),
            'valid' => $semua->where('valid', true)->count(),
            'error' => $semua->where('valid', false)->count(),
            'kk_valid' => collect($kk)->where('valid', true)->count(),
        ];
    }

    /**
     * Simpan KK yang valid (diperiksa ulang terhadap database terkini). Setiap KK satu transaksi.
     *
     * @return array{disimpan: array<int, array<string, mixed>>, dilewati: array<int, array<string, mixed>>, kunci_hasil: string}
     */
    public function simpan(string $userId, string $kunci): array
    {
        $kk = Cache::pull($this->kunciCache($userId, $kunci));
        if (! is_array($kk)) {
            throw new \RuntimeException('Pratinjau tidak ditemukan atau sudah kedaluwarsa. Unggah ulang file Excel.');
        }

        $baris = collect($kk)->where('valid', true)->flatMap(fn ($k) => $k['anggota'])
            ->map(fn ($b) => [$b['nomor'], $b['rt'], $b['no_kk'], $b['nama'], $b['hubungan'], $b['nik'], $b['no_wa'], $b['alamat'], $b['status_label']])
            ->values()->all();
        $ulang = $this->periksa($baris);

        $disimpan = [];
        $dilewati = [];
        foreach ($ulang as $k) {
            if (! $k['valid']) {
                $dilewati[] = $k;

                continue;
            }
            $kepalaIdx = collect($k['anggota'])->search(fn ($a) => $a['hubungan'] === 'Kepala Keluarga');
            $kepala = $k['anggota'][$kepalaIdx];
            $keluarga = ['no_kk' => $k['no_kk'], 'alamat' => null, 'alamat_domisili' => $kepala['alamat'], 'no_wa' => $kepala['no_wa']];
            if ($kepala['status_warga'] === 'tetap') {
                $keluarga['alamat'] = $kepala['alamat'];
                foreach (['rw', 'kelurahan', 'kecamatan', 'kabupaten', 'provinsi'] as $kolom) {
                    $keluarga[$kolom] = config('wilayah.'.$kolom);
                }
            }
            $anggota = array_map(fn ($a) => [
                'nama_lengkap' => $a['nama'],
                'nik' => $a['nik'] ?: null,
                'no_wa' => $a['no_wa'] ?: null,
                'alamat_domisili' => $kepala['alamat'],
                'status_hubungan_keluarga' => $a['hubungan'],
            ], $k['anggota']);

            try {
                $hasil = $this->pendaftaran->daftarkan($keluarga, $anggota, $kepalaIdx, $k['rt_id'], $kepala['status_warga']);
                $disimpan[] = [
                    'nama' => $kepala['nama'],
                    'no_kk' => $k['no_kk'],
                    'rt' => $k['rt'],
                    'no_wa' => $kepala['no_wa'],
                    'jumlah' => count($anggota),
                    'keluarga_id' => $hasil['keluarga']->id,
                    'link' => route('aktivasi.token', ['token' => $hasil['token']]),
                ];
            } catch (QueryException $e) {
                $k['valid'] = false;
                $k['error'] = ['Gagal disimpan: No KK, NIK, atau data sudah terdaftar.'];
                $dilewati[] = $k;
            }
        }

        $kunciHasil = Str::random(32);
        Cache::put($this->kunciCache($userId, 'hasil-'.$kunciHasil), $disimpan, now()->addMinutes(self::MENIT_CACHE));

        return ['disimpan' => $disimpan, 'dilewati' => $dilewati, 'kunci_hasil' => $kunciHasil];
    }

    public function ambilHasil(string $userId, string $kunciHasil): ?array
    {
        return Cache::get($this->kunciCache($userId, 'hasil-'.$kunciHasil));
    }

    /**
     * Baca baris data: [nomor baris, rt, no_kk, nama, hubungan, nik, no_wa, alamat, status].
     *
     * @return array<int, array<int, int|string>>
     */
    public function baca(UploadedFile $file): array
    {
        $reader = IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($file->getRealPath())->getSheet(0);

        $hasil = [];
        foreach ($sheet->getRowIterator(2) as $row) {
            $nilai = [];
            foreach (range('A', 'H') as $kolom) {
                $v = $sheet->getCell($kolom.$row->getRowIndex())->getValue();
                if (is_float($v) || is_int($v)) {
                    $v = number_format((float) $v, 0, '', '');
                }
                $nilai[] = trim((string) $v);
            }
            if (implode('', $nilai) === '') {
                continue;
            }
            $hasil[] = [$row->getRowIndex(), ...$nilai];
            if (count($hasil) > self::MAKS_BARIS) {
                break;
            }
        }

        return $hasil;
    }

    /**
     * Periksa baris lalu kelompokkan per No KK. KK valid bila semua barisnya valid.
     *
     * @param  array<int, array<int, int|string>>  $baris
     * @return array<int, array<string, mixed>> daftar KK: no_kk, rt, rt_id, anggota[], valid, error[]
     */
    public function periksa(array $baris): array
    {
        $terlalu = count($baris) > self::MAKS_BARIS;
        $baris = array_slice($baris, 0, self::MAKS_BARIS);

        $rtMap = MasterRt::all()->mapWithKeys(fn ($rt) => [ltrim((string) $rt->kode_rt, '0') ?: '0' => $rt]);
        $semuaKk = collect($baris)->map(fn ($b) => preg_replace('/\D/', '', (string) $b[2]))->filter()->unique()->all();
        $kkTerdaftar = Keluarga::whereIn('no_kk', $semuaKk)->pluck('no_kk')->flip();
        $semuaNik = collect($baris)->map(fn ($b) => preg_replace('/\D/', '', (string) $b[5]))->filter()->unique()->all();
        $nikTerdaftar = Penduduk::whereIn('nik', $semuaNik)->pluck('nik')->flip();
        $waTerdaftar = Keluarga::whereNotNull('no_wa')->pluck('no_wa')
            ->map(fn ($wa) => ImporKeluarga::normalisasiWa($wa))->filter()->flip();
        $hubunganSah = collect(KeluargaController::HUBUNGAN)->mapWithKeys(fn ($h) => [strtolower($h) => $h]);

        $nikDiFile = [];
        $waDiFile = [];
        $kelompok = [];
        foreach ($baris as [$nomor, $rtTeks, $kk, $nama, $hubTeks, $nik, $wa, $alamat, $status]) {
            $error = [];

            $rtKunci = ltrim(preg_replace('/\D/', '', (string) $rtTeks), '0') ?: ($rtTeks === '' ? '' : '0');
            $rt = $rtKunci !== '' ? ($rtMap[$rtKunci] ?? null) : null;
            if ($rtTeks === '') {
                $error[] = 'RT wajib diisi.';
            } elseif (! $rt) {
                $error[] = "RT {$rtTeks} tidak terdaftar.";
            }

            $kkBersih = preg_replace('/[\s.\-]/', '', (string) $kk);
            if ($kkBersih === '') {
                $error[] = 'No KK wajib diisi.';
            } elseif (! preg_match('/^\d{16}$/', $kkBersih)) {
                $error[] = 'No KK harus 16 digit angka.';
            } elseif (isset($kkTerdaftar[$kkBersih])) {
                $error[] = 'No KK sudah terdaftar.';
            }

            $nama = preg_replace('/\s+/', ' ', (string) $nama);
            if ($nama === '') {
                $error[] = 'Nama lengkap wajib diisi.';
            } elseif (mb_strlen($nama) > 100) {
                $error[] = 'Nama maksimal 100 karakter.';
            }

            $hubungan = $hubunganSah[strtolower(trim((string) $hubTeks))] ?? null;
            if ($hubTeks === '') {
                $error[] = 'Hubungan Keluarga wajib diisi.';
            } elseif (! $hubungan) {
                $error[] = 'Hubungan Keluarga harus salah satu dari: '.implode(', ', KeluargaController::HUBUNGAN).'.';
            }
            $kepala = $hubungan === 'Kepala Keluarga';

            $nikBersih = preg_replace('/[\s.\-]/', '', (string) $nik);
            if ($nikBersih !== '') {
                if (! preg_match('/^\d{16}$/', $nikBersih)) {
                    $error[] = 'NIK harus 16 digit angka (atau kosongkan).';
                } elseif (isset($nikTerdaftar[$nikBersih])) {
                    $error[] = 'NIK sudah terdaftar.';
                } elseif (isset($nikDiFile[$nikBersih])) {
                    $error[] = 'NIK ganda dengan baris '.$nikDiFile[$nikBersih].'.';
                }
            }

            $waBersih = ImporKeluarga::normalisasiWa((string) $wa);
            if ($wa !== '' && ! preg_match('/^08\d{7,12}$/', $waBersih)) {
                $error[] = 'No WhatsApp tidak valid (contoh: 081234567890).';
            }
            $alamat = preg_replace('/\s+/', ' ', (string) $alamat);
            [$statusLabel, $statusWarga] = ImporKeluarga::statusWarga((string) $status);
            if ($kepala) {
                if ($wa === '') {
                    $error[] = 'No WhatsApp wajib diisi untuk Kepala Keluarga (dipakai untuk masuk).';
                } elseif (isset($waTerdaftar[$waBersih])) {
                    $error[] = 'No WhatsApp sudah dipakai KK lain.';
                } elseif (isset($waDiFile[$waBersih])) {
                    $error[] = 'No WhatsApp ganda dengan baris '.$waDiFile[$waBersih].'.';
                }
                if ($alamat === '') {
                    $error[] = 'Alamat domisili wajib diisi untuk Kepala Keluarga.';
                } elseif (mb_strlen($alamat) > 255) {
                    $error[] = 'Alamat domisili maksimal 255 karakter.';
                }
                if ($status === '') {
                    $error[] = 'Status Warga wajib dipilih untuk Kepala Keluarga (Tetap atau Tidak Tetap).';
                } elseif (! $statusWarga) {
                    $error[] = 'Status Warga harus Tetap atau Tidak Tetap.';
                }
            }

            if ($nikBersih !== '' && ! isset($nikDiFile[$nikBersih])) {
                $nikDiFile[$nikBersih] = $nomor;
            }
            if ($kepala && $waBersih !== '' && ! isset($waDiFile[$waBersih])) {
                $waDiFile[$waBersih] = $nomor;
            }

            $kunciKk = $kkBersih !== '' ? $kkBersih : 'baris-'.$nomor;
            $kelompok[$kunciKk][] = [
                'nomor' => $nomor,
                'rt' => $rt?->kode_rt ?? $rtTeks,
                'rt_id' => $rt?->id,
                'no_kk' => $kkBersih !== '' ? $kkBersih : $kk,
                'nama' => $nama,
                'hubungan' => $hubungan ?? $hubTeks,
                'nik' => $nikBersih,
                'no_wa' => $waBersih !== '' ? $waBersih : $wa,
                'alamat' => $alamat,
                'status_label' => $statusLabel ?? $status,
                'status_warga' => $statusWarga,
                'valid' => $error === [],
                'error' => $error,
            ];
        }

        $hasil = [];
        foreach ($kelompok as $noKk => $anggota) {
            $errorKk = [];
            $jumlahKepala = collect($anggota)->where('hubungan', 'Kepala Keluarga')->count();
            if ($jumlahKepala === 0) {
                $errorKk[] = 'KK ini belum punya baris Kepala Keluarga.';
            } elseif ($jumlahKepala > 1) {
                $errorKk[] = 'KK ini punya lebih dari satu Kepala Keluarga.';
            }
            if (collect($anggota)->pluck('rt_id')->filter()->unique()->count() > 1) {
                $errorKk[] = 'Baris dalam satu KK memakai RT yang berbeda.';
            }
            $barisValid = collect($anggota)->every(fn ($a) => $a['valid']);
            if (! $barisValid) {
                $errorKk[] = 'Ada baris bermasalah pada KK ini; seluruh KK tidak disimpan.';
            }
            $kepala = collect($anggota)->firstWhere('hubungan', 'Kepala Keluarga') ?? $anggota[0];
            $hasil[] = [
                'no_kk' => $kepala['no_kk'],
                'rt' => $kepala['rt'],
                'rt_id' => $kepala['rt_id'],
                'kepala' => $kepala['nama'],
                'anggota' => $anggota,
                'valid' => $errorKk === [],
                'error' => $errorKk,
            ];
        }

        if ($terlalu) {
            $hasil[] = ['no_kk' => '-', 'rt' => '-', 'rt_id' => null, 'kepala' => '-', 'anggota' => [], 'valid' => false,
                'error' => ['File melebihi '.self::MAKS_BARIS.' baris; baris setelahnya tidak dibaca. Pecah menjadi beberapa file.']];
        }

        return $hasil;
    }

    /** @param array<int, string> $daftar */
    private function pilihan($sheet, string $rentang, array $daftar, string $judul, string $petunjuk): void
    {
        $v = new DataValidation;
        $v->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle($judul)
            ->setError('Pilih dari daftar.')
            ->setShowInputMessage(true)
            ->setPromptTitle($judul)
            ->setPrompt($petunjuk)
            ->setFormula1('"'.implode(',', $daftar).'"');
        $sheet->setDataValidation($rentang, $v);
    }

    private function kunciCache(string $userId, string $kunci): string
    {
        return 'impor-penduduk:'.$userId.':'.$kunci;
    }
}
