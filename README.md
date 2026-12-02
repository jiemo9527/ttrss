# TTRSS 维护版

基于 Awesome-TTRSS 的自维护容器，按需手动跟进上游 TT-RSS，集成密钥鉴权 bridge、快速刷新、非标准端口订阅和可切换的 Enterprise 主题。这不是上游官方镜像。

## 主要功能

- **上游更新**：按需在本地运行 `scripts/sync-upstream.py` 检查 Awesome-TTRSS / TT-RSS，使用 `--apply` 导入变更，再经 PR 测试与人工审查合并；不再自动同步或自动开同步 PR。
- **刷新间隔**：支持 1 / 3 / 5 / 10 分钟选项，修改在镜像构建时通过源码补丁完成，不在容器启动时注入。
- **订阅地址**：支持 HTTP / HTTPS；公网订阅源允许任意端口，内网源只允许 `ALLOW_PORTS` 中的端口，本机回环与链路本地地址始终拒绝。
- **Bridge**：内置 `bridge.php`，通过挂载密钥鉴权，配合独立的 FlareSolverr 服务使用。
- **运行环境**：PHP **8.3.37**，nginx 构建安全基线为 **1.30.7+ 稳定版或 1.31.9+**。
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

完整配置、测试、更新与迁移流程见 **[MAINTENANCE.md](MAINTENANCE.md)**。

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

本仓库不包含生产密钥、数据库、运行数据或真实部署配置。
