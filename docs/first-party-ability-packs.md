# First-Party Ability Packs

This document groups the built-in abilities by product purpose. It does not
change runtime ownership. The current implementation remains in
`includes/Packages/*`, with sub-pack classifiers split into small
`Core_*_Pack_Classifier` classes so host package gating can evolve without
changing ability ids, schemas, or callbacks.

Recommended cross-pack compositions are documented in
[Workflow Recipes](workflow-recipes.md). Those recipes are host-side
consumption guidance, not runtime ownership in this package.

## Content Context Pack

Purpose: give agents and host runtimes structured WordPress content context
without requiring direct database or internal API access.

Risk: read.

Writable: no.

Host approval: no final commit approval required.

Primary consumers: Npcink AI, Npcink AI Toolbox, direct Abilities API clients,
and third-party hosts that need WordPress content discovery.

Representative abilities:

- `npcink-abilities-toolkit/site-info`
- `npcink-abilities-toolkit/list-post-types`
- `npcink-abilities-toolkit/list-taxonomies`
- `npcink-abilities-toolkit/count-posts`
- `npcink-abilities-toolkit/list-pages-tree`
- `npcink-abilities-toolkit/list-posts`
- `npcink-abilities-toolkit/get-post`
- `npcink-abilities-toolkit/get-post-context`
- `npcink-abilities-toolkit/get-content-inventory-health`
- `npcink-abilities-toolkit/get-nonproduction-content-inventory`
- `npcink-abilities-toolkit/build-nonproduction-content-cleanup-plan`
- `npcink-abilities-toolkit/build-content-inventory-fix-plan`
- `npcink-abilities-toolkit/get-site-operations-dashboard`
- `npcink-abilities-toolkit/resolve-post-target`
- `npcink-abilities-toolkit/get-post-blocks`
- `npcink-abilities-toolkit/list-post-revisions`
- `npcink-abilities-toolkit/list-media`
- `npcink-abilities-toolkit/resolve-media-attachment-by-url`
- `npcink-abilities-toolkit/get-media-inventory-health`

`resolve-post-target` replaces `resolve-url-to-post` without a compatibility
alias. Supply exactly one of `url` (absolute, same origin as the site's home
URL, ignoring fragments), `slug`, or `title` (literal stored title, not a
keyword search). For a plain numeric permalink, send just one complete `p`,
`page_id`, or `attachment_id` selector on the site's index path.
Optionally set `post_type` to a registered type; `any` searches public types.
The resolver considers published, draft, pending, scheduled and private
content, but only returns objects the caller has `edit_post` access to. It
does not infer a slug from an unrecognized URL or return hidden match counts.
Read the `resolution` field before using a candidate: `resolved` identifies
the authorized target of a permalink; `ambiguous` lists up to 10 candidates;
`inconclusive` returns one visible candidate from a title/slug scan and asks
clients to confirm it or repeat the lookup by permalink. Title/slug scans are
limited to 50 rows, and never use inaccessible row counts to imply uniqueness.
`not_found` means there was no visible match in the bounded lookup. A selected
ID is not write authorization. Use `search-posts` for broad keyword searches.

`list-post-types` preserves the default result. Send `include_details: true`
to add `details.supports`, `details.taxonomies`, and `details.read_ability_ids`
to types for which the caller has the type's edit capability. The read IDs are
registered Toolkit lookups that pass their ability-level permission check.
They are type-level hints: each run still needs object authorization and any
transport scopes. No additional MCP entries or write operations are exposed.

`get-media-inventory-health` defaults to the existing date-descending order for
operator scans. Resumable Cloud media recognition may pass the bounded
`stable_order=id_asc` option so newly created attachments append after the
already scanned ID range instead of shifting page boundaries.

