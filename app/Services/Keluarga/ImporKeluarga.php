<?php

namespace App\Services\Keluarga;

use App\Models\Keluarga;
use App\Models\MasterRt;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Import data KK dari Excel: satu baris = satu KK.
 * Kolom: No KK, Nama Kepala Keluarga, Alamat Domisili, No WhatsApp, Status Warga.
 *
 * Dua tingkat dengan format yang sama:
 * - Ketua RT ($rtId diisi): semua KK masuk ke RT akun Ketua RT.
 * - RW ($rtId null, Admin RW / Admin Aplikasi): ada kolom RT di depan, KK masuk ke RT per baris.
 *
 * Alamat dari file disimpan sebagai alamat domisili. Untuk warga tetap alamat sesuai KK
 * langsung terisi (lihat dataKeluarga); warga tidak tetap melengkapinya sendiri.
 *
 * Alurnya dua langkah: pratinjau (baca + periksa, hasil disimpan sementara di cache per
 * pengguna) lalu simpan (hanya baris valid, diperiksa ulang). Data lain (NIK, TTL, dll.)
 * dilengkapi warga sendiri dari Profil Keluarga.
 */
class ImporKeluarga
{
    public const MAKS_BARIS = 500;

    public const KOLOM = ['No KK', 'Nama Kepala Keluarga', 'Alamat Domisili', 'No WhatsApp', 'Status Warga'];

    /** Pilihan kolom Status Warga di Excel -> nilai status_warga di database. */
    public const STATUS_WARGA = ['Tetap' => 'tetap', 'Tidak Tetap' => 'tidak_tetap'];

    /** Masa simpan hasil pratinjau dan hasil impor (link aktivasi) di cache. */
    private const MENIT_CACHE = 30;

    public function __construct(private PendaftaranKeluarga $pendaftaran) {}

    /** Kolom template: tingkat RW punya kolom RT di depan. */
    public static function kolom(bool $denganRt = false): array
    {
        return $denganRt ? ['RT', ...self::KOLOM] : self::KOLOM;
    }

