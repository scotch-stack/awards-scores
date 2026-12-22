{* Answers and profiles are escaped text; files remain Entries-owned actions. *}
<div class="infoCard padWide">
  <h2>{$detail.entry_reference|escape} — {$detail.category_name|escape}</h2>
  <p>{$mod->Lang('read_only_notice')|escape}</p>
  {if $detail.profile_available}<dl>{foreach $detail.profile as $field}<dt>{$field.label|escape}</dt><dd>{$field.value|escape}</dd>{/foreach}</dl>{else}<p>{$mod->Lang('profile_unavailable')|escape}</p>{/if}
  {foreach $detail.questions as $question}
    <div class="infoCard smallPadded bottomMargin"><h3>{$question.wording|escape}</h3>
      {if $question.guidance}<p>{$question.guidance|escape}</p>{/if}
      <p>{$mod->Lang('maximum')|escape}: {$question.maximum|escape}</p><p>{$question.value|escape|nl2br}</p>
      {foreach $question.evidence as $file}<p><a href="{$file.download_url|escape}">{$file.original_name|escape}</a> ({$file.file_extension|escape}, {$file.file_size_bytes|escape} bytes)</p>{/foreach}
    </div>
  {/foreach}
  <p><a href="{$detail.back_url|escape}">{$mod->Lang('back_entries')|escape}</a></p>
</div>
