// metadata_display

(function() {
  'use strict';

  function init() {
    var $ = window.jQuery;
    if (!$) return false;

    var i18n = {}; // lu au clic : la configuration est écrite dans la page après ce script

    $(document).on('click', '#metadisplay_btn', function(e) {
      e.preventDefault();
      i18n = window.metadisplayI18n || {};
      var ajaxUrl = $(this).data('ajax-url');
      // Macadamia (Piwigo 17) : son plein écran change de photo sans recharger la page
      var activeThumb = document.querySelector('.macadam-picture-container .strip-thumb-item.active');
      if (activeThumb) ajaxUrl = ajaxUrl.replace(/image_id=\d+/, 'image_id=' + activeThumb.dataset.imageId);
      var $btn = $(this);
      $btn.addClass('metadisplay-loading');
      $.ajax({
        url: ajaxUrl, type: 'GET', dataType: 'json',
        success: function(data) {
          $btn.removeClass('metadisplay-loading');
          if (data.stat !== 'ok' || !data.result) { alert('Erreur: ' + JSON.stringify(data)); return; }
          showModal(data.result);
        },
        error: function(xhr, status, error) {
          $btn.removeClass('metadisplay-loading');
          alert('Erreur AJAX: ' + error);
        }
      });
    });

    // ==================================================================
    function showModal(r) {
      var tabs = [];

      // ── Piwigo ────────────────────────────────────────────────────
      tabs.push({ id: 'piwigo', label: '🖼 Piwigo', html: buildTableFlat(r.piwigo) });

      // ── IPTC ──────────────────────────────────────────────────────
      if (r.iptc && Object.keys(r.iptc).length > 0) {
        tabs.push({ id: 'iptc', label: '📝 IPTC', html: buildTableFlat(r.iptc) });
      }

      // ── EXIF (accordéons + barre de recherche) ─────────────────────
      if (r.exif && Object.keys(r.exif).length > 0) {
        var exifHtml = '<div class="metadisplay-search-bar">'
          + '<input type="search" class="metadisplay-search" data-target="exif"'
          + ' placeholder="' + escHtml(i18n.search_exif || '🔍 Filter EXIF data…') + '"></div>';
        var firstSection = true;
        $.each(r.exif, function(section, fields) {
          if (section === 'GPS') return;
          exifHtml += buildAccordion(section, buildTableFlat(fields), !firstSection);
          firstSection = false;
        });
        tabs.push({ id: 'exif', label: '📷 EXIF', html: exifHtml });
      }

      // ── Localisation + Visages ─────────────────────────────────────
      var geoHtml = '';
      if (r.gps && r.gps.lat !== undefined) {
        var g = r.gps;
        var osmUrl  = 'https://www.openstreetmap.org/?mlat=' + g.lat + '&mlon=' + g.lon + '&zoom=15';
        var gMapUrl = 'https://maps.google.com/?q=' + g.lat + ',' + g.lon;
        var gpsHtml = '<table class="metadisplay-table">'
          + '<tr><td class="metadisplay-key">Latitude</td><td class="metadisplay-val">'
          + escHtml(g.lat_dms) + ' <span class="metadisplay-decimal">(' + g.lat + ')</span></td></tr>'
          + '<tr><td class="metadisplay-key">Longitude</td><td class="metadisplay-val">'
          + escHtml(g.lon_dms) + ' <span class="metadisplay-decimal">(' + g.lon + ')</span></td></tr>';
        if (g.altitude) gpsHtml += '<tr><td class="metadisplay-key">Altitude</td><td class="metadisplay-val">' + escHtml(g.altitude) + '</td></tr>';
        gpsHtml += '</table><div class="metadisplay-gps-links">'
          + '<a href="' + escHtml(osmUrl) + '" target="_blank" rel="noopener" class="metadisplay-map-link">🗺 OpenStreetMap</a>'
          + '<a href="' + escHtml(gMapUrl) + '" target="_blank" rel="noopener" class="metadisplay-map-link">📍 Google Maps</a>'
          + '</div>';
        geoHtml += buildAccordion(i18n.gps_section || '📍 GPS Coordinates', gpsHtml, false);
      }
      if (r.faces && r.faces.length > 0) {
        var facesHtml = '<table class="metadisplay-table metadisplay-faces">'
          + '<tr class="metadisplay-faces-header"><th>' + escHtml(i18n.col_name || 'Name') + '</th>'
          + '<th>' + escHtml(i18n.col_cx || 'Center X') + '</th>'
          + '<th>' + escHtml(i18n.col_cy || 'Center Y') + '</th>'
          + '<th>' + escHtml(i18n.col_w  || 'Width')    + '</th>'
          + '<th>' + escHtml(i18n.col_h  || 'Height')   + '</th></tr>';
        $.each(r.faces, function(i, face) {
          var cx = Math.round((face.x + face.w / 2) * 100);
          var cy = Math.round((face.y + face.h / 2) * 100);
          facesHtml += '<tr><td class="metadisplay-face-name">' + escHtml(face.nom) + '</td>'
            + '<td class="metadisplay-val">' + cx + '%</td><td class="metadisplay-val">' + cy + '%</td>'
            + '<td class="metadisplay-val">' + Math.round(face.w * 100) + '%</td>'
            + '<td class="metadisplay-val">' + Math.round(face.h * 100) + '%</td></tr>';
        });
        facesHtml += '</table>';
        geoHtml += buildAccordion((i18n.faces_section || '👤 Tagged faces') + ' (' + r.faces.length + ')', facesHtml, r.gps && r.gps.lat !== undefined);
      }
      if (geoHtml) tabs.push({ id: 'geo', label: i18n.tab_location || '🌍 Location', html: geoHtml });

      // ── XMP (structuré + barre de recherche + brut) ────────────────
      if (r.xmp_raw) {
        var xmpParsed = parseXmpStructured(r.xmp_raw);
        var xmpTabHtml = '';
        if (xmpParsed.length > 0) {
          xmpTabHtml += '<div class="metadisplay-search-bar">'
            + '<input type="search" class="metadisplay-search" data-target="xmp-struct"'
            + ' placeholder="' + escHtml(i18n.search_xmp || '🔍 Filter XMP tags…') + '"></div>';
          var xmpStructHtml = '<table class="metadisplay-table metadisplay-xmp-struct">'
            + '<tr class="metadisplay-xmp-header"><th>Balise XMP</th><th>Valeur</th></tr>';
          for (var xi = 0; xi < xmpParsed.length; xi++) {
            xmpStructHtml += '<tr><td class="metadisplay-key metadisplay-xmp-key">' + escHtml(xmpParsed[xi].key) + '</td>'
              + '<td class="metadisplay-val">' + escHtml(xmpParsed[xi].val) + '</td></tr>';
          }
          xmpStructHtml += '</table>';
          xmpTabHtml += buildAccordion((i18n.xmp_structured || 'Structured XMP tags') + ' (' + xmpParsed.length + ')', xmpStructHtml, false);
        }
        xmpTabHtml += buildAccordion(i18n.xmp_raw_title || 'Raw XMP', '<pre class="metadisplay-xmp">' + escHtml(r.xmp_raw) + '</pre>', true);
        tabs.push({ id: 'xmp', label: '🔧 XMP', html: xmpTabHtml });
      }

      // ── Assemblage DOM ─────────────────────────────────────────────
      var fichier = r.piwigo && r.piwigo['Fichier'] ? r.piwigo['Fichier'] : '';

      var navHtml = '<div class="metadisplay-tabs" role="tablist">';
      var contentsHtml = '<div class="metadisplay-tab-contents">';
      $.each(tabs, function(i, tab) {
        var active = (i === 0);
        navHtml += '<button class="metadisplay-tab-btn' + (active ? ' active' : '') + '"'
          + ' role="tab" aria-selected="' + active + '" data-tab="' + tab.id + '">' + tab.label + '</button>';
        contentsHtml += '<div class="metadisplay-tab-content' + (active ? ' active' : '') + '"'
          + ' role="tabpanel" data-tab="' + tab.id + '">' + tab.html + '</div>';
      });
      navHtml += '</div>';
      contentsHtml += '</div>';

      var $overlay  = $('<div class="metadisplay-overlay">');
      var $modal    = $('<div class="metadisplay-modal">');
      var $header   = $('<div class="metadisplay-header">');
      var $title    = $('<div class="metadisplay-title">').text((i18n.modal_prefix || 'Metadata — ') + fichier);
      var $close    = $('<button class="metadisplay-close">').attr('title', i18n.close || 'Close').text('✕');
      var $nav      = $(navHtml);
      var $body     = $('<div class="metadisplay-body">').html(contentsHtml);
      var $footer   = $('<div class="metadisplay-footer">');
      var $expLabel = $('<span class="metadisplay-export-label">').text(i18n.export_label || 'Export:');
      var $expJSON  = $('<button class="metadisplay-export-btn" data-format="json">').html('↓&nbsp;JSON');
      var $expCSV   = $('<button class="metadisplay-export-btn" data-format="csv">').html('↓&nbsp;CSV');
      var $resizer  = $('<div class="metadisplay-resize-handle">');

      $header.append($title).append($close);
      $footer.append($expLabel).append($expJSON).append($expCSV);
      $modal.append($header).append($nav).append($body).append($footer).append($resizer);
      $('body').append($overlay).append($modal);

      // ── Drag ──────────────────────────────────────────────────────
      initDrag($modal, $header, $close);

      // ── Resize ────────────────────────────────────────────────────
      initResize($modal, $resizer);

      // ── Onglets ───────────────────────────────────────────────────
      $modal.on('click', '.metadisplay-tab-btn', function() {
        var tabId = $(this).data('tab');
        $modal.find('.metadisplay-tab-btn').removeClass('active').attr('aria-selected', 'false');
        $modal.find('.metadisplay-tab-content').removeClass('active');
        $(this).addClass('active').attr('aria-selected', 'true');
        $modal.find('.metadisplay-tab-content[data-tab="' + tabId + '"]').addClass('active');
      });

      // ── Accordéons ────────────────────────────────────────────────
      $modal.on('click', '.metadisplay-accordion-title', function() {
        $(this).next('.metadisplay-accordion-content').slideToggle(150);
        $(this).find('.metadisplay-chevron').toggleClass('open');
        $(this).toggleClass('collapsed');
      });

      // ── Recherche EXIF ────────────────────────────────────────────
      $modal.on('input', '.metadisplay-search[data-target="exif"]', function() {
        var term = $(this).val().toLowerCase().trim();
        $modal.find('.metadisplay-tab-content[data-tab="exif"] .metadisplay-accordion').each(function() {
          var $acc = $(this);
          var $rows = $acc.find('.metadisplay-table tr');
          var anyMatch = false;
          $rows.each(function() {
            var match = !term || $(this).text().toLowerCase().indexOf(term) > -1;
            $(this).toggle(match);
            if (match) anyMatch = true;
          });
          $acc.toggle(!term || anyMatch);
          if (term && anyMatch) {
            $acc.find('.metadisplay-accordion-content').show();
            $acc.find('.metadisplay-chevron').addClass('open');
            $acc.find('.metadisplay-accordion-title').removeClass('collapsed');
          }
        });
      });

      // ── Recherche XMP structuré ───────────────────────────────────
      $modal.on('input', '.metadisplay-search[data-target="xmp-struct"]', function() {
        var term = $(this).val().toLowerCase().trim();
        var $xmpTab = $modal.find('.metadisplay-tab-content[data-tab="xmp"]');
        if (term) {
          var $structAcc = $xmpTab.find('.metadisplay-xmp-struct').closest('.metadisplay-accordion');
          $structAcc.find('.metadisplay-accordion-content').show();
          $structAcc.find('.metadisplay-chevron').addClass('open');
          $structAcc.find('.metadisplay-accordion-title').removeClass('collapsed');
        }
        $xmpTab.find('.metadisplay-xmp-struct tr:not(.metadisplay-xmp-header)').each(function() {
          $(this).toggle(!term || $(this).text().toLowerCase().indexOf(term) > -1);
        });
      });

      // ── Export ────────────────────────────────────────────────────
      $modal.on('click', '.metadisplay-export-btn', function() {
        exportData(r, $(this).data('format'));
      });

      // ── Fermeture ─────────────────────────────────────────────────
      function closeModal() {
        $modal.remove(); $overlay.remove();
        $(document).off('keydown.metadisplay mousemove.metadisplay-drag mouseup.metadisplay-drag mousemove.metadisplay-resize mouseup.metadisplay-resize');
      }
      $close.on('click', closeModal);
      $overlay.on('click', closeModal);
      $(document).on('keydown.metadisplay', function(e) { if (e.key === 'Escape') closeModal(); });
    }

    // ==================================================================
    // Drag
    // ==================================================================
    function initDrag($modal, $header, $close) {
      var dragging = false, startX, startY, startLeft, startTop;

      $header.css('cursor', 'move');

      $header.on('mousedown', function(e) {
        if ($(e.target).closest($close).length) return;
        var rect = $modal[0].getBoundingClientRect();
        $modal.css({ top: rect.top + 'px', left: rect.left + 'px', transform: 'none' });
        dragging = true;
        startX = e.clientX; startY = e.clientY;
        startLeft = rect.left; startTop = rect.top;
        $modal.addClass('metadisplay-no-select');
        e.preventDefault();
      });

      $(document).on('mousemove.metadisplay-drag', function(e) {
        if (!dragging) return;
        $modal.css({ left: (startLeft + e.clientX - startX) + 'px', top: (startTop + e.clientY - startY) + 'px' });
      }).on('mouseup.metadisplay-drag', function() {
        if (dragging) { dragging = false; $modal.removeClass('metadisplay-no-select'); }
      });
    }

    // ==================================================================
    // Resize
    // ==================================================================
    function initResize($modal, $resizer) {
      var resizing = false, startX, startY, startW, startH;

      $resizer.on('mousedown', function(e) {
        resizing = true;
        startX = e.clientX; startY = e.clientY;
        startW = $modal.outerWidth(); startH = $modal.outerHeight();
        $modal.addClass('metadisplay-no-select');
        e.preventDefault(); e.stopPropagation();
      });

      $(document).on('mousemove.metadisplay-resize', function(e) {
        if (!resizing) return;
        $modal.css({
          width:      Math.max(420, startW + e.clientX - startX) + 'px',
          height:     Math.max(280, startH + e.clientY - startY) + 'px',
          'max-width':  'none',
          'max-height': 'none'
        });
      }).on('mouseup.metadisplay-resize', function() {
        if (resizing) { resizing = false; $modal.removeClass('metadisplay-no-select'); }
      });
    }

    // ==================================================================
    // Export JSON / CSV
    // ==================================================================
    function exportData(r, format) {
      var xmpParsed = parseXmpStructured(r.xmp_raw || '');
      var baseName = (r.piwigo && r.piwigo['Fichier'])
        ? r.piwigo['Fichier'].replace(/\.[^.]+$/, '')
        : 'metadata';

      if (format === 'json') {
        var xmpObj = {};
        xmpParsed.forEach(function(item) { xmpObj[item.key] = item.val; });
        var out = JSON.stringify({ piwigo: r.piwigo || {}, iptc: r.iptc || {}, exif: r.exif || {},
          gps: r.gps || null, xmp: xmpObj, faces: r.faces || [] }, null, 2);
        downloadFile(out, baseName + '_metadata.json', 'application/json');

      } else if (format === 'csv') {
        var lines = ['"Source","Cl\u00e9","Valeur"'];
        $.each(r.piwigo  || {}, function(k, v) { lines.push(csvRow('Piwigo', k, v)); });
        $.each(r.iptc    || {}, function(k, v) { lines.push(csvRow('IPTC', k, v)); });
        $.each(r.exif    || {}, function(section, fields) {
          $.each(fields, function(k, v) { lines.push(csvRow('EXIF/' + section, k, v)); });
        });
        if (r.gps && r.gps.lat !== undefined) {
          lines.push(csvRow('GPS', 'Latitude',  r.gps.lat_dms + ' (' + r.gps.lat + ')'));
          lines.push(csvRow('GPS', 'Longitude', r.gps.lon_dms + ' (' + r.gps.lon + ')'));
          if (r.gps.altitude) lines.push(csvRow('GPS', 'Altitude', r.gps.altitude));
        }
        xmpParsed.forEach(function(item) { lines.push(csvRow('XMP', item.key, item.val)); });
        // BOM UTF-8 pour Excel
        downloadFile('\uFEFF' + lines.join('\r\n'), baseName + '_metadata.csv', 'text/csv;charset=utf-8');
      }
    }

    function csvRow(source, key, val) {
      var q = function(s) { return '"' + String(s).replace(/"/g, '""') + '"'; };
      return q(source) + ',' + q(key) + ',' + q(val);
    }

    function downloadFile(content, filename, mimeType) {
      var blob = new Blob([content], { type: mimeType });
      var url  = URL.createObjectURL(blob);
      var a    = document.createElement('a');
      a.href = url; a.download = filename;
      document.body.appendChild(a); a.click();
      document.body.removeChild(a); URL.revokeObjectURL(url);
    }

    // ==================================================================
    // Parseur XMP structuré (style GIMP : Xmp.namespace.propriété)
    // ==================================================================
    function parseXmpStructured(xmpRaw) {
      if (!xmpRaw) return [];
      var RDF_NS = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';
      var XML_NS = 'http://www.w3.org/XML/1998/namespace';
      try {
        var doc = (new DOMParser()).parseFromString(xmpRaw, 'text/xml');
        if (doc.documentElement.nodeName === 'parsererror' ||
            doc.documentElement.namespaceURI === 'http://www.mozilla.org/newlayout/xml/parsererror.xml') return [];
        var results = [];
        var descs = doc.getElementsByTagNameNS(RDF_NS, 'Description');
        for (var i = 0; i < descs.length; i++) {
          var kids = descs[i].childNodes;
          for (var j = 0; j < kids.length; j++) {
            var node = kids[j];
            if (node.nodeType !== 1) continue;
            var pfx = nodePrefix(node);
            if (!pfx || pfx === 'rdf' || pfx === 'x') continue;
            xmpExtractNode(node, 'Xmp.' + pfx + '.' + node.localName, results, RDF_NS, XML_NS);
          }
        }
        return results;
      } catch(e) { return []; }
    }

    function nodePrefix(node) {
      if (node.prefix) return node.prefix;
      var n = node.nodeName || '';
      var c = n.indexOf(':');
      return c > -1 ? n.substring(0, c) : null;
    }

    function firstEl(node) {
      for (var k = 0; k < node.childNodes.length; k++)
        if (node.childNodes[k].nodeType === 1) return node.childNodes[k];
      return null;
    }

    function xmpExtractNode(node, keyBase, results, RDF_NS, XML_NS) {
      var rdfRes = node.getAttributeNS(RDF_NS, 'resource') || node.getAttribute('rdf:resource');
      if (rdfRes) { results.push({ key: keyBase, val: rdfRes }); return; }

      var fe = firstEl(node);
      if (!fe) {
        var lang = node.getAttributeNS(XML_NS, 'lang') || node.getAttribute('xml:lang');
        var val  = node.textContent.trim();
        if (lang) val = 'lang="' + lang + '" ' + val;
        if (val) results.push({ key: keyBase, val: val });
        return;
      }

      var feNS = fe.namespaceURI, feL = fe.localName;

      if (feNS === RDF_NS && (feL === 'Alt' || feL === 'Bag' || feL === 'Seq')) {
        var isAlt = feL === 'Alt', simpleVals = [], hasNested = false, idx = 0;
        var liNodes = fe.childNodes;
        for (var m = 0; m < liNodes.length; m++) {
          var li = liNodes[m];
          if (li.nodeType !== 1) continue;
          var liFirst = firstEl(li);
          if (liFirst && liFirst.namespaceURI === RDF_NS && liFirst.localName === 'Description') {
            hasNested = true; idx++;
            var subKids = liFirst.childNodes;
            for (var p = 0; p < subKids.length; p++) {
              var sn = subKids[p];
              if (sn.nodeType !== 1) continue;
              var sp = nodePrefix(sn); if (!sp) continue;
              var sv = sn.getAttributeNS(RDF_NS, 'resource') || sn.getAttribute('rdf:resource') || sn.textContent.trim();
              if (sv) results.push({ key: keyBase + '[' + idx + ']/' + sp + ':' + sn.localName, val: sv });
            }
          } else {
            var liL = li.getAttributeNS(XML_NS, 'lang') || li.getAttribute('xml:lang');
            var liV = li.textContent.trim();
            simpleVals.push(isAlt && liL ? 'lang="' + liL + '" ' + liV : liV);
          }
        }
        if (!hasNested && simpleVals.length > 0) results.push({ key: keyBase, val: simpleVals.join(', ') });
        return;
      }

      if (feNS === RDF_NS && feL === 'Description') {
        var fc = fe.childNodes;
        for (var q = 0; q < fc.length; q++) {
          var sn2 = fc[q]; if (sn2.nodeType !== 1) continue;
          var sp2 = nodePrefix(sn2); if (!sp2) continue;
          var sv2 = sn2.getAttributeNS(RDF_NS, 'resource') || sn2.getAttribute('rdf:resource') || sn2.textContent.trim();
          if (sv2) results.push({ key: keyBase + '/' + sp2 + ':' + sn2.localName, val: sv2 });
        }
        return;
      }

      var rv = node.textContent.trim();
      if (rv) results.push({ key: keyBase, val: rv });
    }

    // ==================================================================
    // Helpers UI
    // ==================================================================
    function buildAccordion(title, contentHtml, collapsed) {
      var c = !!collapsed;
      return '<div class="metadisplay-accordion">'
        + '<div class="metadisplay-accordion-title' + (c ? ' collapsed' : '') + '">'
        + '<span class="metadisplay-chevron' + (c ? '' : ' open') + '">▶</span> ' + escHtml(title)
        + '</div>'
        + '<div class="metadisplay-accordion-content"' + (c ? ' style="display:none"' : '') + '>' + contentHtml + '</div>'
        + '</div>';
    }

    function buildTableFlat(obj) {
      if (!obj || Object.keys(obj).length === 0)
        return '<p class="metadisplay-empty">' + escHtml(i18n.no_data || 'No data') + '</p>';
      var html = '<table class="metadisplay-table">';
      $.each(obj, function(k, v) {
        html += '<tr><td class="metadisplay-key">' + escHtml(String(k)) + '</td>'
              + '<td class="metadisplay-val">' + escHtml(String(v)) + '</td></tr>';
      });
      return html + '</table>';
    }

    function escHtml(str) {
      return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    return true;
  }

  if (!init()) {
    document.addEventListener('DOMContentLoaded', function() {
      if (!init()) window.addEventListener('load', init);
    });
  }
})();