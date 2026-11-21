<?php
/**
 * Вставка области аккредитации таблицей из Word или Excel.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin();

$text = (string)($_POST['text'] ?? '');
$skipHeader = !empty($_POST['skip_header']);
$replace = !empty($_POST['replace']);
$colsMode = (string)($_POST['cols'] ?? 'auto');
$bodies = ['il' => 'ИЛ — испытательная лаборатория', 'ok' => 'ОК — орган контроля'];
$body = (string)($_POST['body'] ?? $_GET['body'] ?? 'il');
if (!isset($bodies[$body])) $body = 'il';
$rows = [];
$problems = [];

/** Разбирает вставленный текст в строки [объект, показатель, диапазон, метод]. */
function parse_scope(string $text, bool $skipHeader, string $mode, array &$problems): array
{
    $text = str_replace("\r", '', trim($text));
    if ($text === '') return [];
    $lines = explode("\n", $text);
    $sep = str_contains($text, "\t") ? "\t" : (substr_count($text, ';') >= count($lines) ? ';' : '|');
    $out = [];
    $last = '';
    foreach ($lines as $i => $line) {
        if ($skipHeader && $i === 0) continue;
        if (trim($line) === '') continue;
        $c = array_map(fn($v) => trim(preg_replace('/\s+/u', ' ', $v)), explode($sep, $line));
        // первый столбец — номер по порядку: «1», «1.2», «12.»
        if (count($c) > 2 && preg_match('/^\d+(\.\d+)*\.?$/', $c[0])) array_shift($c);
        $c = array_values($c);
        $n = $mode === 'auto' ? (count($c) >= 4 ? 4 : 3) : (int)$mode;
        if ($n === 4) { [$obj, $ind, $rng, $met] = array_pad($c, 4, ''); }
        else { [$obj, $ind, $met] = array_pad($c, 3, ''); $rng = ''; }
        if ($obj === '') $obj = $last;            // объединённые ячейки в Word: объект как в строке выше
        if ($obj === '') { $problems[] = 'Строка ' . ($i + 1) . ': не указан объект испытаний, пропущена.'; continue; }
        $last = $obj;
        $out[] = [mb_substr($obj, 0, 250), mb_substr($ind, 0, 2000), mb_substr($rng, 0, 250), mb_substr($met, 0, 250)];
    }
    return $out;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $rows = parse_scope($text, $skipHeader, $colsMode, $problems);
    if (($_POST['action'] ?? '') === 'import' && $rows) {
        $pdo = db();
        $pdo->beginTransaction();
        if ($replace) $pdo->prepare('DELETE FROM scope WHERE body = ?')->execute([$body]);
        $sort = (int)q('SELECT COALESCE(MAX(sort),0) FROM scope WHERE body = ?', [$body])->fetchColumn();
        $st = $pdo->prepare('INSERT INTO scope (body, object, indicator, drange, method, sort, published, updated_at) VALUES (?,?,?,?,?,?,1,?)');
        foreach ($rows as [$o, $ind, $r, $m]) $st->execute([$body, $o, $ind ?: null, $r ?: null, $m ?: null, ++$sort, now()]);
        $pdo->commit();
        flash('Добавлено строк: ' . count($rows) . ($replace ? '. Старый список заменён.' : ''));
        redirect('/admin/content.php?e=scope&body=' . $body);
    }
}

admin_header('Область аккредитации', 'scope', $user);
?>
<div class="ph">
  <div><a href="/admin/content.php?e=scope&body=<?= e($body) ?>" style="color:var(--muted);text-decoration:none;font-size:14px">← Область аккредитации</a>
  <h1 style="margin-top:6px">Вставить таблицу из Word или Excel</h1>
  <div class="sub">Скопируйте таблицу области аккредитации целиком и вставьте ниже. Сначала покажем, что получилось, потом сохраним.</div></div>
</div>

<form method="post" class="edit-wrap">
  <?= csrf_field() ?>
  <fieldset>
    <div class="fld">
      <label for="text">Таблица</label>
      <textarea id="text" name="text" class="rich" style="font-family:Consolas,monospace;font-size:13px;white-space:pre;min-height:260px" placeholder="Выделите строки таблицы в Word или Excel, нажмите Ctrl+C, затем щёлкните сюда и нажмите Ctrl+V"><?= e($text) ?></textarea>
      <div class="hint">Столбцы по порядку: объект испытаний, показатель, (диапазон), документ на метод. Номер по порядку в первом столбце распознаётся и пропускается. Если объект указан один раз на несколько строк (объединённые ячейки), он подставится сам.</div>
    </div>
    <div class="fld"><label for="body">В какую область добавить</label>
      <select id="body" name="body"><?php foreach ($bodies as $k => $l): ?><option value="<?= $k ?>" <?= $k === $body ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <div class="hint">Строки ОС (продукция, схемы, коды ТН ВЭД) добавляйте по одной через «+ Добавить строку».</div>
    </div>
    <div class="grid2">
      <div class="fld"><label for="cols">Столбцов в таблице</label>
        <select id="cols" name="cols">
          <option value="auto" <?= $colsMode === 'auto' ? 'selected' : '' ?>>Определить автоматически</option>
          <option value="3" <?= $colsMode === '3' ? 'selected' : '' ?>>3: объект, показатель, метод</option>
          <option value="4" <?= $colsMode === '4' ? 'selected' : '' ?>>4: объект, показатель, диапазон, метод</option>
        </select>
      </div>
      <div class="fld" style="align-content:end;gap:10px">
        <label class="check"><input type="checkbox" name="skip_header" value="1" <?= $skipHeader || !$_POST ? 'checked' : '' ?>> Первая строка — заголовки</label>
        <label class="check"><input type="checkbox" name="replace" value="1" <?= $replace ? 'checked' : '' ?>> Заменить весь список этой области</label>
      </div>
    </div>
  </fieldset>
  <div class="edit-side">
    <div class="card">
      <button class="btn" type="submit" name="action" value="preview" style="padding:13px">Показать, что получится</button>
      <?php if ($rows): ?><button class="btn pr" type="submit" name="action" value="import" style="padding:13px">Сохранить <?= count($rows) ?> строк</button><?php endif; ?>
      <a class="btn" href="/admin/content.php?e=scope&body=<?= e($body) ?>">Отмена</a>
    </div>
    <div class="card help">
      <b style="color:var(--ink)">Если таблица в PDF</b>
      <div>Откройте PDF в Word (Файл → Открыть), Word превратит его в таблицу. Или пришлите файл разработчику.</div>
    </div>
  </div>
</form>

<?php if ($_POST): ?>
  <?php if ($problems): ?><div class="err" style="margin-top:18px"><?= implode('<br>', array_map('e', array_slice($problems, 0, 10))) ?></div><?php endif; ?>
  <h2 style="margin:24px 0 12px">Предпросмотр: <?= count($rows) ?> строк</h2>
  <?php if (!$rows): ?>
    <div class="card pad">Не удалось найти строки. Проверьте, что вставили таблицу целиком.</div>
  <?php else: ?>
  <div class="tbl"><table>
    <thead><tr><th>Объект испытаний</th><th>Показатель</th><th>Диапазон</th><th>Метод</th></tr></thead>
    <tbody><?php foreach (array_slice($rows, 0, 300) as [$o, $i, $r, $m]): ?><tr><td><?= e($o) ?></td><td class="sm"><?= e($i) ?></td><td class="sm"><?= e($r) ?></td><td class="sm"><?= e($m) ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
<?php endif; ?>
<?php admin_footer();
