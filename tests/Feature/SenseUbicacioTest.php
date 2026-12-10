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
}
