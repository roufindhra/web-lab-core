<?php

namespace Tests\Feature\Client;

use App\Models\HargaSewa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SewaTest extends TestCase
{
    use RefreshDatabase;

    public function test_estimasi_sewa_dihitung_di_server(): void
    {
        HargaSewa::create([
            'nama_alat' => 'Total Station',
            'tarif_per_hari' => 500000,
        ]);

        $response = $this->postJson('/api/public/sewa/estimasi', [
            'tanggal_pinjam' => '2026-09-01',
            'tanggal_kembali' => '2026-09-03',
            'items' => [
                ['nama_alat' => 'Total Station', 'jumlah' => 2],
            ],
        ])->assertOk();

        $data = $response->json('data');
        $this->assertSame(3, $data['jumlah_hari']);
        $this->assertSame(3000000.0, (float) $data['total_estimasi']);
        $this->assertSame(3000000.0, (float) $data['items'][0]['subtotal']);
    }

    public function test_estimasi_menolak_tanggal_kembali_sebelum_pinjam(): void
    {
        HargaSewa::create([
            'nama_alat' => 'Total Station',
            'tarif_per_hari' => 500000,
        ]);

        $this->postJson('/api/public/sewa/estimasi', [
            'tanggal_pinjam' => '2026-09-05',
            'tanggal_kembali' => '2026-09-01',
            'items' => [
                ['nama_alat' => 'Total Station', 'jumlah' => 1],
            ],
        ])->assertUnprocessable();
    }
}
