# 开发与自动化操作约定

## 范围与资料归属

- `origin` 为 `jiemo9527/ttrss`，`upstream` 为 `HenryQW/Awesome-TTRSS`；保留上游历史和许可证。
- 本项目维护 TT-RSS 容器、bridge、刷新与端口补丁、主题及安全更新，不是 Telegram 转 RSS 的 `t2rss`。
- 开始前阅读 `README.md`、`MAINTENANCE.md`，检查 Git 工作区与差异；不覆盖他人改动，只按明确路径暂存本次修改。
- 仓库只保存通用流程。生产主机、实际部署路径、当前镜像及备份位置放在本机运维技能中，不写进公开文档。
- 密钥、`bridge.key`、真实 `.env`、生产 Compose、数据库和运行内容不得提交或输出到日志。

## 修改边界

- 注释与新增维护文档使用中文；shell、PHP、YAML 和源码补丁保持 LF。
- 配置优化不等于增加运维功能。保留清晰的数据库、插件和刷新参数；健康检查、停止宽限、健康依赖等新增行为需先明确范围，不以“精简”为名自动加入。
- 不在运行容器里升级软件包或使用 `docker commit`。运行时变更走源码 → CI → GHCR 镜像 → 经授权的生产部署，不能只改线上。
- TT-RSS 源码修改放在 `patches/*.patch`，构建时应用；失败即停止，不改为启动时注入。对应回归检查放在 `tests/patches-test.php`。
- 保留 HTTP / HTTPS、自定义端口及 1/3/5/10 分钟能力；放宽公网端口时不得放开回环或链路本地地址。内网仍按 `ALLOW_PORTS` 限制。
- PHP 版本以 Dockerfile 的 `PHP_SUFFIX`、`PHP_PACKAGE_VERSION` 为准；调整时同步 s6 的 FPM 默认分支、扩展包、`tests/maintenance-smoke.sh` 和文档。核对 CLI / FPM / OPcache，不能把构建成功当作版本验证。
- nginx 安全基线集中在 `scripts/check-nginx-version.sh`；构建和冒烟测试都要通过。
- Enterprise 主题只新增可选项，不覆盖默认主题或修改用户选择。保持浅色、深色、自动模式与原主题切回路径；修改前读 `themes/enterprise/README.md`。

## 验证与测试隔离

- 运行 `python tests/sync-upstream-test.py`，检查 PHP 与 shell 语法，并用候选镜像执行 `tests/maintenance-smoke.sh`。新行为需有回归检查，上游结构不兼容时明确失败。
- CI 负责镜像构建、维护冒烟、订阅抓取 e2e、双架构发布及发布后冒烟；检查实际提交的结果，不能沿用旧版本的绿色状态。
- **禁止在生产 Docker 主机运行 `tests/e2e.sh`、`tests/e2e.local.sh` 或未经检查的 `npm run docker:*`。** 当前脚本使用固定容器名 `ttrss` 等，并会删除同名容器；只允许在 GitHub runner 或独立的一次性 Docker 环境运行。
- 手工隔离测试使用独有的容器、网络和端口，不连接生产数据库、不共享生产可写数据目录。需要真实数据验证时，只连接已恢复的隔离数据库副本。
- 测试结束删除明确的测试容器及其匿名卷；`docker rm -v` 前确认没有挂载生产卷。禁止全局 `docker system prune --volumes` / `docker volume prune`；按资源确认归属、引用和用途再清理。

## 上游、发布与部署

- 上游按需在本地运行 `scripts/sync-upstream.py` 手动检查，使用 `--apply` 导入变更，再推到新分支开 PR；通过 CI 并经人工确认后合并。已移除自动同步 workflow，不再定时同步或自动开同步 PR；冲突、补丁失败或历史改写需停止并报告。
- `main` 受分支保护（必需 `test` / `e2e` 检查、禁止强推与删除、管理员同样受限），所有变更走 PR；只有 `main` 上的提交发布镜像。
- 本仓库自有 README、Compose 与活动 workflows 不应被上游同步覆盖。插件、第三方主题与 Actions 必须固定到完整提交 SHA（`tests/pinning-test.sh` 检查）；Alpine 包与基础镜像仍随重建更新，不宣称完全可复现。
- 提交、推送、合并和生产部署各自遵守用户授权范围。**CI 发布不自动部署生产**，公开仓库也不代表 GHCR 已公开，需匿名拉取验证。
- 生产切换前检查真实镜像、入口、挂载及数据库版本，备份并在隔离副本验证；只重建需要变更的服务，失败可回滚。不要顺带升级 PostgreSQL 主版本或拉取无关服务的新镜像。
- 验证实际 PHP CLI / FPM、nginx、网页、主题文件、刷新进程和 bridge；核对数据库、订阅及用户主题选择。不得泄露凭据，也不留下临时诊断页面。
- 清理前验证保留备份可读取，并保留最近可回滚备份和匹配镜像；不得把订阅缓存、密钥、数据库或归属不明的卷当垃圾。

## Bridge 安全边界

- 保持恒定时间密钥比较、缺失密钥拒绝和错误信息不泄露上游内容。
- 兼容旧查询参数鉴权，优先推荐 `X-Bridge-Key` 请求头。
- FlareSolverr 仍需网络与 SSRF 隔离；鉴权不代表允许任意用户访问内网。
