<?php
/*
Plugin Name: metadata_display
Version: 1.2
Description: Affiche toutes les métadonnées (Piwigo, EXIF, XMP) d'une photo dans un popup
Plugin URI:
Author: Charles69
Author URI:
Has Settings: webmaster
*/

//================== VERSIONS ===============================
// historique des versions
/*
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
add_event_handler('loc_end_page_tail', 'metadisplay_add_assets');
add_event_handler('loc_end_picture',   'metadisplay_picture_button');
add_event_handler('ws_add_methods',    'metadisplay_ws_add_methods');

// ==================== INIT ====================

function metadisplay_init()
{
  load_language('plugin.lang', METADISPLAY_PATH);
}

// ==================== ASSETS ====================

function metadisplay_add_assets()
{
  global $template;
  $template->append('footer_elements', '
  <link rel="stylesheet" href="plugins/metadata_display/template/metadata.css">
  <script src="plugins/metadata_display/metadata.js"></script>
  ');
}

// ==================== BOUTON ====================

function metadisplay_picture_button()
{
  global $template, $picture, $user;

  if (!is_admin()) return;

  $ajax_url = get_root_url() . 'ws.php?format=json&method=metadata.getAll&image_id=' . $picture['current']['id'];

  $template->set_template_dir(METADISPLAY_PATH . 'template/');
  $template->assign('METADISPLAY_AJAX_URL', $ajax_url);

  if ($user['theme'] == 'bootstrapdefault' || $user['theme'] == 'bootstrap_darkroom') {
    $tpl_file = 'metadata_button_Bootstrap.tpl';
  } else {
    $tpl_file = 'metadata_button.tpl';
  }

  $template->set_filename('metadisplay_button', $tpl_file);
  $template->concat('PLUGIN_PICTURE_ACTIONS', $template->parse('metadisplay_button', true));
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
  if (empty($params['image_id']))
    return new PwgError(WS_ERR_INVALID_PARAM, 'Missing image_id');

  $query = '
SELECT id, path, file, name, date_creation, date_available, author, comment, width, height
FROM ' . IMAGES_TABLE . '
WHERE id = ' . intval($params['image_id']);

  $row = pwg_db_fetch_assoc(pwg_query($query));
  if (!$row) return new PwgError(404, 'Image not found');

  $image_path = PHPWG_ROOT_PATH . $row['path'];
  if (!file_exists($image_path)) return new PwgError(404, 'Image file not found');

  // --- Infos Piwigo ---
  $piwigo = array_filter(array(
    'Fichier'              => $row['file'],
    'Titre'                => $row['name'],
    'Auteur'               => $row['author'],
    'Date de création'     => $row['date_creation'],
    'Disponible depuis'    => $row['date_available'],
    'Commentaire'          => $row['comment'],
    'Largeur (Piwigo)'     => $row['width']  ? $row['width']  . ' px' : null,
    'Hauteur (Piwigo)'     => $row['height'] ? $row['height'] . ' px' : null,
    'Chemin'               => $row['path'],
  ));

  // --- Dimensions réelles ---
  $size = @getimagesize($image_path);
  if ($size) {
    $piwigo['Largeur réelle'] = $size[0] . ' px';
    $piwigo['Hauteur réelle'] = $size[1] . ' px';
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
          $exif[$section][$key] = $str;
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

  return array(
    'image_id' => intval($params['image_id']),
    'piwigo'   => $piwigo,
    'exif'     => $exif,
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
