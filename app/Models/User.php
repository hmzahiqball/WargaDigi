<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasUuids, HasRoles, LogsActivity;

    /**
     * Configure how model changes are recorded in the activity log.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('pengguna')
            ->logOnly(['username', 'nik', 'role', 'status_akun', 'rt_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => match ($eventName) {
                'created' => 'Menambahkan pengguna baru.',
                'updated' => 'Memperbarui data pengguna.',
                'deleted' => 'Menghapus pengguna.',
                default   => "Pengguna di-{$eventName}.",
            });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nik',
        'penduduk_id',
        'username',
        'nik_verified_at',
        'role',
        'password',
        'status_akun',
        'activation_token',
        'activation_token_created_at',
        'last_login',
        'rt_id',
        'ttd_default',
        'stempel_default',
    ];

    /** URL TTD default (privat) bila tersimpan, atau null. */
    public function ttdDefaultUrl(): ?string
    {
        return $this->ttd_default ? route('pengaturan.ttd.file', ['jenis' => 'ttd']) : null;
    }

    /** URL stempel default (privat) bila tersimpan, atau null. */
    public function stempelDefaultUrl(): ?string
    {
        return $this->stempel_default ? route('pengaturan.ttd.file', ['jenis' => 'stempel']) : null;
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** Session key untuk menyimpan peran aktif (active role) per sesi login. */
    public const ACTIVE_ROLE_SESSION_KEY = 'active_role';

    /**
     * Get the user's name (resolves from Penduduk if Warga, else username).
     */
    public function getNameAttribute()
    {
        if ($this->activeRole() === 'Warga' && $this->penduduk) {
            return $this->penduduk->nama_lengkap;
        }
        return $this->username;
    }

    /**
     * Daftar seluruh peran yang dimiliki akun ini.
     *
     * Sumber utama: Spatie roles (mendukung banyak peran per akun).
     * Fallback: kolom `role` legacy bila Spatie belum tersemat (mis. saat test
     * tanpa seed permission). Hasil selalu unik dan terurut stabil.
     *
     * @return array<int, string>
     */
    public function roleNames(): array
    {
        $names = [];

        try {
            if (class_exists(\Spatie\Permission\Models\Role::class)) {
                $names = $this->getRoleNames()->all();
            }
        } catch (\Throwable $e) {
            // Tabel permission mungkin belum ada; abaikan dan pakai fallback.
        }

        if (empty($names) && ! empty($this->role)) {
            $names = [$this->role];
        }

        return array_values(array_unique($names));
    }

    /**
     * Apakah akun memiliki lebih dari satu peran (butuh pemilihan saat login).
     */
    public function hasMultipleRoles(): bool
    {
        return count($this->roleNames()) > 1;
    }

    /**
     * Peran aktif untuk sesi berjalan.
     *
     * Mengambil dari session bila ada dan valid (termasuk salah satu peran
     * yang dimiliki akun). Jika tidak, fallback ke satu-satunya peran yang
     * dimiliki, lalu ke kolom `role` legacy. Dengan begitu seluruh kode lama
     * yang membaca peran tetap bekerja melalui satu sumber kebenaran.
     */
    public function activeRole(): ?string
    {
        $available = $this->roleNames();

        // Hanya baca session untuk user yang sedang login (hindari bocor antar-user).
        if (\Illuminate\Support\Facades\Auth::id() === $this->getKey()) {
            $sessionRole = session(self::ACTIVE_ROLE_SESSION_KEY);
            if ($sessionRole && in_array($sessionRole, $available, true)) {
                return $sessionRole;
            }
        }

        if (count($available) === 1) {
            return $available[0];
        }

        return $this->role ?: ($available[0] ?? null);
    }

    /**
     * Set peran aktif ke session (hanya bila peran tsb dimiliki akun).
     */
    public function setActiveRole(string $role): bool
    {
        if (! in_array($role, $this->roleNames(), true)) {
            return false;
        }

        session([self::ACTIVE_ROLE_SESSION_KEY => $role]);

        return true;
    }

    /**
     * Hapus peran aktif dari session (dipanggil saat logout / ganti peran).
     */
    public static function clearActiveRole(): void
    {
        session()->forget(self::ACTIVE_ROLE_SESSION_KEY);
    }

    /**
     * Get the user's rt_id, falling back to their Keluarga or MasterRt if null.
     */
    public function getRtIdAttribute($value)
    {
        if (!empty($value)) {
            return $value;
        }

        if ($this->penduduk_id && in_array(trim($this->activeRole() ?? ''), ['Ketua RT', 'Op Keuangan RT', 'Op. Keuangan RT', 'Bendahara RT', 'Op Konten RT', 'Op. Konten RT', 'Warga'], true)) {
            $penduduk = $this->penduduk;
            if ($penduduk && $penduduk->keluarga_id) {
                $keluarga = \App\Models\Keluarga::find($penduduk->keluarga_id);
                if ($keluarga && $keluarga->rt_id) {
                    return $keluarga->rt_id;
                }
            }

            $rt01 = \App\Models\MasterRt::where('kode_rt', '01')->first() ?? \App\Models\MasterRt::first();
            if ($rt01) {
                return $rt01->id;
            }
        }

        return null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nik_verified_at' => 'datetime',
            'last_login' => 'datetime',
            'activation_token_created_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Data penduduk milik akun. Penghubungnya penduduk_id, bukan NIK: NIK boleh kosong,
     * dan mencari dengan NIK kosong akan mencocokkan penduduk lain yang NIK-nya juga kosong.
     */
    public function penduduk()
    {
        return $this->belongsTo(Penduduk::class, 'penduduk_id');
    }

    public function umkmUsaha()
    {
        return $this->hasMany(UmkmUsaha::class, 'user_id');
    }

    public function rt()
    {
        return $this->belongsTo(MasterRt::class, 'rt_id');
    }

    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class, 'user_id');
    }

    /**
     * Keep the Spatie role assignment in sync with the legacy `role` column.
     * The `role` column stays the source of truth used by middleware & sidebar,
     * while Spatie provides the formal RBAC layer.
     */
    protected static function booted(): void
    {
        // Penghubung akun-penduduk: penduduk_id. Kode/seeder lama yang hanya mengisi NIK tetap
        // tertaut lewat NIK yang terisi; kolom nik akun mengikuti NIK penduduknya (boleh kosong).
        static::saving(function (User $user): void {
            if (! $user->penduduk_id && filled($user->nik)) {
                $user->penduduk_id = Penduduk::where('nik', $user->nik)->value('id');
            }
            if ($user->penduduk_id && $user->isDirty('penduduk_id')) {
                $user->nik = Penduduk::whereKey($user->penduduk_id)->value('nik') ?: null;
            }
        });

        static::saved(function (User $user): void {
            if (! class_exists(\Spatie\Permission\Models\Role::class)) {
                return;
            }

            // Only resync when the role column actually changed (or on creation).
            if (! $user->wasRecentlyCreated && ! $user->wasChanged('role')) {
                return;
            }

            $user->syncSpatieRole();
        });
    }

    /**
     * Pastikan peran pada kolom `role` legacy juga tersemat di Spatie.
     *
     * Penting: memakai assignRole (menambahkan, idempoten) — BUKAN syncRoles —
     * agar peran lain yang sudah dimiliki akun (multi-role) tidak terhapus saat
     * kolom `role` berubah. Pengelolaan daftar peran lengkap dilakukan eksplisit
     * (mis. oleh superadmin) via syncRoles di controller terkait.
     */
    public function syncSpatieRole(): void
    {
        if (empty($this->role) || ! class_exists(\Spatie\Permission\Models\Role::class)) {
            return;
        }

        try {
            \Spatie\Permission\Models\Role::findOrCreate($this->role, 'web');
            if (! $this->hasRole($this->role)) {
                $this->assignRole($this->role);
            }
        } catch (\Throwable $e) {
            // Permission tables may not exist yet (e.g. during initial migration). Ignore silently.
        }
    }
}
