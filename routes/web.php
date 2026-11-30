<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InformasiController;
use App\Http\Controllers\TransparansiController;
use App\Http\Controllers\BeritaController;
use App\Http\Controllers\UmkmController;
use App\Http\Controllers\LayananController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Warga\DashboardController;
use App\Http\Controllers\Warga\BeritaController as WargaBeritaController;
use App\Http\Controllers\Warga\KeluargaController;
use App\Http\Controllers\Warga\SuratController;
use App\Http\Controllers\Warga\AgendaController;
use App\Http\Controllers\Warga\GaleriUmkmController;
use App\Http\Controllers\Warga\KelolaUmkmController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\RwController;
use App\Http\Controllers\RtController;
use App\Http\Controllers\Rw\MasterRtController;
use App\Http\Controllers\OpKontenController;
use App\Http\Controllers\OpKeuanganController;
use App\Http\Controllers\LaporanKeuanganPublicController;
use App\Http\Controllers\PersetujuanKeuanganController;
use App\Http\Controllers\OpKonten\AgendaController as OpKontenAgendaController;
use App\Http\Controllers\OpKonten\GaleriController as OpKontenGaleriController;
use App\Http\Controllers\OpKonten\BeritaController as OpKontenBeritaController;
use App\Http\Controllers\OpKonten\PengumumanController as OpKontenPengumumanController;
use App\Http\Controllers\TagihanController;
use App\Http\Controllers\Warga\TagihanController as WargaTagihanController;
use App\Http\Controllers\PendudukController;
use App\Http\Controllers\MutasiDocumentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PushSubscriptionController;

// Notifikasi in-app & Web Push — untuk semua user yang login (lintas peran).
Route::middleware('auth')->group(function () {
    Route::get('/notifikasi/{id}/baca', [NotificationController::class, 'read'])->name('notifications.read.generic');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    // OCR baca dokumen (KK/KTP) untuk form Tambah Keluarga.
    Route::post('/ocr/baca-kk', [\App\Http\Controllers\OcrController::class, 'bacaKk'])->name('ocr.baca-kk');
    Route::post('/ocr/baca-ktp', [\App\Http\Controllers\OcrController::class, 'bacaKtp'])->name('ocr.baca-ktp');
    Route::post('/ocr/simpan-ktp', [\App\Http\Controllers\OcrController::class, 'simpanKtp'])->name('ocr.simpan-ktp');
    Route::post('/ocr/parse-ktp', [\App\Http\Controllers\OcrController::class, 'parseKtp'])->name('ocr.parse-ktp');
    Route::post('/ocr/simpan-kk', [\App\Http\Controllers\OcrController::class, 'simpanKk'])->name('ocr.simpan-kk');
    Route::post('/ocr/parse-kk', [\App\Http\Controllers\OcrController::class, 'parseKk'])->name('ocr.parse-kk');
    // Preview KTP/KK sementara (privat, hanya pemilik) sebelum formulir disimpan.
    Route::get('/dokumen-sementara/{nama}', [\App\Http\Controllers\OcrController::class, 'lihatSementara'])
        ->where('nama', '[A-Za-z0-9]{40}\.(jpg|jpeg|png|pdf)')->name('dokumen-sementara.lihat');

    // Dropdown wilayah bertingkat (provinsi → kelurahan).
    Route::get('/wilayah/anak', [\App\Http\Controllers\WilayahController::class, 'anak'])->name('wilayah.anak');
});

// Pusat Bantuan (sumber: Manual Book, lihat config/panduan.php). Terbuka untuk publik:
// pengguna masuk melihat panduan peran aktifnya; pengunjung membaca panduan umum + Warga,
// topik peran lain tampil judulnya dan meminta masuk saat dibuka (lihat PusatBantuanController).
Route::get('/pusat-bantuan', [\App\Http\Controllers\PusatBantuanController::class, 'index'])->name('bantuan.index');
Route::get('/pusat-bantuan/cari', [\App\Http\Controllers\PusatBantuanController::class, 'cari'])
    ->middleware('throttle:60,1')->name('bantuan.cari');
