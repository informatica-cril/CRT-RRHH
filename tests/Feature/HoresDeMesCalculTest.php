<?php

namespace Tests\Feature;

use App\Models\QuadrantDia;
use App\Models\User;
use App\Models\WorkLog;
use App\Models\WorkLogSegment;
use App\Models\WorkSchedule;
use App\Services\HorariDia;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Les hores de més les calcula el servidor amb l'horari del dia, i les denegades deixen de comptar. */
class HoresDeMesCalculTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        HorariDia::oblida();
        Cache::put('rellotge_desfas_s', 0, 3600);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuari(string $rol): User
    {
        $horari = WorkSchedule::create(['name' => 'H' . uniqid(), 'total_hours_weekly' => 38,
            'days' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => '10:50', 'end' => '18:30', 'active' => true])->all()]);

        return User::create(['name' => ucfirst($rol), 'email' => uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $rol, 'active' => true, 'work_schedule_id' => $horari->id]);
    }

    private function tanca(User $u, string $entrada, string $sortida, array $dades): WorkLog
    {
        $dia = '2026-11-25';
        $log = WorkLog::create(['user_id' => $u->id, 'date' => $dia, 'start_time' => "{$dia} {$entrada}",
            'status' => 'pending', 'hour_status' => 'in_progress', 'start_location_match' => true]);
        Carbon::setTestNow(Carbon::parse("{$dia} {$sortida}", 'Europe/Madrid'));
        Sanctum::actingAs($u);
        $this->putJson("/api/v1/work-logs/{$log->id}", ['end_time' => now()->toISOString(), 'end_location_match' => true] + $dades)->assertOk();

        return $log->fresh();
    }

    private function comptats(WorkLog $log): int
    {
        return (int) WorkLogSegment::where('work_log_id', $log->id)->where('status', 'approved')->sum('duration_minutes');
    }

    public function test_el_servidor_calcula_les_hores_de_mes_encara_que_l_app_n_envii_d_altres(): void
    {
        $log = $this->tanca($this->usuari('worker'), '10:14:51', '18:30:33', ['extra_hours_unauthorized' => 0.44, 'hour_status' => 'extra']);

        $this->assertEqualsWithDelta(0.60, (float) $log->extra_hours_unauthorized, 0.011);
        $this->assertSame('extra', $log->hour_status);
    }

    public function test_mana_l_horari_del_quadrant(): void
    {
        $u = $this->usuari('worker');
        QuadrantDia::create(['user_id' => $u->id, 'dia' => '2026-11-25', 'trams' => [['start' => '08:00', 'end' => '12:00']], 'lliure' => false]);

        $log = $this->tanca($u, '08:00:00', '13:00:00', ['extra_hours_unauthorized' => 0, 'hour_status' => 'ok']);

        $this->assertEquals(1.0, (float) $log->extra_hours_unauthorized);
        $this->assertSame('extra', $log->hour_status);
    }

    public function test_la_pausa_d_una_jornada_partida_no_es_temps_de_mes(): void
    {
        $u = $this->usuari('worker');
        QuadrantDia::create(['user_id' => $u->id, 'dia' => '2026-11-25', 'lliure' => false,
            'trams' => [['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '18:00']]]);

        $log = $this->tanca($u, '09:00:00', '18:30:00', ['extra_hours_unauthorized' => 5.5]);

        $this->assertEquals(0.5, (float) $log->extra_hours_unauthorized);
    }

    public function test_si_l_app_no_envia_hores_de_mes_no_se_n_creen(): void
    {
        $log = $this->tanca($this->usuari('worker'), '09:00:00', '18:30:00', []);

        $this->assertEquals(0, (float) $log->extra_hours_unauthorized);
    }

    public function test_denegar_treu_el_temps_i_aprovar_el_fitxatge_no_el_recupera(): void
    {
        $log = $this->tanca($this->usuari('worker'), '10:14:00', '18:30:00', ['extra_hours_unauthorized' => 0.6]);
        $hr = $this->usuari('hr');
        Sanctum::actingAs($hr);

        $this->postJson("/api/v1/work-logs/{$log->id}/denega-hores-de-mes")->assertOk();
        $this->putJson("/api/v1/work-logs/{$log->id}", ['status' => 'approved'])->assertOk();

        $this->assertSame(460, $this->comptats($log));
        $this->assertEqualsWithDelta(7.67, (float) $log->fresh()->effective_hours, 0.001);
        $this->assertSame(1, WorkLogSegment::where('work_log_id', $log->id)->where('no_computa', true)->count());
        $this->assertSame(0, WorkLogSegment::where('work_log_id', $log->id)->where('status', 'rejected')->count());
    }

    public function test_si_nomes_es_denega_una_part_el_tram_es_parteix_i_es_pot_desfer(): void
    {
        // Entra 19 min tard i surt 27 min més tard: només 8 són de més.
        // Sense l'aprovació automàtica, que ja tancaria sola els minuts del marge.
        \App\Models\AprovacioAutomaticaSetting::getSettings()->update(['enabled' => false]);
        $log = $this->tanca($this->usuari('worker'), '11:09:00', '18:57:00', ['extra_hours_unauthorized' => 0.13]);
        Sanctum::actingAs($this->usuari('hr'));

        $this->postJson("/api/v1/work-logs/{$log->id}/denega-hores-de-mes")->assertOk();
        $this->postJson('/api/v1/work-logs/aprova-seleccionats', ['ids' => [$log->id]])->assertOk();

        $this->assertSame(460, $this->comptats($log));
        $denegat = WorkLogSegment::where('work_log_id', $log->id)->where('no_computa', true)->sole();
        $this->assertSame(8, (int) $denegat->duration_minutes);
        $this->assertSame('18:57:00', substr($denegat->getRawOriginal('end_time'), 11));
        $this->assertSame([1, 2, 3], WorkLogSegment::where('work_log_id', $log->id)->orderBy('segment_number')->pluck('segment_number')->map(fn ($n) => (int) $n)->all());

        $this->postJson("/api/v1/work-logs/{$log->id}/segments/{$denegat->id}/approve")->assertOk();
        $this->assertSame(468, $this->comptats($log));
        $this->assertFalse($denegat->fresh()->no_computa);
    }

    public function test_d_una_entrada_abans_d_hora_es_denega_el_principi(): void
    {
        // Entra 30 min abans i surt 20 min abans: 10 de més.
        // Sense l'aprovació automàtica, que ja tancaria sola els minuts del marge.
        \App\Models\AprovacioAutomaticaSetting::getSettings()->update(['enabled' => false]);
        $log = $this->tanca($this->usuari('worker'), '10:20:00', '18:10:00', ['extra_hours_unauthorized' => 0.17]);
        Sanctum::actingAs($this->usuari('hr'));

        $this->postJson("/api/v1/work-logs/{$log->id}/denega-hores-de-mes")->assertOk();

        $denegat = WorkLogSegment::where('work_log_id', $log->id)->where('no_computa', true)->sole();
        $this->assertSame('10:20:00', substr($denegat->getRawOriginal('start_time'), 11));
        $this->assertSame(10, (int) $denegat->duration_minutes);
    }
}
