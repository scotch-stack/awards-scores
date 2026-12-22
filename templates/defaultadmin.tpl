<h2>{$mod->Lang('foundation_title')|escape}</h2>
<p>{$mod->Lang('read_only_notice')|escape}</p>
<p><strong>{$mod->Lang('readiness')|escape}:</strong> {if $capabilities.ready}{$mod->Lang('ready')|escape}{else}{$mod->Lang('unavailable')|escape} ({$capabilities.reason|escape}){/if}</p>
{$form_start}{$csrf}
<div class="pageoverflow"><p class="pagetext"><label for="{$actionid}portal_page_id">{$mod->Lang('portal_page_id')|escape}</label></p><p class="pageinput"><input id="{$actionid}portal_page_id" name="{$actionid}portal_page_id" type="number" min="0" value="{$settings.portal_page_id|escape}"></p></div>
<div class="pageoverflow"><p class="pagetext"><label for="{$actionid}judges_page_id">{$mod->Lang('judges_page_id')|escape}</label></p><p class="pageinput"><input id="{$actionid}judges_page_id" name="{$actionid}judges_page_id" type="number" min="0" value="{$settings.judges_page_id|escape}"></p></div>
<div class="pageoverflow"><p class="pageinput"><button type="submit">{$mod->Lang('save')|escape}</button></p></div>
{$form_end}
{$event_form}<label for="{$actionid}event_id">{$mod->Lang('event_id')|escape}</label> <input id="{$actionid}event_id" name="{$actionid}event_id" type="number" min="1" required> <button type="submit">{$mod->Lang('manage')|escape}</button>{$form_end}
