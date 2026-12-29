<?php
/*
Plugin Name: metadata_display
Version: auto
Description: Affiche les métadonnées (Piwigo, IPTC , EXIF, XMP) d'une photo dans un popup
Plugin URI: https://piwigo.org/ext/extension_view.php?eid=1075
Author: Charles69
Author URI:
Has Settings: webmaster
*/

/*
 * Copyright (C) 2026 Charles69
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Logiciel libre : vous pouvez le redistribuer et le modifier selon les termes de la GNU General
 * Public License publiée par la Free Software Foundation, en version 2 ou, à votre choix, toute
 * version ultérieure. Il est distribué SANS AUCUNE GARANTIE. Texte complet : fichier LICENSE.
 */

//================== VERSIONS ===============================
// historique des versions
/*
version 2.0 - 29/12/2026 (regroupe 1.4.1, 1.4.2 et 1.4.3)
  compatible Piwigo 16.5 et 17
  licence du plugin : GPL version 2 ou ultérieure (fichier LICENSE)
  texte du bouton traduit (il était toujours en français)
  garde dans les fichiers de langue, index.php ajouté dans template
  Piwigo 17 / thème Macadamia : le bouton Métadonnées ne réagissait pas, le pied
  de page de ce thème n'affiche pas « footer_elements ». Le script passe par le
  chargeur du cœur (func_combine_script), affiché par tous les thèmes en 16 comme
  en 17 ; bouton ajouté avec add_picture_button
  Macadamia : icône visible (elle était blanche sur le fond blanc du menu) ;
  après un changement de photo en plein écran, métadonnées de la photo affichée
  script et style chargés seulement si le bouton est affiché
  sécurité : la méthode web service metadata.getAll applique désormais le même
  contrôle d'accès que le bouton (metadisplay_access) et ne renvoie les
  métadonnées que si la photo est visible par l'utilisateur (albums autorisés
  et niveau d'accès de la photo, via get_sql_condition_FandF comme le cœur de
  Piwigo). Corrige une fuite : un visiteur pouvait lire métadonnées et chemin
  de photos privées en énumérant les id (recommandations
  github.com/Piwigo/Piwigo/wiki/Security-and-coding).

version 1.4 - 22/04/2026
  présentation structurée par onglet
  fenêtre déplaçable et redimensionnable
  export des data en csv et json
  affichage selon admin, user et guest
  traduction Fr Uk

version 1.3 - 20/04/2026
  ajouté IPTC
  modifé : remplacement des nombres standards par le texte correspondant

version 1.2 - 18/04/2026
  ajouté section "Géolocalisation GPS" avec coordonnées DMS + liens OpenStreetMap/Google Maps
  ajouté section "Visages tagués" dans le popup (formats MPReg, MWG-RS, Lightroom)

version 1.1 - 18/04/2026
  corrigé erreur sur chargt JQuery

version 1.0 - 18/04/2026
  affiche un bouton i (info) qui affiche les métadonnées de la photo
*/


if (!defined('PHPWG_ROOT_PATH')) die('Hacking attempt!');

define('METADISPLAY_ID',   basename(dirname(__FILE__)));
define('METADISPLAY_PATH', PHPWG_PLUGINS_PATH . METADISPLAY_ID . '/');

add_event_handler('init',              'metadisplay_init');
add_event_handler('loc_begin_page_header', 'metadisplay_add_css');
add_event_handler('loc_begin_page_tail', 'metadisplay_add_script');
add_event_handler('loc_end_picture',   'metadisplay_picture_button');
add_event_handler('ws_add_methods',    'metadisplay_ws_add_methods');

// ==================== INTERNATIONALISATION ====================

function metadisplay_is_fr()
{
  global $user;
  return isset($user['language']) && substr($user['language'], 0, 2) === 'fr';
}

