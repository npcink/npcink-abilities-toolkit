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

<a id="single-page-removals"></a>

## 单页后台移除决策（先归档，基线 17eb3fe）

**后续 AI 先读：本节取代上面两次保留独立开发者页的决定。** 不要因旧截图、发布日志、翻译条目或旧测试重新实现这些页面。Toolkit 提供能力和静态定义，不维护 API 调试器、运行控制台或工作流演示。用户确认内部开发阶段优先做减法；没有正式用户不代表没有内部调用。

119 旧版观察：运行环境列出 7 个包；检查在运行前已有说明、空结果及原始响应；工作流展示 12 张卡。代码核对：`Test_Page::render_technical_tab` 是下列子页分发点。在本仓及相邻 npcink 插件 includes 未发现其他代码依赖子页、卡片类、批量 ID 复制目标或私有 AJAX 检查动作（不代表外部客户端普查）。`Plugin` 仍调用 `Task_Groups::catalog_url`；目录仍使用分组、分类、风险过滤和分页。保留这些真实调用。

|拟退役入口及代码（均在 includes/Admin 或 assets）|依据及替代方式|仅在以下新证据出现时重开|
|---|---|---|
|`technical`、`tab=dev/runtime/checks/scenarios`、旧长参数及导航|一个菜单页已能承载只读设置、目录和折叠的开发者信息；旧链接忽略 tab 后仍落到本页，无独立路由或重定向|出现单页无法完成的独立操作任务|
|`Overview_Sections::render_runtime`、`render_package_status`、`Catalog_Presentation` 及包常量|菜单存在与注册计数都不能证明客户端授权。保留注册/回调/路由异常、能力目录、只读限制与排障文档；版本看站点健康，包策略查注册配置|真实缺失能力无法用目录、异常提示和包配置定位|
|`render_site_checks` 的 site-info 分支、说明表、空状态、`admin.js` 摘要渲染|`rest_do_request` 仅证明站内调用；保留一次手动、限字段的 `wp-diagnostics-summary` 及结果复制，客户端授权在实际调用方验证；`site-info` 能力仍在|脱敏结果无法诊断可复现故障且有明确缺失字段|
|`render_developer_access` 的分类框和两个 REST 发现 GET 按钮|保留能力和契约地址与接入文档；分类用标准 REST。减少后台请求与响应展示维护，但失去了管理员一键验证浏览器到站点的 HTTP 路径（见下文）|出现路由已注册、站内调用正常，但实际 HTTP 发现请求被拦截或返回非预期内容，且现有排查路径不足|
|`render_advanced_checks` ID 导出|单个 ID 查目录；审计完整注册 ID 可用 `array_keys( npcink_abilities_toolkit_get_registered() )`，不能拿 REST 可见子集代替|有实际批量交付需求且现有调用方无法读取注册表|
|`Scenario_Cards`、`Scenario_Translations`、专属样式及多语场景文案|卡片只展示静态示例；改由宿主使用 `list-workflow-recipes`、`get-workflow-recipe` 或 `npcink_abilities_toolkit_get_workflow_definitions()`；入口状态使用 `include_entrypoint_status`|宿主无法通过既有契约完成已验证的发现任务，优先修契约而非复制卡片|

边界：仅本仓后台、专用资源、语言包、文档及相应测试；无跨仓契约变更，不需矩阵。保留 `manage_options`、nonce、能力权限、脱敏、默认 dry-run 和宿主批准；不动能力、配方、注册策略、存储、费用、队列及在途回执。目标是载入时零能力执行；手动诊断每次一条本地请求，不主动外发。禁止为兼容保留第二套实现。

验证计划：旧链接、两种菜单、目录过滤/空结果、只读提醒、无权限、诊断禁用/失败/成功、复制、移动端、配方发现、翻译及源码门禁。若发现未覆盖调用方，停止相关删除；用 `git show 17eb3fe:<path>` 查旧代码，按需反向应用本次实现提交并重跑门禁，禁止覆盖并行改动。119 以实际文件摘要为准，不能把本地基线当已部署版本。

### 单页实施及验证结果（2026-12-24，本地）

