<div class="outer canvasBack"><div class="inner standardVertical">
  <header class="pageHeader bottomMargin"><div>
    <h1 class="pageTitle">{$category.category_name|escape} &mdash; {$mod->Lang('scorecard_title')|escape}</h1>
    <p class="pageSubtitle">{$category.event_title|escape}</p>
  </div></header>
  <p><a class="blockButton secondaryButton" href="{$category_url|escape}">{$mod->Lang('back_entries')|escape}</a></p>
  <div class="infoCard padWide bottomMargin">
    <p>{$mod->Lang('score_progress',$scored_count,count($category.entries))|escape}</p>
    <p>{if $has_wow}{$mod->Lang('wow_allocated')|escape}{else}{$mod->Lang('wow_missing')|escape}{/if}</p>
    <p>{if $ranked}{$mod->Lang('feedback_missing_count',$feedback_missing_count)|escape}{else}{$mod->Lang('feedback_wait')|escape}{/if}</p>
  </div>
  {foreach $category.entries as $entry}
    <div class="infoCard smallPadded bottomMargin">
      <h2>{$entry.business_name|default:$entry.entry_reference|escape}</h2>
      {if $entry.business_name}<p class="tinyText mutedText">{$entry.entry_reference|escape}</p>{/if}
      <p>{if $entry.scored}{$entry.score|escape}{else}{$mod->Lang('entry_unscored')|escape}{/if}
        {if $entry.requiring_feedback}<span class="statusBadge judgingBadge">{$mod->Lang('top_three_score')|escape}</span>{/if}
        {if $entry.wow} &middot; {$mod->Lang('wow_entry',$entry.wow)|escape}{/if}
        {if $entry.requiring_feedback} &middot; {if $entry.missing_feedback}{$mod->Lang('feedback_missing')|escape}{else}{$mod->Lang('feedback_saved')|escape}{/if}{/if}
      </p>
      {if $entry.feedback_pending}
        <a class="blockButton purpleBack" href="{$entry.edit_url|escape}">{$mod->Lang('give_feedback')|escape}</a>
      {elseif $entry.scored}
        <a class="blockButton secondaryButton draftBadge inkFront" href="{$entry.edit_url|escape}">{if $entry.feedback_added}{$mod->Lang('entry_scored_feedback_added')|escape}{else}{$mod->Lang('entry_scored_action')|escape}{/if}</a>
      {else}
        <a class="blockButton purpleBack" href="{$entry.edit_url|escape}">{$mod->Lang('edit_entry_score')|escape}</a>
      {/if}
    </div>
  {foreachelse}
    <p>{$mod->Lang('no_entries')|escape}</p>
  {/foreach}
</div></div>