- `npcink-abilities-toolkit/inspect-media-asset`
- `npcink-abilities-toolkit/list-media-backups`
- `npcink-abilities-toolkit/build-media-derivative-cloud-request`
- `npcink-abilities-toolkit/build-media-optimization-plan`
- `npcink-abilities-toolkit/build-image-candidate-adoption-plan`
- `npcink-abilities-toolkit/build-media-rename-plan`
- `npcink-abilities-toolkit/build-flagged-media-removal-plan`
- `npcink-abilities-toolkit/get-media-cleanup-opportunities`
- `npcink-abilities-toolkit/build-media-inventory-fix-plan`
- `npcink-abilities-toolkit/get-taxonomy-inventory-health`
- `npcink-abilities-toolkit/get-taxonomy-consolidation-suggestions`
- `npcink-abilities-toolkit/suggest-post-taxonomy-terms`
- `npcink-abilities-toolkit/build-taxonomy-tag-review-set`
- `npcink-abilities-toolkit/propose-post-taxonomy-terms`
- `npcink-abilities-toolkit/list-taxonomy-terms`
- `npcink-abilities-toolkit/get-term`
- `npcink-abilities-toolkit/list-users`
- `npcink-abilities-toolkit/list-comments`
- `npcink-abilities-toolkit/list-menus`
- `npcink-abilities-toolkit/get-menu`
- `npcink-abilities-toolkit/search-posts`
- `npcink-abilities-toolkit/search-post-meta`
- `npcink-abilities-toolkit/get-post-stats`
- `npcink-abilities-toolkit/get-post-meta`
- `npcink-abilities-toolkit/list-pages`
- `npcink-abilities-toolkit/get-page`
- `npcink-abilities-toolkit/inspect-page-structure`
- `npcink-abilities-toolkit/get-page-structure-health`

For media `format_attention` handling, keep inventory plans read-only and use
[Media Format Attention Boundary](media-format-attention-boundary.md) before
adding file-asset write actions.

## Publishing Pack

Purpose: expose generic WordPress publishing context and mutations through
read-only support helpers plus host-governed dry-run and commit contracts.

Risk: read for publishing support helpers; write or destructive for final
mutations.

Writable: read-support helpers are not writable; mutation abilities are writable.

Host approval: not required for read-support helpers; required for final commit.

Primary consumers: Npcink AI and other host runtimes that can provide caller
identity, approval, audit, quota, and idempotency context.

Representative write abilities:

- `npcink-abilities-toolkit/create-draft`
- `npcink-abilities-toolkit/update-post`
- `npcink-abilities-toolkit/set-post-seo-meta`
- `npcink-abilities-toolkit/patch-post-content`
- `npcink-abilities-toolkit/update-post-blocks`
- `npcink-abilities-toolkit/set-post-slug`
- `npcink-abilities-toolkit/set-post-author`
- `npcink-abilities-toolkit/set-post-template`
- `npcink-abilities-toolkit/set-post-format`
- `npcink-abilities-toolkit/create-term`
- `npcink-abilities-toolkit/update-term`
- `npcink-abilities-toolkit/set-post-terms`
- `npcink-abilities-toolkit/update-media-details`
- `npcink-abilities-toolkit/upload-media-from-url`
- `npcink-abilities-toolkit/optimize-media-asset`
- `npcink-abilities-toolkit/replace-media-file`
- `npcink-abilities-toolkit/restore-media-backup`
- `npcink-abilities-toolkit/rename-media-file`
- `npcink-abilities-toolkit/adopt-cloud-media-derivative`
- `npcink-abilities-toolkit/set-post-featured-image`
- `npcink-abilities-toolkit/schedule-post`
- `npcink-abilities-toolkit/publish-post`
- `npcink-abilities-toolkit/restore-post`

`npcink-abilities-toolkit/build-image-candidate-review-artifact` is the reusable
review artifact builder for already retrieved `image_candidate.v1` rows. It
returns `image_candidate_review.v1` plus lightweight recommendation projections
without searching image providers, generating images, importing media, or
writing featured images.