- 决策提交 `121bd70`，实现 `b17abc4`，恢复参考 `17eb3fe`。上表所列后台入口及专用实现已移除，不是 CSS 隐藏。`includes/`、`assets/` 未检出旧导航参数、运行环境渲染、卡片类或发现请求按钮；保留 `Plugin`、`Health_Notices`、`Welcome_Notice` 仍使用的包状态和菜单逻辑。删除只用于旧界面的文档链接方法和分组写入计数，不影响宿主审批。运行源码 9 文件新增 99、删除 1,644 行。删除 148 个不再使用的源文案，新增两条七语文案，七种 MO 均重新编译；其他六语不是完整覆盖声明。
- `composer test:core`、`test:all`、`analyse:phpstan`、`check:phpstan-ratchet`（69 → 69）、`check:zh-cn`（1,016 条）、`node --check assets/admin.js`、七语 `msgfmt --check` 与 `git diff --check` 通过。保留配方发现、注册范围、第三方提供者及安全回归；单页测试阻止旧分发和调试入口回流。缩紧本次相关 PHP 文件的结构上限。
- 本地 Chrome + PHP 测试夹具（非真实站点）在 390、1280、1440 宽度验证：旧链接单页、分页、搜索/未命中/重置、目录详情、只读已选、权限拒绝、禁用诊断、地址与结果复制。加载、展开、复制无 POST；手动诊断每次 1 个 POST，PHP 仅允许固定脱敏路由（模拟 REST 成功），失败清空旧结果；模拟无效 nonce/无权限 403，旧 site-info 及未知动作 400。失败与目录无匹配分开显示。无新增设置写入、付费调用、审批或回执迁移。
- 119 仅计划比对：JS 对照 `115beb5`，CSS、四个 PHP 和中文 MO 对照 `2d96aab` 一致。未同步，三份本地删除文件未核对远程版本，不得直接删除或整目录覆盖。切换时注意旧 `Test_Page` 依赖原 trait 和包常量，不能先单独替换依赖。待受控部署、真实两种菜单/诊断/设置保存验收、独立审查、CI 及发布截图更新。分支未发布，不代表正式环境已生效。


### REST 发现检查：删除动机与未覆盖场景

`17eb3fe` 的 `Test_Page::render_developer_access` 仅提供能力和分类两个固定 GET。`assets/admin.js::runRequest` 使用当前管理员的同源会话及 `X-WP-Nonce`，显示 HTTP 状态和响应正文。它不是任意 URL 或写操作调试器。`b17abc4` 删除了按钮及结果面板，没有删除 REST 路由。动机是缩小后台维护范围，不是已证明没人使用或接口不重要。

目录读取注册表，路由告警检查注册状态，脱敏诊断通过 `rest_do_request()` 在 PHP 内部执行。三者均不能证明浏览器经 Web 服务器、代理或安全插件访问 `/wp-json/` 成功。当前应使用实际客户端身份请求能力列表，核对状态、响应类型和预期能力；如需验证管理员浏览器路径，要在该会话下携带有效 REST nonce，裸开地址不等价。成功也不能证明另一客户端或 MCP 已授权。

若排障证据满足上表条件，优先评估在现有折叠区手动检查一次能力列表的状态、JSON 格式及错误，不默认恢复分类请求、整段原始响应、独立 TAB 或通用调试器。此处是重开条件，不是已恢复功能。

### 2026-12-24 局部重开：只检查能力列表（基线 ef531de）

用户确认需要在当前管理员身份下验证浏览器到 REST 的实际 HTTP 路径。本地单页没有这种入口；注册表和 PHP 内部请求都不经此路径。119 旧按钮实测 GET 200，首屏返回 50 个带 name 的条目；证实可复用标准路由，不代表出现过线上故障。此决定仅取代上表中“不提供能力列表 GET”的部分，不恢复旧控制台。

计划在已有折叠区手动 GET 一次能力列表，只取一个 name 样本，使用同源会话和 REST nonce。反馈 HTTP 状态、列表格式、空列表或失败原因；拒绝跨源和重定向，不展示响应正文。无自动请求、分类请求、能力执行、写入、模型调用或客户端授权判断。仅改本仓后台模板、JS、七语翻译、文档和测试，不改契约，不需跨仓矩阵。验证正常、空、拒绝、异常格式、网络失败、重复点击及原诊断，运行源码和翻译门禁。回滚仅反向应用本次实现；新增其他探测仍需独立任务证据。

实施结果：决策 `b8a22ad`，实现 `8ba730d`。临时管理员浏览器中仅替换当前页的折叠区和脚本，使用 119 当前会话发出一次真实同源 `GET /wp-json/wp-abilities/v1/abilities?per_page=1&_fields=name`，HTTP 200，取得有效样本。零能力执行、零写入请求、无模型调用；不说明完整目录、外部客户端或 MCP 可访问。临时账号已清理，未部署插件。Chrome 夹具验证 390/1280 宽度、载入与展开不请求、重复触发仅一个请求、有效与空列表、HTML、缺少 name、401/403/404/500、网络失败、诊断独立可用。core/all、PHPStan、增量门禁、JS 语法、七语编译及中文 1,022 条校验通过。远端错误场景为模拟；未做部署后验收、独立审查或发布。

### 2026-12-24 小功能补强决策（先归档，基线 2013396）

