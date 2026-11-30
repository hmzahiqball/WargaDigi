<?php

namespace App\Http\Controllers\Rw;

use App\Http\Controllers\Controller;
use App\Services\Keluarga\ImporPenduduk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import Penduduk tingkat RW (Admin RW dan Admin Aplikasi): satu baris = satu orang,
 * RT per baris. Dipakai antara lain untuk menyiapkan data kepengurusan.
 */
class ImporPendudukController extends Controller
{
    public function __construct(private ImporPenduduk $impor) {}

    public function form(): View
    {
        return view('rw.penduduk.impor', ['pratinjau' => null, 'hasil' => session('hasil_impor_penduduk')]);
    }

    public function template(): StreamedResponse
    {
        $ss = $this->impor->template();

        return response()->streamDownload(function () use ($ss) {
            (new Xlsx($ss))->save('php://output');
        }, 'template-import-penduduk.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function pratinjau(Request $request): View|RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:4096'],
        ], [
            'file.required' => 'Pilih file Excel terlebih dahulu.',
            'file.mimes' => 'File harus berformat .xlsx, .xls, atau .csv.',
            'file.max' => 'Ukuran file maksimal 4 MB.',
        ]);

        try {
            $pratinjau = $this->impor->pratinjau($request->file('file'), (string) $request->user()->getKey());
        } catch (SpreadsheetException|ReaderException $e) {
            return back()->withErrors(['file' => 'File tidak dapat dibaca. Pastikan file dibuat dari template Excel.']);
        }

        if ($pratinjau['baris'] === 0) {
            return back()->withErrors(['file' => 'File tidak berisi data. Isi mulai baris ke-2 sesuai template.']);
        }

        return view('rw.penduduk.impor', ['pratinjau' => $pratinjau, 'hasil' => null]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $request->validate(['kunci' => ['required', 'string', 'size:32']]);

        try {
            $hasil = $this->impor->simpan((string) $request->user()->getKey(), $request->input('kunci'));
        } catch (\RuntimeException $e) {
            return redirect()->route('rw.penduduk.impor')->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('rw.penduduk.impor')->with('hasil_impor_penduduk', $hasil);
    }

    /** Daftar link aktivasi hasil impor terakhir (CSV), hanya untuk pengguna yang mengimpor. */
    public function unduhLink(Request $request, string $kunci): StreamedResponse
    {
        $data = $this->impor->ambilHasil((string) $request->user()->getKey(), $kunci);
        abort_if($data === null, 404, 'Daftar link sudah kedaluwarsa. Buat ulang link dari detail keluarga.');

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['RT', 'Nama Kepala Keluarga', 'No KK', 'No WhatsApp', 'Jumlah Anggota', 'Link Aktivasi'], ';');
            foreach ($data as $d) {
                fputcsv($out, [$d['rt'], $d['nama'], "'".$d['no_kk'], "'".$d['no_wa'], $d['jumlah'], $d['link']], ';');
            }
            fclose($out);
        }, 'link-aktivasi-import-penduduk.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
