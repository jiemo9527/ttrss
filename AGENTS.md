# 编程助手约定

- 先读 [README.md](README.md) 的配置、更新、测试与迁移说明，检查工作区和差异；不覆盖既有改动，只暂存本次明确修改的文件。
- 本项目是 TT-RSS 容器维护版，不是 Telegram 转 RSS 的 `t2rss`。保留上游历史与许可证；`origin` 为 `jiemo9527/ttrss`，`upstream` 为 `HenryQW/Awesome-TTRSS`。
- 新增注释与维护文档使用中文；shell、PHP、YAML 和源码补丁保持 LF。配置整理不顺带增加功能。
- TT-RSS 源码修改放 `patches/*.patch`，构建时应用；回归检查放 `tests/patches-test.php`。保留刷新、自定义端口及回环/链路本地拒绝规则，主题不覆盖用户选择。
- PHP 版本变更同步 Dockerfile、s6 FPM 默认值、扩展、冒烟测试与 README；nginx 基线在 `scripts/check-nginx-version.sh`。插件、第三方主题和 Actions 固定完整提交 SHA。
- 新行为需有回归测试。运行 `python tests/sync-upstream-test.py`、`sh tests/pinning-test.sh`，按改动检查 PHP/shell 语法和镜像冒烟；验证当前提交的 CI，不沿用旧结果。
- **禁止在生产主机运行 e2e 脚本或未经检查的 `npm run docker:*`**，它们可能删除同名容器。测试使用独立环境；不连接生产数据库或共享生产可写目录，不执行全局卷清理。
- 上游按需手动同步；所有变更经 PR，通过 `test` / `e2e` 后合并。不得恢复自动同步、绕过分支保护或以发布镜像代替生产部署授权。
- 不擅自部署、升级数据库主版本或在运行容器内升级软件包/执行 `docker commit`。经授权迁移时遵守 README 的隔离验证、备份和回滚流程。
- 密钥、真实 `.env`、生产 Compose、数据库、运行数据与主机信息不入库或日志；不清理生产数据、缓存、bridge key 或归属不明的卷。
- Bridge 保持恒定时间鉴权、缺失密钥拒绝、旧查询参数兼容和错误内容不泄露；FlareSolverr 网络隔离不能用鉴权替代。
