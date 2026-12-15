<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paiements : jamais supprimés, seulement annulés avec un motif.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adherent_id')->constrained();
            $table->unsignedInteger('amount');
            $table->enum('purpose', ['contribution', 'arrieres', 'frais_initial', 'avance']);
            $table->unsignedBigInteger('call_id')->nullable();
            $table->enum('method', ['especes', 'mobile_money', 'virement']);
            $table->date('paid_on');
            $table->string('receipt_number', 20)->unique();
            $table->string('external_reference', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['adherent_id', 'paid_on']);
        });

        // Registre des mouvements : le solde se calcule à partir de ces lignes (R5), jamais saisi.
        // Montants en entiers (francs CFA) : jamais de nombre à virgule.
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adherent_id')->constrained();
            $table->date('entry_date');
            $table->enum('type', ['frais_initial', 'contribution', 'paiement', 'annulation_paiement', 'ajustement']);
            $table->string('label');
            $table->unsignedInteger('debit')->default(0);
            $table->unsignedInteger('credit')->default(0);
            $table->date('due_on')->nullable();
            $table->foreignId('call_id')->nullable()->constrained();
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->foreignId('person_id')->nullable()->constrained('persons');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['adherent_id', 'entry_date']);
        });

        // Affectation d'un crédit à une somme due (R6).
        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_entry_id')->constrained('ledger_entries')->cascadeOnDelete();
            $table->foreignId('debit_entry_id')->constrained('ledger_entries')->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->date('allocated_on');
            $table->timestamps();
            $table->index('debit_entry_id');
            $table->index('credit_entry_id');
        });

        Schema::create('call_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_id')->constrained();
            $table->foreignId('adherent_id')->constrained();
            $table->unsignedInteger('positions');
            $table->unsignedInteger('amount_due');
            $table->foreignId('ledger_entry_id')->nullable()->constrained('ledger_entries');
            $table->timestamps();
            $table->unique(['call_id', 'adherent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_lines');
        Schema::dropIfExists('allocations');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('payments');
    }
};
