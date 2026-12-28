<?php
/**
 * Перенос старого журнала образцов из Google Таблицы (копировать → вставить).
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/samples.php';
require __DIR__ . '/_layout.php';
$user = require_admin();
$me = $user['name'] ?: $user['login'];

$text = (string)($_POST['text'] ?? '');
$skipHeader = !isset($_POST['text']) || !empty($_POST['skip_header']);
$rows = [];
$problems = [];

/** Строка старого журнала (12 колонок, как в Google Таблице) → запись журнала. */
function legacy_row(array $c): array
{
    $c = array_map(fn($v) => trim(preg_replace('/[ \t]+/u', ' ', (string)$v)), array_pad($c, 12, ''));
    $dir = parse_direction_cell($c[3]);
    $prot = ['no' => '', 'date' => null];
    if ($c[11] !== '') {
        $prot['date'] = parse_ru_date($c[11]);
        $prot['no'] = trim(preg_replace('/^№\s*|\s*(от|от:)?\s*\d{1,2}\.\d{1,2}\.\d{2,4}.*$/iu', '', $c[11]), " ,.");
    }
    $stRaw = mb_strtolower($c[9]);
    $status = str_contains($stRaw, 'выдан') ? 'issued' : (str_contains($stRaw, 'принят') ? 'accepted' : (str_contains($stRaw, 'испыт') ? 'testing' : ($prot['no'] !== '' ? 'protocol' : null)));
    $date = parse_ru_date($c[1]);
    return [
        'rec_no' => $c[0], 'rec_date' => $date, 'product' => preg_replace('/\s*\n\s*/u', ' ', $c[2]),
        'company' => $dir['company'], 'kind' => $dir['kind'],
        'dir_no' => $dir['dir_no'], 'dir_date' => $dir['dir_date'], 'app_no' => $dir['app_no'], 'app_date' => $dir['app_date'],
        'delivered_by' => $c[4], 'qty' => $c[5], 'distribution' => $c[6], 'arbitrage' => $c[7], 'received_by' => $c[8],
        'status' => $status, 'test_date' => $c[10], 'prot_no' => $prot['no'], 'prot_date' => $prot['date'],
        'raw_dir' => $c[3],
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $table = parse_tsv($text);
    if ($skipHeader && $table) array_shift($table);
    foreach ($table as $i => $c) {
        if (count($c) < 4) { $problems[] = 'Строка ' . ($i + 1) . ': меньше 4 колонок — пропущена. Скопируйте таблицу целиком, со всеми колонками.'; continue; }
        $r = legacy_row($c);
        if (!$r['rec_date']) { $problems[] = 'Строка ' . ($i + 1) . ' (№ ' . $r['rec_no'] . '): не распознана дата «' . $c[1] . '» — пропущена.'; continue; }
        if ($r['rec_no'] === '' && $r['product'] === '') continue;
        $rows[] = $r;
    }

    if (($_POST['action'] ?? '') === 'import' && $rows) {
        $pdo = db();
        $added = 0; $skipped = []; $notes = 0;
        $pdo->beginTransaction();
        foreach ($rows as $r) {
            $year = (int)substr($r['rec_date'], 0, 4);
            if (sample_taken('rec_no', $r['rec_no'], $year)) { $skipped[] = $r['rec_no']; continue; }
            $note = [];
            $d = $r; unset($d['raw_dir']);
            foreach ($d as $k => $v) if ($v === '') $d[$k] = null;
            $d['year'] = $year;
            foreach (SAMPLE_UNIQUE as $f => [$keyCol, $label]) {
                $d[$keyCol] = sample_key($d[$f]);
                if ($d[$keyCol] !== null && sample_taken($f, $d[$f], $year)) {
                    // повтор номера в старом журнале: номер сохраняем, но без защиты от повтора
                    $d[$keyCol] = null; $note[] = $label . ' повторяется в старом журнале — проверьте.';
                }
            }
            if ($r['raw_dir'] !== '') $note[] = 'Из старого журнала: ' . $r['raw_dir'];
            $d['note'] = implode("\n", $note) ?: null;
            $d['created_by'] = $me . ' (перенос)'; $d['created_at'] = now(); $d['updated_by'] = $me; $d['updated_at'] = now();
            q('INSERT INTO samples (' . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')', array_values($d));
            $id = (int)$pdo->lastInsertId();
            q('INSERT INTO sample_log (sample_id, user_name, at, what) VALUES (?,?,?,?)', [$id, $me, now(), 'Перенесено из Google Таблицы']);
            $added++;
            if (count($note) > 1) $notes++;
        }
        $pdo->commit();
        flash("Перенесено записей: $added" . ($skipped ? '. Пропущены (такой № уже есть в журнале): ' . implode(', ', array_slice($skipped, 0, 15)) . (count($skipped) > 15 ? '…' : '') : '') . ($notes ? ". С повтором номеров: $notes — отмечены в примечании." : ''));
        redirect('/admin/samples.php?year=' . (int)substr($rows[0]['rec_date'], 0, 4));
    }
}

admin_header('Перенос журнала', 'samples', $user);
?>
<div class="ph"><div><a href="/admin/samples.php" style="color:var(--muted);text-decoration:none;font-size:14px">← Журнал образцов</a>
  <h1 style="margin-top:6px">Перенести журнал из Google Таблицы</h1>
  <div class="sub">Сначала покажем, что получилось, потом сохраним. Записи, которые уже есть в журнале (по порядковому №), не дублируются.</div></div></div>

<form method="post" class="edit-wrap">
  <?= csrf_field() ?>
  <fieldset>
    <div class="fld">
      <label for="text">Таблица</label>
      <textarea id="text" name="text" class="rich" style="font-family:Consolas,monospace;font-size:12.5px;white-space:pre;min-height:240px" placeholder="В Google Таблице нажмите на клетку A1, затем Ctrl+A и Ctrl+C. Здесь щёлкните и нажмите Ctrl+V."><?= e($text) ?></textarea>
      <div class="hint">Колонки по порядку, как в «Журнале регистрации движения образцов»: №, Дата, Наименование, Направление и номер заявителя, Ф.И.О представившего, Кол-во, Распределение, Арбитраж, Ф.И.О принявшего, Статус, Дата испытаний, № и дата протокола. Номера и даты направления и заявки система вытащит из текста «Направ№1 От 05.01.2026 Заявка№1 От 05.01.2026» сама.</div>
    </div>
    <label class="check"><input type="checkbox" name="skip_header" value="1" <?= $skipHeader ? 'checked' : '' ?>> Первая строка — заголовки колонок</label>
  </fieldset>
  <div class="edit-side"><div class="card">
    <button class="btn" type="submit" name="action" value="preview" style="padding:13px">Показать, что получится</button>
    <?php if ($rows): ?><button class="btn pr" type="submit" name="action" value="import" style="padding:13px">Перенести <?= count($rows) ?> <?= plural(count($rows), 'запись', 'записи', 'записей') ?></button><?php endif; ?>
    <a class="btn" href="/admin/samples.php">Отмена</a>
  </div></div>
</form>

<?php if ($_POST): ?>
  <?php if ($problems): ?><div class="err" style="margin-top:18px"><?= implode('<br>', array_map('e', array_slice($problems, 0, 15))) ?></div><?php endif; ?>
  <h2 style="margin:24px 0 12px">Предпросмотр: <?= count($rows) ?> <?= plural(count($rows), 'запись', 'записи', 'записей') ?></h2>
  <?php if ($rows): ?>
  <div class="tbl journal"><table>
    <thead><tr><th>№</th><th>Дата</th><th>Наименование</th><th>Направление</th><th>Заявка</th><th>Организация / вид</th><th>Принял</th><th>Статус</th><th>Протокол</th></tr></thead>
    <tbody><?php foreach (array_slice($rows, 0, 300) as $r): ?><tr>
      <td class="num"><?= e($r['rec_no']) ?></td><td class="mut"><?= e(ru_d($r['rec_date'])) ?></td><td class="pr"><?= e(mb_strimwidth($r['product'], 0, 90, '…')) ?></td>
      <td class="num"><?= $r['dir_no'] !== '' ? '№ ' . e($r['dir_no']) . '<small>' . e(ru_d($r['dir_date'])) . '</small>' : '<span class="mut">—</span>' ?></td>
      <td class="num"><?= $r['app_no'] !== '' ? '№ ' . e($r['app_no']) . '<small>' . e(ru_d($r['app_date'])) . '</small>' : '<span class="mut">—</span>' ?></td>
      <td class="sm"><?= e($r['company'] ?: '') ?><?= $r['kind'] ? '<small>' . e($r['kind']) . '</small>' : '' ?></td>
      <td class="sm"><?= e($r['received_by']) ?></td><td><?= sample_status_pill($r['status']) ?></td>
      <td class="num"><?= $r['prot_no'] !== '' ? '№ ' . e($r['prot_no']) . '<small>' . e(ru_d($r['prot_date'])) . '</small>' : '<span class="mut">—</span>' ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
<?php endif; ?>
<?php admin_footer();
