<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\HorariDia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Avís a RRHH quan algú entra amb més de 15 minuts de retard. */
class RetardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        HorariDia::oblida();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00:00', 'Europe/Madrid'));
    }

    private function usuari(string $rol): User
    {
        $horari = WorkSchedule::create(['name' => 'H' . uniqid(), 'total_hours_weekly' => 30,
            'days' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => '09:00', 'end' => '15:00'])->all()]);

        return User::create(['name' => 'Prova ' . $rol, 'email' => uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $rol, 'active' => true, 'work_schedule_id' => $horari->id]);
    }

    private function entrada(User $u, string $hora, ?string $sortida = null): int
    {
        return DB::table('work_logs')->insertGetId(['user_id' => $u->id, 'date' => '2026-12-07', 'start_time' => "2026-12-07 {$hora}:00",
            'end_time' => $sortida ? "2026-12-07 {$sortida}:00" : null, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function avis(): ?array
    {
        Sanctum::actingAs($this->usuari('hr'));

        return collect($this->getJson('/api/v1/notificacions')->assertOk()->json('items'))->firstWhere('tipus', 'retard');
    }

    public function test_mes_de_15_minuts_avisa_nomes_fitxar_l_entrada(): void
    {
        $this->entrada($this->usuari('worker'), '09:16');

        $this->assertStringContainsString('(16 min, 07/12)', $this->avis()['text']);
    }

    public function test_fins_a_15_minuts_no_avisa(): void
    {
        $this->entrada($this->usuari('worker'), '09:15');

        $this->assertNull($this->avis());
    }

    public function test_tornar_a_fitxar_a_mig_mati_no_es_retard(): void
    {
        $u = $this->usuari('worker');
        $this->entrada($u, '09:00', '10:00');
        $this->entrada($u, '10:40');

        $this->assertNull($this->avis());
    }

    public function test_amb_un_permis_d_hores_es_compta_des_que_s_acaba(): void
    {
        $u = $this->usuari('worker');
        $tipus = \App\Models\AbsenceType::create(['name' => 'Metge', 'code' => 'METGE']);
        \App\Models\Absence::create(['user_id' => $u->id, 'absence_type_id' => $tipus->id, 'start_date' => '2026-12-07',
            'end_date' => '2026-12-07', 'approved' => true, 'hora_inici' => '09:00', 'hora_fi' => '10:00']);
        $this->entrada($u, '10:05');

        $this->assertNull($this->avis());
    }

    public function test_un_treballador_no_rep_l_avis(): void
    {
        $u = $this->usuari('worker');
        $this->entrada($u, '09:40');
        Sanctum::actingAs($u);

        $this->assertNull(collect($this->getJson('/api/v1/notificacions')->json('items'))->firstWhere('tipus', 'retard'));
    }
}
