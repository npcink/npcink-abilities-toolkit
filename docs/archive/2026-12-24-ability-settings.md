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
Implementation and browser validation pending.
