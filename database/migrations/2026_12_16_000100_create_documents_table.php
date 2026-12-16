<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Documents à télécharger (statuts, règlement intérieur, procès-verbaux…), déposés par
        // l'administrateur. Le fichier est rangé hors du dossier public (storage/app/private/documents)
        // et servi par l'application, qui vérifie qui peut le télécharger. Rien n'est supprimé :
        // un document se retire (visibility = retire) et reste dans l'historique.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->string('visibility', 16); // public | adherents | retire
            $table->string('file_path');
            $table->string('file_extension', 8);
            $table->unsignedInteger('file_size');
            $table->string('original_name')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['visibility', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
