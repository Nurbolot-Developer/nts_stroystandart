<?php
/**
 * Услуги, новости, команда, документы: список, добавление, редактирование, удаление.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/entities.php';
require __DIR__ . '/_layout.php';
$user = require_admin();

$key = (string)($_GET['e'] ?? '');
$ents = entities();
if (!isset($ents[$key])) redirect('/admin/');
$E = $ents[$key];
$T = $E['table'];
$F = $E['fields'];
$base = '/admin/content.php?e=' . $key;
$titleField = array_key_first($F);
$errors = [];
// разделы с вкладками (область аккредитации: ОС / ИЛ / ОК)
$FK = $E['filter'] ?? null;
$fv = null;
if ($FK) {
    $fopts = $F[$FK]['options'];
    $fv = (string)($_POST[$FK] ?? $_GET[$FK] ?? '');
    if (!isset($fopts[$fv]) && !empty($_GET['id'])) $fv = (string)q("SELECT $FK FROM $T WHERE id = ?", [(int)$_GET['id']])->fetchColumn();
    if (!isset($fopts[$fv])) $fv = (string)array_key_first($fopts);
    $base .= '&' . $FK . '=' . urlencode($fv);
}

/* ---------------- Действия ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $action = (string)($_POST['action'] ?? 'save');
    $id = (int)($_POST['id'] ?? 0);
    $row = $id ? q("SELECT * FROM $T WHERE id = ?", [$id])->fetch() : null;

    if ($FK && $row && $action !== 'save') $base = '/admin/content.php?e=' . $key . '&' . $FK . '=' . urlencode((string)$row[$FK]);
    if ($action === 'delete' && $row) {
        foreach ($F as $name => $f) if (in_array($f[0], ['image', 'file'], true)) delete_upload($row[$name]);
        q("DELETE FROM $T WHERE id = ?", [$id]);
        flash('Удалено: «' . $row[$titleField] . '»');
        redirect($base);
    }
    if ($action === 'toggle' && $row) {
        q("UPDATE $T SET published = ? WHERE id = ?", [$row['published'] ? 0 : 1, $id]);
        flash($row['published'] ? 'Скрыто с сайта' : 'Показано на сайте');
        redirect($base);
    }

    // сохранение
    $data = [];
    foreach ($F as $name => $f) {
        $type = $f[0];
        $val = $_POST[$name] ?? null;
        switch ($type) {
            case 'bool':  $data[$name] = !empty($val) ? 1 : 0; break;
            case 'int':   $data[$name] = (int)$val; break;
            case 'date':  $data[$name] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$val) ? $val : (!empty($f['required']) ? date('Y-m-d') : null); break;
            case 'select':$data[$name] = isset($f['options'][$val]) ? $val : array_key_first($f['options']); break;
            case 'image':
            case 'file':
                $data[$name] = $row[$name] ?? null;
                try {
                    $new = save_upload($_FILES[$name] ?? [], $type);
                    if ($new) { delete_upload($data[$name]); $data[$name] = $new; }
                    elseif (!empty($_POST['remove_' . $name])) { delete_upload($data[$name]); $data[$name] = null; }
                } catch (RuntimeException $ex) {
                    $errors[] = $f[1] . ': ' . $ex->getMessage();
                }
                break;
            case 'slug':  $data[$name] = trim((string)$val); break;
            default:      $data[$name] = trim(str_replace("\r", '', (string)$val)); break;
        }
        if (!empty($f['required']) && ($data[$name] === '' || $data[$name] === null)) $errors[] = 'Заполните поле «' . $f[1] . '».';
    }
    if (isset($F['slug'])) {
        $slug = $data['slug'] !== '' ? slugify($data['slug']) : slugify((string)$data[$titleField]);
        $try = $slug; $n = 2;
        while ((int)q("SELECT COUNT(*) FROM $T WHERE slug = ? AND id <> ?", [$try, $id])->fetchColumn()) $try = $slug . '-' . $n++;
        $data['slug'] = $try;
    }
    $data['updated_at'] = now();

    if (!$errors) {
        if ($row) {
            $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($data)));
            q("UPDATE $T SET $set WHERE id = ?", [...array_values($data), $id]);
        } else {
            $cols = implode(', ', array_keys($data));
            $ph = implode(', ', array_fill(0, count($data), '?'));
            q("INSERT INTO $T ($cols) VALUES ($ph)", array_values($data));
            $id = (int)db()->lastInsertId();
        }
        if ($FK) $base = '/admin/content.php?e=' . $key . '&' . $FK . '=' . urlencode((string)$data[$FK]);
        flash('Сохранено: «' . $data[$titleField] . '»');
        redirect(!empty($_POST['stay']) ? "$base&id=$id" : $base);
    }
    $editing = array_merge($row ?? [], $data, ['id' => $id]);
}

/* ---------------- Форма ---------------- */
$editId = (int)($_GET['id'] ?? 0);
$isNew = isset($_GET['new']);
if (!isset($editing) && ($editId || $isNew)) {
    $editing = $editId ? q("SELECT * FROM $T WHERE id = ?", [$editId])->fetch() : null;
    if ($editId && !$editing) redirect($base);
    if (!$editing) {
        $editing = ['id' => 0];
        foreach ($F as $name => $f) $editing[$name] = $f['default'] ?? ($f[0] === 'date' ? (!empty($f['required']) ? date('Y-m-d') : '') : ($f[0] === 'int' ? ((int)q("SELECT COALESCE(MAX($name),0) FROM $T" . ($FK ? " WHERE $FK = ?" : ''), $FK ? [$fv] : [])->fetchColumn() + 1) : ''));
        if ($FK) $editing[$FK] = $fv;
    }
}

