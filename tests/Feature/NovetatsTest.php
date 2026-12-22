<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NovetatsTest extends TestCase
{
    use RefreshDatabase;

    private function usuari(string $rol): User
    {
        return User::create([
            'name' => 'Persona ' . $rol,
            'email' => uniqid('u_') . '@test.local',
            'password' => bcrypt('secret123'),
            'role' => $rol,
            'active' => true,
            'dni' => strtoupper(substr(uniqid(), -8)) . 'X',
        ]);
    }

    public function test_rrhh_publica_i_cadascu_veu_les_seves(): void
    {
        Sanctum::actingAs($this->usuari('hr'));
        $this->postJson('/api/v1/novetats', ['per' => 'tothom', 'text' => 'Per a tothom'])->assertCreated();
        $this->postJson('/api/v1/novetats', ['per' => 'gestio', 'text' => 'Només gestió'])->assertCreated();
        $this->getJson('/api/v1/novetats')->assertOk()->assertJsonCount(2);

        Sanctum::actingAs($this->usuari('worker'));
        $this->getJson('/api/v1/novetats')->assertOk()->assertJsonCount(1)->assertJsonPath('0.text', 'Per a tothom');
    }

    public function test_cada_modalitat_veu_les_seves(): void
    {
        Sanctum::actingAs($this->usuari('hr'));
        foreach (['domi', 'domi_bcn', 'domi_valles', 'ambu'] as $per) {
            $this->postJson('/api/v1/novetats', ['per' => $per, 'text' => $per])->assertCreated();
        }
        $this->getJson('/api/v1/novetats')->assertOk()->assertJsonCount(0);

        $casos = [
            'DOMICILIARIA' => ['domi_bcn', 'domi'],
            'DOMICILIARIA_VALLES' => ['domi_valles', 'domi'],
            'AMBULATORIA' => ['ambu'],
            'DOMICILIARIA_AMBULATORIA' => ['ambu', 'domi'],
        ];
        foreach ($casos as $modalitat => $esperades) {
            $persona = $this->usuari('worker');
            $persona->update(['work_type' => $modalitat]);
            Sanctum::actingAs($persona);
            $vistes = collect($this->getJson('/api/v1/novetats')->assertOk()->json())->pluck('per')->all();
            $this->assertSame($esperades, $vistes, $modalitat);
        }
    }

    public function test_un_treballador_no_pot_publicar_ni_retirar(): void
    {
        Sanctum::actingAs($this->usuari('hr'));
        $id = $this->postJson('/api/v1/novetats', ['per' => 'tothom', 'text' => 'Avís'])->json('id');

        Sanctum::actingAs($this->usuari('worker'));
        $this->postJson('/api/v1/novetats', ['per' => 'tothom', 'text' => 'No'])->assertForbidden();
        $this->postJson("/api/v1/novetats/{$id}/retira")->assertForbidden();
        $this->getJson('/api/v1/novetats/gestio')->assertForbidden();
    }

    public function test_una_novetat_retirada_desapareix_pero_es_conserva(): void
    {
        Sanctum::actingAs($this->usuari('admin'));
        $id = $this->postJson('/api/v1/novetats', ['per' => 'tothom', 'text' => 'Avís'])->json('id');
        $this->postJson("/api/v1/novetats/{$id}/retira")->assertOk();

        $this->getJson('/api/v1/novetats')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/v1/novetats/gestio')->assertOk()->assertJsonCount(1);
    }
}
