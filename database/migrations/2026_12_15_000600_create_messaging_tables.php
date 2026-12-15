<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->text('body_template');
            $table->enum('audience', ['un_adherent', 'actifs', 'en_retard', 'appel_non_paye', 'en_carence']);
            $table->unsignedBigInteger('target_adherent_id')->nullable();
            $table->enum('channel', ['espace', 'espace_email']);
            $table->string('automatic_type', 32)->nullable();
            $table->unsignedBigInteger('call_id')->nullable();
            $table->enum('status', ['programme', 'envoye'])->default('envoye');
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('message_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('adherent_id')->constrained();
            $table->string('rendered_subject');
            $table->text('rendered_body');
            $table->dateTime('read_at')->nullable();
            $table->enum('email_status', ['sans_email', 'a_envoyer', 'envoye', 'echec']);
            $table->dateTime('emailed_at')->nullable();
            $table->timestamps();
            $table->index(['adherent_id', 'read_at']);
        });

        // File d'envoi des e-mails par lots, selon la limite de la messagerie de l'hébergement.
        // priority : 1 = transactionnel (lien de code PIN, activation), 5 = messages groupés.
        Schema::create('email_queue', function (Blueprint $table) {
            $table->id();
            $table->string('to_address');
            $table->string('subject');
            $table->text('body');
            $table->unsignedTinyInteger('priority')->default(5);
            $table->unsignedBigInteger('message_recipient_id')->nullable();
            $table->enum('status', ['a_envoyer', 'envoye', 'echec'])->default('a_envoyer');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->dateTime('available_at');
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'priority', 'available_at']);
            $table->index('sent_at');
        });

        Schema::create('automatic_message_settings', function (Blueprint $table) {
            $table->string('type', 32)->primary();
            $table->boolean('is_enabled')->default(true);
            $table->string('subject');
            $table->text('template');
            $table->unsignedSmallInteger('days_before')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automatic_message_settings');
        Schema::dropIfExists('email_queue');
        Schema::dropIfExists('message_recipients');
        Schema::dropIfExists('messages');
    }
};
