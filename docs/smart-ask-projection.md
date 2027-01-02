# Smart Ask 只读投影（开发试点，2026-12-15）

`includes/Packages/Read_Definitions/Smart_Ask_Projection.php` 是现有能力的出站约束，不注册新能力、授予权限、调用模型或维护跨请求状态。调用方须从真实 WordPress 注册表枚举，依次检查只读风险、`policy()`、`prepare()`、原始输入 schema、权限、执行和原始输出 schema，最后调用 `project()`。未知能力没有投影；不要把原始行、异常消息或工具参数直接拼进提示词。站点标题、分类等动态文字仍须由宿主做敏感内容检查。

两个原有 v1 输入新增可选布尔字段，缺省均为 `false`，原调用方不改变：

- `list-posts.public_titles_only=true`：强制 publish、无密码、仅搜索标题、不置顶、日期两端包含（站点时区），只组装 id、标题、状态、类型及日期。宿主只允许 post/page；已发布总量用 `count-posts`，与无密码公开列表分开。WordPress 对超出范围的分页可能不计算 `found_posts`；此时不报告总数为 0。
- `list-taxonomy-terms.by_count_desc=true`：在分页前按关联数降序排列，计数失败返回错误。分类与标签计数可能重叠，不得求和推断全站文章总量。

`prepare()` 不接收任意 id、原始筛选表达式、日志、SQL、写参数或凭据。只接受当前投影实例给出的对象引用；文章关联读取时重新检查 publish、类型、密码、公开可见性以及 read/edit_post。当前窗口最多 10 条/页、100 页内，公开类型名最多 20 个。缺失字段与零分开。`wp-ops-diagnostics-detail` 复用 `Smart_Ask_Read_Metadata` 的分区字段；不开放插件明细、日志或计划任务参数。媒体和评论只给统计；发布检查和 SEO 只给白名单状态。投影不是对任意第三方插件输出的脱敏承诺。

验证：`php tests/smart-ask.php`、`composer test:all`、`composer analyse:phpstan`、`composer check:boundary`。撤回时先关闭 Toolbox 中 `NPCINK_TOOLBOX_SMART_ASK_EVIDENCE_PILOT`。无需数据库迁移，也不应在 Toolkit 设置模型或交互开关。

## 第二阶段：字段与统计

`fields` 是 CSV 标量，明确选择字段后只投影该子集及必要的范围、引用和覆盖元数据。字段必须属于该分区或检查，重复、空项、越界一律失败；不透传到原能力。`list-posts` 默认仅标题，按需附上发布时间、修改时间、直接分类名、WordPress 保存的评论数。评论字段和指标额外要求 `moderate_comments`。这些计数不是历史评论流水。单项环境、检查、评论数、图片引用等亦可独立补查。

