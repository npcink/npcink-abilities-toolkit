# Host Approval Contract

Status: active guidance
Date: 2026-09-29

This document defines how any host runtime — not only Npcink AI — can govern the
write and destructive abilities registered by `npcink-abilities-toolkit`. It is
the documented contract behind the `host_governed` write posture advertised by
the runtime contract endpoint and by `implementation_posture.v1` metadata.

## Contract Status

- This is a documentation contract for host integrations. It is not part of the
  frozen 0.1 public PHP API ([Public API](public-api.md)). Adding public
  host-governed helper functions would require a new ADR first
  ([0.1 freeze rules](public-api-freeze-0.1.md)).
- The gate applies to all built-in write and destructive ability families
  (core write, core destructive, post attribute writes, and site editor
  writes). Third-party provider abilities follow the metadata their providers
  declare.

## 1. Write Control Inputs

Every built-in write and destructive ability input schema automatically
declares:

| Field | Type | Default | Meaning |
|---|---|---|---|
| `dry_run` | boolean | `true` | Return a host-governed preview without mutating WordPress. |
| `commit` | boolean | `false` | Attempt the final commit. Host approval is still required. |
| `idempotency_key` | string, 1-190 chars | unset | Host-provided key for audit and replay correlation. |

Dry-run wins: `dry_run=true` combined with `commit=true` still returns a
preview. Only `commit=true` with `dry_run` unset or explicitly `false` can
reach the commit gate.

## 2. Dry-Run And Commit Outputs

Dry-run responses set `dry_run: true`, `host_governed: true`, and
`commit_required: true`, plus a `preview` object describing the would-be
change. A successful commit returns the committed payload with
`dry_run: false`.

## 3. The Commit Gate

The gate runs after input validation and before any WordPress mutation:

1. The Toolkit reads `$GLOBALS['npcink_ai_runtime_wp_ability_context']['context']`.
   This is the runtime channel of the first host implementation, Npcink AI.
   The only consumed value is `approval_commit_authorized` (boolean). Only
   the literal boolean `true` authorizes this channel; strings, integers,
   arrays and error objects fail closed.
2. The Toolkit applies the filter
   `npcink_abilities_toolkit_write_commit_allowed` with
   `($allowed, $ability_id, $input, $runtime_context)`. The filter receives the
   current decision — `true` when the global channel already authorized the
   call — and returns the final boolean decision for that call. Only `true`
   authorizes; a truthy error object or the string `"false"` is not approval.
3. If the final decision is not authorized, the Toolkit fails closed with a
   `WP_Error` `npcink_abilities_toolkit_host_approval_required` (HTTP 403,
   `host_governed: true`). No mutation happens.

Third-party hosts should implement the filter. It is toolkit-prefixed, receives
the full input including `idempotency_key`, and does not depend on any Npcink
AI state. Hosts that already set the Npcink AI global keep working unchanged:
both channels feed the same single decision, and a filter callback should keep
returning `true` when it receives `$allowed === true` instead of vetoing
another runtime's authorization.

### Scoping the filter: never allow unconditionally

The filter is a single switch across every built-in write and destructive
ability. A callback that returns `true` without checking its arguments does not
just approve one integration — it removes the approval gate for
`delete-media-permanently` and other governed
operation at once. This is the single highest-leverage misuse of the contract.

For `trash-post`, the generic switch is not sufficient. The server-side Core
handoff must also bind `article_trash_post_id` to the exact approved article.
Clients cannot supply this proof in ability input.

Required shape for a safe callback:

- decide from **recorded approvals bound to `ability_id`, `idempotency_key`,
  the exact reviewed input, caller and expiry**, never from the write request
  itself; the worked example's `record_approval()`/`decide_commit()` pair binds
  those values and consumes a decision once;
- return `$allowed` unchanged when it is already `true`, so another runtime's
  authorization is not vetoed;
- return `false` for anything unrecognized, including empty input.

The Toolkit probes this itself: health notices evaluate the filter once with a
synthetic `npcink-abilities-toolkit/host-approval-probe` ability id and empty
input, and warn the site operator when the probe comes back allowed — a
well-scoped callback answers `false` to that probe by construction.

Missing taxonomy labels are resolved without insertion before the gate. Term
creation for `set-post-terms` and `bulk-update-post-terms` occurs only after
authorization.

`merge-terms` reports per-source `failures` (`source_term_id`, optional
`object_id`, and `code`). A source is retained if object enumeration, permission,
relationship reads/writes, or verification fails. Earlier successful object
assignments are not rolled back; hosts must inspect both `removed_term_ids` and
`failures` before reporting completion.

## 4. Required Host Evidence

The `implementation_posture.v1` metadata (`required_host_evidence`) documents
what a host must be able to show before requesting a commit:

- an approved proposal id or equivalent host approval token;
- caller identity and capability context;
- an `idempotency_key` for replay protection.

The gate itself only consumes an authorization decision. Recording approvals,
checking scope and caller identity, binding the reviewed payload, validating
expiry, and atomic replay protection remain host responsibilities. Toolkit
cannot establish approval truth from an envelope supplied by the same caller.
Do not pass approval records or credentials through the ability input schema.

The reference host stores an exact input snapshot in memory, excluding only
`dry_run` and `commit`, and allows top-level input key reordering. Nested value
and type changes fail closed. Its decision is consumed at the gate, so a later
execution failure needs a new host review. This is a reference for one request,
not durable idempotency or a production approval store. A production host must
bind its own persisted proposal/preflight evidence and atomically refuse
cross-request replay; existing Core/Adapter governance stays authoritative.

## 5. Ownership Boundary

The host owns caller identity and capability checks, approval records and
lifecycle, audit truth, quota, model routing, and final write orchestration.
The Toolkit owns ability ids, schemas, callbacks, dry-run preview shape, and
this gate. The Toolkit never stores approvals, audit records, or provider
credentials, and it is not the final write authority.

## 6. Worked Example

- [examples/third-party-host-approval.php](../examples/third-party-host-approval.php)
  shows a fail-closed third-party host: dry-run preview first, its own recorded
  approval bound to ability, key, exact input, caller and expiry, then the
  single-use filter decision.
  It never performs a final write itself.
- Verify the example against this contract with:

```bash
composer check:host-approval
```

- For the Npcink AI Core integration shape, see
  [Core Governance Handoff Guide](core-governance-handoff-guide.md).
- For deployment shapes and package gating, see
  [Host Profiles](host-profiles.md).
