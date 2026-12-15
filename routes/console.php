<?php

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Domain\Securite\CodePin;
use App\Enums\Role;
use App\Models\User;
use App\Services\AccesService;
use App\Services\EmailService;
use App\Services\MessageService;
use App\Services\TachesQuotidiennes;
use App\Support\Journal;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

/*
 * Une seule tâche cron sur l'hébergement, chaque minute :
 *   * * * * * php /chemin/artisan schedule:run >> /dev/null 2>&1
 */
Schedule::command('mcsd:envoyer-emails')->everyMinute()->withoutOverlapping();
Schedule::command('mcsd:messages-programmes')->everyMinute()->withoutOverlapping();
Schedule::command('mcsd:taches-quotidiennes')->dailyAt('00:10')->withoutOverlapping();

Artisan::command('mcsd:envoyer-emails', function (EmailService $emails) {
    $n = $emails->envoyerLot();
    if ($n > 0) {
        $this->info("{$n} e-mail(s) envoyé(s).");
    }
})->purpose("Envoie un lot d'e-mails de la file, dans la limite de la messagerie de l'hébergement");

Artisan::command('mcsd:messages-programmes', function (MessageService $messages) {
    $n = $messages->envoyerProgrammes();
    if ($n > 0) {
        $this->info("{$n} message(s) programmé(s) envoyé(s).");
    }
})->purpose('Envoie les messages programmés dont la date est arrivée');

Artisan::command('mcsd:taches-quotidiennes', function (TachesQuotidiennes $taches) {
    $r = $taches->executer();
    $this->info("Passés actifs : {$r['actifs']} · messages : {$r['messages']} · demandes archivées : {$r['demandes_archivees']} · suspendus : {$r['suspendus']}");
})->purpose('Fin de carence, rappels et retards, archivage des demandes');

Artisan::command('mcsd:create-admin', function (Parametres $parametres) {
    $this->info("Création d'un compte administrateur principal. La double vérification sera demandée à la première connexion.");
    $nom = $this->ask('Nom affiché', 'Administrateur principal');
    $login = $this->ask('Identifiant de connexion', 'admin');
    if (User::where('login', $login)->exists()) {
        $this->error("L'identifiant « {$login} » existe déjà.");

        return 1;
    }
    $email = $this->ask('Adresse e-mail (pour le lien « code PIN oublié »)');
    $min = $parametres->entier(Parametre::PinLongueurMinGestion);
    $pin = $this->secret("Code PIN (au moins {$min} chiffres)");
    if ($erreur = CodePin::verifier((string) $pin, $min)) {
        $this->error($erreur);

        return 1;
    }
    if ($this->secret('Confirmez le code PIN') !== $pin) {
        $this->error('Les deux codes ne sont pas identiques.');

        return 1;
    }
    $user = Journal::avec('compte.cree', 'Commande mcsd:create-admin', fn () => User::create([
        'role' => Role::Admin, 'name' => $nom, 'login' => $login, 'email' => $email ?: null,
        'pin_hash' => Hash::make($pin), 'pin_changed_at' => now(), 'activated_at' => now(), 'is_active' => true,
    ]));
    $this->info("Compte « {$user->login} » créé. À la première connexion, activez la double vérification avec une application d'authentification.");

    return 0;
})->purpose('Crée le premier compte administrateur principal');

Artisan::command('mcsd:reset-2fa {login}', function (AccesService $acces, string $login) {
    $user = User::where('login', $login)->first();
    if (! $user || ! $user->estGestion()) {
        $this->error('Aucun compte de gestion avec cet identifiant.');

        return 1;
    }
    if (! $this->confirm("Réinitialiser la double vérification de « {$user->name} » ? Il devra la réactiver à sa prochaine connexion.")) {
        return 1;
    }
    $acces->reinitialiserTotp($user, null);
    $this->info('Double vérification réinitialisée (inscrit au journal).');

    return 0;
})->purpose("Commande de secours : réinitialise la double vérification d'un compte (téléphone perdu de l'administrateur)");
