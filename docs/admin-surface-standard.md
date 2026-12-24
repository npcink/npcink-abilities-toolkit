# Abilities Admin Surface Standard

Status: active for `Npcink AI -> AI Ability Set` and the standalone
`Tools -> AI Ability Set` fallback.

## Purpose

One WordPress settings page, no tabs. Before adding a surface, read the
[removal decisions and reopening criteria](archive/2026-12-24-ability-settings.md).
Do not restore old UI from release screenshots or historical tests.

Show the available ability count or actionable registration, REST, callback
and routing warnings. Registration does not grant client access. Keep the
write-safeguard posture visible in the read-only form above search. Require
manage_options, explicit Save Changes, admin-post nonce and narrowing only.
Read back the option before reporting success. Show possible host restrictions
only when reads remain, neither write nor destructive abilities are registered
and the site toggle is off. Keep stable, shareable admin URLs for filters. Show five abilities per page by default; let operators choose a larger page size when needed. Old tab parameters have no
effect. Neither navigation nor opening a disclosure executes an ability.

## Developer information

After the catalog, use one native details element, closed by default. Include
copyable ability and contract URLs, REST authentication guidance, a client
guide and two manual actions. Check REST API samples one `npcink-abilities-toolkit` name via a
same-origin REST GET with the current admin nonce, without redirects or raw
output. Report X-WP-Total if present. Report empty, invalid and denied responses separately. Never infer
MCP access. Keep the bounded redacted diagnostic separate. Verify nonce, admin and
ability permissions. Disable unavailable diagnostics with an explanation.
Only show copyable JSON after success. A local result cannot prove external
client access. No package dashboard, workflow cards or REST test console.

## External Documentation Links

The admin surface may link to the repository's published documentation on
GitHub. External links must:

- use stable `blob/master` documentation URLs declared as class constants;
- open in a new tab with `rel="noopener noreferrer"`;
- stay limited to integration and contract guidance (REST client quickstart,
  troubleshooting) — never deep-link source code or
  internal tooling.

Link troubleshooting only from warnings.

## Ability Catalog

The old **Audit table** and grouped browse URLs use the same paginated list.
Show name, task group, risk, provider and a dedicated Details column.
Keep descriptions searchable but show them only in the dialog. Keep missing
callbacks visible. Row actions open a native dialog for one ability. The dialog provides ID, internal category, schema availability
and callback status. Allow copying one ID. REST and MCP declarations are not
authorization. Link callback warnings to the same filtered catalog; preserve
the filter when paging and drop it on reset. Search includes technical IDs; group and risk are primary
filters. **More filters** holds internal category and page size. Preserve group,
query, risk, category and page size across pagination. Default to five rows. Keep pagination above the table only;
on narrow screens show previous, current/total and next. Use one labelled close icon in the dialog header and retain Escape and focus return. Do not use the catalog to configure MCP access.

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
  warnings. Verify the developer disclosure and form isolation.
- Check rendered English and Simplified Chinese labels in settings and catalog;
  when translations change, compile and verify the bundled MO as well as the
  source strings. Keep simulated viewports, physical devices, and untested
  host/write scenarios distinct in the evidence.

See the [2026-12-04 browser QA record](archive/2026-12-04-admin-task-catalog-browser-qa.md)
for the original acceptance cases and disposition of baseline issues.
