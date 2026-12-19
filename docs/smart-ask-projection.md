# Smart Ask 只读投影（开发试点，2026-12-15）

`includes/Packages/Read_Definitions/Smart_Ask_Projection.php` 是现有能力的出站约束，不注册新能力、授予权限、调用模型或维护跨请求状态。调用方须从真实 WordPress 注册表枚举，依次检查只读风险、`policy()`、`prepare()`、原始输入 schema、权限、执行和原始输出 schema，最后调用 `project()`。未知能力没有投影；不要把原始行、异常消息或工具参数直接拼进提示词。站点标题、分类等动态文字仍须由宿主做敏感内容检查。

两个原有 v1 输入新增可选布尔字段，缺省均为 `false`，原调用方不改变：

- `list-posts.public_titles_only=true`：强制 publish、无密码、仅搜索标题、不置顶、日期两端包含（站点时区），只组装 id、标题、状态、类型及日期。宿主只允许 post/page；已发布总量用 `count-posts`，与无密码公开列表分开。WordPress 对超出范围的分页可能不计算 `found_posts`；此时不报告总数为 0。
- `list-taxonomy-terms.by_count_desc=true`：在分页前按关联数降序排列，计数失败返回错误。分类与标签计数可能重叠，不得求和推断全站文章总量。

`prepare()` 不接收任意 id、原始筛选表达式、日志、SQL、写参数或凭据。只接受当前投影实例给出的对象引用；文章关联读取时重新检查 publish、类型、密码、公开可见性以及 read/edit_post。当前窗口最多 10 条/页、100 页内，公开类型名最多 20 个。缺失字段与零分开。`wp-ops-diagnostics-detail` 复用 `Smart_Ask_Read_Metadata` 的分区字段；不开放插件明细、日志或计划任务参数。媒体和评论只给统计；发布检查和 SEO 只给白名单状态。投影不是对任意第三方插件输出的脱敏承诺。

验证：`php tests/smart-ask.php`、`composer test:all`、`composer analyse:phpstan`、`composer check:boundary`。撤回时先关闭 Toolbox 中 `NPCINK_TOOLBOX_SMART_ASK_EVIDENCE_PILOT`。无需数据库迁移，也不应在 Toolkit 设置模型或交互开关。

## 第二阶段：字段与统计

`fields` 是 CSV 标量，明确选择字段后只投影该子集及必要的范围、引用和覆盖元数据。字段必须属于该分区或检查，重复、空项、越界一律失败；不透传到原能力。`list-posts` 默认仅标题，按需附上发布时间、修改时间、直接分类名、WordPress 保存的评论数。评论字段和指标额外要求 `moderate_comments`。这些计数不是历史评论流水。单项环境、检查、评论数、图片引用等亦可独立补查。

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

