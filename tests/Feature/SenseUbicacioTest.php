<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkLog;
use App\Models\WorkLogModification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Informe de fitxatges sense ubicació per persona i avís a RRHH. */
class SenseUbicacioTest extends TestCase
{
    use RefreshDatabase;

    private function u(string $rol, string $nom): User
    {
        return User::create(['name' => $nom, 'email' => uniqid() . '@t.local', 'password' => bcrypt('x'), 'role' => $rol, 'active' => true]);
    }

    private function fitxatge(User $u, string $dia, ?string $sensGps = null): WorkLog
    {
        $l = WorkLog::create(['user_id' => $u->id, 'date' => $dia, 'start_time' => "$dia 08:00:00", 'end_time' => "$dia 15:00:00", 'status' => 'pending']);
        if ($sensGps) {
            WorkLogModification::create(['work_log_id' => $l->id, 'user_id' => $u->id, 'action' => 'registre_manual',
                'new_values' => ['justificacio' => $sensGps], 'comment' => "Registre manual sense GPS (inici de jornada): {$sensGps}"]);
        }

        return $l;
    }

    public function test_compta_per_persona_i_separa_les_automatiques(): void
    {
        $a = $this->u('worker', 'Anna');
        $b = $this->u('worker', 'Bernat');
        $avui = now('Europe/Madrid')->toDateString();
        $this->fitxatge($a, $avui, 'GPS no disponible (sense senyal o error del sensor) — anotació automàtica');
        $this->fitxatge($a, $avui, 'Sense senyal o cobertura: era al soterrani del pacient');
        $this->fitxatge($a, $avui);
        $this->fitxatge($b, $avui);
        $this->fitxatge($b, $avui, 'GPS no disponible (sense senyal o error del sensor) — anotació automàtica');
        foreach (range(1, 3) as $i) $this->fitxatge($b, $avui);

        Sanctum::actingAs($this->u('hr', 'RRHH'));
        $p = collect($this->getJson('/api/v1/work-logs/sense-ubicacio')->assertOk()->json('persones'));
        $this->assertSame(['Anna', 'Bernat'], $p->pluck('name')->all());   // de més a menys %
        $anna = $p->firstWhere('name', 'Anna');
        $this->assertSame([2, 3, 67, 1], [$anna['fitxatges_sense'], $anna['fitxatges_total'], $anna['pct'], $anna['automatiques']]);
        $this->assertSame(20, $p->firstWhere('name', 'Bernat')['pct']);

        $detall = $this->getJson("/api/v1/work-logs/sense-ubicacio/{$a->id}")->assertOk()->json();
        $this->assertCount(2, $detall);
        $this->assertSame(1, $anna['fitxatges_sense_motiu']);
        $escrit = collect($detall)->firstWhere('automatica', false);
        $this->assertSame(['inici', 'Sense senyal o cobertura: era al soterrani del pacient', '08:00', '15:00'],
            [$escrit['marca'], $escrit['motiu'], $escrit['inici'], $escrit['final']]);

        $avis = collect($this->getJson('/api/v1/notificacions')->json('items'))->firstWhere('tipus', 'sense_ubicacio');
        $this->assertSame('3 fitxatges sense ubicació', $avis['titol']);
        $this->assertSame([2, 0, 0], [$anna['pendents'], $anna['aprovats'], $anna['rebutjats']]);
    }

    // Qui té fitxatges pendents de revisar surt primer, encara que una altra persona tingui un % més alt
    // però ja tot aprovat: això és el que RRHH ha de mirar cada setmana, no un historial vell ja tancat.
    public function test_els_pendents_de_revisar_van_primer(): void
    {
        $tancada = $this->u('worker', 'Tancada'); // 100% sense GPS, però ja tot revisat
        foreach (range(1, 4) as $i) {
            $l = $this->fitxatge($tancada, now()->subDays($i)->toDateString(), 'GPS no disponible — anotació automàtica');
            $l->update(['status' => 'approved']);
        }
        $oberta = $this->u('worker', 'Oberta'); // només un 25%, però pendent de mirar
        $this->fitxatge($oberta, now()->toDateString(), 'GPS no disponible — anotació automàtica');
        foreach (range(1, 3) as $i) $this->fitxatge($oberta, now()->subDays($i)->toDateString());

        Sanctum::actingAs($this->u('hr', 'RRHH'));
        $p = collect($this->getJson('/api/v1/work-logs/sense-ubicacio')->assertOk()->json('persones'));
        $this->assertSame(['Oberta', 'Tancada'], $p->pluck('name')->all());
        $this->assertSame([1, 0, 0], [$p->firstWhere('name', 'Oberta')['pendents'], $p->firstWhere('name', 'Oberta')['aprovats'], $p->firstWhere('name', 'Oberta')['rebutjats']]);
        $this->assertSame([0, 4, 0], [$p->firstWhere('name', 'Tancada')['pendents'], $p->firstWhere('name', 'Tancada')['aprovats'], $p->firstWhere('name', 'Tancada')['rebutjats']]);
    }

    public function test_un_treballador_no_ho_pot_veure(): void
    {
        Sanctum::actingAs($this->u('worker', 'W'));
        $this->getJson('/api/v1/work-logs/sense-ubicacio')->assertForbidden();
    }

