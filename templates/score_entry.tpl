<div class="outer canvasBack"><div class="inner standardVertical"
  data-awards-score-editor data-prefix="{$actionid|escape}" data-adjusted="{$mod->Lang('score_mark_adjusted','{max}')|escape}"
  {if $can_autosave}data-save-url="{$autosave_url|escape}"
    data-saved="{$mod->Lang('score_saved')|escape}" data-saving="{$mod->Lang('score_saving')|escape}"
    data-unsaved="{$mod->Lang('score_unsaved')|escape}" data-failed="{$mod->Lang('score_failure')|escape}"
    data-reload="{$mod->Lang('score_reload')|escape}" data-invalid="{$mod->Lang('score_invalid')|escape}"
    data-denied="{$mod->Lang('score_denied')|escape}" data-discard="{$mod->Lang('score_discard_warning','{count}')|escape}"
    data-cancelled="{$mod->Lang('score_discard_cancelled')|escape}"{/if}>
  <p><a class="blockButton secondaryButton" href="{$summary_url|escape}">{$mod->Lang('back_category')|escape}</a></p>
  <div data-score-form>
      {$form_start}
      <input type="hidden" name="{$actionid}card_id" value="{$card_id|escape}">
      <input type="hidden" name="{$actionid}entry_id" value="{$detail.entry_id|escape}">
      <input type="hidden" name="{$actionid}edit_version" value="{$edit_version|escape}">
      <input type="hidden" name="{$actionid}generation" value="{$generation|escape}">
      <input type="hidden" name="{$actionid}content_revision" value="{$content_revision|escape}">
      {if $selected_template}<input type="hidden" name="{$actionid}template" value="{$selected_template|escape}">{/if}
      {if $challenge}<input type="hidden" name="{$actionid}discard_token" value="{$challenge.discard_token|escape}">{/if}
      <section class="infoCard smallPadded bottomMargin" aria-labelledby="{$actionid}feedback_title" data-score-feedback-block {if !$feedback_allowed && !$feedback_attempted}hidden{/if}>
        <h2 id="{$actionid}feedback_title" data-score-feedback-heading>{if $feedback_heading}{$feedback_heading|escape}{else}{$mod->Lang('entry_feedback')|escape}{/if}</h2>
        {if $feedback_allowed || !$feedback_attempted}<p id="{$actionid}feedback_help">{$mod->Lang('feedback_guidance')|escape}</p>{/if}
        <textarea id="{$actionid}score_feedback" class="textArea fullWidthInput" name="{$actionid}feedback"
          rows="12" maxlength="8000" aria-label="{$mod->Lang('entry_feedback')|escape}"{if $feedback_allowed || !$feedback_attempted} aria-describedby="{$actionid}feedback_help"{/if}
          data-score-feedback {if !$feedback_allowed}disabled{/if}>{$feedback|escape}</textarea>
      </section>
      <div class="scoreGrid">
        <div>{include file='module_file_tpl:AwardsEntries;read_only_entry.tpl' entry=$detail}</div>
        <div class="minWidthZero">
          <section class="scorePanel infoCard smallPadded bottomMargin" aria-labelledby="{$actionid}marks_title">
            <header class="columnContainer allSpaceColumn alignCenter">
              <h2 id="{$actionid}marks_title">{$mod->Lang('entry_marks')|escape}</h2>
              <p>{$mod->Lang('current_total')|escape} <strong data-score-total data-awarded-wow="{$awarded_wow|escape}">{$current_total|escape}</strong></p>
            </header>
            <p>{$mod->Lang('score_all_boxes')|escape}</p>
            <p role="status" aria-live="polite" data-score-adjustment hidden></p>
            <p aria-live="polite" role="status" data-score-status>{if $message}{$message|escape}{else}{$mod->Lang('score_save_hint')|escape}{/if}</p>
            <p data-score-recovery {if !$show_recovery}hidden{/if}><a href="{$editor_url|escape}" target="_blank" rel="noopener">{$mod->Lang('open_current_score')|escape}</a></p>
            {foreach $detail.answers as $answer}
              {if $answer.maximum > 0}
                <div class="dividerTop smallPadded{if $answer.has_mark} purpleTintBack{/if}" data-score-criterion>
                  <div class="columnContainer allSpaceColumn gapSmall">
                    <label for="{$actionid}mark_{$answer.question_reference_id}">{$answer.wording|escape}</label>
                    <span class="tinyText weightSemi purpleFront" data-score-marked {if !$answer.has_mark}hidden{/if}>{$mod->Lang('mark_scored')|escape}</span>
                  </div>
                  <p class="tinyText mutedText" id="{$actionid}maximum_{$answer.question_reference_id}">{$mod->Lang('score_mark_max',$answer.maximum)|escape}</p>
                  <input id="{$actionid}mark_{$answer.question_reference_id}" type="number" step="1" min="0" max="{$answer.maximum|escape}" inputmode="numeric"
                    name="{$actionid}marks[{$answer.question_reference_id}]" value="{$answer.mark|escape}" aria-describedby="{$actionid}maximum_{$answer.question_reference_id}"
                    data-score-mark="{$answer.question_reference_id}">
                </div>
              {/if}
            {/foreach}
            {if $challenge && $intent === 'score'}
              <button class="blockButton dangerBack" type="submit" name="{$actionid}intent" value="score" formnovalidate {if $stale}disabled{/if}>{$mod->Lang('score_discard_confirm')|escape}</button>
              <button class="blockButton secondaryButton" type="submit" name="{$actionid}intent" value="cancel" formnovalidate>{$mod->Lang('score_cancel')|escape}</button>
            {elseif !$challenge}
              <button class="blockButton purpleBack" type="submit" name="{$actionid}intent" value="score" formnovalidate {if $stale}disabled{/if}>{$mod->Lang('save_score_now')|escape}</button>
            {/if}
          </section>
          <section class="scorePanel infoCard smallPadded" aria-labelledby="{$actionid}wow_title">
            <h2 id="{$actionid}wow_title">{$mod->Lang('apply_wow')|escape}</h2>
            <p id="{$actionid}wow_help">{$mod->Lang('wow_single_award')|escape}</p>
            <div>
              <label for="{$actionid}score_wow">{$mod->Lang('wow_for_entry')|escape}</label>
              <input id="{$actionid}score_wow" type="number" step="1" min="1" max="10" inputmode="numeric" name="{$actionid}wow_points"
                value="{$wow_points|escape}" aria-describedby="{$actionid}wow_help">
              {if $wow_on_entry}<p>{$mod->Lang('wow_here')|escape}</p>{/if}
            </div>
            {if $challenge && $intent === 'wow'}
              <button class="blockButton dangerBack" type="submit" name="{$actionid}intent" value="wow" {if $stale}disabled{/if}>{$mod->Lang('score_discard_confirm')|escape}</button>
              <button class="blockButton secondaryButton" type="submit" name="{$actionid}intent" value="cancel" formnovalidate>{$mod->Lang('score_cancel')|escape}</button>
            {elseif !$challenge}
              <button class="blockButton secondaryButton" type="submit" name="{$actionid}intent" value="wow" {if $stale}disabled{/if}>{$mod->Lang('apply_wow')|escape}</button>
            {/if}
          </section>
        </div>
      </div>
      {$form_end}
      {if $can_autosave}<div hidden data-score-token>{$autosave_csrf}</div>{/if}
  </div>
  <script defer src="{$script_url|escape}"></script>
</div></div>
