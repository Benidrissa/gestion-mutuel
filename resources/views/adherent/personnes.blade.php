<x-layouts.adherent titre="Mes personnes déclarées">
    <div class="pagehead"><div><h1>Mes personnes déclarées</h1><p>{{ pluriel($positions, 'position') }} {{ $positions > 1 ? 'comptent' : 'compte' }} pour le calcul de vos contributions.</p></div></div>
    <div class="table-wrap">
        <table class="t">
            <thead><tr><th scope="col">Nom et prénom</th><th scope="col">Lien</th><th scope="col">Déclaré le</th><th scope="col">Statut</th></tr></thead>
            <tbody>
                @foreach($adherent->persons as $p)
                    <tr><td>{{ $p->nom_complet }}</td><td data-label="Lien">{{ $p->lien }}</td><td data-label="Déclaré le">{{ date_fr($p->declared_on) }}</td><td data-label="Statut"><x-statut :valeur="$p->status" /></td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="grid2">
        <section class="card">
            <div><h2>Mon ayant droit</h2><p class="muted small">Personne qui recevra l'appui de la mutuelle si vous décédez.</p></div>
            <dl class="infos">
                <dt>Nom</dt><dd>{{ $adherent->currentBeneficiary?->name ?? '—' }}</dd>
                <dt>Lien</dt><dd>{{ $adherent->currentBeneficiary?->relation ?? '—' }}</dd>
                <dt>Téléphone</dt><dd>{{ tel_masque($adherent->currentBeneficiary?->phone) }}</dd>
            </dl>
        </section>
        <section class="card">
            <h2>Mon frais initial</h2>
            <div class="table-wrap">
                <table class="t t--petite">
                    <thead><tr><th scope="col">Élément</th><th scope="col" class="r">Montant</th></tr></thead>
                    <tbody>
                        @foreach($frais['lignes'] as $l)
                            <tr><td>{{ \Illuminate\Support\Str::after($l['entree']->label, 'Frais initial — ') }}</td><td data-label="Montant" class="r">{{ fcfa($l['entree']->debit) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>{{ $frais['paye'] >= $frais['total'] ? 'Total payé'.($adherent->initial_fee_paid_on ? ' le '.date_fr($adherent->initial_fee_paid_on) : '') : 'Payé : '.fcfa($frais['paye']).' sur' }}</td><td data-label="Total" class="r">{{ fcfa($frais['total']) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
    </div>
    <p class="note">Vous voulez ajouter une personne, changer votre ayant droit ou signaler un décès ? Contactez le gestionnaire : lui seul peut modifier ces informations.</p>
</x-layouts.adherent>
