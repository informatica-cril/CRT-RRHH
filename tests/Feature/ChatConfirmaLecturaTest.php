<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** «Confirmar lectura»: qui envia ho demana, cada persona prem «Ho he llegit» i qui envia veu qui falta. */
class ChatConfirmaLecturaTest extends TestCase
{
    use RefreshDatabase;

    private function u(string $rol): User
    {
        return User::create(['name' => ucfirst($rol) . uniqid(), 'email' => uniqid() . '@t.local', 'password' => bcrypt('x'), 'role' => $rol, 'active' => true]);
    }

    public function test_es_demana_confirmar_es_confirma_i_qui_envia_veu_qui_falta(): void
    {
        [$admin, $a, $b] = [$this->u('admin'), $this->u('worker'), $this->u('worker')];
        $c = ChatConversation::create(['type' => 'group', 'name' => 'G', 'created_by' => $admin->id]);
        $c->users()->attach([$admin->id, $a->id, $b->id]);

        Sanctum::actingAs($admin);
        $id = $this->postJson('/api/v1/chat/messages', ['conversation_id' => $c->id, 'sender_id' => $admin->id, 'content' => 'Important', 'demana_confirmacio' => true])->assertOk()->json('id');

        Sanctum::actingAs($a);
        $m = $this->getJson("/api/v1/chat/conversations/{$c->id}/messages")->json()[0];
        $this->assertFalse($m['confirmat_per_mi']);
        $this->postJson("/api/v1/chat/messages/{$id}/confirma")->assertOk();
        $this->getJson("/api/v1/chat/messages/{$id}/confirmacions")->assertForbidden();   // només qui ho va enviar

        Sanctum::actingAs($admin);
        $m = $this->getJson("/api/v1/chat/conversations/{$c->id}/messages")->json()[0];
        $this->assertSame([1, 2], [$m['confirmacions'], $m['confirmacions_total']]);
        $r = $this->getJson("/api/v1/chat/messages/{$id}/confirmacions")->assertOk();
        $this->assertSame([$a->name], array_column($r->json('confirmats'), 'name'));
        $this->assertSame([$b->name], array_column($r->json('pendents'), 'name'));
    }

    public function test_un_missatge_normal_no_es_pot_confirmar_ni_per_qui_no_hi_es(): void
    {
        [$admin, $a, $fora] = [$this->u('admin'), $this->u('worker'), $this->u('worker')];
        $c = ChatConversation::create(['type' => 'group', 'name' => 'G', 'created_by' => $admin->id]);
        $c->users()->attach([$admin->id, $a->id]);
        Sanctum::actingAs($admin);
        $normal = $this->postJson('/api/v1/chat/messages', ['conversation_id' => $c->id, 'sender_id' => $admin->id, 'content' => 'Hola'])->json('id');
        $demana = $this->postJson('/api/v1/chat/messages', ['conversation_id' => $c->id, 'sender_id' => $admin->id, 'content' => 'Llegiu', 'demana_confirmacio' => true])->json('id');

        Sanctum::actingAs($a);
        $this->postJson("/api/v1/chat/messages/{$normal}/confirma")->assertStatus(422);
        Sanctum::actingAs($fora);
        $this->postJson("/api/v1/chat/messages/{$demana}/confirma")->assertForbidden();
    }
}
