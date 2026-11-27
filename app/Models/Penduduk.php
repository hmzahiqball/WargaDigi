<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Penduduk extends Model
{
    use HasFactory, HasUuids, LogsActivity;

    protected $table = 'penduduk';

    /** Audit perubahan data penduduk (old → new otomatis). */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('penduduk')
            ->logOnly([
                'nama_lengkap', 'nik', 'no_wa', 'jenis_kelamin', 'tempat_lahir',
                'tanggal_lahir', 'agama', 'pekerjaan', 'pendidikan_terakhir',
                'status_hubungan_keluarga', 'status_perkawinan', 'kewarganegaraan',
                'status_warga', 'alamat', 'alamat_domisili',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $e) => match ($e) {
                'created' => 'Data penduduk ditambahkan.',
                'updated' => 'Data penduduk diperbarui.',
                'deleted' => 'Data penduduk dihapus.',
                default   => "Penduduk di-{$e}.",
            });
    }

    protected $fillable = [
        'keluarga_id',
        'nik',
        'no_wa',
        'nama_lengkap',
        'alamat',
        'alamat_domisili',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'agama',
        'pekerjaan',
        'status_hubungan_keluarga',
        'status_perkawinan',
        'pendidikan_terakhir',
        'kewarganegaraan',
        'status_warga',
        'nama_ayah',
        'nama_ibu',
        'file_kk',
        'file_ktp',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
        ];
    }

    public function keluarga()
    {
        return $this->belongsTo(Keluarga::class, 'keluarga_id');
    }

    /** Akun login milik penduduk ini (penghubung penduduk_id, bukan NIK). */
    public function user()
    {
        return $this->hasOne(User::class, 'penduduk_id');
    }

    /** Data diri yang wajib untuk layanan surat beserta labelnya. */
    public const DATA_WAJIB_SURAT = [
        'nik' => 'NIK',
        'jenis_kelamin' => 'Jenis kelamin',
        'tempat_lahir' => 'Tempat lahir',
        'tanggal_lahir' => 'Tanggal lahir',
        'agama' => 'Agama',
        'pekerjaan' => 'Pekerjaan',
        'status_perkawinan' => 'Status perkawinan',
    ];

    /**
     * Data diri yang belum diisi (mis. hasil impor KK yang baru berisi nama).
     *
     * @return array<int, string> label data yang kosong
     */
    public function dataBelumLengkap(): array
    {
        return collect(self::DATA_WAJIB_SURAT)
            ->filter(fn (string $label, string $kolom) => blank($this->getAttribute($kolom)))
            ->values()->all();
    }

    public function isDataLengkap(): bool
    {
        return $this->dataBelumLengkap() === [];
    }

    /** NIK untuk ditampilkan; NIK kosong tampil sebagai "Belum diisi". */
    public function nikTampil(): string
    {
        return filled($this->nik) ? (string) $this->nik : 'Belum diisi';
    }

    protected static function booted(): void
    {
        // NIK kosong disimpan sebagai NULL (bukan string kosong) agar unique index tidak bentrok.
        static::saving(function (Penduduk $p): void {
            if (blank($p->nik)) {
                $p->nik = null;
            }
        });

        // Salinan NIK di akun dan di keluarga mengikuti NIK penduduk.
        static::saved(function (Penduduk $p): void {
            if (! $p->wasChanged('nik') && ! $p->wasRecentlyCreated) {
                return;
            }
            // Akun lama yang dibuat dengan NIK sebelum datanya ada: tautkan lewat NIK yang sama.
            if (filled($p->nik)) {
                User::whereNull('penduduk_id')->where('nik', $p->nik)->update(['penduduk_id' => $p->id]);
            }
            User::where('penduduk_id', $p->id)->where(fn ($q) => $q->where('nik', '!=', $p->nik)->orWhereNull('nik'))
                ->get()->each(fn (User $u) => $u->forceFill(['nik' => $p->nik])->saveQuietly());
            if ($p->status_hubungan_keluarga === 'Kepala Keluarga' && $p->keluarga_id) {
                Keluarga::whereKey($p->keluarga_id)->update(['nik_kepala_keluarga' => $p->nik]);
            }
        });
    }

    public function pengajuanSurat()
    {
        return $this->hasMany(PengajuanSurat::class);
    }
}
