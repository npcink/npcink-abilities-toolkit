# 编辑器分类与 ALT 审阅去重｜实施前归档 2026-12-24

基线 Toolbox 7470d173、Toolkit 801bae7。范围为两仓只读 PHP 回调、编辑器消费者、ALT 服务与对应测试。非发布，不改 REST 注册、授权、模型、媒体写入、知识库、站点设置或持久数据。跨仓顺序 Toolkit 在先，Toolbox 在后；不因本地试验调整发版矩阵。

- Toolbox `Rest_Editor_Content_Support::editor_taxonomy_term_candidates` 先经 `Rest_Editor_Summary_Terms` 调 suggest-post-taxonomy-terms，再调 build-taxonomy-tag-review-set；后者在 Toolkit `Taxonomy_Read_Methods` 内重新排名。`77222810` 接入第二个入口，旧版兼容由 `Rest_Editor_Taxonomy_Shaping` 另组清单。替代：审阅回调仅由本地 PHP 调用显式请求带回同次 taxonomy_terms；普通单参数能力输出不变，Toolbox 拆出候选，不嵌套重复返回，不接受客户端提交的排行。
- Toolbox `Provider_Hosted_AI_Service` → `Provider_Media_Alt_Caption_Service` 视觉证据 → Toolkit build-media-alt-caption-review-set。注册缺失、错误与错误格式均返回 null 后走本地重建；cross-repo-boundary-matrix 原定兼容首个发布窗口，tests/run.php 仍强制存在。替代：未注册先阻止识别；错误或不合约时返回不可用，不重建。保留 d627e2d1 视觉限定、异步等待与人工确认，站点级分类样本不是编辑器候选。
- 均为同步组装，无独立队列或迁移；不重放、撤销或清理在途识别。检查真实回调、单次排名、缺能力/错误、限额、视觉证据缺失和无写入；上线前另验在途回执与站点版本。旧 Toolkit 不满足时停止而非自动改投。回退先撤 Toolbox 再撤 Toolkit；仅真实不可升级消费者或可复现回归重开，不保留双实现。

## 本地实现回执（非站点验收）

两仓 `composer test:all` 通过。本机 PHP 加载实际 Toolkit 方法和 Toolbox 消费者、模拟 WordPress 与视觉服务：分类、标签各一次 get_terms，返回 2 项候选（选中 1、阻塞 1），不重复嵌套；仅排名跳过未消费的 count，保留分页清单总数。ALT 成功、拒绝、等待、部分、匹配指纹零新增请求及变更后重新识别通过。旧 PHP 回调缺候选拒绝，不切回本地。没有 119、CI、真实模型、实际计费或发布验收。

## 实施前归档：同一视觉候选只评一次

基线 Toolkit e0cba3b、Toolbox b10ab744。后台 ALT 的 Provider_Media_Alt_Caption_Service::build_visual_media_alt_caption_review_set 调 Toolkit build-media-alt-caption-review-set 后又对入选项执行 candidate_quality、上下文分类和评分。不是两次模型调用。原因是默认审核还允许文件名、标题等，后台只能采用本轮视觉证据。计划在原只读能力增加可选 visual_only 布尔输入，默认不变；Toolkit 仅用匹配的视觉证据产生并评估候选，Toolbox 在请求前确认支持、核实来源和回执，移除二次评分及专用方法。保留普通元数据审核、视觉请求去重、宿主展示统计、写入前拒绝规则、权限、人工复核与在途运行号。无数据迁移，不扩展 Cloud 或 Addon 依赖。

先验证默认行为、伪造字段、无证据、失败与未命中、匹配复用、异步、部分结果、旧版不发请求及无写入。先升级 Toolkit，再升级 Toolbox；回退先撤 Toolbox 实现再撤 Toolkit。仅真实消费者出现不兼容或来源判断错误时重审，不恢复本地候选生成。匿名单篇与批量交付仍按原决策隔离，不以共享读取为由增加插件安装依赖。

结构门禁补充：原 Media_Alt_Caption_Read_Methods.php 1229 行，候选新增分支后超出上限。入选行逐字段复制私有 candidate_quality 的全部返回项，阻塞行仅取子集。计划只将入选行直接合并同一私有结果，阻塞行继续限制字段；用已有清单与视觉用例核对结果，不放宽结构门禁。随实现一起回退。

### 本地验证｜Toolkit 8cb6ff4 + Toolbox 38acaac4

两仓 `composer test:all`、PHPStan、Toolbox 变更服务 PHPCS 通过，未放宽结构门禁。Toolbox 中运行 `NPCINK_TEST_TOOLKIT_ROOT=../visual-once-toolkit php tests/provider-services-behavior.php`（指向配套源码目录）：真实能力定义和 PHP 回调，模拟 WordPress 与识别服务。一张图 1 次识别请求、1 次审核，消费 Toolkit 90 分；独立桩 87 分原样保留。无二次候选评分、提案、执行或写入。元数据混入拒绝，权限不足、缺插件或未声明 visual_only 时 0 次识别；部分结果、已受理后审核失败保留运行号且不重投。查询失败、回执缺失或错配 0 上传/识别；确认未命中可首次识别，相同指纹复用 0 新请求，换图重新识别。普通审核仍接受元数据。Toolbox 已无候选构造评分、上下文分类与视觉证据二次合并方法；仍按最终选中项汇总，Provider_Workflow_Plans_Service 仍复核实际拟采用值。

仅本地离线证据；未测真实 WordPress、费用、部署、CI 或人工验收。

### 视觉状态 F1｜修复前归档

02581ae 的 visual_only 在清洗后才读状态，超过 100 字段的 processing 或显式 null 会按缺字段处理，错误入选。改在原始证据索引时判断；仅真正缺省的旧证据、ready、completed 可进入此模式，拒绝无效状态且保留最后一条同 ID 的语义。普通审核、费用、写入不变。测晚到字段、显式 null、正常和缺省状态；若来源合同改变再重审。回退先停用配套消费端，不单独恢复错误判断。

F1 本地验证：旧回调反例失败，新回调通过 100 字段之后的 null、processing、ready、completed 与同 ID 覆盖用例；原缺省及配套 Toolbox 回调通过。未做付费验证。