按近期主题取证时，先按发布日期列文章及直接分类，页面单独列。需要核对某分类或标签时，以本次 `list-taxonomy-terms` 的引用加日期筛选文章，不用目录关联数代替近期篇数。[WordPress 分类筛选默认含后代](https://developer.wordpress.org/reference/classes/wp_tax_query/__construct/)，与直接分类分组不同。公开列表无法应用指定词项的分类体系时返回错误，不执行无条件查询。单篇分类读取失败时保留其他已核实字段和引用，该行省略 `categories`，顶层 `unavailable_fields` 提醒覆盖不全；`categories: []` 才表示确认无分类。正文筛选同样保留缺失标记，分类聚合遇到未知成员关系不报排名。

本机回归 `tests/smart-ask.php` 用两篇样本验证直接分类计数 2 和 1、目录关联数 90、引用按需取标签/正文/链接标记；`tests/audit-regressions.php` 验证分类和标签各一次列表查询，失效分类体系零次。均使用替身，不证明实库筛选、模型选工具或正式站可用性。

`list-posts` 共享 v1 保留 `public_titles_only` 窄列表：只搜标题、发布且无密码，常规分页最多 50 条。它不接受 `public_statistics_window=true`。合规分组和正文扫描由 `prepare()` 返回宿主专用的本地读取决定，不写进模型参数或共享 ability 输入；`read_post_window()` 仅在 local/development、`manage_options` 和已注册列表能力权限通过时取公开 post/page 首窗，最多 500 条，不能拼页。`project()` 再检查对象权限与覆盖，只输出受限投影。纯 `group_by=all` + `count` 从普通列表只取一条读取 `found_posts`，不是逐对象授权总数。

- `group_by`: `all/year/month/day/category/post_type`，按站点发布日期或直接分类分组。类型比较分别查 post 和 page。分类成员关系可重叠，不能相加当全站数。只列非空分组，不填补零值。禁止混入分页、排序、行字段。
- `metric`: `count` 或 `sum_comments/avg_comments/min_comments/max_comments`。平均数保留 4 位小数，未取到评论计数时不视作零。最多 30 组。`total` 是查询匹配总数，`included` 是实际纳入的对象数，窗口、可见性或组数不完整时 `truncated=true`。筛选总数与统计样本不可混淆。

`meaning()` 区分来源、覆盖和可推断范围。发布清单和 SEO/GEO 读取都使用逐项 `checks`，不用 `missing` 是否为空推断已设置。`present/assigned/metadata_present` 是对应字段观察；严重度另列。非阻塞警告同样可能表示字段不存在；分类接口不可用、未提供的检查和互相冲突的结果不作为肯定或否定证据。正文长度阈值、关键词出现等只表达实际谓词，不能代替质量评价。只取当前 SEO 映射键，结果不证明前台页面的最终输出。测试覆盖正反状态、未知、冲突和最小投影。

### 正文检查的证据边界（补测后修订）

正文长度不是存在性检查。两种检查只出站 `check=plain_text_minimum_length`、`minimum`、`unit`、`passed`，以及适用的清单严重度。发布前检查对去标签正文使用含边界的 120 下限，SEO 深度检查使用 320 下限。与检查器 `strlen_value()` 一致：存在 `mb_strlen` 时按 UTF-8 字符，否则按字节。未达到阈值不表示没有正文，也不直接证明内容质量。无论先后顺序，同一检查的重复结果（含“无法读取”加“通过”）均不采信。对外 WordPress 能力签名和既有检查逻辑不变。

`php tests/smart-ask.php` 与 `php -d disable_functions=mb_strlen tests/smart-ask.php` 在两种运行条件下调用实际检查回调，比对带标记、多字节正文在临界值两侧和恰达阈值时的投影；不发送正文和实际内容。这些程序测试不代替 Flash 回答质量验收。

### 参数和观测含义 · 2026-12-15

`prepare()` 增加可选的按引用字符串 `$issue`，每次调用先清空。原两参数调用、能力注册与权限不变。参数无效依旧返回 `null`，只提供固定的约束说明，不回显被拒键名、值、对象信息或异常。调用方可据此请求参数纠正，不能删去用户限制偷偷重查。临时引用仍只在当前投影实例内有效。

`meaning()` 只对实际提供的字段补充语义：计划时间已到不证明触发或完成，禁用自动触发设置不等于调度器活动，分类分组可重叠，评论统计使用含零的已存计数而非事件流。`0`、`false` 与未提供分别处理。不扩大站点字段出站范围。

### 同一统计窗口中的多指标 · 2026-12-15

`list_posts.metric` 支持一个指标或多个逗号分隔的既有指标（`count,sum_comments,avg_comments,min_comments,max_comments`）。先验证整组；空项、重复、未知值和缺失 `group_by` 均拒绝，不移除失败条件重查。任何评论指标要求 `moderate_comments`，准备和投影时复查。`group_by=all` 只取总量时仍走单条窗口。多个指标只对同一组可见对象扫描一次，分组内 `n` 是实际分母，总量和窗口覆盖分开；无分组不产生虚假零均值。仅返回选择的指标，不把指标参数传入原始能力，不扩大可读字段或改变原有 WordPress 能力 schema。

## 可选静态公开文本合同（隔离开发候选）

默认构造和 `policy($name)` 仍不允许 `get-post` 或正文检索。仅授权出站的宿主同时选择 `policy($name, true)` 和 `with_public_text($whole_field_guard)`。先以 `effective_scope()` 展开收窄范围的缺省值，再比较类型；`prepare()` 独立执行同一规则。宿主仍须逐次验证后台权限、注册、能力输入、能力权限和原始输出。这里不接受任意 ID 或 URL，不执行短代码、区块渲染、`the_content` 或索引。公开状态无法验证第三方会员插件的前台显示规则，禁止据此直接接通真实站点。

- 只在此模式用随机的本次引用关联 `get-post`。按需选择 `body`（默认）、`text_chars`、`manual_excerpt`、`comments_open`、`tags` 或 `link`。重新验证可见性和能力结果 id、类型、状态。`manual_excerpt` 用 `post_excerpt`，不使用能力的自动截断 `excerpt`。`comments_open` 是 WordPress 当前判断，不保证特定访客能提交。`public_link()` 只供宿主在本地展示。
- `body`、`text_chars` 优先从同站 Core `wp/v2/posts/{id}` 或 `pages/{id}` 匿名 GET 的 `context=view`、`content.rendered` 获取。不传用户凭据、不跟随跳转；只接受 200、同一 ID、明确未受保护的正文。5 秒、1 MiB 是请求预算，不是字数截断。去 HTML、整理空白，保留公开文本及 HTTP(S) 链接目标，不访问链接。仅此来源的正文不再经通用敏感词检查。请求失败时只标记相关字段不可用。传输按 UTF-8 字节分段，按返回的 `next_offset` 续读并复核正文摘要。
- `list-posts.body_contains` 复用公开窗口，不直接对原始 HTML 做 SQL 搜索。按原排序、日期、分类等先取最多 500 个候选，再在本地检查至多 4,000,000 源字节，按同一静态文本规则不分大小写匹配字面串，再分页。`scan_truncated` 表示候选是否全部检查，`truncated` 独立表示本页是否未列全已知命中（包括超过末页的空页；零命中则为 false）。`checked/matches/scan_truncated` 不等于 `total`，无分组，不能由样本零匹配推断全站零匹配。`search` 仍只筛选标题。宿主缓存键须区分正文条件、页号、页长及正文续读位置。
- `list-comments` 在此模式可选 `hold`（待审）或默认 `approve`（已批准），仍需评论审核权限，只给合计。`list-media` 在此模式缺 ALT 缺省限定图片，显式非图片拒绝；`false` 是不筛选，并非相反条件。**共用 v1 纠错**：`has_empty_caption=true` 按附件 `post_excerpt` 去除两端普通空格后是否为空判断，不再误用 `_wp_attachment_metadata`。共享 raw 分页与 Smart Ask 专用授权窗是两套计数语义；见 [媒体能力合同](media-ability-contract-evolution-standard-v1.md#media-list-empty-caption-v1)。

### 移除记录 · 2026-12-19

详情不再解析原始区块、猜测主题短代码、隔离子树或回退原文。匿名访问决定公开范围，不保证与前端 CSS 排版相同；遗留内容由站长管理。不要在后台重跑 `the_content`。回退点 `6b48b25`。静态投影只留给手填摘要和批量检索，不对候选逐篇发 HTTP。官方 AI 工作区不变。

### 受控媒体与评论窗口 · 2026-12-15（仅隔离开发候选）

在上面的公开文本模式之外，宿主可显式采用 `policy($name, true, true)` 与 `with_queries($guard)`。仅扩展 `list-media`、`list-comments`；省略模型参数 `mode` 仍走原统计。原 v1 能力增加内部布尔 `evidence_window`（默认 false），真值路径收受控本地 `evidence_query`，返回额外 `evidence_rows` 和 `evidence_population`（含本地 ID、完整范围摘要，绝不能直接出站）。Toolkit 不依赖宿主常量；直接调用窗口也要求 local/development、管理权限、上传或审核权限及逐对象读写资格。关掉宿主的 `NPCINK_TOOLBOX_SMART_ASK_QUERY_PILOT` 即撤回智能提问的窗口入口，无迁移。

- 未挂载或归属无密码公开文章/页面的可编辑无密码图片：`count/list` 可按站点日期 `from/to` 含边界、image 或 PNG/JPEG/WebP、缺 ALT/附件说明筛选。`detail` 只收本轮图片引用。列表给编号、引用、缺项标志；详情可给日期、标准化类型和公开归属，不给文件名或 URL。
- `hold/approve` 按无密码公开文章/页面分组 `group` 或计数 `count`。仅数据库按状态和父对象分组计数，不读评论正文、邮箱、作者；验证整个命中范围的对象权限后才采用聚合；`total` 计评论，`matched_rows` 计非空分组。分组引用仅可在同轮查该对象的状态计数，不能用于 `get-post`。引用不等同于授权；仅 `location()` 在再次验证后给宿主本地标题与编辑地址。
- 数据库先筛公开结构、日期、类型、ALT/说明或按父对象聚合，按上传日/评论数和同向 ID 稳定排序。一次取有界轻量键，按 128 对象核验读写权限，再截取精确分页；在授权前先取页会把拒绝访问的对象误计入总数。最多 16,000 个**过滤命中对象键**，而不是原始评论条数；查已定位对象使用精确 ID。MySQL/MariaDB 语句各设 1.5 秒上限，应用对象核验设 3 秒、额外 48 MiB 软上限（不能中断可插拔权限检查或一次正在读取的大记录）；不删除外部持久缓存。任一权限、数据库、预算或跨页快照一致性失败均不可核实。无法确定第三方会员/评论过滤规则时，不据此推断访客可见性。
- `page` 1–500、`per_page` 1–20 默认 5；同一范围/排序的后续页重新核验快照摘要。`has_more` 表示该页可以继续，`truncated` 表示结果未列全；末页受页号上限且还有数据时 `page_limit_reached=true`、`has_more=false`。编号不跨请求。

`tests/smart-ask.php` 覆盖权限、旧模式、交叉引用拒绝与固定纠正提示。两套合成 WordPress 站和超限站通过；真实 Flash 的评论问题未完成，后续修正只经过模拟验证。

### 匿名 REST 不可用时的单篇备用读取

仅限本地和开发试点。REST 返回 401、403、404、405 或 410 时，再匿名 GET 一次同站固定链接。通过请求随机标记和对象 ID，只接受主题主循环 `the_content` 实际输出的唯一正文。每个请求最多 5 秒和 1 MiB。登录页、分页、缺少或重复标记、重定向均不当正文。受保护、错 ID、空正文、网络错误、限流与服务器错误不重试。两条路径均声明 `anonymous_public_content`，不读数据库原文作为替代，不恢复历史解析器。回退点 `afb908e`。

### 与 Cloud Addon 共享读取器的取舍（2026-12-24）

对照 Toolkit `e5ec250` 与 Addon 单知识库候选 `45fbbe0`。两者复用 WordPress 匿名 REST；前台备用读取中，唯一标记、对象、主循环和单页判断相似，但不是两套持久正文。Toolkit `scripts/build-release-zip.sh` 只归档自身提交；Addon `scripts/build-release.php` 按本仓 `release-manifest.txt` 复制。两个包均只要求 PHP，没有共用源码分发入口。为合并这段判断而新增打包同步、第三个插件或运行时探测回退会增加维护工作。本次不合并代码，不增加缓存或索引。保留各自的请求标记，单篇续读不能复用批量采集的授权；Addon 的同站 HTTPS、批量上限和撤回处理也不随 Toolkit 开发环境开关变化。

本机 PHP 模拟 WP，直接调用 `mark_public_content` 与 `mark_guest_body`：单独加载分别 9 项，同时加载两种顺序分别 18 项。单个有效请求只标记一次；分页、循环外、非主查询、对象不符、登录、密码保护、草稿、错误令牌不标记。不是整站安装或真实 HTTP 验收。若已有共同打包入口，或实测同任务重复读取、标记规则漂移，先复验这些行为以及版本错配，再考虑共享无状态部分。不能仅凭索引有命中便替代当前公开、完整且有权读取的正文。

## 2026-12-29 本地回归：公开列表与批量正文

- 基线 `cde0d89`。用 WordPress 6.9 分支的 `WP_Query`、`wpdb::get_col()` 和替身数据库/缓存重放：首次 ID 查询失败，随后两次独立读取复用空页，三次均为 `total=0`，合计只执行一次模拟 SQL。候选仅为 `public_titles_only=true`（含本地窗口）禁用该查询结果缓存，避免失败先被持久化；查询计数增加且返回时数据库仍报错则返回通用 `npcink_abilities_toolkit_post_query_failed`（503），不附原始错误。修正后同序列为错误、正常空、正常空，各执行一次，无自动重试。代价是跨请求成功空页也要重新查询，普通列表及宿主单轮去重不变。未覆盖数据库替换层、第三方钩子改写错误状态及真实站点缓存。
- `tests/audit-regressions.php` 覆盖失败、无新查询的旧错误、真空、有结果及撤权。Toolbox 的取证入口按既有错误契约消费，不从 `WP_Error` 推断零命中。
- `tests/workspace-readonly-pilot.php` 另覆盖受限 Workspace 本轮已搜到的公开关于页与无关近文。每批各模拟一次匿名读取。旧实现读取后一篇时若前一篇转为私密，仍会交还前一篇；候选复用 `allows()` 在多对象正文返回前核验当前可见性和本轮绑定，失败不交还整批，不追加正文请求。只验证当前请求可观察到的变化，不承诺跨进程缓存实时失效，也不代表普通站点已开通、模型已自主选文或准确理解网站。

## 公开站点资料（2026-12-29，联合开发候选）

`cde0d89` 的 `npcink-abilities-toolkit/site-info` 已提供名称、说明和语言。Smart Ask 请求级投影可用 `set_public_profile()` 和 `policy()` 第四参数声明 `field=profile`；默认仍只允许语言和时区。原能力仍执行空参数查询；主机回调只接收首页、名称、说明和语言，复用 Addon 的出站检查并按许可补 WordPress 日期时间格式。只允许五个字符串字段，不扩展底层 MCP、工作流或 `core/get-site-info`。`php tests/smart-ask.php` 检查默认、授权、拒绝以及额外字段。联合验证与撤回见 Toolbox 的 AI 入口验收记录。

## Workspace 与 Smart Ask 的取证差异（2026-12-29，本机候选）

- `Workspace_Readonly` 已复用 `Smart_Ask_Projection` 参数、输入准备与结果投影。`list-terms` 改用同一目录说明：关联数可重叠，不是某时间段公开文章数。`list-posts` 明示标题搜索、发布日期范围、本轮引用只供 `check-post`。正文需要本轮公开搜索授权的 ID，列表引用不能换取正文。Addon 仍只传白名单字段。
- “近期各分类写了多少篇”：Smart Ask 可在日期窗口按直接分类分组。Workspace 的目录只有名称和全站关联数，检查只有是否分配分类，不能把二者拼成逐篇归属。这里缺的是关系事实，不是缺少另一套查询。未向 Workspace 开放成员关系、分组、词项引用或标签明细；需要时先确认对外范围，沿用既有投影，不从标题猜测。
- `cde0d89` 只有检查工具在源能力执行后复核。`tests/workspace-readonly-pilot.php` 先复现分类权限中途撤回仍返回目录；现三个工具均复核源对象、输入和当前投影。模拟分类权限、管理员权限、源权限中途撤销各执行一次源读取，不重试、不交还结果；选择器重新运行（含空候选）使旧引用失效。正常授权读取仍成功。无写入、付费或异步回执；未验实站或模型选工具。回退仅还原本轮 Workspace 适配增量，会恢复上述撤权缺口。

### 公开文章关联（2026-12-29，接续上述差异）

旧目录与有无检查不能证明近期专题归属。仅在独立授权的 development Workspace 内扩展现有两个工具，不再适用上文“未向 Workspace 开放”的结论；未授权路径不变。`list-posts.membership` 可选 `categories`、`tags` 或 `categories,tags`，仅为公开无密码文章返回直接归属。`list-terms` 的本轮随机引用可交给 `list-posts.term` 与日期组合；`group_by=category` 复用 Smart Ask 500 篇本地窗口和 30 组上限，分类可重叠且不含零项，截断不是完整排名。分组不与行选项混用，无法核实窗口成员时拒绝。既有搜索 ID 才能读正文。无新增注册工具、存储、索引或后台任务。

发现参数不授予执行权。宿主用 `npcink_workspace_post_relations_allowed` 分开判断声明与读取；`npcink_workspace_post_relations_verified` 按本轮、用户、站点、源能力、参数和结果核对，并重查公开性。选择器重置时清空请求级摘要与引用。`tests/workspace-readonly-pilot.php` 模拟一次目录、一次日期与分类筛选、一次本地分组，三次源读取，不读正文；验证同 ID 不同分类体系、未知与空、撤权、旧引用和结果变形。撤销宿主许可恢复原范围。实站查询与模型调用未验。

### Workspace 列表接续公开阅读（2026-12-29，本地候选）

更新上文“既有搜索 ID 才能读正文”：development 且单独开启公开读取时，`npcink_workspace_listed_post_ids` 可从已执行的列表回执按行解析 ID。复用同一 `listed_posts` 引用表；复核选择轮次、站点、用户、参数、完整结果、来源权限及公开性。分组不提供候选。列表本身不返回数字 ID 或正文，随机引用仍仅供检查；只有兼容 Addon 在获准使用两项原生公开工具时才经公开策略投影 ID 和链接。没有此组合仍可按原规则搜索。撤回关联授权不能重用原关联回执。`php tests/workspace-readonly-pilot.php` 覆盖分组拒绝、可见行、撤权、无额外查询及仅解析不授予正文读取。

### P2 公开结构标识（2026-12-29，本地候选）

`Smart_Ask_Projection::public_identifier_sources()` 返回本类已审查的来源名，不是注册表或授权。每个来源在 `PUBLIC_IDENTIFIERS` 一处声明说明、可选参数、必填范围、固定查询选项和结果标识列；入口仍取实际注册、风险、权限和外发许可的交集。`list-post-types` 和 `list-taxonomies` 共用 `policy → prepare → project`。只输出 `names` 和 `truncated`，不含标签、详情或对象绑定清单。分类体系只查 post/page，列出公开自定义类型不等于可查询其分类或文章。权限仍由各源能力检查。

`tests/smart-ask.php` 用替身 WP 注册数据和实际两个查询回调。四个范围各执行一次，分别将原始结果送入普通和 Workspace 投影模式作对照，不在实际入口间转交结果或授权。`total=0` 和空行才是确认空；缺总数、私有行、无效标识或范围错配不可用，缺行及超过 20 项标为截断。未注册新的 Workspace 工具，未改变 MCP 或云端合同。回退本次定义整理及对应测试即可，不涉及数据或回执迁移。

### P3：Workspace 复用公开标识列表（2026-12-29，本地候选）

接续上面的定义整理。`Workspace_Readonly` 从同一份 `PUBLIC_IDENTIFIERS` 生成一个 `npcink-workspace/public-identifiers` 工具，最多 20 个单字段布尔或枚举选项。选择只查本轮允许的映射，不能传任意能力名或额外参数。只接受本插件注册器持有的只读来源对象。原来源和 Smart Ask 继续使用，不另建查询、索引或持久回执。

仅 development、原试点开启、管理员且宿主过滤器 `npcink_workspace_identifiers_allowed` 明确返回 true 时可用。第二参数 false 表示声明，true 表示读取或验证出站，宿主须独立核准站点、连接和用途，并在读取时确认本轮已选用批准的模型。默认无授权。选择绑定用户和站点；执行前后、发送前复核来源和权限，新一轮清空回执。`tests/workspace-readonly-pilot.php` 覆盖跨站、跨用户、替换、撤权、越界、确认空和读取失败；范围不足看 `truncated` 或声明范围，不能推断全站不存在。回退先撤宿主授权，再撤包装及注册对象跟踪，不影响源能力。

## 公开文章短语检索：迁移前边界

基线 Toolkit `a66114f`、Toolbox `f980162b`。原 `Daily_Article_Access::search()` 既按入口核对授权，又查询 WordPress 和筛选公开片段。通用 `search-posts` 可按多状态分页，不能当成对外的公开片段。按 Toolbox 公开文章搜索迁移记录（`5f381832`），仅将本地连续短语查询、对象复核和请求内片段复用移至 Toolkit `Packages/Read_Definitions/Public_Article_Search.php`。复用 `Smart_Ask_Projection::public_match()`，不注册新 Ability、复制索引或授权。原工具名、WordPress 权限、外发范围、站点限额、编辑器和 Cloud 检索不变；入口传入实时授权检查，Toolkit 不保存许可、不管理配额。

先升级 Toolkit，再升级 Toolbox。缺查询实现时新消费者不执行本地或混合查询，不用付费查询替代。两仓需核对正常、空、失败、截断、撤权、旧版本和相同请求的调用次数；停用受影响入口后先回退消费者再回退提供方，不恢复已撤销授权。此阶段不代表已实现无 Toolbox 的官方 MCP 注册或授权管理。

### 最近文章审阅样本（迁移前）

Toolbox `b4fb9f86` 的 `Provider_Taxonomy_Tag_Service` 和 `Provider_Internal_Link_Review_Service` 各自查询最近发布的文章，未排除密码，可能在 `run_hosted_ai_site_helper` 中使用其标题或摘录。查询错误也可能按空样本继续。Toolkit `dc505e2` 的 `list-posts` 每页最多 50 条，不能等价替换一次最多 150 条的审阅窗口；500 条统计窗用途不同。计划由 Toolkit 在 PHP 内复用原可见性检查和一次原生查询，Toolbox 保留稀疏判定、预览、外发授权与回执。无新公开工具、不恢复隐藏入口。先升级 Toolkit；缺依赖、查错或撤权不交付。验证密码、权限、空集、失败及两种传输次数。发生范围漂移时停用相关审阅，先核实在途再回退消费者和提供方，不重投旧请求。

本地候选：`Public_Article_Search::recent_ids()` 查询一次 ID 窗口，复用 `Smart_Ask_Projection::visible_posts()` 逐篇复核，不返回正文、不新增 Ability 或默认 MCP 暴露。`tests/recent-article-ids.php` 验证越界、无权、异常、有效空集、密码、重复和正常样本。Toolbox 在传输前重新检查所选 ID。窗口查询次数不等于数据库总请求数，未实测冷缓存开销。

### 独立 MCP 读取迁移前记录

Toolkit `f3e374b` 提供本地查询，Toolbox `1019365f` 的 `Daily_Article_Access` 同时负责普通 MCP、Workspace 和配对试点，`Public_Article_Grants` 提供两个选择器和一个原子计数器。仅使用官方 MCP Adapter 也得安装工作流界面。用户批准将本地读取资源保护交给 Toolkit，商业配额、传输和审批不迁移。

计划保持 `npcink-toolbox/search-public-articles` 与显式 `mode=keyword`，在 Toolkit 现有设置页单独授权，默认关闭，不导入旧 MCP 账号。旧 Toolbox 运行时保留旧宿主；新版只保留 Workspace 账号与开发配对，旧 MCP 授权须先撤销。沿用原计数键 `npcink_toolbox_public_article_rate`（每站每分钟十次），移交卸载责任。旧版卸载脚本仍可能删除共享键，升级前停用相关调用并撤销旧 MCP 授权，避免混用卸载程序。验证独立、新旧组合、空集、失败、撤权、计数和卸载。异常先撤销并断开连接，核实在途后先回退 Toolbox 再回退 Toolkit；不恢复旧许可，不回退语义检索或重复请求。

### 独立 MCP 读取：本地候选（未发布）

普通站点由“AI 能力集”中的 `Article_Search_Access` 管理一个本站账号，`Article_Search_Mcp` 按需注册，默认目录不增加工具。仅 MCP Adapter 执行入口可提交一次匹配当前站点、账号和参数的请求，不开放直接 REST。工具描述可能被客户端发现，发现不授予执行权。每次执行前和交付前复核；本地查询使用同一 `Public_Article_Search`，无 Cloud 调用、商业计费、文章写入或异步回执。匿名片段仍依赖本站可用的公开响应，客户端模型可能收费。Workspace 继续由 Toolbox 授权。先撤销旧许可、升级 Toolkit 再升级 Toolbox，最后显式选人；旧 Toolbox 或配对试点在场时不接管。停用不是撤销；切换宿主前先关闭原授权并断开长连接。新版 Toolbox 卸载不清理 Toolkit 的授权和计数，卸载 Toolkit 清理这两项，不代替撤销 Workspace。

`tests/article-search-mcp.php` 在 WordPress 替身中启动插件，覆盖默认关闭、管理员表单、同名冲突、执行绑定、撤权、错误与空集。模拟十次预留后第十一次被拒，未再查文章。设置 `NPCINK_TEST_MCP_ROOT` 指向解压的官方 MCP Adapter 0.7.4，实载发现、权限和执行类通过，无 Toolbox、Governance Core 或 Addon。跨仓模拟同站 Workspace 一次与 MCP 六次用完剩余七次。两仓卸载脚本离线通过。未验证真实 WordPress 设置保存、并发数据库、外部客户端及生产，不据此放开试点。

### 119 独立预览验收（2026-12-31，未发布）

Toolkit `011f002`、WordPress 7.2、MySQL、官方 MCP Adapter 0.7.4。首次挂载官方插件目录不符合共存检查，未安装即回收；重新按模板只读挂载候选插件，官方依赖置于会话 WordPress 临时文件系统。未接常驻站、Cloud、治理插件或真实模型。以下结果取代上段对应的未验项。

- 初始仅启用 Toolkit 和 Adapter，未授权时未注册。PC 浏览器登录合成管理员，设置从关闭保存为指定账号。MCP TypeScript SDK 1.32.3 通过实际 WP-CLI stdio 发现并执行。同词四篇合成文章只返回公开无密码的 ID 4，不含私密、草稿或密码文章。省略模式和 hybrid 拒绝；不存在的词为空且 `partial=false`。数据库共计两次。后台关闭后原连接下一次返回 `Permission denied`。
- 加装 Toolbox `4dfd8263` 和官方 AI 1.6.0，分别保存账号。官方回合上下文内一次查询后，三个独立 MCP 客户端各发四次，九次成功、三次限流，数据库同分钟计数十。关闭 Workspace 后 MCP 可读。停用、执行 Toolbox 卸载钩子后仍可读；撤销 MCP 后重启 Toolbox 未恢复授权。Toolkit 卸载后两项键均不存在。只读挂载用 `--skip-delete`，未验证插件文件删除。
- **正文片段仍未验通**：同一公开 REST 内容由匿名浏览器读取为 200，WordPress 容器访问本站预览域名和端口则 cURL 7（入口只在客户端设备监听）。两入口均返回标题、链接、`partial=true`，没有 `match`。不是未命中，不得以登录态正文替代。仅在 WordPress 能直接匿名回访本站的隔离环境补验片段。不代表对话模型自主选工具或生产验收。临时入口、容器、项目网络与私有材料已回收。

**同日补验，取代上述片段待验结论。** 另建独立 119 WordPress 7.2，使用 `37bf1ee`，仅启用 Toolkit 和 MCP Adapter 0.7.4。在预览入口完成浏览器授权后，仅把合成站的 home 与 siteurl 同时切换至容器内自身 HTTP 原点。匿名 REST 返回 200，未修改 HTTP 防护、读取实现或响应。SDK 经 stdio 搜索仅正文包含的短语，四篇同词文章只返回无密码的公开文章（ID 5）及其正确 `match`，`partial=false`，未返回私密、密码或草稿文章。这证明可回访站点的正文读取，不代表外部客户端可以打开该容器内部链接。原预览域名不可回访时仍应按不完整处理。

**复审修正。** 只在传给 WordPress 搜索时补一层转义，片段、标题仍匹配原始短语。匿名回访后保留逐篇能力检查，并对拟交付的 1–5 个 ID 一次查库核对公开状态、密码、版本和标题，不依赖同请求的旧对象缓存。已变化的行不返回，标记不完整；核对失败返回 `keyword_unavailable`，不能当成零命中。无拟交付行不增加查询，不重复计次。离线回归覆盖数据库与对象缓存不一致、批量次数、查询失败和反斜杠。这是交付前的状态检查，不是跨请求事务锁。

### 公开文章与页面抽样：迁移前记录

基线 Toolkit `58adce8`、Toolbox `51f3626c`。Toolbox `Provider_Content_Collector_Service::collect_hosted_ai_site_snapshot` 的三次 `get_posts` 只要求 publish，合成密码文章原文进入了 `content_snapshot_suggestions` 模拟请求，不代表生产外发。`recent_ids` 只按文章日期取 post，不能代替按更新顺序读取 post/page。拟由 Toolkit 提供有界、无密码、逐项授权的更新窗口，复用 `Smart_Ask_Projection::public_article_text` 匿名读取，复用搜索的交付前查库，保留搜索仅 post、最多五项与部分结果语义。不得新增公开 Ability、继承外发权、索引、计费或自动补查。分组和外发决定留给 Toolbox。

验证：正常、密码、页面、空集、查询及匿名失败、撤权、缓存与数据库不一致、旧宿主和搜索回归。若不满足，停止抽样交付，先撤消费者再回退 Toolkit，禁止恢复原文外发。只有实际调用或失败证据才扩大范围。

本地实现以 `cfbfc25` 为归档点。`Public_Content_Sample` 每次任务持有站点、用户和最多 18 个版本，按修改时间取得 ID，匿名正文只投影摘要，不从登录态补齐。投递前 `verify()` 再验读写权限，和关键词搜索共用 `Public_Article_Search::unchanged_ids` 的一次数据库核对。样本任一项失效停止整次交付，搜索仍按行标记不完整。`tests/public-content-sample.php` 覆盖页面、密码、窗口异常、站点切换、匿名失败、旧对象和查询失败；跨仓合成样本同一项归三组只匿名读一次。未验真实供应商、生产和大样本回访耗时。

复审补验：连续 50,000 个汉字在空白分词环境下可穿透词数限制；清洗后再按 UTF-8 截取 320 / 540 字符。配对过滤器与 Addon 模拟接收端均未收到尾部标记。

### Public post inventory: decision before replacement

At `99d1faa` the anonymous sample reader is limited to 18 excerpts and keyword search to five posts. Neither supplies filtered publication-date IDs, up to 120 local structural checks or the 50 oldest modified posts/pages. Toolbox `3df54fc2` selected published but password-protected titles in two simulated QA requests. Plan: share local post eligibility, filtered inventory, status counts and final version checks here, without exposing a new ability, returning bodies to clients, changing search grants or issuing anonymous requests per item. The host retains selection, transport and authorization. Check empty vs failed reads, filters, limits, stale passwords and revoked access with both consumers. Roll back the consumer first with unsafe delivery stopped, then revert this reader only after checking remaining callers. Reopen only for a failing task or changed consumer contract.

Implemented after `d0331a3`: `Public_Post_Inventory` is an internal administrator-only local reader. It retains host filters, excludes password-protected posts/pages, returns candidate IDs in publication order, checks at most 120 selected posts or 50 by modification, and checks dates for up to six stratum endpoints used by Toolbox. `counts()` retains the five site status buckets. The host must call `verify()` for each delivery (database comparisons in groups of 18). Empty selections do not broaden the query. `tests/public-content-sample.php` and paired Toolbox REST fixtures cover access changes, stale records, query failure, empty selection and one mock dispatch per successful QA. No model, anonymous body fetch, write or background job. Full-site latency and live integration remain unverified.

Review follow-up: repeated observations must agree with the first version. The inventory tuple includes local publication date, compared by the existing fresh query; three-field search and anonymous sample tuples are unchanged. Malformed count containers and invalid supplied values are rejected rather than reported as zero. Covered by the same local inventory test, including date-only changes, overlapping reads and valid sparse zero counts.

### 2027-01-02｜托管阅读离线候选

基线 `0cb2374` 的 `public_article_text` 丢弃链接结构，`get-post` 又会追加原始地址。#19025 的节选被误判为全文，不能把这两条旧路径直接用于新的阅读契约。保留原调用方；在同一匿名读取后按需投影标题、代码和匿名链接/图片标记。复用 WordPress AI 转换器与 `limit_body`，不注册能力、不读取后台原文、不新增存储或发版。验证真实转换器、跨仓合成任务、截断、撤权和变更；回退先停新请求，不迁移或重发在途。

本地结果：`composer test:all`、PHPStan 和边界检查通过。Cloud `test_managed_agent_shared.py -k markdown` 以合成文章加载真实 WP HTML Processor 与 AI 转换器，标题、代码、匿名标记和末段证据可见；转换器可能折行，忽略换行后中文与表情完整。全文变更或转草稿均未提交续段。只证明本地投影与回放，不证明模型判断或站点兼容。

后续 `b3eb471` 的阅读改进：补齐表格单元格与行分隔；匿名 HTML 的可见文字也可能含网址，转换前省略明文 HTTP(S) 地址，不只移除属性。能力检查仅检测现有转换器及必要依赖。119 匿名公开 REST 样本 #19025 在本地转换得到两段、10 个有效非空 href 标记（仅表示属性存在，未访问）、2 个图片标记、3 处链接文字“详情”，无明文 HTTP(S)。这不是站上安装或模型验收。跨仓联合回放覆盖表格、网址和改文，保留旧读者；发布前须独立审查，当前仅本地提交。
