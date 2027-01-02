# TTRSS 维护版

基于 Awesome-TTRSS 的自维护容器，按需手动跟进上游 TT-RSS，集成密钥鉴权 bridge、快速刷新、非标准端口订阅和可切换的 Enterprise 主题。这不是上游官方镜像。

## 主要功能

- **上游更新**：按需在本地运行 `scripts/sync-upstream.py` 检查 Awesome-TTRSS / TT-RSS，使用 `--apply` 导入变更，再经 PR 测试与人工审查合并；不再自动同步或自动开同步 PR。
- **刷新间隔**：支持 1 / 3 / 5 / 10 分钟选项，修改在镜像构建时通过源码补丁完成，不在容器启动时注入。
- **订阅地址**：支持 HTTP / HTTPS；公网订阅源允许任意端口，内网源只允许 `ALLOW_PORTS` 中的端口，本机回环与链路本地地址始终拒绝。HTTPS 源优先协商 HTTP/2，不支持时自动回退 HTTP/1.1。
- **Bridge**：内置 `bridge.php`，通过挂载密钥鉴权，配合独立的 FlareSolverr 服务使用。
- **运行环境**：PHP **8.3.38**，nginx 构建安全基线为 **1.30.7+ 稳定版或 1.31.9+**。
- **多架构镜像**：发布到 GHCR，支持 `linux/amd64` / `linux/arm64`。
- **供应链固定**：插件、第三方主题与 GitHub Actions 均固定到具体提交；`main` 受分支保护，只能经通过检查的 PR 合入。

## 获取与部署

镜像：`ghcr.io/jiemo9527/ttrss:<sha7>`、`<sha7>-<日期>` 或 `latest`。

仓库中的 [docker-compose.yml](docker-compose.yml) 是通用示例，不是可直接覆盖既有部署的生产配置。首次使用需修改站点 URL、数据库密码和数据挂载，并按需选择示例中的可选服务。已有 PostgreSQL 数据不能通过修改镜像主版本直接升级。

生产建议固定镜像 digest，并保留数据库、缓存、图标及 bridge key 的原有挂载。**镜像发布不等于线上部署**；不要用新示例覆盖真实部署的 Compose 或 `.env`。

配置入口与安全边界：

- 一分钟刷新还需设置 `TTRSS_DAEMON_SLEEP_INTERVAL=60`；不会批量修改已有订阅的频率。
- 内网自定义端口通过 `ALLOW_PORTS` 配置；公网自定义端口无需逐个放行。
- Bridge 需要只读挂载密钥到 `/etc/ttrss-bridge.key`，并能访问同网络的 `http://flaresolverr:8191/v1`。推荐用 `X-Bridge-Key` 请求头鉴权；密钥鉴权不能替代 FlareSolverr 的网络隔离。
- PHP 补丁版本当前精确固定，**每日重建不会自动更新 PHP**；后续安全版本需要修改版本约束、测试、发布，再单独部署。其他未固定的软件包可随重建获取仓库更新，不代表已修复所有漏洞。

配置、更新、测试与迁移流程见下文。

## 搜索文章

按 `/` 打开轻量搜索面板，输入关键词后按 Enter；Esc 关闭。默认搜索标题，也可切换正文或全文（标题或正文），关键词按字面包含匹配，支持中文子串，`%`、`_` 不作为通配符。

- 范围选择当前分类 / 订阅或全部文章；用户标签（Label）可输入查找，未读和收藏一键切换。
- 作者、文章标签（Tag）收在“更多筛选”；已选条件可单独移除，支持不填关键词、只使用筛选。
- 普通搜索的未读 / 收藏由面板控制，不叠加列表工具栏的显示模式；当前范围若是“最新文章 / 收藏”等虚拟源，仍保留该范围自身的限制。要搜索所有记录，请选择“全部文章”。
- “高级语法”保留原生查询与分词语言；普通模式不会把 `title:` 等输入自动解析成命令。
- 强调色、文字、背景和字体取自用户当前主题，支持浅色 / 深色，不改主题选择。正文搜索针对去除 HTML 标签并还原常见实体的文本，不含附件、错字容错或语义搜索；大库全文子串查询可能比原生索引搜索慢。

搜索回归使用隔离 PostgreSQL 与临时表，不读写生产库：

