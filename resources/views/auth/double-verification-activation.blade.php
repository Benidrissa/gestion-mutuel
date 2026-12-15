<x-layouts.simple titre="Activer la double vérification">
    <section class="card">
        <div>
            <h1>Première connexion : activer la double vérification</h1>
            <p class="muted">Obligatoire pour l’administrateur et les gestionnaires.</p>
        </div>
        <ol class="check-list">
            <li><span class="numero">1</span> Installez sur votre téléphone une application d’authentification gratuite compatible TOTP.</li>
            <li><span class="numero">2</span> Scannez ce QR code avec l’application, ou saisissez la clé à la main.</li>
            <li><span class="numero">3</span> Saisissez le code à 6 chiffres affiché pour confirmer.</li>
            <li><span class="numero">4</span> Notez vos codes de secours et gardez-les en lieu sûr.</li>
        </ol>
        <img src="{{ $qr }}" alt="QR code à scanner avec l’application d’authentification" class="qr" width="200" height="200">
        <div><span class="label">Clé à saisir à la main</span><p class="cle">{{ $cle }}</p></div>
        <x-erreurs />
        <form method="post" action="{{ route('totp.activer') }}" class="form">
            @csrf
            <div class="field">
                <label for="code">Code affiché par l’application</label>
                <input id="code" name="code" class="input input--code" inputmode="numeric" autocomplete="one-time-code" maxlength="7">
            </div>
            <button type="submit" class="btn btn--plein">Activer la double vérification</button>
        </form>
    </section>
</x-layouts.simple>
