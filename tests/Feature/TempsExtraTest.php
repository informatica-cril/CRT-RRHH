<?php

namespace Tests\Feature;

use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\AprovacioAutomaticaSetting;
use App\Models\Holiday;
use App\Models\QuadrantDia;
use App\Models\TempsExtraJustificacio;
use App\Models\User;
use App\Models\WorkLog;
use App\Models\WorkSchedule;
use App\Services\HorariDia;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Justificació del temps fora d'horari, motiu del temps denegat i conteig previst / real / computable. */
class TempsExtraTest extends TestCase
{
    use RefreshDatabase;

    private const DIA = '2026-11-25'; // dimecres

    protected function setUp(): void
    {
        parent::setUp();
        HorariDia::oblida();
        Cache::put('rellotge_desfas_s', 0, 3600);
        // Sense pausa obligatòria: aquí no es prova i bloquejaria l'aprovació automàtica.
        \App\Models\BreakSetting::getSettings()->update(['enabled' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuari(string $rol = 'worker'): User
    {
        $horari = WorkSchedule::create(['name' => 'H' . uniqid(), 'total_hours_weekly' => 40,
            'days' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => '08:00', 'end' => '16:00', 'active' => true])->all()]);
        $u = User::create(['name' => ucfirst($rol) . uniqid(), 'email' => uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $rol, 'active' => true, 'work_schedule_id' => $horari->id]);
        $u->forceFill(['created_at' => '2026-01-01 00:00:00'])->save();

        return $u;
    }

    private function tanca(User $u, string $entrada, string $sortida, ?User $qui = null): WorkLog
    {
        $dia = self::DIA;
        $log = WorkLog::create(['user_id' => $u->id, 'date' => $dia, 'start_time' => "{$dia} {$entrada}",
            'status' => 'pending', 'hour_status' => 'in_progress', 'start_location_match' => true, 'location_match' => true]);
        Carbon::setTestNow(Carbon::parse("{$dia} {$sortida}", 'Europe/Madrid'));
        Sanctum::actingAs($qui ?? $u);
        $this->putJson("/api/v1/work-logs/{$log->id}", ['end_time' => now()->toISOString(), 'end_location_match' => true,
            'extra_hours_unauthorized' => 0, 'hour_status' => 'ok'])->assertOk();

        return $log->fresh();
    }

    private function justificacio(WorkLog $log): ?TempsExtraJustificacio
    {
        return TempsExtraJustificacio::where('work_log_id', $log->id)->first();
    }

    public function test_es_demana_a_partir_de_mes_de_15_minuts(): void
    {
        $this->assertNull($this->justificacio($this->tanca($this->usuari(), '08:00:00', '16:15:59')));
        $j = $this->justificacio($this->tanca($this->usuari(), '08:00:00', '16:16:00'));
        $this->assertSame(16, $j->minuts);
        $this->assertTrue($j->automatica);
        $this->assertSame('Excés de jornada', $j->explicacio);
        $this->assertSame('16:00', $j->hora_fi_prevista);
        $this->assertNull($j->enviada_at);
    }

    public function test_es_compta_el_total_de_la_jornada(): void
    {
        // El que es fa de més per un costat es compensa amb el que falta per l'altre.
        $this->assertNull($this->justificacio($this->tanca($this->usuari(), '07:40:00', '15:45:00')));
        $this->assertNull($this->justificacio($this->tanca($this->usuari(), '08:30:00', '16:30:00')));
        // Abans d'entrar també compta, sol o sumat al de després.
        $this->assertSame(60, $this->justificacio($this->tanca($this->usuari(), '07:00:00', '16:00:00'))->minuts);
        $j = $this->justificacio($this->tanca($this->usuari(), '07:50:00', '16:10:00'));
        $this->assertSame([20, 10, 10], [$j->minuts, $j->minuts_abans, $j->minuts_despres]);
    }

    public function test_amb_el_motiu_demanat_els_minuts_no_es_descarten_sols(): void
    {
        AprovacioAutomaticaSetting::getSettings()->update(['enabled' => true, 'marge_minuts' => 20]);
        $u = $this->usuari();
        $log = $this->tanca($u, '08:00:00', '16:17:00');

        $this->assertNotNull($this->justificacio($log));
        $this->assertSame('pending', $log->status);
        $this->assertNull($log->motiu_denegacio);
        Sanctum::actingAs($u);
        $this->assertCount(1, $this->getJson('/api/v1/temps-extra/pendents')->json());
    }

    public function test_sense_horari_o_amb_la_pausa_d_un_horari_partit_no_es_demana(): void
    {
        $u = $this->usuari();
        QuadrantDia::create(['user_id' => $u->id, 'dia' => self::DIA, 'trams' => [], 'lliure' => true]);
        $this->assertNull($this->justificacio($this->tanca($u, '09:00:00', '10:00:00')));

        HorariDia::oblida();
        $p = $this->usuari();
        QuadrantDia::create(['user_id' => $p->id, 'dia' => self::DIA,
            'trams' => [['start' => '08:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '16:00']], 'lliure' => false]);
        $this->assertNull($this->justificacio($this->tanca($p, '08:00:00', '16:00:00')));
    }

    public function test_en_un_festiu_no_hi_ha_hora_final_excepte_si_el_quadrant_hi_posa_torn(): void
    {
        Holiday::create(['date' => self::DIA, 'name' => 'Festa de prova', 'type' => 'local', 'year' => 2026]);
        $this->assertNull($this->justificacio($this->tanca($this->usuari(), '08:00:00', '10:00:00')));

        HorariDia::oblida();
        $ambTorn = $this->usuari();
        QuadrantDia::create(['user_id' => $ambTorn->id, 'dia' => self::DIA, 'trams' => [['start' => '08:00', 'end' => '10:00']], 'lliure' => false]);
        $this->assertSame(30, $this->justificacio($this->tanca($ambTorn, '08:00:00', '10:30:00'))->minuts);
    }

    public function test_una_peticio_antiga_per_temps_d_abans_d_entrar_ja_no_surt(): void
    {
        $u = $this->usuari();
        $j = $this->justificacio($this->tanca($u, '08:00:00', '16:30:00'));
        Sanctum::actingAs($u);
        $this->assertCount(1, $this->getJson('/api/v1/temps-extra/pendents')->json());
        $j->forceFill(['minuts' => 60, 'minuts_abans' => 60, 'minuts_despres' => 0, 'created_at' => '2026-11-01 10:00:00'])->save();
        $this->assertCount(0, $this->getJson('/api/v1/temps-extra/pendents')->json());
        $j->update(['minuts_despres' => 30, 'sense_horari' => true]);
        $this->assertCount(0, $this->getJson('/api/v1/temps-extra/pendents')->json());
    }

    public function test_si_tanca_sense_explicar_queda_el_missatge_automatic_i_no_torna_a_sortir(): void
    {
        $u = $this->usuari();
        $j = $this->justificacio($this->tanca($u, '08:00:00', '16:30:00'));

        Sanctum::actingAs($this->usuari());
        $this->postJson("/api/v1/temps-extra/{$j->id}/tanca")->assertForbidden();
        Sanctum::actingAs($u);
        $this->postJson("/api/v1/temps-extra/{$j->id}/tanca")->assertOk()
            ->assertJsonPath('automatica', true)->assertJsonPath('explicacio', 'Excés de jornada');
        $this->assertCount(0, $this->getJson('/api/v1/temps-extra/pendents')->json());
    }

    public function test_si_la_sortida_la_posa_gestio_no_es_demana_res_a_la_persona(): void
    {
        $this->assertNull($this->justificacio($this->tanca($this->usuari(), '08:00:00', '17:00:00', $this->usuari('hr'))));
    }

    public function test_amb_massa_temps_fora_d_horari_no_s_aprova_sol_encara_que_cada_punta_sigui_dins_del_marge(): void
    {
        AprovacioAutomaticaSetting::getSettings()->update(['enabled' => true, 'marge_minuts' => 20]);

        $this->assertSame('approved', $this->tanca($this->usuari(), '07:55:00', '16:05:00')->status);
        $this->assertSame('pending', $this->tanca($this->usuari(), '07:50:00', '16:10:00')->status);
    }

    public function test_nomes_la_propia_persona_l_envia_un_sol_cop_i_no_canvia_cap_hora(): void
    {
        $u = $this->usuari();
        $log = $this->tanca($u, '08:00:00', '16:20:00');
        $j = $this->justificacio($log);
        $dades = ['hora_fi_declarada' => '16:20', 'motiu' => 'altre', 'explicacio' => 'Reunió que es va allargar'];

        Sanctum::actingAs($this->usuari());
        $this->postJson("/api/v1/temps-extra/{$j->id}", $dades)->assertForbidden();

        Sanctum::actingAs($u);
        $this->assertCount(1, $this->getJson('/api/v1/temps-extra/pendents')->assertOk()->json());
        $this->postJson("/api/v1/temps-extra/{$j->id}", ['explicacio' => 'curt'] + $dades)->assertStatus(422);
        $this->postJson("/api/v1/temps-extra/{$j->id}", ['motiu' => 'oblit'] + $dades)->assertStatus(422);
        $this->postJson("/api/v1/temps-extra/{$j->id}", $dades)->assertOk()->assertJsonPath('horari_no_coincideix', true)->assertJsonPath('automatica', false);
        $this->postJson("/api/v1/temps-extra/{$j->id}", $dades)->assertStatus(409);
        $this->assertCount(0, $this->getJson('/api/v1/temps-extra/pendents')->json());
        $this->assertSame($log->getRawOriginal('end_time'), $log->fresh()->getRawOriginal('end_time'));
        $this->assertEquals($log->extra_hours_unauthorized, $log->fresh()->extra_hours_unauthorized);
    }

    public function test_el_motiu_de_la_denegacio_el_veu_la_persona(): void
    {
        $u = $this->usuari();
        $log = $this->tanca($u, '08:00:00', '16:30:00');
        Sanctum::actingAs($this->usuari('hr'));
        $this->postJson("/api/v1/work-logs/{$log->id}/denega-hores-de-mes", ['motiu' => 'No estava demanat'])->assertOk();

        Sanctum::actingAs($u);
        $this->getJson('/api/v1/temps-extra/denegats')->assertOk()
            ->assertJsonPath('0.minuts', 30)->assertJsonPath('0.motiu', 'No estava demanat');
        $this->getJson("/api/v1/work-logs/user/{$u->id}")->assertOk()
            ->assertJsonPath('0.minuts_denegats', 30)->assertJsonPath('0.motiu_denegacio', 'No estava demanat');

        Sanctum::actingAs($this->usuari());
        $this->assertSame([], $this->getJson('/api/v1/temps-extra/denegats')->json());
    }

    public function test_el_conteig_nomes_el_veuen_rrhh_i_admin(): void
    {
        $url = '/api/v1/conteig-jornada?des=2026-11-01&fins=2026-11-30';
        foreach (['worker' => 403, 'coordinator' => 403, 'hr' => 200, 'admin' => 200] as $rol => $codi) {
            Sanctum::actingAs($this->usuari($rol));
            $this->getJson($url)->assertStatus($codi);
            $this->get(str_replace('conteig-jornada?', 'conteig-jornada/export?', $url), ['Accept' => 'application/json'])->assertStatus($codi);
        }
    }

    public function test_previst_real_i_computable_amb_festiu_i_permis(): void
    {
        $u = $this->usuari();
        $this->tanca($u, '08:00:00', '16:20:00');
        Holiday::create(['date' => '2026-11-23', 'name' => 'Festa de prova', 'type' => 'local', 'year' => 2026]);
        $tipus = AbsenceType::create(['name' => 'Permís de prova']);
        Absence::create(['user_id' => $u->id, 'absence_type_id' => $tipus->id, 'start_date' => '2026-11-24', 'end_date' => '2026-11-24', 'approved' => true]);

        Sanctum::actingAs($this->usuari('hr'));
        $files = $this->getJson("/api/v1/conteig-jornada?des=2026-11-23&fins=2026-11-25&per=dia&user_id={$u->id}")->assertOk()->json('files');

        $this->assertSame([0, 0, 480], array_column($files, 'previst'));
        $this->assertSame([0, 0, 500], array_column($files, 'real'));
        $this->assertSame([0, 0, 480], array_column($files, 'computable'));
        $this->assertSame(20, $files[2]['pendent']);
        $this->assertSame(20, $files[2]['diferencia']);
        $this->assertSame(20, $files[2]['justificacions'][0]['minuts']);

        $setmana = $this->getJson("/api/v1/conteig-jornada?des=2026-11-23&fins=2026-11-25&per=setmana&user_id={$u->id}")->json('files');
        $this->assertCount(1, $setmana);
        $this->assertSame(500, $setmana[0]['real']);
        $this->getJson('/api/v1/conteig-jornada?des=2026-01-01&fins=2026-12-31')->assertStatus(422);
        $this->get("/api/v1/conteig-jornada/export?des=2026-11-23&fins=2026-11-25&user_id={$u->id}")->assertOk()->streamedContent();
    }
}
