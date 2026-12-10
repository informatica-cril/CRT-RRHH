<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «Confirmar lectura»: qui envia pot demanar que cada persona premi «Ho he llegit», i veu qui ho ha fet. Només afegeix. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('chat_messages', 'demana_confirmacio')) {
            Schema::table('chat_messages', function (Blueprint $t) {
                $t->boolean('demana_confirmacio')->default(false);
            });
        }
        if (! Schema::hasTable('chat_confirmacions')) {
            Schema::create('chat_confirmacions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->timestamp('confirmat_at')->useCurrent();
                $t->unique(['message_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_confirmacions');
        if (Schema::hasColumn('chat_messages', 'demana_confirmacio')) {
            Schema::table('chat_messages', fn (Blueprint $t) => $t->dropColumn('demana_confirmacio'));
        }
    }
};
