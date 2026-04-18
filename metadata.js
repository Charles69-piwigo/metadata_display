// metadata_display v1.0

(function() {
  'use strict';

  function init() {
    var $ = window.jQuery;
    if (!$) return false;

    $(document).on('click', '#metadisplay_btn', function(e) {
      e.preventDefault();

      var ajaxUrl = $(this).data('ajax-url');
      var $btn = $(this);

      $btn.addClass('metadisplay-loading');

      $.ajax({
        url: ajaxUrl,
        type: 'GET',
        dataType: 'json',
        success: function(data) {
          $btn.removeClass('metadisplay-loading');
          if (data.stat !== 'ok' || !data.result) {
            alert('Erreur: ' + JSON.stringify(data));
            return;
          }
          showModal(data.result);
        },
        error: function(xhr, status, error) {
          $btn.removeClass('metadisplay-loading');
          alert('Erreur AJAX: ' + error);
        }
      });
    });

    // ------------------------------------------------------------------
    function showModal(r) {
      var html = '';

      // === Section Piwigo ===
      html += buildSection('Piwigo', buildTableFlat(r.piwigo));

      // === Sections EXIF ===
      if (r.exif) {
        $.each(r.exif, function(section, fields) {
          html += buildSection('EXIF — ' + section, buildTableFlat(fields));
        });
      }

      // === XMP brut (repliable) ===
      if (r.xmp_raw) {
        var xmpContent = '<pre class="metadisplay-xmp">' + escHtml(r.xmp_raw) + '</pre>';
        html += buildSection('XMP brut', xmpContent, true);
      }

      // --- Assemblage de la modale ---
      var fichier = r.piwigo && r.piwigo['Fichier'] ? r.piwigo['Fichier'] : '';

      var $overlay = $('<div class="metadisplay-overlay">');
      var $modal   = $('<div class="metadisplay-modal">');
      var $header  = $('<div class="metadisplay-header">');
      var $title   = $('<div class="metadisplay-title">').text('Métadonnées — ' + fichier);
      var $close   = $('<button class="metadisplay-close" title="Fermer">').text('✕');
      var $body    = $('<div class="metadisplay-body">').html(html);

      $header.append($title).append($close);
      $modal.append($header).append($body);
      $('body').append($overlay).append($modal);

      // Toggle sections repliables
      $modal.on('click', '.metadisplay-section-title.collapsible', function() {
        var $content = $(this).next('.metadisplay-section-content');
        var $icon = $(this).find('.metadisplay-chevron');
        $content.slideToggle(150);
        $icon.toggleClass('open');
      });

      // Fermeture
      function closeModal() { $modal.remove(); $overlay.remove(); }
      $close.on('click', closeModal);
      $overlay.on('click', closeModal);
    }

    // ------------------------------------------------------------------
    function buildSection(title, contentHtml, collapsed) {
      var cls = collapsed ? ' collapsible' : '';
      var display = collapsed ? ' style="display:none"' : '';
      var chevron = collapsed ? '<span class="metadisplay-chevron">▶</span> ' : '';
      return '<div class="metadisplay-section">'
           + '<div class="metadisplay-section-title' + cls + '">' + chevron + escHtml(title) + '</div>'
           + '<div class="metadisplay-section-content"' + display + '>' + contentHtml + '</div>'
           + '</div>';
    }

    function buildTableFlat(obj) {
      if (!obj || Object.keys(obj).length === 0)
        return '<p class="metadisplay-empty">Aucune donnée</p>';
      var html = '<table class="metadisplay-table">';
      $.each(obj, function(k, v) {
        html += '<tr>'
              + '<td class="metadisplay-key">' + escHtml(String(k)) + '</td>'
              + '<td class="metadisplay-val">' + escHtml(String(v)) + '</td>'
              + '</tr>';
      });
      return html + '</table>';
    }

    function escHtml(str) {
      return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    return true;
  }

  if (!init()) {
    document.addEventListener('DOMContentLoaded', function() {
      if (!init()) {
        window.addEventListener('load', init);
      }
    });
  }
})();
