<?php

namespace Tests\Feature;

use App\Models\Incidencia;
use App\Models\IncidenciaMissatge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Taulell d'incidències: urgència, escalada per espera i accions des de la llista. */
class IncidenciesPanellTest extends TestCase
{
    use RefreshDatabase;

    private function persona(string $rol, array $extra = []): User
    {
        return User::create($extra + ['name' => 'P ' . uniqid(), 'email' => uniqid() . '@test.local',
            'password' => bcrypt('x'), 'role' => $rol, 'active' => true]);
    }

    private function inc(User $t, string $dest = 'rrhh', array $extra = []): Incidencia
    {
        return Incidencia::create($extra + ['user_id' => $t->id, 'tipus' => 'app', 'destinatari' => $dest, 'assumpte' => 'Prova',
            'descripcio' => 'Descripció de la prova.', 'estat' => 'oberta', 'estat_gestio' => 'nova']);
    }

    public function test_la_urgencia_s_assigna_sola_segons_el_tipus(): void
    {
        Sanctum::actingAs($this->persona('worker'));
        $this->postJson('/api/v1/incidencies', ['tipus' => 'fitxatge', 'assumpte' => 'No puc', 'descripcio' => 'No em deixa fitxar.'])->assertCreated();
        $this->postJson('/api/v1/incidencies', ['tipus' => 'altres', 'assumpte' => 'Dubte', 'descripcio' => 'Una consulta qualsevol.'])->assertCreated();

        $this->assertSame(['urgent', 'baixa'], Incidencia::orderBy('id')->pluck('urgencia')->all());
    }

    public function test_el_treballador_no_veu_la_urgencia(): void
    {
        $t = $this->persona('worker');
        $this->inc($t, 'rrhh', ['urgencia' => 'urgent']);

        Sanctum::actingAs($t);
        $this->assertArrayNotHasKey('urgencia', $this->getJson('/api/v1/incidencies/meves')->json(0));
    }

    public function test_si_porta_dies_sense_resposta_puja_un_nivell_sense_tocar_la_guardada(): void
    {
        $t = $this->persona('worker');
        $i = $this->inc($t, 'rrhh', ['urgencia' => 'normal']);
        $i->forceFill(['created_at' => now()->subDays(3)])->save();
        $fresca = $this->inc($t, 'rrhh', ['urgencia' => 'normal']);

        Sanctum::actingAs($this->persona('hr'));
        $llista = collect($this->getJson('/api/v1/incidencies')->json())->keyBy('id');
        $this->assertSame('urgent', $llista[$i->id]['urgencia_efectiva']);
        $this->assertTrue($llista[$i->id]['escalada']);
        $this->assertSame(3, $llista[$i->id]['dies_espera']);
        $this->assertSame('normal', $llista[$i->id]['urgencia']);
        $this->assertSame('normal', $llista[$fresca->id]['urgencia_efectiva']);
    }

    public function test_si_s_espera_el_treballador_no_hi_ha_espera_ni_escalada(): void
    {
        $t = $this->persona('worker');
        $i = $this->inc($t, 'rrhh', ['estat_gestio' => 'esperant']);
        $i->forceFill(['created_at' => now()->subDays(9)])->save();

        Sanctum::actingAs($this->persona('hr'));
        $f = $this->getJson('/api/v1/incidencies')->json(0);
        $this->assertNull($f['dies_espera']);
        $this->assertFalse($f['escalada']);
    }

    public function test_canviar_la_urgencia_nomes_ho_pot_fer_qui_la_gestiona(): void
    {
        $t = $this->persona('worker');
        $i = $this->inc($t, 'informatica');

        Sanctum::actingAs($this->persona('hr'));   // RRHH no gestiona les d'informàtica
        $this->postJson("/api/v1/incidencies/{$i->id}/urgencia", ['urgencia' => 'urgent'])->assertForbidden();

        Sanctum::actingAs($this->persona('worker', ['es_informatica' => true]));
        $this->postJson("/api/v1/incidencies/{$i->id}/urgencia", ['urgencia' => 'urgent'])->assertOk()->assertJsonPath('urgencia', 'urgent');
        $this->postJson("/api/v1/incidencies/{$i->id}/urgencia", ['urgencia' => 'boja'])->assertStatus(422);
    }

    public function test_massiu_resol_i_descarta_nomes_les_que_gestiona(): void
    {
        $t = $this->persona('worker');
        $meva1 = $this->inc($t, 'rrhh');
        $meva2 = $this->inc($t, 'rrhh');
        $dAltri = $this->inc($t, 'informatica');

        Sanctum::actingAs($this->persona('hr'));
        $r = $this->postJson('/api/v1/incidencies/massiu', ['ids' => [$meva1->id, $meva2->id, $dAltri->id], 'estat' => 'descartada'])->assertOk();
        $this->assertSame(2, $r->json('actualitzades'));
        $this->assertSame('descartada', $meva1->fresh()->estat_gestio);
        $this->assertSame('resolta', $meva1->fresh()->estat);       // el treballador la veu tancada
        $this->assertSame('nova', $dAltri->fresh()->estat_gestio);  // no era seva: intacta
    }

    public function test_massiu_pot_canviar_la_urgencia_i_demana_alguna_cosa(): void
    {
        $t = $this->persona('worker');
        $i = $this->inc($t, 'rrhh');

        Sanctum::actingAs($this->persona('hr'));
        $this->postJson('/api/v1/incidencies/massiu', ['ids' => [$i->id], 'urgencia' => 'baixa'])->assertOk();
        $this->assertSame('baixa', $i->fresh()->urgencia);
        $this->postJson('/api/v1/incidencies/massiu', ['ids' => [$i->id]])->assertStatus(422);
    }

    public function test_un_treballador_no_pot_fer_accions_massives(): void
    {
        $t = $this->persona('worker');
        $i = $this->inc($t, 'rrhh');

        Sanctum::actingAs($t);
        $r = $this->postJson('/api/v1/incidencies/massiu', ['ids' => [$i->id], 'estat' => 'resolta'])->assertOk();
        $this->assertSame(0, $r->json('actualitzades'));
        $this->assertSame('nova', $i->fresh()->estat_gestio);
    }
}
