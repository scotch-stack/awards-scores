# Invitations and read-only access - AwardsScores 0.2.5

**Stage 09 closed/runtime accepted, 18 December 2026:** AwardsScores **0.2.5**
on local **vivabusinessawards.test**, with accepted Scores/Events/Entries/Judges
set **0.2.5 / 1.12.2 / 0.24.3 / 0.4.0** (Contacts **1.9.0** unchanged).
John explicitly confirms all required runtime checks passed and requests closure.
[Sole acceptance audit](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-09-close-down---18-december-2026)
records installed/source identity, user/automated evidence, exceptions and separate
follow-ons. No contract, code, source bump or installed data change at close-down.
The next stage is separately authorised Stage 10; module builds/Phase Six stay open.
Earlier prepared/pending notes retain their dated scope.

**18 December 2026 reconciliation:** real Stage 09 journeys, including normal
Head navigation and public participation, are reconciled complete in the [sole
runtime record](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-09-runtime-reconciliation---18-december-2026).
Current installed/source Scores is 0.2.5; Events 1.12.2, Entries 0.24.3 and Judges
0.4.0 match their source/register. No additional manual test round or code change
is needed; formal Stage 09 close-down is separate from this documentation review.

## Head oversight of conflicted categories · 0.3.7

The current Event Head keeps their read-only access to the category, entry
profiles, answers and private evidence when they have a declared category
conflict. Scores makes that decision in the existing Entries access-provider
contract after checking the locked Event appointment and the current judge.
Ordinary judging links still reflect the conflicted assignment. Scoring and
feedback require an active eligible assignment and editable own card.

Changing the appointment through the normal Event workflow removes the former
Head's appointment-based access. Previously saved entry or evidence links
are checked against the new appointment. A category withdrawal or replacement
still applies its existing exclusion.

## Shared-page automatic Head navigation - 0.2.5, 17 December 2026

Keep the shared CMSMS page as `{AwardsScores}`. Its default judge portal now
resolves the genuine current identity and discovers all current Head Events
through Events 1.12.2's [published appointment API](../../AwardsEvents/docs/judging_contract.md#head-appointment-discovery---1122-17-december-2026).
No Event ID, query parameter, manual URL, home-Region inference or category
invitation is required. Each Head card identifies its Event and Region and links
to the existing Head category list. Own invitations/accepted categories remain
alongside it. Zero/multiple appointments work on the same page. Agreement is
required before Head links appear; the existing terms message remains available.

Scores uses only public owner APIs; Events owns the appointment SQL. The list is
readiness-scoped, each candidate's current Event/Head/status is rechecked, and
current identity/agreement is revalidated before returning the model. There is
no discovery cache or local appointment copy. Clearing an appointment removes
its next portal link; old links still reauthorise. Head links do not bypass the
entry closing time, category exclusions, own scoring-assignment requirements or
later review rules. No marking/review functionality is introduced.

New additive portal model `head_events` rows contain event_id, region_id, title,
region_label and controller-generated url. Event/Region labels and links are
escaped by the stock template. It renders a separate Head section rather than
forcing Heads away from their own assignments. The legacy `links.head` alias is
provided when exactly one Head Event exists, preserving a useful route in older
custom wrappers. Multi-Event custom portals should merge the full head_events
section; they are not overwritten. Explicit Event parameters remain supported
for established links but do not select a Head identity or limit shared discovery.

Normal upgrade Events **1.12.2** before Scores **0.2.5**. No schema migration.
Exact untouched 0.2.4 portal content (and supported older stock) adopts the new
section; customised/named templates and data/settings remain. No installed page,
MAMS login return or Judges workspace is edited. This amendment covers normal
navigation from the existing shared Scores page; broader workspace/login/site
composition remains separate. Acceptance must follow normal login/menu/page
navigation, not count a manually constructed Head URL as the full journey.
See the [sole live checklist](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-09---invitations-actors-and-entry-access).


**16 December 2026 category-header amendment:** source 0.2.4 requires Entries
0.24.3. Conflict reporting moves off invitation cards to the top right of the
assigned category's entrant list. Native details/summary exposes a required
reason textarea using the agreed explanatory wording and an explicit warning
that declaring removes all category entry/evidence access. No JavaScript is
needed for the disclosure. The existing invitation service `declareConflict`,
POST/one-use XT token, issued operation scope, current assignment/date checks
and initial-conflict revocation remain authoritative and unchanged.

Scores' local `categoryConflictAssignment` screen helper reads only its own
exact Event/category/current-judge accepted active assignment, within the
bounded ready operation. It never calls the all-invitation screen to find a
category and is not a dependent-module content API. Head inspection without
own accepted assignment and management actors receive no judge conflict form.
Entries owns the optional trusted header area; Scores renders its own action
fragment and CSS. No answers/evidence are assembled merely to show the list.

