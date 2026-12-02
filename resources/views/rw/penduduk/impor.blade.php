@extends('layouts.global')

@section('title', 'Import Data KK')

@php
    $wa62 = fn ($no) => preg_replace('/^0/', '62', preg_replace('/\D/', '', (string) $no));
    $adminRw = auth()->user()->activeRole() === 'Admin RW';
    $kembali = $adminRw ? route('rw.penduduk.index') : route('admin.pejabat.index');
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1">Import Data KK</h2>
        <p class="text-muted mb-0">Daftarkan KK seluruh RW dari file Excel. Satu baris untuk satu KK, RT dipilih per baris.</p>
    </div>
    <a href="{{ $kembali }}" class="btn btn-light border" style="border-radius: 0.5rem;">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

@if($errors->any())
    <div class="alert alert-danger" style="border-radius:0.5rem;" role="alert" data-testid="impor-error">
        <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

@if($hasil)
    <div class="admin-card mb-4" data-testid="hasil-impor-penduduk">
        <div class="admin-card-body">
            <div class="d-flex align-items-start gap-3 flex-wrap mb-3">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 text-success" style="width:48px;height:48px;"><i class="bi bi-check2-circle fs-4"></i></span>
                <div class="flex-grow-1">
                    <h5 class="fw-bold mb-1">{{ count($hasil['disimpan']) }} KK berhasil didaftarkan</h5>
                    <p class="text-muted small mb-0">
                        KK langsung tampil di Manajemen Penduduk RT masing-masing dan kepala keluarganya bisa dipilih di Kepengurusan.
                        Bagikan link aktivasi ke WhatsApp masing-masing.
                        @if(count($hasil['dilewati'])) <strong class="text-danger">{{ count($hasil['dilewati']) }} baris dilewati</strong> (lihat di bawah). @endif
                    </p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    @if(count($hasil['disimpan']))
                        <a href="{{ route('rw.penduduk.impor.link', $hasil['kunci_hasil']) }}" class="btn btn-outline-success" style="border-radius:0.5rem;" data-testid="unduh-link-aktivasi-penduduk">
                            <i class="bi bi-download me-1"></i> Unduh daftar link (CSV)
                        </a>
                    @endif
                    @unless($adminRw)
                        <a href="{{ route('admin.pejabat.index') }}" class="btn btn-success" style="border-radius:0.5rem;"><i class="bi bi-person-vcard me-1"></i> Atur Kepengurusan</a>
                    @endunless
                </div>
            </div>

            @if(count($hasil['disimpan']))
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>RT</th><th>Kepala Keluarga</th><th>No KK</th><th>No WhatsApp</th><th class="text-end">Link aktivasi</th></tr></thead>
                        <tbody>
                            @foreach($hasil['disimpan'] as $i => $d)
                                @php
                                    $pesan = 'Assalamualaikum ' . $d['nama'] . ', akun WargaDigi keluarga Anda sudah dibuat. '
                                        . 'Buka link berikut untuk membuat username dan password: ' . $d['link'];
                                @endphp
                                <tr>
                                    <td>{{ $d['rt'] }}</td>
                                    <td class="fw-semibold">
                                        @if($adminRw)
                                            <a href="{{ route('rw.keluarga.show', $d['keluarga_id']) }}" class="text-decoration-none text-dark">{{ $d['nama'] }}</a>
                                        @else
                                            {{ $d['nama'] }}
                                        @endif
                                    </td>
                                    <td class="font-monospace small">{{ $d['no_kk'] }}</td>
                                    <td class="small">{{ $d['no_wa'] }}</td>
                                    <td class="text-end text-nowrap">
                                        <input type="hidden" id="linkImporP{{ $i }}" value="{{ $d['link'] }}">
                                        <button type="button" class="btn btn-sm btn-light border btn-salin" data-target="linkImporP{{ $i }}"><i class="bi bi-clipboard me-1"></i>Salin</button>
                                        <a href="https://wa.me/{{ $wa62($d['no_wa']) }}?text={{ rawurlencode($pesan) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success"><i class="bi bi-whatsapp me-1"></i>Kirim WA</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if(count($hasil['dilewati']))
                <h6 class="fw-bold mt-4 mb-2 text-danger">Baris yang dilewati</h6>
                <ul class="small mb-0">
                    @foreach($hasil['dilewati'] as $b)
                        <li>Baris {{ $b['nomor'] }} ({{ $b['nama'] ?: 'tanpa nama' }}): {{ implode(' ', $b['error']) }}</li>
                    @endforeach
                </ul>
            @endif

            <div class="mt-4">
                <a href="{{ route('rw.penduduk.impor') }}" class="btn btn-light border" style="border-radius:0.5rem;"><i class="bi bi-upload me-1"></i> Import file lain</a>
            </div>
        </div>
    </div>

