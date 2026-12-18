<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** L'auditoria diu per què ha fallat un inici de sessió; la resposta a qui entra no ho revela. */
class MotiuLoginFallitTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_motiu_queda_anotat_i_la_resposta_es_la_mateixa(): void
    {
        User::factory()->create(['email' => 'actiu@prova.cat', 'password' => bcrypt('Bona-Clau-123!'), 'active' => true]);
        User::factory()->create(['email' => 'baixa@prova.cat', 'password' => bcrypt('Bona-Clau-123!'), 'active' => false]);

        $respostes = [];
        foreach (['actiu@prova.cat' => 'contrasenya incorrecta', 'baixa@prova.cat' => 'el compte està desactivat',
            'ningu@prova.cat' => 'no hi ha cap compte amb aquest correu'] as $email => $motiu) {
            $respostes[] = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'dolenta'])
                ->assertStatus(422)->json('errors.email.0');
            $log = AuditLog::where('action', 'LOGIN_FAILED')->latest('id')->first();
            $this->assertStringContainsString("Motiu: $motiu", $log->description);
            $this->assertStringNotContainsString('dolenta', $log->description);
        }
        $this->assertCount(1, array_unique($respostes), 'La resposta no ha de revelar el motiu');
    }
}
