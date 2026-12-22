/*
 * MCSD — le minimum de JavaScript. Le site reste utilisable sans : chaque formulaire
 * fonctionne et le serveur refait tous les calculs.
 *
 * - [data-lignes] : lignes de personnes ; sans JavaScript, toutes les lignes vides sont visibles.
 *   Avec, les lignes vides sont masquées et un bouton « + Ajouter » montre la suivante.
 * - [data-estimation] : aperçu du frais initial pendant la saisie.
 * - [data-apercu-appel] : aperçu du total d'un appel quand on change le montant par position.
 * - [data-confirmer] : demande une confirmation avant d'envoyer le formulaire.
 * - [data-frise] : « Notre histoire » défile le long de sa ligne et s'arrête à chaque étape ; sans
 *   JavaScript, la liste des étapes reste entière.
 * - [data-projecteur] : le rond de lumière de l'accueil continue tant que la zone est à l'écran et
 *   s'arrête quand elle en sort ; sans JavaScript, il passe une seule fois.
 */
(function () {
  'use strict';

  function fcfa(n) {
    var s = Math.abs(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return (n < 0 ? '−' : '') + s + ' F';
  }

  function ligneVide(ligne) {
    var champs = ligne.querySelectorAll('input[type=text], input[type=date], input:not([type])');
    for (var i = 0; i < champs.length; i++) {
      if (champs[i].value.trim() !== '') return false;
    }
    return !ligne.querySelector('.erreur');
  }

  document.querySelectorAll('[data-lignes]').forEach(function (groupe) {
    var lignes = Array.prototype.slice.call(groupe.querySelectorAll('[data-ligne]'));
    var bouton = groupe.querySelector('[data-ajouter]');
    var garder = parseInt(groupe.getAttribute('data-lignes'), 10) || 0;
    var visibles = 0;
    lignes.forEach(function (ligne, i) {
      if (i < garder || !ligneVide(ligne)) { visibles = i + 1; }
    });
    lignes.forEach(function (ligne, i) { if (i >= visibles) ligne.hidden = true; });
    if (!bouton) return;
    bouton.hidden = visibles >= lignes.length;
    bouton.addEventListener('click', function () {
      var suivante = lignes.filter(function (l) { return l.hidden; })[0];
      if (suivante) {
        suivante.hidden = false;
        var champ = suivante.querySelector('input, select');
        if (champ) champ.focus();
      }
      bouton.hidden = lignes.every(function (l) { return !l.hidden; });
    });
  });

  // Aperçu du frais initial : data-frais-personne, data-forfait, data-inclus (adhérent dans le forfait).
  document.querySelectorAll('[data-estimation]').forEach(function (bloc) {
    var form = bloc.closest('form') || document;
    var fp = parseInt(bloc.getAttribute('data-frais-personne'), 10);
    var ff = parseInt(bloc.getAttribute('data-forfait'), 10);
    var inclus = bloc.getAttribute('data-inclus') === '1';
    function remplie(ligne) { var n = ligne.querySelector('[data-nom]'); return n && n.value.trim() !== ''; }
    function maj() {
      var famille = form.querySelector('[data-famille]');
      var nucleaires = famille && famille.checked
        ? Array.prototype.filter.call(form.querySelectorAll('[data-ligne-famille]'), remplie).length : 0;
      var autres = Array.prototype.filter.call(form.querySelectorAll('[data-ligne-autre]'), remplie).length;
      var adherent = (inclus && nucleaires > 0) ? 0 : fp;
      var forfait = nucleaires > 0 ? ff : 0;
      var total = adherent + forfait + autres * fp;
      var set = function (cle, txt) { var el = bloc.querySelector('[data-' + cle + ']'); if (el) el.textContent = txt; };
      set('e-adherent', fcfa(adherent));
      set('e-famille', fcfa(forfait));
      set('e-famille-nb', nucleaires);
      set('e-autres', fcfa(autres * fp));
      set('e-autres-nb', autres);
      set('e-positions', 1 + nucleaires + autres);
      set('e-total', fcfa(total));
    }
    form.addEventListener('input', maj);
    form.addEventListener('change', maj);
    maj();
  });

  document.querySelectorAll('[data-apercu-appel]').forEach(function (bloc) {
    var champ = document.getElementById(bloc.getAttribute('data-apercu-appel'));
    var positions = parseInt(bloc.getAttribute('data-positions'), 10) || 0;
    var exemple = parseInt(bloc.getAttribute('data-exemple'), 10) || 0;
    if (!champ) return;
    function maj() {
      var m = parseInt(String(champ.value).replace(/\D/g, ''), 10) || 0;
      var t = bloc.querySelector('[data-total]'); if (t) t.textContent = fcfa(positions * m);
      var e = bloc.querySelector('[data-exemple-montant]'); if (e) e.textContent = fcfa(exemple * m);
    }
    champ.addEventListener('input', maj);
    maj();
  });

  // Aperçu du solde après un paiement.
  document.querySelectorAll('[data-apercu-paiement]').forEach(function (bloc) {
    var champ = document.getElementById(bloc.getAttribute('data-apercu-paiement'));
    var solde = parseInt(bloc.getAttribute('data-solde'), 10) || 0;
    if (!champ) return;
    function maj() {
      var m = parseInt(String(champ.value).replace(/\D/g, ''), 10) || 0;
      bloc.querySelector('[data-p-montant]').textContent = fcfa(m);
      bloc.querySelector('[data-p-apres]').textContent = fcfa(solde + m);
    }
    champ.addEventListener('input', maj);
    maj();
  });

  document.querySelectorAll('[data-imprimer]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });

  document.querySelectorAll('form[data-confirmer]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirmer'))) ev.preventDefault();
    });
  });

  // Frise « Notre histoire » : une étape à la fois. La lecture avance seule tant que la frise est à
  // l'écran (une fois, jusqu'à la dernière étape) et s'arrête dès que le visiteur prend la main :
  // flèches du clavier, glissement du doigt, points de la ligne ou boutons.
  document.querySelectorAll('[data-frise]').forEach(function (frise) {
    var un = function (sel) { return frise.querySelector(sel); };
    var scene = un('[data-frise-etapes]'), rail = un('[data-frise-rail]'), commandes = un('[data-frise-commandes]');
    var precedent = un('[data-frise-precedent]'), suivant = un('[data-frise-suivant]'), bouton = un('[data-frise-lecture]');
    var compteur = un('[data-frise-compteur]'), tour = un('[data-frise-attente]');
    var arrets = Array.prototype.slice.call(frise.querySelectorAll('[data-frise-arret]'));
    var etapes = scene ? Array.prototype.slice.call(scene.children) : [];
    if (etapes.length < 2 || arrets.length !== etapes.length || !rail || !commandes || !tour) return;

    var dernier = etapes.length - 1;
    var calme = !!window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var i = 0;
    var lecture = !calme && !!tour.animate; // la lecture automatique est-elle en cours ?
    var aLEcran = !('IntersectionObserver' in window);
    var attente = null;                     // le temps d'arrêt sur l'étape : une animation du tour du repère
    var doigt = null;
    var finGlisse = 0;

    function afficher() {
      etapes.forEach(function (li, k) { li.classList.toggle('actif', k === i); li.classList.toggle('passe', k < i); });
      arrets.forEach(function (b, k) {
        b.classList.toggle('actif', k === i);
        b.classList.toggle('passe', k < i);
        b.tabIndex = k === i ? 0 : -1;
        if (k === i) b.setAttribute('aria-current', 'step'); else b.removeAttribute('aria-current');
      });
      // aria-disabled plutôt que disabled : le bouton garde le focus du clavier en bout de ligne.
      precedent.setAttribute('aria-disabled', i === 0 ? 'true' : 'false');
      suivant.setAttribute('aria-disabled', i === dernier ? 'true' : 'false');
      compteur.textContent = 'Étape ' + (i + 1) + ' sur ' + etapes.length;
      frise.style.setProperty('--i', i);
    }

    function etat() {
      bouton.classList.toggle('en-lecture', lecture);
      bouton.setAttribute('aria-label', lecture ? 'Mettre en pause' : (i === dernier ? 'Rejouer depuis le début' : 'Lancer la lecture'));
      scene.setAttribute('aria-live', lecture ? 'off' : 'polite');
    }

    // Le temps de lire l'étape : plus le texte est long, plus l'arrêt dure (4 à 12 secondes).
    function tempsDeLecture() {
      return Math.max(4000, Math.min(12000, 2000 + 40 * etapes[i].textContent.trim().length));
    }

    function rythme() {
      if (!attente) return;
      if (aLEcran && !document.hidden) attente.play(); else attente.pause();
    }

    function attendre(trajet) {
      if (attente) { attente.onfinish = null; attente.cancel(); attente = null; }
      if (lecture && i === dernier) lecture = false;
      etat();
      if (!lecture) return;
      attente = tour.animate([{ strokeDashoffset: 100 }, { strokeDashoffset: 0 }], { duration: tempsDeLecture(), delay: trajet, fill: 'backwards' });
      attente.onfinish = function () { attente = null; aller(i + 1); };
      rythme();
    }

    function aller(k) {
      k = Math.max(0, Math.min(dernier, k));
      // Un trajet plus long (retour au début, saut de plusieurs étapes) prend un peu plus de temps.
      var trajet = calme ? 0 : Math.min(1500, 600 + 180 * Math.abs(k - i));
      var surLeRail = arrets.indexOf(document.activeElement) !== -1;
      frise.style.setProperty('--duree', trajet + 'ms');
      i = k;
      afficher();
      if (surLeRail) arrets[i].focus({ preventScroll: true });
      attendre(trajet);
    }

    function parLaMain(k) { lecture = false; aller(k); }
    function arreter() { if (lecture) { lecture = false; attendre(0); } }

    arrets.forEach(function (b, k) { b.addEventListener('click', function () { parLaMain(k); }); });
    precedent.addEventListener('click', function () { parLaMain(i - 1); });
    suivant.addEventListener('click', function () { parLaMain(i + 1); });
    bouton.addEventListener('click', function () {
      lecture = !lecture;
      if (lecture) aller(i === dernier ? 0 : i + 1); else attendre(0);
    });

    // Flèches gauche et droite dès que la frise est à l'écran ; Début et Fin quand on est dedans.
    document.addEventListener('keydown', function (ev) {
      if (ev.defaultPrevented || ev.altKey || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
      var dedans = frise.contains(ev.target);
      if (!dedans && (!aLEcran || ev.target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(ev.target.tagName || ''))) return;
      var k = null;
      if (ev.key === 'ArrowLeft') k = i - 1;
      else if (ev.key === 'ArrowRight') k = i + 1;
      else if (dedans && ev.key === 'Home') k = 0;
      else if (dedans && ev.key === 'End') k = dernier;
      if (k === null) return;
      ev.preventDefault();
      parLaMain(k);
    });

    // Doigt (ou stylet) : la ligne suit le geste ; un glissement avance ou recule d'une étape.
    frise.addEventListener('pointerdown', function (ev) {
      if (ev.pointerType === 'mouse' || !ev.isPrimary) return;
      var pas = arrets[1].getBoundingClientRect().left - arrets[0].getBoundingClientRect().left;
      doigt = { x: ev.clientX, y: ev.clientY, dx: 0, pas: pas, glisse: false };
    });
    frise.addEventListener('pointermove', function (ev) {
      if (!doigt || !ev.isPrimary) return;
      var dx = ev.clientX - doigt.x;
      if (!doigt.glisse) {
        if (Math.abs(dx) < 10 || Math.abs(dx) < Math.abs(ev.clientY - doigt.y)) return;
        doigt.glisse = true;
        frise.classList.add('glisse');
        try { frise.setPointerCapture(ev.pointerId); } catch (e) { /* le geste continue sans capture */ }
      }
      dx = Math.max(-doigt.pas, Math.min(doigt.pas, dx));
      if ((i === 0 && dx > 0) || (i === dernier && dx < 0)) dx *= 0.3; // butée : la ligne résiste
      doigt.dx = dx;
      frise.style.setProperty('--glisse', dx + 'px');
    });
    function lacher(ev) {
      var geste = doigt;
      doigt = null;
      if (!geste || !geste.glisse) return;
      finGlisse = Date.now();
      frise.classList.remove('glisse');
      frise.style.setProperty('--glisse', '0px');
      if (ev.type === 'pointercancel') return;
      if (Math.abs(geste.dx) > 40) parLaMain(i + (geste.dx < 0 ? 1 : -1));
    }
    frise.addEventListener('pointerup', lacher);
    frise.addEventListener('pointercancel', lacher);
    // Le toucher qui termine un glissement n'est pas un clic sur un point de la ligne.
    frise.addEventListener('click', function (ev) {
      if (Date.now() - finGlisse < 350) { ev.stopPropagation(); ev.preventDefault(); }
    }, true);

    // La lecture s'arrête quand on touche le texte ou qu'on arrive dans la frise au clavier ;
    // elle attend tant que la frise est hors de l'écran ou l'onglet masqué.
    scene.addEventListener('click', arreter);
    frise.addEventListener('focusin', function (ev) {
      var auClavier = false;
      try { auClavier = ev.target.matches(':focus-visible'); } catch (e) { /* navigateur ancien */ }
      if (auClavier && !frise.contains(ev.relatedTarget)) arreter();
    });
    document.addEventListener('visibilitychange', rythme);
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (vues) {
        aLEcran = vues[vues.length - 1].intersectionRatio >= 0.5;
        rythme();
      }, { threshold: 0.5 }).observe(frise);
    }

    // Mise en place sans transition : la liste devient une scène d'un seul coup.
    rail.hidden = false;
    commandes.hidden = false;
    frise.style.setProperty('--max', dernier);
    frise.classList.add('est-animee', 'glisse');
    aller(0);
    void frise.offsetWidth;
    frise.classList.remove('glisse');
  });

  // Projecteur de l'accueil : la feuille de style le fait passer une fois. Ici, il continue tant que la zone des
  // textes est à l'écran, s'éteint dès qu'elle en sort et repart quand elle revient.
  document.querySelectorAll('[data-projecteur]').forEach(function (hero) {
    var zone = hero.querySelector('.hero-text');
    if (!zone || !('IntersectionObserver' in window)) return;
    new IntersectionObserver(function (vues) {
      if (!hero.classList.contains('projecteur-continu')) {
        // Le passage unique a pu commencer avant l'arrivée de ce script. Rond éteint (pas encore parti, ou déjà
        // arrivé) : un calcul de style le garde éteint, pour qu'il s'allume ensuite en fondu. Rond en route : les
        // deux classes d'un coup, il continue sans clignoter.
        var eteint = getComputedStyle(zone, '::before').opacity === '0';
        hero.classList.add('projecteur-continu');
        if (eteint) void zone.offsetWidth;
      }
      hero.classList.toggle('projecteur-allume', vues[vues.length - 1].isIntersecting);
    }).observe(zone);
  });

  // Empêche le double envoi d'un formulaire (double clic) : le serveur protège aussi.
  document.querySelectorAll('form[method=post], form[method=POST]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) return;
      if (form.dataset.envoye) { ev.preventDefault(); return; }
      form.dataset.envoye = '1';
      setTimeout(function () { delete form.dataset.envoye; }, 4000);
    });
  });
})();