if (isset($editing)) {
    $isEdit = !empty($editing['id']);
    admin_header($E['title'], $key, $user);
    ?>
<div class="ph">
  <div><a href="<?= e($base) ?>" style="color:var(--muted);text-decoration:none;font-size:14px">← <?= e($E['title']) ?></a>
  <h1 style="margin-top:6px"><?= $isEdit ? e($editing[$titleField]) : 'Добавить ' . e($E['one']) ?></h1></div>
  <?php if ($isEdit && isset($E['view']) && !empty($editing['slug'])): ?>
    <div class="act"><a class="btn" href="<?= e($E['view'] . urlencode($editing['slug'])) ?>" target="_blank">Открыть на сайте ↗</a></div>
  <?php endif; ?>
</div>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="edit-wrap">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
  <fieldset>
    <?php foreach ($F as $name => $f): if (in_array($name, ['published', 'sort'], true)) continue;
      $type = $f[0]; $label = $f[1]; $val = $editing[$name] ?? ''; $id = 'f_' . $name;
      if ($FK && isset($f['by'])) $label = $f['by'][$editing[$FK] ?? ''] ?? $label; ?>
      <div class="fld"<?= isset($f['by']) ? " data-by='" . e(json_encode($f['by'], JSON_UNESCAPED_UNICODE)) . "'" . ($FK && !isset($f['by'][$editing[$FK] ?? '']) ? ' hidden' : '') : '' ?>>
        <?php if ($type !== 'bool'): ?><label for="<?= $id ?>"><span class="lt"><?= e($label) ?></span><?= !empty($f['required']) ? ' <span class="req">*</span>' : '' ?></label><?php endif; ?>
        <?php switch ($type):
          case 'bool': ?><label class="check"><input type="checkbox" id="<?= $id ?>" name="<?= $name ?>" value="1" <?= !empty($val) ? 'checked' : '' ?>> <?= e($label) ?></label><?php break;
          case 'textarea': ?><textarea id="<?= $id ?>" name="<?= $name ?>" rows="<?= (int)($f['rows'] ?? 4) ?>"><?= e($val) ?></textarea><?php break;
          case 'rich': ?><textarea id="<?= $id ?>" name="<?= $name ?>" class="rich"><?= e($val) ?></textarea><?php break;
          case 'date': ?><input type="date" id="<?= $id ?>" name="<?= $name ?>" value="<?= e($val) ?>"><?php break;
          case 'int': ?><input type="number" id="<?= $id ?>" name="<?= $name ?>" value="<?= e($val) ?>"><?php break;
          case 'select': ?><select id="<?= $id ?>" name="<?= $name ?>"><?php foreach ($f['options'] as $ok => $ol): ?><option value="<?= e($ok) ?>" <?= (string)$val === (string)$ok ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select><?php break;
          case 'image':
          case 'file':
            if ($val): ?>
              <div class="cur">
                <?php if ($type === 'image'): ?><img src="<?= e(upload_url($val)) ?>" alt=""><?php endif; ?>
                <a href="<?= e(upload_url($val)) ?>" target="_blank"><?= e(basename($val)) ?></a>
                <label class="check" style="margin-left:auto;font-size:14px"><input type="checkbox" name="remove_<?= $name ?>" value="1"> Удалить</label>
              </div>
            <?php endif; ?>
            <input type="file" id="<?= $id ?>" name="<?= $name ?>" accept="<?= $type === 'image' ? 'image/jpeg,image/png,image/webp' : '.pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png' ?>">
            <?php break;
          default: ?><input id="<?= $id ?>" name="<?= $name ?>" value="<?= e($val) ?>"<?= $type === 'slug' ? ' placeholder="создастся автоматически"' : '' ?>><?php
        endswitch; ?>
        <?php if (!empty($f['hint'])): ?><div class="hint"><?= e($f['hint']) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </fieldset>

  <div class="edit-side">
    <div class="card">
      <?php if (isset($F['published'])): ?><label class="check"><input type="checkbox" name="published" value="1" <?= !empty($editing['published']) ? 'checked' : '' ?>> <?= e($F['published'][1]) ?></label><?php endif; ?>
      <?php if (isset($F['sort'])): ?><div class="fld"><label for="f_sort">Порядок</label><input type="number" id="f_sort" name="sort" value="<?= e($editing['sort'] ?? 0) ?>"><?php if (!empty($F['sort']['hint'])): ?><div class="hint"><?= e($F['sort']['hint']) ?></div><?php endif; ?></div><?php endif; ?>
      <button class="btn pr" type="submit" style="padding:13px">Сохранить</button>
      <button class="btn" type="submit" name="stay" value="1">Сохранить и остаться</button>
      <a class="btn" href="<?= e($base) ?>">Отмена</a>
    </div>
    <?php if (array_filter($F, fn($f) => $f[0] === 'rich')): ?>
    <div class="card help">
      <b style="color:var(--ink)">Как оформлять текст</b>
      <div>Пустая строка — новый абзац.</div>
      <div><code>## Заголовок</code> — подзаголовок.</div>
      <div><code>- пункт</code> — строки с дефисом становятся списком.</div>
      <div><code>**жирный**</code> — выделение.</div>
      <div>Ссылки вида https://… становятся кликабельными.</div>
    </div>
    <?php endif; ?>
  </div>
</form>
<?php if ($FK): ?>
<script>
(function(){var s=document.getElementById('f_<?= $FK ?>');if(!s)return;
function upd(){[].forEach.call(document.querySelectorAll('.fld[data-by]'),function(d){var m=JSON.parse(d.getAttribute('data-by'));var on=Object.prototype.hasOwnProperty.call(m,s.value);d.hidden=!on;if(on)d.querySelector('.lt').textContent=m[s.value]})}
s.addEventListener('change',upd);upd()})();
</script>
<?php endif; ?>
<?php if ($isEdit): ?>
<form method="post" onsubmit="return confirm('Удалить «<?= e(addslashes((string)$editing[$titleField])) ?>»? Это нельзя отменить.')" style="margin-top:18px">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><input type="hidden" name="action" value="delete">
  <button class="btn danger" type="submit">Удалить <?= e($E['one']) ?></button>
</form>
<?php endif; ?>
<?php
    admin_footer();
    exit;
}

