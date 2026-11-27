<?php

/*
| Topik Pusat Bantuan untuk fitur yang belum tertulis di Manual Book (Word).
| Ikut dimasukkan saat `php artisan panduan:impor`, di akhir buku yang sesuai.
| Kunci = nomor buku (lihat config panduan.buku). Isi HTML memakai kelas yang sama dengan
| hasil parser Manual Book (pb-bagian, pb-langkah, pb-tips).
*/

return [
    // Ketua RT
    '02' => [
        [
            'bab_nomor' => '3',
            'bab_judul' => 'Data Penduduk dan Keluarga',
            'nomor' => '3.5',
            'judul' => 'Mengimpor data KK dari Excel (Import KK)',
            'kata_kunci' => ['Unduh template', 'Isi satu baris per KK', 'Unggah dan periksa', 'Simpan', 'Bagikan link aktivasi', 'import excel upload massal banyak kk sekaligus'],
            'isi_html' => '<p>Tombol <strong>Import KK (Excel)</strong> di halaman <strong>Manajemen Penduduk</strong> mendaftarkan banyak KK sekaligus. Satu baris Excel berisi satu KK: <strong>No KK</strong>, <strong>Nama Kepala Keluarga</strong>, <strong>Alamat</strong>, dan <strong>No WhatsApp</strong>. NIK dan data diri lain dilengkapi warga sendiri setelah akunnya aktif.</p>'
                . '<section class="pb-bagian pb-bagian-langkah"><h4>Langkah-langkah</h4><ol class="pb-langkah">'
                . '<li><strong>Unduh template.</strong> Buka <strong>Manajemen Penduduk</strong>, tekan <strong>Import KK (Excel)</strong>, lalu <strong>Unduh template Excel</strong>.</li>'
                . '<li><strong>Isi satu baris per KK.</strong> Hapus baris contoh. No KK 16 digit, nama kepala keluarga, alamat, dan nomor WhatsApp wajib diisi. Satu nomor WhatsApp hanya untuk satu KK.</li>'
                . '<li><strong>Unggah dan periksa.</strong> Pilih file (.xlsx, .xls, atau .csv, maksimal 2 MB dan 500 baris), lalu tekan <strong>Periksa data</strong>. Setiap baris diberi status <strong>Siap</strong> atau alasan kesalahannya, misalnya No KK sudah terdaftar atau nomor WhatsApp sudah dipakai KK lain.</li>'
                . '<li><strong>Simpan.</strong> Tekan <strong>Simpan N KK</strong>. Hanya baris bertanda Siap yang disimpan, semuanya ke RT Anda.</li>'
                . '<li><strong>Bagikan link aktivasi.</strong> Pada daftar hasil, tekan <strong>Kirim WA</strong> untuk mengirim link ke nomor masing-masing, atau <strong>Unduh daftar link (CSV)</strong>.</li>'
                . '</ol></section>'
                . '<section class="pb-bagian pb-bagian-hasil"><h4>Hasil yang terlihat</h4><ul><li>KK baru tampil di tab Daftar Kartu Keluarga dengan satu anggota (kepala keluarga) berlabel <strong>Data belum lengkap</strong>.</li><li>Pemegang akun membuat username dan password lewat link aktivasi, lalu melengkapi NIK dan data diri di Profil Keluarga.</li></ul></section>'
                . '<section class="pb-bagian pb-bagian-catatan"><h4>Catatan penting</h4><ul><li><strong>No KK berubah menjadi angka aneh (mis. 3,2E+15).</strong> Kolom No KK di Excel harus berformat Teks. Template sudah diatur begitu; jangan menyalin dari kolom berformat Angka.</li><li><strong>Baris yang dilewati</strong> tidak tersimpan. Perbaiki di Excel lalu import lagi; baris yang sudah tersimpan akan ditandai "No KK sudah terdaftar".</li><li>Link aktivasi yang terlewat dapat dibuat ulang dari detail keluarga (<strong>Buat ulang link</strong>).</li></ul><div class="pb-tips"><strong>Tips:</strong> Untuk data yang banyak, pecah per gang atau per 100 KK agar pemeriksaan lebih mudah.</div></section>',
        ],
    ],

    // Warga
    '01' => [
        [
            'bab_nomor' => '3',
            'bab_judul' => 'Profil Keluarga',
            'nomor' => '3.7',
            'judul' => 'Melengkapi NIK dan data diri',
            'kata_kunci' => ['Buka Profil Keluarga', 'Tekan Edit', 'Lengkapi data', 'Kirim', 'nik kosong data belum lengkap ktp'],
            'isi_html' => '<p>NIK dan unggahan KTP/KK tidak wajib saat data keluarga didaftarkan. Anggota yang datanya belum lengkap diberi label <strong>Data belum lengkap</strong> di Profil Keluarga. Data diri perlu dilengkapi sebelum mengajukan surat, karena surat pengantar memuat NIK, tempat dan tanggal lahir, jenis kelamin, agama, pekerjaan, dan status perkawinan.</p>'
                . '<section class="pb-bagian pb-bagian-langkah"><h4>Langkah-langkah</h4><ol class="pb-langkah">'
                . '<li><strong>Buka Profil Keluarga.</strong> Klik <strong>Profil Keluarga</strong> di sidebar. Arahkan kursor ke label <strong>Data belum lengkap</strong> untuk melihat data yang belum diisi.</li>'
                . '<li><strong>Tekan Edit</strong> pada baris anggota tersebut.</li>'
                . '<li><strong>Lengkapi data.</strong> Isi NIK (16 digit, boleh dikosongkan bila belum ingin diisi) dan data diri lainnya. Unggah scan KK tidak wajib.</li>'
                . '<li><strong>Kirim.</strong> Perubahan dikirim sebagai pengajuan dan berlaku setelah disetujui RT.</li>'
                . '</ol></section>'
                . '<section class="pb-bagian pb-bagian-catatan"><h4>Catatan penting</h4><ul><li>NIK hanya dipakai untuk layanan yang memerlukannya, seperti surat pengantar. NIK tidak ditampilkan di halaman publik.</li><li>Saat mengajukan surat dengan data yang belum lengkap, muncul pesan "Data diri pemohon belum lengkap" beserta data yang perlu diisi.</li></ul></section>',
        ],
        [
            'bab_nomor' => '12',
            'bab_judul' => 'Pertanyaan yang sering muncul (FAQ)',
            'jenis' => 'faq',
            'judul' => 'Apakah NIK dan foto KTP/KK wajib diisi?',
            'kata_kunci' => ['Pertanyaan yang sering muncul (FAQ)', 'nik ktp kk wajib opsional'],
            'isi_html' => '<p>Tidak. Yang wajib hanya Nomor KK. NIK dan foto KTP/KK boleh dikosongkan. Namun untuk mengajukan surat, NIK dan data diri pemohon harus lengkap. Lengkapi lewat Profil Keluarga, tombol Edit pada anggota.</p>',
        ],
    ],
];