`npcink-abilities-toolkit/build-media-alt-caption-review-set` is the reusable
review artifact builder for supplied media metadata snapshots and optional
reviewed `image_context_evidence.v1`. It returns
`media_alt_caption_review_set.v1` without inspecting pixels, choosing providers,
creating proposals, running media derivatives, or writing media metadata. Each
candidate row includes deterministic quality guidance such as
`candidate_quality.score`, `candidate_quality.tier`, and
`candidate_quality.automation_recommendation` so consumers can prioritize local
preview, context-required, caption-only, and visual-evidence-needed rows without
treating those hints as write authorization. `local_preview_candidate_count` is
the emitted summary count; deprecated ready-for-handoff aliases are not emitted
by the P0 builder and must not be used as proposal or write authorization.

Accepted missing-ALT rows can be normalized through
`npcink-abilities-toolkit/build-media-alt-apply-plan`. The planner emits one
`update-media-details` dry-run action carrying `expected_current_alt`, explicit
operator visual confirmation, and a stable idempotency key. It never creates,
approves, or executes a Core proposal and does not authorize attachment writes.

`npcink-abilities-toolkit/build-taxonomy-tag-review-set` is the reusable
review artifact builder for existing WordPress category and tag candidates. It
returns `taxonomy_tag_review_set.v1` from supplied post context and optional
ranking evidence without creating terms, assigning terms, calling Cloud
runtime, creating proposals, or writing taxonomy metadata.

`npcink-abilities-toolkit/build-image-candidate-adoption-plan` is the reusable
Core handoff planner for one reviewed `image_candidate.v1`. It preserves source,
attribution, download tracking, filename suggestion, and asset-persistence
evidence while emitting dry-run actions for `upload-media-from-url`,
`update-media-details`, and optional `set-post-featured-image`. It does not
search image sources, generate images, import files, approve proposals, or
execute writes.

Media filename policy: `npcink-abilities-toolkit/upload-media-from-url` and
`npcink-abilities-toolkit/adopt-cloud-media-derivative` may accept an approved `file_name` for
new local media files. `npcink-abilities-toolkit/rename-media-file` may rename an existing
attachment main file within its current uploads directory after approval; use
`npcink-abilities-toolkit/build-media-rename-plan` so exact post-content references to the old
uploads URL are patched in the same governed proposal.
`npcink-abilities-toolkit/replace-media-file` and `npcink-abilities-toolkit/adopt-cloud-media-derivative`
also preview and commit exact post-content reference repairs for the old main
uploads URL and known intermediate-size image URLs while switching the
attachment pointer to the approved replacement file. Media optimization plans
pass reviewed post ids, post count, and replacement count as lightweight
expectations on `npcink-abilities-toolkit/adopt-cloud-media-derivative`; commit
recomputes repairs and blocks with a conflict if those reviewed targets drift.
The repair evidence keeps backward-compatible `replacement_count` and also
separates `replacement_rule_count`, `actual_replacement_count`, and
`unmatched_rules` so review UIs can explain overlap or no-op replacement rules.
`npcink-abilities-toolkit/restore-media-backup` uses the same repair evidence in reverse when
rolling an attachment back to its original file. Media replacement, Cloud
derivative adoption, and backup restore commits return a compact
`verification` summary with the current file, MIME type, post-reference repair
results, backup availability, and rollback availability.
`npcink-abilities-toolkit/inspect-media-asset` and
`npcink-abilities-toolkit/build-media-derivative-cloud-request` expose
`storage` preflight evidence. When an attachment appears to be OSS/CDN/object
storage backed, or when the local uploads file is unavailable, media file
replacement abilities fail closed unless a host storage adapter supplies
reviewed storage readiness. The storage evidence is a capability and drift
guard only; Toolkit does not store object-storage credentials, own provider
configuration, or purge CDN caches.
`npcink-abilities-toolkit/update-media-details` updates metadata only and must not physically
rename existing attachment files.

Media rename commits persist recovery evidence before moving the file. A failed
pointer, MIME, metadata, or history update triggers compensation to the original
file and attachment metadata. Error data includes `rolled_back`,
`recovery_required`, `recovery_recorded`, `replacement_id`, and the uploads-relative
`backup` when compensation runs. `recovery_required=true` requires host/operator
recovery; do not treat the failure as an unchanged attachment or retry blindly.
History uses `active`, `rolled_back`, and `recovery_required` states and updates
the latest-record pointer. Destination creation is exclusive: an occupied target
fails without overwriting another operation's file.

