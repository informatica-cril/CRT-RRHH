<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Una sola decisió per fitxatge: aprovar tot o aprovar sense el temps de més. */
class AprovarAmbHoresDeMesTest extends TestCase
{
    use RefreshDatabase;

    private function usuari(string $rol): User
    {
        return User::create(['name' => ucfirst($rol), 'email' => uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $rol, 'active' => true]);
    }

    /** 09:00–13:17 amb 17 min fora d'horari (un tram) i 3 min de més sense autoritzar. */
    private function fitxatge(bool $dinsZona = true): int
    {
        $horari = \App\Models\WorkSchedule::create(['name' => 'H' . uniqid(), 'total_hours_weekly' => 20,
            'days' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => '09:00', 'end' => '13:00'])->all()]);
        $persona = $this->usuari('worker');
        $persona->update(['work_schedule_id' => $horari->id]);
        $id = DB::table('work_logs')->insertGetId([
            'user_id' => $persona->id, 'date' => '2026-11-09', 'start_time' => '2026-11-09 09:00:00',
            'end_time' => '2026-11-09 13:17:00', 'total_hours_worked' => 4.28, 'hours_worked' => 4.28, 'effective_hours' => 0,
            'extra_hours_unauthorized' => 0.05, 'hour_status' => 'extra', 'segmented' => true, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[1, '09:00', '13:00', 240, true], [2, '13:00', '13:17', 17, false]] as [$n, $ini, $fi, $min, $dins]) {
            DB::table('work_log_segments')->insert(['work_log_id' => $id, 'segment_number' => $n,
                'start_time' => "2026-11-09 $ini:00", 'end_time' => "2026-11-09 $fi:00", 'duration_minutes' => $min,
                'in_zone' => $dinsZona, 'in_schedule' => $dins, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function minutsComptats(int $id): int
    {
        return (int) DB::table('work_log_segments')->where('work_log_id', $id)->where('status', 'approved')->sum('duration_minutes');
    }

    private function aprova(int $id, array $mes = [])
    {
        return $this->postJson('/api/v1/work-logs/aprova-seleccionats', ['ids' => [$id]] + $mes);
    }

    public function test_aprovar_tot_no_deixa_res_pendent(): void
    {
        $id = $this->fitxatge();
        Sanctum::actingAs($this->usuari('hr'));

        $this->aprova($id, ['extra' => 'accepta'])->assertOk()->assertJson(['aprovats' => 1, 'no_aprovats' => []]);

        $this->assertDatabaseHas('work_logs', ['id' => $id, 'status' => 'approved', 'extra_hours_unauthorized' => 0]);
        $this->assertSame(257, $this->minutsComptats($id));
    }

    public function test_aprovar_sense_el_temps_de_mes_nomes_treu_aquells_minuts(): void
    {
        $id = $this->fitxatge();
        Sanctum::actingAs($this->usuari('hr'));

        $this->aprova($id, ['extra' => 'denega', 'motiu' => 'No calia fer aquest temps.'])->assertOk()->assertJson(['aprovats' => 1]);

        $this->assertDatabaseHas('work_logs', ['id' => $id, 'status' => 'approved', 'extra_hours_unauthorized' => 0,
            'motiu_denegacio' => 'No calia fer aquest temps.']);
        $this->assertSame(254, $this->minutsComptats($id));   // els altres 14 min fora d'horari sí que compten
    }

    public function test_sense_el_temps_de_mes_tambe_val_fora_de_zona(): void
    {
        $id = $this->fitxatge(false);
        Sanctum::actingAs($this->usuari('hr'));

        $this->aprova($id, ['extra' => 'denega', 'motiu' => 'No calia fer aquest temps.'])->assertOk();

        $this->assertSame(254, $this->minutsComptats($id));
    }

    public function test_un_treballador_no_pot_aprovar(): void
    {
        $id = $this->fitxatge();
        Sanctum::actingAs($this->usuari('worker'));

        $this->aprova($id, ['extra' => 'accepta'])->assertForbidden();
        $this->assertDatabaseHas('work_logs', ['id' => $id, 'status' => 'pending']);
    }

    public function test_sense_dir_res_de_les_hores_de_mes_queden_com_abans(): void
    {
        $id = $this->fitxatge();
        Sanctum::actingAs($this->usuari('hr'));

        $this->aprova($id)->assertOk();

        $this->assertDatabaseHas('work_logs', ['id' => $id, 'status' => 'approved', 'extra_hours_unauthorized' => 0.05]);
    }

    public function test_si_no_es_poden_acceptar_el_fitxatge_continua_pendent(): void
    {
        $id = $this->fitxatge();
        DB::table('users')->where('id', DB::table('work_logs')->where('id', $id)->value('user_id'))->update(['work_schedule_id' => null]);
        Sanctum::actingAs($this->usuari('hr'));

        $this->aprova($id, ['extra' => 'accepta'])->assertOk()->assertJson(['aprovats' => 0])->assertJsonPath('no_aprovats.0.id', $id);

        $this->assertDatabaseHas('work_logs', ['id' => $id, 'status' => 'pending', 'extra_hours_unauthorized' => 0.05]);
        $this->assertSame(0, DB::table('overtime_requests')->count());
    }

    public function test_rebutjar_no_deixa_res_per_decidir(): void
    {
        $id = $this->fitxatge();
        Sanctum::actingAs($this->usuari('hr'));

        $this->postJson('/api/v1/work-logs/rebutja-seleccionats', ['ids' => [$id], 'motiu' => 'Fitxatge erroni'])->assertOk();

        $this->assertDatabaseHas('work_logs', ['id' => $id, 'status' => 'rejected']);
        $this->postJson("/api/v1/work-logs/{$id}/accepta-hores-de-mes")->assertStatus(422);
    }
}
