<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Domiciliària i Ambulatòria: tipus nou, i qualsevol persona pot tenir codis postals i municipis alhora. */
class DomiAmbuTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_tipus_mixt_es_pot_desar_i_la_zona_porta_cps_i_municipis_alhora(): void
    {
        $admin = User::create(['name' => 'A', 'email' => 'a@t.local', 'password' => bcrypt('x'), 'role' => 'admin', 'active' => true]);
        $p = User::create(['name' => 'P', 'email' => 'p@t.local', 'password' => bcrypt('x'), 'role' => 'worker', 'active' => true, 'work_type' => 'AMBULATORIA']);
        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/users/{$p->id}", ['work_type' => 'DOMICILIARIA_AMBULATORIA'])->assertOk();
        $this->assertSame('DOMICILIARIA_AMBULATORIA', $p->fresh()->work_type);

        $cp = Zone::create(['name' => 'Z1', 'type' => 'CP', 'province' => 'Barcelona', 'active' => true, 'postal_codes' => ['08010'], 'municipalities' => []]);
        $mu = Zone::create(['name' => 'Z2', 'type' => 'MUNICIPALITY', 'province' => 'Barcelona', 'active' => true, 'postal_codes' => [], 'municipalities' => ['SABADELL']]);
        $cp->users()->attach($p->id, ['valid_from' => '2026-01-01']);
        $mu->users()->attach($p->id, ['valid_from' => '2026-02-01']);

        $r = $this->getJson("/api/v1/cp-assignments/active/{$p->id}")->assertOk();
        $this->assertSame(['08010'], $r->json('postal_codes_actius'));
        $this->assertSame(['SABADELL'], $r->json('municipis_actius'));
    }
}