    // La llista diu per què no hi havia ubicació: permís denegat o ubicació apagada/sense senyal, amb l'estat del permís.
    public function test_mostra_la_causa_i_l_estat_del_permis(): void
    {
        $a = $this->u('worker', 'Anna');
        $dia = now('Europe/Madrid')->toDateString();
        $denegat = $this->fitxatge($a, $dia, 'Sense GPS al mòbil personal');
        $apagat = $this->fitxatge($a, $dia, 'Tenia la ubicació apagada');
        $vell = $this->fitxatge($a, $dia, 'Fitxatge antic');
        \App\Models\AuditLog::create(['user_id' => $a->id, 'action' => 'FITXATGE_ENTRADA', 'entity_type' => 'work_log', 'entity_id' => $denegat->id,
            'description' => 'Entrada sense ubicació (ubicació denegada al dispositiu)', 'ubicacio' => false, 'permis_ubicacio' => 'denied']);
        \App\Models\AuditLog::create(['user_id' => $a->id, 'action' => 'FITXATGE_ENTRADA', 'entity_type' => 'work_log', 'entity_id' => $apagat->id,
            'description' => 'Entrada sense ubicació (no s\'ha pogut obtenir la ubicació)', 'ubicacio' => false, 'permis_ubicacio' => 'granted']);

        Sanctum::actingAs($this->u('hr', 'RRHH'));
        $p = $this->getJson('/api/v1/work-logs/sense-ubicacio')->assertOk()->json('persones.0');
        $this->assertSame([1, 1, 1], [$p['causa_denegat'], $p['causa_senyal'], $p['causa_desconeguda']]);

        $d = collect($this->getJson("/api/v1/work-logs/sense-ubicacio/{$a->id}")->assertOk()->json());
        $this->assertSame(['denegat', 'denied'], [$d->firstWhere('work_log_id', $denegat->id)['causa'], $d->firstWhere('work_log_id', $denegat->id)['permis']]);
        $this->assertSame(['senyal', 'granted'], [$d->firstWhere('work_log_id', $apagat->id)['causa'], $d->firstWhere('work_log_id', $apagat->id)['permis']]);
        $this->assertNull($d->firstWhere('work_log_id', $vell->id)['causa']);
    }

    // RRHH/Admin deixen notes de seguiment per fitxatge; queden amb l'autor i es veuen al detall.
    public function test_notes_de_seguiment(): void
    {
        $a = $this->u('worker', 'Anna');
        $l = $this->fitxatge($a, now('Europe/Madrid')->toDateString(), 'GPS no disponible — anotació automàtica');
        $hr = $this->u('hr', 'Marta RRHH');

        Sanctum::actingAs($a);
        $this->postJson('/api/v1/work-logs/sense-ubicacio-notes', ['work_log_id' => $l->id, 'nota' => 'prova'])->assertForbidden();

        Sanctum::actingAs($hr);
        $this->postJson('/api/v1/work-logs/sense-ubicacio-notes', ['work_log_id' => $l->id, 'nota' => 'ab'])->assertStatus(422);
        $this->postJson('/api/v1/work-logs/sense-ubicacio-notes', ['work_log_id' => $l->id, 'tipus' => 'trucada', 'causa' => 'apagada', 'nota' => 'Ho tenia apagat'])
            ->assertCreated()->assertJsonPath('0.autor', 'Marta RRHH');

        $detall = $this->getJson("/api/v1/work-logs/sense-ubicacio/{$a->id}")->assertOk()->json();
        $this->assertSame(['trucada', 'apagada', 'Ho tenia apagat'], [$detall[0]['notes'][0]['tipus'], $detall[0]['notes'][0]['causa'], $detall[0]['notes'][0]['nota']]);
    }

    public function test_resum_ubicacio_respon_per_a_administracio(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/v1/work-logs/sense-ubicacio-resum')->assertOk()
            ->assertJsonStructure(['total', 'entrada_pct', 'sortida_pct']);
    }

    // La llista diu des de quin dispositiu s'ha fitxat amb la ubicació denegada.
    public function test_diu_el_dispositiu_amb_la_ubicacio_denegada(): void
    {
        $a = $this->u('worker', 'Anna');
        $dia = now('Europe/Madrid')->toDateString();
        foreach ([$this->fitxatge($a, $dia, 'Sense GPS'), $this->fitxatge($a, $dia, 'Sense GPS')] as $l) {
            foreach (['FITXATGE_ENTRADA', 'FITXATGE_SORTIDA'] as $accio) {
            \App\Models\AuditLog::create(['user_id' => $a->id, 'action' => $accio, 'entity_type' => 'work_log', 'entity_id' => $l->id,
                'description' => 'Sense ubicació (ubicació denegada al dispositiu)', 'ubicacio' => false, 'permis_ubicacio' => 'denied',
                'user_agent' => 'Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36']);
            }
        }

        Sanctum::actingAs($this->u('hr', 'RRHH'));
        $p = $this->getJson('/api/v1/work-logs/sense-ubicacio')->assertOk()->json('persones.0');
        $this->assertCount(1, $p['dispositius_denegat']);
        $this->assertStringContainsString('SM-X200', $p['dispositius_denegat'][0]['nom']);
        $this->assertSame([null, 2], [$p['dispositius_denegat'][0]['empresa'], $p['dispositius_denegat'][0]['vegades']]);
    }
}
