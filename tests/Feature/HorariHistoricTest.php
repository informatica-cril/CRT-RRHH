<?php

namespace Tests\Feature;

use App\Models\HorariHistoric;
use App\Models\QuadrantDia;
use App\Models\User;
use App\Models\WorkLog;
use App\Models\WorkSchedule;
use App\Services\HorariDia;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** En canviar un horari, els dies d'abans es continuen llegint amb el que hi havia. */
class HorariHistoricTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        HorariDia::oblida();
        Cache::put('rellotge_desfas_s', 0, 3600);
        \App\Models\BreakSetting::getSettings()->update(['enabled' => false]);
        Carbon::setTestNow(Carbon::parse('2026-11-19 15:00:00', 'Europe/Madrid')); // dijous
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function horari(string $inici, string $fi): WorkSchedule
    {
        return WorkSchedule::create(['name' => "{$inici}-{$fi} " . uniqid(), 'total_hours_weekly' => 37.5,
            'days' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => $inici, 'end' => $fi, 'active' => true])->all()]);
    }

    private function persona(?WorkSchedule $h = null, string $rol = 'worker'): User
    {
        return User::create(['name' => $rol . uniqid(), 'email' => uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $rol, 'active' => true, 'work_schedule_id' => $h?->id]);
    }

    private function assigna(User $u, WorkSchedule $h, array $camps = [], int $codi = 200): void
    {
        Sanctum::actingAs($this->persona(null, 'admin'));
        $this->putJson("/api/v1/users/{$u->id}", ['work_schedule_id' => $h->id] + $camps)->assertStatus($codi);
        HorariDia::oblida();
    }

    private function entrada(User $u, string $dia): ?string
    {
        return HorariDia::trams($u->fresh(), $dia)[0]['start'] ?? null;
    }

    public function test_canviar_l_horari_no_canvia_el_calendari_dels_dies_passats(): void
    {
        $u = $this->persona($this->horari('08:20', '16:00'));
        $this->assigna($u, $this->horari('10:50', '18:30'));   // sense data: val des d'avui

        $this->assertSame(['08:20', '08:20', '10:50', '10:50'], [
            $this->entrada($u, '2026-10-06'), $this->entrada($u, '2026-11-18'),
            $this->entrada($u, '2026-11-19'), $this->entrada($u, '2026-12-01'),
        ]);

        Sanctum::actingAs($u->fresh());
        $oct = $this->getJson('/api/v1/el-meu-quadrant?mes=2026-10')->assertOk()->json();
        $this->assertSame(['08:20', 'historic'], [$oct['dies']['2026-10-06']['trams'][0]['start'], $oct['dies']['2026-10-06']['origen']]);
        $nov = $this->getJson('/api/v1/el-meu-quadrant?mes=2026-11')->assertOk()->json();
        $this->assertSame(['10:50', 'plantilla'], [$nov['dies']['2026-11-20']['trams'][0]['start'], $nov['dies']['2026-11-20']['origen']]);
    }

    public function test_es_pot_posar_una_data_anterior_pero_no_futura(): void
    {
        $u = $this->persona($this->horari('08:20', '16:00'));
        $nou = $this->horari('10:50', '18:30');

        $this->assigna($u, $nou, ['horari_des' => '2026-11-20'], 422);
        $this->assertSame(0, HorariHistoric::count());
        $this->assertNotSame($nou->id, $u->fresh()->work_schedule_id);

        $this->assigna($u, $nou, ['horari_des' => '2026-10-26']);
        $this->assertSame(['08:20', '10:50'], [$this->entrada($u, '2026-10-23'), $this->entrada($u, '2026-10-26')]);
    }

    public function test_dos_canvis_el_mateix_dia_conserven_l_horari_d_abans(): void
    {
        $u = $this->persona($this->horari('08:00', '15:00'));
        $this->assigna($u, $this->horari('09:00', '16:00'));
        $this->assigna($u, $this->horari('10:00', '17:00'));

        $this->assertSame(1, HorariHistoric::count());
        $this->assertSame(['08:00', '10:00'], [$this->entrada($u, '2026-11-18'), $this->entrada($u, '2026-11-19')]);
    }

    public function test_canvis_successius_i_una_data_que_trepitja_un_canvi_anterior(): void
    {
        $u = $this->persona($this->horari('08:00', '15:00'));
        $this->assigna($u, $this->horari('09:00', '16:00'), ['horari_des' => '2026-10-05']);
        $this->assigna($u, $this->horari('10:00', '17:00'), ['horari_des' => '2026-11-02']);
        $this->assertSame(['08:00', '09:00', '09:00', '10:00'], [$this->entrada($u, '2026-10-02'),
            $this->entrada($u, '2026-10-05'), $this->entrada($u, '2026-10-30'), $this->entrada($u, '2026-11-02')]);

        // Un horari nou des del 14/10 substitueix el que venia després, i queda anotat.
        $this->assigna($u, $this->horari('11:00', '18:00'), ['horari_des' => '2026-10-14']);
        $this->assertSame(['08:00', '09:00', '11:00', '11:00'], [$this->entrada($u, '2026-10-02'),
            $this->entrada($u, '2026-10-13'), $this->entrada($u, '2026-10-14'), $this->entrada($u, '2026-11-05')]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'HORARI_HISTORIC_SUBSTITUIT', 'entity_id' => $u->id]);
    }

    public function test_correccio_primer_horari_i_mateixes_hores_no_desen_res(): void
    {
        $u = $this->persona($this->horari('08:00', '15:00'));
        $this->assigna($u, $this->horari('08:00', '15:00'));   // mateixes hores, una altra plantilla
        $this->assigna($u, $this->horari('09:00', '16:00'), ['horari_correccio' => true]);
        $sense = $this->persona();
        $this->assigna($sense, $this->horari('09:00', '16:00'));

        $this->assertSame(0, HorariHistoric::count());
        $this->assertSame('09:00', $this->entrada($u, '2026-10-01'));
        $this->assertSame('09:00', $this->entrada($sense, '2026-10-01'));
    }

    public function test_editar_la_plantilla_conserva_l_horari_de_tothom_qui_la_fa_servir(): void
    {
        $h = $this->horari('08:20', '16:00');
        [$a, $b] = [$this->persona($h), $this->persona($h)];
        Sanctum::actingAs($this->persona(null, 'admin'));
        $nous = collect($h->days)->map(fn ($d) => ['start' => '10:50', 'end' => '18:30'] + $d)->all();

        $this->putJson("/api/v1/work-schedules/{$h->id}", ['days' => $nous, 'horari_des' => '2026-11-16'])->assertOk();
        // Canviar només el nom o les hores setmanals no desa res més.
        $this->putJson("/api/v1/work-schedules/{$h->id}", ['name' => 'Un altre nom', 'total_hours_weekly' => 38])->assertOk();
        HorariDia::oblida();

        $this->assertSame(2, HorariHistoric::count());
        foreach ([$a, $b] as $u) {
            $this->assertSame(['08:20', '10:50'], [$this->entrada($u, '2026-11-13'), $this->entrada($u, '2026-11-16')]);
        }
    }

    public function test_el_quadrant_continua_manant(): void
    {
        $u = $this->persona($this->horari('08:20', '16:00'));
        $this->assigna($u, $this->horari('10:50', '18:30'));
        QuadrantDia::create(['user_id' => $u->id, 'dia' => '2026-10-06', 'trams' => [['start' => '07:00', 'end' => '12:00']], 'lliure' => false]);

        $this->assertSame('07:00', $this->entrada($u, '2026-10-06'));
    }

    public function test_un_fitxatge_pendent_d_abans_es_recalcula_amb_l_horari_que_tocava(): void
    {
        $u = $this->persona($this->horari('08:00', '16:00'));
        $dia = '2026-11-18';
        $log = WorkLog::create(['user_id' => $u->id, 'date' => $dia, 'start_time' => "{$dia} 08:00:00", 'end_time' => "{$dia} 16:00:00",
            'status' => 'pending', 'hour_status' => 'ok', 'start_location_match' => true, 'location_match' => true]);
        app(\App\Services\WorkLogService::class)->segmentWorkLog($log->fresh(), $u);

        $this->assigna($u, $this->horari('10:50', '18:30'));

        $trams = \App\Models\WorkLogSegment::where('work_log_id', $log->id)->get();
        $this->assertSame(0, (int) $trams->where('in_schedule', false)->sum('duration_minutes'));
        $this->assertSame(480, (int) $trams->where('in_schedule', true)->sum('duration_minutes'));
    }

    public function test_cadascu_veu_els_seus_horaris_anteriors_i_gestio_els_de_tothom(): void
    {
        $u = $this->persona($this->horari('08:20', '16:00'));
        $altre = $this->persona($this->horari('07:00', '14:00'));
        $this->assigna($u, $this->horari('10:50', '18:30'));
        $this->assigna($altre, $this->horari('10:50', '18:30'));

        Sanctum::actingAs($u->fresh());
        $meus = $this->getJson('/api/v1/horari-historic')->assertOk()->json();
        $this->assertSame([$u->id], array_column($meus, 'user_id'));
        $this->assertSame('2026-11-18', $meus[0]['fins']);
        $this->getJson("/api/v1/horari-historic?user_id={$altre->id}")->assertForbidden();

        Sanctum::actingAs($this->persona(null, 'hr'));
        $this->assertCount(2, $this->getJson('/api/v1/horari-historic')->assertOk()->json());
    }
}