- 只在此模式用随机的本次引用关联 `get-post`。按需选择 `body`（默认）、`text_chars`、`manual_excerpt`、`comments_open`、`tags` 或 `link`。重新验证可见性和能力结果 id、类型、状态；正文还须与当前值一致。`manual_excerpt` 用 `post_excerpt`，不使用能力的自动截断 `excerpt`。`comments_open` 是 WordPress 当前判断，不保证特定访客能提交。`public_link()` 只供宿主在本地展示。
- 静态正文整理空白并保留换行，允许有限的段落、标题、列表及图片等标记，丢弃 HTML 注释、图片属性和地址。除下述独立区块省略外，遇到不认识的块、短代码、隐藏或复杂标签、超过 120,000 字节的源字段、缺少多字节支持、整字段安全检查失败均不提供文本。手填摘要上限 600 字符。`text_chars` 不是字数或阅读时长。不再固定每 1,200 字分段。默认取完整正文；只有宿主出站预算不足才在 UTF-8 边界裁切。`body_offset` 和 `body_bytes` 为规范化静态文本的字节位置和全文长度，`truncated=true` 表示结果不是全文（即使已经是最后的后缀）。仅当宿主还能续读时，用同一引用的实际 `next_offset` 作为 `offset`；不可猜值、跨对象或跨请求续读。宿主核验实际发出的偏移；同一投影实例按引用记录起始正文的规范化文本摘要，后续非零偏移缺少起始快照或内容变化时不返回正文。摘要不出站、不持久化。
- `list-posts.body_contains` 复用公开窗口，不直接对原始 HTML 做 SQL 搜索。按原排序、日期、分类等先取最多 500 个候选，再在本地检查至多 4,000,000 源字节，按同一静态文本规则不分大小写匹配字面串，再分页。`scan_truncated` 表示候选是否全部检查，`truncated` 独立表示本页是否未列全已知命中（包括超过末页的空页；零命中则为 false）。`checked/matches/scan_truncated` 不等于 `total`，无分组，不能由样本零匹配推断全站零匹配。`search` 仍只筛选标题。宿主缓存键须区分正文条件、页号、页长及正文续读位置。
- `list-comments` 在此模式可选 `hold`（待审）或默认 `approve`（已批准），仍需评论审核权限，只给合计。`list-media` 在此模式缺 ALT 缺省限定图片，显式非图片拒绝；`false` 是不筛选，并非相反条件。**共用 v1 纠错**：`has_empty_caption=true` 按附件 `post_excerpt` 去除两端普通空格后是否为空判断，不再误用 `_wp_attachment_metadata`。共享 raw 分页与 Smart Ask 专用授权窗是两套计数语义；见 [媒体能力合同](media-ability-contract-evolution-standard-v1.md#media-list-empty-caption-v1)。

### 独立区块的部分正文 · 2026-12-19

`aria-label` 只作为属性忽略，不将值当正文；`aria-hidden` 不是标签说明。仅 `get-post` 详情在常规结构解析失败时尝试部分正文。要求 Core 区块解析与序列化往返一致、HTML 顶层边界独立，无跨块包装、非空经典正文及被禁止的隐藏或执行标记。整块省略无法投影的顶层子树（包括不支持的排版、动态绑定）、回退路径的代码块，以及独立 `core/shortcode` 内可由 Core 正则确认的单个自闭合或成对短代码。绝不执行处理器，不读取被省略的子树内容。跨块、嵌套或不明确的短代码不据此放行。

保留部分重新通过完整结构、文本及宿主出站检查，空白不算正文。标记 `truncated=true`，不提供 `text_chars`，没有 `next_offset` 就不能续读；缺口可能在任意位置。手填摘要和正文搜索不用本回退，搜索保留 `scan_truncated`。见 [WordPress 真实能力测试](../tests/smoke-wp-smart-ask.php)。

### 同文不同排版对照 · 2026-12-15

有 HTML 的字段只通过 Core `WP_HTML_Tag_Processor` 的文本节点读取。允许常见段落、带锚点标题、对齐、链接、引用、列表、图注、表格、列和组等有限静态标记，行内链接不打断检索词，表格单元格分隔。简单表格以等宽行列保留表头和空格位；保留标题层级，以及数字列表的 `start` / 项目 `value`。常见列表和单元格的 `br` / `p` 用单元内换行标记表示；四层以内的常见嵌套列表以 `↳` 标示深度。合并单元格、列不齐、逆序或字母编号、超深嵌套、子列表后交错正文等不能可靠表达的布局不提供正文；不会压成仍被误认为完整的文字。链接目标、属性、注释等不是正文。数字脚注（未注册为短代码）作为文字保留；简单静态 HTTP(S) 明文网址删除目标，在正文留下 `(URL omitted)`，不访问地址。含查询、凭据式路径、本地地址等可疑形式保守拒绝整字段。`text_chars` 计脱密后、空白归一化的可读正文字符，不含投影加的标记或网址占位；`body_contains` 搜同一份可读文本，不命中占位。正文游标则仍按完整投影的 UTF-8 字节（包括结构标记）推进。空正文可核实为 `body=''`；拒绝授权不会给正文或局部字段；无法投影但仍可读的对象用 `unavailable_fields` 表明缺项，不等于查无资料。无法安全隔离的不支持结构、缺少解析器、不完整 token 或整字段安全检查失败，不提供该字段，不改用渲染、摘要或原始 HTML。识别静态标记不等于能推断主题、会员插件和浏览器实际呈现。超出规范化正文的偏移或落在 UTF-8 字符内部只将 `body` 记入 `unavailable_fields`，保留同一请求的独立字段。正文内容改变时不从旧快照拼接。

`tests/smart-ask.php` 检查无 Core 时安全拒绝，可预加载 Core HTML API 再检查安全及受限排版矩阵。已有 WordPress smoke 的 `tests/smoke-wp-smart-ask.php` 使用一次性页面和真实 `get-post` 交叉验证正文、手填摘要、来源与搜索。独立 Eval Lab 使用同种子基础/区块排版计划复核端到端链路。

### 受控媒体与评论窗口 · 2026-12-15（仅隔离开发候选）

在上面的公开文本模式之外，宿主可显式采用 `policy($name, true, true)` 与 `with_queries($guard)`。仅扩展 `list-media`、`list-comments`；省略模型参数 `mode` 仍走原统计。原 v1 能力增加内部布尔 `evidence_window`（默认 false），真值路径收受控本地 `evidence_query`，返回额外 `evidence_rows` 和 `evidence_population`（含本地 ID、完整范围摘要，绝不能直接出站）。Toolkit 不依赖宿主常量；直接调用窗口也要求 local/development、管理权限、上传或审核权限及逐对象读写资格。关掉宿主的 `NPCINK_TOOLBOX_SMART_ASK_QUERY_PILOT` 即撤回智能提问的窗口入口，无迁移。

- 未挂载或归属无密码公开文章/页面的可编辑无密码图片：`count/list` 可按站点日期 `from/to` 含边界、image 或 PNG/JPEG/WebP、缺 ALT/附件说明筛选。`detail` 只收本轮图片引用。列表给编号、引用、缺项标志；详情可给日期、标准化类型和公开归属，不给文件名或 URL。
- `hold/approve` 按无密码公开文章/页面分组 `group` 或计数 `count`。仅数据库按状态和父对象分组计数，不读评论正文、邮箱、作者；验证整个命中范围的对象权限后才采用聚合；`total` 计评论，`matched_rows` 计非空分组。分组引用仅可在同轮查该对象的状态计数，不能用于 `get-post`。引用不等同于授权；仅 `location()` 在再次验证后给宿主本地标题与编辑地址。
- 数据库先筛公开结构、日期、类型、ALT/说明或按父对象聚合，按上传日/评论数和同向 ID 稳定排序。一次取有界轻量键，按 128 对象核验读写权限，再截取精确分页；在授权前先取页会把拒绝访问的对象误计入总数。最多 16,000 个**过滤命中对象键**，而不是原始评论条数；查已定位对象使用精确 ID。MySQL/MariaDB 语句各设 1.5 秒上限，应用对象核验设 3 秒、额外 48 MiB 软上限（不能中断可插拔权限检查或一次正在读取的大记录）；不删除外部持久缓存。任一权限、数据库、预算或跨页快照一致性失败均不可核实。无法确定第三方会员/评论过滤规则时，不据此推断访客可见性。
- `page` 1–500、`per_page` 1–20 默认 5；同一范围/排序的后续页重新核验快照摘要。`has_more` 表示该页可以继续，`truncated` 表示结果未列全；末页受页号上限且还有数据时 `page_limit_reached=true`、`has_more=false`。编号不跨请求。

`tests/smart-ask.php` 覆盖权限、旧模式、交叉引用拒绝与固定纠正提示。两套合成 WordPress 站和超限站通过；真实 Flash 的评论问题未完成，后续修正只经过模拟验证。
