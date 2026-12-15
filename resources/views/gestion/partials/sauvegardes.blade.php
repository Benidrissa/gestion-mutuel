<section class="card">
    <div><h2>Sauvegardes</h2><p class="muted small">Une sauvegarde est faite chaque nuit et gardée 30 jours, dans un dossier non public. Téléchargez-en une copie régulièrement et gardez-la en lieu sûr : elle contient des données personnelles.</p></div>
    <form method="post" action="{{ route('gestion.sauvegardes.store') }}">@csrf<button type="submit" class="btn btn--secondaire btn--petit">Faire une sauvegarde maintenant</button></form>
    <ul class="check-list">
        @forelse($sauvegardes->take(10) as $s)
            <li><span>{{ dateheure_fr($s['date']) }} · {{ number_format($s['taille'] / 1024, 0, ',', "\u{00A0}") }} Ko · <a href="{{ route('gestion.sauvegardes.telecharger', $s['nom']) }}">Télécharger</a></span></li>
        @empty
            <li class="muted">Aucune sauvegarde pour le moment.</li>
        @endforelse
    </ul>
</section>