Normal Scores upgrade adopts only exact prior stock 0.2.3 portal content
(in addition to supported older stock); customised/named templates survive.
The legacy invitation `conflict_form` variable remains empty even in preserved
custom templates. A custom category wrapper must pass `category_header_actions`
to the Entries include to display the new action. No schema or installed data
operation. See [actual Entries presentation contract](../../AwardsEntries/docs/read_only_presentation.md)
and [sole runtime record](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-09---invitations-actors-and-entry-access).


**16 December 2026 shared presentation amendment:** source 0.2.3 requires
Entries 0.24.2 and consumes its [published read-only presentation service](../../AwardsEntries/docs/read_only_presentation.md).
Scores retains assignments, permissions and navigation; entry/profile/answer/
evidence formatting belongs to Entries. No marking or review controls yet.
Exact previous stock portal/entry wrappers migrate; edited/named templates and
legacy detail variables are preserved. No schema or installed-template write.


**16 December 2026 authorised performance amendment:** 0.2.2 requires Events
1.12.1, Entries 0.24.1 and Judges 0.3.1. Each publishes a trusted-PHP
`duringReadyOperation(callable $work)` on its existing judging/identity facade.
Scores composes those synchronous boundaries around a single operation to
reuse full structural validation. They grant no actor authority or transaction;
identities, agreement, assignments, conflicts, dates, profiles and maintenance
guards remain live. Explicit capabilities are full fresh diagnostics. The
scope is never retained after callback success/failure or across requests.
Existing Entries queue/detail/evidence contracts and Contacts 1.9.0 privacy
projection remain authoritative and unchanged. No foreign-table SQL, regional
reviewer impersonation, schema migration, saved-template rewrite or server edit.
Status, query/timing evidence and the sole runtime checklist are in [Scores progress](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-09---invitations-actors-and-entry-access).
Earlier release/installed checkpoints below retain their dated evidence.

**0.2.1 guided-runtime amendment:** conflict-of-interest reporting is available
only for an accepted category once the Event's normal entry closing time has
passed (Event still Open). Pending and accepted-before-close invitations have
no conflict form; the service rejects those submissions too. Automatic opening,
live later approvals and whole-category access revocation remain unchanged.
The label is **If you know an entrant within this category or have another
perceived conflict of interest, please report it here.** The button is
**Declare conflict of interest**. Source/register 0.2.1 is automatically verified
(three targeted suites/81 checks, changed-file PHP 8.4/7.4 parses), with installed journeys open.
John confirms installed 0.2.1 and pending accept/decline only; latest runtime accepted
0.1.0. Stock stored templates use the existing language keys and need no content
rewrite. Preserve customised templates; update any hardcoded captions manually.

Original Stage 09 **0.2.0** source baseline, 11 December 2026: source/automated ready, awaiting
installed runtime acceptance. Fourteen Scores suites/371 checks, fourteen
owner suites/1,122 checks, 50 PHP syntax and 30 actual PHP 7.4 application parses
pass. The sole evidence/runtime record is [Scores progress](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-09---invitations-actors-and-entry-access).
Latest runtime-accepted Scores remains **0.1.0** until John confirms the new release.
No installed page, template, module upgrade or production operation is implied.

## Dependencies and upgrade

Current minimums: CMSMSExt 1.5.4, MAMS 1.2.2, Regions 0.10.4,
AwardsEvents **1.12.2**, AwardsEntries **0.24.3**, AwardsJudges **0.3.1**.
Entries transitively requires Contacts **1.9.0**. Standard unmodified owners
are sufficient. Runtime support remains the [foundation contract](foundation_contract.md):
CMSMS >=2.2.16, 64-bit PHP >=7.4, actual CMSMS mysqli connection, enforced
CHECKs, MySQL 8.0.16-8.4 / MariaDB 10.6-11.8. Native evidence is local PHP 8.4 /
MariaDB 11.8; PHP 7.4 parsing is not older-runtime execution.

Normal Module Manager upgrade preserves all existing owned/dependency data,
settings and edited/named templates. Relational schema **1** and provider wire
protocol **1** remain unchanged: existing storage already holds these states,
operation references and stable outbox identities. No answer/profile/evidence
copies, new uploads, scheduler registration, account creation API or migration.

Upgrade adds missing `AwardsScores::portal` and `AwardsScores::entry` Design
Manager types and stock templates `Awards Scores portal` / `Awards Scores entry`.
The foundation notice type/default stays preserved. New types use unique owned
names on collision; wrong-type selections refuse. Repeated upgrades preserve
edited defaults and named copies. No automatic conversion of an old custom
foundation notice into a functional portal: select/copy the new portal type.
Hosting Design Manager supplies BBWA CSS; the shared entry/category wrappers additionally link Entries-owned frontend/review CSS. No inline styles.