```sh
SEARCH_TEST_DSN='pgsql:host=127.0.0.1;dbname=search_test' \
SEARCH_TEST_USER=search_test SEARCH_TEST_PASSWORD='<测试库密码>' \
sh tests/search-regression.sh
```

脚本需 PHP（mbstring / pdo_pgsql）、Node.js、npm、Python 及 Git，在一次性目录检出固定应用版本、应用所有补丁，再运行真实 SQL 与前端交互回归；不会启动或删除 Docker 容器。

## 内置主题：Enterprise

| 设置中的名称 | 风格 |
| --- | --- |
| `enterprise` | 浅色 |
| `enterprise_night` | 深色 |
| `enterprise_auto` | 跟随系统 |

在“偏好设置 → 主题”中选择并保存。主题按用户自选，不改默认值或现有用户的选择；随时可以选回原来的主题或“默认”。如果界面异常，可在登录页勾选“安全模式”，使用默认界面登录。详细说明及回退方法见 [themes/enterprise/README.md](themes/enterprise/README.md)。

![Enterprise 浅色实拍](docs/design/screenshots/enterprise-light.png)

## 上游与维护规则

- 上游容器项目：[HenryQW/Awesome-TTRSS](https://github.com/HenryQW/Awesome-TTRSS)
- 上游应用：[tt-rss/tt-rss](https://github.com/tt-rss/tt-rss)
- [上游原 README](docs/README.upstream.md)
- 开发与自动化操作前先读 [AGENTS.md](AGENTS.md)。

保留上游提交历史和 MIT 许可；实际应用及插件适用各自许可证。本仓库不包含生产密钥、数据库、运行数据或真实部署配置。

## 构建与发布约定

- 中断的订阅更新多久后可重试由 `UPDATE_LOCK_MINUTES` 控制（1–10，镜像默认 3，上游固定 10）。
- PHP 精确固定为 Alpine 包 `php83=8.3.38-r0`；修改版本需同步 CLI、FPM、OPcache 校验与冒烟测试。
- nginx 安全基线由 `scripts/check-nginx-version.sh` 统一校验，低于基线构建失败。
- Enterprise 主题从固定版本 TT-RSS 的 LESS 源码编译到 `themes.local/`；上游结构不兼容时构建失败，不静默发布错误样式。
- GitHub Actions 每日重建，更新未固定的 Alpine 软件包；PHP 不会随之自动升级。标签为 `<sha7>`、`<sha7>-<日期>` 和 `latest`，支持 amd64/arm64；生产建议固定 digest。

## 配置

```yaml
environment:
  UPDATE_LOCK_MINUTES: "3"        # 1..10，中断的更新多少分钟后重试
  ALLOW_PORTS: "80,443,8877"      # 内网订阅源允许的端口；公网源任意端口都可以
  TTRSS_DAEMON_SLEEP_INTERVAL: "60"
volumes:
  - ./secrets/bridge.key:/etc/ttrss-bridge.key:ro
```

旧变量 `TTRSS_UPDATE_LOCK_MINUTES` 仍兼容；`TTRSS_FAST_REFRESH` 已废弃（1/3/5/10 分钟选项现在总是存在，选不选由你）。Bridge 默认固定连接同网络 `http://flaresolverr:8191/v1`。密钥缺失/错误返回 403，上游失败返回 502，不输出原始上游内容或凭据。

**安全边界**：bridge 仅供受信任用户；FlareSolverr 可访问其网络并跟随跳转，密钥鉴权不等于 SSRF 隔离。限制 FlareSolverr 网络权限，不要将它直接暴露公网。`bridge.key`、数据库、真实 `.env`、生产 compose 不入库。部署时保留数据库和自有挂载，尤其不能删除原有 bridge key。

## 更新流程

手动同步上游（已移除自动同步 workflow，按需在本地执行）：

```sh
git fetch upstream
python scripts/sync-upstream.py           # 只检查
python scripts/sync-upstream.py --apply   # 本地生成同步提交，冲突时报告文件
```

同步脚本行为：

1. `scripts/sync-upstream.py --apply` 取 Awesome-TTRSS `main` 与 TT-RSS `main` 的最新提交。
2. 容器上游的变更以补丁方式三方合并导入；本仓库自有的 `README.md`、`docker-compose.yml`、`.github/workflows`、`dependabot.yml` 不被覆盖，上游 README / workflows 归档到 `docs/` 供对照。TT-RSS 应用更新只改 `Dockerfile` 的 `TTRSS_REF`。
3. 同步前会在新的 TT-RSS 提交上试打 `patches/*.patch`；打不上就停下。
4. 本地审查上游 diff 并解决冲突后，推到新分支开 PR；`main` 受分支保护，必须通过 `test` 与 `e2e` 检查，禁止强推和删除。合并到 `main` 才会触发发布。

### 修改 / 新增 TT-RSS 源码补丁

```sh
git clone https://github.com/tt-rss/tt-rss /tmp/tt && cd /tmp/tt
git checkout <Dockerfile 里的 TTRSS_REF>
git apply /path/to/ttrss/patches/*.patch   # 先套上现有补丁
# 修改代码……
git diff > /path/to/ttrss/patches/0001-update-intervals-and-feed-ports.patch
```

补丁需要对应的测试写进 `tests/patches-test.php`（在构建好的镜像里运行）。

其他说明：

- 插件与第三方主题在 `Dockerfile` 中固定到 40 位提交（`scripts/fetch-github-archive.sh` 下载对应源码包）；升级时核对上游变更，修改提交后走 PR。Alpine 软件包和基础镜像仍随重建更新，不是完全可复现构建。
- GitHub Actions 固定到提交 SHA（行尾注释标版本），Dependabot 会按周提 PR 更新；`tests/pinning-test.sh` 在 CI 中拒绝未固定的来源。
- 安全基线上调时，修改 `scripts/check-nginx-version.sh`（构建和冒烟测试共用）。
- 生产切换：先用独立数据库验证候选镜像，备份数据库后在维护窗口只替换应用容器，不升级 PostgreSQL 主版本。

## 测试

```sh
python tests/sync-upstream-test.py
TEST_IMAGE=ghcr.io/jiemo9527/ttrss:<tag> sh tests/maintenance-smoke.sh
# 以下 e2e 只允许在独立的一次性 Docker 环境运行，禁止在生产主机运行。
IMAGE=ghcr.io/jiemo9527/ttrss:<tag> sh tests/e2e.local.sh
```

**测试隔离警告**：当前 e2e 脚本使用固定容器名 `ttrss`、`database.postgres`、`feed`、网络 `e2e` 和端口 `181`，清理时会删除同名容器。`package.json` 中部分 `docker:*` 命令也会删除 `ttrss`。不能在生产 Docker 主机运行这些命令；手工候选测试应使用独有名称和隔离数据库，测试结束核对并删除自己的匿名卷。

## 快速刷新的实际效果

刷新频率由两部分决定：订阅的更新间隔（1/3/5/10 分钟选项），以及更新守护进程的轮询间隔 `TTRSS_DAEMON_SLEEP_INTERVAL`（TT-RSS 默认 **120 秒**）。想让 1 分钟选项真正生效，还需设置 `TTRSS_DAEMON_SLEEP_INTERVAL=60`；订阅数量多时同时关注 `TTRSS_DAEMON_MAX_JOBS`、`TTRSS_DAEMON_FEED_LIMIT`。

## Compose 与清理边界

- 仓库 Compose 是通用示例，与实际部署分别维护；不要覆盖现有数据库主版本、数据路径、端口和自有配置。
- 配置整理保留明确的业务参数和中文注释。轻量部署可保留日志轮转；健康检查、健康依赖和额外停止宽限不是运行必需项，不随格式整理自动加入。
- 数据库密码可集中到部署目录 `.env`，使用限制权限；文件不入库。验证解析后的配置等价时只比较，不输出凭据。
- 清理仅针对确认无引用的测试资源和过时备份。先验证最近回滚备份可读取并保留匹配镜像，不执行全局卷清理，不删除生产数据、缓存或 bridge key。

## 与现有部署迁移

此仓库已内置 bridge 和源码补丁，迁移后不要继续挂旧 `ttrss-entrypoint.sh` 覆盖入口；`bridge.php` 只读挂载也可在确认兼容后移除。**本仓库初次建立不自动迁移线上服务**，避免将应用更新/数据库 schema 更新与 nginx 安全修复混为一个不可回退操作。