<?php
/*
Plugin Name: metadata_display
Version: 1.0
Description: Affiche toutes les métadonnées (Piwigo, EXIF, XMP) d'une photo dans un popup
Plugin URI:
Author: Charles69
Author URI:
Has Settings: webmaster
*/

//================== VERSIONS ===============================
// historique des versions
/*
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

  return array(
    'image_id' => intval($params['image_id']),
    'piwigo'   => $piwigo,
    'exif'     => $exif,
    'xmp_raw'  => $xmp_raw,
  );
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
