<?php

namespace App\Support;

use App\Enums\StatutAdherent;
use App\Models\Adherent;
use App\Models\AuditLog;
use App\Models\Call;
use App\Models\Death;
use App\Models\Document;
use App\Models\MembershipRequest;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Setting;
use App\Models\User;

/** Phrases lisibles pour les lignes du journal (tableau de bord, journal des saisies). */
class LibellesJournal
{
    /** Actions métier affichées dans « Dernières opérations ». */
    public const METIER = [
        'adhesion.creee', 'paiement.enregistre', 'paiement.annule', 'adherent.statut_change', 'appel.lance', 'appel.cloture',
        'deces.declare', 'deces.decision', 'appui.verse', 'demande.a_completer', 'demande.refusee', 'message.envoye',
        'message.programme', 'parametre.modifie', 'personne.ajoutee', 'personne.retiree', 'export.adherents',
        'acces.code_provisoire', 'acces.debloque', 'acces.totp_reinitialise', 'compte.cree', 'contenu.modifie',
        'chiffres.modifies', 'document.ajoute', 'document.modifie',
        'import.classeur', 'import.adherents', 'import.personnes',
    ];

    public static function operation(AuditLog $l): string
    {
        $n = $l->new_values ?? [];

        return match ($l->action) {
            'adhesion.creee' => 'Nouvelle adhésion ('.($n['positions'] ?? '?').' positions)',
            'paiement.enregistre' => 'Paiement '.fcfa((int) ($n['montant'] ?? 0)),
            'paiement.annule' => 'Paiement annulé',
            'adherent.statut_change' => 'Statut changé : '.(isset($n['status']) ? StatutAdherent::from($n['status'])->libelle() : '?'),
            'appel.lance' => 'Appel '.($n['reference'] ?? '').' lancé',
            'appel.cloture' => 'Appel '.($n['reference'] ?? '').' clôturé',
            'deces.declare' => 'Décès déclaré',
            'deces.decision' => 'Décision sur un appui',
            'appui.verse' => 'Appui versé '.fcfa((int) ($n['montant'] ?? 0)),
            'demande.a_completer' => 'Demande à compléter',
            'demande.refusee' => 'Demande refusée',
            'message.envoye' => 'Message envoyé : '.($n['objet'] ?? ''),
            'message.programme' => 'Message programmé : '.($n['objet'] ?? ''),
            'parametre.modifie' => 'Paramètre modifié : '.($n['libelle'] ?? ''),
            'personne.ajoutee' => 'Personne ajoutée : '.($n['nom'] ?? ''),
            'personne.retiree' => 'Personne retirée',
            'export.adherents' => 'Export des adhérents',
            'import.classeur', 'import.adherents', 'import.personnes' => 'Reprise des données : '.self::reprise($n),
            'acces.code_provisoire' => 'Code PIN provisoire généré',
            'acces.debloque' => 'Accès débloqué',
            'acces.totp_reinitialise' => 'Double vérification réinitialisée',
            'acces.bloque' => 'Accès bloqué (essais erronés)',
            'acces.pin_modifie' => 'Code PIN modifié',
            'acces.appareil_memorise' => 'Appareil mémorisé (reste connecté)',
            'acces.totp_active' => 'Double vérification activée',
            'adherent.consulte' => 'Fiche consultée',
            'compte.cree' => 'Compte de gestion créé',
            'contenu.modifie' => 'Texte du site modifié',
            'chiffres.modifies' => 'Chiffres clés du site modifiés',
            'document.ajoute' => 'Document mis en ligne : '.($n['titre'] ?? ''),
            'document.modifie' => 'Document modifié : '.($n['titre'] ?? ''),
            default => $l->action,
        };
    }

    /** « 12 adhérents et 30 personnes » ; « 12 lignes » pour un import fait avant le classeur Excel. */
    private static function reprise(array $n): string
    {
        if (isset($n['lignes'])) {
            return pluriel((int) $n['lignes'], 'ligne');
        }
        $parties = array_filter([
            ($n['adherents'] ?? 0) > 0 ? pluriel((int) $n['adherents'], 'adhérent') : null,
            ($n['personnes'] ?? 0) > 0 ? pluriel((int) $n['personnes'], 'personne') : null,
        ]);

        return $parties === [] ? 'aucune ligne' : implode(' et ', $parties);
    }

    public static function concerne(AuditLog $l): string
    {
        if (! $l->subject_type || ! $l->subject_id) {
            return in_array($l->action, ['message.envoye', 'import.classeur', 'import.adherents', 'import.personnes'], true) ? 'Plusieurs adhérents' : '—';
        }

        return match ($l->subject_type) {
            'adherent' => ($a = Adherent::find($l->subject_id)) ? $a->nom_complet.' ('.$a->matricule.')' : '—',
            'payment' => ($p = Payment::with('adherent')->find($l->subject_id)) ? $p->adherent->nom_complet.' · '.$p->receipt_number : '—',
            'person' => ($p = Person::find($l->subject_id)) ? $p->nom_complet : '—',
            'death' => ($d = Death::with('person')->find($l->subject_id)) ? $d->person->nom_complet : '—',
            'call' => ($c = Call::find($l->subject_id)) ? 'Tous les adhérents concernés ('.$c->reference.')' : '—',
            'membership_request' => ($d = MembershipRequest::find($l->subject_id)) ? $d->reference : '—',
            'message' => ($m = Message::find($l->subject_id)) ? $m->subject : '—',
            'user' => ($u = User::find($l->subject_id)) ? $u->name : '—',
            'setting' => ($s = Setting::find($l->subject_id)) ? $s->parametre()->libelle() : '—',
            'document' => ($d = Document::find($l->subject_id)) ? $d->title : '—',
            default => $l->subject_type.' #'.$l->subject_id,
        };
    }
}
