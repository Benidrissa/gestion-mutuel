<x-layouts.gestion titre="Modifier la fiche" :fil="[['Adhérents', route('gestion.adherents.index')], [$adherent->nom_complet, route('gestion.adherents.show', $adherent)], ['Modifier la fiche']]">
    <div class="pagehead"><div><h1>Modifier la fiche</h1><p>{{ $adherent->matricule }} · les téléphones, l'ayant droit et le statut se changent depuis la fiche, avec historique.</p></div></div>
    <x-erreurs />
    <section class="card">
        <form method="post" action="{{ route('gestion.adherents.update', $adherent) }}" class="form">
            @csrf @method('put')
            <div class="fields fields--2">
                <x-champ name="last_name" label="Nom" required :value="$adherent->last_name" />
                <x-champ name="first_names" label="Prénoms" required :value="$adherent->first_names" />
                <x-champ name="birth_date" type="date" label="Date de naissance" required :value="$adherent->birth_date?->toDateString()" />
                <x-liste name="sex" label="Sexe" :options="['F' => 'F', 'M' => 'M']" required :value="$adherent->sex" />
                <x-champ name="neighbourhood" label="Adresse ou quartier" :value="$adherent->neighbourhood" />
                <x-champ name="email" type="email" label="E-mail (facultatif)" :value="$adherent->email" />
            </div>
            <button type="submit" class="btn">Enregistrer</button>
        </form>
    </section>
</x-layouts.gestion>