    /** Template Excel kosong: kolom No KK dan No WA berformat teks agar angka tidak berubah. */
    public function template(bool $denganRt = false): Spreadsheet
    {
        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet()->setTitle('Data KK');
        $kolom = self::kolom($denganRt);
        $huruf = fn (int $i) => chr(65 + $i + ($denganRt ? 1 : 0)); // posisi kolom data (No KK = 0)
        $akhir = chr(64 + count($kolom));

        $sheet->fromArray($kolom, null, 'A1');
        $sheet->getStyle("A1:{$akhir}1")->getFont()->setBold(true);
        foreach ([0, 3] as $i) {
            $sheet->getStyle($huruf($i).'2:'.$huruf($i).'1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        // Satu baris contoh agar format jelas; baris ini dihapus pengguna sebelum mengunggah.
        $sheet->setCellValueExplicit($huruf(0).'2', '3217000000000000', DataType::TYPE_STRING);
        $sheet->setCellValue($huruf(1).'2', 'Contoh: Nama Kepala Keluarga');
        $sheet->setCellValue($huruf(2).'2', 'Contoh: Jl. Melati No. 1');
        $sheet->setCellValueExplicit($huruf(3).'2', '081200000000', DataType::TYPE_STRING);
        $sheet->setCellValue($huruf(4).'2', 'Tetap');

        $this->pilihan($sheet, $huruf(4).'2:'.$huruf(4).'1000', array_keys(self::STATUS_WARGA), 'Status Warga',
            'Tetap = warga tetap RW ini. Tidak Tetap = pendatang/kontrak.', false);

        $lebar = [22, 32, 40, 18, 16];
        if ($denganRt) {
            $daftarRt = MasterRt::orderBy('kode_rt')->pluck('kode_rt')->all() ?: ['01'];
            $sheet->getStyle('A2:A1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->setCellValueExplicit('A2', $daftarRt[0], DataType::TYPE_STRING);
            $this->pilihan($sheet, 'A2:A1000', $daftarRt, 'RT', 'Pilih RT tempat KK terdaftar.', false);
            array_unshift($lebar, 8);
        }
        foreach ($lebar as $i => $l) {
            $sheet->getColumnDimension(chr(65 + $i))->setWidth($l);
        }

        $petunjuk = $ss->createSheet()->setTitle('Petunjuk');
        $baris = [
            ['Petunjuk pengisian'],
            ['1. Satu baris untuk satu Kartu Keluarga (KK). Hapus baris contoh sebelum mengunggah.'],
        ];
        if ($denganRt) {
            $baris[] = ['   RT wajib dipilih dari daftar; KK masuk ke Manajemen Penduduk RT tersebut.'];
        }
        $baris = array_merge($baris, [
            ['2. No KK wajib 16 digit angka dan belum terdaftar.'],
            ['3. Nama kepala keluarga dan alamat domisili (tempat tinggal sekarang) wajib diisi.'],
            ['4. No WhatsApp wajib, dipakai pemegang akun untuk masuk. Satu nomor hanya untuk satu KK.'],
            ['5. Status Warga wajib dipilih dari daftar: Tetap atau Tidak Tetap. Warga Tetap: alamat sesuai KK langsung terisi.'],
            ['6. NIK, alamat sesuai KK warga tidak tetap, anggota keluarga, dan data lain dilengkapi warga sendiri setelah akunnya aktif.'],
            ['7. Maksimal '.self::MAKS_BARIS.' baris per file.'],
        ]);
        $petunjuk->fromArray($baris, null, 'A1');
        $petunjuk->getColumnDimension('A')->setWidth(105);
        $ss->setActiveSheetIndex(0);

        return $ss;
    }

    /**
     * Baca file lalu periksa setiap baris. Hasil disimpan di cache untuk langkah simpan.
     * $rtId null = tingkat RW (RT dibaca dari kolom pertama).
     *
     * @return array{kunci: string, baris: array<int, array<string, mixed>>, valid: int, error: int}
     */
    public function pratinjau(UploadedFile $file, ?string $rtId, string $userId): array
    {
        $baris = $this->periksa($this->baca($file, $rtId === null), $rtId);
        $kunci = Str::random(32);
        Cache::put($this->kunciCache($userId, $kunci), ['rt_id' => $rtId, 'baris' => $baris], now()->addMinutes(self::MENIT_CACHE));

        return [
            'kunci' => $kunci,
            'baris' => $baris,
            'valid' => collect($baris)->where('valid', true)->count(),
            'error' => collect($baris)->where('valid', false)->count(),
        ];
    }

    /** Hasil pratinjau yang tersimpan, atau null bila kedaluwarsa/bukan milik pengguna ini. */
    public function ambilPratinjau(string $userId, string $kunci): ?array
    {
        return Cache::get($this->kunciCache($userId, $kunci));
    }

    /**
     * Simpan baris valid dari pratinjau. Setiap KK disimpan dalam transaksinya sendiri dan
     * diperiksa ulang, sehingga KK yang baru saja didaftarkan orang lain tidak tergandakan.
     * $rtId harus sama dengan saat pratinjau (null untuk tingkat RW).
     *
     * @return array{disimpan: array<int, array<string, string>>, dilewati: array<int, array<string, mixed>>, kunci_hasil: string}
     */
    public function simpan(string $userId, string $kunci, ?string $rtId): array
    {
        $data = $this->ambilPratinjau($userId, $kunci);
        if (! $data || ! array_key_exists('rt_id', $data) || $data['rt_id'] !== $rtId) {
            throw new \RuntimeException('Pratinjau tidak ditemukan atau sudah kedaluwarsa. Unggah ulang file Excel.');
        }
        Cache::forget($this->kunciCache($userId, $kunci));

        $calon = collect($data['baris'])->where('valid', true)->values();
        // Periksa ulang terhadap database terkini (pratinjau bisa berumur beberapa menit).
        $ulang = collect($this->periksa($calon->map(fn ($b) => array_filter(
            [$b['nomor'], $b['no_kk'], $b['nama'], $b['alamat'], $b['no_wa'], $b['status_label'], $rtId === null ? $b['rt'] : null],
            fn ($v) => $v !== null
        ))->all(), $rtId));

        $disimpan = [];
        $dilewati = [];
        foreach ($ulang as $b) {
            if (! $b['valid']) {
                $dilewati[] = $b;

                continue;
            }
            try {
                $hasil = $this->pendaftaran->daftarkan(
                    $this->dataKeluarga($b),
                    [['nama_lengkap' => $b['nama'], 'no_wa' => $b['no_wa'], 'alamat_domisili' => $b['alamat'], 'status_hubungan_keluarga' => 'Kepala Keluarga']],
                    0, $b['rt_id'], $b['status_warga']
                );
                $disimpan[] = [
                    'nama' => $b['nama'],
                    'no_kk' => $b['no_kk'],
                    'no_wa' => $b['no_wa'],
                    'rt' => $b['rt'],
                    'keluarga_id' => $hasil['keluarga']->id,
                    'link' => route('aktivasi.token', ['token' => $hasil['token']]),
                ];
            } catch (QueryException $e) {
                // Mis. No KK sudah dipakai pada detik yang sama: lewati tanpa menggagalkan baris lain.
                $b['valid'] = false;
                $b['error'] = ['Gagal disimpan: No KK atau data sudah terdaftar.'];
                $dilewati[] = $b;
            }
        }

        $kunciHasil = Str::random(32);
        Cache::put($this->kunciCache($userId, 'hasil-'.$kunciHasil), $disimpan, now()->addMinutes(self::MENIT_CACHE));

        return ['disimpan' => $disimpan, 'dilewati' => $dilewati, 'kunci_hasil' => $kunciHasil];
    }

    /**
     * Kolom keluarga dari satu baris impor. Alamat dari file selalu menjadi alamat domisili.
     * - Warga tetap: tinggal di RW ini, jadi alamat sesuai KK langsung terisi (alamat domisili +
     *   RW/kelurahan/kecamatan/kabupaten/provinsi dari config wilayah; RT dari baris/akun Ketua RT).
     * - Warga tidak tetap: alamat sesuai KK dikosongkan, dilengkapi warga lewat Ajukan Perubahan KK.
     *
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private function dataKeluarga(array $b): array
    {
        $data = ['no_kk' => $b['no_kk'], 'alamat' => null, 'alamat_domisili' => $b['alamat'], 'no_wa' => $b['no_wa']];
        if ($b['status_warga'] === 'tetap') {
            $data['alamat'] = $b['alamat'];
            foreach (['rw', 'kelurahan', 'kecamatan', 'kabupaten', 'provinsi'] as $kolom) {
                $data[$kolom] = config('wilayah.'.$kolom);
            }
        }

        return $data;
    }

    /** Daftar link aktivasi hasil impor (untuk diunduh), atau null bila kedaluwarsa. */
    public function ambilHasil(string $userId, string $kunciHasil): ?array
    {
        return Cache::get($this->kunciCache($userId, 'hasil-'.$kunciHasil));
    }

    /**
     * Baca baris data (tanpa header) sebagai teks: [nomor baris, no_kk, nama, alamat domisili,
     * no_wa, status] ditambah [rt] di akhir untuk tingkat RW (kolom RT ada di depan pada file).
     *
     * @return array<int, array<int, int|string>>
     */
    public function baca(UploadedFile $file, bool $denganRt = false): array
    {
        $reader = IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($file->getRealPath())->getSheet(0);
        $kolom = $denganRt ? ['A', 'B', 'C', 'D', 'E', 'F'] : ['A', 'B', 'C', 'D', 'E'];

        $hasil = [];
        foreach ($sheet->getRowIterator(2) as $row) {
            $nilai = [];
            foreach ($kolom as $k) {
                $v = $sheet->getCell($k.$row->getRowIndex())->getValue();
                // Angka besar dari Excel (mis. 3.217E+15) diubah ke teks tanpa notasi ilmiah.
                if (is_float($v) || is_int($v)) {
                    $v = number_format((float) $v, 0, '', '');
                }
                $nilai[] = trim((string) $v);
            }
            if (implode('', $nilai) === '') {
                continue;
            }
            if ($denganRt) {
                $nilai[] = array_shift($nilai); // RT dipindah ke akhir
            }
            $hasil[] = [$row->getRowIndex(), ...$nilai];
            if (count($hasil) > self::MAKS_BARIS) {
                break;
            }
        }

        return $hasil;
    }

    /**
     * Periksa baris: format, isian wajib, ganda di file, dan sudah terdaftar di database.
     * $rtId null = tingkat RW: RT dibaca dari elemen ke-6 tiap baris dan harus ada di master RT.
     *
     * @param  array<int, array<int, int|string>>  $baris
     * @return array<int, array<string, mixed>>
     */
    public function periksa(array $baris, ?string $rtId): array
    {
        if (count($baris) > self::MAKS_BARIS) {
            $baris = array_slice($baris, 0, self::MAKS_BARIS + 1);
        }
        $semuaKk = collect($baris)->map(fn ($b) => preg_replace('/\D/', '', (string) $b[1]))->filter()->all();
        $kkTerdaftar = Keluarga::whereIn('no_kk', $semuaKk)->pluck('no_kk')->flip();
        $waTerdaftar = $this->waTerdaftar();
        $rtAkun = $rtId ? MasterRt::find($rtId) : null;
        // Kode RT dicocokkan tanpa nol di depan ("1", "01", "001" = RT 01).
        $rtMap = $rtId ? collect() : MasterRt::all()->keyBy(fn ($rt) => ltrim((string) $rt->kode_rt, '0') ?: '0');

        $kkDiFile = [];
        $waDiFile = [];
        $hasil = [];
        foreach ($baris as $i => $b) {
            [$nomor, $kk, $nama, $alamat, $wa] = array_map(fn ($v) => is_string($v) ? $v : (string) $v, array_slice($b, 0, 5));
            $nomor = (int) $b[0];
            $status = (string) ($b[5] ?? '');
            $rtTeks = (string) ($b[6] ?? '');
            $error = [];
            if ($i >= self::MAKS_BARIS) {
                $hasil[] = ['nomor' => $nomor, 'no_kk' => $kk, 'nama' => $nama, 'alamat' => $alamat, 'no_wa' => $wa, 'status_label' => $status,
                    'status_warga' => null, 'rt' => $rtTeks, 'rt_id' => null, 'valid' => false,
                    'error' => ['Melebihi batas '.self::MAKS_BARIS.' baris per file. Pecah menjadi beberapa file.']];
                break;
            }

            // RT: dari akun Ketua RT, atau dari kolom RT (tingkat RW).
            $rt = $rtAkun;
            if (! $rtId) {
                $kunciRt = ltrim(preg_replace('/\D/', '', $rtTeks), '0');
                $rt = $rtTeks === '' ? null : ($rtMap[$kunciRt === '' ? '0' : $kunciRt] ?? null);
                if ($rtTeks === '') {
                    $error[] = 'RT wajib dipilih.';
                } elseif (! $rt) {
                    $error[] = "RT {$rtTeks} tidak terdaftar.";
                }
            }

            $kkBersih = preg_replace('/[\s.\-]/', '', $kk);
            if ($kkBersih === '') {
                $error[] = 'No KK wajib diisi.';
            } elseif (! preg_match('/^\d{16}$/', $kkBersih)) {
                $error[] = 'No KK harus 16 digit angka (ubah format kolom No KK menjadi Teks di Excel).';
            } elseif (isset($kkTerdaftar[$kkBersih])) {
                $error[] = 'No KK sudah terdaftar.';
            } elseif (isset($kkDiFile[$kkBersih])) {
                $error[] = 'No KK ganda dengan baris '.$kkDiFile[$kkBersih].'.';
            }

            $nama = preg_replace('/\s+/', ' ', $nama);
            if ($nama === '') {
                $error[] = 'Nama kepala keluarga wajib diisi.';
            } elseif (mb_strlen($nama) > 100) {
                $error[] = 'Nama maksimal 100 karakter.';
            }

            $alamat = preg_replace('/\s+/', ' ', $alamat);
            if ($alamat === '') {
                $error[] = 'Alamat domisili wajib diisi.';
            } elseif (mb_strlen($alamat) > 255) {
                $error[] = 'Alamat domisili maksimal 255 karakter.';
            }

            [$statusLabel, $statusWarga] = self::statusWarga($status);
            if ($status === '') {
                $error[] = 'Status Warga wajib dipilih (Tetap atau Tidak Tetap).';
            } elseif ($statusWarga === null) {
                $error[] = 'Status Warga harus Tetap atau Tidak Tetap.';
            }

            $waBersih = self::normalisasiWa($wa);
            if ($wa === '') {
                $error[] = 'No WhatsApp wajib diisi (dipakai untuk masuk ke aplikasi).';
            } elseif (! preg_match('/^08\d{7,12}$/', $waBersih)) {
                $error[] = 'No WhatsApp tidak valid (contoh: 081234567890).';
            } elseif (isset($waTerdaftar[$waBersih])) {
                $error[] = 'No WhatsApp sudah dipakai KK lain.';
            } elseif (isset($waDiFile[$waBersih])) {
                $error[] = 'No WhatsApp ganda dengan baris '.$waDiFile[$waBersih].'.';
            }

            if ($error === []) {
                $kkDiFile[$kkBersih] = $nomor;
                $waDiFile[$waBersih] = $nomor;
            }
            $hasil[] = [
                'nomor' => $nomor,
                'no_kk' => $kkBersih !== '' ? $kkBersih : $kk,
                'nama' => $nama,
                'alamat' => $alamat,
                'no_wa' => $waBersih !== '' ? $waBersih : $wa,
                'status_label' => $statusLabel ?? $status,
                'status_warga' => $statusWarga,
                'rt' => $rt?->kode_rt ?? $rtTeks,
                'rt_id' => $rt?->id ?? $rtId,
                'valid' => $error === [],
                'error' => $error,
            ];
        }

        return $hasil;
    }

    /**
     * Teks Status Warga dari Excel -> [label, nilai database]; nilai null bila tidak dikenali.
     * Menerima variasi penulisan: "tetap", "TIDAK TETAP", "tidak_tetap", "Tidak tetap".
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function statusWarga(string $teks): array
    {
        $kunci = strtolower(trim(preg_replace('/[\s_]+/', ' ', $teks)));
        foreach (self::STATUS_WARGA as $label => $nilai) {
            if ($kunci === strtolower($label)) {
                return [$label, $nilai];
            }
        }

        return [null, null];
    }

    /** Nomor WA ke format 08xxxx (sama dengan cara login mencocokkan nomor). */
    public static function normalisasiWa(?string $nomor): string
    {
        $angka = preg_replace('/\D+/', '', (string) $nomor);
        if (str_starts_with($angka, '62')) {
            $angka = '0'.substr($angka, 2);
        } elseif ($angka !== '' && ! str_starts_with($angka, '0')) {
            $angka = '0'.$angka;
        }

        return $angka;
    }

    /** Nomor WA keluarga yang sudah ada (ternormalisasi) sebagai kunci. */
    private function waTerdaftar(): Collection
    {
        return Keluarga::whereNotNull('no_wa')->pluck('no_wa')
            ->map(fn ($wa) => self::normalisasiWa($wa))->filter()->flip();
    }

    /** @param array<int, string> $daftar */
    private function pilihan(Worksheet $sheet, string $rentang, array $daftar, string $judul, string $petunjuk, bool $bolehKosong): void
    {
        $v = new DataValidation;
        $v->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank($bolehKosong)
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
        return 'impor-kk:'.$userId.':'.$kunci;
    }
}
