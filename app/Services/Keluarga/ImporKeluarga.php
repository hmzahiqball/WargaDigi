<?php

namespace App\Services\Keluarga;

use App\Models\Keluarga;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Import data KK dari Excel oleh Ketua RT: satu baris = satu KK.
 * Kolom: No KK, Nama Kepala Keluarga, Alamat, No WhatsApp.
 *
 * Alurnya dua langkah: pratinjau (baca + periksa, hasil disimpan sementara di cache per
 * pengguna) lalu simpan (hanya baris valid, diperiksa ulang). Data lain (NIK, TTL, dll.)
 * dilengkapi warga sendiri dari Profil Keluarga.
 */
class ImporKeluarga
{
    public const MAKS_BARIS = 500;

    public const KOLOM = ['No KK', 'Nama Kepala Keluarga', 'Alamat', 'No WhatsApp'];

    /** Masa simpan hasil pratinjau dan hasil impor (link aktivasi) di cache. */
    private const MENIT_CACHE = 30;

    public function __construct(private PendaftaranKeluarga $pendaftaran) {}

    /** Template Excel kosong: kolom No KK dan No WA berformat teks agar angka tidak berubah. */
    public function template(): Spreadsheet
    {
        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet()->setTitle('Data KK');
        $sheet->fromArray(self::KOLOM, null, 'A1');
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);
        $sheet->getStyle('A2:A1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('D2:D1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        // Satu baris contoh agar format jelas; baris ini dihapus pengguna sebelum mengunggah.
        $sheet->setCellValueExplicit('A2', '3217000000000000', DataType::TYPE_STRING);
        $sheet->setCellValue('B2', 'Contoh: Nama Kepala Keluarga');
        $sheet->setCellValue('C2', 'Contoh: Jl. Melati No. 1');
        $sheet->setCellValueExplicit('D2', '081200000000', DataType::TYPE_STRING);
        foreach (['A' => 22, 'B' => 32, 'C' => 40, 'D' => 18] as $kolom => $lebar) {
            $sheet->getColumnDimension($kolom)->setWidth($lebar);
        }
        $petunjuk = $ss->createSheet()->setTitle('Petunjuk');
        $petunjuk->fromArray([
            ['Petunjuk pengisian'],
            ['1. Satu baris untuk satu Kartu Keluarga (KK). Hapus baris contoh sebelum mengunggah.'],
            ['2. No KK wajib 16 digit angka dan belum terdaftar.'],
            ['3. Nama kepala keluarga dan alamat wajib diisi.'],
            ['4. No WhatsApp wajib, dipakai pemegang akun untuk masuk. Satu nomor hanya untuk satu KK.'],
            ['5. NIK, tanggal lahir, dan data lain dilengkapi warga sendiri setelah akunnya aktif.'],
            ['6. Maksimal '.self::MAKS_BARIS.' baris per file.'],
        ], null, 'A1');
        $petunjuk->getColumnDimension('A')->setWidth(95);
        $ss->setActiveSheetIndex(0);

        return $ss;
    }

