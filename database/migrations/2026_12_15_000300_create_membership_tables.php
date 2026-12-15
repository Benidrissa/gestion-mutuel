<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Demandes d'adhésion en ligne (R11) : une demande n'est pas une adhésion.
        Schema::create('membership_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->enum('status', ['nouvelle', 'a_completer', 'validee', 'refusee', 'archivee'])->default('nouvelle');
            $table->string('phone', 20)->index();
            $table->json('data');
            $table->text('missing_note')->nullable();
            $table->enum('missing_notified_by', ['telephone', 'email'])->nullable();
            $table->enum('refusal_reason', ['doublon', 'inverifiable', 'non_serieuse', 'autre'])->nullable();
            $table->text('internal_comment')->nullable();
            $table->json('checks')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->dateTime('handled_at')->nullable();
            $table->unsignedBigInteger('adherent_id')->nullable()->index();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('adherents', function (Blueprint $table) {
            $table->id();
            $table->string('matricule', 20)->unique();
            $table->string('last_name');
            $table->string('first_names');
            $table->date('birth_date')->nullable();
            $table->enum('sex', ['F', 'M'])->nullable();
            $table->string('neighbourhood')->nullable();
            $table->string('email')->nullable();
            $table->date('joined_on');
            $table->enum('status', ['frais_initial_du', 'en_carence', 'actif', 'suspendu', 'decede', 'parti'])->default('frais_initial_du');
            $table->date('status_since')->nullable();
            $table->date('initial_fee_paid_on')->nullable();
            $table->date('waiting_ends_on')->nullable();
            $table->unsignedBigInteger('request_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index('status');
            $table->index(['last_name', 'first_names']);
        });

        Schema::create('adherent_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adherent_id')->constrained();
            $table->string('old_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->date('effective_on');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['adherent_id', 'effective_on']);
        });

        // Téléphones avec historique : on n'écrase jamais un numéro, on le remplace.
        Schema::create('phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adherent_id')->constrained();
            $table->string('number', 20)->index();
            $table->enum('kind', ['principal', 'second']);
            $table->string('owner_label')->nullable();
            $table->boolean('is_current')->default(true);
            $table->date('confirmed_on')->nullable();
            $table->date('replaced_on')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['adherent_id', 'kind', 'is_current']);
        });

        // Personnes déclarées : chaque personne active, adhérent principal compris, est une position.
        Schema::create('persons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adherent_id')->constrained();
            $table->enum('relation', ['principal', 'conjoint', 'enfant', 'autre']);
            $table->string('relation_detail')->nullable();
            $table->boolean('is_nuclear_family')->default(false);
            $table->string('last_name');
            $table->string('first_names')->nullable();
            $table->date('birth_date')->nullable();
            $table->enum('sex', ['F', 'M'])->nullable();
            $table->date('declared_on');
            $table->boolean('at_adhesion')->default(false);
            $table->unsignedBigInteger('fee_entry_id')->nullable();
            $table->date('initial_fee_paid_on')->nullable();
            $table->date('waiting_ends_on')->nullable();
            $table->enum('status', ['active', 'decedee', 'retiree'])->default('active');
            $table->date('status_on')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['adherent_id', 'status']);
            $table->index(['last_name', 'birth_date']);
        });

        // Ayants droit avec historique (valid_from / valid_to).
        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adherent_id')->constrained();
            $table->string('name');
            $table->string('relation');
            $table->string('phone', 20)->nullable();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['adherent_id', 'valid_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiaries');
        Schema::dropIfExists('persons');
        Schema::dropIfExists('phones');
        Schema::dropIfExists('adherent_status_history');
        Schema::dropIfExists('adherents');
        Schema::dropIfExists('membership_requests');
    }
};
