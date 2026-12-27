<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Support\SaranPencarian;
use Illuminate\Support\Carbon;

class Laporan extends Model
{
    protected $table = 'laporan';
    protected $primaryKey = 'id_laporan';

    protected $fillable = [
        'id_user', 'id_kategori', 'id_lokasi', 'jenis', 'nama_barang',
        'deskripsi', 'detail_lokasi', 'waktu_kejadian', 'status',
    ];

    protected function casts(): array
    {
        return ['waktu_kejadian' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Kosakata saran pencarian disusun dari nama barang, jadi dibuang setiap ada perubahan.
        static::saved(fn () => SaranPencarian::lupakan());
        static::deleted(fn () => SaranPencarian::lupakan());
    }

    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'id_kategori');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'id_lokasi');
    }

    public function foto(): HasMany
    {
        return $this->hasMany(FotoLaporan::class, 'id_laporan')->orderBy('urutan');
    }

    public function logModerasi(): HasOne
    {
        return $this->hasOne(LogModerasi::class, 'id_laporan');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('status', 'aktif');
    }

    /** Laporan yang tampil untuk umum: semua kecuali yang dihapus admin. */
    public function scopeTampil(Builder $q): Builder
    {
        return $q->where('status', '!=', 'dihapus');
    }

    /** Preset periode pada filter "Tanggal laporan" (layar D-02c). */
    public const PERIODE = [
        'hari_ini' => 'Hari ini',
        '7_hari' => '7 hari terakhir',
        '30_hari' => '30 hari terakhir',
        'semua' => 'Semua waktu',
        'rentang' => 'Rentang khusus',
    ];

    /** Pilihan urutan (layar M-02b): terbaru/terlama berdasarkan waktu posting, atau waktu kejadian. */
    public const URUTAN = [
        'terbaru' => 'Terbaru',
        'terlama' => 'Terlama',
        'kejadian' => 'Waktu kejadian',
    ];

    /**
     * UC-05: filter kata kunci, kategori, tanggal postingan (FR-03), dan urutan.
     *
     * Di MySQL kata kunci dicari memakai indeks FULLTEXT (NFR-01); di database lain
     * (mis. SQLite untuk pengujian) memakai LIKE.
     */
    public function scopeFilter(Builder $q, array $f): Builder
    {
        if (! empty($f['q'])) {
            $this->terapkanKataKunci($q, trim($f['q']));
        }
        if (! empty($f['kategori'])) {
            $q->whereIn('id_kategori', (array) $f['kategori']);
        }

        [$dari, $sampai] = self::rentangPeriode($f);
        if ($dari) {
            $q->where('created_at', '>=', $dari->copy()->startOfDay());
        }
        if ($sampai) {
            $q->where('created_at', '<=', $sampai->copy()->endOfDay());
        }

        return match ($f['urut'] ?? 'terbaru') {
            'terlama' => $q->orderBy('created_at')->orderBy('id_laporan'),
            'kejadian' => $q->orderByDesc('waktu_kejadian')->orderByDesc('id_laporan'),
            default => $q->orderByDesc('created_at')->orderByDesc('id_laporan'),
        };
    }

    /**
     * Mengubah preset periode menjadi rentang tanggal.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function rentangPeriode(array $f): array
    {
        return match ($f['periode'] ?? null) {
            'hari_ini' => [today(), today()],
            '7_hari' => [today()->subDays(6), today()],
            '30_hari' => [today()->subDays(29), today()],
            'semua' => [null, null],
            default => [
                ! empty($f['dari']) ? Carbon::parse($f['dari']) : null,
                ! empty($f['sampai']) ? Carbon::parse($f['sampai']) : null,
            ],
        };
    }

    private function terapkanKataKunci(Builder $q, string $kata): void
    {
        // Token FULLTEXT InnoDB minimal 3 karakter; kata yang lebih pendek dicari dengan LIKE.
        $token = array_values(array_filter(preg_split('/[^\pL\pN]+/u', mb_strtolower($kata))));
        $bisaFulltext = $q->getConnection()->getDriverName() === 'mysql'
            && $token !== [] && min(array_map('mb_strlen', $token)) >= 3;

        if ($bisaFulltext) {
            $boolean = implode(' ', array_map(fn ($t) => '+' . $t . '*', $token));
            $q->whereFullText(['nama_barang', 'deskripsi'], $boolean, ['mode' => 'boolean']);

            return;
        }

        $q->where(fn ($w) => $w->where('nama_barang', 'like', "%{$kata}%")
            ->orWhere('deskripsi', 'like', "%{$kata}%"));
    }

    public function fotoUtama(): ?FotoLaporan
    {
        return $this->foto->first();
    }

    public function lokasiLengkap(): string
    {
        return $this->lokasi->nama_lokasi . ($this->detail_lokasi ? ', ' . $this->detail_lokasi : '');
    }
}