    /**
     * Baca file lalu periksa setiap baris. Hasil disimpan di cache untuk langkah simpan.
     *
     * @return array{kunci: string, baris: array<int, array<string, mixed>>, valid: int, error: int}
     */
    public function pratinjau(UploadedFile $file, string $rtId, string $userId): array
    {
        $baris = $this->periksa($this->baca($file), $rtId);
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
     *
     * @return array{disimpan: array<int, array<string, string>>, dilewati: array<int, array<string, mixed>>, kunci_hasil: string}
     */
    public function simpan(string $userId, string $kunci, string $rtId): array
    {
        $data = $this->ambilPratinjau($userId, $kunci);
        if (! $data || $data['rt_id'] !== $rtId) {
            throw new \RuntimeException('Pratinjau tidak ditemukan atau sudah kedaluwarsa. Unggah ulang file Excel.');
        }
        Cache::forget($this->kunciCache($userId, $kunci));

        $calon = collect($data['baris'])->where('valid', true)->values();
        // Periksa ulang terhadap database terkini (pratinjau bisa berumur beberapa menit).
        $ulang = collect($this->periksa($calon->map(fn ($b) => [$b['nomor'], $b['no_kk'], $b['nama'], $b['alamat'], $b['no_wa']])->all(), $rtId));

        $disimpan = [];
        $dilewati = [];
        foreach ($ulang as $b) {
            if (! $b['valid']) {
                $dilewati[] = $b;

                continue;
            }
            try {
                $hasil = $this->pendaftaran->daftarkan(
                    ['no_kk' => $b['no_kk'], 'alamat' => $b['alamat'], 'no_wa' => $b['no_wa']],
                    [['nama_lengkap' => $b['nama'], 'no_wa' => $b['no_wa'], 'status_hubungan_keluarga' => 'Kepala Keluarga']],
                    0, $rtId, 'tetap'
                );
                $disimpan[] = [
                    'nama' => $b['nama'],
                    'no_kk' => $b['no_kk'],
                    'no_wa' => $b['no_wa'],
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

    /** Daftar link aktivasi hasil impor (untuk diunduh), atau null bila kedaluwarsa. */
    public function ambilHasil(string $userId, string $kunciHasil): ?array
    {
        return Cache::get($this->kunciCache($userId, 'hasil-'.$kunciHasil));
    }

    /**
     * Baca baris data (tanpa header) sebagai teks: [nomor baris, no_kk, nama, alamat, no_wa].
     *
     * @return array<int, array{0:int,1:string,2:string,3:string,4:string}>
     */
    public function baca(UploadedFile $file): array
    {
        $reader = IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($file->getRealPath())->getSheet(0);

        $hasil = [];
        foreach ($sheet->getRowIterator(2) as $row) {
            $nilai = [];
            foreach (['A', 'B', 'C', 'D'] as $kolom) {
                $sel = $sheet->getCell($kolom.$row->getRowIndex());
                $v = $sel->getValue();
                // Angka besar dari Excel (mis. 3.217E+15) diubah ke teks tanpa notasi ilmiah.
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
     * Periksa baris: format, isian wajib, ganda di file, dan sudah terdaftar di database.
     *
     * @param  array<int, array{0:int,1:string,2:string,3:string,4:string}>  $baris
     * @return array<int, array<string, mixed>>
     */
    public function periksa(array $baris, string $rtId): array
    {
        if (count($baris) > self::MAKS_BARIS) {
            $baris = array_slice($baris, 0, self::MAKS_BARIS + 1);
        }
        $semuaKk = collect($baris)->map(fn ($b) => preg_replace('/\D/', '', $b[1]))->filter()->all();
        $kkTerdaftar = Keluarga::whereIn('no_kk', $semuaKk)->pluck('no_kk')->flip();
        $waTerdaftar = $this->waTerdaftar();

        $kkDiFile = [];
        $waDiFile = [];
        $hasil = [];
        foreach ($baris as $i => [$nomor, $kk, $nama, $alamat, $wa]) {
            $error = [];
            if ($i >= self::MAKS_BARIS) {
                $hasil[] = ['nomor' => $nomor, 'no_kk' => $kk, 'nama' => $nama, 'alamat' => $alamat, 'no_wa' => $wa, 'valid' => false,
                    'error' => ['Melebihi batas '.self::MAKS_BARIS.' baris per file. Pecah menjadi beberapa file.']];
                break;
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
                $error[] = 'Alamat wajib diisi.';
            } elseif (mb_strlen($alamat) > 255) {
                $error[] = 'Alamat maksimal 255 karakter.';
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
                'valid' => $error === [],
                'error' => $error,
            ];
        }

        return $hasil;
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

    private function kunciCache(string $userId, string $kunci): string
    {
        return 'impor-kk:'.$userId.':'.$kunci;
    }
}
