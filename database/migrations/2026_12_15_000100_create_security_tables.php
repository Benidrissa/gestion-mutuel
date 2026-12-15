<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Codes de secours de la double vérification : 8 par compte, hachés, usage unique.
        Schema::create('recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });

        // Liens « code PIN oublié » (30 minutes) et liens d'activation (choix du premier code PIN).
        foreach (['pin_reset_tokens', 'activation_tokens'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->dateTime('expires_at');
                $table->dateTime('used_at')->nullable();
                $table->string('requested_ip_hash', 64)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activation_tokens');
        Schema::dropIfExists('pin_reset_tokens');
        Schema::dropIfExists('recovery_codes');
    }
};
