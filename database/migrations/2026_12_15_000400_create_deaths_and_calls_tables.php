<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deaths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('persons');
            $table->foreignId('adherent_id')->constrained();
            $table->date('died_on');
            $table->string('document_path')->nullable();
            $table->json('eligibility');
            $table->enum('decision', ['eligible', 'en_attente', 'accorde_par_admin', 'refuse']);
            $table->string('decision_reason', 500)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->enum('beneficiary_type', ['adherent', 'ayant_droit']);
            $table->string('beneficiary_name');
            $table->unsignedInteger('support_amount');
            $table->date('paid_on')->nullable();
            $table->enum('payment_method', ['especes', 'mobile_money', 'virement'])->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // Appels de contribution (R4) : un par décès (index unique sur death_id).
        Schema::create('calls', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('death_id')->unique()->constrained();
            $table->unsignedInteger('amount_per_position');
            $table->date('launched_on');
            $table->date('due_on');
            $table->unsignedInteger('positions_total');
            $table->unsignedInteger('expected_total');
            $table->enum('status', ['en_cours', 'clos'])->default('en_cours');
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calls');
        Schema::dropIfExists('deaths');
    }
};
