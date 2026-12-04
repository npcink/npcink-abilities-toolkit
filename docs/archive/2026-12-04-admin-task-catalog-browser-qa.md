# Admin Task Catalog Browser QA — 2026-12-04

Status: historical candidate evidence, not a merge or release record.

## Scope and identity

- Comparison baseline: `bb1f2b68693a017c50c3bda9bdbc880c1dfd4de2`.
- Original independent QA candidate: `2de4288551da19276ff24629ae23cb19a062664e`.
- Fixed browser candidate: `ed46a2f506b8787fbcde722fb4b9412ec8d54eef`.
- This changes only the Toolkit admin inspection surface. Operator task labels
  are not ability IDs, API categories, or new authority to execute abilities.
  Existing dry-run and host-approval boundaries remain unchanged.

## Issue disposition

| Issue | Disposition | Reason or follow-up |
| --- | --- | --- |
| ISS-01 | Fixed in the candidate | Keep the default groups collapsed, but show a rotating disclosure marker, visible keyboard focus, and native Enter behavior. Preserve auto-expansion from the map and search. |
| ISS-07 | Fixed in the candidate | Keep next actions, package status, and the read-only control beside the map at the desktop acceptance sizes. Keep them in order and scrollable on narrow screens. |
| NEW-01 | Fixed in the candidate | Translate Media and Comments in the overview and catalog in the bundled zh_CN catalog; verify rendered strings, not just the source PO. |
| ISS-05 | Fixed in the candidate | Stack the risk label and availability in the audit table rather than leaving an orphan separator on wrap; keep both values. |
| ISS-02 / ISS-03 | Deferred, pre-existing | Review together in a dedicated follow-up: expose the Checks safety copy and Connection authentication guidance where an operator needs them. Preserve the already-visible nonce explanation and retest both empty and populated states. |
| ISS-04 | Deferred, pre-existing | Separately review technical IDs and URL wrapping in Connection exports and scenario chips; start with the technical catalog at narrow widths and preserve exact copied values. |
| ISS-06 / ISS-08 | Prior evidence only | ISS-06 was not reproduced at approximately 782 px on the original candidate. ISS-08 was already improved there; neither is a new fix in `ed46a2f`. |

Deferral means outside this candidate, not that the observations are invalid
or fixed. The original report's copy timing, welcome notice, site-info display
classification, and loading/retry questions are not confirmed fixes.

## Independent browser evidence

A different AI tester used two fresh headed Chromium 159.0.8154.6 sessions on
macOS for the English and Simplified Chinese administrators. The fixture was
isolated, standalone WordPress 7.1.4 / PHP 8.4.21. The loaded plugin code, CSS,
and zh_CN MO matched the fixed candidate. All four scoped fixes passed.
This is browser evidence, not research with real users or release acceptance.

| Scenario and replay | Observed result | Representative capture |
| --- | --- | --- |
| Open Tools → AI Ability Set at 1280 × 713 and 1440 × 900 at scroll origin; inspect the four status metrics, task map, next actions, package statuses, and full read-only form. Resize to 390 × 844 and scroll through the sections. | The desktop content fit in both locales. At 1280 × 713, the form bottom was 699.35 CSS px in English and 659.35 in Chinese; Apply ended at 677.15 and 637.15 respectively. At 390 px the sections stacked and document scroll width matched client width. No form submission. | `overview-en-US-1280x713.png`, `overview-zh-Hans-1280x713.png`, `overview-en-US-390x844-lower.png` |
| Open View Abilities from Overview and the plugin list. Tab to the first group and press Enter twice. From the Overview map open Articles, then select All groups; search for Trash Post, select All groups again, then Reset. | All nine groups began collapsed, with a visible marker. Keyboard focus had a 2 px outline; Enter opened/closed the group and rotated the marker. The map and search opened the matching group; All groups cleared the group filter without erasing a search, and Reset cleared both. | `catalog-en-keyboard-focus-1440.png`, `catalog-en-keyboard-open-1440.png`, `catalog-en-map-articles-expanded-1440.png`, `catalog-en-after-reset-1440.png` |
| As a Simplified Chinese admin, inspect the Overview map, open 媒体, and select 评论 in the catalog. | The map, filter labels, and group headings used 媒体 and 评论; the selected groups opened and showed 36 and 15 abilities respectively. | `catalog-zh-Hans-media-map-1440.png`, `catalog-zh-Hans-comments-filter-1440.png` |
| Search for Trash Post and switch to Audit table at 1440 and 390 px. | The single result preserved search; its high-risk label and availability were vertically stacked with a 4 px gap and no separator at either width. The ability was not run. | `catalog-en-audit-trash-post-1440.png`, `catalog-en-audit-trash-post-390.png` |

The capture filenames identify local QA artifacts; the repository record does
not depend on a temporary server, credentials, or screenshots to replay the
scenarios. This check does not cover native Safari/WebKit, physical mobile
hardware, a host menu, persistence of the read-only setting, or injected
network errors. The tester blocked non-fixture browser traffic and did not
change settings or content. No production or WordPress.org deployment was
tested.

## Source verification and lessons

- `composer test:all` (with inherited `GIT_CONFIG_COUNT` removed for Git
  fixtures), `composer analyse:phpstan`, `composer check:boundary`,
  `composer check:wporg`, and full-candidate `git diff --check` passed.
- `composer check:phpstan-ratchet` passed against the comparison baseline;
  changed-file level-4 total was 12, down from 13. `msgfmt --check` recompiled
  the Simplified Chinese MO and the bytes matched the checked-in artifact.
- Keep the baseline, browser candidate, reviewed PR head, and squash-merged
  revision distinct. A gate or screenshot for an earlier revision does not
  accept a changed UI. A docs-only handoff can reference the browser candidate
  when the shipped code and assets are unchanged.
- Measure the CSS content viewport, not the outer window; pair geometry with
  screenshots after navigation transitions. A translation source or a
  keyboard event in a unit test does not prove rendered locale or focus.

The durable replay checklist lives in the
[admin surface standard](../admin-surface-standard.md#verification).
