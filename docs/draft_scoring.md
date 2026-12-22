# AwardsScores draft scoring and dashboard

Stage 10 adds a private, editable category scorecard to the existing protected
Scores portal. The dashboard and category list distinguish scored entries,
the wow recipient and required feedback. Operational submission and review
belong to Stage 11. Runtime acceptance is recorded in the
[build progress](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-10---marks-wow-points-autosave-and-feedback).

## Dashboard refinement · 0.3.1

My categories and My profile are ordinary CMSMS navigation tabs. The second tab
hosts the [AwardsJudges self-profile component](../../AwardsJudges/docs/dashboard_profile.md).
Judges owns the recorded first name, profile forms, tokens, validation, NDA/terms,
and protected training link. Scores POSTs to `update_dashboard_profile` and
forwards its allowlisted `profile_operation` to Judges. The active tab and
success or validation message stay on the dashboard. Upgrade AwardsJudges to
**0.4.1** before AwardsScores **0.3.1**.

The revised Categories tab adds each editable assignment's scored and unscored
counts and the state of its single wow allocation. The current judge's accepted
category uses the Scores `editable_category.tpl` component. It renders direct
editor links, each Entry's draft status, and the category's remaining feedback
work. The editor's return link goes to that category. Existing scorecard and
read-only URLs remain available to their authorised actors.

Scores obtains the counts from `GetScoringService()->getOwnProgress(cardId)`.
The method uses the same current-judge, card, locked roster and scoring rules as
the editor. It returns IDs, counts, generation, completed totals and wow
allocation facts. The dashboard and category template receive the progress they
display.

The stock portal and score-entry templates are migrated on upgrade when they
match a recognised factory copy. For an edited portal, merge the `portal`
and `category` branches from the current Scores factory. In the category
branch replace the old `scorecard_url` button with the `category_progress`
switch:

```smarty
{if isset($category_progress)}
  {include file='module_file_tpl:AwardsScores;editable_category.tpl'}
{else}
  {include file='module_file_tpl:AwardsEntries;read_only_category.tpl' category=$entry_category category_header_actions=$category_header_actions}
{/if}
```

In an edited Scores entry editor, `summary_url` leads back to the category.
Use the `back_category` label for that link. For the portal's tab switch, merge
the current stock markup including `dashboard_tab`, `categories_tab_url`,
`profile_tab_url`, `judge_first_name` and the trusted `profile_panel.main_html`
and `profile_panel.sidebar_html` fragments. The older portal hook below
describes the 0.3.0 factory.

## Scoring-page refinement · 0.3.2

The marks and wow controls use separately headed cards inside the same CMSMS
form. **Save and Return** uses the normal score intent and redirects with HTTP
303 to the authorised card's category after saving. **Award Wow Points** is an
explicit intent that can flush the current marks and apply the one replaceable
allocation. It leaves the entrant open. Validation and confirmation responses
remain on the editor. Cancelling a discard warning keeps the attempted inputs
visible and leaves saved feedback and the award intact.

Since 0.3.9, clearing the recipient's wow box and choosing **Award Wow Points**
removes the allocation. The server requires the current recipient and a current
card version. **Save and Return** saves the marks and feedback. The award is
changed only through its separate action.

The browser caps a whole-number mark above the field's displayed maximum before
autosave and manual submit. Its polite adjustment message is separate from the
persistent save status. The server validates marks against the frozen recipe.
For an edited score-entry template, adopt the current factory's two cards,
always-loaded score script, `data-adjusted` message and `data-score-adjustment`
status. Keep the existing named inputs, different submit intents and
confirmation fields. Upgrade replaces the exact previous stock score-entry
templates. Edited and named templates retain their contents.

Since 0.3.4, leaving a mark field or submitting the editor removes leading
zeros from whole-number marks. For example, `02` becomes `2` and `000` becomes
`0`. The usual field maximum still applies. The manual form parser accepts
the same padded marks when JavaScript is unavailable.

## Category scores · 0.3.3

The editable entrant list shows the judge's saved total in **Status / Score**
once all mark fields have a value. A completed total can be zero. The same
calculation supplies the draft feedback ranking, including the current wow
award. An incomplete entrant shows **Scoring incomplete**. The wow recipient
still has a label and a light-gold row while their scoring is incomplete.

