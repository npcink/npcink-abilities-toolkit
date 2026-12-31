# Agent Development Guide

完成启动检查后、动手前，先读 Toolbox 的[AI 产品核心开发原则（12 条）](https://github.com/npcink/npcink-workflow-toolbox/blob/master/docs/development-workflow.md#ai-产品核心开发原则)。
本地优先查 `npcink-workflow-toolbox/docs/development-workflow.md` 同名章节；本仓权限、冻结和发布要求不变。

This repository is usually developed by one maintainer working with AI agents.
Keep the process light, but preserve reviewable changes, stable contracts, and
WordPress.org release safety.

The full solo AI development operating workflow is summarized in
`docs/solo-ai-development-workflow.md`.
Repository-wide audits, gate hardening, evidence classification, and
post-merge closeout follow `docs/system-audit-and-closeout-standard.md`.

Cross-project platform coordination starts from
`/Users/muze/gitee/npcink-workflow-toolbox/docs/platform/README.md`. This
repository remains the ability contract owner; do not expand platform,
governance, runtime, connector, product-surface, or release-coordination rules
here beyond Toolkit-owned ability contracts.

Before adding, restoring or removing functionality, follow [the decision history rule](docs/solo-ai-development-workflow.md#decision-history). Search for prior decisions by task, old names and symbols. For admin tabs, checks, API tools or workflow cards, read the [single-page removal decisions](docs/archive/2026-12-24-ability-settings.md#single-page-removals).

## Startup Checklist

Before changing files:

1. Run `git status --short --branch`.
2. Identify the current branch and compare it with `origin/master` when the work
   is intended for a pull request.
3. Do not include unrelated local edits in your commit or pull request.
4. Read `CONTRIBUTING.md` and the relevant docs before changing ability
   contracts, governance boundaries, or release tooling.
5. For AI-assisted work, write a compact change envelope before editing: target
   repositories, focused module, intended change, explicit non-goals, public
   contracts touched, expected files, files or areas that must not change,
   required gates, cross-repo matrix requirement, and rollback plan.

## Project Boundaries

Npcink Abilities Toolkit owns ability registration helpers, category helpers,
schema and annotation normalization, first-party ability contracts, reusable
static workflow definitions, permission callbacks, risk metadata, diagnostics
redaction, and bounded performance checks.

This package does not own model routing, prompt selection, workflow runtime
execution, final write authorization, approval storage, billing, commercial quota, cloud
execution, or MCP gateway policy.

Approved local exception: Toolkit may bound its own WordPress reads, including
one atomic per-site resource counter shared by local public article readers.
Keep per-entry grants separate. No billing, provider budgets, general quota
service, MCP authentication or transport policy belongs here.

Product UI, market packaging, China-market site-owner workflows, commercial
onboarding, and end-user toolbox experiences belong in consuming products, not
in this package.

This repository is the canonical owner of reusable, static workflow
definitions for the Npcink stack. Do not turn that definition catalog into a
host/runtime workflow registry, a second ability registry, or a second
WordPress control plane. Write-like behavior must stay dry-run or host-governed
where the existing contracts require it.

Workflow definition helpers in this repository are static, read-only recipe
metadata for host-side composition. They must not gain workflow state,
scheduling, retries, queues, leases, approval stores, audit stores, prompt
registries, model routing, or final write authority. `composer check:boundary`
must continue to guard those forbidden fields.
See `docs/workflow-definition-contract.md` for the complete forbidden field
list guarded by `composer check:boundary`.

## Branch And PR Discipline

- Use topic branches, normally `codex/short-description`.
- Use pull requests for `master`.
- Draft PRs are preferred while AI-generated changes are still being checked.
- Do not enable or require extra human reviewers by default; this is mainly a
  solo-maintainer repository.
- Required CI and required conversation resolution are the main merge gates.
- Before staging, inspect `git status --short` and `git diff --stat`. Do not
  use `git add -A` in a mixed worktree.
- Do not run `git reset --hard`, `git checkout -- .`, or equivalent destructive
  cleanup unless the user explicitly asks for that exact operation.
- When a file contains unrelated hunks, stage only the intended hunk with
  `git add -p` or `git apply --cached`.
- Before committing, verify `git diff --cached --stat` and
  `git diff --cached --name-only`; after committing, verify
  `git show --name-status --stat HEAD`.
- If unexpected files entered a commit, use `git reset --mixed HEAD~1` and
  recommit the correct scope. This preserves the working tree while fixing the
  commit boundary.
- A local branch that is ahead of its upstream is not published. At closeout,
  either push/open or update the PR, or explicitly record why the commits remain
  local-only.
- Publish a completed clean topic branch with
  `composer pr:publish -- --title "<title>" --body-file <path> --local-review <receipt>`. Start the body
  from `.github/pull_request_template.md`; do not replace it with ad hoc
  `gh pr create --body` text that omits `Scope`, `Boundary`, `Verification`, or
  `Risk`.
- The publisher checks the current `origin/master` baseline, creates the PR,
  and requests protected squash auto-merge. It never bypasses required checks
  and never deletes local or remote branches, because this repository commonly
  uses multiple worktrees.
- The cross-repository contract is
  `/Users/muze/gitee/npcink-workflow-toolbox/docs/platform/pr-publishing-standard-v1.md`.
- For multi-repo closeout, run the central quality matrix from
  `/Users/muze/gitee/npcink-workflow-toolbox`: `composer quality:matrix` for
  status and `composer quality:matrix:run` for the gate-running matrix. Do not
  copy that cross-repo script into this repository.

## Post-Merge Cleanup

After useful code is merged to `master`:

1. Fetch and prune remotes, then fast-forward the main worktree to
   `origin/master`.
2. Confirm the main worktree is on `master` with `git status --short --branch`.
3. Inspect `git worktree list --porcelain`; remove only clean auxiliary
   worktrees whose branches are fully merged.
4. Delete local merged topic branches with `git branch -d`, not force delete.
5. Check remote branches with `git ls-remote --heads origin`; delete stale
   Codex branches only after their useful commits are merged or intentionally
   preserved in a new pull request.
6. Leave Dependabot or other maintenance branches alone unless their pull
   requests are reviewed, current with `master`, and required CI has passed.
7. If unrelated local edits remain, call them out explicitly and do not revert,
   stage, or include them in cleanup commits.

The target steady state after cleanup is one local worktree on `master`, no
stale Codex branches, no open obsolete pull requests, and `origin/master` as
the only non-maintenance remote branch.

## When To Open Issues

Do not create an issue for every small fix. Open issues for durable work that
needs tracking across more than one short session:

- WordPress.org review feedback;
- release tasks;
- ability contract changes;
- security or governance-boundary risks;
- multi-day or cross-repository work.

Small local fixes can go straight to a branch and pull request.

## Verification

Use the tier that matches the moment; do not skip gates and do not run the
release tier for ordinary iteration.

Resync vendor tooling (`composer install`) before trusting a local PHPStan
ratchet failure: the ratchet measures HEAD with the local vendor but the
base in a fresh install, and a stale vendor produces cross-version false
verdicts.

Iteration tier (~25 seconds; run while iterating on any change):

```bash
composer test:core
```

Default source gate (run before opening a pull request):

```bash
composer test:all
composer analyse:phpstan
git diff --check
```

The level-4 changed-file ratchet (`composer check:phpstan-ratchet`) is not part
of `test:all` and normally runs only in CI. When a change adds files under
`includes/`, run it locally first: new files fall under the conservation rule,
and provably-true defensive guards count as new level-4 findings. A green
`composer analyse:phpstan` does not imply the ratchet passes — level 4 counts
`alreadyNarrowedType` findings (for example `is_array()` over a PHPDoc-typed
value) that the analyse level suppresses, so prefer casts over always-true
assertions and run the ratchet locally whenever `includes/` files change, not
only when files are added.

Release-facing gate (unchanged; adds the PHPStan level-4 total ratchet
through `composer release:verify`):

```bash
composer check:boundary
composer check:wporg
WP_PATH=/path/to/wordpress composer release:verify
```

Toolkit publication requires an independent Codex review for every PR, including
publisher dry runs. Follow the canonical Toolbox `docs/platform/ai-code-review-standard-v1.md`.
Use a separate conversation that did not author the change. Verify its source,
base, head, full diff and findings. Keep the original `independent_codex_review.v1`
receipt outside Git. Do not expose thread IDs or the JSON in the PR, use a provider,
or re-enable retired review workflows. Required CI and conversation resolution remain.

Under `## AI Review Triage` include exactly one visible line
`Independent Codex review SHA256: <lowercase SHA256 of the original JSON bytes>`
and a `- F1 fix: ...` or `- F1 accept: ...` line for each actual finding ID.
The legacy filename below is a verifier only. From this repository, with private
receipt and completed PR body paths set, run:

```bash
export TOOLKIT_REVIEW_TOOLBOX=/absolute/path/to/npcink-workflow-toolbox
python3 "$TOOLKIT_REVIEW_TOOLBOX/scripts/local-qwen-review.py" \
  --verify "$RECEIPT" --base origin/master --head HEAD --body-file "$PR_BODY"
```

Pass the same `--local-review "$RECEIPT"` and `--body-file "$PR_BODY"` to
`composer pr:publish`. Missing, failed, stale or untriaged receipts block
publication. A base, head or diff change requires a new review.

Release-facing gate:

```bash
composer check:boundary
composer check:wporg
WP_PATH=/path/to/wordpress composer release:verify
```

Before preparing WordPress.org SVN from source, run those same explicit
boundary and WordPress.org static guards:

```bash
composer check:boundary
composer check:wporg
```

For this device, WP-CLI is installed globally:

```bash
/opt/homebrew/bin/wp
```

WP-CLI is only a command-line tool. It still needs a real WordPress site target
through `WP_PATH` or `--path`. Local.app WordPress sites are useful and should be
kept for smoke tests, Plugin Check, and release verification.

For Local.app database socket issues, pass the site-specific socket through
`WP_CLI_MYSQL_SOCKET`. See `docs/wordpress-org-release-runbook.md` for the
current release verification example.

## Release Rules

- Do not retag historical releases.
- Release work should update the plugin header version,
  `NPCINK_ABILITIES_TOOLKIT_VERSION`, `readme.txt`, `CHANGELOG.md`, and a
  release verification note at `docs/archive/release-X.Y.Z-verification.md`.
- Use `composer check:boundary`, `composer check:wporg`, and
  `composer release:verify` before tagging or WordPress.org publishing.
- Verify boundary-language drift across `AGENTS.md` and
  `docs/workflow-definition-contract.md` before tagging.
- Use `VERSION=X.Y.Z composer release:prepare-wporg` to prepare the local SVN
  working copy.
- WordPress.org SVN credentials must be typed only into the user's terminal.

## Prompt Replacement

The maintainer should not need to paste a long project prompt every time. Treat
this file as the reusable prompt for future AI sessions. If a tool does not read
`AGENTS.md` automatically, the first instruction should be only: "Read
`AGENTS.md` first."
