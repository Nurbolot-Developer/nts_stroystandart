#!/usr/bin/env bash
# Сборка архива обновления для «Админ-панель → Обновление сайта».
#   tools/build-update.sh            — полный архив сайта
#   tools/build-update.sh <git-ref>  — только файлы, изменённые после <git-ref> (коммит, тег, ветка)
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p dist
name="dist/obnovlenie-$(date +%Y%m%d-%H%M).zip"
skip='^(includes/config\.php|storage/|uploads/|install\.php|includes/seed/.*\.(pdf|jpg)|dist/|tools/|docs/|\.claude/|\.git|CLAUDE\.md|README\.md)'
if [[ $# -ge 1 ]]; then
  files=$( { git diff --name-only --diff-filter=ACMR "$1" -- ; git ls-files --others --exclude-standard; } | sort -u | grep -Ev "$skip" || true)
else
  files=$(git ls-files; git ls-files --others --exclude-standard) ; files=$(printf '%s\n' $files | sort -u | grep -Ev "$skip" || true)
fi
[[ -n "$files" ]] || { echo "Нет изменённых файлов для архива."; exit 1; }
for f in $files; do [[ "$f" == *.php ]] && php -l "$f" >/dev/null; done
printf '%s\n' $files | zip -q "$name" -@
echo "Готово: $name ($(printf '%s\n' $files | wc -l) файлов)"
printf '%s\n' $files | sed 's/^/  /'
