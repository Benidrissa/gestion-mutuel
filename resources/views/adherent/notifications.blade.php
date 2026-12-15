<x-layouts.adherent titre="Notifications">
    <div class="pagehead">
        <div><h1>Notifications</h1><p>Messages personnels de la mutuelle. Les plus récents en premier.</p></div>
        <form method="post" action="{{ route('espace.notifications.lues') }}">@csrf<button type="submit" class="btn btn--secondaire">Tout marquer comme lu</button></form>
    </div>
    <section class="card">
        @forelse($notifications as $n)
            <article class="notif {{ $n->read_at ? '' : 'notif--nonlu' }}">
                <div class="notif-head"><h2 class="notif-titre h-notif">@if(! $n->read_at)<span class="sr-only">Non lu : </span>@endif{{ $n->rendered_subject }}</h2><span class="notif-date">{{ date_fr($n->created_at) }}</span></div>
                <p>{{ $n->rendered_body }}</p>
            </article>
        @empty
            <p class="vide">Aucune notification pour le moment.</p>
        @endforelse
    </section>
    {{ $notifications->links() }}
    <p class="note">Les mêmes messages vous sont aussi envoyés par e-mail, si une adresse est enregistrée.</p>
</x-layouts.adherent>