function metadisplay_piwigo_labels($is_fr)
{
  return $is_fr ? array(
    'file'           => 'Fichier',
    'title'          => 'Titre',
    'author'         => 'Auteur',
    'date_creation'  => 'Date de création',
    'date_available' => 'Disponible depuis',
    'comment'        => 'Commentaire',
    'width_piwigo'   => 'Largeur (Piwigo)',
    'height_piwigo'  => 'Hauteur (Piwigo)',
    'path'           => 'Chemin',
    'width_real'     => 'Largeur réelle',
    'height_real'    => 'Hauteur réelle',
  ) : array(
    'file'           => 'File',
    'title'          => 'Title',
    'author'         => 'Author',
    'date_creation'  => 'Creation date',
    'date_available' => 'Available since',
    'comment'        => 'Comment',
    'width_piwigo'   => 'Width (Piwigo)',
    'height_piwigo'  => 'Height (Piwigo)',
    'path'           => 'Path',
    'width_real'     => 'Actual width',
    'height_real'    => 'Actual height',
  );
}

function metadisplay_iptc_labels($is_fr)
{
  return $is_fr ? array(
    '2#005' => 'Titre',
    '2#010' => 'Priorité',
    '2#015' => 'Catégorie',
    '2#020' => 'Catégories supp.',
    '2#025' => 'Mots-clés',
    '2#040' => 'Instructions spéciales',
    '2#055' => 'Date de création',
    '2#060' => 'Heure de création',
    '2#080' => 'Auteur',
    '2#085' => 'Titre auteur',
    '2#090' => 'Ville',
    '2#092' => 'Sous-localisation',
    '2#095' => 'Province/État',
    '2#100' => 'Code pays',
    '2#101' => 'Pays',
    '2#103' => 'Référence originale',
    '2#105' => 'Titre court',
    '2#110' => 'Crédit',
    '2#115' => 'Source',
    '2#116' => 'Copyright',
    '2#120' => 'Légende',
    '2#122' => 'Auteur légende',
  ) : array(
    '2#005' => 'Title',
    '2#010' => 'Priority',
    '2#015' => 'Category',
    '2#020' => 'Suppl. categories',
    '2#025' => 'Keywords',
    '2#040' => 'Special instructions',
    '2#055' => 'Creation date',
    '2#060' => 'Creation time',
    '2#080' => 'Author',
    '2#085' => 'Author title',
    '2#090' => 'City',
    '2#092' => 'Sub-location',
    '2#095' => 'Province/State',
    '2#100' => 'Country code',
    '2#101' => 'Country',
    '2#103' => 'Original reference',
    '2#105' => 'Headline',
    '2#110' => 'Credit',
    '2#115' => 'Source',
    '2#116' => 'Copyright',
    '2#120' => 'Caption',
    '2#122' => 'Caption author',
  );
}

function metadisplay_js_i18n($is_fr)
{
  return $is_fr ? array(
    'tab_location'   => '🌍 Localisation',
    'modal_prefix'   => 'Métadonnées — ',
    'search_exif'    => '🔍 Filtrer les données EXIF…',
    'search_xmp'     => '🔍 Filtrer les balises XMP…',
    'gps_section'    => '📍 Coordonnées GPS',
    'faces_section'  => '👤 Visages tagués',
    'xmp_structured' => 'Balises XMP structurées',
    'xmp_raw_title'  => 'XMP brut',
    'col_name'       => 'Nom',
    'col_cx'         => 'Centre X',
    'col_cy'         => 'Centre Y',
    'col_w'          => 'Largeur',
    'col_h'          => 'Hauteur',
    'export_label'   => 'Exporter :',
    'no_data'        => 'Aucune donnée',
    'close'          => 'Fermer',
  ) : array(
    'tab_location'   => '🌍 Location',
    'modal_prefix'   => 'Metadata — ',
    'search_exif'    => '🔍 Filter EXIF data…',
    'search_xmp'     => '🔍 Filter XMP tags…',
    'gps_section'    => '📍 GPS Coordinates',
    'faces_section'  => '👤 Tagged faces',
    'xmp_structured' => 'Structured XMP tags',
    'xmp_raw_title'  => 'Raw XMP',
    'col_name'       => 'Name',
    'col_cx'         => 'Center X',
    'col_cy'         => 'Center Y',
    'col_w'          => 'Width',
    'col_h'          => 'Height',
    'export_label'   => 'Export:',
    'no_data'        => 'No data',
    'close'          => 'Close',
  );
}

// ==================== INIT ====================

function metadisplay_init()
{
  load_language('plugin.lang', METADISPLAY_PATH);
}

