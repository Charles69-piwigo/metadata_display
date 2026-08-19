<?php
/*
  Page de configuration du plugin metadata_display.
  Accessible via : Admin Piwigo → Plugins → Metadata Display → Réglages
*/

if (!defined('PHPWG_ROOT_PATH')) die('Hacking attempt!');

// Réservé aux administrateurs
if (!is_admin()) access_denied();

global $conf, $template, $page;

// ── Valeurs autorisées ─────────────────────────────────────
$valid_access = array('admin', 'registered', 'all');

// ── Traitement du formulaire ───────────────────────────────
if (isset($_POST['submit']))
{
  check_pwg_token(); // protection CSRF

  $access = (isset($_POST['metadisplay_access'])
             && in_array($_POST['metadisplay_access'], $valid_access))
            ? $_POST['metadisplay_access']
            : 'admin';

  conf_update_param('metadisplay_access', $access);
  $conf['metadisplay_access'] = $access; // mise à jour immédiate en mémoire

  $page['infos'][] = 'Configuration enregistrée.';
}

// ── Valeur courante ────────────────────────────────────────
$current_access = isset($conf['metadisplay_access'])
                  ? $conf['metadisplay_access']
                  : 'admin';

// ── Assignation Smarty ─────────────────────────────────────
$template->assign(array(
  'METADISPLAY_ACCESS' => $current_access,
  'U_ACTION'           => get_root_url() . 'admin.php?page=plugin-metadata_display',
  'PWG_TOKEN'          => get_pwg_token(),
));

$template->set_filenames(array(
  'metadisplay_admin' => METADISPLAY_PATH . 'template/admin.tpl'
));
$template->assign_var_from_handle('ADMIN_CONTENT', 'metadisplay_admin');