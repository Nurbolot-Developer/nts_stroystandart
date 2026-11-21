<?php
/**
 * Обновление сайта из архива: заменяет файлы, старые версии сохраняет в резервную копию.
 * Работает с любой версией ядра сайта, поэтому её можно загрузить отдельно.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin();

$report = null;
$error = '';
$stageDir = ROOT . '/storage/upload';

/* Большой архив приходит частями по 1 МБ: так обходим лимит загрузки PHP на хостинге. */
if (isset($_GET['chunk'])) {
    header('Content-Type: application/json; charset=utf-8');
    $_POST['csrf'] = (string)($_GET['csrf'] ?? '');
    $id = preg_replace('/[^a-f0-9]/', '', (string)($_GET['id'] ?? ''));
    $i = (int)($_GET['i'] ?? -1);
    $n = (int)($_GET['n'] ?? 0);
    if (!csrf_ok()) { http_response_code(400); exit('{"ok":false,"error":"Страница открыта слишком давно. Обновите её (F5) и повторите."}'); }
    if (strlen($id) < 8 || $n < 1 || $n > 500 || $i < 0 || $i >= $n) { http_response_code(400); exit('{"ok":false,"error":"bad chunk"}'); }
    if (!is_dir($stageDir)) @mkdir($stageDir, 0755, true);
    foreach (glob("$stageDir/*") ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old);
    $part = "$stageDir/$id.part";
    $in = fopen('php://input', 'rb');
    $out = @fopen($part, $i === 0 ? 'wb' : 'ab');
    if (!$in || !$out) { http_response_code(500); exit('{"ok":false,"error":"Не удалось записать файл в папку storage. Проверьте права на папку (755)."}'); }
    stream_copy_to_stream($in, $out);
    fclose($out);
    if ($i === $n - 1 && !@rename($part, "$stageDir/$id.zip")) { http_response_code(500); exit('{"ok":false,"error":"rename"}'); }
    exit('{"ok":true}');
}

// эти файлы никогда не перезаписываются: настройки, ключи, база, загрузки клиентов
function upd_protected(string $p): bool
{
    return $p === 'includes/config.php'
        || $p === 'install.php'
        || str_starts_with($p, 'storage/')
        || (str_starts_with($p, 'uploads/') && !str_ends_with($p, '.htaccess'));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $f = $_FILES['zip'] ?? null;
    $staged = preg_replace('/[^a-f0-9]/', '', (string)($_POST['staged'] ?? ''));
    if ($staged !== '' && is_file("$stageDir/$staged.zip")) {
        $f = ['error' => UPLOAD_ERR_OK, 'name' => 'update.zip', 'tmp_name' => "$stageDir/$staged.zip"];
    }
    if (!class_exists('ZipArchive')) {
        $error = 'На сервере не включено расширение PHP zip. Включите его в настройках PHP сайта в панели хостинга.';
    } elseif (!$f || ($f['error'] ?? 4) !== UPLOAD_ERR_OK) {
        $error = 'Выберите архив обновления (.zip). Если файл большой, проверьте лимит загрузки в настройках PHP.';
    } elseif (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'zip') {
        $error = 'Нужен файл .zip, который я прислал.';
    } else {
        $z = new ZipArchive();
        if ($z->open($f['tmp_name']) !== true) {
            $error = 'Не удалось открыть архив. Скачайте его заново и повторите.';
        } else {
            // если всё лежит в одной папке (например nts-site/), убираем её из путей
            $names = [];
            for ($i = 0; $i < $z->numFiles; $i++) $names[] = (string)$z->getNameIndex($i);
            $prefix = '';
            if (!in_array('index.php', $names, true)) {
                foreach ($names as $n) {
                    if (preg_match('~^([^/]+/)index\.php$~', $n, $m)) { $prefix = $m[1]; break; }
                }
            }
            $root = realpath(ROOT);
            $backupDir = ROOT . '/storage/backups';
            if (!is_dir($backupDir)) @mkdir($backupDir, 0755, true);
            $backupName = 'do-obnovleniya-' . date('Y-m-d-His') . '.zip';
            $bk = new ZipArchive();
            $bkOk = $bk->open("$backupDir/$backupName", ZipArchive::CREATE) === true;
            $report = ['updated' => [], 'added' => [], 'skipped' => [], 'failed' => [], 'backup' => $bkOk ? $backupName : ''];

            foreach ($names as $i => $n) {
                if ($n === '' || str_ends_with($n, '/')) continue;
                $rel = $prefix && str_starts_with($n, $prefix) ? substr($n, strlen($prefix)) : $n;
                $rel = ltrim(str_replace('\\', '/', $rel), '/');
                if ($rel === '' || str_contains($rel, '../') || str_starts_with($rel, '__MACOSX') || preg_match('~(^|/)\.~', $rel) && !str_ends_with($rel, '.htaccess')) {
                    $report['skipped'][] = $rel; continue;
                }
                if (upd_protected($rel)) { $report['skipped'][] = $rel; continue; }
                $dest = $root . '/' . $rel;
                $dir = dirname($dest);
                if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $report['failed'][] = $rel; continue; }
                $existed = is_file($dest);
                if ($existed && $bkOk) $bk->addFile($dest, $rel);
                $data = $z->getFromIndex($i);
                if ($data === false || @file_put_contents($dest . '.tmp', $data) === false || !@rename($dest . '.tmp', $dest)) {
                    @unlink($dest . '.tmp');
                    $report['failed'][] = $rel; continue;
                }
                if (function_exists('opcache_invalidate') && str_ends_with($rel, '.php')) @opcache_invalidate($dest, true);
                $report[$existed ? 'updated' : 'added'][] = $rel;
            }
            if ($bkOk) $bk->close();
            $z->close();
            if ($staged !== '') @unlink("$stageDir/$staged.zip");
            if (function_exists('opcache_reset')) @opcache_reset();
        }
    }
}