Media usage evidence scans at most 50 eligible post bodies and fetches one extra
row to detect truncation. `content_reference_scan_complete=false` blocks legacy
cleanup deletion candidates with `reference_scan_incomplete` when no reference
was found. Completion describes that bounded post query only, not widgets,
settings, custom tables, excluded post types, or all possible URL encodings.
Reference counts retain hidden hits to block unsafe candidates, but post ids,
titles, types and statuses are emitted only when `read_post` permits the caller;
parent details in media lists obey the same check. Candidate evidence never
replaces host approval or a complete dependency review.

Post-writing abilities accept ordinary unslashed strings. Callers must not add
WordPress database escaping. Toolkit applies `wp_slash()` at the WordPress
insert/update boundary, preserving literal backslashes in HTML, paths and JSON
through create, patch, template and media-reference updates.

`schedule-post.publish_at` accepts future timestamps in exactly
`Y-m-d H:i:s` or RFC3339 seconds with `Z`/an explicit offset (up to ±14:00).
For the first form, `timezone=site` uses `wp_timezone()` and `timezone=utc` uses
UTC. An explicit offset takes precedence over `timezone`. For example, on an
Asia/Shanghai site, `2030-01-02 09:00:00` with `site` yields
`publish_at_gmt=2030-01-02 01:00:00`. Relative dates, invalid calendar dates,
nonexistent DST wall times, and repeated DST wall times without an explicit
offset return `npcink_abilities_toolkit_publish_at_invalid`; past instants return
`npcink_abilities_toolkit_publish_at_past`. Fractional seconds are unsupported.

Representative read-only publishing support abilities:

- `npcink-abilities-toolkit/get-content-publishing-checklist`
- `npcink-abilities-toolkit/get-bulk-publishing-checklist`
- `npcink-abilities-toolkit/get-revision-change-risk-report`
- `npcink-abilities-toolkit/get-post-publish-risk-report`
- `npcink-abilities-toolkit/get-article-publish-preflight-context`
- `npcink-abilities-toolkit/get-publishing-calendar-context`

Representative destructive abilities:

- `npcink-abilities-toolkit/delete-term`
- `npcink-abilities-toolkit/merge-terms`
- `npcink-abilities-toolkit/bulk-update-post-terms`
- `npcink-abilities-toolkit/delete-media-permanently`
- `npcink-abilities-toolkit/delete-attachment`
- `npcink-abilities-toolkit/trash-post`
- `npcink-abilities-toolkit/delete-post-permanently`

`build-flagged-media-removal-plan` prepares one manually reviewed attachment
deletion plus optional exact reference patches. It returns a Core-ready
`flagged_media_removal_plan.v1` without creating or approving proposals.
`delete-attachment` implements the operator-selected no-backup or governed-backup
branch after host approval; `delete-media-permanently` keeps its existing plain
force-delete granularity. Governed backup manifests let `restore-media-backup`
recreate a deleted attachment with a new id, administrator/upload permissions,
hash verification, and occupied-path refusal. Old-id references, featured-image
relationships and arbitrary plugin metadata require separate review. See the
[implemented contract](ability-candidates/delete-attachment-ability-candidate.md)
for the file, retention, idempotency and recovery bounds.

## Comment Compliance Pack

Purpose: support comment moderation, reply handoff, and batch review workflows
without moving workflow orchestration into this package.

Risk: read for suggestion and composition helpers; write/destructive for final
WordPress comment mutations.

Writable: suggestions are not writable; final comment actions are host-governed
write/destructive abilities.

Host approval: required for final approve, reply, spam, or trash actions.

Primary consumers: Npcink AI comment workflows, compliance helpers, and host
runtimes that need deterministic comment handoffs.

Representative abilities:

