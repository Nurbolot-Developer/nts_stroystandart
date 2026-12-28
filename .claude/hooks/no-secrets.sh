#!/usr/bin/env bash
# Не даём добавить в git настройки с паролями, служебные файлы и загрузки.
input=$(cat)
cmd=$(printf '%s' "$input" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["tool_input"]["command"] ?? "";' 2>/dev/null)
if [[ "$cmd" =~ git[[:space:]]+add ]] && [[ "$cmd" =~ (includes/config\.php|storage/|uploads/|-f[[:space:]]|--force) ]]; then
  echo "Запрещено: config.php, storage/ и uploads/ не попадают в репозиторий (см. CLAUDE.md)." >&2
  exit 2
fi
exit 0
