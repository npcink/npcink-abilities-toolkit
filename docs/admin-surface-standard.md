# Abilities Admin Surface Standard

Status: active for `Npcink AI -> AI Ability Set` and the standalone
`Tools -> AI Ability Set` fallback.

## Purpose

The Abilities admin page is a site-operator ability status, review, check, and
connection surface. It exists to explain which WordPress abilities the site
exposes to AI clients, whether write-like abilities require host approval, and
whether safe read-only checks can run.

Developer-oriented REST values remain available, but they should not be the
default first impression.

## Overview Information Architecture

The default **Abilities** tab (stable URL key `overview`) uses WordPress
settings conventions. Show the available ability count and registration
boundary, or actionable registration, REST, callback and routing warnings.
Keep write-safeguard posture visible in the read-only form above search.
Use a checkbox and explicit Save Changes; never save on filter navigation.
Keep the manage_options, admin-post, nonce and narrowing-only rules intact.

The second tab, **Developer Tools**, contains Connection, Checks, Workflow
definitions and Runtime. Only render the selected section. Show package status,
WordPress version, menu detection and REST/MCP declaration counts in Runtime.
Neither menu detection nor discovery metadata proves authorization or execution.
Do not recreate the metric tiles, task map, shortcut row or a second catalog.
Keep stable, shareable admin URLs for filters and older links, including
`technical&npcink_abilities_toolkit_sub=catalog`, `abilities` and `catalog`.
See [the retirement decision](archive/2026-12-24-ability-settings.md).

## Workflow Scenario Overview

The workflow scenario catalog renders under Developer Tools → Workflow definitions through
`npcink_abilities_toolkit_get_workflow_definitions()`. The block is
documentation-only:

- it renders recipe titles, natural task examples, and entry ability ids;
- it must not add run, execute, schedule, retry, or approval affordances;
- it must not display workflow state, approval state, or audit data;
- host products remain the only execution surface.

## External Documentation Links

The admin surface may link to the repository's published documentation on
GitHub. External links must:

- use stable `blob/master` documentation URLs declared as class constants;
- open in a new tab with `rel="noopener noreferrer"`;
- stay limited to integration and contract guidance (REST client quickstart,
  host approval contract, troubleshooting) — never deep-link source code or
  internal tooling.

Link the approval contract from package details and troubleshooting from warnings.

## Ability Catalog

The old **Audit table** and grouped browse URLs use the same paginated list.
Show name, description, task group, risk and provider namespace. Keep missing
callbacks visible. Row details provide ID, internal category, schema availability
and callback status. Search includes technical IDs; group and risk are primary
filters. **More filters** holds internal category and page size. Preserve group,
query, risk, category and page size across pagination. Default to 25 rows (legacy
page-only links: 10). Do not use the catalog to configure MCP access.

## Checks

Safe checks render as a section inside the Developer Tools tab, separated
from developer REST fetches:

- at most two official read-only ability checks may be visible: site info and
  bounded redacted diagnostics summary;
- check copy must say that the checks do not write content, call models, or
  contact external services;
- the Checks section should explain what each check proves and what it does
  not prove before the operator runs it (purpose table may sit behind Check
  details per Developer Tools Information Architecture);
- check results should default to a plain summary table that answers what
  worked and what needs attention;
- raw JSON response details may be kept behind an explicit support disclosure
  after a check runs.

## Connection

Connection and low-frequency details open the Developer Tools tab as its
first section:

- REST endpoint URLs should be visible with copy actions;
- the Toolkit contract endpoint should be visible as a copyable host/runtime
  discovery value;
- browser REST fetch buttons should be grouped as discovery fetches;
- copyable registered ability ID export;
- compatibility projection notes for Npcink AI consumers.

## Developer Tools Information Architecture

Developer Tools is the integrator surface: endpoints, runtime details, static definitions and
read-only checks. Quiet density is welcome. **Positioning decides what stays visible** — ops and key connection values stay always-on; long copy, raw JSON,
purpose tables, and environment footnotes fold or use `ⓘ` / `title`.
User-visible chrome stays localized (including Simplified Chinese). Each
Developer Tools sub-view keeps **at most one solid primary button**.

### Always visible

**Connection**

- One page heading only: **Connection values** (subnav already says Connection —
  do not repeat a visible Connection h2);
