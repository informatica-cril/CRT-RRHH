<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** D'on surten els minuts d'un fitxatge. */
class DesglosMinutsTest extends TestCase
{
    use RefreshDatabase;

    private function usuari(string $rol, array $mes = []): User
    {
        return User::create(['name' => ucfirst($rol), 'email' => uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $rol, 'active' => true] + $mes);
    }

    private function fitxatge(): int
    {
        $horari = WorkSchedule::create(['name' => 'H' . uniqid(), 'total_hours_weekly' => 30,
            'days' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => '09:40', 'end' => '15:40'])->all()]);

        return DB::table('work_logs')->insertGetId([
            'user_id' => $this->usuari('worker', ['work_schedule_id' => $horari->id])->id, 'date' => '2026-12-07',
            'start_time' => '2026-12-07 09:23:40', 'end_time' => '2026-12-07 15:26:10', 'total_hours_worked' => 6.04,
            'extra_hours_unauthorized' => 0.05, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_entrar_abans_i_sortir_abans_es_compensa(): void
    {
        $id = $this->fitxatge();
        Sanctum::actingAs($this->usuari('hr'));

        $this->getJson("/api/v1/work-logs/{$id}/desglos")->assertOk()->assertJson([
            'sense_horari' => false, 'horari' => ['09:40–15:40'],
            'entrada' => ['horari' => '09:40', 'fitxat' => '09:23', 'minuts' => 17],
            'sortida' => ['horari' => '15:40', 'fitxat' => '15:26', 'minuts' => -14],
            'jornada_min' => 360, 'fitxat_min' => 363, 'diferencia_min' => 3, 'per_decidir_min' => 3,
        ]);
    }

    public function test_ensenya_com_va_la_bossa(): void
    {
        $id = $this->fitxatge();
        $persona = (int) DB::table('work_logs')->where('id', $id)->value('user_id');
        \App\Services\SaldoMinuts::oblida();   // la configuració es recorda entre proves
        \App\Models\SaldoMinutsSetting::getSettings()->update(['enabled' => true, 'actiu_des' => '2026-12-01', 'tope_minuts' => 15]);
        \App\Services\SaldoMinuts::oblida();
        \App\Models\SaldoMinutsApunt::create(['user_id' => $persona, 'tipus' => 'ajust', 'date' => '2026-12-02',
            'delta_aplicat' => 4, 'saldo_despres' => 4, 'entrada_delta' => 0, 'sortida_delta' => 0, 'excedent' => 0]);
        Sanctum::actingAs($this->usuari('hr'));

        $this->getJson("/api/v1/work-logs/{$id}/desglos")->assertOk()->assertJson(['bossa' => [
            'aquest_dia' => 0, 'saldo_ara' => 4, 'tope' => 15,
            'moviments' => [['dia' => '2026-12-02', 'minuts' => 4, 'saldo' => 4, 'ajust' => true]],
        ]]);
        \App\Services\SaldoMinuts::oblida();
    }

    public function test_un_treballador_no_el_pot_demanar(): void
    {
        $id = $this->fitxatge();
        Sanctum::actingAs($this->usuari('worker'));

        $this->getJson("/api/v1/work-logs/{$id}/desglos")->assertForbidden();
    }
}
