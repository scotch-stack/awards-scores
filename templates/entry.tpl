{* Scores owns navigation; Entries owns the entire read-only entry body. *}
<link rel="stylesheet" href="{$entries_assets_url|escape}/css/frontend.css">
<link rel="stylesheet" href="{$entries_assets_url|escape}/css/review.css">
<div class="outer canvasBack aeReviewDetail"><div class="inner standardVertical">
<p>{$mod->Lang('read_only_notice')|escape}</p>
<p><a class="blockButton secondaryButton" href="{$detail.back_url|escape}">{$mod->Lang('back_entries')|escape}</a></p>
{include file='module_file_tpl:AwardsEntries;read_only_entry.tpl' entry=$detail.presentation}
</div></div>
