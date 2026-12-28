#!/usr/bin/env bash
# После правки PHP-файла — проверка синтаксиса. Ошибку видит Claude (exit 2 + stderr).
input=$(cat)
file=$(printf '%s' "$input" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["tool_input"]["file_path"] ?? "";' 2>/dev/null)
[[ "$file" == *.php ]] || exit 0
[[ -f "$file" ]] || exit 0
if ! out=$(php -l "$file" 2>&1); then
  echo "Синтаксическая ошибка PHP в $file:" >&2
  echo "$out" >&2
  exit 2
fi
exit 0
