# Media Ability Contract Evolution Standard v1

## Before Changing A Contract

1. Identify whether the change is a reusable WordPress contract gap or merely
   a host/product convenience.
2. Inventory every consumer and the exact source SHA used by each one.
3. Decide whether the field is additive, required, renamed, or semantic.
4. Add v3 fixtures and denial/round-trip tests before changing release notes.
5. Run the cross-repository matrix and record accepted versus candidate status.

## Write Boundary

Abilities may discover, validate, preview, or build a proposal. Final writes
remain host-governed and must carry the expected-current fingerprint,
replacement lineage, source match, and explicit native-editor commit posture
when applicable. No ability may smuggle raw database fields, private content,
attachment filesystem paths, credentials, or provider logs into a public
payload.

## Release Proof

For every release, record current assertion counts rather than copying an old
verification note. Run source/static/security/performance gates, minimum and
current WordPress/PHP smoke, packaged Plugin Check, exact-SHA CI, matrix,
package SHA-256, and manual WordPress proof where available. Classify
non-blocking warnings and preserve known M4/Docker/runtime blockers.

During freeze/observe, add no new ability unless a failed consumer proof
identifies a small Toolkit-owned contract gap. Prefer a corrected contract,
permission denial, replay fixture, or bounded performance fix.

## Media list empty caption (v1)

`npcink-abilities-toolkit/list-media` interprets `has_empty_caption: true` as
an empty attachment `post_excerpt` after trimming ordinary ASCII spaces.
An empty string or a string of ordinary spaces matches; a tab or newline is
not stripped. This is the attachment caption, not ALT, a caption in an article,
or `_wp_attachment_metadata`. Omission or `false` does not filter. Combining
`has_empty_alt: true` and `has_empty_caption: true` selects their intersection.

Compatibility: the previous `true` checked for missing or empty attachment
metadata. Callers that explicitly passed `true` may see different rows even
though the schema, unchanged default, and ALT-only behavior remain compatible.

The shared list filters captions before counting and pagination, then checks
`edit_post` per returned attachment. On a populated page, raw `total` is the
WordPress query count before these per-object checks, not the authorized item
count. On an out-of-range/empty page WordPress may report zero even when the
filter matched some objects on earlier pages; that value does not prove no
matches. The Smart Ask explicit media window has a separate authorized-count
contract; do not infer its guarantees from the shared list.

## Selected-post image inventory (v1, local PHP only)

`npcink-abilities-toolkit/list-post-image-references` answers which local image
attachments are referenced in selected **saved** `post` objects, not which
attachments happen to be filed under those posts. The consumer first resolves
article targets. No query phrasing or follow-up action is built into this tool.

- Input: `post_ids` (one to five positive integer IDs); optional exact image
  `mime_type`, inclusive `min_bytes`, `exclude_featured`, and `limit` (default
  20, at most 50). The caller must have `manage_options` and `upload_files`, and
  be able to edit every selected post. A denied/missing post fails the entire
  scope; denied attachments are not returned. No REST, public MCP, or Core
  catalog projection is provided.
- The inventory covers literal saved `<img src>` in block and classic HTML,
  plus `_thumbnail_id`. A `wp-image-*` hint must agree with the canonical file
  or its stored subsize path. Without an ID hint, only a unique exact canonical
  same-origin uploads URL is resolved. No remote checks, dynamic blocks,
  shortcode expansion, `srcset`-only references, general URL guessing, synced
  patterns, theme rendering, or site-wide usage scans. `exclude_featured`
  removes an image featured in **any selected post**, not all posts on the site.
- Results are sorted/deduplicated by attachment ID. Each item has `attachment_id`,
  `mime_type`, `body_post_ids`, `featured_post_ids`, and `bytes` when the
  canonical file is a readable regular file inside the local uploads root.
  `bytes` measures the primary file, not delivery transfer size or all variants.
  Missing/unreadable files have no `bytes`; they cannot meet `min_bytes`.
  Raw content, titles, URLs and filesystem paths are not in the payload.
- `matched_count` is the number of observed distinct attachments meeting the
  filters before `limit`. `unknown_size_count` counts observed qualifying
  MIME/featured rows with unknown bytes, before applying `min_bytes` or `limit`.
  `unresolved_count` counts inspected references that could not be identified or
  disclosed, including external URLs; it is not a count of distinct assets.
  `items_truncated` means the response limit omitted matches. `scan_truncated`
  means a body exceeded 256 KiB, more than 150 image tags were encountered, more
  than 20 distinct URL-only lookups were needed, or a token was incomplete.
  Both flags describe this scope, not a guarantee about unsupported content.

Inventory is evidence for a proposal, never an authorization or a complete
impact assessment. Any later replacement must still bind the exact reviewed
items and source state and verify affected references through the governed
write/recovery path.

## 本地图片清单续读（迁移前记录）

Toolkit `010e06b` 的 `get-media-inventory-health` 支持页码和指定附件，不能表达 ID 下界。Toolbox `e0239b3c` 的 `Provider_Client::toolkit_media_inventory_after_id()` 先用 SQL 取下一组 ID，再调用该能力逐项复核。离线注入数据库失败、返回空数组，`after_id=32` 被误报为 `empty / has_more=false`。指定 ID 的二次查询也需区分失败和有效空集。

计划只迁移本地候选读取至 Toolkit 内部 PHP 方法，保留原能力 schema、上传和逐项编辑权限，不暴露候选给模型。每批最多十项，额外一项仅判断续页。Toolbox 仍持有任务状态、重试和在途回执。验证失败、空集、翻页、撤权及缺依赖，先升级提供方再升级消费者；异常时暂停续跑，保留游标和在途回执，先回退消费者再回退提供方，不自动重投。原实现有误判风险，仅供恢复和对照。

**本地候选。** `Media_Inventory_Cursor::read()` 只在 PHP 内调用，按 `upload_files` 复核，传入既有清单回调，逐项 `edit_post` 仍由清单检查。返回的游标是扫描位置，不能推断可见总数。`tests/media-inventory-cursor.php` 验证数据库报错、空集、非法序列、三取二、权限不足、读取中撤权及真实清单回调收到模拟明细查询失败。正常一批一次候选查询、一次清单回调；空集和首查失败均不调清单。未验真实数据库、在途 Cloud 任务或发布组合。
