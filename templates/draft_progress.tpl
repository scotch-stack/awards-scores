<div class="chipRow">
  <span class="infoCard smallPadded">{$mod->Lang('scored_count',$progress.scored)|escape}</span>
  <span class="infoCard smallPadded">{$mod->Lang('unscored_count',$progress.unscored)|escape}</span>
  <span class="infoCard smallPadded">{if $progress.wow_points === null}{$mod->Lang('wow_available')|escape}{else}{$mod->Lang('wow_awarded',$progress.wow_points)|escape}{/if}</span>
</div>
