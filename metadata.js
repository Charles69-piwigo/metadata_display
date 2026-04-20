// metadata_display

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

      // === Section IPTC ===
      if (r.iptc && Object.keys(r.iptc).length > 0) {
        html += buildSection('IPTC', buildTableFlat(r.iptc));
      }

      // === Sections EXIF ===
      if (r.exif) {
        $.each(r.exif, function(section, fields) {
          html += buildSection('EXIF — ' + section, buildTableFlat(fields));
        });
      }

      // === Géolocalisation ===
      if (r.gps && r.gps.lat !== undefined) {
        var g = r.gps;
        var osmUrl = 'https://www.openstreetmap.org/?mlat=' + g.lat + '&mlon=' + g.lon + '&zoom=15';
        var gMapUrl = 'https://maps.google.com/?q=' + g.lat + ',' + g.lon;
        var gpsHtml = '<table class="metadisplay-table">'
          + '<tr><td class="metadisplay-key">Latitude</td><td class="metadisplay-val">' + escHtml(g.lat_dms) + ' <span class="metadisplay-decimal">(' + g.lat + ')</span></td></tr>'
          + '<tr><td class="metadisplay-key">Longitude</td><td class="metadisplay-val">' + escHtml(g.lon_dms) + ' <span class="metadisplay-decimal">(' + g.lon + ')</span></td></tr>';
        if (g.altitude) {
          gpsHtml += '<tr><td class="metadisplay-key">Altitude</td><td class="metadisplay-val">' + escHtml(g.altitude) + '</td></tr>';
        }
        gpsHtml += '</table>'
          + '<div class="metadisplay-gps-links">'
          + '<a href="' + escHtml(osmUrl) + '" target="_blank" rel="noopener" class="metadisplay-map-link">🗺 OpenStreetMap</a>'
          + '<a href="' + escHtml(gMapUrl) + '" target="_blank" rel="noopener" class="metadisplay-map-link">📍 Google Maps</a>'
          + '</div>';
        html += buildSection('Géolocalisation GPS', gpsHtml);
      }

      // === Visages tagués ===
      if (r.faces && r.faces.length > 0) {
        var facesHtml = '<table class="metadisplay-table metadisplay-faces">';
        facesHtml += '<tr class="metadisplay-faces-header">'
                   + '<th>Nom</th><th>Centre X</th><th>Centre Y</th><th>Largeur</th><th>Hauteur</th>'
                   + '</tr>';
        $.each(r.faces, function(i, face) {
          var cx = Math.round((face.x + face.w / 2) * 100);
          var cy = Math.round((face.y + face.h / 2) * 100);
          facesHtml += '<tr>'
            + '<td class="metadisplay-face-name">' + escHtml(face.nom) + '</td>'
            + '<td class="metadisplay-val">' + cx + '%</td>'
            + '<td class="metadisplay-val">' + cy + '%</td>'
            + '<td class="metadisplay-val">' + Math.round(face.w * 100) + '%</td>'
            + '<td class="metadisplay-val">' + Math.round(face.h * 100) + '%</td>'
            + '</tr>';
        });
        facesHtml += '</table>';
        html += buildSection('Visages tagués (' + r.faces.length + ')', facesHtml);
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