// ==================== ASSETS ====================

function metadisplay_add_css()
{
  global $template, $page;
  if (!isset($page['image_id']) || !metadisplay_user_authorized()) return;

  $css = METADISPLAY_PATH . 'template/metadata.css';
  $template->append('head_elements', '<link rel="stylesheet" href="' . $css . '?v=' . @filemtime($css) . '">');
}

function metadisplay_add_script()
{
  global $template, $page;
  if (empty($page['metadisplay_button'])) return; // posé par metadisplay_picture_button

  // Chargeur de scripts du cœur, et pas « footer_elements » : le thème Macadamia (Piwigo 17) ne l'affiche pas
  $template->func_combine_script(array(
    'id'      => 'metadata_display',
    'load'    => 'footer',
    'require' => 'jquery',
    'path'    => 'plugins/' . METADISPLAY_ID . '/metadata.js',
    'version' => @filemtime(METADISPLAY_PATH . 'metadata.js'),
  ));
  $i18n_json = json_encode(metadisplay_js_i18n(metadisplay_is_fr()), JSON_UNESCAPED_UNICODE);
  $template->block_footer_script(array(), 'window.metadisplayI18n = ' . $i18n_json . ';');
}

// ==================== BOUTON ====================

// Contrôle d'accès : mêmes règles pour le bouton et pour la méthode web service
// (recommandations Piwigo "Security and coding" : le contrôle d'accès ne doit
// pas reposer uniquement sur l'affichage).
function metadisplay_user_authorized()
{
  global $conf;

  $access = isset($conf['metadisplay_access']) ? $conf['metadisplay_access'] : 'admin';

  switch ($access) {
    case 'admin':
      return is_admin();
    case 'registered':
      return !is_a_guest();
    case 'all':
      return true;
  }

  return false;
}

function metadisplay_picture_button()
{
  global $template, $picture, $user, $page;

  // ── Vérification d'accès ─────────────────────────────────
  if (!metadisplay_user_authorized()) return;
 
  // ── Suite inchangée ──────────────────────────────────────
  $ajax_url = get_root_url() . 'ws.php?format=json&method=metadata.getAll&image_id=' . $picture['current']['id'];
 
  $template->set_template_dir(METADISPLAY_PATH . 'template/');
  $template->assign('METADISPLAY_AJAX_URL', $ajax_url);
 
  if ($user['theme'] == 'bootstrapdefault' || $user['theme'] == 'bootstrap_darkroom') {
    $tpl_file = 'metadata_button_Bootstrap.tpl';
  } else {
    $tpl_file = 'metadata_button.tpl';
  }
 
  $template->set_filename('metadisplay_button', $tpl_file);
  $template->add_picture_button($template->parse('metadisplay_button', true));
  $page['metadisplay_button'] = true;
}

// ==================== WEB SERVICE ====================

function metadisplay_ws_add_methods($arr)
{
  $service = &$arr[0];
  $service->addMethod(
    'metadata.getAll',
    'metadisplay_ws_get_all',
    array('image_id' => array('default' => null)),
    'Récupère toutes les métadonnées d\'une image',
    null,
    array('admin_status' => ACCESS_GUEST)
  );
}

function metadisplay_ws_get_all($params, &$service)
{
  global $conf;

  if (empty($params['image_id']))
    return new PwgError(WS_ERR_INVALID_PARAM, 'Missing image_id');

  // ── Contrôle d'accès : mêmes règles que le bouton ────────
  if (!metadisplay_user_authorized())
    return new PwgError(403, 'Access denied');

  // ── La photo doit être visible par l'utilisateur ─────────
  // Jointure sur les albums et filtres du cœur de Piwigo (albums interdits au
  // niveau d'accès insuffisant), comme le fait picture.php pour une photo.
  $query = '
SELECT DISTINCT img.id, img.path, img.file, img.name, img.date_creation,
  img.date_available, img.author, img.comment, img.width, img.height
FROM ' . IMAGES_TABLE . ' AS img
  INNER JOIN ' . IMAGE_CATEGORY_TABLE . ' AS ic ON ic.image_id = img.id
' . get_sql_condition_FandF(
    array(
      'forbidden_categories' => 'ic.category_id',
      'forbidden_images' => 'img.id',
    ),
    "\n  AND "
  ) . '