/* ---------------- Список ---------------- */
$qs = trim((string)($_GET['q'] ?? ''));
$where = []; $args = [];
if ($qs !== '') {
    $where[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $E['search'])) . ')';
    $args = array_fill(0, count($E['search']), "%$qs%");
}
$fcounts = [];
if ($FK) {
    foreach (q("SELECT $FK AS k, COUNT(*) AS n FROM $T GROUP BY $FK")->fetchAll() as $c) $fcounts[(string)$c['k']] = (int)$c['n'];
    $where[] = "$FK = ?"; $args[] = $fv;
}
$where = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$rows = q("SELECT * FROM $T $where ORDER BY {$E['order']}", $args)->fetchAll();
$imgField = null;
foreach ($F as $n => $f) if ($f[0] === 'image') { $imgField = $n; break; }

admin_header($E['title'], $key, $user);
?>
<div class="ph">
  <div><h1><?= e($E['title']) ?></h1><div class="sub">Всего: <?= count($rows) ?><?= $qs ? ' по запросу «' . e($qs) . '»' : '' ?></div></div>
  <div class="act"><?php if ($key === 'scope'): ?><a class="btn" href="/admin/scope-import.php?body=<?= e((string)$fv) ?>">Вставить таблицу из Word или Excel</a><?php endif; ?><a class="btn pr" href="<?= e($base) ?>&new=1">+ Добавить <?= e($E['one']) ?></a></div>
