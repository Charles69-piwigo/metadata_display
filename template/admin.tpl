{* metadata_display — page de configuration *}

<div class="titrePage">
  <h2>Metadata Display &mdash; Configuration</h2>
</div>

<form method="post" action="{$U_ACTION}">

  <fieldset>
    <legend>Qui peut voir le bouton de m&eacute;tadonn&eacute;es ?</legend>

    <table class="table2" style="width:auto; border:none">

      <tr>
        <td style="width:30px; vertical-align:middle">
          <input type="radio" name="metadisplay_access" id="acc_admin" value="admin"
            {if $METADISPLAY_ACCESS == 'admin'}checked="checked"{/if}>
        </td>
        <td style="vertical-align:middle; padding:8px 12px">
          <label for="acc_admin">
            <strong>Administrateurs uniquement</strong><br>
            <small style="color:#888">Comportement par d&eacute;faut. Seuls les admins voient le bouton.</small>
          </label>
        </td>
      </tr>

      <tr>
        <td style="width:30px; vertical-align:middle">
          <input type="radio" name="metadisplay_access" id="acc_registered" value="registered"
            {if $METADISPLAY_ACCESS == 'registered'}checked="checked"{/if}>
        </td>
        <td style="vertical-align:middle; padding:8px 12px">
          <label for="acc_registered">
            <strong>Utilisateurs enregistr&eacute;s</strong><br>
            <small style="color:#888">Tout utilisateur connect&eacute; peut consulter les m&eacute;tadonn&eacute;es.</small>
          </label>
        </td>
      </tr>

      <tr>
        <td style="width:30px; vertical-align:middle">
          <input type="radio" name="metadisplay_access" id="acc_all" value="all"
            {if $METADISPLAY_ACCESS == 'all'}checked="checked"{/if}>
        </td>
        <td style="vertical-align:middle; padding:8px 12px">
          <label for="acc_all">
            <strong>Tout le monde</strong><br>
            <small style="color:#888">Y compris les visiteurs non connect&eacute;s (mode galerie publique).</small>
          </label>
        </td>
      </tr>

    </table>
  </fieldset>

  <p style="margin-top:16px">
    <input type="hidden" name="pwg_token" value="{$PWG_TOKEN}">
    <input type="submit" name="submit" value="Enregistrer" class="submit">
  </p>

</form>