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
    $this->info("Passés actifs : {$r['actifs']} · messages : {$r['messages']} · demandes archivées : {$r['demandes_archivees']} · suspendus : {$r['suspendus']} · fichiers de reprise supprimés : {$r['fichiers_reprise']} · appareils oubliés : {$r['appareils_oublies']}");
})->purpose('Fin de carence, rappels et retards, archivage des demandes, fichiers de reprise abandonnés, appareils mémorisés sans visite');

Artisan::command('mcsd:create-admin
    {--nom= : nom affiché}
    {--identifiant= : identifiant de connexion}
    {--email= : adresse e-mail (lien « code PIN oublié »)}
    {--code-provisoire : donne un code provisoire, à changer à la première connexion, au lieu de demander le code PIN}', function (Parametres $parametres) {
    $this->info("Création d'un compte administrateur principal. La double vérification sera demandée à la première connexion.");
    $nom = $this->option('nom') ?? $this->ask('Nom affiché', 'Administrateur principal');
    $login = $this->option('identifiant') ?? $this->ask('Identifiant de connexion', 'admin');
    if (User::where('login', $login)->exists()) {
        $this->error("L'identifiant « {$login} » existe déjà.");

        return 1;
    }
    $email = $this->option('email') ?? $this->ask('Adresse e-mail (pour le lien « code PIN oublié »)');
    $min = $parametres->entier(Parametre::PinLongueurMinGestion);

    // Code provisoire : la personne qui lance la commande ne connaîtra pas le code PIN définitif,
    // choisi par l'administrateur à sa première connexion.
    if ($this->option('code-provisoire')) {
        $longueur = max(8, $min);
        do {
            $pin = str_pad((string) random_int(0, 10 ** $longueur - 1), $longueur, '0', STR_PAD_LEFT);
        } while (CodePin::verifier($pin, $longueur) !== null);
        $heures = $parametres->entier(Parametre::DureeCodeProvisoireHeures);
        $user = Journal::avec('compte.cree', 'Commande mcsd:create-admin (code provisoire)', fn () => User::create([
            'role' => Role::Admin, 'name' => $nom, 'login' => $login, 'email' => $email ? mb_strtolower($email) : null,
            'pin_hash' => Hash::make($pin), 'pin_temporary' => true, 'pin_expires_at' => now()->addHours($heures),
            'activated_at' => now(), 'is_active' => true,
        ]));
        $this->info("Compte « {$user->login} » créé. Code provisoire, valable {$heures} heures, à remettre en main propre :");
        $this->line($pin);
        $this->info("À la première connexion : choisir son code PIN, puis activer la double vérification avec une application d'authentification.");

        return 0;
    }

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

Schedule::command('mcsd:sauvegarder')->dailyAt('02:00')->withoutOverlapping();

Artisan::command('mcsd:sauvegarder', function (App\Services\SauvegardeService $sauvegardes) {
    $nom = $sauvegardes->sauvegarder();
    $purgees = $sauvegardes->purger();
    $this->info("Sauvegarde créée : storage/app/private/sauvegardes/{$nom}".($purgees ? " ({$purgees} ancienne(s) supprimée(s))" : ''));
})->purpose('Sauvegarde la base (fichier compressé non public, conservé 30 jours)');

Artisan::command('mcsd:restaurer {fichier} {--force : vide d\'abord les tables (base non vide)}', function (App\Services\SauvegardeService $sauvegardes, string $fichier) {
    if ($this->option('force') && ! $this->confirm('Toutes les données actuelles seront remplacées par la sauvegarde. Continuer ?')) {
        return 1;
    }
    $comptes = $sauvegardes->restaurer($fichier, (bool) $this->option('force'));
    $this->info('Restauration terminée : '.array_sum($comptes).' lignes ('.($comptes['adherents'] ?? 0).' adhérents).');

    return 0;
})->purpose('Restaure une sauvegarde sur une base vide (après php artisan migrate)');

Artisan::command('mcsd:importer {type : classeur (modèle Excel .xlsx), adherents ou personnes (fichiers CSV)} {fichier} {--essai : vérifier le fichier sans rien enregistrer}', function (App\Services\ImportService $import, string $type, string $fichier) {
    $essai = (bool) $this->option('essai');
    $rapport = match ($type) {
        'classeur' => $import->classeur($fichier, $essai),
        'adherents' => $import->adherents($fichier, $essai),
        'personnes' => $import->personnes($fichier, $essai),
        default => null,
    };
    if ($rapport === null) {
        $this->error('Type inconnu : classeur, adherents ou personnes.');

        return 1;
    }
    foreach ($rapport->avertissements as $a) {
        $this->warn('À vérifier — '.App\Services\RapportImport::texte($a));
    }
    foreach ($rapport->erreurs as $e) {
        $this->error(App\Services\RapportImport::texte($e));
    }
    if ($rapport->erreurs !== []) {
        $this->warn('Rien n\'a été enregistré. Corrigez le fichier puis relancez.');

        return 1;
    }
    $this->info($essai ? "Fichier correct : {$rapport->resume()} prêts à importer." : "Import terminé : {$rapport->resume()}.");

    return 0;
})->purpose('Reprise des données (P22) : importe le classeur Excel du modèle, ou des adhérents ou personnes depuis un fichier CSV');

Artisan::command('mcsd:modele-reprise {fichier=docs/modele-reprise-mcsd.xlsx}', function (App\Services\ModeleImport $modele, string $fichier) {
    file_put_contents($fichier, $modele->contenu());
    $this->info("Modèle de reprise des données écrit dans {$fichier}.");
})->purpose('Écrit le modèle Excel de la reprise des données (le même que sur l\'écran Reprise des données)');

Artisan::command('mcsd:acces-demo', function () {
    if (app()->isProduction()) {
        $this->error('Commande réservée à la démonstration : interdite en production.');

        return 1;
    }
    // Codes provisoires aléatoires pour les comptes de démonstration (les codes des données fictives
    // sont connus) : chacun doit être changé à la première connexion, puis la double vérification
    // est activée par la personne qui se connecte.
    $comptes = User::whereIn('login', ['admin', 'gestionnaire', 'tresorier', 'MCSD-0001'])->get();
    foreach ($comptes as $user) {
        $longueur = $user->estGestion() ? 8 : 6;
        do {
            $code = str_pad((string) random_int(0, 10 ** $longueur - 1), $longueur, '0', STR_PAD_LEFT);
        } while (CodePin::verifier($code, $longueur) !== null);
        Journal::avec('acces.code_provisoire', 'Accès de démonstration (mcsd:acces-demo)', fn () => $user->forceFill([
            'pin_hash' => Hash::make($code), 'pin_temporary' => true, 'pin_expires_at' => now()->addDays(7),
            'failed_attempts' => 0, 'lock_count' => 0, 'locked_until' => null, 'blocked_by_admin' => false,
            'totp_secret' => null, 'totp_enabled_at' => null, 'totp_last_step' => null,
        ])->save());
        $user->recoveryCodes()->delete();
        $this->line(str_pad($user->login, 14).' '.str_pad($user->role->libelle(), 26).' '.$code);
    }
    $this->info('Codes provisoires valables 7 jours, à changer à la première connexion.');

    return 0;
})->purpose('Démonstration seulement : donne un code provisoire aléatoire aux comptes de démonstration');
