{* Scores-owned protected category action, composed into Entries' optional header area. *}
<details class="asCategoryConflict">
  <summary class="blockButton dangerBack">{$mod->Lang('conflict')|escape}</summary>
  <div class="infoCard smallPadded topMargin">
    {$conflict_form nofilter}
    <div class="inputRow"><label for="{$reason_id|escape}">{$mod->Lang('conflict_reason')|escape}</label>
      <textarea class="textArea fullWidthInput" id="{$reason_id|escape}" name="{$actionid|escape}reason" maxlength="2000" rows="3" required></textarea>
    </div>
    <p class="tinyText">{$mod->Lang('conflict_effect')|escape}</p>
    <button class="blockButton dangerBack" type="submit">{$mod->Lang('conflict')|escape}</button>
    {$form_end nofilter}
  </div>
</details>
