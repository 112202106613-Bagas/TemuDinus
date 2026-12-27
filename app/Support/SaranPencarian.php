<?php

namespace App\Support;

use App\Models\Kategori;
use App\Models\Laporan;
use Illuminate\Support\Facades\Cache;

/**
 * Saran ejaan kata kunci memakai Levenshtein Distance (RTM 1, B.5 "String Matching").
 *
 * Contoh: "dompte" -> "dompet", "erphone" -> "earphone". Saran hanya diberikan bila
 * pencarian tidak menemukan hasil, supaya pengguna bisa langsung mencoba kata yang benar.
 */
class SaranPencarian
{
    /** Kata yang terlalu umum tidak dijadikan saran. */
    private const ABAIKAN = ['dan', 'yang', 'di', 'ke', 'dari', 'dengan', 'untuk', 'ada', 'warna', 'lantai', 'ruang', 'gedung'];

    public static function untuk(string $kataKunci): ?string
    {
        $token = array_values(array_filter(preg_split('/[^\pL\pN]+/u', mb_strtolower(trim($kataKunci)))));
        if ($token === []) {
            return null;
        }

        $kosakata = self::kosakata();
        $diganti = false;
        $hasil = [];

        foreach ($token as $t) {
            $terbaik = self::terdekat($t, $kosakata);
            $hasil[] = $terbaik ?? $t;
            $diganti = $diganti || ($terbaik !== null && $terbaik !== $t);
        }

        return $diganti ? implode(' ', $hasil) : null;
    }

    /** Kata terdekat dengan jarak <= 1 untuk kata pendek, <= 2 untuk kata >= 6 huruf. */
    private static function terdekat(string $kata, array $kosakata): ?string
    {
        if (in_array($kata, $kosakata, true) || mb_strlen($kata) < 3) {
            return $kata;
        }

        $batas = mb_strlen($kata) >= 6 ? 2 : 1;
        $terbaik = null;
        $jarakTerbaik = PHP_INT_MAX;

        foreach ($kosakata as $k) {
            if (abs(mb_strlen($k) - mb_strlen($kata)) > $batas) {
                continue;
            }
            $jarak = levenshtein($kata, $k);
            if ($jarak <= $batas && $jarak < $jarakTerbaik) {
                [$terbaik, $jarakTerbaik] = [$k, $jarak];
            }
        }

        return $terbaik;
    }

    /** Daftar kata dari nama barang laporan aktif dan nama kategori (di-cache 10 menit). */
    public static function kosakata(): array
    {
        return Cache::remember('saran-pencarian:kosakata', 600, function () {
            $teks = Laporan::aktif()->pluck('nama_barang')
                ->merge(Kategori::pluck('nama_kategori'))
                ->implode(' ');

            return collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($teks)))
                ->filter(fn ($k) => mb_strlen($k) >= 3 && ! in_array($k, self::ABAIKAN, true))
                ->unique()->values()->all();
        });
    }

    public static function lupakan(): void
    {
        Cache::forget('saran-pencarian:kosakata');
    }
}
