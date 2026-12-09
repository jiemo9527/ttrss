#!/bin/sh
# 仅连接显式指定的隔离数据库；应用源码放一次性目录，不启动或删除容器。
set -eu
: "${SEARCH_TEST_DSN:?必须指定隔离测试数据库 SEARCH_TEST_DSN}"
here=$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
# Git Bash 的原生 PHP / Node / Git 需要 Windows 路径。
if command -v cygpath >/dev/null 2>&1; then
  here=$(cygpath -m "$here")
  work=$(cygpath -m "$work")
fi
trap 'rm -rf "$work"' EXIT HUP INT TERM
ref=$(python3 -c 'import pathlib,re,sys; print(re.search(r"^ARG TTRSS_REF=([0-9a-f]{40})$",pathlib.Path(sys.argv[1]).read_text(),re.M)[1])' "$here/Dockerfile")
git -c core.autocrlf=false init -q "$work/app"
git -C "$work/app" fetch -q --depth=1 https://github.com/tt-rss/tt-rss "$ref"
git -C "$work/app" -c core.autocrlf=false checkout -q --detach FETCH_HEAD
for p in "$here"/patches/*.patch; do git -C "$work/app" apply --check "$p"; git -C "$work/app" apply "$p"; done
php -l "$work/app/classes/Feeds.php"
php -l "$work/app/classes/SearchQuery.php"
php -l "$work/app/index.php"
node --check "$work/app/js/SearchPanel.js"
node --check "$work/app/js/Feeds.js"
node --check "$work/app/js/Headlines.js"
# 同时覆盖文件执行和镜像冒烟使用的 stdin 参数形式。
PATCH_TEST_ROOT="$work/app" php "$here/tests/patches-test.php"
PATCH_TEST_ROOT="$work/app" php -- /dev/stdin < "$here/tests/patches-test.php"
npm install --prefix "$work/tools" --ignore-scripts --no-audit --no-fund jsdom@26.1.0
SEARCH_TEST_NODE_MODULES="$work/tools" node "$here/tests/search-panel-test.cjs" "$work/app"
php "$here/tests/search-query-test.php" "$work/app"
