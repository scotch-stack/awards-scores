{* Private bounded Stage 09 models only. Hosting Design Manager supplies CSS. *}
<div class="infoCard padWide">
  <h2>{$mod->Lang('portal_title')|escape}</h2>
  {if $message}<p role="status">{$message|escape}</p>{/if}
  <p>{$mod->Lang('read_only_notice')|escape}</p>
  {if $mode == 'portal'}
    {if isset($links.profile) || isset($links.training)}<p>{if isset($links.profile)}<a href="{$links.profile|escape}">{$mod->Lang('profile_terms')|escape}</a> {/if}{if isset($links.training)}<a href="{$links.training|escape}">{$mod->Lang('training')|escape}</a> {/if}</p>{else}<p>{$mod->Lang('judges_link_unset')|escape}</p>{/if}
    {if !$terms_accepted}<p>{$mod->Lang('terms_needed')|escape}</p>{/if}
    {if $head_events}<section aria-label="{$mod->Lang('head_oversight')|escape}">
      <h3>{$mod->Lang('head_oversight')|escape}</h3>
      {foreach $head_events as $head_event}<div class="infoCard smallPadded bottomMargin">
        <h4>{$head_event.title|escape}</h4><p>{$head_event.region_label|escape}</p>
        <a class="blockButton purpleBack" href="{$head_event.url|escape}">{$mod->Lang('open_head_oversight')|escape}</a>
      </div>{/foreach}
    </section>{/if}
    {foreach $invitations as $invitation}
      <div class="infoCard smallPadded bottomMargin">
        <h3>{$invitation.event_title|escape} — {$invitation.category_name|escape}</h3>
        <p>{$mod->Lang('state')|escape}: {$invitation.state|escape}</p>
        {if $invitation.accept_form}{$invitation.accept_form}<button class="blockButton purpleBack" type="submit">{$mod->Lang('accept')|escape}</button>{$form_end}{/if}
        {if $invitation.decline_form}{$invitation.decline_form}<button class="blockButton" type="submit">{$mod->Lang('decline')|escape}</button>{$form_end}{/if}
        {if $invitation.category_url}<p><a href="{$invitation.category_url|escape}">{$mod->Lang('view_entries')|escape}</a></p>{elseif $invitation.state == 'accepted'}<p>{$mod->Lang('entries_wait')|escape}</p>{/if}
      </div>
    {foreachelse}<p>{$mod->Lang('no_invitations')|escape}</p>{/foreach}
  {elseif $mode == 'manage'}
    <h3>{$event.title|escape}</h3>
    <p>{$mod->Lang('queue_only')|escape}</p>
    {if $invite_form}{$invite_form}
      <label>{$mod->Lang('category')|escape} <select name="{$actionid}category_id" required>{foreach $categories as $category}<option value="{$category.category_id|escape}">{$category.display_name|escape}</option>{/foreach}</select></label>
      <label>{$mod->Lang('judge')|escape} <select name="{$actionid}judge_id" required>{foreach $choices as $choice}<option value="{$choice.judge_id|escape}">{$choice.display_name|escape} — {$choice.company_name|escape}</option>{/foreach}</select></label>
      <button class="blockButton purpleBack" type="submit">{$mod->Lang('invite')|escape}</button>{$form_end}{/if}
    {foreach $assignments as $assignment}
      <div class="infoCard smallPadded bottomMargin"><p>{$assignment.category_name|escape} / {$assignment.judge_name|escape}: {$assignment.state|escape}</p>
      {if $assignment.notification_state}<p>{$mod->Lang('invitation_notification')|escape}: {$assignment.notification_state|escape}</p>{/if}
      {if $assignment.conflict_notification_state}<p>{$mod->Lang('conflict_notification')|escape}: {$assignment.conflict_notification_state|escape}</p>{/if}
      {if $assignment.withdraw_form}{$assignment.withdraw_form}<label>{$mod->Lang('withdraw_reason')|escape} <input name="{$actionid}reason" maxlength="2000" required></label> <button class="blockButton" type="submit">{$mod->Lang('withdraw')|escape}</button>{$form_end}{/if}</div>
    {foreachelse}<p>{$mod->Lang('no_invitations')|escape}</p>{/foreach}
  {elseif $mode == 'head'}
    <h3>{$event.title|escape} — {$mod->Lang('head_oversight')|escape}</h3>
    {if !$entries_open}<p>{$mod->Lang('entries_wait')|escape}</p>{/if}
    {foreach $categories as $category}<p>{if $category.url}<a href="{$category.url|escape}">{$category.display_name|escape}</a>{else}{$category.display_name|escape}{/if}</p>{/foreach}
  {elseif $mode == 'category'}
    <link rel="stylesheet" href="{$entries_assets_url|escape}/css/frontend.css">
    <link rel="stylesheet" href="{$scores_assets_url|escape}/css/frontend.css">
    {if !empty($scorecard_url)}<p><a class="blockButton purpleBack" href="{$scorecard_url|escape}">{$mod->Lang('open_scorecard')|escape}</a></p>{/if}
    {include file='module_file_tpl:AwardsEntries;read_only_category.tpl' category=$entry_category category_header_actions=$category_header_actions}
  {/if}
</div>
