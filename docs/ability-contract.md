# Ability Contract

Every public ability should define a stable machine-readable contract. The
contract must be clear enough for WordPress Abilities API clients, Npcink AI,
MCP-oriented hosts, and tests to understand the same behavior without reading
package internals.

## Identity

- `ability_id`: stable `namespace/name`. The namespace should identify the
  provider or compatibility surface. The name should describe the operation.
- Ability ids are lowercased and stripped to machine-safe characters during
  normalization.
- Ability ids without `/` are rejected by the registrar.
- Published ids should not be reused for different behavior.

## Required Human Metadata

- `label`
- `description`

Labels and descriptions should describe the operation, not the UI that happens
to expose it.

## Category

- `category`: stable category id.
- Read-only abilities default to `npcink-abilities-toolkit-read`.
- Write-like abilities default to `npcink-abilities-toolkit-write`.
- First-party migrated abilities may preserve legacy categories such as
  `npcink-abilities-toolkit-data`, `npcink-abilities-toolkit-pages`, `npcink-abilities-toolkit-comments`, and
  `npcink-abilities-toolkit-write` for compatibility.

## Schemas

- `input_schema`: JSON Schema object
- `output_schema`: JSON Schema object

Schemas are normalized before registration. Shorthand property values such as
`'string'` may be expanded by the schema normalizer, but published examples
should prefer explicit JSON Schema arrays.

Write-like definitions receive common host-governed input fields:

- `dry_run` (`boolean`, default `true`): request a preview without mutating
  WordPress.
- `commit` (`boolean`): request a final commit attempt. Host approval context
  is still required. The default is `false`.
- `idempotency_key` (`string`): optional host-provided replay/audit key.
  Implementations bound this field to 190 characters for storage/index safety.

An operation may mutate WordPress only when `commit=true` and its host approval
context is valid. `commit=false` is always a preview, even if a caller also
sets `dry_run=false`. `dry_run=true` also forces a preview when paired with
`commit=true`; this makes conflicting control values fail safe.

Write-like definitions also receive common output fields:

- `dry_run` (`boolean`): whether the result is a preview.
- `host_governed` (`boolean`): whether final mutation belongs to a host path.
- `commit_required` (`boolean`): whether approval/commit is still needed.
- `preview` (`object`): reviewable summary of the intended mutation.

## Execution And Permission

- `execute_callback`
- `permission_callback` or `capability`

If `permission_callback` is absent, the toolkit builds one from `capability`.
The default capability is `manage_options`. Provider plugins should choose the
least broad WordPress capability that matches the operation.

## REST, MCP, And Magick Metadata

- `meta.show_in_rest`
- `meta.annotations.readonly`
- `meta.annotations.destructive`
- `meta.annotations.idempotent`
- `meta.mcp.annotations.readonly`
- `meta.mcp.annotations.destructive`
- `meta.mcp.annotations.idempotent`
- `meta.npcink.channels` when Npcink AI compatibility metadata is needed
- `agent_usage` / `meta.agent_usage` for static agent and MCP selection
  guidance on priority entry or high-risk abilities

Rules:

- `meta.show_in_rest` defaults to `true`.
- `meta.annotations` is the official WordPress Abilities API annotation
  location. It must mirror the normalized top-level annotations so generic
  WordPress, MCP Adapter, and explorer-style clients do not need Npcink-specific
  metadata to understand read/write/destructive posture.
- `meta.mcp.public` is not the same as `meta.show_in_rest`.
- Default MCP-public read abilities are limited to the approved entrypoint
  allowlist recorded in [ADR 0004](adr/0004-default-mcp-exposure-policy.md).
- `meta.npcink.channels` is not the same as REST exposure.
- `project_to_npcink_catalog` controls Npcink AI compatibility projection and
  defaults to `false` for provider abilities.
- Projection is metadata only. Execution still goes through the WordPress
  Abilities API path.
- `agent_usage` is static descriptive guidance only. It must not define model
  routing, approval policy, channel-local execution, or workflow runtime rules.
  See [Agent Usage Metadata](agent-usage-metadata.md).

## Official Abilities API Alignment Checklist

Every public Toolkit ability should continue to map directly to the core
`wp_register_ability()` argument shape:

- stable `namespace/name` id;
- top-level `label`, `description`, and `category`;
- top-level `input_schema` and `output_schema`;
- top-level `execute_callback` and `permission_callback`;
- `meta.show_in_rest=true` when the ability is intended for Abilities API REST
  discovery;
- `meta.annotations` using WordPress Abilities API annotation names;
- Toolkit-specific `risk_level`, `requires_approval`, `agent_usage`,
  `meta.mcp`, and `meta.npcink` metadata as additive compatibility fields only.