WHERE img.id = ' . intval($params['image_id']) . '
LIMIT 1';

  $row = pwg_db_fetch_assoc(pwg_query($query));
  if (!$row) return new PwgError(404, 'Image not found');

  $image_path = PHPWG_ROOT_PATH . $row['path'];
  if (!file_exists($image_path)) return new PwgError(404, 'Image file not found');

  $is_fr = metadisplay_is_fr();
  $lbl   = metadisplay_piwigo_labels($is_fr);

  // --- Infos Piwigo ---
  $piwigo = array_filter(array(
    $lbl['file']           => $row['file'],
    $lbl['title']          => $row['name'],
    $lbl['author']         => $row['author'],
    $lbl['date_creation']  => $row['date_creation'],
    $lbl['date_available'] => $row['date_available'],
    $lbl['comment']        => $row['comment'],
    $lbl['width_piwigo']   => $row['width']  ? $row['width']  . ' px' : null,
    $lbl['height_piwigo']  => $row['height'] ? $row['height'] . ' px' : null,
    $lbl['path']           => $row['path'],
  ));

  // --- Dimensions réelles ---
  $size = @getimagesize($image_path);
  if ($size) {
    $piwigo[$lbl['width_real']]  = $size[0] . ' px';
    $piwigo[$lbl['height_real']] = $size[1] . ' px';
  }

  // --- EXIF complet (par section) ---
  // Sections et champs binaires à ignorer
  $skip_sections = array('THUMBNAIL');
  $skip_keys     = array('MakerNote', 'UserComment', 'JPEGInterchangeFormat', 'JPEGInterchangeFormatLength');

  $exif = array();
  if (function_exists('exif_read_data')) {
    $exif_raw = @exif_read_data($image_path, null, true);
    if ($exif_raw) {
      foreach ($exif_raw as $section => $fields) {
        if (!is_array($fields)) continue;
        if (in_array($section, $skip_sections)) continue;
        foreach ($fields as $key => $val) {
          if (in_array($key, $skip_keys)) continue;
          if (is_array($val)) {
            $val = implode(', ', array_map(function($v) {
              return is_array($v) ? '' : strval($v);
            }, $val));
          }
          $str = strval($val);
          // Convertir en UTF-8 valide si nécessaire
          if (!mb_check_encoding($str, 'UTF-8')) {
            $str = mb_convert_encoding($str, 'UTF-8', 'ISO-8859-1');
          }
          // Ignorer les champs qui semblent binaires
          if (mb_strlen($str, 'UTF-8') > 500 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $str)) continue;
          $exif[$section][$key] = metadisplay_translate_exif_value($key, $str);
        }
      }
    }
  }

  // --- XMP brut ---
  $xmp_raw = metadisplay_extract_xmp($image_path);

  // --- Tags visages (extraits du XMP) ---
  $faces = metadisplay_extract_faces($xmp_raw);

  // --- Géolocalisation (extraite de l'EXIF GPS) ---
  $gps = metadisplay_extract_gps($image_path);

  // --- IPTC ---
  $iptc = metadisplay_extract_iptc($image_path, $is_fr);

  return array(
    'image_id' => intval($params['image_id']),
    'piwigo'   => $piwigo,
    'exif'     => $exif,
    'iptc'     => $iptc,
    'faces'    => $faces,
    'gps'      => $gps,
    'xmp_raw'  => $xmp_raw,
  );
}

// ==================== EXTRACTION GPS ====================