用户确认按审查顺序落实六项低成本补强：限定 REST 检查到 Toolkit 命名空间；在单项技术详情显示 REST/MCP 声明；提供单项能力 ID 复制；给只读设置保存结果反馈；仅在写入能力缺失且只读未开启时提示可能的宿主/注册配置限制；提供回调异常快速过滤。均复用当前单页、目录、Nonce、注册元数据和既有查询，不新增页面、存储、能力执行、模型调用或共享配置。批量 ID 导出、分类请求、运行环境面板、场景卡和通用调试器不恢复。每项保留其能力边界：声明不等于授权；REST 检查不等于 MCP；限制提示不推断过滤器来源；异常过滤只读注册表。

目标文件：`includes/Admin/Test_Page.php`、`includes/Admin/Catalog_Sections.php`、`includes/Admin/Overview_Sections.php`、`includes/Admin/Read_Only_Mode.php`、`includes/Admin/Read_Only_Mode_View.php`、`assets/admin.js`、翻译、测试和用户文档。回滚点 `2013396`；遇到未覆盖调用方先停，不把六项扩成第二套控制台。119 只做计划与候选验收，文件摘要漂移即停止。

### 六项补强的本地结果（决策 e2ec7e7，实现 6e72b2d）

1. 手动检查仅取 `namespace=npcink-abilities-toolkit&per_page=1&_fields=name`。核对名称前缀，有 `X-WP-Total` 时显示数量，缺头不猜数量。Chrome 夹具覆盖 11 种响应，包括其他命名空间、空列表、拒绝及断网。载入/展开零请求，双击一次 GET，不显示原文，诊断仍独立。
2. 详情复用 `Entrypoint_Status::describe()` 展示 REST/MCP 声明及授权区别，不执行能力。
3. 单项 ID 与地址共用复制逻辑。模拟剪贴板写入与拒绝，分别核对 ID 和失败后选中的文字。未恢复批量导出。
4. 只读表单仍需 POST、nonce 和管理权限。PHP 夹具验证开启、关闭的读回及跳转、拒绝和过期 nonce 不改值；浏览器验证成功、失败、未知或状态不符、JS 清理 `atk_saved` 后刷新不重复。未模拟实际数据库故障。
5. 直接使用最终注册结果，未再调用宿主过滤器。`core_read` 且本地只读关闭时显示可能的限制；正常或已开启只读时不显示。
6. 告警、行标记和筛选共用回调判断。注入 29 项异常验证 `atk_callback=missing`、25+4 分页及重置，无第二份目录。

共享工作区另有工作流文件超出结构门禁上限，未改动或纳入。基于 e2ec7e7 的隔离副本通过 core/all、PHPStan、增量检查（四文件 6→6）、七语编译及中文 1,032 条校验；另验 JS 语法、390/1280 REST 布局和 diff 空白。无跨仓契约变更，无模型请求。未同步 119、未验真实站点保存、外部客户端或生产，未推送或独立审查。需要回退时仅反向应用 6e72b2d，保留决策及站点设置；不因此重开已删除控制台。

### 119 受控同步与真实后台验收（2026-12-24）

用户确认后，先运行 `wp119 option get home`（`http://127.0.0.1:18020`）和 `npcink119-check`，再逐文件执行 `wp119-sync` 计划。远端基线按旧现场文件分别核对：Test_Page `e32d9490`、Overview `ec982e3d`、Catalog `5d02d627`、Task_Groups `70a0f727`、Read_Only_Mode `6bb77bd3`、Docs_Links `af2bb392`、CSS `dd8b0237`、JS `79cae5ef`、中文 MO `9bda9f3f`；EntryPoint_Status 与 Read_Only_Mode_View 已与本地目标一致。摘要无漂移后，仅同步本次必要运行文件；Test_Page 先用兼容桥接完成安全切换，再收敛到提交 `6e72b2d` 的精确版本，最终远端摘要与本地一致。未同步文档、POT/PO 或其他会话文件，未覆盖共享 dirty work。

真实 `wp119-browser --admin` 临时管理员验证：页面标题“AI 能力集”、25 行目录、无旧 TAB、只读开关默认关闭；技术详情显示 REST/MCP 声明和授权边界，单项 ID 复制成功；REST 请求实际为当前站点同源 GET，`namespace=npcink-abilities-toolkit`、`per_page=1`、`_fields=name`，HTTP 200，`X-WP-Total: 165`；脱敏诊断成功；搜索/重置、390px 宽度（文档流宽度 390）无报错、无横向溢出；全程 `admin-post.php` 写入请求为 0。临时管理员已自动移除。未修改只读设置，未执行能力、未调用模型、未发布内容、未验证外部客户端/MCP 授权或生产环境。

### 单项能力详情弹窗与默认分页（用户批准，待同步）

