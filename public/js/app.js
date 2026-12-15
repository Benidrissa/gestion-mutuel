/*
 * MCSD — le minimum de JavaScript. Le site reste utilisable sans : chaque formulaire
 * fonctionne et le serveur refait tous les calculs.
 *
 * - [data-lignes] : lignes de personnes ; sans JavaScript, toutes les lignes vides sont visibles.
 *   Avec, les lignes vides sont masquées et un bouton « + Ajouter » montre la suivante.
 * - [data-estimation] : aperçu du frais initial pendant la saisie.
 * - [data-apercu-appel] : aperçu du total d'un appel quand on change le montant par position.
 * - [data-confirmer] : demande une confirmation avant d'envoyer le formulaire.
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