function metadisplay_extract_gps($image_path)
{
  if (!function_exists('exif_read_data')) return null;

  $exif = @exif_read_data($image_path, 'GPS');
  if (!$exif || !isset($exif['GPSLatitude']) || !isset($exif['GPSLongitude'])) return null;

  $lat = metadisplay_gps_rational_to_decimal($exif['GPSLatitude']);
  $lon = metadisplay_gps_rational_to_decimal($exif['GPSLongitude']);
  if ($lat === null || $lon === null) return null;

  $lat_ref = isset($exif['GPSLatitudeRef'])  ? $exif['GPSLatitudeRef']  : 'N';
  $lon_ref = isset($exif['GPSLongitudeRef']) ? $exif['GPSLongitudeRef'] : 'E';
  if ($lat_ref === 'S') $lat = -$lat;
  if ($lon_ref === 'W') $lon = -$lon;

  $result = array(
    'lat'     => round($lat, 7),
    'lon'     => round($lon, 7),
    'lat_dms' => metadisplay_decimal_to_dms($lat, $lat >= 0 ? 'N' : 'S'),
    'lon_dms' => metadisplay_decimal_to_dms($lon, $lon >= 0 ? 'E' : 'O'),
  );

  if (isset($exif['GPSAltitude'])) {
    $parts = explode('/', $exif['GPSAltitude']);
    if (count($parts) === 2 && $parts[1] != 0) {
      $alt = round($parts[0] / $parts[1], 1);
      $alt_ref = isset($exif['GPSAltitudeRef']) ? intval($exif['GPSAltitudeRef']) : 0;
      if ($alt_ref === 1) $alt = -$alt;
      $result['altitude'] = $alt . ' m';
    }
  }

  return $result;
}

function metadisplay_gps_rational_to_decimal($coord)
{
  if (!is_array($coord) || count($coord) !== 3) return null;
  $val = 0;
  $divisors = array(1, 60, 3600);
  foreach ($coord as $i => $frac) {
    $parts = explode('/', (string)$frac);
    $num = count($parts) === 2 && $parts[1] != 0 ? $parts[0] / $parts[1] : floatval($frac);
    $val += $num / $divisors[$i];
  }
  return $val;
}

function metadisplay_decimal_to_dms($decimal, $ref)
{
  $abs = abs($decimal);
  $deg = floor($abs);
  $min = floor(($abs - $deg) * 60);
  $sec = round((($abs - $deg) * 60 - $min) * 60, 1);
  return $deg . '°' . $min . '\'' . $sec . '"' . $ref;
}

// ==================== EXTRACTION VISAGES ====================

function metadisplay_extract_faces($xmp)
{
  if (!$xmp) return array();
  $faces = array();

  // Format MPReg (Windows/Microsoft)
  if (preg_match_all('/<MPReg:PersonDisplayName>([^<]+)<\/MPReg:PersonDisplayName>/i', $xmp, $names) &&
      preg_match_all('/<MPReg:Rectangle>([^<]+)<\/MPReg:Rectangle>/i', $xmp, $rects)) {
    $count = min(count($names[1]), count($rects[1]));
    for ($i = 0; $i < $count; $i++) {
      $coords = array_map('trim', explode(',', $rects[1][$i]));
      if (count($coords) === 4) {
        $faces[] = array(
          'nom'     => trim($names[1][$i]),
          'x'       => floatval($coords[0]),
          'y'       => floatval($coords[1]),
          'w'       => floatval($coords[2]),
          'h'       => floatval($coords[3]),
          'methode' => 'MPReg',
        );
      }
    }
  }

  // Format MWG-RS avec balises (Digikam, XnView…)
  if (preg_match_all('/<mwg-rs:Name>([^<]+)<\/mwg-rs:Name>/i', $xmp, $mwg_names)) {
    preg_match_all('/<stArea:x>([^<]+)<\/stArea:x>/i', $xmp, $xs);
    preg_match_all('/<stArea:y>([^<]+)<\/stArea:y>/i', $xmp, $ys);
    preg_match_all('/<stArea:w>([^<]+)<\/stArea:w>/i', $xmp, $ws);
    preg_match_all('/<stArea:h>([^<]+)<\/stArea:h>/i', $xmp, $hs);
    $count = min(count($mwg_names[1]), count($xs[1]), count($ys[1]), count($ws[1]), count($hs[1]));
    for ($i = 0; $i < $count; $i++) {
      $nom = trim($mwg_names[1][$i]);
      $already = false;
      foreach ($faces as $f) { if ($f['nom'] === $nom) { $already = true; break; } }
      if (!$already) {
        $faces[] = array(
          'nom'     => $nom,
          'x'       => floatval($xs[1][$i]),
          'y'       => floatval($ys[1][$i]),
          'w'       => floatval($ws[1][$i]),
          'h'       => floatval($hs[1][$i]),
          'methode' => 'MWG-RS',
        );
      }
    }
  }

  // Format MWG-RS avec attributs (Lightroom)
  if (preg_match_all('/mwg-rs:Name="([^"]+)"/i', $xmp, $mwg_names)) {
    preg_match_all('/stArea:x="([^"]+)"/i', $xmp, $xs);
    preg_match_all('/stArea:y="([^"]+)"/i', $xmp, $ys);
    preg_match_all('/stArea:w="([^"]+)"/i', $xmp, $ws);
    preg_match_all('/stArea:h="([^"]+)"/i', $xmp, $hs);
    $count = min(count($mwg_names[1]), count($xs[1]), count($ys[1]), count($ws[1]), count($hs[1]));
    for ($i = 0; $i < $count; $i++) {
      $nom = trim($mwg_names[1][$i]);
      $already = false;
      foreach ($faces as $f) { if ($f['nom'] === $nom) { $already = true; break; } }
      if (!$already) {
        $faces[] = array(
          'nom'     => $nom,
          'x'       => floatval($xs[1][$i]),
          'y'       => floatval($ys[1][$i]),
          'w'       => floatval($ws[1][$i]),
          'h'       => floatval($hs[1][$i]),
          'methode' => 'MWG-RS',
        );
      }
    }
  }

  return $faces;
}

