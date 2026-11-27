<?php

namespace App\Http\Controllers\Rt;

use App\Http\Controllers\Controller;
use App\Services\Keluarga\ImporKeluarga;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import KK via Excel oleh Ketua RT (satu baris = satu KK).
 * RT tujuan selalu RT akun Ketua RT yang masuk, bukan dari isi file.
 */
class ImporKeluargaController extends Controller
{
    public function __construct(private ImporKeluarga $impor) {}

    public function form(Request $request): View
    {
        $this->rtId($request);

        return view('rt.keluarga.impor', ['pratinjau' => null, 'hasil' => session('hasil_impor')]);
    }

    public function template(): StreamedResponse
    {
        $ss = $this->impor->template();

        return response()->streamDownload(function () use ($ss) {
            (new Xlsx($ss))->save('php://output');
        }, 'template-import-kk.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function pratinjau(Request $request): View|RedirectResponse
    {
        $rtId = $this->rtId($request);
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048'],
        ], [
            'file.required' => 'Pilih file Excel terlebih dahulu.',
            'file.mimes' => 'File harus berformat .xlsx, .xls, atau .csv.',
            'file.max' => 'Ukuran file maksimal 2 MB.',
        ]);

        try {
            $pratinjau = $this->impor->pratinjau($request->file('file'), $rtId, (string) $request->user()->getKey());
        } catch (Exception|\PhpOffice\PhpSpreadsheet\Reader\Exception $e) {
            return back()->withErrors(['file' => 'File tidak dapat dibaca. Pastikan file dibuat dari template Excel.']);
        }

        if ($pratinjau['baris'] === []) {
            return back()->withErrors(['file' => 'File tidak berisi data. Isi mulai baris ke-2 sesuai template.']);
        }

        return view('rt.keluarga.impor', ['pratinjau' => $pratinjau, 'hasil' => null]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $rtId = $this->rtId($request);
        $request->validate(['kunci' => ['required', 'string', 'size:32']]);

        try {
            $hasil = $this->impor->simpan((string) $request->user()->getKey(), $request->input('kunci'), $rtId);
        } catch (\RuntimeException $e) {
            return redirect()->route('rt.keluarga.impor')->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('rt.keluarga.impor')->with('hasil_impor', $hasil);
    }

    /** Daftar link aktivasi hasil impor terakhir (CSV), hanya untuk Ketua RT yang mengimpor. */
    public function unduhLink(Request $request, string $kunci): StreamedResponse
    {
        $this->rtId($request);
        $data = $this->impor->ambilHasil((string) $request->user()->getKey(), $kunci);
        abort_if($data === null, 404, 'Daftar link sudah kedaluwarsa. Buat ulang link dari detail keluarga.');

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            fputcsv($out, ['Nama Kepala Keluarga', 'No KK', 'No WhatsApp', 'Link Aktivasi'], ';');
            foreach ($data as $d) {
                // Awalan ' menjaga angka panjang tetap teks di Excel.
                fputcsv($out, [$d['nama'], "'".$d['no_kk'], "'".$d['no_wa'], $d['link']], ';');
            }
            fclose($out);
        }, 'link-aktivasi-import-kk.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function rtId(Request $request): string
    {
        $rtId = $request->user()->rt_id;
        abort_if(! $rtId, 403, 'RT untuk akun Anda tidak terdefinisi.');

        return (string) $rtId;
    }
}
