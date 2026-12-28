<?php

namespace Tests\Feature;

use App\Models\FotoLaporan;
use App\Models\Kategori;
use App\Models\Lokasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FotoCloudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.cloudinary' => [
            'enabled' => true, 'key' => 'mock', 'secret' => 'test-only',
            'cloud' => 'example', 'preset' => 'temudinus_signed',
        ]]);
    }

    private function report(array $ids): array
    {
        return [
            'nama_barang' => 'Dompet hijau', 'deskripsi' => 'Dompet bahan kulit.',
            'id_kategori' => Kategori::create(['nama_kategori' => 'Dompet'])->id_kategori,
            'id_lokasi' => Lokasi::create(['nama_lokasi' => 'Gedung D'])->id_lokasi,
            'tanggal' => today()->toDateString(), 'pernyataan' => '1', 'cloud_foto' => $ids,
        ];
    }

    public function test_direct_upload_is_verified_and_cannot_be_replayed(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/laporan/buat')->assertOk()->assertSee('data-sign');
        $ticket = $this->postJson('/laporan/foto/sign')->assertOk()->assertDontSee('test-only');
        $params = $ticket->json('params');
        $id = $params['public_id'];
        $this->assertSame('false', $params['overwrite']);
        $this->assertSame('temudinus', $params['asset_folder']);
        $this->assertSame(hash('sha256', "allowed_formats=jpg,jpeg,png&asset_folder=temudinus&overwrite=false&public_id=$id&timestamp=".$params['timestamp'].'&upload_preset=temudinus_signedtest-only'), $params['signature']);
        Http::fake(["https://api.cloudinary.com/v1_1/example/resources/image/upload/$id" => Http::response([
            'public_id' => $id, 'bytes' => 5242880, 'format' => 'png', 'version' => 99,
        ])]);
        $report = $this->report([$id]);
        $this->post('/laporan', $report)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame("https://res.cloudinary.com/example/image/upload/v99/$id.png", FotoLaporan::sole()->url());
        $this->post('/laporan', $report)->assertSessionHasErrors('foto');
        Http::assertSentCount(1);
    }

    public function test_forged_duplicate_and_excess_images_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $id = 'temudinus/'.\Illuminate\Support\Str::uuid();
        $report = $this->report([$id]);
        $this->post('/laporan', $report)->assertSessionHasErrors('foto');
        $this->post('/laporan', ['cloud_foto' => [$id, $id]] + $report)->assertSessionHasErrors('cloud_foto.0');
        $this->post('/laporan', ['cloud_foto' => array_fill(0, 4, $id)] + $report)->assertSessionHasErrors('cloud_foto');
        Http::assertNothingSent();
    }

    public function test_size_and_format_are_checked_server_side(): void
    {
        $this->actingAs(User::factory()->create());
        $id = $this->postJson('/laporan/foto/sign')->json('params.public_id');
        $report = $this->report([$id]);
        Http::fakeSequence()
            ->push(['public_id' => $id, 'version' => 1, 'format' => 'jpg', 'bytes' => 5242881])
            ->push(['public_id' => $id, 'version' => 1, 'format' => 'svg', 'bytes' => 100])
            ->pushStatus(404);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/laporan', $report)->assertSessionHasErrors('foto');
        }
        $this->assertDatabaseCount('laporan', 0);
    }

    public function test_sign_requires_student_and_enabled_service(): void
    {
        $this->postJson('/laporan/foto/sign')->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create())->postJson('/laporan/foto/sign')->assertForbidden();
        config(['services.cloudinary.enabled' => false]);
        $this->actingAs(User::factory()->create())->postJson('/laporan/foto/sign')->assertNotFound();
    }
}
