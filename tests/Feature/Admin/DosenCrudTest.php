<?php

namespace Tests\Feature\Admin;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Praktikum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DosenCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosen_list_can_be_searched_filtered_and_sorted(): void
    {
        Sanctum::actingAs($this->makeDosen(['nama' => 'Penguji', 'nip' => '1000']));

        $this->makeDosen(['nama' => 'Andi', 'nip' => '2000', 'surel' => 'andi@example.com']);
        $this->makeDosen(['nama' => 'Budi', 'nip' => '3000', 'surel' => 'budi@example.com']);
        $this->makeDosen([
            'nama' => 'Citra',
            'nip' => '4000',
            'surel' => 'citra@example.com',
            'is_active' => false,
        ]);

        $this->getJson('/api/admin/dosen?search=and')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nama', 'Andi');

        $this->getJson('/api/admin/dosen?status=inactive')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nama', 'Citra');

        $ascNames = array_column(
            $this->getJson('/api/admin/dosen?status=all&sort_by=nama&sort_direction=asc')
                ->assertOk()
                ->json('data'),
            'nama',
        );
        $this->assertLessThan(
            array_search('Citra', $ascNames, true),
            array_search('Andi', $ascNames, true),
        );

        $descNames = array_column(
            $this->getJson('/api/admin/dosen?status=all&sort_by=nama&sort_direction=desc')
                ->assertOk()
                ->json('data'),
            'nama',
        );
        $this->assertLessThan(
            array_search('Andi', $descNames, true),
            array_search('Citra', $descNames, true),
        );
    }

    public function test_asisten_cannot_access_dosen_endpoints(): void
    {
        Sanctum::actingAs(Mahasiswa::create([
            'nama' => 'Asisten Lab',
            'nim' => 117250001,
            'surel' => 'asisten@example.com',
            'angkatan' => 2025,
            'password' => 'rahasia',
            'is_asisten' => true,
            'is_active_asisten' => true,
            'is_active_user' => true,
        ]));

        $this->getJson('/api/admin/dosen')->assertForbidden();
    }

    public function test_dosen_can_be_created_with_default_password(): void
    {
        Sanctum::actingAs($this->makeDosen(['nip' => '1000']));

        Praktikum::create([
            'praktikum_label' => 'Survei Terestris 2',
            'praktikum_slug' => 'survei-terestris-2',
            'semester' => '1',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/admin/dosen', [
            'nama' => 'Dosen Baru',
            'nip' => '900000001',
            'surel' => 'baru@example.com',
            'kepakaran' => ['Penginderaan Jauh'],
            'pengampu' => ['Survei Terestris 2'],
            'is_active' => true,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('nama', 'Dosen Baru')
            ->assertJsonPath('pengampu.0', 'Survei Terestris 2')
            ->assertJsonPath('is_active', true);

        $dosen = Dosen::where('nip', '900000001')->firstOrFail();

        $this->assertTrue(Hash::check('900000001', $dosen->password));
        $this->assertSame(['survei-terestris-2'], $dosen->pengampu_slug);
    }

    public function test_nip_must_be_unique(): void
    {
        Sanctum::actingAs($this->makeDosen(['nip' => '1000']));

        $this->makeDosen(['nip' => '2000']);

        $this->postJson('/api/admin/dosen', [
            'nama' => 'Duplikat',
            'nip' => '2000',
            'surel' => null,
            'kepakaran' => [],
            'pengampu' => [],
            'is_active' => true,
        ])->assertUnprocessable();
    }

    public function test_nip_must_be_numeric(): void
    {
        Sanctum::actingAs($this->makeDosen(['nip' => '1000']));

        $this->postJson('/api/admin/dosen', [
            'nama' => 'NIP Tidak Valid',
            'nip' => 'ABC123',
            'surel' => null,
            'kepakaran' => [],
            'pengampu' => [],
            'is_active' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nip');
    }

    public function test_dosen_can_be_updated_and_tokens_are_revoked_when_deactivated(): void
    {
        Sanctum::actingAs($this->makeDosen(['nip' => '1000']));

        $dosen = $this->makeDosen(['nip' => '2000', 'nama' => 'Nama Lama']);
        $dosen->createToken('admin');

        $this->putJson("/api/admin/dosen/{$dosen->id}", [
            'nama' => 'Nama Baru',
            'nip' => '2000',
            'surel' => null,
            'kepakaran' => ['GNSS'],
            'pengampu' => [],
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('nama', 'Nama Baru')
            ->assertJsonPath('is_active', false);

        $this->assertSame(0, $dosen->tokens()->count());
    }

    public function test_dosen_cannot_deactivate_or_delete_self(): void
    {
        $admin = $this->makeDosen(['nip' => '1000']);
        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/dosen/{$admin->id}", [
            'nama' => $admin->nama,
            'nip' => $admin->nip,
            'surel' => $admin->surel,
            'kepakaran' => [],
            'pengampu' => [],
            'is_active' => false,
        ])->assertUnprocessable();

        $this->deleteJson("/api/admin/dosen/{$admin->id}")->assertUnprocessable();
        $this->postJson("/api/admin/dosen/{$admin->id}/reset-password")
            ->assertUnprocessable();
    }

    public function test_dosen_can_be_deleted_and_tokens_are_revoked(): void
    {
        Sanctum::actingAs($this->makeDosen(['nip' => '1000']));

        $dosen = $this->makeDosen(['nip' => '2000']);
        $dosen->createToken('admin');

        $this->deleteJson("/api/admin/dosen/{$dosen->id}")->assertNoContent();

        $this->assertDatabaseMissing('user_dosen', ['id' => $dosen->id]);
        $this->assertSame(0, $dosen->tokens()->count());
    }

    public function test_reset_password_uses_nip_and_revokes_tokens(): void
    {
        Sanctum::actingAs($this->makeDosen(['nip' => '1000']));

        $dosen = $this->makeDosen(['nip' => '2000']);
        $dosen->update(['password' => 'password-lama']);
        $dosen->createToken('admin');

        $this->postJson("/api/admin/dosen/{$dosen->id}/reset-password")
            ->assertOk()
            ->assertJsonPath('message', 'Password berhasil direset ke NIP.');

        $this->assertTrue(Hash::check('2000', $dosen->fresh()->password));
        $this->assertSame(0, $dosen->tokens()->count());
    }

    public function test_hidden_dosen_is_excluded_and_cannot_be_managed(): void
    {
        Sanctum::actingAs($this->makeDosen(['nip' => '1000']));

        $visible = $this->makeDosen(['nip' => '2000']);
        $hidden = $this->makeDosen(['nip' => '0', 'nama' => 'admin']);

        $ids = array_column(
            $this->getJson('/api/admin/dosen?status=all')
                ->assertOk()
                ->json('data'),
            'id',
        );

        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($hidden->id, $ids);

        $payload = [
            'nama' => 'admin',
            'nip' => '0',
            'surel' => null,
            'kepakaran' => [],
            'pengampu' => [],
            'is_active' => true,
        ];

        $this->putJson("/api/admin/dosen/{$hidden->id}", $payload)->assertNotFound();
        $this->deleteJson("/api/admin/dosen/{$hidden->id}")->assertNotFound();
        $this->postJson("/api/admin/dosen/{$hidden->id}/reset-password")->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeDosen(array $attributes = []): Dosen
    {
        return Dosen::create(array_merge([
            'nama' => 'Dosen '.Str::random(6),
            'nip' => (string) random_int(100000, 999999),
            'surel' => Str::random(8).'@example.com',
            'kepakaran' => [],
            'pengampu' => [],
            'password' => 'rahasia',
            'is_active' => true,
        ], $attributes));
    }
}
