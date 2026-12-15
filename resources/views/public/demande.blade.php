<x-layouts.public titre="Demande d’adhésion" robots="index">
    <div class="container pubsection">
        <div class="col">
            <a href="{{ route('accueil') }}" class="retour">← Retour à l’accueil</a>
            <div>
                <h1>Demande d’adhésion</h1>
                <p class="muted">Remplissez cette fiche. Ce n’est pas encore une adhésion : un gestionnaire vous appelle, vérifie les informations et le frais initial, puis valide. Les champs marqués * sont obligatoires.</p>
            </div>
            <x-erreurs />
            <form method="post" action="{{ route('adhesion.store') }}" class="grid2" novalidate>
                @csrf
                <div class="col">
                    <section class="card">
                        <div class="section-titre"><span class="numero">1</span><h2>Vous, l’adhérent principal</h2></div>
                        <div class="fields fields--2">
                            <x-champ name="adherent[last_name]" label="Nom" required autocomplete="family-name" />
                            <x-champ name="adherent[first_names]" label="Prénoms" required autocomplete="given-name" />
                            <x-champ name="adherent[birth_date]" type="date" label="Date de naissance" required />
                            <x-liste name="adherent[sex]" label="Sexe" :options="['F' => 'F', 'M' => 'M']" vide="— Choisir —" required />
                            <x-champ name="adherent[phone]" type="tel" label="Téléphone principal" required inputmode="tel" autocomplete="tel" placeholder="07 00 00 00 00" hint="Le gestionnaire vous appellera à ce numéro." />
                            <x-champ name="adherent[second_phone]" type="tel" label="Second numéro (facultatif)" inputmode="tel" placeholder="05 00 00 00 00" hint="Autre numéro ou celui d’un proche, si le premier change." />
                            <x-champ name="adherent[email]" type="email" label="E-mail (facultatif)" autocomplete="email" placeholder="nom@exemple.com" hint="Pour recevoir vos messages et le lien du code PIN." />
                            <x-champ name="adherent[neighbourhood]" label="Quartier ou adresse" required />
                        </div>
                    </section>

                    <section class="card">
                        <div class="section-titre"><span class="numero">2</span><h2>Les personnes que vous déclarez</h2></div>
                        <p class="muted small">Famille nucléaire (conjoint(e) et enfants) : {{ fcfa($forfait) }} pour l’ensemble. Autre personne : {{ fcfa($frais) }} chacune.</p>
                        <x-case name="famille_cochee" label="Je déclare ma famille nucléaire" data-famille />
                        @include('partials.lignes-famille', ['valeurs' => old('famille', [])])
                        <h3>Autres personnes</h3>
                        @include('partials.lignes-autres', ['valeurs' => array_values(array_filter(old('autres', []), fn ($p) => filled($p['name'] ?? null)))])
                    </section>

                    <section class="card">
                        <div class="section-titre"><span class="numero">3</span><h2>Votre ayant droit</h2></div>
                        <p class="muted small">Personne qui recevra l’appui de la mutuelle si vous décédez.</p>
                        <div class="fields fields--2">
                            <x-champ name="beneficiary[name]" label="Nom et prénom" required />
                            <x-champ name="beneficiary[relation]" label="Lien" required placeholder="ex. frère, sœur, enfant" />
                            <x-champ name="beneficiary[phone]" type="tel" label="Téléphone" inputmode="tel" placeholder="07 00 00 00 00" />
                        </div>
                    </section>

                    <section class="card">
                        <div class="section-titre"><span class="numero">4</span><h2>Envoyer la demande</h2></div>
                        <x-champ name="robot" label="Question anti-robot : {{ $question }}" required inputmode="numeric" autocomplete="off" placeholder="Votre réponse" />
                        <div class="piege" aria-hidden="true"><label for="site_web">Ne pas remplir</label><input id="site_web" name="site_web" type="text" tabindex="-1" autocomplete="off"></div>
                        <button type="submit" class="btn btn--plein">Envoyer ma demande</button>
                    </section>
                </div>

                <div class="col col--etroite">
                    <section class="card">
                        <h2>Estimation du frais initial</h2>
                        <p class="muted small">Calculée à partir de votre saisie, à payer au gestionnaire.</p>
                        @include('partials.estimation', ['frais' => $frais, 'forfait' => $forfait, 'inclus' => $inclus])
                    </section>
                    <section class="card card--doux">
                        <h2>Et ensuite ?</h2>
                        <ol class="check-list">
                            <li>1. Un gestionnaire vous appelle au numéro indiqué.</li>
                            <li>2. Vous payez le frais initial auprès de lui.</li>
                            <li>3. Il valide votre adhésion : vous recevez votre matricule, qui sert d’identifiant de connexion.</li>
                        </ol>
                        <p class="muted small">Sans e-mail, votre code PIN provisoire vous est remis par l’administrateur.</p>
                    </section>
                </div>
            </form>
        </div>
    </div>
</x-layouts.public>