// ==================== TRADUCTION VALEURS EXIF STANDARD ====================

function metadisplay_translate_exif_value($key, $val)
{
  static $maps = array(
    'Orientation' => array(
      1 => 'Normal',
      2 => 'Miroir horizontal',
      3 => 'Rotation 180°',
      4 => 'Miroir vertical',
      5 => 'Miroir + rotation 270°',
      6 => 'Rotation 90°',
      7 => 'Miroir + rotation 90°',
      8 => 'Rotation 270°',
    ),
    'ResolutionUnit' => array(
      1 => 'Sans unité',
      2 => 'Pouces',
      3 => 'cm',
    ),
    'YCbCrPositioning' => array(
      1 => 'Centré',
      2 => 'Co-sité',
    ),
    'ExposureProgram' => array(
      0 => 'Non défini',
      1 => 'Manuel',
      2 => 'Normal (Auto)',
      3 => 'Priorité ouverture',
      4 => 'Priorité vitesse',
      5 => 'Profondeur de champ',
      6 => 'Action',
      7 => 'Portrait',
      8 => 'Paysage',
    ),
    'MeteringMode' => array(
      0  => 'Inconnu',
      1  => 'Moyenne',
      2  => 'Pondérée centrale',
      3  => 'Spot',
      4  => 'Multi-spot',
      5  => 'Multi-zone',
      6  => 'Partielle',
      255 => 'Autre',
    ),
    'WhiteBalance' => array(
      0 => 'Auto',
      1 => 'Manuel',
    ),
    'LightSource' => array(
      0  => 'Inconnu',
      1  => 'Lumière du jour',
      2  => 'Fluorescent',
      3  => 'Tungstène',
      4  => 'Flash',
      9  => 'Beau temps',
      10 => 'Nuageux',
      11 => 'Ombre',
      17 => 'Lumière standard A',
      18 => 'Lumière standard B',
      19 => 'Lumière standard C',
      20 => 'D55',
      21 => 'D65',
      22 => 'D75',
      23 => 'D50',
      255 => 'Autre',
    ),
    'Flash' => array(
      0x00 => 'Pas de flash',
      0x01 => 'Flash déclenché',
      0x05 => 'Flash déclenché, retour non détecté',
      0x07 => 'Flash déclenché, retour détecté',
      0x08 => 'Flash non déclenché (auto)',
      0x09 => 'Flash déclenché (auto)',
      0x0D => 'Flash déclenché, auto, retour non détecté',
      0x0F => 'Flash déclenché, auto, retour détecté',
      0x10 => 'Pas de flash (fonction absente)',
      0x18 => 'Pas de flash (auto, fonction absente)',
      0x20 => 'Pas de flash (réduction yeux rouges)',
      0x41 => 'Flash déclenché, réduction yeux rouges',
      0x45 => 'Flash déclenché, réduction yeux rouges, retour non détecté',
      0x47 => 'Flash déclenché, réduction yeux rouges, retour détecté',
      0x49 => 'Flash déclenché, auto, réduction yeux rouges',
      0x4D => 'Flash déclenché, auto, réduction yeux rouges, retour non détecté',
      0x4F => 'Flash déclenché, auto, réduction yeux rouges, retour détecté',
    ),
    'ExposureMode' => array(
      0 => 'Auto',
      1 => 'Manuel',
      2 => 'Bracketing auto',
    ),
    'SceneCaptureType' => array(
      0 => 'Standard',
      1 => 'Paysage',
      2 => 'Portrait',
      3 => 'Nuit',
    ),
    'GainControl' => array(
      0 => 'Aucun',
      1 => 'Faible gain +',
      2 => 'Fort gain +',
      3 => 'Faible gain -',
      4 => 'Fort gain -',
    ),
    'Contrast' => array(
      0 => 'Normal',
      1 => 'Doux',
      2 => 'Fort',
    ),
    'Saturation' => array(
      0 => 'Normal',
      1 => 'Faible',
      2 => 'Élevée',
    ),
    'Sharpness' => array(
      0 => 'Normal',
      1 => 'Doux',
      2 => 'Fort',
    ),
    'SubjectDistanceRange' => array(
      0 => 'Inconnu',
      1 => 'Macro',
      2 => 'Courte distance',
      3 => 'Longue distance',
    ),
    'ColorSpace' => array(
      1     => 'sRGB',
      65535 => 'Non calibré',
    ),
    'CustomRendered' => array(
      0 => 'Normal',
      1 => 'Personnalisé',
    ),
    'SensingMethod' => array(
      1 => 'Non défini',
      2 => 'Zone à une puce',
      3 => 'Zone à deux puces',
      4 => 'Zone à trois puces',
      5 => 'Zone séquentielle couleur',
      7 => 'Trilinéaire',
      8 => 'Couleur séquentielle linéaire',
    ),
  );

  if (!isset($maps[$key])) return $val;
  $int = intval($val);
  if (isset($maps[$key][$int])) {
    return $maps[$key][$int] . ' (' . $val . ')';
  }
  return $val;
}

