#!/usr/bin/env bash
# Локальная проверка: копия сайта на SQLite, демо-данные (вымышленные компании), все страницы должны отвечать 200.
#   tools/check.sh   → сайт остаётся запущенным на http://127.0.0.1:8099 (логин admin / Admin12345)
set -euo pipefail
cd "$(dirname "$0")/.."
SRC=$(pwd); DIR=/tmp/nts-check; PORT=8099; B=http://127.0.0.1:$PORT
echo "1) Синтаксис PHP"; bad=0
while IFS= read -r f; do php -l "$f" >/dev/null 2>&1 || { echo "   ОШИБКА: $f"; php -l "$f" || true; bad=1; }; done < <(git ls-files '*.php'; git ls-files --others --exclude-standard '*.php')
[[ $bad -eq 0 ]] && echo "   ок"
echo "2) Тестовая копия на SQLite"
pkill -f "php -S 127.0.0.1:$PORT" 2>/dev/null || true
rm -rf "$DIR" && mkdir -p "$DIR" && (git ls-files; git ls-files --others --exclude-standard) | grep -v '^includes/config.php$' | tar -cf - -T - | tar -xf - -C "$DIR"
mkdir -p "$DIR/storage" "$DIR/uploads/images" "$DIR/uploads/docs"
(php -S 127.0.0.1:$PORT -t "$DIR" > "$DIR/server.log" 2>&1 &) ; sleep 1
curl -s -o /dev/null -X POST $B/install.php --data-urlencode driver=sqlite --data-urlencode admin_login=admin --data-urlencode admin_password=Admin12345 --data-urlencode "admin_name=Администратор"
CJ="$DIR/cookies"; tok() { curl -s -c "$CJ" -b "$CJ" "$1" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
curl -s -c "$CJ" -b "$CJ" -o /dev/null -X POST $B/admin/login.php --data-urlencode "csrf=$(tok $B/admin/login.php)" --data-urlencode login=admin --data-urlencode password=Admin12345
echo "3) Демо-данные"
for t in works samples protocols eo; do
  code=$(curl -s -c "$CJ" -b "$CJ" -o /dev/null -w '%{http_code}' -X POST "$B/admin/journal-import.php" --data-urlencode "csrf=$(tok "$B/admin/journal-import.php?t=$t")" --data-urlencode "t=$t" --data-urlencode action=import --data-urlencode "text@$SRC/tools/demo/$t.tsv")
  echo "   $t: $code"
done
echo "4) Страницы"; fail=0
for p in / /accreditation.php /certification.php /instrukciya.php /status.php /news.php \
         /admin/ /admin/control.php /admin/works.php /admin/samples.php /admin/protocols.php /admin/today.php /admin/profile.php /admin/forgot.php /kabinet/vhod.php /kabinet/registraciya.php /kabinet/parol.php /admin/certs.php /admin/certs.php?t=print /admin/certs.php?t=ready /admin/certs.php?t=issued /admin/eo.php \
         "/admin/search.php?q=1" /admin/notices.php /admin/requests.php /admin/users.php /admin/settings.php /admin/journal-import.php; do
  code=$(curl -s -b "$CJ" -o /dev/null -w '%{http_code}' "$B$p"); [[ "$code" == 200 ]] || fail=1
  printf '   %-28s %s\n' "$p" "$code"
done
if grep -qiE 'fatal|warning|deprecated' "$DIR/server.log"; then echo "   В журнале сервера есть ошибки:"; grep -iE 'fatal|warning|deprecated' "$DIR/server.log" | tail -5; fail=1; fi
[[ $fail -eq 0 && $bad -eq 0 ]] && echo "ИТОГ: всё в порядке. Сайт: $B (admin / Admin12345)" || { echo "ИТОГ: есть ошибки, см. выше"; exit 1; }