@elseif($pratinjau)
    <div class="admin-card mb-4" data-testid="pratinjau-impor-penduduk">
        <div class="admin-card-body">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">Periksa data sebelum disimpan</h5>
                    <p class="text-muted small mb-0">Hanya baris bertanda <strong>Siap</strong> yang disimpan. Perbaiki baris bermasalah di Excel lalu import lagi.</p>
                </div>
                <div class="d-flex gap-2">
                    <span class="badge rounded-pill text-bg-success px-3 py-2" data-testid="jumlah-valid">{{ $pratinjau['valid'] }} siap</span>
                    <span class="badge rounded-pill {{ $pratinjau['error'] ? 'text-bg-danger' : 'text-bg-light border' }} px-3 py-2" data-testid="jumlah-error">{{ $pratinjau['error'] }} bermasalah</span>
                </div>
            </div>

            <div class="table-responsive" style="max-height: 60vh;">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light" style="position: sticky; top: 0;">
                        <tr><th>Baris</th><th>RT</th><th>No KK</th><th>Kepala Keluarga</th><th>Alamat Domisili</th><th>No WhatsApp</th><th>Status Warga</th><th>Pemeriksaan</th></tr>
                    </thead>
                    <tbody>
                        @foreach($pratinjau['baris'] as $b)
                            <tr class="{{ $b['valid'] ? '' : 'table-danger' }}" data-testid="baris-impor">
                                <td class="text-muted small">{{ $b['nomor'] }}</td>
                                <td class="small">{{ $b['rt'] ?: '-' }}</td>
                                <td class="font-monospace small">{{ $b['no_kk'] }}</td>
                                <td>{{ $b['nama'] }}</td>
                                <td class="small">{{ $b['alamat'] }}</td>
                                <td class="small">{{ $b['no_wa'] }}</td>
                                <td class="small">{{ $b['status_label'] ?: '-' }}</td>
                                <td class="small">
                                    @if($b['valid'])
                                        <span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Siap</span>
                                    @else
                                        <span class="text-danger"><i class="bi bi-x-circle me-1"></i>{{ implode(' ', $b['error']) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('rw.penduduk.impor.simpan') }}" class="mt-4 d-flex gap-2 flex-wrap">
                @csrf
                <input type="hidden" name="kunci" value="{{ $pratinjau['kunci'] }}">
                <button type="submit" class="btn btn-success" style="border-radius:0.5rem;" @disabled($pratinjau['valid'] === 0) data-testid="btn-simpan-impor-penduduk">
                    <i class="bi bi-save me-1"></i> Simpan {{ $pratinjau['valid'] }} KK
                </button>
                <a href="{{ route('rw.penduduk.impor') }}" class="btn btn-light border" style="border-radius:0.5rem;">Batal, unggah file lain</a>
            </form>
        </div>
    </div>

@else
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="admin-card h-100">
                <div class="admin-card-body">
                    <h5 class="fw-bold mb-3"><i class="bi bi-list-ol me-2 text-success"></i>Langkah</h5>
                    <ol class="small ps-3 mb-3">
                        <li class="mb-2"><strong>Unduh template</strong>, lalu isi satu baris untuk satu KK.</li>
                        <li class="mb-2">Kolom: <strong>RT</strong>, <strong>No KK</strong> (16 digit), <strong>Nama Kepala Keluarga</strong>, <strong>Alamat Domisili</strong>, <strong>No WhatsApp</strong>, dan <strong>Status Warga</strong>. Formatnya sama dengan Import KK Ketua RT, ditambah kolom RT.</li>
                        <li class="mb-2"><strong>Unggah file</strong> dan periksa pratinjaunya. Baris bermasalah tidak ikut disimpan.</li>
                        <li><strong>Bagikan link aktivasi</strong>, lalu atur pengurus di <strong>Kepengurusan</strong>.</li>
                    </ol>
                    <p class="small text-muted mb-3">KK masuk ke RT yang dipilih di setiap baris. Anggota keluarga lain, NIK, dan data diri dilengkapi warga sendiri dari Profil Keluarga.</p>
                    <a href="{{ route('rw.penduduk.impor.template') }}" class="btn btn-outline-success" style="border-radius:0.5rem;" data-testid="unduh-template-impor-penduduk">
                        <i class="bi bi-file-earmark-excel me-1"></i> Unduh template Excel
                    </a>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="admin-card h-100">
                <div class="admin-card-body">
                    <h5 class="fw-bold mb-3"><i class="bi bi-upload me-2 text-success"></i>Unggah file</h5>
                    <form method="POST" action="{{ route('rw.penduduk.impor.pratinjau') }}" enctype="multipart/form-data" data-testid="form-impor-penduduk">
                        @csrf
                        <label for="fileImporKkRw" class="form-label small fw-semibold">File Excel (.xlsx, .xls, atau .csv, maksimal 2 MB)</label>
                        <input type="file" id="fileImporKkRw" name="file" class="form-control @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv" required>
                        @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <p class="small text-muted mt-2 mb-3">Maksimal {{ \App\Services\Keluarga\ImporKeluarga::MAKS_BARIS }} baris per file.</p>
                        <button type="submit" class="btn btn-success" style="border-radius:0.5rem;"><i class="bi bi-eye me-1"></i> Periksa data</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
    document.querySelectorAll('.btn-salin').forEach((tombol) => {
        tombol.addEventListener('click', async () => {
            const nilai = document.getElementById(tombol.dataset.target)?.value || '';
            try { await navigator.clipboard.writeText(nilai); } catch (e) { window.prompt('Salin link berikut:', nilai); return; }
            const asli = tombol.innerHTML;
            tombol.innerHTML = '<i class="bi bi-check2 me-1"></i>Tersalin';
            setTimeout(() => { tombol.innerHTML = asli; }, 1500);
        });
    });
</script>
@endpush
