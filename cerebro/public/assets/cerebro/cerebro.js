/* =========================================================================
   Cerebro — scripts communs (AdminLTE 4 / Bootstrap 5)
   Expose window.Cerebro : dataTable(), dualListbox(), compteARebours()
   ========================================================================= */
(function (window, document, $) {
  'use strict';

  var Cerebro = {};

  /**
   * Textes des scripts dans la langue de l'interface (window.CEREBRO_LANGUE, fixée par base.html.twig).
   * Clé = texte français ; texte français affiché si la traduction manque.
   */
  var TRADUCTIONS = {
    en: {
      'Non attribué': 'Not assigned',
      'Attribué': 'Assigned',
      'Afficher tout': 'Show all',
      'Filtrer': 'Filter',
      'Ajouter la sélection': 'Add selection',
      'Ajouter tout': 'Add all',
      'Retirer la sélection': 'Remove selection',
      'Retirer tout': 'Remove all',
      '{0} élément(s)': '{0} item(s)',
      'Filtré': 'Filtered',
      '{0} sur {1}': '{0} of {1}',
      'Liste vide': 'Empty list',
      'Rafraîchissement dans : %s s': 'Refreshing in: %s s',
      'Droit de modification requis': 'Modification right required',
      'Droit de consultation requis': 'Read right required',
      'Aucun résultat pour « %s »': 'No result for “%s”',
      'Voir les %s résultats…': 'See the %s results…',
      'Tous les résultats (%s)': 'All results (%s)',
      'Recherche indisponible.': 'Search unavailable.',
      'Erreur lors de la mise à jour.': 'Error during the update.',
      'Adresse IP manquante': 'Missing IP address',
      'Fermer': 'Close',
      'Saisir une adresse IP :': 'Enter an IP address:',
      'ex: 10.0.0.5': 'e.g. 10.0.0.5',
      "Système d'exploitation :": 'Operating system:',
      '-- Choisir --': '-- Choose --',
      'Annuler': 'Cancel',
      'Valider': 'Confirm',
      "Veuillez sélectionner un système d'exploitation.": 'Please select an operating system.',
      "Erreur lors de l'enregistrement.": 'Error while saving.'
    }
  };
  Cerebro.langue = (window.CEREBRO_LANGUE || document.documentElement.lang || 'fr').substring(0, 2);
  Cerebro.t = function (texte, valeur) {
    var dico = TRADUCTIONS[Cerebro.langue] || {};
    var traduit = Object.prototype.hasOwnProperty.call(dico, texte) ? dico[texte] : texte;
    return valeur === undefined ? traduit : traduit.replace('%s', valeur);
  };

  /** Tableau DataTables (tri, recherche, export) en français. */
  Cerebro.dataTable = function (selecteur, options) {
    if (!$ || !$.fn || !$.fn.DataTable) {
      return null;
    }
    var $table = $(selecteur);
    if (!$table.length) {
      return null;
    }
    var defauts = {
      responsive: true,
      lengthChange: false,
      autoWidth: false,
      pageLength: 25,
      // Français : fichier de traduction ; anglais : textes d'origine de DataTables
      language: window.CEREBRO_DATATABLES_I18N ? { url: window.CEREBRO_DATATABLES_I18N } : {},
      layout: {
        topStart: { buttons: ['copy', 'csv', 'excel', 'pdf', 'print', 'colvis'] },
        topEnd: 'search',
        bottomStart: 'info',
        bottomEnd: 'paging'
      }
    };
    return $table.DataTable($.extend(true, {}, defauts, options || {}));
  };

  /** Listes à double colonne (attribution d'éléments). */
  Cerebro.dualListbox = function (selecteur) {
    if (!$ || !$.fn || !$.fn.bootstrapDualListbox) {
      return;
    }
    $(selecteur).bootstrapDualListbox({
      nonSelectedListLabel: Cerebro.t('Non attribué'),
      selectedListLabel: Cerebro.t('Attribué'),
      filterTextClear: Cerebro.t('Afficher tout'),
      filterPlaceHolder: Cerebro.t('Filtrer'),
      moveSelectedLabel: Cerebro.t('Ajouter la sélection'),
      moveAllLabel: Cerebro.t('Ajouter tout'),
      removeSelectedLabel: Cerebro.t('Retirer la sélection'),
      removeAllLabel: Cerebro.t('Retirer tout'),
      infoText: Cerebro.t('{0} élément(s)'),
      infoTextFiltered: '<span class="badge text-bg-warning">' + Cerebro.t('Filtré') + '</span> ' + Cerebro.t('{0} sur {1}'),
      infoTextEmpty: Cerebro.t('Liste vide'),
      btnClass: 'btn-outline-secondary btn-sm'
    });
  };

  /** Compte à rebours affiché dans l'élément #id (pages rechargées automatiquement). */
  Cerebro.compteARebours = function (id, secondes) {
    var el = document.getElementById(id);
    if (!el) {
      return;
    }
    var fin = Date.now() + secondes * 1000;
    var timer = setInterval(function () {
      var reste = Math.round((fin - Date.now()) / 1000);
      if (reste <= 0) {
        clearInterval(timer);
        el.textContent = '';
        return;
      }
      el.textContent = Cerebro.t('Rafraîchissement dans : %s s', reste);
    }, 1000);
  };

  /** Listes déroulantes enrichies : <select class="select2"> (et data-select2). */
  Cerebro.select2 = function (racine) {
    if (!$ || !$.fn || !$.fn.select2) {
      return;
    }
    $(racine || document).find('select.select2, select[data-select2]').each(function () {
      var $s = $(this);
      if ($s.data('select2')) {
        return;
      }
      // Option avec data-alerte : ce texte (en fin de libellé) est affiché en orange / shown in orange
      var avecAlerte = function (d) {
        var alerte = d.element && d.element.getAttribute ? d.element.getAttribute('data-alerte') : null;
        if (!d.id || !alerte || d.text.slice(-alerte.length) !== alerte) {
          return d.text;
        }
        return $('<span>').text(d.text.slice(0, -alerte.length))
          .append($('<span class="cerebro-alerte">').text(alerte));
      };
      $s.select2({
        templateResult: avecAlerte,
        templateSelection: avecAlerte,
        theme: 'bootstrap-5',
        language: Cerebro.langue,
        width: '100%',
        placeholder: $s.attr('placeholder') || $s.data('placeholder') || '',
        allowClear: !$s.prop('required') && !$s.prop('multiple'),
        dropdownParent: $s.closest('.modal').length ? $s.closest('.modal') : $(document.body)
      });
    });
  };

  /** Liens et boutons avec data-confirm="message" : demande de confirmation. */
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (el && !window.confirm(el.getAttribute('data-confirm'))) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  }, true);

  /**
   * Droits par outil (window.CEREBRO_DROITS, fourni par base.html.twig) : masque les liens et
   * formulaires que l'utilisateur ne peut pas utiliser. Simple confort d'affichage : le serveur
   * refuse de toute façon ces pages (403).
   *   - outil sans droit : tous ses liens et formulaires ;
   *   - outil en consultation : liens vers les pages de modification et formulaires POST.
   */
  Cerebro.appliquerDroits = function (racine) {
    var cfg = window.CEREBRO_DROITS;
    if (!cfg) {
      return;
    }
    var motifs = {};
    Object.keys(cfg.motifs).forEach(function (outil) {
      motifs[outil] = cfg.motifs[outil].map(function (m) { return new RegExp(m); });
    });
    var modification = new RegExp(cfg.modification);

    function outilDe(url) {
      var chemin;
      try {
        var u = new URL(url, window.location.href);
        if (u.origin !== window.location.origin) {
          return null;
        }
        chemin = u.pathname;
      } catch (e) {
        return null;
      }
      for (var outil in motifs) {
        if (motifs[outil].some(function (r) { return r.test(chemin); })) {
          return { outil: outil, chemin: chemin };
        }
      }
      return null;
    }
    function masquer(el) {
      // Bouton seul dans une cellule ou un groupe : on masque l'élément lui-même
      el.classList.add('d-none');
      el.setAttribute('aria-hidden', 'true');
      el.setAttribute('tabindex', '-1');
    }

    (racine || document).querySelectorAll('.app-main a[href], .app-header a[href]').forEach(function (a) {
      var href = a.getAttribute('href');
      if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) {
        return;
      }
      var cible = outilDe(href);
      if (!cible) {
        return;
      }
      var droit = cfg.droits[cible.outil];
      if (!droit || (droit === 'lecture' && modification.test(cible.chemin))) {
        // Lien porteur d'une information (texte) : gardé visible mais inactif ; bouton icône : masqué
        if (a.textContent.trim() !== '') {
          a.removeAttribute('href');
          a.removeAttribute('onclick');
          a.classList.add('disabled', 'cerebro-lien-inactif');
          a.setAttribute('aria-disabled', 'true');
          a.setAttribute('tabindex', '-1');
          a.setAttribute('title', Cerebro.t(droit ? 'Droit de modification requis' : 'Droit de consultation requis'));
        } else {
          masquer(a);
        }
      }
    });
    (racine || document).querySelectorAll('.app-main form').forEach(function (form) {
      var methode = (form.getAttribute('method') || 'get').toLowerCase();
      var cible = outilDe(form.getAttribute('action') || window.location.href);
      if (!cible) {
        return;
      }
      var droit = cfg.droits[cible.outil];
      if (!droit || (droit === 'lecture' && methode !== 'get')) {
        masquer(form);
      }
    });
    // Boutons rattachés à un formulaire masqué mais placés hors de lui (HTML de tableau mal formé)
    (racine || document).querySelectorAll('.app-main button, .app-main input[type=submit]').forEach(function (b) {
      if (b.form && b.form.classList.contains('d-none') && !b.closest('.d-none')) {
        masquer(b);
      }
    });
  };

  document.addEventListener('DOMContentLoaded', function () {
    Cerebro.appliquerDroits();
    Cerebro.select2();
    // Infobulles Bootstrap 5 : title + data-bs-toggle="tooltip"
    if (window.bootstrap && window.bootstrap.Tooltip) {
      document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        window.bootstrap.Tooltip.getOrCreateInstance(el);
      });
    }
  });

  window.Cerebro = Cerebro;
})(window, document, window.jQuery);
