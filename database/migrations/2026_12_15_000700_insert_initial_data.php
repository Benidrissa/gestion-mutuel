<?php

use App\Domain\Parametres\Parametre;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Valeurs initiales : paramètres (R12), modèles des messages automatiques, textes du site.
 * Faites partie du schéma pour qu'une base neuve (production comprise) soit utilisable.
 */
return new class extends Migration
{
    public function up(): void
    {
        $maintenant = now();

        foreach (Parametre::cases() as $parametre) {
            DB::table('settings')->insert([
                'key' => $parametre->value,
                'value' => $parametre->stocker($parametre->valeurInitiale()),
                'effective_from' => '2000-01-01',
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        }

        $messages = [
            ['lancement_appel', null, 'Appel de contribution {appel}',
                "Bonjour {nom}, un appel de contribution a été lancé le {date_lancement}. Votre part : {montant_du} ({positions} × {montant_par_position}). Reste à payer : {reste_a_payer} avant le {date_limite}. Votre solde : {solde}. Merci de votre solidarité."],
            ['rappel_avant_echeance', 3, 'Rappel : {jours_restants} jours pour payer',
                "Bonjour {nom}, il vous reste {jours_restants} jours pour régler {reste_a_payer} au titre de l'appel {appel}, avant le {date_limite}."],
            ['retard', null, 'Contribution en retard',
                "Bonjour {nom}, la date limite de l'appel {appel} est passée. Il reste {reste_a_payer} à régler. Vos arriérés : {arrieres}. Merci de passer voir le gestionnaire."],
            ['paiement_recu', null, 'Paiement reçu',
                "Bonjour {nom}, nous avons reçu {montant_paiement} le {date_paiement} (reçu {recu}). Votre solde : {solde}."],
            ['fin_carence', null, 'Vous êtes membre actif',
                "Bonjour {nom}, votre période de carence s'est terminée le {date_fin_carence}. Vous êtes désormais membre actif de la mutuelle."],
            ['changement_statut', null, 'Changement de statut',
                "Bonjour {nom}, votre statut dans la mutuelle est désormais : {statut} (depuis le {date_statut})."],
            ['code_pin_modifie', null, 'Votre code PIN a été modifié',
                "Bonjour {nom}, le code PIN de votre compte a été modifié le {date_heure}. Si vous n'êtes pas l'auteur de ce changement, contactez tout de suite l'administrateur."],
        ];
        foreach ($messages as [$type, $jours, $objet, $texte]) {
            DB::table('automatic_message_settings')->insert([
                'type' => $type,
                'is_enabled' => true,
                'subject' => $objet,
                'template' => $texte,
                'days_before' => $jours,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        }

        // Textes fictifs entre crochets en attendant les vrais (P15). Placeholders possibles :
        // {appui}, {frais_par_personne}, {forfait_famille}, {carence}, {delai}.
        $textes = [
            ['accroche', 'Accroche', 'Ensemble, nous soutenons financièrement chaque membre qui traverse un deuil.'],
            ['histoire', 'Notre histoire', "[Année] | Création de la mutuelle | [Qui a fondé la mutuelle, où, et pourquoi.]\n[Année] | [Étape importante] | [Par exemple : adoption du règlement intérieur, premier appui versé.]\n[Année] | [Étape importante] | [Par exemple : nombre d'adhérents atteint, nouveau bureau élu.]\n2026 | Lancement du site et de l'espace membre | Chaque adhérent peut suivre en ligne ses personnes déclarées, son solde et ses contributions."],
            ['objectifs', 'Nos objectifs', "Soutenir dans le deuil | Verser un appui financier de {appui} à l'adhérent principal qui perd une personne déclarée, ou à son ayant droit s'il décède.\nVivre la solidarité | Répartir l'effort entre tous les membres : chacun contribue selon le nombre de personnes qu'il a déclarées.\nAgir pour le développement | [Objectif à préciser à partir du règlement intérieur.]"],
            ['contact_adresse', 'Adresse', '[Adresse du siège]'],
            ['contact_telephone', 'Téléphone', '[Numéro de téléphone]'],
            ['contact_email', 'E-mail', '[Adresse e-mail]'],
            ['contact_permanence', 'Permanence', '[Jours et heures]'],
            ['comment_payer', 'Comment payer ?', 'Réglez votre contribution auprès du gestionnaire. Il enregistre votre paiement et votre solde se met à jour ici. [Modes de paiement à préciser]'],
            ['donnees_personnelles', 'Données personnelles', "[Texte à fournir par la mutuelle : quelles données sont collectées (identité, téléphone, e-mail facultatif, quartier, personnes déclarées, ayant droit), pourquoi, qui y a accès, combien de temps elles sont gardées, et comment demander leur correction.]"],
        ];
        foreach ($textes as [$cle, $titre, $texte]) {
            DB::table('site_contents')->insert([
                'key' => $cle,
                'title' => $titre,
                'body' => $texte,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('site_contents')->delete();
        DB::table('automatic_message_settings')->delete();
        DB::table('settings')->delete();
    }
};
