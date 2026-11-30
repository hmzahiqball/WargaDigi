<?php

/*
|--------------------------------------------------------------------------
| Wilayah RW pengelola aplikasi
|--------------------------------------------------------------------------
|
| Dipakai untuk mengisi otomatis alamat sesuai KK warga tetap (mis. hasil Import KK).
| Penulisan mengikuti tabel wilayah (dropdown provinsi -> kelurahan di form Tambah Keluarga).
| RT diambil dari akun Ketua RT yang mendaftarkan, bukan dari sini.
|
*/

return [
    'rw' => env('WILAYAH_RW', '021'),
    'kelurahan' => env('WILAYAH_KELURAHAN', 'Tanimulya'),
    'kecamatan' => env('WILAYAH_KECAMATAN', 'Ngamprah'),
    'kabupaten' => env('WILAYAH_KABUPATEN', 'Kabupaten Bandung Barat'),
    'provinsi' => env('WILAYAH_PROVINSI', 'Jawa Barat'),
];
