<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkLog;
use App\Support\CentreIp;
use App\Support\DispositiuInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** «Origen dels fitxatges» i auditoria: des d'on i amb quin dispositiu fitxa cada persona. */
class OrigenFitxatgesTest extends TestCase
{
    use RefreshDatabase;

    private const MOBIL = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.7 Mobile/15E148 Safari/604.1';
    private const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        config(['centres.ips' => ['Centre Nord' => ['192.168.1.'], 'Centre Sud' => ['192.168.6.']]]);
    }

    private function fitxa(User $u, string $moment, string $ip, string $ua, ?bool $ubi): AuditLog
    {
        return AuditLog::create(['user_id' => $u->id, 'action' => "FITXATGE_$moment", 'entity_type' => 'work_log',
            'description' => 'x', 'ip_address' => $ip, 'user_agent' => $ua, 'ubicacio' => $ubi]);
    }

    private function dades(): array
    {
        $a = User::factory()->create(['role' => 'worker', 'work_type' => 'DOMICILIARIA', 'name' => 'Anna Prova']);
        $b = User::factory()->create(['role' => 'worker', 'work_type' => 'AMBULATORIA', 'name' => 'Berta Prova']);
        $this->fitxa($a, 'ENTRADA', '90.1.2.3', self::MOBIL, true);
        $this->fitxa($a, 'SORTIDA', '90.1.2.3', self::PC, false);
        $this->fitxa($b, 'ENTRADA', '192.168.1.50', self::PC, true);
        AuditLog::create(['user_id' => $b->id, 'action' => 'LOGIN', 'entity_type' => 'auth']); // no és un fitxatge

        return [$a, $b];
    }

    public function test_parser_de_dispositiu_i_centre_per_ip(): void
    {
        $d = DispositiuInfo::analitza(self::MOBIL);
        $this->assertSame(['Apple', 'iPhone', 'mòbil'], [$d['marca'], $d['model'], $d['tipus']]);
        $this->assertSame('Chrome 122', DispositiuInfo::analitza(self::PC)['navegador']);

        $this->assertSame('Centre Nord', CentreIp::de('192.168.1.111'));
        $this->assertSame('Centre Sud', CentreIp::de('192.168.6.33'));
        $this->assertSame('Fora dels centres', CentreIp::de('84.1.1.1'));
        $this->assertStringContainsString('Xarxa interna', CentreIp::de('192.168.9.9'));
        $this->assertNull(CentreIp::de(null));
    }

    public function test_sense_centres_configurats_tot_surt_fora_dels_centres(): void
    {
        config(['centres.ips' => []]);
        $this->assertSame('Fora dels centres', CentreIp::de('84.1.1.1'));
    }

    public function test_admin_i_rrhh_hi_accedeixen_i_un_treballador_no(): void
    {
        $this->dades();
        foreach (['admin' => 200, 'hr' => 200, 'worker' => 403] as $rol => $codi) {
            Sanctum::actingAs(User::factory()->create(['role' => $rol]));
            $this->getJson('/api/v1/origen-fitxatges')->assertStatus($codi);
            $this->getJson('/api/v1/origen-fitxatges/resum')->assertStatus($codi);
            $this->getJson('/api/v1/origen-fitxatges/dispositius')->assertStatus($codi);
        }
    }

    public function test_l_auditoria_completa_continua_nomes_per_a_admin(): void
    {
        $this->dades();
        Sanctum::actingAs(User::factory()->create(['role' => 'hr']));
        $this->getJson('/api/v1/audit-logs')->assertStatus(403);
        $this->getJson('/api/v1/audit-logs/resum')->assertStatus(403);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/v1/audit-logs/resum')->assertOk()->assertJsonStructure(['total', 'sense_ubicacio', 'permis_denegat', 'centres']);
    }

    public function test_el_registre_nomes_te_fitxatges_amb_centre_i_dispositiu(): void
    {
        $this->dades();
        Sanctum::actingAs(User::factory()->create(['role' => 'hr']));

        $r = $this->getJson('/api/v1/origen-fitxatges')->assertOk();
        $this->assertCount(3, $r->json('data'), 'El LOGIN no compta');
        $nord = collect($r->json('data'))->firstWhere('ip_address', '192.168.1.50');
        $this->assertSame('Centre Nord', $nord['centre']);
        $this->assertSame('Chrome 122', $nord['dispositiu']['navegador']);
        $this->assertSame('Berta Prova', $nord['user']['name']);
    }

    public function test_filtres_i_resum_per_persona(): void
    {
        [$a] = $this->dades();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->assertCount(2, $this->getJson('/api/v1/origen-fitxatges?user_id=' . $a->id)->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/origen-fitxatges?ubicacio=sense')->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/origen-fitxatges?centre=' . urlencode('Centre Nord'))->json('data'));
        $this->assertCount(2, $this->getJson('/api/v1/origen-fitxatges?centre=' . urlencode('Fora dels centres'))->json('data'));
        $this->assertCount(2, $this->getJson('/api/v1/origen-fitxatges?moment=ENTRADA')->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/origen-fitxatges?q=Berta')->json('data'));
    }

    public function test_filtre_per_departament(): void
    {
        [$a, $b] = $this->dades();
        $dep = \App\Models\Department::create(['code' => 'PROVA', 'name' => 'Departament de prova', 'service' => 'x', 'modality' => 'y', 'sort' => 99]);
        $a->departments()->attach($dep->id);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        foreach (['/api/v1/origen-fitxatges', '/api/v1/audit-logs'] as $ruta) {
            $r = $this->getJson("$ruta?departament_id={$dep->id}")->assertOk();
            $this->assertNotEmpty($r->json('data'));
            $this->assertSame([$a->id], collect($r->json('data'))->pluck('user_id')->unique()->values()->all(), $ruta);
        }
        $resum = $this->getJson("/api/v1/origen-fitxatges/resum?departament_id={$dep->id}")->assertOk();
        $this->assertSame(2, $resum->json('total'));
        $this->assertContains('Departament de prova', array_column($resum->json('departaments'), 'name'));

        foreach (['/api/v1/origen-fitxatges/export', '/api/v1/audit-logs/export'] as $ruta) {
            $csv = $this->get("$ruta?departament_id={$dep->id}")->assertOk()->streamedContent();
            $this->assertStringContainsString('Departament de prova', $csv, $ruta);
            $this->assertStringNotContainsString('Berta Prova', $csv, $ruta);
        }
    }

    public function test_resum_per_persona(): void
    {
        $this->dades();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $r = $this->getJson('/api/v1/origen-fitxatges/resum')->assertOk()->json();
        $this->assertSame([3, 2, 1, 2], [$r['total'], $r['persones_n'], $r['sense_ubicacio'], $r['fora_centres']]);
        $anna = collect($r['persones'])->firstWhere('name', 'Anna Prova');
        $this->assertSame([2, 1], [$anna['total'], $anna['sense_ubicacio']]);
        $this->assertSame('Fora dels centres', $anna['ultim_centre']);
    }

    public function test_exportacio_csv_queda_registrada(): void
    {
        $this->dades();
        Sanctum::actingAs(User::factory()->create(['role' => 'hr']));

        $csv = $this->get('/api/v1/origen-fitxatges/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Anna Prova', $csv);
        $this->assertStringContainsString('Centre Nord', $csv);
        $this->assertSame(1, AuditLog::where('action', 'EXPORT_ORIGEN_FITXATGES')->count());
    }

    public function test_llista_de_dispositius_agrupa_per_aparell_i_diu_qui_els_fa_servir(): void
    {
        [$a, $b] = $this->dades();
        $this->fitxa($b, 'ENTRADA', '84.2.2.2', self::MOBIL, true);
        Sanctum::actingAs(User::factory()->create(['role' => 'hr']));

        $r = $this->getJson('/api/v1/origen-fitxatges/dispositius')->assertOk()->json();
        $iphone = collect($r['dispositius'])->firstWhere('dispositiu', 'Apple iPhone');
        $this->assertSame(2, $iphone['registres']);
        $this->assertEqualsCanonicalizing(['Anna Prova', 'Berta Prova'], array_column($iphone['persones'], 'name'));
        $this->assertContains('ordinador', $r['tipus']);
    }

    public function test_es_desa_l_estat_del_permis_d_ubicacio_i_avisa_si_esta_denegat(): void
    {
        $w = User::factory()->create(['role' => 'worker', 'work_type' => 'AMBULATORIA', 'password' => 'Secret-123456', 'active' => true, 'name' => 'Dora Prova']);
        $this->postJson('/api/v1/auth/login', ['email' => $w->email, 'password' => 'Secret-123456', 'perm_ubicacio' => 'denied'])->assertOk();
        $this->assertSame('denied', AuditLog::where('user_id', $w->id)->where('action', 'LOGIN')->value('permis_ubicacio'));
        // Un sol login no ha de comptar vàries vegades: el permís només es desa a LOGIN i fitxatges
        $this->assertSame(1, AuditLog::where('permis_ubicacio', 'denied')->count());

        $w2 = User::factory()->create(['role' => 'worker', 'work_type' => 'AMBULATORIA', 'password' => 'Secret-123456', 'active' => true]);
        $this->postJson('/api/v1/auth/login', ['email' => $w2->email, 'password' => 'Secret-123456', 'perm_ubicacio' => '<b>x</b>'])->assertOk();
        $this->assertNull(AuditLog::where('user_id', $w2->id)->where('action', 'LOGIN')->value('permis_ubicacio'));

        Sanctum::actingAs(User::factory()->create(['role' => 'hr']));
        $avis = collect($this->getJson('/api/v1/notificacions')->assertOk()->json('items'))->firstWhere('tipus', 'ubicacio');
        $this->assertNotNull($avis);
        $this->assertStringContainsString('Dora Prova', $avis['text']);

        // Si després ho reactiva, l'avís desapareix (compta l'últim estat de cada persona)
        AuditLog::create(['user_id' => $w->id, 'action' => 'LOGIN', 'entity_type' => 'auth', 'permis_ubicacio' => 'granted']);
        $this->assertNull(collect($this->getJson('/api/v1/notificacions')->json('items'))->firstWhere('tipus', 'ubicacio'));

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->assertSame(1, $this->getJson('/api/v1/audit-logs/resum')->json('permis_denegat'));
        $this->assertCount(1, $this->getJson('/api/v1/audit-logs?permis=denied')->json('data'));
    }

    public function test_cada_entrada_correcta_queda_a_l_auditoria(): void
    {
        $w = User::factory()->create(['role' => 'worker', 'work_type' => 'AMBULATORIA', 'password' => 'Secret-123456', 'active' => true]);
        $this->withHeaders(['User-Agent' => self::PC])->postJson('/api/v1/auth/login', ['email' => $w->email, 'password' => 'Secret-123456'])->assertOk();
        $l = AuditLog::where('user_id', $w->id)->where('action', 'LOGIN')->firstOrFail();
        $this->assertSame('Chrome 122', $l->dispositiu['navegador']);
    }

    public function test_el_fitxatge_queda_a_l_auditoria_amb_ubicacio_i_enllac_al_fitxatge(): void
    {
        $u = User::factory()->create(['role' => 'worker', 'work_type' => 'AMBULATORIA']);
        Sanctum::actingAs($u);
        $this->postJson('/api/v1/work-logs', ['user_id' => $u->id, 'date' => '2026-12-16', 'start_time' => '2026-12-16 08:00:00',
            'start_location_lat' => 41.39, 'start_location_lng' => 2.17])->assertCreated();
        $entrada = AuditLog::where('user_id', $u->id)->where('action', 'FITXATGE_ENTRADA')->firstOrFail();
        $this->assertTrue($entrada->ubicacio);
        $this->assertSame((int) WorkLog::where('user_id', $u->id)->value('id'), (int) $entrada->entity_id);

        $u2 = User::factory()->create(['role' => 'worker', 'work_type' => 'AMBULATORIA']);
        Sanctum::actingAs($u2);
        $this->postJson('/api/v1/work-logs', ['user_id' => $u2->id, 'date' => '2026-12-16', 'start_time' => '2026-12-16 08:00:00',
            'gps_error' => 'denied', 'justificacio' => 'El GPS no funciona i he de fitxar igualment'])->assertCreated();
        $sense = AuditLog::where('user_id', $u2->id)->where('action', 'FITXATGE_ENTRADA')->firstOrFail();
        $this->assertFalse($sense->ubicacio);
        $this->assertStringContainsString('denegada', $sense->description);
    }
}
