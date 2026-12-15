<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Comptes de connexion : adhérents (identifiant = matricule) et comptes de gestion.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->enum('role', ['admin', 'gestionnaire', 'consultation', 'adherent']);
            $table->unsignedBigInteger('adherent_id')->nullable()->unique();
            $table->string('name');
            $table->string('login')->unique();
            $table->string('email')->nullable()->index();
            $table->string('pin_hash')->nullable();
            $table->boolean('pin_temporary')->default(false);
            $table->dateTime('pin_expires_at')->nullable();
            $table->dateTime('pin_changed_at')->nullable();
            $table->text('totp_secret')->nullable();
            $table->dateTime('totp_enabled_at')->nullable();
            $table->unsignedBigInteger('totp_last_step')->nullable();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->unsignedTinyInteger('lock_count')->default(0);
            $table->boolean('blocked_by_admin')->default(false);
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('provisional_requested_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