- Connection values table (Abilities / Categories / Contract endpoints + Copy);
- one faint docs-only link row under the table (REST client quickstart · Host
  Approval Contract) — never share a visual band with discovery actions;
- a separate ops band: small **Raw discovery fetches** title, then Fetch
  Abilities · Fetch Categories, then folded Discovery response / Ability ID export
  as compact text disclosures (not empty gray cards).

**Checks**

- safe-check actions with a single solid primary (**Run Site Info**); secondary
  **Run Redacted Diagnostics**;
- check results summary area (empty state until a run).

### May fold, use ⓘ, or live under More filters

- long orientation copy on Connection / Catalog / Checks may use a visible
  quiet description; do not leave important facts in title or screen-reader
  text only;
- Check details purpose table ("what it proves" / "what it does not prove");
- Discovery response textarea and Copy response;
- Ability ID export and raw JSON support
  disclosures after checks;
- auth / environment footnotes on discovery fetches.

### Density rule

Collapse secondary tutorial, raw payloads, and purpose tables; never collapse
endpoint values, discovery fetch actions, catalog search, or the one primary
check action. A quieter style is fine; a Connection screen that hides endpoints
or a Catalog that buries search is not.

## AI Ability Set

Use native WordPress settings styles without adding unrelated settings. Plugin-list action
links, page headings, and menu labels should use abilities language rather than
Settings or Diagnostics language. Diagnostics remain a bounded check, not the
page identity. The on-page heading must match the registered menu label
("AI Ability Set") so the clicked destination is confirmed on arrival.

Host products that want the `Npcink AI -> AI Ability Set` placement must
register the shared `npcink-ai` top-level menu at an `admin_menu` priority
lower than 40, because the Toolkit submenu attaches at priority 40 and falls
back to Tools when the parent menu is not registered yet.

A one-time post-activation welcome notice may point operators to the status
page. It must be per-admin, must clear after the status page is visited or the
notice is dismissed, must stay silent for activations without an admin session
(CLI, network bulk activation), and must not become a recurring nag.

Workflow scenario cards localize recipe titles and natural task examples at
render time with the plugin text domain. The recipe payloads themselves
(REST discovery, contract projection, replay fixtures) remain untranslated
English contract data.

Do not add demo/showcase execution buttons, model-call buttons, write buttons,
or workflow-run buttons to this package surface. Real workflow execution belongs
to a host product such as Npcink AI/Core, not to the capability package admin
page.

## Time Display

Ability callbacks may return UTC, ISO, or explicitly named `*_gmt` fields as
machine-readable contract values. Keep those output field names and semantics stable.

If the Abilities admin page ever shows a timestamp to a human operator, format
the visible value through the WordPress site timezone as `Y-m-d H:i:s`. Do not
print raw UTC strings, ISO timestamps, or `*_gmt` ability values directly in
the human-facing admin UI unless the label explicitly describes a
machine/debug value.

## Do Not Add

Abilities admin must not add:

- Core proposal approval, preflight, or audit workflows;
- OpenClaw handoff or Application Password generation;
- Cloud API key, runtime, billing, or entitlement controls;
- model routing, prompt/preset settings, queues, workflow runtime, MCP
  governance, or final write approval truth.

## Verification

Static contracts should assert that the page remains a user-facing ability
status/check/developer-access surface, keeps the standalone Tools fallback, and
never becomes a Npcink AI runtime or governance console.

For a change to Overview or the catalog, use a real browser on an isolated
WordPress site in addition to static gates:

- Verify the loaded candidate revision and compare with a named baseline when
  judging a regression. Record the actual CSS content viewport, not the outer
  browser window. At 1440 × 900 and 1280 × 713, check the first viewport from
  scroll origin; at narrow widths, check the reading order and horizontal
  overflow. Capture evidence after navigation transitions settle.
- Walk the plugin-list link, legacy catalog links, group, risk, query, reset,
  pagination and row details. Verify focus, Enter toggle and missing callback
  warnings. Verify developer navigation and form isolation.
- Check rendered English and Simplified Chinese labels in settings and catalog;
  when translations change, compile and verify the bundled MO as well as the
  source strings. Keep simulated viewports, physical devices, and untested
  host/write scenarios distinct in the evidence.

See the [2026-12-04 browser QA record](archive/2026-12-04-admin-task-catalog-browser-qa.md)
for the original acceptance cases and disposition of baseline issues.
