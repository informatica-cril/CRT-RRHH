<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkLog;
use App\Services\MinutsDinsMarge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Els minuts de més dins del marge no es pregunten a RRHH. */
class MinutsDinsMargeTest extends TestCase
{
    use RefreshDatabase;

    private function persona(): User
    {
        return User::create(['name' => 'P', 'email' => uniqid() . '@test.local', 'password' => bcrypt('x'), 'role' => 'worker', 'active' => true]);
    }

    private function fitxatge(float $extra, string $estat = 'pending', ?User $u = null): WorkLog
    {
        $min = (int) round($extra * 60);
        $id = DB::table('work_logs')->insertGetId([
            'user_id' => ($u ?? $this->persona())->id, 'date' => '2026-12-07', 'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 ' . date('H:i:s', strtotime("13:00 +{$min} minutes")), 'total_hours_worked' => 4 + $extra,
            'hours_worked' => 4 + $extra, 'effective_hours' => 4, 'extra_hours_unauthorized' => $extra, 'hour_status' => 'extra',
            'segmented' => true, 'status' => $estat, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[1, '09:00', '13:00', 240, true], [2, '13:00', date('H:i', strtotime("13:00 +{$min} minutes")), $min, false]] as [$n, $a, $b, $d, $dins]) {
            DB::table('work_log_segments')->insert(['work_log_id' => $id, 'segment_number' => $n, 'start_time' => "2026-12-07 $a:00",
                'end_time' => "2026-12-07 $b:00", 'duration_minutes' => $d, 'in_zone' => true, 'in_schedule' => $dins,
                'status' => $dins ? 'approved' : 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }

        return WorkLog::find($id);
    }

    public function test_dins_del_marge_no_compta_ni_es_pregunta(): void
    {
        $log = $this->fitxatge(0.2);   // 12 min

        $this->assertTrue(MinutsDinsMarge::aplica($log, 15));

        $log->refresh();
        $this->assertEquals(0, $log->extra_hours_unauthorized);
        $this->assertEquals(4, (float) $log->effective_hours);
        $this->assertSame(MinutsDinsMarge::motiuPersona(15), $log->motiu_denegacio);
        $this->assertSame(12, (int) DB::table('work_log_segments')->where('no_computa', true)->sum('duration_minutes'));
        $log->aprovaTramsPendents(null);
        $this->assertEquals(4, (float) $log->fresh()->effective_hours);   // aprovar no els torna a comptar
    }

    public function test_per_sobre_del_marge_ho_decideix_rrhh(): void
    {
        $log = $this->fitxatge(0.3);   // 18 min

        $this->assertFalse(MinutsDinsMarge::aplica($log, 15));
        $this->assertEquals(0.3, $log->fresh()->extra_hours_unauthorized);
    }

    public function test_si_la_persona_ho_ha_explicat_ho_decideix_rrhh(): void
    {
        $log = $this->fitxatge(0.2);
        \App\Models\TempsExtraJustificacio::create(['work_log_id' => $log->id, 'user_id' => $log->user_id, 'minuts' => 12,
            'minuts_abans' => 0, 'minuts_despres' => 12, 'sense_horari' => false, 'motiu' => 'exces_jornada',
            'explicacio' => 'He acabat una visita', 'automatica' => false]);

        $this->assertFalse(MinutsDinsMarge::aplica($log, 15));
    }

    public function test_no_surt_com_una_denegacio_a_la_persona(): void
    {
        $u = $this->persona();
        MinutsDinsMarge::aplica($this->fitxatge(0.2, 'pending', $u), 15);
        Sanctum::actingAs($u);

        $this->getJson('/api/v1/temps-extra/denegats')->assertOk()->assertExactJson([]);
    }

    public function test_la_migracio_tanca_els_antics_sense_canviar_les_hores_i_es_pot_desfer(): void
    {
        $petit = $this->fitxatge(0.2, 'approved');
        $gran = $this->fitxatge(1.5, 'approved');
        $pendent = $this->fitxatge(0.2);
        $m = require database_path('migrations/2026_12_07_000001_tanca_minuts_de_mes_dins_del_marge.php');

        $m->up();
        $this->assertEquals(0, $petit->fresh()->extra_hours_unauthorized);
        $this->assertEquals(4, (float) $petit->fresh()->effective_hours);
        $this->assertEquals(1.5, $gran->fresh()->extra_hours_unauthorized);
        $this->assertEquals(0.2, $pendent->fresh()->extra_hours_unauthorized);

        $m->down();
        $this->assertEquals(0.2, $petit->fresh()->extra_hours_unauthorized);
        $this->assertSame('extra', $petit->fresh()->hour_status);
    }

    public function test_els_pendents_d_abans_tambe_deixen_de_preguntar_i_es_pot_desfer(): void
    {
        $petit = $this->fitxatge(0.03);   // 2 min
        $gran = $this->fitxatge(0.5);
        $m = require database_path('migrations/2026_12_07_000002_aplica_el_marge_als_fitxatges_pendents.php');

        $m->up();
        $this->assertEquals(0, $petit->fresh()->extra_hours_unauthorized);
        $this->assertSame('pending', $petit->fresh()->status);
        $this->assertEquals(0.5, $gran->fresh()->extra_hours_unauthorized);

        $m->down();
        $this->assertEquals(0.03, $petit->fresh()->extra_hours_unauthorized);
        $this->assertSame(0, DB::table('work_log_segments')->where('no_computa', true)->count());
    }

    public function test_un_que_no_s_ha_de_tocar_no_atura_la_neteja(): void
    {
        $justificat = $this->fitxatge(0.2);
        \App\Models\TempsExtraJustificacio::create(['work_log_id' => $justificat->id, 'user_id' => $justificat->user_id, 'minuts' => 12,
            'minuts_abans' => 0, 'minuts_despres' => 12, 'sense_horari' => false, 'motiu' => 'exces_jornada',
            'explicacio' => 'He acabat una visita', 'automatica' => false]);
        $seguent = $this->fitxatge(0.03);
        $m = require database_path('migrations/2026_12_07_000003_acaba_d_aplicar_el_marge_als_pendents.php');

        $m->up();

        $this->assertEquals(0.2, $justificat->fresh()->extra_hours_unauthorized);
        $this->assertEquals(0, $seguent->fresh()->extra_hours_unauthorized);
        $this->assertSame('pending', $seguent->fresh()->status);
    }
}