The own-judge `getOwnProgress` projection adds `entry_totals`, keyed by
completed Entry ID. The row markup uses the shared BBWA warm-gold
`submittedBadge` colour. Portals that include the shipped
`editable_category.tpl` pick up the new display from that file. For a portal
with its own copy of the entrant table, merge the status column and recipient
row markup from that component. The normal upgrade preserves saved drafts.

## Feedback layout · 0.3.5

The score editor shows a full-width feedback card above the entrant and marks.
The top three distinct places show their place and score on this judge's
card, including ties. Other ranked entries show their score.
The running total includes valid entered marks and the saved wow award.
Highlighted questions show **Scored** for any valid mark, including zero.

The normal upgrade replaces recognised stock score-entry templates. For an
edited or named template, merge the new factory structure so the feedback
card and both score panels use the same form. Keep the existing fields,
submit intents and save hooks. Adopt `data-score-feedback-heading`,
`data-score-total` with `data-awarded-wow`, and the
`data-score-criterion` / `data-score-marked` pairs for live updates.

## Category actions and feedback · 0.3.11

The editable list offers **Score this entry** while marks are incomplete.
After ranking opens, every entrant shows **Add Feedback** until the judge saves
a comment. The muted **Score Added and Feedback Added** action reopens the
editor. Both summaries mark the top three distinct score levels, including ties.
A completed entry shows **Entry Scored** while ranking is paused. Only the
marked top-three entries need feedback for completion.

Clearing a saved mark or the wow award pauses ranking and feedback across the
category. Restoring both prerequisites reopens feedback and recalculates the
places. All unchanged entries retain their comments through a rank change.
For a custom portal that copies the table markup, merge the placement marker
and action from `editable_category.tpl`. For an edited summary, merge those
parts from `scorecard.tpl`. The upgrade updates recognised stock summaries.

## Service and transaction

`AwardsScores::GetScoringService()` exposes:

```php
getOwnCard(int $cardId, ?int $editorEntryId = null): array
savePatch(int $cardId, array $patch, int $expectedVersion, int $generation, ?string $discardToken = null, ?int $editorEntryId = null): array
```

`getOwnCard` returns the contract version, card/Event/category/Region IDs,
generation and edit version, a map of Entry IDs to content revisions, marks
by Entry and question reference, the current wow allocation, and current private
feedback by Entry. It also returns `scored_entry_ids`, `entry_totals`,
`feedback_pending_entry_ids` for all ranked entrants without comments,
`feedback_required_entry_ids`, `missing_feedback_entry_ids`, `ranked` and
`complete`. `complete` describes draft readiness for the current queue.

A nonempty patch may contain `marks` (items with integer `entry_id`,
`question_reference_id`, `content_revision`, and integer or null `mark`),
`wow` (null or an object with integer `entry_id`, `content_revision` and
`points`), and `feedback` (items with integer `entry_id` and string `text`).
Omitted fields are left alone. Null clears a mark or the wow allocation. Zero
is a mark. Blank feedback clears an eligible comment. Feedback is normalised
to LF with surrounding whitespace trimmed and bounded to 8,000 UTF-8 bytes
per item. Mark and feedback lists each accept up to 512 items per patch.
Duplicate targets and coercion of mark/wow values are refused. All positive
frozen maxima count, including optional evidence questions. Zero-point
questions remain display-only.

Scores resolves the current judge. Events owns the outer transaction, Event
state and question recipe. Entries owns the category lock and
`getParticipantsLocked()` Entry revisions. Judges owns the account/agreement
check under exclusion. Scores locks the exact session, accepted assignment and
editable card before checking every referenced Entry and loading draft rows.
The ordinary Entries `authorizeEntryAccess(entryId, 'mark')` read enables the
same own-card boundary through Scores' existing provider. A write validates
again in the shared transaction. The Entries presentation facade supplies the
current Entry/answers/evidence for display. It is called outside the draft
transaction and the editor checks that the generation and selected Entry
revision still agree.

