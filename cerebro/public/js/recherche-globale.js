/* =========================================================================
   Recherche globale du bandeau : suggestions au fil de la frappe.
   - « / » place le curseur dans le champ (hors saisie en cours)
   - ↑ ↓ pour parcourir, Entrée pour ouvrir, Échap pour fermer
   Suggestions : GET <data-suggestions>?q=... (RechercheController::suggestions)
   ========================================================================= */
(function () {
  'use strict';

  var form = document.querySelector('form.recherche-globale');
  if (!form) {
    return;
  }
  var champ = form.querySelector('.recherche-globale-champ');
  var menu = form.querySelector('.recherche-globale-menu');
  function t(texte, valeur) {
    // Traduction par le dictionnaire de cerebro.js (langue de l'utilisateur)
    if (window.Cerebro && Cerebro.t) return Cerebro.t(texte, valeur);
    return valeur === undefined ? texte : texte.replace('%s', valeur);
  }
  var urlSuggestions = form.getAttribute('data-suggestions');
  var minimum = 2;
  var delai = null;
  var requete = null;
  var actif = -1;

  function echapper(texte) {
    return String(texte == null ? '' : texte).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function surligner(texte, mots) {
    var html = echapper(texte);
    (mots || []).filter(Boolean).sort(function (a, b) { return b.length - a.length; }).forEach(function (mot) {
      var motif = echapper(mot).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      html = html.replace(new RegExp('(' + motif + ')(?![^<]*>)', 'gi'), '<mark>$1</mark>');
    });
    return html;
  }

  function items() {
    return Array.prototype.slice.call(menu.querySelectorAll('a.rg-item'));
  }

  function ouvrir() {
    menu.hidden = false;
    champ.setAttribute('aria-expanded', 'true');
  }

  function fermer() {
    menu.hidden = true;
    champ.setAttribute('aria-expanded', 'false');
    actif = -1;
  }

  function selectionner(index) {
    var liste = items();
    liste.forEach(function (a) { a.classList.remove('active'); a.removeAttribute('aria-selected'); });
    if (!liste.length) {
      actif = -1;
      return;
    }
    actif = (index + liste.length) % liste.length;
    liste[actif].classList.add('active');
    liste[actif].setAttribute('aria-selected', 'true');
    liste[actif].scrollIntoView({ block: 'nearest' });
  }

  function afficher(donnees) {
    var html = '';
    if (!donnees.groupes || !donnees.groupes.length) {
      html = '<div class="rg-message">' + echapper(t('Aucun résultat pour « %s »', donnees.q)) + '</div>';
    } else {
      donnees.groupes.forEach(function (g) {
        html += '<div class="rg-groupe">'
          + '<div class="rg-entete"><i class="fas ' + echapper(g.icone) + ' fa-fw me-1"></i>'
          + echapper(g.libelle) + '<span class="rg-compte">' + echapper(g.total) + '</span></div>';
        g.resultats.forEach(function (r) {
          html += '<a class="rg-item" role="option" href="' + echapper(r.url) + '">'
            + '<span class="rg-titre">' + surligner(r.titre, donnees.mots) + '</span>'
            + (r.details ? '<span class="rg-details">' + surligner(r.details, donnees.mots) + '</span>' : '')
            + '</a>';
        });
        if (g.plus) {
          html += '<a class="rg-item rg-plus" href="' + echapper(g.plus) + '">' + echapper(t('Voir les %s résultats…', g.total)) + '</a>';
        }
        html += '</div>';
      });
      html += '<a class="rg-item rg-tout" href="' + echapper(donnees.tout) + '">'
        + '<i class="fas fa-search fa-fw me-1"></i>' + echapper(t('Tous les résultats (%s)', donnees.total)) + '</a>';
    }
    menu.innerHTML = html;
    actif = -1;
    ouvrir();
  }

  function chercher() {
    var q = champ.value.trim();
    if (q.length < minimum) {
      fermer();
      return;
    }
    if (requete) {
      requete.abort();
    }
    requete = new AbortController();
    fetch(urlSuggestions + '?q=' + encodeURIComponent(q), {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal: requete.signal,
      credentials: 'same-origin'
    })
      .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
      .then(function (donnees) {
        if (champ.value.trim() === q) {
          afficher(donnees);
        }
      })
      .catch(function (e) {
        if (e && e.name === 'AbortError') {
          return;
        }
        menu.innerHTML = '<div class="rg-message">' + echapper(t('Recherche indisponible.')) + '</div>';
        ouvrir();
      });
  }

  champ.addEventListener('input', function () {
    clearTimeout(delai);
    delai = setTimeout(chercher, 200);
  });

  champ.addEventListener('focus', function () {
    if (menu.innerHTML.trim() !== '' && champ.value.trim().length >= minimum) {
      ouvrir();
    }
  });

  champ.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (menu.hidden) { chercher(); } else { selectionner(actif + 1); }
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      selectionner(actif - 1);
    } else if (e.key === 'Enter' && actif >= 0) {
      e.preventDefault();
      window.location.href = items()[actif].href;
    } else if (e.key === 'Escape') {
      fermer();
    }
  });

  // Clic en dehors : fermeture
  document.addEventListener('click', function (e) {
    if (!form.contains(e.target)) {
      fermer();
    }
  });

  // « / » : aller à la recherche (sauf pendant une saisie)
  document.addEventListener('keydown', function (e) {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) {
      return;
    }
    var cible = e.target;
    var saisie = cible && (cible.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(cible.tagName));
    if (!saisie) {
      e.preventDefault();
      champ.focus();
      champ.select();
    }
  });
})();
