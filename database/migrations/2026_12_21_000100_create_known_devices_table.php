<?php

use App\Domain\Parametres\Parametre;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Appareils mémorisés après une connexion complète (06-securite.md, 6.1) : le cookie de
        // l'appareil porte un jeton tiré au hasard, la base n'en garde que l'empreinte (SHA-256).
        Schema::create('known_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('last_used_at')->index();
            $table->timestamps();
        });

        // Valeur initiale du nouveau paramètre, pour les bases déjà installées (une base neuve
        // l'a reçue de la migration « insert_initial_data »).
        $parametre = Parametre::DureeAppareilMemoriseJours;
        if (DB::table('settings')->where('key', $parametre->value)->doesntExist()) {
            DB::table('settings')->insert([
                'key' => $parametre->value,
                'value' => $parametre->stocker($parametre->valeurInitiale()),
                'effective_from' => '2000-01-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', Parametre::DureeAppareilMemoriseJours->value)->delete();
        Schema::dropIfExists('known_devices');
    }
};