- `npcink-abilities-toolkit/list-comments`
- `npcink-abilities-toolkit/build-comment-moderation-suggest`
- `npcink-abilities-toolkit/compose-comment-moderation-result`
- `npcink-abilities-toolkit/build-comment-mention-reply-suggest`
- `npcink-abilities-toolkit/read-comment-trigger-queue`
- `npcink-abilities-toolkit/get-comment-queue-health`
- `npcink-abilities-toolkit/get-comment-action-priority-queue`
- `npcink-abilities-toolkit/get-comment-compliance-handoff`
- `npcink-abilities-toolkit/compose-comment-mention-reply-result`
- `npcink-abilities-toolkit/build-comment-moderation-batch-suggest`
- `npcink-abilities-toolkit/compose-comment-moderation-batch-result`
- `npcink-abilities-toolkit/approve-comment`
- `npcink-abilities-toolkit/reply-comment`
- `npcink-abilities-toolkit/spam-comment`
- `npcink-abilities-toolkit/trash-comment`

## Diagnostics Pack

Purpose: provide redacted WordPress-only diagnostics for agents and host
runtimes without exposing Npcink AI runtime, MCP, database, filesystem, or
secret state.

Risk: read.

Writable: no.

Host approval: no final commit approval required.

Primary consumers: direct Abilities API clients, Npcink AI, Toolbox support
flows, and local smoke checks.

Abilities:

- `npcink-abilities-toolkit/wp-diagnostics-summary`
- `npcink-abilities-toolkit/wp-ops-diagnostics-detail`
- `npcink-abilities-toolkit/get-environment-snapshot`

The snapshot runs only the requested sections (`runtime`, `theme`, `plugins`,
`volume`, `cache_and_debug`, `load`, `opcache`). It owns the environment reads
previously used by Toolbox and returns an observation time. Load is the
1/5/15-minute average visible to PHP, not a site CPU percentage. OPcache is
limited to the request-serving cache's summary, with unavailable distinct
from disabled, and no script paths or reset operation. The Toolbox plugin-list
limit hook remains compatible. The snapshot is outside default MCP exposure.

The detail ability is the support-facing follow-up surface for bounded plugin
rows, caller permissions, log severity summaries, optional structured log
contents, log source summaries with message fingerprints and safe PHAR basename
hints, top repeated log messages, cache/rewrite/HTTPS, database/cron/server
state, content type/role/widget/block-theme inventories, search/integration
hints, and SEO/security/performance summaries. Inactive plugin rows are omitted
by default and can be requested explicitly for deeper conflict diagnosis.

For a local inventory, request `include_plugins` and the desired plugin
groups; versions come from WordPress plugin metadata. `include_database`
returns `scope: current_database` and estimated data-plus-index bytes for that
database, which may also contain other sites' tables. It does not measure query
speed. `include_cron_events` reports `due_events_total` across the queue and
`is_due` on each returned event. The event list is bounded by `max_cron_events`
and identifies truncation; due status describes the queue, not execution history.
`include_opcache` is off in all profiles unless explicitly requested. It adds
request-serving PHP cache memory, keys, hit/miss counts and restart counters.
CLI reports this section as unavailable. No script paths or reset operation are
included.

Smart Ask can discover the `npcink_smart_ask.local` report on this ability:
`report_v1` supplies aliases, fixed arguments, section labels, visible scalar
fields and optional table columns. A section may declare `site_time_columns`,
a map of existing column keys to site-time headings for raw UTC
`Y-m-d H:i:s` values. Consumers which support it format those cells in the
WordPress site timezone. The underlying UTC values and fallback headings stay
unchanged for older consumers. This uses the same ability permissions and
schema. The separately declared `summary_fields` permits only the listed
numeric or boolean aggregates for Cloud. The local table rows, addresses,
admin URLs, credentials and log contents are excluded. Tools which only
request the local report do not need a Cloud connection.

## Workflow Definition Pack

Purpose: expose read-only workflow recipe definitions for hosts that need
runtime discovery of recommended ability composition without turning this
package into a workflow engine.

Risk: read.

Writable: no.

Host approval: no final commit approval required.

Primary consumers: Npcink AI Core, Agent Gateway, MCP adapters, and other hosts
that need recipe discovery while keeping execution, approval, audit, quota, model
routing, and final writes in the host runtime.

Abilities:

