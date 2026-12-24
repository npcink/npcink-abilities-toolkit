# Toolkit admin: replace overview with ability settings

Decision before implementation, baseline `115beb5` (includes the Chinese gate).
The operator screenshot shows four competing metrics, a map, four shortcuts
and package internals above/beside the only safety setting. The host signal is
only a parent menu; registry REST/MCP flags do not attest client access.

`Test_Page::render` -> `Overview_Sections::render_status_summary` ->
`Task_Groups::render_map` and next actions currently link back into the
technical catalog. `Catalog_Sections` renders grouped browse and audit rows
from the same registry. Replace these duplicate presentations and their CSS
with one filtered paginated table on the default tab, beside a concise
registration result and the existing explicit read-only form. Keep group
classification and plugin-list links. Preserve old query targets as aliases.
Move package metadata and discovery counts to technical runtime information;
keep connection/export, checks, definitions and failure notices accessible.
No change to options, permissions, nonce checks, approvals, jobs, API contracts,
model calls, client access or external data. No new storage or migrations.

Verify default, filtered, empty, old links, pagination, technical navigation,
read-only consequences, desktop/mobile layout and translations. Restore the
admin files and tests together from the baseline if a critical path breaks;
reopen separate views only for a demonstrated unsupported operator task.
## Local results — 2026-12-24

Decision `6c832cf`; implementation `3957a14`. Removed the metrics, next-action
row, map, grouped renderer and duplicate technical table, not just their CSS.
The plugin action and reset/pager share the same catalog URL. Row details keep
ID, category, callback and schema indicators; Connection retains ID export.
Runtime owns package and declaration details. No old renderer callers found in
includes or assets. Developer and operator views use the original registrar;
no new callback executions, option saves, jobs, receipts or billable requests.

Core, full tests, PHPStan, changed-file ratchet (69 → 69), diff checks and
seven msgfmt checks passed. Chrome with PHP test bootstrap, compiled Chinese
translations and WordPress CSS at 1280×713, 1440×900 and 390×844: no horizontal
overflow. Checked legacy group link, filtered pagination, search, no match,
reset, write filter, keyboard details, Runtime and English title. Fixture-only
read-only registration dropped from 166 to 125; denied user got no catalog.
Not a WordPress integration test: nonce save, real host navigation, 119 page,
CI, human acceptance and release are outstanding. No cross-repo contract change.
Refresh public screenshot assets separately before release.

## Shared 119 development check — 2026-12-24

Toolkit 0.8.1 active. Seven files (five Admin PHP templates/helpers, admin.css,
zh_CN.mo) matched `115beb5` before guarded wp119-sync and `3957a14` after.
No comment-only JS or other locale updates deployed. For rollback compare each
current hash to the candidate before restoring its baseline; stop on drift.

The authenticated hosted admin page showed 166 registrations in the temporary
administrator session. Chrome at 1440×900, 1280×713 and 390×844 had no document
horizontal scroll (clipped mobile header extends 2px within the page margin).
Verified Chinese search, keyboard detail disclosure, no results, reset, legacy
media link, second page and write filter, and navigation to all four developer
sections. Temporary accounts removed. No save, diagnostic execution or MCP
changes; read-only option remained off. This is not a full-site revision check,
standalone placement verification, CI, user sign-off or production deployment.

## Developer Tools follow-up — decision before implementation (2d96aab)

119 inspection of `admin.php?page=npcink-abilities-toolkit&npcink_abilities_toolkit_tab=technical` showed a striped endpoint table with distant copy links, muted guides and a response disclosure before any request. Test_Page generated plugin-prefixed tab and sub keys; Task_Groups repeated the default overview key. Replace that presentation with native read-only settings rows and adjacent buttons, visible authentication guidance, and response disclosure on completion. Generate one `tab` (dev/runtime/checks/scenarios), none for overview. Keep legacy input, menu parent, fragments, endpoint URLs, ID export, REST authentication, capabilities and all checks unchanged. No cross-repo contract or matrix change.

Verify old/new navigation, mobile layout, copy, request success/failure, export, denied access and source gates. Restore only the affected navigation, template, assets and translations from 2d96aab if consumers break; reopen if a real host conflict or usability regression emerges.

Local follow-up to 4b8f420: core, full source suite, PHPStan and zh_CN (1,162 strings) passed. Browser fixture using the plugin renderer verified short routes, historical links, unknown tab fallback, denied access, three clipboard targets, ID export, mocked success/network failure and 390/1120 px layouts. 119 plan only: all five runtime files matched prior baselines (JS 115beb5; others 2d96aab). No new live acceptance, settings write or release. Publication awaits independent review.