// ==================== EXTRACTION IPTC ====================

function metadisplay_extract_iptc($image_path, $is_fr = true)
{
  $size = @getimagesize($image_path, $info);
  if (!$size || !isset($info['APP13'])) return array();

  $iptc = @iptcparse($info['APP13']);
  if (!$iptc) return array();

  $labels = metadisplay_iptc_labels($is_fr);

  $result = array();
  foreach ($iptc as $tag => $values) {
    if (!isset($labels[$tag])) continue;
    $val = implode(', ', array_map(function($v) {
      if (!mb_check_encoding($v, 'UTF-8')) {
        $v = mb_convert_encoding($v, 'UTF-8', 'ISO-8859-1');
      }
      return $v;
    }, $values));
    if ($val !== '') $result[$labels[$tag]] = $val;
  }

  return $result;
}

// ==================== EXTRACTION XMP ====================

function metadisplay_extract_xmp($filepath)
{
  $fp = @fopen($filepath, 'rb');
  if (!$fp) return null;

  $soi = fread($fp, 2);
  if ($soi !== "\xFF\xD8") { fclose($fp); return null; }

  while (!feof($fp)) {
    $marker = fread($fp, 2);
    if (!$marker || strlen($marker) !== 2 || $marker[0] !== "\xFF") break;
    $type = ord($marker[1]);
    if ($type === 0xDA || $type === 0xD9) break;
    if ($type === 0x01 || ($type >= 0xD0 && $type <= 0xD7)) continue;
    $len_bytes = fread($fp, 2);
    if (strlen($len_bytes) !== 2) break;
    $len = unpack('n', $len_bytes)[1] - 2;
    if ($len <= 0) break;
    $data = fread($fp, $len);
    if ($type === 0xE1) {
      $xmp_id = "http://ns.adobe.com/xap/1.0/\0";
      if (substr($data, 0, strlen($xmp_id)) === $xmp_id) {
        fclose($fp);
        return substr($data, strlen($xmp_id));
      }
    }
  }
  fclose($fp);
  return null;
}
