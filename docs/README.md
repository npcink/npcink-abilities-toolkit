# Documentation Guide

Use this page as the entry point for integration and debugging work. The
repository contains detailed contract and release notes; this guide points each
reader to the smallest useful path first.

Cross-project platform coordination starts from the `npcink-workflow-toolbox`
repository's `docs/platform/README.md`. This
repository owns Toolkit ability contracts and reusable static workflow
definitions, but it should not become the platform coordination source of
truth.

Before adding admin tabs, checks, API tools or workflow cards, read the [single-page removal decisions](archive/2026-12-24-ability-settings.md#single-page-removals). Require a reproduced gap before rebuilding retired UI.

## Plugin Authors

Use this path when another WordPress plugin wants to provide abilities through
`npcink-abilities-toolkit`.

1. Start with [Provider Plugin Guide](third-party-plugin-guide.md).
2. Copy from the working demo provider in
   [examples/demo-plugin/npcink-abilities-toolkit-demo.php](../examples/demo-plugin/npcink-abilities-toolkit-demo.php).
3. If your plugin or host adapts object-storage-backed media, read
   [OSS Storage Compatibility Shim](oss-storage-compatibility-shim.md).
4. Check the stable public helper surface in [Public API](public-api.md).
5. Verify provider compatibility with:

```bash
composer check:provider-demo
```

Provider plugins should call the public helper functions only. Do not require
files under `includes/` or instantiate classes in the
`Npcink_Abilities_Toolkit` namespace.

## Host And Product Consumers

Use this path when a host product discovers, filters, runs, or projects
abilities.

1. Follow the [Host Approval Contract](host-approval-contract.md) to govern
   write and destructive commits. It is host-agnostic; Npcink AI is only the
   first implementer.
2. Choose a deployment shape in [Host Profiles](host-profiles.md).
3. Use [Permission Matrix](permission-matrix.md) for write and destructive
   capability expectations.
4. Use [Core Governance Handoff Guide](core-governance-handoff-guide.md) when
   preparing proposal payloads for a governed host.
5. Use [Npcink AI Integration Contract](npcink-ai-integration.md) only when the
   consuming host is Npcink AI or a compatible projection consumer.
6. Read the project ownership boundary in the root [README](../README.md)
   before publishing an integration.

Hosts own caller identity, approval, audit, quota, model routing, MCP transport,
and final write authorization. This package owns ability registration, schema
normalization, metadata, and dry-run contract shape.

## REST And External Clients

Use this path when a client needs to discover or run abilities through the
WordPress REST API.

1. Start with [REST Client Quickstart](rest-client-quickstart.md).
2. Check the response shape family of each ability in
   [Ability Response Shapes](ability-response-shapes.md) before parsing
   responses; envelope, paginated, and raw families all exist on purpose.
3. Use the admin page endpoint values from
   `Tools -> AI Ability Set -> Developer information` or
   `Npcink AI -> AI Ability Set -> Developer information`.
4. Use [Troubleshooting](troubleshooting.md) for common 401, 403, missing route,
   missing ability, and dry-run issues.

REST clients should discover the catalog first, inspect each ability's schema,
risk metadata, and permission requirements, then run only abilities that the
current WordPress user is allowed to execute.

Host runtimes that need a cheap compatibility check before fetching the full
catalog can also read `GET /wp-json/npcink-abilities-toolkit/v1/contract` with
a `manage_options` REST caller for plugin version, contract versions, catalog
hashes, workflow hash, and the host-governed write boundary.

- [Release 0.6.0 Verification](archive/release-0.6.0-verification.md): published operator read-only mode evidence.
- [Release 0.7.0 Verification](archive/release-0.7.0-verification.md): published verification for REST discovery and governed flagged-media contracts.

## Maintainers

Use this path when changing this package.

Start with [System Audit And Closeout Standard](system-audit-and-closeout-standard.md)
when reviewing repository health, hardening gates, publishing a maintenance
change, or deciding whether a development stage is complete.

1. Read [Next Stage Operating Standard](next-stage-operating-standard.md) for
   the current freeze/observe rules before opening ability work.
2. Check [Host Proof Status](host-proof-status.md) before treating a candidate
   as a Toolkit-owned gap.
3. Run the lightweight local gates listed in [Security And Governance Gates](security-and-governance-gates.md).
4. Use [Testing Strategy](testing-strategy.md) to decide when to add contract,
   smoke, performance, or E2E coverage.
5. Use [Pattern Page Reference Spike](pattern-page-reference-spike.md) before
   changing `build-pattern-page-plan`, page patterns, or Gutenberg-native page
   composition.
6. Use [Block Theme Context Snapshot Proof](block-theme-context-snapshot-proof.md)
   before changing block theme route context, homepage template planning, or
   template proposal fail-closed behavior.
7. Run the real-site smoke from [Local WP-CLI Smoke Test](local-wpcli-smoke.md)
   when a WordPress site is available.
8. Run [Official Stack E2E Environment](official-stack-e2e.md) before changing
   official Abilities API, MCP, or AI plugin compatibility assumptions.
9. Use [Ability Metadata Reference Notes - 2026-07](ability-metadata-reference-notes-2026-07.md)
   before turning official WordPress AI or Abilities API inspiration into
   Toolkit contract changes.
10. Use [Ability Contract Reuse Readiness - 2026-07-08](archive/ability-contract-reuse-readiness-2026-07-08.md)
    before adding new ability functionality for the Core/Adapter/Product reuse
    chain.
11. Use [WordPress Core Ability Convergence](wordpress-core-ability-convergence.md)
    and its [machine-readable overlap manifest](wordpress-core-ability-convergence.json)
    before adding or deprecating generic WordPress entity abilities.
12. Read [ADR 0005](adr/0005-own-reusable-workflow-definitions-and-converge-with-core.md)
    for reusable workflow-definition ownership and Core convergence rules.
13. Use [Structural Split Plan](structural-split-plan.md) before extracting
    oversized package methods, definition providers, or test suites.
14. Use [GitHub Publication And Continuous Gates](github-publication-and-continuous-gates.md)
    for the public repository handoff, CI baseline, and post-publication gate
    status.

Release evidence lives in the per-release verification notes under
[archive/](archive/) (`release-X.Y.Z-verification.md`).

- [Temporary replacement file groups v1](temporary-media-backup-lifecycle-v1.md) — opt-in seven-day retention, guarded cleanup and read receipts.

## Historical Records

Dated one-time records — closeouts, release verifications, post-publication
notes, and status snapshots — live in [archive/](archive/), not in this
directory. Write new dated records directly into `archive/`. The records still
cited for durable rules:

- [PHPStan Classification Lessons And Handoff - 2026-11-03](archive/phpstan-classification-lessons-and-handoff-2026-11-03.md):
  complete classification, producer-based batching, retained-defense decisions,
  exact validation/merge evidence and safely preserved squash-branch heads.
- [Toolkit Maintenance Closeout - 2026-11-03](archive/toolkit-maintenance-closeout-2026-11-03.md):
  review recovery, repeat-use evidence limits, provenance-based cleanup and
  analysis, screenshot delivery correction, and 0.8.1 preparation handoff.
- [User Experience Hardening Closeout - 2026-10-02](archive/user-experience-hardening-closeout-2026-10-02.md):
  the advisory review-loop protocol, cache header and invalidation rules.
- [Release 0.5.6 And Acceptance Review Closeout - 2026-10-02](archive/release-and-acceptance-review-closeout-2026-10-02.md):
  why green CI is not release-ready, the local release lane, `.distignore`.
- [WordPress.org 0.5.6 Post-Publication Closeout - 2026-10-02](archive/wordpress-org-0.5.6-post-publication-closeout-2026-10-02.md):
  the stale SVN working-copy incident and `svn status -u` pre-commit check.
- [Write-Package Structural Slices Closeout - 2026-09-30](archive/write-package-structural-slices-closeout-2026-09-30.md):
  slice evidence rules and move purity proofs for mechanical extractions.
- [Positioning Adjustment Closeout - 2026-09-29](archive/positioning-adjustment-closeout-2026-09-29.md):
  entrypoint, response-shape, and documentation rules for recipes and the
  approval contract.
- [Admin Experience Closeout - 2026-09-29](archive/admin-experience-closeout-2026-09-29.md):
  the three-persona walkthrough and shape registration rules.
- [PHPStan Dependency Upgrade And Closeout - 2026-09-09](archive/phpstan-dependency-upgrade-and-closeout-2026-09-09.md):
  dependency upgrades that change static-analysis resource requirements.
- [WordPress.org zh_CN Translation Status - 2026-07-03](archive/wordpress-org-zh-cn-translation-status-2026-07-03.md):
  GlotPress submission state and the PTE request handoff text.
- [WordPress.org zh_CN Translation Status - 2026-10-14](archive/wordpress-org-zh-cn-translation-status-2026-10-14.md):
  current 0.7.0 source reconciliation, approved GlotPress import, Chinese
  directory visibility, and matrix baseline.

Prefer adding focused docs to this guide instead of expanding the root README
with every workflow detail.

- [Smart Ask 只读投影与列表查询参数（开发试点）](smart-ask-projection.md)