The WordPress Abilities API catalog remains the public discovery and execution
surface. `npcink_abilities_toolkit_get_registered()` and the Toolkit contract
endpoint are inspection aids for hosts; they must not become a second
authoritative ability registry or control plane.

`meta.npcink_smart_ask.outbound=summary_v1` is an explicit output review marker
for Toolkit-owned read abilities whose schema fields are suitable for Cloud
question answering. It does not replace WordPress permissions or enable MCP.
Optional `meta.npcink_smart_ask.input_schema` narrows the input for this
consumer (for example, counting only published posts and pages). The generic
ops detail and log reads are not marked for outbound use.

## Risk And Governance

- `risk_level`
- `requires_confirm`
- `requires_approval`

Risk levels:

- `read`: data retrieval or deterministic proposal/context generation.
- `write`: non-destructive mutation or write proposal.
- `destructive`: delete, trash, merge, spam, or other destructive operation.

`requires_confirm` and its governance-consumer alias `requires_approval` are
`false` for read abilities and `true` for write-like abilities.
Host-governed writes and destructive abilities may live in this package only
when they are generic WordPress operations. Direct clients receive dry-run
previews by default; final commit requires host approval context.

Write-like normalized contracts also expose `implementation_posture` at the
top level, in `meta.implementation_posture`, and in
`meta.npcink.implementation_posture`. This metadata tells Core, Adapter, and
other host runtimes that the ability is dry-run-first, host-governed, and
metadata-only: Toolkit owns the implementation contract, while approval truth,
audit truth, and final authorization remain with the host governance layer.
The posture must keep workflow runtime, queues, model routing, provider
credentials, approval storage, and audit storage out of Toolkit.

Write-like input schemas should reject undeclared fields unless a specific
ability has a documented reason to accept extension data. Permission checks must
run before both dry-run previews and final commits so previews do not leak data
to callers who could not perform the corresponding WordPress operation.

## Scopes And Versioning

- `required_scope`
- `required_scopes`
- `contract_version`
- `deprecated`
- `successor`

Read-only abilities may return data directly.

Write-proposal abilities must return a proposal, preview, diff, or other reviewable artifact. They must not commit destructive WordPress changes directly.

Cloud media derivative proposal evidence must bind approval to exact bytes.
The shared local proposal schema is an exact 11-field contract:
`artifact_id`, `expires_at`, `mime_type`, `format`, `width`, `height`,
`filesize_bytes`, `sha256`, `suggested_filename`, `filename_basis`, and
`processing_warnings`. `artifact_id` must match `art_[0-9a-f]{32}` and the
canonical SHA-256 is lowercase without a prefix. `filename_basis` always keeps
final naming authority in WordPress with
`owner=wordpress_write_ability_final`, `strategy=format_checksum`, and
`final_sanitize_unique_required=true`. Legacy URL, run, checksum-alias, id,
and size-alias fields are rejected at both REST and direct PHP seams.

Final adoption calls only the Cloud Addon's verified receive helper. Its exact
10-field result contains eight transfer facts plus
`media_artifact_verified_transfer.v1` evidence and the exact
`media_artifact_delivery_ack.v1` projection. Toolkit independently recomputes
byte length and SHA-256, decodes the image, checks its real MIME and dimensions,
and requires received `expires_at` plus `delivery_ack.artifact_expires_at` to
preserve the original local11 proposal expiry exactly. ACK never shortens the
artifact TTL. The ACK proves verified transfer only; it does not prove local
application. Contract timestamps are strict UTC RFC3339; an ACK may arrive just
before its deadline while the retained artifact expires later. Both
proposal and decoded bytes are limited
to 8192 pixels per axis and 16,777,216 pixels total. Cloud adoption writes only
the independently verified main-file metadata (`file`, `width`, `height`,
`filesize`, and `sizes=[]`) through the locked CAS. WordPress sub-size
regeneration is deferred so image helpers cannot mutate attachment truth or
create unowned files before that commit. Before the first WordPress write,
Toolkit rechecks attachment state, source bytes, metadata, MIME, storage,
and reviewed content references. Concurrent drift returns `409` and discards
only the exclusively created derivative. Each adopted pointer, metadata,
history, latest projection, MIME, and post-content mutation records exact
before/batch-after values. MIME and post-content changes use a short row-lock
transaction with PHP strict comparison and `wp_update_post()`, preserving the
WordPress revision, hook, modified-time, and cache lifecycle. Compensation only
reverts values still equal to this batch's exact result. Any logical conflict or
unconfirmed rollback preserves the entire bounded file manifest; otherwise the
batch removes only files recorded as created by the failed batch.

Host-governed commit abilities are not public third-party registration helpers
in 0.1. They are reserved for first-party package abilities and host runtime
contracts. If a future release exposes third-party host-governed registration,
that must be recorded in a new ADR first.