Route::get('/pusat-bantuan/{slug}', [\App\Http\Controllers\PusatBantuanController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')->name('bantuan.show');

// LandingPage & Shared Domain: UMKM
Route::get('/', [HomeController::class, 'index'])->name('home');
// PWA: manifest dan ikon aplikasi mengikuti Pengaturan Sistem (bawaan: public/icons).
Route::get('/manifest.webmanifest', [\App\Http\Controllers\PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/ikon-aplikasi/{varian}.png', [\App\Http\Controllers\PwaController::class, 'ikon'])->whereIn('varian', ['192', '512', 'maskable'])->name('pwa.ikon');
// Halaman Informasi (statistik warga) ditutup untuk publik karena terlalu membuka data; alamat lama dialihkan ke beranda.
// Aktifkan kembali: Route::get('/informasi', [InformasiController::class, 'index'])->name('informasi');
Route::redirect('/informasi', '/')->name('informasi');
Route::get('/transparansi', [TransparansiController::class, 'index'])->name('transparansi');
Route::get('/transparansi/{id}/pdf', [TransparansiController::class, 'downloadPdf'])->name('transparansi.download-pdf');
Route::get('/berita', [BeritaController::class, 'index'])->name('berita');
Route::get('/berita/{id}', [BeritaController::class, 'show'])->name('berita.show');
// Agenda publik: kalender kegiatan, agenda mendatang, arsip, dan detail (tanpa RSVP).
Route::get('/agenda', [\App\Http\Controllers\AgendaPublikController::class, 'index'])->name('agenda');
Route::get('/agenda/{agenda}', [\App\Http\Controllers\AgendaPublikController::class, 'show'])->name('agenda.show');
Route::get('/layanan-mandiri', [LayananController::class, 'index'])->name('layanan-mandiri');

// Shared Domain: UMKM (Galeri, Koleksi, Usaha, Produk)
Route::get('/galeri', [GaleriUmkmController::class, 'index'])->name('umkm.galeri');
Route::get('/galeri/koleksi/{tipe?}', [GaleriUmkmController::class, 'koleksiProduk'])->name('umkm.koleksi');
Route::get('/usaha/{id?}', [UmkmController::class, 'detailUsaha'])->name('umkm.usaha.show');
Route::get('/produk/{id}', [UmkmController::class, 'detailProduk'])->name('produk.show');

Route::get('/pojok-umkm', [UmkmController::class, 'index'])->name('pojok-umkm');
Route::get('/pojok-umkm/usaha/{id?}', [UmkmController::class, 'detailUsaha'])->name('pojok-umkm.detail_usaha');
Route::get('/public/usaha/{id?}', [UmkmController::class, 'detailUsaha'])->name('public.umkm.usaha.show');
Route::get('/pojok-umkm/produk/{id}', [UmkmController::class, 'detailProduk'])->name('public.umkm.produk.show');
Route::get('/galeri/detail-usaha/{id?}', [UmkmController::class, 'detailUsaha'])->name('umkm.detail_usaha');
Route::match(['get', 'post'], '/usaha/{id}/klik-wa', [UmkmController::class, 'trackWaClick'])
    ->middleware('throttle:30,1')
    ->name('umkm.usaha.track-wa');

// Redirect /warga/galeri routes
Route::redirect('/warga/galeri', '/galeri')->name('warga.umkm.galeri');
Route::get('/warga/galeri/koleksi/{tipe?}', function($tipe = null) {
    return redirect()->route('umkm.koleksi', $tipe ? ['tipe' => $tipe] : []);
})->name('warga.umkm.koleksi');
Route::get('/warga/galeri/usaha/{id?}', function($id = null) {
    return redirect()->route('umkm.usaha.show', $id ? ['id' => $id] : []);
})->name('warga.umkm.usaha.show');
Route::get('/warga/galeri/detail-usaha/{id?}', function($id = null) {
    return redirect()->route('umkm.usaha.show', $id ? ['id' => $id] : []);
})->name('warga.umkm.detail_usaha');
Route::get('/warga/galeri/produk/{id}', function($id) {
    return redirect()->route('produk.show', ['id' => $id]);
})->name('warga.umkm.produk.detail');
Route::redirect('/galeri/kelola', '/warga/galeri/kelola');

//Auth
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Pemilihan & penggantian peran aktif (akun multi-peran).
// Hanya butuh 'auth' (tanpa RoleMiddleware) agar user multi-peran yang belum
// memilih tetap bisa membuka halaman ini tanpa loop redirect.
Route::middleware('auth')->group(function () {
    Route::get('/pilih-peran', [\App\Http\Controllers\RoleSwitchController::class, 'show'])->name('pilih-peran');
    Route::post('/pilih-peran', [\App\Http\Controllers\RoleSwitchController::class, 'store'])->name('pilih-peran.store');
    // Ganti peran = kembali ke halaman pilih peran (reset pilihan saat ini).
    Route::post('/ganti-peran', [\App\Http\Controllers\RoleSwitchController::class, 'switch'])->name('ganti-peran');
});

Route::get('/register', [RegisterController::class, 'register'])->name('register');
// Aktivasi via token/link dari RT (Opsi B, tanpa OTP).
Route::get('/aktivasi/t/{token}', [RegisterController::class, 'aktivasiToken'])->name('aktivasi.token');
Route::post('/aktivasi/t/{token}', [RegisterController::class, 'prosesAktivasiToken'])->name('aktivasi.token.proses');

// Admin Routes (Role: Admin Aplikasi)
Route::middleware(['auth', 'role:Admin Aplikasi'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/pengaturan-sistem', [AdminController::class, 'pengaturanSistem'])->name('admin.pengaturan-sistem');
    Route::post('/pengaturan-sistem', [AdminController::class, 'updatePengaturanSistem'])->name('admin.pengaturan-sistem.update');
    Route::get('/manajemen-hak-akses', [AdminController::class, 'manajemenHakAkses'])->name('admin.manajemen-hak-akses');
    Route::post('/manajemen-hak-akses/pengurus', [AdminController::class, 'storePengurus'])->name('admin.manajemen-hak-akses.pengurus.store');
    Route::put('/manajemen-hak-akses/{id}', [AdminController::class, 'updateHakAkses'])->name('admin.manajemen-hak-akses.update');
    Route::get('/log-aktivitas', [AdminController::class, 'logAktivitas'])->name('admin.log-aktivitas');
    Route::delete('/log-aktivitas', [AdminController::class, 'hapusLogAktivitas'])->name('admin.log-aktivitas.hapus');
    // Master kategori transaksi (umum) untuk Admin.
    Route::get('/kategori-transaksi', [\App\Http\Controllers\KategoriTransaksiController::class, 'index'])->name('admin.kategori-transaksi.index');
    Route::post('/kategori-transaksi', [\App\Http\Controllers\KategoriTransaksiController::class, 'store'])->name('admin.kategori-transaksi.store');
    Route::put('/kategori-transaksi/{id}', [\App\Http\Controllers\KategoriTransaksiController::class, 'update'])->name('admin.kategori-transaksi.update');
    Route::delete('/kategori-transaksi/{id}', [\App\Http\Controllers\KategoriTransaksiController::class, 'destroy'])->name('admin.kategori-transaksi.destroy');
    Route::get('/pejabat', [\App\Http\Controllers\Admin\PejabatController::class, 'index'])->name('admin.pejabat.index');
    Route::post('/pejabat', [\App\Http\Controllers\Admin\PejabatController::class, 'store'])->name('admin.pejabat.store');
    Route::get('/pejabat/riwayat', [\App\Http\Controllers\Admin\PejabatController::class, 'riwayat'])->name('admin.pejabat.riwayat');
    Route::post('/pejabat/{id}/aktifkan', [\App\Http\Controllers\Admin\PejabatController::class, 'aktifkan'])->name('admin.pejabat.aktifkan');
    // Pengaturan Halaman Utama (banner dan footer landing page).
    Route::get('/halaman-utama', [\App\Http\Controllers\Admin\HalamanUtamaController::class, 'edit'])->name('admin.halaman-utama');
    Route::post('/halaman-utama', [\App\Http\Controllers\Admin\HalamanUtamaController::class, 'update'])->name('admin.halaman-utama.update');
    Route::get('/arsip-data-warga', [AdminController::class, 'arsipDataWarga'])->name('admin.arsip-data-warga');
    Route::get('/manajemen-data', [AdminController::class, 'manajemenData'])->name('admin.manajemen-data');
});

// RW (Role: Admin RW, Ketua RW)
// Import Penduduk tingkat RW (1 baris = 1 orang, RT per baris), untuk Admin RW dan Admin Aplikasi.
// Didaftarkan sebelum grup RW agar /rw/penduduk/impor tidak tertangkap /rw/penduduk/{id}.
Route::middleware(['auth', 'role:Admin RW,Admin Aplikasi'])->prefix('rw/penduduk/impor')->name('rw.penduduk.impor')->group(function () {
    Route::get('/', [\App\Http\Controllers\Rw\ImporPendudukController::class, 'form'])->name('');
    Route::get('/template', [\App\Http\Controllers\Rw\ImporPendudukController::class, 'template'])->name('.template');
    Route::post('/pratinjau', [\App\Http\Controllers\Rw\ImporPendudukController::class, 'pratinjau'])
        ->middleware('throttle:20,1')->name('.pratinjau');
    Route::post('/simpan', [\App\Http\Controllers\Rw\ImporPendudukController::class, 'simpan'])->name('.simpan');
    Route::get('/link/{kunci}', [\App\Http\Controllers\Rw\ImporPendudukController::class, 'unduhLink'])
        ->where('kunci', '[A-Za-z0-9]{32}')->name('.link');
});

Route::middleware(['auth', 'role:Admin RW,Ketua RW'])->prefix('rw')->name('rw.')->group(function () {
    Route::get('/dashboard', [RwController::class, 'dashboard'])->name('dashboard');
    Route::get('/rekap-iuran', [\App\Http\Controllers\SetoranRtController::class, 'rekapRw'])->name('rekap-iuran');
    Route::get('/', [RwController::class, 'dashboard']);

    // Pusat Informasi: konten yang sudah terbit (hanya dilihat)
    Route::get('/pusat-informasi', [\App\Http\Controllers\Rw\PusatInformasiController::class, 'index'])->name('pusat-informasi.index');
    // Persetujuan Konten (menu Persetujuan): seluruh berita, agenda, dan pengumuman (RT dan RW) hanya oleh Admin RW
    Route::get('/persetujuan-konten', [\App\Http\Controllers\Rw\PersetujuanKontenController::class, 'index'])->name('persetujuan-konten.index');
    Route::put('/persetujuan-konten/berita/{id}/approve', [\App\Http\Controllers\Rw\PersetujuanKontenController::class, 'approveBerita'])->name('persetujuan-konten.berita.approve');
    Route::put('/persetujuan-konten/berita/{id}/reject', [\App\Http\Controllers\Rw\PersetujuanKontenController::class, 'rejectBerita'])->name('persetujuan-konten.berita.reject');
    Route::put('/persetujuan-konten/agenda/{id}/approve', [\App\Http\Controllers\Rw\PersetujuanKontenController::class, 'approveAgenda'])->name('persetujuan-konten.agenda.approve');
    Route::put('/persetujuan-konten/agenda/{id}/reject', [\App\Http\Controllers\Rw\PersetujuanKontenController::class, 'rejectAgenda'])->name('persetujuan-konten.agenda.reject');
    Route::put('/persetujuan-konten/pengumuman/{id}/approve', [\App\Http\Controllers\Rw\PersetujuanKontenController::class, 'approvePengumuman'])->name('persetujuan-konten.pengumuman.approve');
    Route::put('/persetujuan-konten/pengumuman/{id}/reject', [\App\Http\Controllers\Rw\PersetujuanKontenController::class, 'rejectPengumuman'])->name('persetujuan-konten.pengumuman.reject');

    // Master Data RT (CRUD)
    Route::get('/rt', [MasterRtController::class, 'index'])->name('master-rt.index');
    Route::post('/rt', [MasterRtController::class, 'store'])->name('master-rt.store');
    Route::put('/rt/{id}', [MasterRtController::class, 'update'])->name('master-rt.update');
    Route::delete('/rt/{id}', [MasterRtController::class, 'destroy'])->name('master-rt.destroy');

    // Persetujuan Dokumen
    Route::get('/persetujuan-dokumen', [RwController::class, 'persetujuanDokumen'])->name('persetujuan-dokumen');
    Route::get('/riwayat-dokumen', [RwController::class, 'riwayatDokumen'])->name('riwayat-dokumen');
    Route::post('/surat/{id}/approve', [RwController::class, 'approveDokumen'])->name('surat.approve');
    Route::post('/surat/{id}/reject', [RwController::class, 'rejectDokumen'])->name('surat.reject');
    Route::get('/surat/{id}/preview', [RwController::class, 'previewSurat'])->name('surat.preview');

    // UMKM
    // Pojok UMKM RW: daftar usaha disetujui. Persetujuan dan yang ditolak ada di menu Persetujuan.
    Route::get('/umkm', [RwController::class, 'umkm'])->name('umkm.index');
    Route::get('/persetujuan-umkm', [RwController::class, 'persetujuanUmkm'])->name('persetujuan-umkm');
    Route::get('/umkm/usaha/{id}', [RwController::class, 'detailUsahaUmkm'])->name('umkm.usaha.detail');
    Route::post('/umkm/{id}/approve', [RwController::class, 'approveUmkm'])->name('umkm.approve');
    Route::post('/umkm/{id}/reject', [RwController::class, 'rejectUmkm'])->name('umkm.reject');
    Route::post('/umkm/{id}/nonaktifkan', [RwController::class, 'nonaktifkanUmkm'])->name('umkm.nonaktifkan');
    Route::post('/umkm/{id}/aktifkan', [RwController::class, 'aktifkanUmkm'])->name('umkm.aktifkan');

    // Persetujuan Keuangan
    Route::get('/persetujuan-keuangan', [PersetujuanKeuanganController::class, 'index'])->name('persetujuan-keuangan.index');
    Route::put('/persetujuan-keuangan/{id}/approve', [PersetujuanKeuanganController::class, 'approve'])->name('persetujuan-keuangan.approve');
    Route::put('/persetujuan-keuangan/{id}/reject', [PersetujuanKeuanganController::class, 'reject'])->name('persetujuan-keuangan.reject');

    // Mutasi Warga
    Route::get('/mutasi-warga', [\App\Http\Controllers\Rw\MutasiWargaController::class, 'index'])->name('mutasi.index');
    Route::post('/mutasi-warga/{id}/approve', [\App\Http\Controllers\Rw\MutasiWargaController::class, 'approve'])->name('mutasi.approve');
    Route::post('/mutasi-warga/{id}/reject', [\App\Http\Controllers\Rw\MutasiWargaController::class, 'reject'])->name('mutasi.reject');
    Route::get('/mutasi-warga/{id}/dokumen', [MutasiDocumentController::class, 'show'])->name('mutasi.dokumen');

    // Manajemen Penduduk
    Route::get('/penduduk', [PendudukController::class, 'index'])->name('penduduk.index');
    Route::get('/penduduk/export', [PendudukController::class, 'export'])->name('penduduk.export');
    Route::get('/penduduk/{id}', [PendudukController::class, 'show'])->name('penduduk.show');
    // Detail keluarga (hanya lihat, view bersama dengan RT).
    Route::get('/keluarga/{keluarga}', [\App\Http\Controllers\Rt\KeluargaController::class, 'show'])->name('keluarga.show');
});

//RT (Role: Ketua RT)
Route::middleware(['auth', 'role:Ketua RT'])->prefix('rt')->group(function () {
    Route::get('/dashboard', [RtController::class, 'dashboard'])->name('rt.dashboard');
    Route::get('/', [RtController::class, 'dashboard']);
    Route::get('/persetujuan-dokumen', [RtController::class, 'persetujuanDokumen'])->name('rt.persetujuan-dokumen');
    Route::get('/riwayat-dokumen', [RtController::class, 'riwayatDokumen'])->name('rt.riwayat-dokumen');
    Route::post('/surat/{id}/approve', [RtController::class, 'approveDokumen'])->name('rt.surat.approve');
    Route::post('/surat/{id}/reject', [RtController::class, 'rejectDokumen'])->name('rt.surat.reject');
    Route::get('/surat/{id}/preview', [RtController::class, 'previewSurat'])->name('rt.surat.preview');

    // Persetujuan Keuangan
    Route::get('/persetujuan-keuangan', [PersetujuanKeuanganController::class, 'index'])->name('rt.persetujuan-keuangan.index');
    Route::put('/persetujuan-keuangan/{id}/approve', [PersetujuanKeuanganController::class, 'approve'])->name('rt.persetujuan-keuangan.approve');
    Route::put('/persetujuan-keuangan/{id}/reject', [PersetujuanKeuanganController::class, 'reject'])->name('rt.persetujuan-keuangan.reject');

    // Pusat Informasi: konten yang sudah terbit (hanya dilihat)
    Route::get('/pusat-informasi', [\App\Http\Controllers\Rw\PusatInformasiController::class, 'index'])->name('rt.pusat-informasi.index');
    // Mutasi Warga
    Route::get('/mutasi-warga', [\App\Http\Controllers\Rt\MutasiWargaController::class, 'index'])->name('rt.mutasi.index');
    Route::post('/mutasi-warga/{id}/approve', [\App\Http\Controllers\Rt\MutasiWargaController::class, 'approve'])->name('rt.mutasi.approve');
    Route::post('/mutasi-warga/{id}/reject', [\App\Http\Controllers\Rt\MutasiWargaController::class, 'reject'])->name('rt.mutasi.reject');
    Route::get('/mutasi-warga/{id}/dokumen', [MutasiDocumentController::class, 'show'])->name('rt.mutasi.dokumen');

    Route::get('/penduduk', [PendudukController::class, 'indexRt'])->name('rt.penduduk.index');
    Route::get('/penduduk/export', [PendudukController::class, 'exportRt'])->name('rt.penduduk.export');
    Route::get('/penduduk/{id}', [PendudukController::class, 'show'])->name('rt.penduduk.show');

    // Pendataan Keluarga & Kepala Keluarga oleh RT.
    Route::get('/keluarga/create', [\App\Http\Controllers\Rt\KeluargaController::class, 'create'])->name('rt.keluarga.create');
    Route::post('/keluarga', [\App\Http\Controllers\Rt\KeluargaController::class, 'store'])->name('rt.keluarga.store');
    // Import KK via Excel (1 baris = 1 KK). Didaftarkan sebelum /keluarga/{keluarga}.
    Route::get('/keluarga/impor', [\App\Http\Controllers\Rt\ImporKeluargaController::class, 'form'])->name('rt.keluarga.impor');
    Route::get('/keluarga/impor/template', [\App\Http\Controllers\Rt\ImporKeluargaController::class, 'template'])->name('rt.keluarga.impor.template');
    Route::post('/keluarga/impor/pratinjau', [\App\Http\Controllers\Rt\ImporKeluargaController::class, 'pratinjau'])
        ->middleware('throttle:20,1')->name('rt.keluarga.impor.pratinjau');
    Route::post('/keluarga/impor/simpan', [\App\Http\Controllers\Rt\ImporKeluargaController::class, 'simpan'])->name('rt.keluarga.impor.simpan');
    Route::get('/keluarga/impor/link/{kunci}', [\App\Http\Controllers\Rt\ImporKeluargaController::class, 'unduhLink'])
        ->where('kunci', '[A-Za-z0-9]{32}')->name('rt.keluarga.impor.link');
    // Detail satu keluarga (KK) + daftar anggota.
    Route::get('/keluarga/{keluarga}', [\App\Http\Controllers\Rt\KeluargaController::class, 'show'])->name('rt.keluarga.show');
    // Buat ulang link aktivasi akun pemegang keluarga.
    Route::post('/keluarga/{keluarga}/aktivasi-ulang', [\App\Http\Controllers\Rt\KeluargaController::class, 'regenerateActivation'])->name('rt.keluarga.aktivasi-ulang');
    // Tambah anggota keluarga (tanpa akun) ke sebuah keluarga.
    Route::post('/keluarga/{keluarga}/anggota', [\App\Http\Controllers\Rt\KeluargaController::class, 'storeAnggota'])->name('rt.keluarga.anggota.store');
});

// Operator Konten Routes (Role: Op Konten RW, Op Konten RT)
Route::middleware(['auth', 'role:Op Konten RW,Op Konten RT,Op. Konten RW,Op. Konten RT,Op Konten RW,Op Konten RT'])->group(function () {
    Route::prefix('op-konten')->name('opkonten.')->group(function () {
        Route::get('/dashboard', [OpKontenController::class, 'dashboard'])->name('dashboard');
        Route::get('/berita', [OpKontenBeritaController::class, 'index'])->name('berita.index');
        Route::post('/berita', [OpKontenBeritaController::class, 'store'])->name('berita.store');
        Route::put('/berita/{berita}', [OpKontenBeritaController::class, 'update'])->name('berita.update');
        Route::delete('/berita/{berita}', [OpKontenBeritaController::class, 'destroy'])->name('berita.destroy');
        Route::put('/berita/{berita}/submit', [OpKontenBeritaController::class, 'submit'])->name('berita.submit');
        Route::put('/berita/{berita}/archive', [OpKontenBeritaController::class, 'archive'])->name('berita.archive');
        Route::put('/berita/{berita}/unarchive', [OpKontenBeritaController::class, 'unarchive'])->name('berita.unarchive');
        Route::put('/berita/{berita}/revoke', [OpKontenBeritaController::class, 'revoke'])->name('berita.revoke');
        Route::get('/agenda', [OpKontenAgendaController::class, 'index'])->name('agenda.index');
        Route::post('/agenda', [OpKontenAgendaController::class, 'store'])->name('agenda.store');
        Route::put('/agenda/{agenda}', [OpKontenAgendaController::class, 'update'])->name('agenda.update');
        Route::delete('/agenda/{agenda}', [OpKontenAgendaController::class, 'destroy'])->name('agenda.destroy');
        Route::post('/agenda/{agenda}/submit', [OpKontenAgendaController::class, 'submitToReview'])->name('agenda.submitToReview');
        Route::post('/agenda/{agenda}/revoke', [OpKontenAgendaController::class, 'revokeToDraft'])->name('agenda.revokeToDraft');
        Route::get('/galeri', [OpKontenGaleriController::class, 'index'])->name('galeri.index');
        Route::get('/galeri/{id}', [OpKontenGaleriController::class, 'show'])->name('galeri.show');
        Route::post('/galeri', [OpKontenGaleriController::class, 'store'])->name('galeri.store');
        Route::put('/galeri/{id}', [OpKontenGaleriController::class, 'update'])->name('galeri.update');
        Route::delete('/galeri/{id}', [OpKontenGaleriController::class, 'destroy'])->name('galeri.destroy');
        Route::get('/pengumuman', [OpKontenPengumumanController::class, 'index'])->name('pengumuman.index');
        Route::post('/pengumuman', [OpKontenPengumumanController::class, 'store'])->name('pengumuman.store');
        Route::put('/pengumuman/{id}', [OpKontenPengumumanController::class, 'update'])->name('pengumuman.update');
        Route::delete('/pengumuman/{id}', [OpKontenPengumumanController::class, 'destroy'])->name('pengumuman.destroy');
        Route::post('/pengumuman/{id}/submit', [OpKontenPengumumanController::class, 'submit'])->name('pengumuman.submit');
        Route::post('/pengumuman/{id}/cancel-submit', [OpKontenPengumumanController::class, 'cancelSubmit'])->name('pengumuman.cancel-submit');
        Route::put('/pengumuman/{id}/archive', [OpKontenPengumumanController::class, 'archive'])->name('pengumuman.archive');
        Route::put('/pengumuman/{id}/unarchive', [OpKontenPengumumanController::class, 'unarchive'])->name('pengumuman.unarchive');
        // Master kategori konten: hanya Operator Konten RW; Operator Konten RT hanya memakai.
        Route::middleware('role:Op Konten RW,Op. Konten RW')->group(function () {
            Route::get('/kategori-konten', [\App\Http\Controllers\OpKonten\KategoriKontenController::class, 'index'])->name('kategori.index');
            Route::post('/kategori-konten', [\App\Http\Controllers\OpKonten\KategoriKontenController::class, 'store'])->name('kategori.store');
            Route::put('/kategori-konten/{id}', [\App\Http\Controllers\OpKonten\KategoriKontenController::class, 'update'])->name('kategori.update');
            Route::delete('/kategori-konten/{id}', [\App\Http\Controllers\OpKonten\KategoriKontenController::class, 'destroy'])->name('kategori.destroy');
        });
        Route::get('/', [OpKontenController::class, 'dashboard']);
    });
    Route::get('/opkonten/dashboard', [OpKontenController::class, 'dashboard']);
});

// Operator Keuangan Routes (Role: Op. Keuangan RW, Op. Keuangan RT, DKM)
Route::middleware(['auth', 'role:Op Keuangan RW,Op Keuangan RT,DKM,Op. Keuangan RW,Op. Keuangan RT,Op Keuangan RW,Op Keuangan RT'])->group(function () {
    Route::prefix('op-keuangan')->group(function () {
        Route::get('/dashboard', [OpKeuanganController::class, 'dashboard'])->name('opkeuangan.dashboard');
        Route::get('/transaksi', [OpKeuanganController::class, 'transaksiIndex'])->name('opkeuangan.transaksi.index');
        Route::post('/transaksi', [OpKeuanganController::class, 'transaksiStore'])->name('opkeuangan.transaksi.store');
        Route::put('/transaksi/{id}', [OpKeuanganController::class, 'transaksiUpdate'])->name('opkeuangan.transaksi.update');
        Route::delete('/transaksi/{id}', [OpKeuanganController::class, 'transaksiDestroy'])->name('opkeuangan.transaksi.destroy');
        Route::get('/laporan', [OpKeuanganController::class, 'laporanIndex'])->name('opkeuangan.laporan.index');
        Route::post('/laporan', [OpKeuanganController::class, 'laporanStore'])->name('opkeuangan.laporan.store');
        Route::delete('/laporan/{id}', [OpKeuanganController::class, 'laporanDestroy'])->name('opkeuangan.laporan.destroy');
        Route::put('/laporan/{id}/publish', [OpKeuanganController::class, 'publishLaporan'])->name('opkeuangan.laporan.publish');
        Route::put('/laporan/{id}/submit', [OpKeuanganController::class, 'submitLaporan'])->name('opkeuangan.laporan.submit');

        // Iuran Bulanan Warga (dikelola Bendahara RT): grid tahunan + verifikasi.
        Route::get('/iuran-bulanan', [\App\Http\Controllers\IuranController::class, 'index'])->name('opkeuangan.iuran-bulanan.index');
        Route::post('/iuran-bulanan/master', [\App\Http\Controllers\IuranController::class, 'simpanMaster'])->name('opkeuangan.iuran-bulanan.master');
        Route::post('/iuran-bulanan/lunas', [\App\Http\Controllers\IuranController::class, 'tandaiLunas'])->name('opkeuangan.iuran-bulanan.lunas');
        Route::delete('/iuran-bulanan/{id}/batal', [\App\Http\Controllers\IuranController::class, 'batalkan'])->name('opkeuangan.iuran-bulanan.batal');
        Route::post('/iuran-bulanan/ingatkan', [\App\Http\Controllers\IuranController::class, 'ingatkan'])->name('opkeuangan.iuran-bulanan.ingatkan');
        Route::put('/iuran-bulanan/{id}/setujui', [\App\Http\Controllers\IuranController::class, 'setujui'])->name('opkeuangan.iuran-bulanan.setujui');
        Route::put('/iuran-bulanan/{id}/tolak', [\App\Http\Controllers\IuranController::class, 'tolak'])->name('opkeuangan.iuran-bulanan.tolak');

        // Setoran kolektif RT ke RW (RT mencatat, RW mengonfirmasi).
        Route::get('/setoran', [\App\Http\Controllers\SetoranRtController::class, 'index'])->name('opkeuangan.setoran.index');
        Route::post('/setoran', [\App\Http\Controllers\SetoranRtController::class, 'store'])->name('opkeuangan.setoran.store');
        Route::post('/setoran/pengaturan', [\App\Http\Controllers\SetoranRtController::class, 'simpanPengaturan'])->name('opkeuangan.setoran.pengaturan');
        Route::delete('/setoran/{id}', [\App\Http\Controllers\SetoranRtController::class, 'destroy'])->name('opkeuangan.setoran.destroy');
        Route::put('/setoran/{id}/konfirmasi', [\App\Http\Controllers\SetoranRtController::class, 'konfirmasi'])->name('opkeuangan.setoran.konfirmasi');
        Route::put('/setoran/{id}/tolak', [\App\Http\Controllers\SetoranRtController::class, 'tolak'])->name('opkeuangan.setoran.tolak');
        Route::put('/setoran/{id}/batalkan', [\App\Http\Controllers\SetoranRtController::class, 'batalkan'])->name('opkeuangan.setoran.batalkan');
        // Master kategori transaksi (khusus unit) untuk Operator Keuangan.
        Route::get('/kategori-transaksi', [\App\Http\Controllers\KategoriTransaksiController::class, 'index'])->name('opkeuangan.kategori-transaksi.index');
        Route::post('/kategori-transaksi', [\App\Http\Controllers\KategoriTransaksiController::class, 'store'])->name('opkeuangan.kategori-transaksi.store');
        Route::put('/kategori-transaksi/{id}', [\App\Http\Controllers\KategoriTransaksiController::class, 'update'])->name('opkeuangan.kategori-transaksi.update');
        Route::delete('/kategori-transaksi/{id}', [\App\Http\Controllers\KategoriTransaksiController::class, 'destroy'])->name('opkeuangan.kategori-transaksi.destroy');

        // Tagihan / Iuran
        Route::get('/rekening', [TagihanController::class, 'rekeningIndex'])->name('opkeuangan.rekening.index');
        Route::post('/rekening', [TagihanController::class, 'rekeningSave'])->name('opkeuangan.rekening.save');
        Route::get('/iuran', [TagihanController::class, 'iuranIndex'])->name('opkeuangan.iuran.index');
        Route::get('/iuran/{id}', [TagihanController::class, 'iuranDetail'])->name('opkeuangan.iuran.detail');
        Route::post('/tagihan', [TagihanController::class, 'tagihanStore'])->name('opkeuangan.tagihan.store');
        Route::put('/pembayaran/{id}/ceklis', [TagihanController::class, 'ceklisBayar'])->name('opkeuangan.pembayaran.ceklis');
        Route::put('/pembayaran/{id}/approve', [TagihanController::class, 'approvePembayaran'])->name('opkeuangan.pembayaran.approve');
        Route::put('/pembayaran/{id}/reject', [TagihanController::class, 'rejectPembayaran'])->name('opkeuangan.pembayaran.reject');
        Route::post('/pembayaran/{id}/broadcast', [TagihanController::class, 'broadcastReminder'])->name('opkeuangan.pembayaran.broadcast');

        Route::get('/', [OpKeuanganController::class, 'dashboard']);
    });
    Route::get('/opkeuangan/dashboard', [OpKeuanganController::class, 'dashboard']);
});


// API: Agenda Kehadiran Count
Route::middleware(['auth'])->get('/api/agenda/{agendaId}/kehadiran-count', function($agendaId) {
    $count = \App\Models\AgendaKehadiran::where('agenda_id', $agendaId)
        ->where('status_kehadiran', 'Hadir')
        ->count();
    return response()->json(['success' => true, 'total_hadir' => $count]);
})->name('api.agenda.kehadiran.count');

// Warga
Route::middleware(['auth', 'role:Warga'])->prefix('warga')->name('warga.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/berita', [WargaBeritaController::class, 'index'])->name('berita.index');
    Route::get('/agenda', [AgendaController::class, 'index'])->name('agenda.index');
    Route::get('/agenda/{agenda}', [AgendaController::class, 'show'])->name('agenda.show');
    Route::post('/agenda/rsvp', [AgendaController::class, 'rsvp'])->name('agenda.rsvp');
    Route::get('/keluarga', [KeluargaController::class, 'index'])->name('keluarga.index');
    Route::get('/keluarga/riwayat', [KeluargaController::class, 'riwayat'])->name('keluarga.riwayat');
    Route::get('/keluarga/edit', [KeluargaController::class, 'edit'])->name('keluarga.edit');
    Route::put('/keluarga/update', [KeluargaController::class, 'update'])->name('keluarga.update');
    // Pemindahan pemegang akun keluarga ke anggota lain (pengajuan → ACC RT).
    Route::get('/keluarga/pindah-akun', [KeluargaController::class, 'pindahAkunForm'])->name('keluarga.pindah-akun');
    Route::post('/keluarga/pindah-akun', [KeluargaController::class, 'pindahAkunStore'])->name('keluarga.pindah-akun.store');
    // Pengelolaan anggota keluarga (pola RT: halaman penuh + pengajuan mutasi).
    Route::get('/keluarga/anggota/create', [KeluargaController::class, 'createAnggota'])->name('keluarga.anggota.create');
    Route::post('/keluarga/anggota', [KeluargaController::class, 'storeAnggota'])->name('keluarga.anggota.store');
    Route::get('/keluarga/anggota/{id}', [KeluargaController::class, 'showAnggota'])->name('keluarga.anggota.show');
    Route::get('/keluarga/anggota/{id}/edit', [KeluargaController::class, 'editAnggota'])->name('keluarga.anggota.edit');
    Route::put('/keluarga/anggota/{id}', [KeluargaController::class, 'updateAnggota'])->name('keluarga.anggota.update');
    Route::get('/surat', [SuratController::class, 'index'])->name('surat.index');
    Route::post('/surat', [SuratController::class, 'store'])->name('surat.store');
    Route::get('/surat/{id}/pdf', [SuratController::class, 'downloadPdf'])->name('surat.download-pdf');
    Route::get('/surat/{id}/download', [SuratController::class, 'downloadPdf'])->name('surat.download');

    // Iuran bulanan warga (kartu 12 bulan + ajukan bayar)
    Route::get('/iuran', [WargaTagihanController::class, 'iuranIndex'])->name('iuran.index');
    Route::post('/iuran/ajukan', [WargaTagihanController::class, 'iuranAjukan'])->name('iuran.ajukan');

    // Tagihan Warga (insidental)
    Route::get('/tagihan', [WargaTagihanController::class, 'index'])->name('tagihan.index');
    Route::post('/tagihan/{id}/bayar', [WargaTagihanController::class, 'bayar'])->name('tagihan.bayar');
    Route::get('/tagihan/{id}/resi', [WargaTagihanController::class, 'downloadResi'])->name('tagihan.resi');
    Route::get('/notifikasi/{id}/read', [DashboardController::class, 'markNotificationAsRead'])->name('notifications.read');

    // UMKM Galeri Baru
    Route::get('/galeri/produk/{id}', [GaleriUmkmController::class, 'detailProduk'])->name('umkm.produk.detail');
    Route::get('/galeri/daftar', [GaleriUmkmController::class, 'createUsaha'])->name('umkm.daftar');
    Route::post('/galeri/daftar', [GaleriUmkmController::class, 'storeUsaha'])->name('umkm.store-usaha');

    Route::get('/galeri/kelola', [KelolaUmkmController::class, 'index'])->name('umkm.kelola');
    Route::put('/galeri/usaha/{id}', [KelolaUmkmController::class, 'updateUsaha'])->name('umkm.update-usaha');
    Route::put('/galeri/usaha/{id}/ajukan-ulang', [KelolaUmkmController::class, 'ajukanUlangUsaha'])->name('umkm.ajukan-ulang');
    Route::post('/galeri/usaha/{id}/sampul', [KelolaUmkmController::class, 'updateSampulUsaha'])->name('umkm.update-sampul');
    Route::get('/galeri/kelola/produk/create', [KelolaUmkmController::class, 'createProduk'])->name('umkm.produk.create');
    Route::post('/galeri/kelola/produk', [KelolaUmkmController::class, 'storeProduk'])->name('umkm.produk.store');
    Route::put('/galeri/kelola/produk/{id}', [KelolaUmkmController::class, 'updateProduk'])->name('umkm.produk.update');
    Route::delete('/galeri/kelola/produk/{id}', [KelolaUmkmController::class, 'destroyProduk'])->name('umkm.produk.destroy');
});

// Publik Laporan Keuangan (All Authenticated Users)
Route::middleware(['auth'])->group(function () {
    Route::get('/laporan-keuangan', [LaporanKeuanganPublicController::class, 'index'])->name('laporan-keuangan.publik');
    Route::get('/laporan-keuangan/{id}/pdf', [LaporanKeuanganPublicController::class, 'downloadPdf'])->name('laporan-keuangan.pdf');
    Route::get('/laporan-keuangan/{id}/excel', [LaporanKeuanganPublicController::class, 'downloadExcel'])->name('laporan-keuangan.excel');
});

// Pengaturan Tanda Tangan & Stempel default (Ketua RT & Ketua RW).
Route::middleware(['auth', 'role:Ketua RT,Ketua RW'])->group(function () {
    Route::get('/pengaturan/tanda-tangan', [\App\Http\Controllers\TandaTanganController::class, 'edit'])->name('pengaturan.ttd.edit');
    Route::post('/pengaturan/tanda-tangan', [\App\Http\Controllers\TandaTanganController::class, 'update'])->name('pengaturan.ttd.update');
    Route::get('/pengaturan/tanda-tangan/file/{jenis}', [\App\Http\Controllers\TandaTanganController::class, 'file'])->name('pengaturan.ttd.file');
});

// Storage File Serving Fallback (Windows Dev Server compatibility)
Route::get('/storage/{path}', function ($path) {
    $filePath = storage_path('app/public/' . $path);
    if (!file_exists($filePath)) {
        abort(404);
    }
    $mime = mime_content_type($filePath) ?: 'application/octet-stream';
    return response()->file($filePath, ['Content-Type' => $mime]);
})->where('path', '.*')->name('storage.file');