</div>
<?php if ($FK): ?>
<div class="ftabs"><?php foreach ($fopts as $ok => $ol): ?><a href="/admin/content.php?e=<?= e($key) ?>&<?= $FK ?>=<?= e($ok) ?>" class="<?= $ok === $fv ? 'on' : '' ?>"><?= e($ol) ?> <em><?= $fcounts[$ok] ?? 0 ?></em></a><?php endforeach; ?></div>
<?php endif; ?>
<form class="tools" method="get"><input type="hidden" name="e" value="<?= e($key) ?>"><?php if ($FK): ?><input type="hidden" name="<?= $FK ?>" value="<?= e($fv) ?>"><?php endif; ?><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Поиск…"><button class="btn" type="submit">Найти</button></form>

<div class="tbl">
<?php if (!$rows): ?>
  <div class="empty"><?= $qs ? 'Ничего не найдено.' : 'Пока пусто. Нажмите «Добавить», чтобы создать первую запись.' ?></div>
<?php else: ?>
  <table>
    <thead><tr><?php if ($imgField): ?><th></th><?php endif; ?><?php foreach ($E['list'] as $l): ?><th><?= e($l) ?></th><?php endforeach; ?><th>На сайте</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <?php if ($imgField): ?><td style="width:60px"><?php if ($r[$imgField]): ?><img class="thumb" src="<?= e(upload_url($r[$imgField])) ?>" alt=""><?php else: ?><div class="thumb"></div><?php endif; ?></td><?php endif; ?>
        <?php $first = true; foreach ($E['list'] as $c => $l):
          $v = $r[$c];
          if ($F[$c][0] === 'select') $v = $F[$c]['options'][$v] ?? $v;
          if ($F[$c][0] === 'textarea' || $F[$c][0] === 'text') $v = mb_strimwidth((string)$v, 0, 90, '…');
          if ($F[$c][0] === 'date') $v = $v ? date('d.m.Y', strtotime($v)) : '';
          if ($F[$c][0] === 'file') $v = $v ? strtoupper(pathinfo($v, PATHINFO_EXTENSION)) : '—'; ?>
          <td><?php if ($first): ?><a class="t" href="<?= e($base) ?>&id=<?= (int)$r['id'] ?>"><?= e($v) ?></a><?php else: ?><span class="sm"><?= e($v) ?></span><?php endif; ?></td>
        <?php $first = false; endforeach; ?>
        <td><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="toggle"><button class="tag <?= $r['published'] ? 'on' : '' ?>" style="border:0;cursor:pointer" title="Нажмите, чтобы <?= $r['published'] ? 'скрыть' : 'показать' ?>"><?= $r['published'] ? 'Показано' : 'Скрыто' ?></button></form></td>
        <td><div class="row-act">
          <?php if (isset($E['view']) && !empty($r['slug']) && $r['published']): ?><a class="btn sm" href="<?= e($E['view'] . urlencode($r['slug'])) ?>" target="_blank">Открыть ↗</a><?php endif; ?>
          <a class="btn sm" href="<?= e($base) ?>&id=<?= (int)$r['id'] ?>">Изменить</a>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php admin_footer();
