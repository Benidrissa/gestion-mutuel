<?php

namespace Database\Seeders;

use App\Enums\Audience;
use App\Enums\Canal;
use App\Enums\ModePaiement;
use App\Enums\ObjetPaiement;
use App\Enums\Role;
use App\Enums\StatutAdherent;
use App\Models\Adherent;
use App\Models\BoardMember;
use App\Models\User;
use App\Services\AdhesionService;
use App\Services\AppelService;
use App\Services\CompteService;
use App\Services\DecesService;
use App\Services\DemandeService;
use App\Services\MessageService;
use App\Services\PaiementService;
use App\Services\StatutService;
use App\Services\TachesQuotidiennes;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Une trentaine d'adhérents FICTIFS aux statuts variés, construits avec les vrais services
 * (frais, carence, appels, paiements), pour que les chiffres soient cohérents entre eux.
 *
 * Accès de démonstration (codes PIN connus, seulement en local) :
 *   admin / 258036 · gestionnaire / 258036 · tresorier / 258036 (double vérification à activer)
 *   adhérent MCSD-0001 / 2580
 */
class DonneesFictivesSeeder extends Seeder
{
    private int $n = 0;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Données fictives : interdit en production.');
        }

        Journal::sansJournal(function () {
            $this->comptesDeGestion();
            $gestionnaire = User::where('login', 'gestionnaire')->first(); // les opérations relèvent du gestionnaire

            $adhesions = app(AdhesionService::class);
            $paiements = app(PaiementService::class);
            $comptes = app(CompteService::class);

            // 20 adhérents devenus actifs en 2025, familles de tailles variées.
            $actifs = [];
            $profils = [[3, true, ['Mère']], [2, true, []], [0, false, ['Frère']], [4, true, ['Mère', 'Père']], [1, true, []],
                [0, true, []], [2, false, ['Sœur']], [5, true, []], [3, true, ['Oncle']], [1, false, []]];
            for ($i = 0; $i < 20; $i++) {
                [$enfants, $conjoint, $autres] = $profils[$i % count($profils)];
                $date = CarbonImmutable::parse('2025-01-10')->addDays($i * 9);
                $a = $this->adherent($date, $enfants, $conjoint, $autres, $i % 3 === 0);
                $this->le($date->addDays(3));
                $paiements->enregistrer($a, $comptes->situation($a)->fraisInitialDu, ObjetPaiement::FraisInitial,
                    $i % 2 ? ModePaiement::MobileMoney : ModePaiement::Especes, $date->addDays(3), $gestionnaire, notifier: false);
                $actifs[] = $a;
            }
            $this->le('2025-12-31');
            app(TachesQuotidiennes::class)->executer();

            // Trois décès en 2026 et leurs appels ; la plupart paient, certains sont en retard.
            $deces = app(DecesService::class);
            $appels = app(AppelService::class);
            $dates = ['2026-05-05', '2026-10-03', '2026-12-02'];
            foreach ($dates as $k => $jour) {
                $d = CarbonImmutable::parse($jour);
                $this->le($jour);
                $famille = $actifs[3 + $k * 5];
                $personne = $famille->persons()->where('relation', '!=', 'principal')->where('status', 'active')->first();
                $mort = $deces->declarer($personne, $d->subDay(), null, $gestionnaire);
                if ($mort->decision->appuiDu()) {
                    $deces->enregistrerVersement($mort, $d->addDays(2), ModePaiement::MobileMoney, $gestionnaire);
                }
                $appel = $appels->lancer($mort, null, $gestionnaire, false);

                foreach ($actifs as $j => $a) {
                    $a = $a->fresh();
                    if ($a->status !== StatutAdherent::Actif) {
                        continue;
                    }
                    $dernier = $k === count($dates) - 1;
                    if (($dernier && $j % 3 !== 0) || (! $dernier && $j % 7 === 6)) {
                        continue; // pas encore payé (appel en cours) ou en retard
                    }
                    $reste = $comptes->resteSurAppel($a, $appel);
                    if ($reste > 0) {
                        $jourPaiement = min($d->addDays(4 + $j % 10), CarbonImmutable::parse('2026-12-14'));
                        $this->le($jourPaiement);
                        $paiements->enregistrer($a, $reste + ($j % 5 === 0 ? 2000 : 0), ObjetPaiement::Contribution,
                            ModePaiement::cases()[$j % 3], $jourPaiement, $gestionnaire, appel: $appel);
                    }
                }
                if ($k < count($dates) - 1) {
                    $this->le($d->addDays(40));
                    $appels->cloturer($appel, $gestionnaire);
                }
            }

            // Changements de statut : 2 partis, 1 suspendu, 1 adhérent principal décédé.
            $this->le('2026-12-10');
            $statuts = app(StatutService::class);
            $statuts->changer($actifs[10]->fresh(), StatutAdherent::Parti, CarbonImmutable::parse('2026-11-15'), 'Démission par courrier', $gestionnaire);
            $statuts->changer($actifs[17]->fresh(), StatutAdherent::Parti, CarbonImmutable::parse('2026-12-01'), 'Départ de la ville', $gestionnaire);
            $statuts->changer($actifs[12]->fresh(), StatutAdherent::Suspendu, CarbonImmutable::parse('2026-12-05'), 'Suspension décidée par le bureau', $gestionnaire);
            $deces->declarer($actifs[19]->fresh()->principalPerson, CarbonImmutable::parse('2026-12-08'), null, $gestionnaire);

            // 4 adhérents en carence, 4 au frais initial dû (dont un paiement partiel).
            foreach (['2026-10-25', '2026-11-02', '2026-11-20', '2026-12-01'] as $k => $jour) {
                $a = $this->adherent(CarbonImmutable::parse($jour), $k, true, []);
                $paiements->enregistrer($a, $comptes->situation($a)->fraisInitialDu, ObjetPaiement::FraisInitial, ModePaiement::Especes, CarbonImmutable::parse($jour), $gestionnaire, notifier: false);
            }
            foreach (['2026-12-08', '2026-12-10', '2026-12-12', '2026-12-13'] as $k => $jour) {
                $a = $this->adherent(CarbonImmutable::parse($jour), $k + 1, $k % 2 === 0, $k === 3 ? ['Mère'] : []);
                if ($k === 1) {
                    $paiements->enregistrer($a, 5000, ObjetPaiement::FraisInitial, ModePaiement::Especes, CarbonImmutable::parse($jour), $gestionnaire, notifier: false);
                }
            }

            // Demandes en ligne à examiner.
            $this->le('2026-12-14');
            $demandes = app(DemandeService::class);
            foreach ([[2, '0700000031'], [0, '0500000030'], [5, '0100000029']] as $k => [$enfants, $tel]) {
                $personnes = [['name' => 'Conjoint(e) fictif(ve)', 'relation' => 'conjoint', 'birth_date' => '1988-04-12', 'sex' => 'F']];
                for ($e = 1; $e <= $enfants; $e++) {
                    $personnes[] = ['name' => "Enfant fictif {$e}", 'relation' => 'enfant', 'birth_date' => '2012-09-03', 'sex' => 'M'];
                }
                $demandes->creer([
                    'adherent' => ['last_name' => 'Demandeur', 'first_names' => 'fictif '.(31 - $k), 'birth_date' => '1985-02-02', 'sex' => 'M',
                        'phone' => \App\Support\Telephone::normaliser($tel), 'neighbourhood' => '[Quartier]'],
                    'persons' => $personnes,
                    'beneficiary' => ['name' => 'Personne fictive C', 'relation' => 'sœur'],
                ], null);
            }
            $aCompleter = $demandes->creer([
                'adherent' => ['last_name' => 'Demandeur', 'first_names' => 'fictif 27', 'birth_date' => '1979-06-21', 'sex' => 'F',
                    'phone' => '+2250700000027', 'neighbourhood' => '[Quartier]'],
                'persons' => [['name' => 'Enfant fictif 1', 'relation' => 'enfant'], ['name' => 'Enfant fictif 2', 'relation' => 'enfant']],
                'beneficiary' => ['name' => 'Personne fictive D', 'relation' => 'frère'],
            ], null);
            $demandes->demanderComplement($aCompleter, "date de naissance de l'enfant 2", 'telephone', $gestionnaire);

            // Un message libre du bureau.
            app(MessageService::class)->envoyer('Convocation à l\'assemblée générale',
                "Bonjour {nom}, l'assemblée générale se tiendra le [date] à [lieu]. Votre présence est importante. Votre solde actuel : {solde}.",
                Audience::Actifs, Canal::Espace, null, $gestionnaire);

            // Membres du bureau (section masquée sur le site public tant que le paramètre est à « non », P21).
            foreach ([['Président fictif', 'Président'], ['Trésorière fictive', 'Trésorière'], ['Secrétaire fictif', 'Secrétaire'], ['Conseillère fictive', 'Conseillère']] as $k => [$nom, $role]) {
                BoardMember::create(['name' => $nom, 'role_title' => $role, 'position' => $k, 'is_visible' => true]);
            }

            // Accès de démonstration pour l'adhérent MCSD-0001.
            $premier = Adherent::where('matricule', 'MCSD-0001')->first();
            $premier->user->forceFill(['pin_hash' => Hash::make('2580'), 'activated_at' => now(), 'pin_changed_at' => now()])->save();
        });

        $this->le(null);
        $this->command?->info('Données fictives créées : '.Adherent::count().' adhérents. Accès de démonstration : admin, gestionnaire ou tresorier / 258036 ; adhérent MCSD-0001 / 2580.');
    }

    private function comptesDeGestion(): void
    {
        foreach ([[Role::Admin, 'admin', 'Administrateur fictif'], [Role::Gestionnaire, 'gestionnaire', 'Gestionnaire fictif'], [Role::Consultation, 'tresorier', 'Trésorier fictif']] as [$role, $login, $nom]) {
            User::create([
                'role' => $role, 'name' => $nom, 'login' => $login, 'email' => $login.'@mcsd.example',
                'pin_hash' => Hash::make('258036'), 'activated_at' => now(), 'pin_changed_at' => now(), 'is_active' => true,
            ]);
        }
    }

    private function adherent(CarbonImmutable $date, int $enfants, bool $conjoint, array $autres, bool $email = false): Adherent
    {
        $this->le($date);
        $this->n++;
        $num = str_pad((string) $this->n, 2, '0', STR_PAD_LEFT);
        $famille = $conjoint ? [['name' => 'Conjoint(e) fictif(ve) '.$num, 'relation' => 'conjoint', 'birth_date' => '1986-05-1'.($this->n % 9), 'sex' => 'F']] : [];
        for ($e = 1; $e <= $enfants; $e++) {
            $famille[] = ['name' => "Enfant fictif {$num}-{$e}", 'relation' => 'enfant', 'birth_date' => (2008 + $e).'-0'.$e.'-15', 'sex' => $e % 2 ? 'M' : 'F'];
        }

        return app(AdhesionService::class)->creer([
            'adherent' => [
                'last_name' => 'Adhérent', 'first_names' => 'fictif '.$num, 'birth_date' => (1960 + $this->n).'-03-14', 'sex' => $this->n % 2 ? 'M' : 'F',
                'phone' => '+22507'.str_pad((string) (10000000 + $this->n * 137), 8, '0', STR_PAD_LEFT),
                'second_phone' => $this->n % 4 === 0 ? '+22505'.str_pad((string) (20000000 + $this->n), 8, '0', STR_PAD_LEFT) : null,
                'second_phone_owner' => $this->n % 4 === 0 ? 'Personne fictive (frère)' : null,
                'email' => $email ? "adherent{$num}@mcsd.example" : null,
                'neighbourhood' => '[Quartier '.(1 + $this->n % 6).']', 'joined_on' => $date->toDateString(),
            ],
            'famille' => $famille,
            'autres' => array_map(fn ($lien) => ['name' => "Personne fictive {$num} ({$lien})", 'relation_detail' => $lien], $autres),
            'beneficiary' => ['name' => 'Personne fictive B'.$num, 'relation' => 'frère', 'phone' => '+22507'.str_pad((string) (50000000 + $this->n), 8, '0', STR_PAD_LEFT)],
        ], null);
    }

    private function le(CarbonImmutable|string|null $date): void
    {
        CarbonImmutable::setTestNow($date ? CarbonImmutable::parse($date)->setTime(10, 0) : null);
        \Illuminate\Support\Carbon::setTestNow($date ? CarbonImmutable::parse($date)->setTime(10, 0) : null);
    }
}
