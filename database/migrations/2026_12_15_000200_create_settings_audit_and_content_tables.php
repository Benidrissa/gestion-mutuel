<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paramètres datés (R12) : plusieurs lignes par clé, la valeur applicable à une date
        // est celle dont effective_from est la plus récente sans dépasser cette date.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->string('value');
            $table->date('effective_from');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['key', 'effective_from']);
        });

        // Journal de toutes les saisies des comptes de gestion (qui, quand, quoi, avant, après).
        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('action', 64);
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 64)->nullable(); // texte : certaines clés ne sont pas des nombres
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->dateTime('created_at')->index();
            $table->index(['subject_type', 'subject_id']);
        });

        // Compteurs : matricules, références de demandes, d'appels et de reçus. Jamais réutilisés.
        Schema::create('sequences', function (Blueprint $table) {
            $table->string('name', 32)->primary();
            $table->unsignedInteger('value')->default(0);
        });

        Schema::create('site_contents', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('title');
            $table->text('body');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('board_members', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role_title');
            $table->string('photo_path')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_members');
        Schema::dropIfExists('site_contents');
        Schema::dropIfExists('sequences');
        Schema::dropIfExists('audit_log');
        Schema::dropIfExists('settings');
    }
};