- `npcink-abilities-toolkit/list-workflow-recipes`
- `npcink-abilities-toolkit/get-workflow-recipe`

## SEO/GEO Support Pack

Purpose: provide deterministic context, planning, and review helpers for SEO,
GEO, article optimization, media metadata, and article production workflows
without owning model routing or final publication policy.

Risk: read.

Writable: no for helpers in this pack. Applying changes belongs to the
Publishing Pack or a host workflow.

Host approval: no approval for context/suggestion helpers; approval is required
only when a host later executes write/destructive abilities.

Primary consumers: Npcink AI article workflows, content products, SEO/GEO
assistants, and host runtimes that compose suggestions with model output.

Representative abilities:

- `npcink-abilities-toolkit/propose-post-excerpt`
- `npcink-abilities-toolkit/resolve-post-metadata-plan`
- `npcink-abilities-toolkit/resolve-internal-link-targets`
- `npcink-abilities-toolkit/get-internal-link-opportunity-report`
- `npcink-abilities-toolkit/get-content-refresh-opportunities`
- `npcink-abilities-toolkit/get-internal-link-graph-health`
- `npcink-abilities-toolkit/get-post-seo-geo-readiness`
- `npcink-abilities-toolkit/get-site-topic-coverage-report`
- `npcink-abilities-toolkit/get-seo-geo-gap-report`
- `npcink-abilities-toolkit/get-site-style-baseline`
- `npcink-abilities-toolkit/build-article-workflow-context`
- `npcink-abilities-toolkit/get-old-article-refresh-context`
- `npcink-abilities-toolkit/build-inline-image-blocks`
- `npcink-abilities-toolkit/build-media-seo-assets`
- `npcink-abilities-toolkit/geo-analyze`

`resolve-internal-link-targets` owns reusable internal-link candidate assembly:
it can combine bounded local published-post search with host-supplied related
content evidence and returns `internal_link_candidates.v1` for review surfaces.
It does not own provider search, vector indexing, link insertion, or
post-content patching.

Hosts may supply `related_content_evidence[].anchor_or_context` as an optional
plain-text phrase (up to 80 characters), plus top-level `content_blocks`
(up to 80 current editor blocks) and `candidate_source`. The existing bounded
`candidate_relevance` label is declared on each evidence item. A hint becomes
source evidence only when found in a current non-heading block using the
existing 4–80 character matching rule. Existing block traversal and
author-selection-first phrase order within each block are preserved;
missing, invalid or unmatched hints retain the title fallback. Provider-supplied
source positions are not trusted. Returned block id, offset and expected text
remain inputs to the host's stale-state, URL, heading/code, inline-markup,
duplicate-link and generic-anchor checks.

This fixes evidence consumption and schema exposure without changing target
scores, graph boosts, ordering, candidate limits or either frozen host ranking
version (`internal_links.v1`, `related_content.v1`). Apply/Undo affect visible
editor state only; normal author Save/Update remains the persistence owner.

- `npcink-abilities-toolkit/optimize-media-metadata`
- `npcink-abilities-toolkit/position-inline-image-blocks`
- `npcink-abilities-toolkit/build-article-optimization-report`
- `npcink-abilities-toolkit/seo-report-context`
- `npcink-abilities-toolkit/read-post-optimization-context`
- `npcink-abilities-toolkit/build-article-single-optimization-suggest`
- `npcink-abilities-toolkit/build-article-optimization-apply-plan`
- `npcink-abilities-toolkit/build-content-metadata-apply-plan`
- `npcink-abilities-toolkit/compose-article-optimization-apply-result`
- `npcink-abilities-toolkit/extract-reference-post-style`
- `npcink-abilities-toolkit/build-article-production-fingerprint`
- `npcink-abilities-toolkit/check-article-production-duplicate`
- `npcink-abilities-toolkit/review-article-output-light`
- `npcink-abilities-toolkit/compose-article-production-result`
- `npcink-abilities-toolkit/compose-article-draft-result`
- `npcink-abilities-toolkit/resolve-article-publication-decision`
- `npcink-abilities-toolkit/build-article-style-profile`
