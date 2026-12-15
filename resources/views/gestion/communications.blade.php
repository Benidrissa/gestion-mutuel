@php $peutSaisir = auth()->user()->can('operations.saisir'); $apercu = session('apercu'); @endphp
<x-layouts.gestion titre="Communications">
    <div class="pagehead"><div><h1>Communications</h1><p>Messages personnels à un adhérent ou à un groupe d'adhérents.</p></div></div>
    <x-erreurs />
    <div class="grid2">
        @if($peutSaisir)
            <section class="card">
                <h2>Nouveau message</h2>
                <form method="post" action="{{ route('gestion.communications.store') }}" class="form">
                    @csrf
                    <div class="fields fields--2">
                        <x-liste name="audience" label="Destinataires" :options="$audiences" :value="$cible ? 'un_adherent' : 'actifs'" required />
                        <x-champ name="adherent" label="Un adhérent : matricule" placeholder="MCSD-0042" :value="$cible?->matricule" hint="Seulement si « Un adhérent » est choisi." />
                    </div>
                    <x-liste name="channel" label="Canal" :options="$canaux" required />
                    <p class="note">E-mails envoyés par lots depuis la messagerie de l’hébergement. Un adhérent sans e-mail lit le message dans son espace.</p>
                    <x-champ name="subject" label="Objet" required placeholder="ex. Rappel : appel de contribution" />
                    <x-champ name="body" type="textarea" label="Message" required hint="Champs remplacés pour chaque adhérent : {{ collect($champs)->map(fn ($c) => '{'.$c.'}')->join(', ') }}." />
                    @if($apercu)
                        <section class="card card--doux card--serre" aria-live="polite">
                            <strong>Aperçu pour {{ $apercu['nom'] }} ({{ pluriel($apercu['nombre'], 'destinataire') }})</strong>
                            <span class="strong">{{ $apercu['objet'] }}</span>
                            <p>{{ $apercu['texte'] }}</p>
                        </section>
                    @endif
                    <details class="depliant">
                        <summary>Programmer l'envoi</summary>
                        <x-champ name="scheduled_at" type="datetime-local" label="Date et heure d'envoi" />
                        <button type="submit" name="action" value="programmer" class="btn btn--secondaire">Programmer</button>
                    </details>
                    <div class="actions">
                        <button type="submit" name="action" value="apercu" class="btn btn--secondaire">Aperçu</button>
                        <button type="submit" name="action" value="envoyer" class="btn">Envoyer</button>
                    </div>
                </form>
            </section>
        @endif

        <div class="col col--etroite">
            <section class="card card--serre">
                <h2>File d'envoi des e-mails</h2>
                <dl class="infos">
                    <dt>En attente</dt><dd>{{ nombre($file['attente']) }}</dd>
                    <dt>Envoyés depuis une heure</dt><dd>{{ nombre($file['heure']) }} sur {{ nombre($file['limite']) }} autorisés par heure</dd>
                    <dt>Échecs définitifs</dt><dd>{{ nombre($file['echecs']) }}</dd>
                </dl>
                <p class="muted small">Un e-mail en échec est réessayé 3 fois. Les liens de code PIN passent avant les messages groupés.</p>
            </section>

            <section class="card">
                <div><h2>Messages automatiques</h2><p class="muted small">Envoyés sans action du gestionnaire. Champs : {nom}, {appel}, {reste_a_payer}, {date_limite}, {solde}, {montant_du}, {montant_paiement}, {jours_restants}…</p></div>
                <form method="post" action="{{ route('gestion.communications.automatiques') }}" class="form">
                    @csrf
                    @foreach($automatiques as $r)
                        <details class="depliant">
                            <summary>{{ $r->is_enabled ? '✓' : '✗' }} {{ $r->type->libelle() }}</summary>
                            <div class="form bloc-personne">
                                @if($r->type->obligatoire())
                                    <p class="muted small">Toujours envoyé : il prévient l’adhérent si quelqu’un change son code PIN.</p>
                                @else
                                    <x-case name="actif[{{ $r->type->value }}]" label="Activé" :checked="$r->is_enabled" />
                                @endif
                                @if($r->type === \App\Enums\TypeMessageAuto::RappelAvantEcheance)
                                    <x-champ name="auto[{{ $r->type->value }}][days_before]" label="Jours avant la date limite" inputmode="numeric" :value="$r->days_before" />
                                @endif
                                <x-champ name="auto[{{ $r->type->value }}][subject]" label="Objet" :value="$r->subject" />
                                <x-champ name="auto[{{ $r->type->value }}][template]" type="textarea" label="Texte" :value="$r->template" />
                            </div>
                        </details>
                    @endforeach
                    @if($peutSaisir)<button type="submit" class="btn btn--secondaire">Enregistrer les messages automatiques</button>@endif
                </form>
            </section>
        </div>
    </div>

    <section class="card">
        <h2>Messages envoyés</h2>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th scope="col">Objet</th><th scope="col">Date</th><th scope="col" class="r">Destinataires</th><th scope="col">Canal</th><th scope="col" class="r">Lus</th><th scope="col">E-mails</th></tr></thead>
                <tbody>
                    @forelse($envois as $m)
                        <tr>
                            <td>{{ $m->subject }}@if($m->automatic_type) <x-badge type="info">Automatique</x-badge>@endif @if($m->status === 'programme') <x-badge type="warn">Programmé le {{ dateheure_fr($m->scheduled_at) }}</x-badge>@endif</td>
                            <td data-label="Date">{{ date_fr($m->sent_at ?? $m->created_at) }}</td>
                            <td data-label="Destinataires" class="r">{{ $m->status === 'programme' ? '—' : nombre($m->recipients_count) }}</td>
                            <td data-label="Canal">{{ $m->channel->court() }}</td>
                            <td data-label="Lus" class="r">{{ $m->recipients_count ? (int) floor($m->lus_count * 100 / $m->recipients_count) : 0 }} %</td>
                            <td data-label="E-mails">@if($m->channel === \App\Enums\Canal::EspaceEmail){{ $m->envoyes_count }} envoyés · {{ $m->attente_count }} en attente @if($m->echecs_count) · <span class="negatif">{{ $m->echecs_count }} échecs</span>@endif @else — @endif</td>
                        </tr>
                    @empty
                        <tr><td class="vide-cell">Aucun message envoyé.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $envois->links() }}
    </section>
</x-layouts.gestion>
