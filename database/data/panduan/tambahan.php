<?php

/*
| Topik Pusat Bantuan untuk fitur yang belum tertulis di Manual Book (Word).
| Ikut dimasukkan saat `php artisan panduan:impor`, di akhir buku yang sesuai.
| Kunci = nomor buku (lihat config panduan.buku). Isi HTML memakai kelas yang sama dengan
| hasil parser Manual Book (pb-bagian, pb-langkah, pb-tips).
*/

return [
    // Admin RW
    '05' => [
        [
            'bab_nomor' => '4',
            'bab_judul' => 'Manajemen Penduduk',
            'nomor' => '4.4',
            'judul' => 'Mengimpor data penduduk dari Excel (Import Penduduk)',
            'kata_kunci' => ['Unduh template', 'Isi satu baris per orang', 'Kelompokkan per KK', 'Unggah dan periksa', 'Simpan', 'import excel penduduk massal kepengurusan'],
            'isi_html' => '<p>Tombol <strong>Import Penduduk (Excel)</strong> di <strong>Manajemen Penduduk</strong> mendaftarkan penduduk seluruh RW sekaligus, satu baris untuk satu orang dengan RT dipilih per baris. Fitur ini juga dipakai untuk menyiapkan data pengurus sebelum diatur di Kepengurusan.</p>'
                . '<section class="pb-bagian pb-bagian-langkah"><h4>Langkah-langkah</h4><ol class="pb-langkah"><li><strong>Unduh template.</strong> Di <strong>Manajemen Penduduk</strong>, tekan <strong>Import Penduduk (Excel)</strong>, lalu <strong>Unduh template Excel</strong>.</li><li><strong>Isi satu baris per orang.</strong> Kolom: RT, No KK, Nama Lengkap, Hubungan Keluarga, NIK (opsional), No WhatsApp, Alamat Domisili, dan Status Warga. RT, Hubungan Keluarga, dan Status Warga dipilih dari daftar.</li><li><strong>Kelompokkan per KK.</strong> Orang dengan No KK yang sama menjadi satu KK. Setiap KK wajib punya tepat satu <strong>Kepala Keluarga</strong> yang mengisi No WhatsApp, Alamat Domisili, dan Status Warga. Semua baris satu KK harus ber-RT sama.</li><li><strong>Unggah dan periksa.</strong> Pratinjau menampilkan setiap KK beserta anggotanya. KK yang punya satu saja baris bermasalah tidak ikut disimpan.</li><li><strong>Simpan</strong>, lalu bagikan link aktivasi ke WhatsApp kepala keluarga (<strong>Kirim WA</strong> atau <strong>Unduh daftar link</strong>).</li></ol></section>'
                . '<section class="pb-bagian pb-bagian-hasil"><h4>Hasil yang terlihat</h4><ul><li>KK masuk ke RT yang ditulis di setiap baris dan langsung tampil di Manajemen Penduduk RT tersebut.</li><li>Semua penduduk hasil import, termasuk yang tanpa NIK, bisa dipilih di <strong>Kepengurusan</strong>.</li><li>Warga Tetap: alamat sesuai KK langsung terisi. Warga Tidak Tetap: dilengkapi warga sendiri.</li></ul></section>',
        ],
    ],

    // Admin Aplikasi
    '10' => [
        [
            'bab_nomor' => '4',
            'bab_judul' => 'Kepengurusan',
            'nomor' => '4.4',
            'judul' => 'Menyiapkan data pengurus lewat Import Data Penduduk',
            'kata_kunci' => ['Import data penduduk', 'Tetapkan pejabat', 'Buat akun pengurus', 'database kosong reset pengurus import penduduk'],
            'isi_html' => '<p>Pejabat dipilih dari data penduduk. Bila data penduduk masih kosong (mis. setelah database dikosongkan), tekan <strong>Import Data Penduduk</strong> di halaman <strong>Kepengurusan</strong>. NIK pengurus boleh kosong.</p>'
                . '<section class="pb-bagian pb-bagian-langkah"><h4>Langkah-langkah</h4><ol class="pb-langkah"><li><strong>Unduh template.</strong> Tekan <strong>Import Data Penduduk</strong>, lalu <strong>Unduh template Excel</strong>.</li><li><strong>Isi satu baris per orang.</strong> Kolom: RT, No KK, Nama Lengkap, Hubungan Keluarga, NIK (opsional), No WhatsApp, Alamat Domisili, dan Status Warga. RT, Hubungan Keluarga, dan Status Warga dipilih dari daftar.</li><li><strong>Kelompokkan per KK.</strong> Orang dengan No KK yang sama menjadi satu KK. Setiap KK wajib punya tepat satu <strong>Kepala Keluarga</strong> yang mengisi No WhatsApp, Alamat Domisili, dan Status Warga. Semua baris satu KK harus ber-RT sama.</li><li><strong>Unggah dan periksa.</strong> Pratinjau menampilkan setiap KK beserta anggotanya. KK yang punya satu saja baris bermasalah tidak ikut disimpan.</li><li><strong>Simpan</strong>, lalu bagikan link aktivasi ke WhatsApp kepala keluarga (<strong>Kirim WA</strong> atau <strong>Unduh daftar link</strong>).</li></ol></section>'
                . '<section class="pb-bagian pb-bagian-hasil"><h4>Hasil yang terlihat</h4><ul><li>KK masuk ke RT yang ditulis di setiap baris dan langsung tampil di Manajemen Penduduk RT tersebut.</li><li>Semua penduduk hasil import, termasuk yang tanpa NIK, bisa dipilih di <strong>Kepengurusan</strong>.</li><li>Warga Tetap: alamat sesuai KK langsung terisi. Warga Tidak Tetap: dilengkapi warga sendiri.</li></ul></section>'
                . '<section class="pb-bagian pb-bagian-catatan"><h4>Catatan penting</h4><ul><li>Setelah import, tetapkan pejabat di <strong>Kepengurusan</strong>, lalu buat akunnya di <strong>Manajemen Hak Akses</strong> dengan sumber <strong>Ambil dari warga</strong>.</li><li>Kepala keluarga hasil import sudah punya akun warga yang belum aktif (bertanda <strong>akun warga belum aktif</strong>). Saat dibuatkan akun pengurus, akun itu dipakai: username dan password diganti isian Anda, peran Warga tetap ada, dan link aktivasi lamanya tidak berlaku lagi.</li><li>Peran Ketua RT dan Ketua RW hanya bisa diberikan kepada pejabat Ketua RT/RW yang aktif.</li></ul></section>',
        ],
    ],

    // Ketua RT
    '02' => [
        [
            'bab_nomor' => '3',
            'bab_judul' => 'Data Penduduk dan Keluarga',
            'nomor' => '3.5',
            'judul' => 'Mengimpor data KK dari Excel (Import KK)',
            'kata_kunci' => ['Unduh template', 'Isi satu baris per KK', 'Unggah dan periksa', 'Simpan', 'Bagikan link aktivasi', 'import excel upload massal banyak kk sekaligus'],
            'isi_html' => '<p>Tombol <strong>Import KK (Excel)</strong> di halaman <strong>Manajemen Penduduk</strong> mendaftarkan banyak KK sekaligus. Satu baris Excel berisi satu KK: <strong>No KK</strong>, <strong>Nama Kepala Keluarga</strong>, <strong>Alamat Domisili</strong>, <strong>No WhatsApp</strong>, dan <strong>Status Warga</strong>. NIK, alamat sesuai KK, dan data diri lain dilengkapi warga sendiri setelah akunnya aktif.</p>'
                . '<section class="pb-bagian pb-bagian-langkah"><h4>Langkah-langkah</h4><ol class="pb-langkah">'
                . '<li><strong>Unduh template.</strong> Buka <strong>Manajemen Penduduk</strong>, tekan <strong>Import KK (Excel)</strong>, lalu <strong>Unduh template Excel</strong>.</li>'
                . '<li><strong>Isi satu baris per KK.</strong> Hapus baris contoh. No KK 16 digit, nama kepala keluarga, alamat domisili (tempat tinggal sekarang), dan nomor WhatsApp wajib diisi. Pilih <strong>Status Warga</strong> dari daftar: <strong>Tetap</strong> atau <strong>Tidak Tetap</strong>. Satu nomor WhatsApp hanya untuk satu KK.</li>'
                . '<li><strong>Unggah dan periksa.</strong> Pilih file (.xlsx, .xls, atau .csv, maksimal 2 MB dan 500 baris), lalu tekan <strong>Periksa data</strong>. Setiap baris diberi status <strong>Siap</strong> atau alasan kesalahannya, misalnya No KK sudah terdaftar atau nomor WhatsApp sudah dipakai KK lain.</li>'
                . '<li><strong>Simpan.</strong> Tekan <strong>Simpan N KK</strong>. Hanya baris bertanda Siap yang disimpan, semuanya ke RT Anda.</li>'
                . '<li><strong>Bagikan link aktivasi.</strong> Pada daftar hasil, tekan <strong>Kirim WA</strong> untuk mengirim link ke nomor masing-masing, atau <strong>Unduh daftar link (CSV)</strong>.</li>'
                . '</ol></section>'
                . '<section class="pb-bagian pb-bagian-hasil"><h4>Hasil yang terlihat</h4><ul><li>KK baru tampil di tab Daftar Kartu Keluarga dengan satu anggota (kepala keluarga) berlabel <strong>Data belum lengkap</strong>.</li><li>Alamat dari Excel tersimpan sebagai <strong>Alamat Domisili</strong>.</li><li><strong>Warga Tetap:</strong> Alamat (sesuai KK) langsung terisi, yaitu alamat tersebut ditambah RT Anda, RW 021, Kel. Tanimulya, Kec. Ngamprah, Kabupaten Bandung Barat.</li><li><strong>Warga Tidak Tetap:</strong> Alamat (sesuai KK) tampil <strong>Belum diisi</strong> sampai warga melengkapinya.</li><li>Pemegang akun membuat username dan password lewat link aktivasi, lalu melengkapi NIK dan data diri di Profil Keluarga, serta alamat sesuai KK lewat <strong>Ajukan Perubahan KK</strong>.</li></ul></section>'
                . '<section class="pb-bagian pb-bagian-catatan"><h4>Catatan penting</h4><ul><li><strong>No KK berubah menjadi angka aneh (mis. 3,2E+15).</strong> Kolom No KK di Excel harus berformat Teks. Template sudah diatur begitu; jangan menyalin dari kolom berformat Angka.</li><li><strong>Baris yang dilewati</strong> tidak tersimpan. Perbaiki di Excel lalu import lagi; baris yang sudah tersimpan akan ditandai "No KK sudah terdaftar".</li><li>Link aktivasi yang terlewat dapat dibuat ulang dari detail keluarga (<strong>Buat ulang link</strong>).</li></ul><div class="pb-tips"><strong>Tips:</strong> Untuk data yang banyak, pecah per gang atau per 100 KK agar pemeriksaan lebih mudah.</div></section>',
        ],
    ],

    // Warga
    '01' => [
        [
            'bab_nomor' => '3',
            'bab_judul' => 'Profil Keluarga',
            'nomor' => '3.7',
            'judul' => 'Melengkapi NIK, data diri, dan alamat KK',
            'kata_kunci' => ['Buka Profil Keluarga', 'Tekan Edit', 'Lengkapi data', 'Kirim', 'Lengkapi alamat sesuai KK', 'nik kosong data belum lengkap ktp alamat kk'],
            'isi_html' => '<p>NIK dan unggahan KTP/KK tidak wajib saat data keluarga didaftarkan. Anggota yang datanya belum lengkap diberi label <strong>Data belum lengkap</strong> di Profil Keluarga. Data diri dan alamat sesuai KK perlu dilengkapi sebelum mengajukan surat, karena surat pengantar memuat NIK, tempat dan tanggal lahir, jenis kelamin, agama, pekerjaan, status perkawinan, dan alamat.</p>'
                . '<section class="pb-bagian pb-bagian-langkah"><h4>Langkah-langkah</h4><ol class="pb-langkah">'
                . '<li><strong>Buka Profil Keluarga.</strong> Klik <strong>Profil Keluarga</strong> di sidebar. Arahkan kursor ke label <strong>Data belum lengkap</strong> untuk melihat data yang belum diisi.</li>'
                . '<li><strong>Tekan Edit</strong> pada baris anggota tersebut.</li>'
                . '<li><strong>Lengkapi data.</strong> Isi NIK (16 digit, boleh dikosongkan bila belum ingin diisi) dan data diri lainnya. Unggah scan KK tidak wajib.</li>'
                . '<li><strong>Kirim.</strong> Perubahan dikirim sebagai pengajuan dan berlaku setelah disetujui RT.</li>'
                . '<li><strong>Lengkapi alamat sesuai KK.</strong> Bila Alamat (sesuai KK) bertanda <strong>Belum diisi</strong>, tekan <strong>Ajukan Perubahan KK</strong>, isi alamat persis seperti di Kartu Keluarga, lalu kirim.</li>'
                . '</ol></section>'
                . '<section class="pb-bagian pb-bagian-catatan"><h4>Catatan penting</h4><ul><li>NIK hanya dipakai untuk layanan yang memerlukannya, seperti surat pengantar. NIK tidak ditampilkan di halaman publik.</li><li>Saat mengajukan surat dengan data yang belum lengkap, muncul pesan "Data diri pemohon belum lengkap" beserta data yang perlu diisi.</li></ul></section>',
        ],
        [
            'bab_nomor' => '12',
            'bab_judul' => 'Pertanyaan yang sering muncul (FAQ)',
            'jenis' => 'faq',
            'judul' => 'Apakah NIK dan foto KTP/KK wajib diisi?',
            'kata_kunci' => ['Pertanyaan yang sering muncul (FAQ)', 'nik ktp kk wajib opsional'],
            'isi_html' => '<p>Tidak. Yang wajib hanya Nomor KK. NIK dan foto KTP/KK boleh dikosongkan. Namun untuk mengajukan surat, NIK, data diri pemohon, dan alamat sesuai KK harus lengkap. Data diri dilengkapi lewat tombol Edit pada anggota, alamat sesuai KK lewat Ajukan Perubahan KK.</p>',
        ],
    ],
];
