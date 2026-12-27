<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Laporan;
use App\Models\Lokasi;
use App\Models\User;
use App\Support\SaranPencarian;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * Pencarian kata kunci (FULLTEXT di MySQL, LIKE di SQLite), preset periode, urutan,
 * dan saran ejaan Levenshtein.
 *
 * Memakai DatabaseMigrations, bukan RefreshDatabase: indeks FULLTEXT InnoDB baru
 * diperbarui setelah transaksi di-commit, jadi data tes harus benar-benar tersimpan.
 */
class PencarianTest extends TestCase
{
    use DatabaseMigrations;

    private User $user;
    private Kategori $dompet;
    private Kategori $elektronik;
    private Lokasi $lokasi;

    protected function setUp(): void
    {
        parent::setUp();
        SaranPencarian::lupakan();
        $this->dompet = Kategori::create(['nama_kategori' => 'Dompet']);
        $this->elektronik = Kategori::create(['nama_kategori' => 'Elektronik']);
        $this->lokasi = Lokasi::create(['nama_lokasi' => 'Gedung H']);
        $this->user = User::factory()->create();
    }

    private function laporan(string $nama, string $deskripsi, ?Kategori $k = null, int $hariLalu = 0): Laporan
    {
        $l = Laporan::create([
            'id_user' => $this->user->id_user, 'id_kategori' => ($k ?? $this->dompet)->id_kategori,
            'id_lokasi' => $this->lokasi->id_lokasi, 'jenis' => 'hilang', 'nama_barang' => $nama,
            'deskripsi' => $deskripsi, 'waktu_kejadian' => now()->subDays($hariLalu), 'status' => 'aktif',
        ]);
        $l->forceFill(['created_at' => now()->subDays($hariLalu)])->save();

        return $l;
    }

    public function test_kata_kunci_mencari_nama_dan_deskripsi(): void
    {
        $this->laporan('Dompet kulit cokelat', 'Ada gantungan huruf M.');
        $this->laporan('Earphone TWS putih', 'Casing bulat dengan stiker.', $this->elektronik);

        $this->actingAs($this->user);
        $this->get('/beranda?q=dompet')->assertSee('Dompet kulit cokelat')->assertDontSee('Earphone TWS putih');
        $this->get('/beranda?q=stiker')->assertSee('Earphone TWS putih')->assertDontSee('Dompet kulit cokelat');
        // awalan kata juga cocok (mode boolean dengan wildcard)
        $this->get('/beranda?q=earph')->assertSee('Earphone TWS putih');
        // kata pendek (< 3 huruf) tetap bisa dicari
        $this->get('/beranda?q=TW')->assertSee('Earphone TWS putih');
    }

    public function test_preset_periode_dan_urutan(): void
    {
        $this->laporan('Barang hari ini', 'Deskripsi barang pertama.')->update(['waktu_kejadian' => now()->subDays(20)]);
        $this->laporan('Barang dua minggu', 'Deskripsi barang kedua.', null, 14);
        $this->laporan('Barang dua bulan', 'Deskripsi barang ketiga.', null, 60);

        $this->actingAs($this->user);
        $this->get('/beranda?periode=hari_ini')->assertSee('Barang hari ini')->assertDontSee('Barang dua minggu');
        $this->get('/beranda?periode=30_hari')->assertSee('Barang dua minggu')->assertDontSee('Barang dua bulan');
        $this->get('/beranda?periode=semua')->assertSee('Barang dua bulan');
        $this->get('/beranda?urut=kejadian')->assertSeeInOrder(['Barang dua minggu', 'Barang hari ini', 'Barang dua bulan']);
        $this->get('/beranda?urut=terlama')->assertSeeInOrder(['Barang dua bulan', 'Barang dua minggu', 'Barang hari ini']);
        $this->get('/beranda?urut=terbaru')->assertSeeInOrder(['Barang hari ini', 'Barang dua minggu', 'Barang dua bulan']);
    }

    public function test_rentang_lebih_dari_satu_tahun_ditolak(): void
    {
        $this->actingAs($this->user)->get('/beranda?dari=' . now()->subYears(2)->toDateString())
            ->assertOk()->assertSee('Tanggal awal maksimal 1 tahun ke belakang.');
    }

    public function test_saran_ejaan_saat_tidak_ada_hasil(): void
    {
        $this->laporan('Dompet kulit cokelat', 'Ada gantungan huruf M.');
        $this->laporan('Earphone TWS putih', 'Casing bulat.', $this->elektronik);

        $this->assertSame('dompet', SaranPencarian::untuk('dompte'));
        $this->assertSame('earphone', SaranPencarian::untuk('erphone'));
        $this->assertNull(SaranPencarian::untuk('dompet'));
        $this->assertNull(SaranPencarian::untuk('sepeda'));

        $this->actingAs($this->user)->get('/beranda?q=dompte&periode=7_hari&page=1')
            ->assertSee('Mungkin maksud kamu:')->assertSee('q=dompet&amp;periode=7_hari', false);
    }
}
