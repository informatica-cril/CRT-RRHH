<?php

namespace Tests\Feature;

use App\Models\CanviSollicitud;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Propostes de canvi de zona o horari de la domiciliària: la persona proposa, RRHH accepta (s'aplica sol) o rebutja. */
class CanviSollicitudTest extends TestCase
{
    use RefreshDatabase;

    private function persona(string $rol, array $extra = []): User
    {
        return User::create($extra + ['name' => 'P ' . uniqid(), 'email' => uniqid() . '@test.local',
            'password' => bcrypt('x'), 'role' => $rol, 'active' => true]);
    }

    private function horari(string $nom): WorkSchedule
    {
        return WorkSchedule::create(['name' => $nom, 'total_hours_weekly' => 40, 'days' => [['day' => 1, 'start' => '09:00', 'end' => '17:00']]]);
    }

    private function domi(array $extra = []): User
    {
        return $this->persona('worker', $extra + ['work_type' => 'DOMICILIARIA']);
    }

    public function test_nomes_la_domiciliaria_pot_proposar(): void
    {
        Sanctum::actingAs($this->persona('worker', ['work_type' => 'AMBULATORIA']));
        $this->postJson('/api/v1/canvis', ['tipus' => 'zona', 'motiu' => 'Voldria canviar de zona', 'postal_codes' => ['08001']])->assertForbidden();
    }

    public function test_proposa_zona_i_rrhh_l_accepta_i_es_canvia_sola(): void
    {
        $p = $this->domi();
        $vella = Zone::create(['name' => 'Z vella', 'type' => 'CP', 'province' => 'Barcelona', 'active' => true, 'postal_codes' => ['08001'], 'municipalities' => []]);
        $vella->users()->attach($p->id, ['valid_from' => '2026-01-01', 'valid_to' => null]);

        Sanctum::actingAs($p);
        $id = $this->postJson('/api/v1/canvis', ['tipus' => 'zona', 'motiu' => 'Visc més a prop d\'aquesta zona', 'postal_codes' => ['08010', '08011']])
            ->assertCreated()->json('id');
        $this->assertSame(['08001'], CanviSollicitud::find($id)->abans['zona']['postal_codes']);

        Sanctum::actingAs($this->persona('hr'));
        $this->postJson("/api/v1/canvis/{$id}/accepta")->assertOk()->assertJsonPath('estat', 'acceptada');

        $p->refresh();
        $activa = $p->zones()->where('type', 'CP')->wherePivotNull('valid_to')->first();
        $this->assertSame(['08010', '08011'], $activa->postal_codes);
        $this->assertSame('08010', $p->postal_code_assigned);
        // La zona antiga es tanca el dia abans, no s'esborra.
        $this->assertNotNull(\DB::table('zone_worker')->where('user_id', $p->id)->where('zone_id', $vella->id)->value('valid_to'));
    }

    public function test_si_es_rebutja_tot_continua_igual(): void
    {
        $p = $this->domi();
        $h1 = $this->horari('Matí');
        $h2 = $this->horari('Tarda');
        $p->update(['work_schedule_id' => $h1->id]);

        Sanctum::actingAs($p);
        $id = $this->postJson('/api/v1/canvis', ['tipus' => 'horari', 'motiu' => 'Necessito el torn de tarda', 'days' => [['day' => 1, 'start' => '14:00', 'end' => '20:00']]])->assertCreated()->json('id');

        Sanctum::actingAs($this->persona('admin'));
        $this->postJson("/api/v1/canvis/{$id}/rebutja", [])->assertStatus(422);   // el motiu és obligatori
        $this->postJson("/api/v1/canvis/{$id}/rebutja", ['motiu' => 'Ara no es pot'])->assertOk()->assertJsonPath('estat', 'rebutjada');

        $this->assertSame($h1->id, $p->fresh()->work_schedule_id);
        $this->assertSame(0, \DB::table('zone_worker')->where('user_id', $p->id)->count());
    }

    public function test_si_s_accepta_l_horari_es_canvia_sol_i_es_conserva_l_anterior(): void
    {
        $p = $this->domi();
        $h1 = $this->horari('Matí');
        $h2 = WorkSchedule::create(['name' => 'Tarda', 'total_hours_weekly' => 30, 'days' => [['day' => 1, 'start' => '14:00', 'end' => '20:00']]]);
        $p->update(['work_schedule_id' => $h1->id]);

        Sanctum::actingAs($p);
        $id = $this->postJson('/api/v1/canvis', ['tipus' => 'horari', 'motiu' => 'Necessito el torn de tarda', 'days' => [['day' => 1, 'start' => '14:00', 'end' => '20:00']]])->assertCreated()->json('id');

        Sanctum::actingAs($this->persona('hr'));
        $this->postJson("/api/v1/canvis/{$id}/accepta")->assertOk();

        $this->assertSame($h2->id, $p->fresh()->work_schedule_id);   // ja existia una plantilla igual: es reutilitza
        $this->assertSame(1, \App\Models\HorariHistoric::where('user_id', $p->id)->count());   // els dies passats conserven el de matí
    }

    public function test_una_sola_pendent_per_tipus_i_no_val_proposar_el_mateix(): void
    {
        $p = $this->domi();
        $h1 = $this->horari('Matí');
        $h2 = $this->horari('Tarda');
        $p->update(['work_schedule_id' => $h1->id]);

        Sanctum::actingAs($p);
        $this->postJson('/api/v1/canvis', ['tipus' => 'horari', 'motiu' => 'Mateix horari que tinc', 'days' => [['day' => 1, 'start' => '09:00', 'end' => '17:00']]])->assertStatus(422);
        $this->postJson('/api/v1/canvis', ['tipus' => 'horari', 'motiu' => 'Necessito el torn de tarda', 'days' => [['day' => 1, 'start' => '14:00', 'end' => '20:00']]])->assertCreated();
        $this->postJson('/api/v1/canvis', ['tipus' => 'horari', 'motiu' => 'Una altra vegada el de tarda', 'days' => [['day' => 1, 'start' => '14:00', 'end' => '20:00']]])->assertStatus(422);
    }

    public function test_el_motiu_es_obligatori_i_es_pot_cancel_lar(): void
    {
        $p = $this->domi();
        Sanctum::actingAs($p);
        $this->postJson('/api/v1/canvis', ['tipus' => 'zona', 'motiu' => 'curt', 'postal_codes' => ['08010']])->assertStatus(422);
        $id = $this->postJson('/api/v1/canvis', ['tipus' => 'zona', 'motiu' => 'Prefereixo aquesta zona', 'postal_codes' => ['08010']])->assertCreated()->json('id');

        Sanctum::actingAs($this->domi());   // una altra persona no la pot tocar
        $this->postJson("/api/v1/canvis/{$id}/cancela")->assertForbidden();
        Sanctum::actingAs($p);
        $this->postJson("/api/v1/canvis/{$id}/cancela")->assertOk()->assertJsonPath('estat', 'cancel·lada');
    }

    public function test_un_treballador_no_pot_acceptar_ni_veure_la_llista(): void
    {
        $p = $this->domi();
        Sanctum::actingAs($p);
        $id = $this->postJson('/api/v1/canvis', ['tipus' => 'zona', 'motiu' => 'Prefereixo aquesta zona', 'postal_codes' => ['08010']])->json('id');

        $this->getJson('/api/v1/canvis')->assertForbidden();
        $this->postJson("/api/v1/canvis/{$id}/accepta")->assertForbidden();
        $this->assertSame('pendent', CanviSollicitud::find($id)->estat);
    }

    public function test_el_vallès_proposa_municipis_i_la_resposta_surt_als_avisos_del_treballador(): void
    {
        $p = $this->domi(['work_type' => 'DOMICILIARIA_VALLES']);
        Sanctum::actingAs($p);
        $id = $this->postJson('/api/v1/canvis', ['tipus' => 'zona', 'motiu' => 'Visc a Sabadell ara mateix', 'municipalities' => ['SABADELL']])->assertCreated()->json('id');

        Sanctum::actingAs($this->persona('hr'));
        $this->postJson("/api/v1/canvis/{$id}/accepta")->assertOk();
        $this->assertSame(['SABADELL'], $p->zones()->where('type', 'MUNICIPALITY')->first()->municipalities);

        Sanctum::actingAs($p);
        $avisos = collect($this->getJson('/api/v1/notificacions')->json('items'))->pluck('id')->all();
        $this->assertContains("canvi-{$id}", $avisos);
        $this->postJson('/api/v1/canvis/meves/vistes')->assertOk();
        $avisos = collect($this->getJson('/api/v1/notificacions')->json('items'))->pluck('id')->all();
        $this->assertNotContains("canvi-{$id}", $avisos);
    }
}