## Current authority and published owner boundaries

Scores independently resolves Central admin (**Manage Awards Scores**, real
admin module entry point), current active regional owner, and exclusive current
judge. Identity is never an assignment. Every private operation rechecks current
session/account/terms and exact Event/Region/category. Central management reads
through Entries also retain Entries' own **Manage Awards Entries** permission.
Changing appointment takes effect on the next request. Availability is a new
selection preference, not revocation of existing accepted work or issued invitations.

Use Judges `GetJudgeService()->getCurrentJudgeContext()`, `getEligibility()`,
`lockEligibility()`, `listSelectionFacts()`, `lockSelectionFact()` and
`registerScoresReference()`. Pool selection already requires completed setup,
agreement and availability, plus sharing for a different Region. No fake Judges
manager actor or use of its profile/repository/page helpers as dependent APIs.
When an assigned judge is absent from the current eligible selection pool, the
management status uses the durable judge ID rather than an unauthorised profile
lookup. Exact category names come from the published Event category summaries.

Events' judging facade supplies actual Event/Head/lifecycle/date/recipe facts;
its deliberate dependent `GetEventService()->listEventCategorySummaries()` and
`getCurrentOpenEventSummaryForRegion()` supply bounded discovery. Internal
presentation/reviewer models and Entries-only `getEntryReadyRecipe()` are not
substitutes. Entries' judging facade is the sole private content boundary.

## Invitation service

`GetInvitationService()` returns `AwardsScoresInvitationService`:

```text
inviteJudge(eventId,categoryId,judgeId,operationId,replacementSlotId=null): array
acceptInvitation(assignmentId,operationId): array
declineInvitation(assignmentId,operationId): array
withdrawInvitation(assignmentId,reason,operationId): array
declareConflict(assignmentId,reason,operationId): array
```

IDs validate before PHP coercion: positive int or canonical decimal string,
1..2147483647. Operation ID is 32 lowercase hex; PHP callers supply a fresh
identity and reuse it only to reconcile that exact operation. HTTP forms issue
session/actor/action/scope-bound operation IDs with two-hour validity, plus the
real one-use XT token; all mutations require POST even when XT bypass is configured.

Invite/withdraw require current Central or owning Region. Accept/decline/conflict
require the exact invited logged-in exclusive judge with agreement. Event and
category must be Open. Every category has a separate pending invitation; account
setup and Head appointment never accept one. Non-null replacementSlotId refuses:
replacement is Stage 12, not a partially functional placeholder.

Invite/accept/decline/withdraw return exactly:

```text
{contract_version:1,operation_id,assignment_id,session_id,judge_id,
 state:'pending'|'accepted'|'declined'|'withdrawn',card_id:int|null}
```

Initial conflict uses the same shape with `state:'conflicted'`. Acceptance alone
creates one empty draft card. Withdrawal is pending-only; accepted work requires
the later replacement workflow. Initial conflict requires accepted work after
entries close, with no marks/wow/feedback and an editable draft card; it retains history/
card identity and revokes private access immediately. No deletion or late conflict
workflow is exposed. Conflicted/withdrawn/replaced category exclusions override
Head oversight there, while the appointment remains valid for other categories.

Exact committed replay validates current authority plus operation actor, target,
kind and canonical input digest, and returns the original bounded result. Compact
`operations.result_identity` holds `[assignment_id,state,card_id]`; immutable
assignment/session anchors reconstruct the other fields. Reusing the ID for
different inputs/actor refuses. Reasons are validated and included in the digest;
free-text reason bodies are not copied into audit/outbox. No deleted score or
comment snapshot is retained.

