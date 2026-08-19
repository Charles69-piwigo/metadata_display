<?php
if (!defined('PHPWG_ROOT_PATH')) die('Hacking attempt!');

// ── Installation ───────────────────────────────────────────
function plugin_install()
{
  // Insère le paramètre de config avec sa valeur par défaut.
  // ON DUPLICATE KEY évite d'écraser une valeur déjà présente
  // (ex. : réinstallation sans désinstallation préalable).
  $query = '
INSERT INTO ' . CONFIG_TABLE . ' (param, value, comment)
VALUES (
  "metadisplay_access",
  "admin",
  "metadata_display : acces au bouton (admin | registered | all)"
)
ON DUPLICATE KEY UPDATE param = param
;';
  pwg_query($query);
}

// ── Activation (mise à jour depuis une ancienne version) ───
function plugin_activate($plugin_id, $plugin_version, &$errors)
{
  // Garantit l'existence du paramètre même si le plugin était
  // installé avant l'introduction de la page de config.
  $query = '
INSERT IGNORE INTO ' . CONFIG_TABLE . ' (param, value, comment)
VALUES (
  "metadisplay_access",
  "admin",
  "metadata_display : acces au bouton (admin | registered | all)"
)
;';
  pwg_query($query);
}

// ── Désinstallation ────────────────────────────────────────
function plugin_uninstall()
{
  $query = '
DELETE FROM ' . CONFIG_TABLE . '
WHERE param = "metadisplay_access"
;';
  pwg_query($query);
}

// ── Désactivation ──────────────────────────────────────────
function plugin_deactivate() {}