Success returns `contract_version:1`, `ok:true`, `edit_version`, `generation`,
`scored_entry_count`, `entry_count`, `wow_allocated`,
`feedback_required_entry_ids` and `complete`. The top three distinct
criteria-plus-wow totals include all tied entrants. Since 0.3.8, ranking and
feedback wait for every current Entry to have its marks and for the judge to
award wow points to one entrant. If a mark or the award is missing, saved
comments are retained and completed mark totals stay visible. The autosave
client uses the committed scored and entry counts plus the wow flag to
enable feedback for every ranked entrant.

With an optional `editorEntryId` on this card, the read and successful save
also return `editor_feedback` for that entry only. It is null until that entry
is eligible, then contains `place` (null outside the top three), `joint`
and the full `score`. It is
calculated under the same draft lock as the feedback rules.

Rank changes preserve feedback, so score or wow edits need no discard
confirmation. Stale judge discard tokens fail with reload guidance. The
existing Entries confirmation POST still applies to feedback affected by
source removal or revision. Entries receives the count and its own operation
metadata. Scores clears affected marks and wow, recalculates eligibility and
advances draft versions in the same roster transaction.

MariaDB can refuse a simultaneous source operation with a native snapshot
conflict. The shared transaction rolls back the source change. Reload the
Entry before retrying the original approval or return. A fresh request sees
the committed mark and can apply the change using the current roster.

## CMSMS transport and templates

`scorecard` opens a private summary by `card_id`. `score_entry` takes
`card_id` and `entry_id`. `save_scores` is the normal CMSMS form POST.
It can apply manual marks, the eligible comment, and a requested wow change
in one patch. `autosave_scores` is a CMSMS POST using `card_id`,
`edit_version`, `generation`, a JSON `score_patch` up to 65,536 bytes, and
an optional `discard_token`. An optional `entry_id` requests a localised
`feedback_heading` on success for the entry open in the editor. The autosave
POST has its own single-use XT token and replies with refreshed `csrf_fields`
on accepted-token responses.
HTTP edit/generation versions are returned as decimal strings and the browser
sends mark/wow content revisions as decimal strings to preserve BIGINT
precision. The PHP service uses integer revisions. JSON responses use
`private, no-store`. Invalid input is 400, unauthorised/expired token is
403, a stale version/discard challenge is 409, and unavailable or uncertain
state is 503. Successful and error JSON contains no feedback, answer text or
evidence paths.

The `score entry` factory loads the versioned `score-autosave.js` script.
Keep the `data-awards-score-editor` root and its message/URL attributes,
the `data-score-form`, `data-score-token`, `data-score-status`,
`data-score-recovery`, `data-score-mark`, `data-score-feedback-block` and
`data-score-feedback` hooks together. Keep the existing named form inputs
and independent manual and automatic token fields. The script serialises
changes, waits for a verified acknowledgement, and preserves input on failure.
Normal in-editor navigation and wow changes wait for the queue. The editor
root's `awardsScoresDraft.flush()` resolves to true on a successful flush.
It resolves to false on cancellation or failure. Stage 11 can use it for its
submission action. The script stores no drafts in browser storage.

Scores registers the `scorecard` and `score entry` Design Manager template
types. Each action can load a selected template of its own type. Custom
scoring templates can start from the factory markup and retain the hooks
above. Existing Scores portal templates that differ from stock are preserved.
In a custom portal's category branch, insert this immediately before the
shared category include:

```smarty
{if !empty($scorecard_url)}
  <p><a class="blockButton purpleBack" href="{$scorecard_url|escape}">{$mod->Lang('open_scorecard')|escape}</a></p>
{/if}
```

The controller supplies `scorecard_url` only for the current judge's accepted
draft. Entries still renders the ordinary entrant list and private evidence.
The existing protected page and `{AwardsScores}` tag remain the setup for this
stage. Use the existing Design Manager styles.

Upgrade via the normal CMSMS module upgrade. Scores schema and the existing owner
protocols remain at version 1. AwardsScores 0.3.1 requires Events 1.12.2,
Entries 0.24.3 and Judges 0.4.1. Only recognised stock Scores templates migrate automatically.
Custom templates, settings, accepted assignments and category bindings are
preserved. The [stage progress](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-10---marks-wow-points-autosave-and-feedback)
contains verification and the single installed acceptance checklist.
