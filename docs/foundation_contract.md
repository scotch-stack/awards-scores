# AwardsScores foundation contract - 0.1.0

Historical accepted Stage 08 contract. Stage 09 source **0.2.2** extends it with
[invitations and read-only access](invitations_access.md); that release awaits
its own installed runtime acceptance. The original foundation acceptance below
does not accept the newer workflows.

Stage 08 **closed/runtime accepted, 11 December 2026**, at **0.1.0** on local
**vivabusinessawards.test**, by John's guided confirmations/cleanup and explicit
close-down request. Source/register/installed/tested/latest accepted agree. This is an
installable XTModule foundation, not operational judging. The sole implementation,
automated evidence and user acceptance record is [Scores progress](../../../instructions/phasesix/JudgingProcessAwardsScoresInstructions/progress.md#stage-08---foundation-and-relational-schema).
Installed identity comes from John's confirmation and runtime probe, not a fresh
query at closure. No assignment or later workflow acceptance is inferred. See the
[maintained Scores brief](../../../instructions/AwardsScoresInstructions/current_context.md).

## Dependencies and readiness

Direct minimums: CMSMSExt 1.5.4, MAMS 1.2.2, Regions 0.10.4, AwardsEvents 1.12.0,
AwardsEntries 0.24.0 and AwardsJudges 0.3.0. Entries requires Contacts 1.9.0;
Judges retains its own scheduler/image dependencies. Upgrade owners first. No
foreign module/core change, dependency-table SQL or hard dependency back to Scores.

CMSMS minimum 2.2.16; explicit PHP 7.4+, 64-bit; actual CMSMS mysqli connection.
MySQL **8.0.16 through 8.4**, MariaDB **10.6 through 11.8**. The MySQL floor is
narrower than Events because Scores requires enforced CHECK constraints. Disabled
MariaDB session checks or non-enforced MySQL owned checks refuse readiness.
Native tests exercise PHP 8.4.21/MariaDB 11.8.6, not every supported combination;
PHP 7.4 verification is parsing, not runtime execution.

`AwardsScores::GetJudgingService()` returns `AwardsScoresJudgingService`:

```text
getCapabilities(): array
lockMaintenanceGuard(AwardsEventsJudgingTransaction tx): void
```

Capabilities are exactly `{contract_version:1,schema_contract:'AwardsScores:judging:1',
ready:bool,reason:null|string}`. Reasons: upgrade_required, storage_unavailable,
dependency_unavailable, configuration_required, unsupported_runtime. Readiness
checks engines/collation, exact columns/defaults/nullability, required full keys,
owned RESTRICT foreign keys, CHECK expression identity/enforcement, maintenance
state and required public owner capabilities. It creates/repairs nothing.
Ready means the foundation is sound; it does not mean judging is enabled.

## Registered provider seams

Normal CMSMS AddEventHandler registration and matching event files supply:

| Requesting owner/event | Scores factory and interface |
|---|---|
| Entries JudgingAccessProviderRequested | GetJudgingAccessProvider(): AwardsEntriesJudgingAccessProvider |
| Entries JudgingParticipantProviderRequested | GetJudgingParticipantProvider(): AwardsEntriesJudgingParticipantProvider |
| Judges ParticipationProviderRequested | GetParticipationProvider(): AwardsJudgesParticipationProvider |

All return protocol 1. Owners retain strict request/result validation and
terminal failure on duplicate/invalid registration; Scores never bypasses discovery
by directly invoking another owner's private adapter. Existing owner data remains
usable without Scores.

Access `authorizeCategory/authorizeEntry(scope,requester,operation)` returns exactly
`{contract_version:1,allowed:false,role:null,judge_id:null,reason:'denied'}` when
ready. It never grants a Head exception. Accepted participation always returns
`{contract_version:1,event_id,judge_id,accepted:false}`. Existing public Judges
output therefore remains empty. Failed readiness throws, never grants/publishes.

The participant provider joins maintenance, then uses the public held Event/
Entries gate APIs and an actual matching Scores session to report exactly
`{contract_version:1,binding_key,category_state,submitted_count,ever_confirmed}`.
Missing/mismatched binding/generation/session refuses; it never creates an empty
session. Counts use ordered current locking reads. `applyParticipantChange()`
asserts the live transaction and refuses with provider_unavailable. Real atomic
membership/invalidation is deliberately unavailable until its later consumer work.
Unbound ordinary Entries changes continue normally. Bound incomplete workflow
cannot be modified as though a placeholder were successful.

No install, upgrade, settings save or provider discovery creates a category
session, invitation, assignment, card, binding, judge reference or terms acceptance.
The first real atomic binding/reference writes belong to Stage 09 invitations.

## Identity, transaction and security boundary

Scores resolves its own central_admin, regional_owner and judge identities.
Central requires the real admin module entry point/current admin and **Manage
Awards Scores**. Regional identity comes from current MAMS plus Regions' active
owner resolution. Judge identity uses Judges' published current context, not its
repository/profile presentation. Captured/constructed actors are revalidated.
Identity alone is not assignment, agreement or Head authority. Actual Event Head
and invitation access is Stage 09, not a foundation grant.

`GetTransactionCoordinator()->run(work, exclusive=false)` delegates to Events'
sole `GetJudgingTransactionService()->run()` on exactly cmsms()->GetDb(). It takes
Events, Entries, Judges, Scores maintenance guards in that order. Joining Scores
methods do not BEGIN/COMMIT/ROLLBACK, perform DDL/mail/filesystem operations or
call an owner's old standalone coordinator. The Entries participant adapter takes
Judges then Scores maintenance after Entries has acquired Events/Entries guards.

Business order remains Contact admission markers if needed, ascending Events,
Entries category gates, ascending Judges, Scores sessions/assignments/cards, then
Entry/content and owned children. Internal session locks enforce ascending session
IDs and recheck supplied gate facts through the public Events/Entries locks. No
fact array is a lock or browser authority token. First use of a real session and
its permanent binding must be atomic in Stage 09. Existing foreign transaction,
expired/different connection and failed liveness checks refuse. Unknown commit
acknowledgement is an error; reconcile operation identity before retry.

Only default, defaultadmin and save_settings routes exist. Unknown/later actions
return 404 before XT fallback. Default is empty without a real judge identity,
otherwise a foundation notice with no entry data. Site MAMS owns page protection.
Settings require current Central authority, POST and a matching one-use native XT
token even when ignore_xt_csrf is configured. The optional portal_page_id defaults
to zero, validates an existing page when set and creates/publishes nothing.
CMSMS preferences may be nontransactional; settings holds maintenance exclusion
but does not promise preference rollback on an unknown commit acknowledgement.

Private output is no-store; the module plugin and templates are noncacheable.
Errors are fixed safe messages, without chained SQL/paths/private data. Public
reason-coded exceptions use Scores-prefixed JudgingValidation (InvalidArgument),
Authorization/Dependency/Concurrency/Storage (RuntimeException) classes. HTTP:
invalid input 400, permission/token 403, unknown action 404, unavailable 503.

## Relational storage

All names below are prefixed with cms_db_prefix() + `module_awardsscores_`.
Schema version is **1**, separate from wire protocol **1**. InnoDB/utf8mb4_bin,
UTC timestamps, signed BIGINT revisions/totals; portable positive IDs up to
2147483647. Checked increment refuses BIGINT overflow. No foreign dependency FK.

| Suffix | Identity and safeguards |
|---|---|
| maintenance | Checked singleton; active/removing; schema version |
| categories | Unique Event/category and permanent binding; generation; durable ever_confirmed; closure facts |
| assignments | Unique live (session,judge,active_slot); slot is 1 only for pending/accepted, NULL otherwise; replacement identity |
| replacement_slots | Unique outgoing assignment; same-session incoming/outgoing references; pending/resolved/excluded |
| cards | Unique assignment and session/judge; matching assignment/session/judge FK; draft/submitted/confirmed, edit version and generation |
| marks | Primary card/Entry/question-reference; matching card/session/Event/category/Region; exact scope/question anchors; nonnegative integer and source revision |
| wow | Primary card; one Entry and points 1..10; source revision |
| feedback | Primary card/Entry; current text and moderation facts only |
| participants | Primary session/Entry; first-confirmation content revision snapshot |
| included_panel | Primary session/card; unique session/judge; matching whole-card identity |
| results | Primary session/Entry referencing participants; criteria/wow/total and rank; nonnegative coherent totals |
| tie_decisions | Stable decision; unique operation; Head/reason/time/result identity |
| placements | Primary session/Entry; unique session/place 1..3; same-session result/decision |
| discard_challenges | Hashed token; operation/actor/digest/generation; ID/version/discard metadata, expiry/consumption only |
| operations | Unique operation ID; actor/scope/kind/request digest and bounded result identity |
| audit | Minimal operation/identity/from/to/time; no answer/profile/comment revision body |
| outbox | Unique operation key; scope/judge/message/milestone/revision/delivery state; no message/credential/scoring body |

Missing mark row is unscored; explicit zero persists. Questions/Entries are
cross-owner identities: future writes must validate exact anchors, revisions and
maxima using owner services; a CHECK constraint cannot establish those facts.
No mark-writing or workflow-transition API exists in 0.1.0. The schema prepares
the monotonic ever-confirmed lock; no first-mark freeze, Event-wide participant
lock, submission, confirmation or result calculation is enabled now.

## Preserving lifecycle and disposition

Install/upgrade alone performs DDL. It refuses an existing SQL transaction before
DDL could implicitly commit caller work, creates all tables before adding owned
FKs (including the nullable assignment/replacement cycle), retries missing known
constraints and refuses incompatible existing definitions. Complete schema is
verified before readiness. No legacy score migration or operational reset exists.

Design Manager type **AwardsScores::foundation notice**, stock name **Awards
Scores foundation notice**. Repeat upgrades preserve selected/edited/named
templates and settings. Foreign factory-name collisions get a unique owned name;
wrong-type selected templates refuse. Frontend uses BBWA classes and hosting
Design Manager styles, with no module CSS link or embedded style. There are no
Scores uploaded assets, private evidence copies, scheduler jobs or mail processing.

Uninstall requires an empty owned business/protocol store. Any retained session,
card, operation/audit/outbox/challenge/result refuses before removing handlers or
templates. It also calls Events' **documented read-only operational-reset inventory**
to check permanent judging markers, so lost/missing Scores state cannot permit
teardown of an Entries binding. This preserves that API's real Central **Reset
Awards Operational Data** permission; no permission bypass/fabricated actor.
Unavailable, unsupported or incomplete inventory refuses rather than assuming
zero. No reset plan, execution, exclusion or destructive dependency API is called.
Normal Scores settings/readiness do not require reset permission or this report.

Under exclusive Scores maintenance admission, a durable removing state commits
before DDL. Only owned FK constraints are detached and owned tables/types/
handlers/permission/preferences removed. No connection-wide FK disabling. Shared
MAMS identities/groups, Judges, Contacts, Events, Entries and evidence remain.
Completed empty uninstall/reinstall is supported; interrupted teardown refuses
normal use/reinstall and requires diagnosis, never automatic clearing of markers.
Bindings have no release/rebind API. Populated erasure needs a separately scoped
policy; disabling providers or deleting/replacing a card cannot relax history.

## Later gates

Stage 09: actual invitations/identity/Head access and participation, first binding
and durable references. Stage 10: marks/wow/feedback/autosave/invalidation.
Stage 11: submission/review/ever-confirmed participant locking. Stages 12/13:
replacement/results/ties. Stage 14: delivery/reminders. Stages 15/16: composition
and combined integration. No operational judging cutover or final NDA content
acceptance is conferred by this foundation.