All writes join Events' sole transaction on cmsms()->GetDb(), maintenance order
Events -> Entries -> Judges -> Scores, then Event/category/Judge/session/assignment/
card/children. First invitation creates one real Scores session, calls Entries'
`bindCategory()` (which itself records Events' marker), registers Judges' reference,
and writes assignment, operation, audit and outbox atomically. Existing orphaned/
mismatched bindings refuse, never create an unlocked replacement session.

Known callback storage conflicts with native 1020/1062/1205/1213 and an acknowledged
outer rollback map to reload/HTTP 409. No automatic retry. Events commit/rollback
uncertainty remains an error, not a known refusal; explicitly reconcile operation
identity before acting again. Independent concurrent requests cannot add duplicate
live assignments or duplicate business notifications.

Nested Scores calls share a foundation-readiness check only for the lifetime of
one `duringReadyOperation()` callback; errors clear that scope in `finally`.
Explicit `getCapabilities()` always reads afresh. Identity, agreement, assignment,
appointment, owner scope and live transaction/maintenance checks are never cached.
This avoids repeating the same schema handshake inside one provider/transaction
operation without retaining an access grant or readiness result for later requests.

## Entry, Head and participant providers

Existing normal CMSMS event handlers still supply Entries' access/participant
providers and Judges' participation provider. No direct discovery shortcut.

Access decisions use Entries' exact validated scope/requester plus real current
Judges context, current Events context and Scores-owned assignment/session facts.
The decision joins the shared transaction to verify the permanent owner gate and
matching session/generation. It never calls the full Entry view or Contacts.
The owner chain remains Contacts -> Entries access-only -> Scores decision.

Read requires Event lifecycle Open, `now >= applications_close_utc`, agreement,
exclusive account and active accepted exact assignment, or current Event Head
oversight without a category exclusion. Head oversight covers all frozen Event
categories; first real inspection of an otherwise uninvited category establishes
a genuine bound session, without acceptance or public participation. This read
therefore has a durable lifecycle consequence. Mark operations are **always denied**
in 0.2.2; own accepted assignment is a prerequisite for Stage 10, not a mark grant now.

Queue/detail/profile and Word delivery remain Entries-owned and reauthorise on
every request. Only coherent submitted Judge-ready entries are returned, with
current answers, exact frozen maxima (including zero), bounded live profile and
opaque evidence URLs. Draft/Changes pending, other categories/Events and revoked
URLs refuse. No private review, payment, account email, filesystem path or other
judge's card reaches a screen. Existing evidence action verifies ownership,
hash/size and attachment/nosniff/private-no-store headers. No host-rule or controlled
go-live acceptance is claimed.

Participant changes now coordinate live empty-card metadata: real admission,
removal/revision advances category generation and every card edit version in
the same Entries transaction. Missing/mismatched providers, closed/ever-confirmed/
submitted states refuse. Unexpected marks/wow/feedback refuse until Stage 10
implements their full atomic invalidation/discard protocol. This is not a first-mark
freeze or an implementation of submission/confirmation locks.

`hasAcceptedParticipation(eventId,judgeId)` returns exactly
`{contract_version:1,event_id,judge_id,accepted:bool}` from active accepted exact-Event
assignments, independent of numerical scoring. Judges' existing public service/tags
apply Event/account/agreement gates, deduplicate/sort and expose their fixed public
field allow-list. Availability does not remove accepted public participation.

## Pages, actions and template variables

Scores Options retains `portal_page_id` (zero unset), and adds `judges_page_id`
(zero unset) for the **existing** Judges workspace containing its normal tag.
Destinations must be active local CMSMS pages; generated frontend links use a
positive page ID and one escaping pass. Judges links target its published `profile`
and `training` actions; Judges itself controls agreement/private training checks
and placeholders. Scores neither reads its internal page settings nor creates a
new agreement/training workflow. John configures normal MAMS protection/login
routing on both workspaces. No credentials, token grants or arbitrary return URL.

```smarty
{AwardsScores} {* regional owner: current Open Event; judge: invitations *}
{AwardsScores action='portal'} {* automatically discovers current Head Events *}
{AwardsScores action='manage' event_id=123}
{AwardsScores action='head' event_id=123}
```

Central uses the module's admin Event-ID navigation and Options. Source-generated
`category` takes event_id/category_id; `entry` takes entry_id; neither accepts a
client actor or card owner. Factory `portal` receives mode, message, bounded
event/categories/choices/assignment/invitation/queue rows and generated forms/links;
factory `entry` receives `detail` containing escaped profile/question/answer rows,
maxima and existing evidence URLs. `template` must belong to the action's owned
portal/entry type. Named custom copies need these variables/forms retained; the
factory files are the exact reference, not a promise to rewrite installed content.
All private output is noncacheable/no-store. No browser local-storage drafts.

## Queue-only notifications and later features

John explicitly chose queue-only for Stage 09. Outbox contains scope/judge IDs,
kind and `sha256(kind + ':' + assignment_id)` operation_key, making separate
invitation operations identifiable even after a later re-invitation. Kinds are
`category_invitation` and `initial_conflict` (owning-Region alert, delivery later).
Invitation acceptance/withdrawal/decline/conflict suppresses unsent invitation work.
No recipient, rendered body, password, answer, agreement proof or conflict text
is persisted there. Stage 14 will resolve current recipients through the published
Judges/Regions APIs, render protected portal links and implement dispatch/retry/
attention/scheduling. This release sends no Scores mail and registers no Scores job.

No marking/wow/feedback/autosave (10), submission/review/permanent participant lock
workflow (11), late replacement/deletion (12), results/ties (13), dispatch/reminders
(14), selected-page cutover (15) or production judging readiness. Bound owner
erasure/reset/uninstall remains blocked; populated cleanup needs a separate policy.

