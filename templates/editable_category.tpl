{* Only the accepted judge's editable category uses this table. *}
<div class="aeRegionalReview aeReadOnlyEntries">
  <header class="pageHeader bottomMargin">
    <div><h2 class="pageTitle">{$entry_category.category_name|escape}</h2><p class="pageSubtitle">{$entry_category.event_title|escape}</p></div>
    {if !empty($category_header_actions)}<div class="headerActions">{$category_header_actions nofilter}</div>{/if}
  </header>
  <div class="infoCard smallPadded bottomMargin">
    {include file='module_file_tpl:AwardsScores;draft_progress.tpl' progress=$category_progress}
    <p>{if $category_progress.ranked}{$mod->Lang('feedback_missing_count',$category_progress.feedback_missing)|escape}{else}{$mod->Lang('feedback_wait')|escape}{/if}</p>
  </div>
  <div class="dataTable"><table class="aeReviewTable">
    <thead><tr><th scope="col">{$mod->Lang('entrant')|escape}</th><th scope="col">{$mod->Lang('category')|escape}</th><th scope="col">{$mod->Lang('status_score')|escape}</th><th scope="col">{$mod->Lang('score_column')|escape}</th></tr></thead>
    <tbody>{foreach $entry_category.entries as $entry}
      <tr{if $entry.wow !== null} class="submittedBadge"{/if}>
        <td data-label="{$mod->Lang('entrant')|escape}">{include file='module_file_tpl:AwardsEntries;read_only_entrant.tpl' entrant_name=$entry.entrant_name business_name=$entry.business_name}</td>
        <td data-label="{$mod->Lang('category')|escape}">{$entry_category.category_name|escape}</td>
        <td data-label="{$mod->Lang('status_score')|escape}">
          {if $entry.score !== null}{$entry.score|escape}{else}{$mod->Lang('entry_unscored')|escape}{/if}
          {if $entry.top_three}<br><span class="statusBadge judgingBadge">{$mod->Lang('top_three_score')|escape}</span>{/if}
          {if $entry.wow !== null}<br>{$mod->Lang('wow_recipient',$entry.wow)|escape}{/if}
          {if $entry.missing_feedback}<br>{$mod->Lang('feedback_missing')|escape}{/if}
        </td>
        <td data-label="{$mod->Lang('score_column')|escape}">
          {if $entry.feedback_pending}
            <a class="blockButton purpleBack fullButton" href="{$entry.score_url|escape}">{$mod->Lang('give_feedback')|escape}</a>
          {elseif $entry.score !== null}
            <a class="blockButton secondaryButton draftBadge inkFront fullButton" href="{$entry.score_url|escape}">{if $entry.feedback_added}{$mod->Lang('entry_scored_feedback_added')|escape}{else}{$mod->Lang('entry_scored_action')|escape}{/if}</a>
          {else}
            <a class="blockButton purpleBack fullButton" href="{$entry.score_url|escape}">{$mod->Lang('score_this_entry')|escape}</a>
          {/if}
        </td>
      </tr>
    {foreachelse}<tr><td colspan="4">{$mod->Lang('no_entries')|escape}</td></tr>{/foreach}</tbody>
  </table></div>
</div>