用户确认将能力目录改为“页面保留搜索、筛选、分页，单项详情使用原生 `<dialog>` 弹窗”，并指定默认每页 5 条。实现边界：不把 165 项目录整体搬进弹窗，不新增 AJAX/REST 请求，不执行能力，不恢复调试器；弹窗只读取当前页面已注册数据，保留 ID 复制、回调、Schema、REST/MCP 声明和授权说明。关闭后恢复触发按钮焦点，移动端限制弹窗宽度和事实表格为单列。`per_page` 无效或缺省时统一回到 5；显式 10/25/50/100 仍可用。

本地实现尚未同步 119。已通过 PHP/JS 语法、`tests/run.php`（17,284 assertions）、中文 1,036 条校验和 diff 空白检查；待隔离副本补跑完整源码门禁、弹窗 390px 夹具及翻译构建后，再按旧现场摘要执行 `wp119-sync`，不覆盖其他会话文件。

### 弹窗版本 119 同步与验收（2026-12-24）

本地提交 `b72a073` 通过隔离副本 `composer test:core`、`composer test:all`、`composer analyse:phpstan`、中文 1,036 条校验、JS/PHP 语法和 `git diff --check`。共享工作区结构门禁仍只报告另一会话的 `Workflow_Definition_Provider.php` 超过既有上限，未改动该文件。

按 119 旧摘要逐文件计划并确认无漂移后，同步了 `assets/admin.css`、`assets/admin.js`、`includes/Admin/Catalog_Sections.php` 和 `languages/npcink-abilities-toolkit-zh_CN.mo`，未同步文档、其他翻译文件或其他会话文件。真实后台临时管理员验收：390px 下每页默认 5 行，生成 5 个原生 dialog；打开第一项显示能力 ID、REST/MCP 状态和复制按钮，关闭后弹窗消失，页面文档宽度仍为 390px。临时账号已自动清理；未改只读设置、未执行能力、未调用模型、未发布内容。最终 119 验收通过。

### 目录紧凑化决定（基线 6ce6683）

用户第 4 页截图中，`Catalog_Sections::render_ability_table` 重复输出弹窗描述且把详情操作放在标题下面，5 行已将唯一分页挤出首屏。批准移除表格描述输出，保留原注册数据、描述搜索、异常标记与弹窗全文；操作移至详情列，上下复用同一分页，默认 5 条。仅改 Toolkit 目录、CSS、语言文件、测试及文档；无契约、权限、配置、能力执行变化，不需跨仓矩阵。验证桌面、窄屏、翻页与筛选、弹窗、翻译、源码和 PHPStan。若实际任务无法凭名称辨识，再评估摘要；回退到上述基线对应文件，119 仅按核对过的摘要增量处理。

### 紧凑目录 119 验证（2026-12-24）

决策 `cd37bbc`，实现 `f533d3a`。隔离副本通过 `composer test:core`、`composer test:all`、`composer analyse:phpstan`；以 `6ce6683` 为基线，Catalog 的 PHPStan 四级错误 0 → 0。七语 msgfmt 检查和差异检查通过。119 按旧 SHA 核对、备份并仅增量同步中文 MO、`assets/admin.css`、`includes/Admin/Catalog_Sections.php`，新摘要均匹配，未同步其他会话修改。

119 临时管理员浏览器检查通过：1366×768 第 4 页顶部可翻页，5 行、5 列，描述不在表格，详情列可打开全文并用 Esc 关闭；顶部到第 5 页、底部返回第 4 页。390×844 显示上一页、4 / 34、下一页，无横向溢出。描述片段搜索命中 1 项，无结果时无表格及分页。截图为本机会话附件 compact-119.png、compact-mobile.png。临时账号已移除。未逐一实测其他语言及所有每页条数，未做 CI、生产发布或人工验收。

### 目录与弹窗去重决定（基线 9cbf99a）

按用户两张截图修订上一决定：默认五行重复分页，弹窗底部提交按钮重复右上角关闭且原字符过小。移除 Toolkit Catalog_Sections 表后分页调用、dialog 底部表单与专用 CSS。仅用顶部原分页和右上角带可访问名称的 WordPress 关闭图标，保留 Esc、焦点返回。仅涉及模板、后台样式、规范与归档，不动权限、契约、其他会话或共享配置，无需跨仓矩阵。计划验证核心测试、桌面与窄屏翻页、鼠标和键盘关闭。若长列表或弹窗出现实际操作障碍再重开；回退用上述基线对应文件，119 只按摘要增量恢复。

执行结果（决定 `c565d41`）：已删除表后分页及弹窗底部表单与样式，头部使用 Dashicons no-alt，44×44 点击区。隔离副本核心检查、17,222 条断言、PHPStan 通过。119 按旧摘要备份并增量核验 admin.css 和 Catalog_Sections.php 两文件。1366 和 390 像素实测仅顶部一组分页，4→5→4 正常；唯一关闭按钮可点击，Enter 重开、Esc 关闭、焦点返回正常。临时管理员已清理。未做生产、CI 或人工验收。