admin_header('Обновление сайта', 'update', $user);
?>
<div class="ph"><div><h1>Обновление сайта</h1><div class="sub">Загрузите архив обновления. Все файлы будут заменены новыми, а старые версии сохранятся в резервную копию.</div></div></div>

<?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>

<?php if ($report): ?>
  <div class="<?= $report['failed'] ? 'err' : 'flash' ?>">
    <?= $report['failed'] ? 'Обновление прошло не полностью.' : 'Готово! Сайт обновлён.' ?>
    Заменено файлов: <?= count($report['updated']) ?>, добавлено новых: <?= count($report['added']) ?><?= $report['failed'] ? ', не удалось записать: ' . count($report['failed']) : '' ?>.
  </div>
  <?php if ($report['failed']): ?>
    <div class="card pad" style="margin-bottom:18px"><b>Не удалось записать:</b><br><?= implode('<br>', array_map('e', $report['failed'])) ?><p class="help">Обычно это из-за прав на папку. В Менеджере файлов задайте папке сайта права 755 и повторите.</p></div>
  <?php endif; ?>
  <div class="card pad" style="margin-bottom:18px;display:grid;gap:10px">
    <div>Откройте сайт и обновите страницу с <b>Ctrl+F5</b>.</div>
    <?php if ($report['backup']): ?><div class="help">Резервная копия старых файлов: <code>storage/backups/<?= e($report['backup']) ?></code>. Если что-то пойдёт не так, загрузите её здесь же, и сайт вернётся к прежнему виду.</div><?php endif; ?>
    <details><summary style="cursor:pointer;font-weight:600">Список файлов</summary>
      <div class="help" style="margin-top:10px;columns:2">
        <?php foreach ($report['updated'] as $p): ?>↻ <?= e($p) ?><br><?php endforeach; ?>
        <?php foreach ($report['added'] as $p): ?>＋ <?= e($p) ?><br><?php endforeach; ?>
        <?php foreach ($report['skipped'] as $p): ?>— <?= e($p) ?> (не трогаем)<br><?php endforeach; ?>
      </div>
    </details>
    <div><a class="btn pr" href="/" target="_blank">Открыть сайт ↗</a></div>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="form" style="max-width:640px" id="upd-form">
  <?= csrf_field() ?><input type="hidden" name="staged" value="">
  <fieldset>
    <legend>Архив обновления</legend>
    <div class="fld">
      <label for="zip">Файл .zip</label>
      <input type="file" id="zip" name="zip" accept=".zip" required>
      <div class="hint">Настройки сайта, пароли, база данных, заявки и загруженные файлы не затрагиваются.</div>
    </div>
    <div><button class="btn pr" type="submit" style="padding:14px 26px" id="upd-btn">Установить обновление</button></div>
    <div class="err" id="upd-err" hidden></div>
  </fieldset>
</form>
<script>
(function(){
  var f=document.getElementById('upd-form'),inp=document.getElementById('zip'),btn=document.getElementById('upd-btn'),er=document.getElementById('upd-err');
  if(!f||!window.fetch||!window.Blob)return;
  f.addEventListener('submit',function(ev){
    var file=inp.files&&inp.files[0];if(!file||file.size<=1048576)return;
    ev.preventDefault();
    var CH=1048576,n=Math.ceil(file.size/CH),i=0,id='';
    for(var k=0;k<16;k++)id+=Math.floor(Math.random()*16).toString(16);
    var csrf=f.querySelector('[name=csrf]').value;
    btn.disabled=true;er.hidden=true;
    function next(){
      btn.textContent='Загрузка… '+Math.round(i/n*100)+'%';
      if(i>=n){btn.textContent='Устанавливаю…';f.querySelector('[name=staged]').value=id;inp.removeAttribute('name');f.submit();return}
      fetch('?chunk=1&id='+id+'&i='+i+'&n='+n+'&csrf='+encodeURIComponent(csrf),{method:'POST',body:file.slice(i*CH,(i+1)*CH),credentials:'same-origin'})
        .then(function(r){return r.json().catch(function(){return {ok:false,error:'Ответ сервера '+r.status}})})
        .then(function(j){if(!j.ok)throw new Error(j.error||'ошибка');i++;next()})
        .catch(function(e){er.textContent='Не удалось загрузить архив: '+e.message;er.hidden=false;btn.disabled=false;btn.textContent='Установить обновление'});
    }
    next();
  });
})();
</script>
<?php admin_footer();
