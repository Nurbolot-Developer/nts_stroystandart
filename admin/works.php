<?php
/**
 * Журнал заявок: таблица заявок, карточка с этапами, направления и протоколы по заявке.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/search.php';
require __DIR__ . '/../includes/tracking.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$me = $user['name'] ?: $user['login'];
$isAdmin = !is_staff($user);
$myStages = user_stages($user);
$base = '/admin/works.php';

/* ---------- Проверка номера на лету ---------- */
if (isset($_GET['check'])) {
    header('Content-Type: application/json; charset=utf-8');
    $msg = work_taken((string)($_GET['f'] ?? ''), (string)($_GET['v'] ?? ''), (int)($_GET['year'] ?? 0) ?: (int)date('Y'), (int)($_GET['id'] ?? 0));
    echo json_encode($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

import_web_requests();

function work_input(array $fields): array
{
    $d = [];
    foreach ($fields as $f) {
        if (!isset(WORK_FIELDS[$f])) continue;
        $v = trim(str_replace("\r", '', (string)($_POST[$f] ?? '')));
        if (WORK_FIELDS[$f][1] === 'date') $v = parse_ru_date($v) ?? '';
        if ($f === 'kind' && !isset(SAMPLE_KINDS[$v])) $v = '';
        $d[$f] = $v === '' ? null : $v;
    }
    return $d;
}
function is_dup(PDOException $e): bool { return in_array($e->getCode(), ['23000', '23505'], true) || str_contains($e->getMessage(), 'UNIQUE'); }

/* ---------- Действия ---------- */
$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $w = $id ? q('SELECT * FROM works WHERE id = ?', [$id])->fetch() : null;
    if ($id && !$w) redirect($base);
    $action = (string)($_POST['action'] ?? 'save');
    $stage = $w ? (int)$w['stage'] : 1;
    $year = $w ? (int)$w['year'] : (int)date('Y');

    if ($action === 'delete') {
        if (!$isAdmin || !$w) { http_response_code(403); exit('Удалять заявки может только администратор.'); }
        q('DELETE FROM works WHERE id = ?', [$id]);
        q('DELETE FROM notices WHERE work_id = ?', [$id]);
        q('UPDATE samples SET work_id = 0 WHERE work_id = ?', [$id]);
        q('UPDATE protocols SET work_id = 0 WHERE work_id = ?', [$id]);
        flash('Удалено: ' . work_title($w));
        redirect($base);
    }

    /* направление по заявке → строка в журнале направлений */
    if ($action === 'add_dir' && $w) {
        if (!can_act($user, 2) && !$isAdmin) { http_response_code(403); exit('Направления выдаёт сотрудник этапа «Направление и образцы».'); }
        $no = trim((string)($_POST['rec_no'] ?? ''));
        $date = parse_ru_date((string)($_POST['rec_date'] ?? '')) ?: date('Y-m-d');
        $dy = (int)substr($date, 0, 4);
        if ($no === '') $errors[] = 'Укажите № направления.';
        elseif ($m = work_taken('rec_no', $no, $dy)) $errors[] = $m;
        if (!$errors) {
            try {
                $t = now();
                q('INSERT INTO samples (year, rec_no, rec_key, rec_date, product, company, kind, dir_no, dir_key, dir_date, app_no, app_date, delivered_by, qty, received_by, status, work_id, created_by, created_at, updated_by, updated_at, due_date)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                   [$dy, $no, sample_key($no), $date, trim((string)($_POST['product'] ?? '')) ?: $w['product'], $w['company'], $w['kind'], $no, sample_key($no), $date, $w['app_no'], $w['app_date'],
                    trim((string)($_POST['delivered_by'] ?? '')) ?: null, trim((string)($_POST['qty'] ?? '')) ?: null, $me, 'accepted', $id, $me, $t, $me, $t, parse_ru_date((string)($_POST['due_date'] ?? '')) ?: ($w['due_date'] ?: null)]);
                $sid = (int)db()->lastInsertId();
                q('INSERT INTO sample_log (sample_id, user_name, at, what) VALUES (?,?,?,?)', [$sid, $me, $t, 'Направление выдано по заявке № ' . $w['app_no']]);
                if (empty($w['sample_id'])) q('UPDATE works SET sample_id = ? WHERE id = ?', [$sid, $id]);
                work_log($id, $me, 'Выдано направление № ' . $no);
                flash('Направление № ' . $no . ' выдано');
                redirect("$base?id=$id");
            } catch (PDOException $e) { if (!is_dup($e)) throw $e; $errors[] = 'Этот № направления только что занял другой сотрудник. Возьмите следующий.'; }
        }
    }

    /* протокол по направлению → строка в журнале протоколов */
    if ($action === 'add_prot' && $w) {
        if (!can_act($user, 4) && !$isAdmin) { http_response_code(403); exit('Протоколы оформляет сотрудник этапа «Протокол».'); }
        $sid = (int)($_POST['sample_id'] ?? 0);
        $smp = $sid ? q('SELECT * FROM samples WHERE id = ? AND work_id = ?', [$sid, $id])->fetch() : null;
        $no = trim(preg_replace('/^№\s*/u', '', (string)($_POST['prot_no'] ?? '')));
        $date = parse_ru_date((string)($_POST['prot_date'] ?? '')) ?: date('Y-m-d');
        $py = (int)substr($date, 0, 4);
        if (!$smp) $errors[] = 'Выберите направление.';
        if ($no === '') $errors[] = 'Укажите № протокола.';
        elseif ($m = protocol_taken($no, $py)) $errors[] = $m;
        if (!$errors) {
            try {
                $t = now();
                $p = ['year' => $py, 'prot_no' => $no, 'prot_key' => sample_key($no), 'prot_date' => $date, 'sample_id' => $sid, 'work_id' => $id,
                      'dir_no' => $smp['rec_no'], 'app_no' => $w['app_no'], 'author' => trim((string)($_POST['author'] ?? '')) ?: $me, 'product' => $smp['product'] ?: $w['product'],
                      'received_date' => $smp['rec_date'], 'passed_by' => null, 'status' => 'ready', 'company' => $w['company'], 'created_by' => $me, 'created_at' => $t, 'updated_by' => $me, 'updated_at' => $t];
                q('INSERT INTO protocols (' . implode(', ', array_keys($p)) . ') VALUES (' . implode(', ', array_fill(0, count($p), '?')) . ')', array_values($p));
                sync_protocol_to_sample($p, $me);
                work_log($id, $me, 'Протокол № ' . $no . ' по направлению № ' . $smp['rec_no']);
                flash('Протокол № ' . $no . ' оформлен');
                redirect("$base?id=$id");
            } catch (PDOException $e) { if (!is_dup($e)) throw $e; $errors[] = 'Этот № протокола только что занял другой сотрудник. Возьмите следующий.'; }
        }
    }

    // эксперт: срок продукции по направлениям и ожидаемая готовность заявки
    if ($action === 'dates' && $w) {
        if (!is_expert($user)) { http_response_code(403); exit('Сроки ставит эксперт или администратор.'); }
        $changes = [];
        $eta = parse_ru_date((string)($_POST['eta_date'] ?? '')) ?: null;
        if ($eta !== ($w['eta_date'] ? substr((string)$w['eta_date'], 0, 10) : null)) {
            q('UPDATE works SET eta_date = ?, eta_by = ?, updated_at = ? WHERE id = ?', [$eta, $eta ? $me : null, now(), $id]);
            $changes[] = 'Ожидаемая готовность: ' . ($eta ? ru_d($eta) : 'снята');
        }
        foreach ((array)($_POST['due'] ?? []) as $sid => $d) {
            $smp = q('SELECT id, rec_no, due_date FROM samples WHERE id = ? AND work_id = ?', [(int)$sid, $id])->fetch();
            if (!$smp) continue;
            $d = parse_ru_date((string)$d) ?: null;
            if ($d === ($smp['due_date'] ? substr((string)$smp['due_date'], 0, 10) : null)) continue;
            q('UPDATE samples SET due_date = ? WHERE id = ?', [$d, (int)$smp['id']]);
            $changes[] = 'Срок продукции по направлению № ' . $smp['rec_no'] . ': ' . ($d ? ru_d($d) : 'снят');
        }
        if ($changes) work_log($id, $me, implode("\n", $changes));
        flash($changes ? 'Сроки сохранены' : 'Сроки не изменились');
        redirect("$base?id=$id");
    }

    // подписанные оригиналы заявки и договора получены (или отметка снята)
    if ($action === 'orig' && $w) {
        $on = !empty($_POST['on']);
        q('UPDATE works SET orig_at = ?, orig_by = ?, updated_at = ? WHERE id = ?', [$on ? now() : null, $on ? $me : null, now(), $id]);
        work_log($id, $me, $on ? 'Получены подписанные оригиналы заявки и договора с печатью' : 'Снята отметка о получении оригиналов');
        flash($on ? 'Отмечено: оригиналы получены' : 'Отметка об оригиналах снята');
        redirect("$base?id=$id");
    }

    if ($action === 'back' && $w) {
        if (!can_act($user, $stage) && !$isAdmin) { http_response_code(403); exit('Это не ваш этап.'); }
        $to = max(1, $stage - 1);
        $why = trim((string)($_POST['reason'] ?? ''));
        q('UPDATE works SET stage = ?, stage_since = ?, updated_at = ? WHERE id = ?', [$to, now(), now(), $id]);
        work_log($id, $me, 'Возвращено на этап «' . WORK_STAGES[$to]['name'] . '»' . ($why ? ': ' . $why : ''));
        notify_stage($to, $id, work_title($w) . ' возвращена на этап «' . WORK_STAGES[$to]['name'] . '»' . ($why ? ': ' . $why : ''), (int)$user['id']);
        flash('Возвращено на этап «' . WORK_STAGES[$to]['name'] . '»');
        redirect("$base?id=$id");
    }

    if (in_array($action, ['save', 'advance', 'edit_all'], true) && !$errors) {
        $all = $action === 'edit_all' && $isAdmin;
        if (!$all && !can_act($user, $stage)) { http_response_code(403); exit('Это не ваш этап.'); }
        $fields = $all ? array_keys(WORK_FIELDS) : WORK_STAGES[$stage]['fields'];
        $d = work_input($fields);
        unset($d['rec_no'], $d['dir_no'], $d['dir_date'], $d['prot_no'], $d['prot_date'], $d['qty'], $d['delivered_by']);
        if ($all && isset($_POST['stage']) && isset(WORK_STAGES[(int)$_POST['stage']])) $d['stage'] = (int)$_POST['stage'];
        $merged = array_merge($w ?: [], $d);
        $year = !empty($merged['app_date']) ? (int)substr((string)$merged['app_date'], 0, 4) : $year;
        $advance = $action === 'advance';
        if ($advance) foreach (WORK_STAGES[$stage]['need'] as $f) {
            if ($f === '@dirs') { if (!work_dirs($id)) $errors[] = 'Сначала выдайте хотя бы одно направление.'; continue; }
            if ($f === '@prots') {
                $dirs = work_dirs($id); $withProt = array_column(work_prots($id), 'sample_id');
                if (!$withProt) $errors[] = 'Сначала оформите протокол.';
                elseif ($miss = array_filter($dirs, fn($s) => !in_array($s['id'], $withProt))) $errors[] = 'Нет протокола по направлению № ' . implode(', ', array_column($miss, 'rec_no')) . '.';
                continue;
            }
            if (($merged[$f] ?? null) === null || $merged[$f] === '') $errors[] = 'Заполните поле «' . WORK_FIELDS[$f][0] . '».';
        }
        foreach (array_keys(WORK_UNIQUE) as $f) if (array_key_exists($f, $d) && ($m = work_taken($f, $d[$f], $year, $id))) $errors[] = $m;

        if (!$errors) {
            foreach (WORK_UNIQUE as $f => [$col]) if (array_key_exists($f, $d)) $d[$col] = sample_key($d[$f]);
            $d['year'] = $year;
            if ($stage === 1 && $advance && empty($merged['due_date']) && !empty($merged['app_date'])) {
                $d['due_date'] = date('Y-m-d', strtotime($merged['app_date'] . ' +' . max(1, (int)setting('work_days', '30')) . ' days'));
            }
            if (isset($d['stage']) && $w && (int)$d['stage'] !== (int)$w['stage']) $d['stage_since'] = now();
            $d['updated_at'] = now();
            $pdo = db();
            try {
                $pdo->beginTransaction();
                if (!$w) {
                    $d += ['stage' => 1, 'stage_since' => now(), 'source' => 'manual', 'cert_request_id' => 0, 'sample_id' => 0, 'created_by' => $me, 'created_at' => now()];
                    q('INSERT INTO works (' . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')', array_values($d));
                    $id = (int)$pdo->lastInsertId();
                    work_log($id, $me, 'Заявка создана');
                } else {
                    $changes = [];
                    foreach ($d as $k => $v) {
                        if ($k === 'stage') { if ((int)$v !== (int)$w['stage']) $changes[] = 'Этап: ' . WORK_STAGES[(int)$w['stage']]['name'] . ' → ' . WORK_STAGES[(int)$v]['name']; continue; }
                        if (!isset(WORK_FIELDS[$k]) || (string)($w[$k] ?? '') === (string)$v) continue;
                        $fmt = fn($x) => $x === null || $x === '' ? '—' : (WORK_FIELDS[$k][1] === 'date' ? ru_d($x) : mb_strimwidth((string)$x, 0, 60, '…'));
                        $changes[] = WORK_FIELDS[$k][0] . ': ' . $fmt($w[$k] ?? null) . ' → ' . $fmt($v);
                    }
                    q('UPDATE works SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($d))) . ' WHERE id = ?', [...array_values($d), $id]);
                    if ($changes && !$advance) work_log($id, $me, implode("\n", $changes));
                    if (array_key_exists('app_no', $d) || array_key_exists('company', $d)) {
                        $nw = array_merge($w, $d);
                        q('UPDATE samples SET app_no = ?, app_date = ?, company = ? WHERE work_id = ?', [$nw['app_no'], $nw['app_date'], $nw['company'], $id]);
                        q('UPDATE protocols SET app_no = ?, company = ? WHERE work_id = ?', [$nw['app_no'], $nw['company'], $id]);
                    }
                }
                $w = q('SELECT * FROM works WHERE id = ?', [$id])->fetch();
                if ($advance) {
                    $next = $stage + 1;
                    q('UPDATE works SET stage = ?, stage_since = ? WHERE id = ?', [$next, now(), $id]);
                    $w['stage'] = $next;
                    $what = WORK_STAGES[$stage]['log'];
                    if ($stage === 1) $what .= ', № заявки ' . $w['app_no'];
                    if ($stage === 2) $what .= ': № ' . implode(', ', array_column(work_dirs($id), 'rec_no'));
                    if ($stage === 4) $what .= ': № ' . implode(', ', array_column(work_prots($id), 'prot_no'));
                    if ($stage === 5) $what .= ', № ' . $w['cert_no'];
                    if ($stage === 6) { q('UPDATE works SET printed_at = ?, printed_by = ? WHERE id = ?', [now(), $me, $id]); $what .= ', № ' . $w['cert_no']; }
                    if ($stage === 7) { q('UPDATE works SET issued_by = ? WHERE id = ?', [$me, $id]); $what .= ', № ' . $w['cert_no'] . ($w['issued_to'] ? ' — ' . $w['issued_to'] : ''); }
                    work_log($id, $me, $what);
                    client_notify($w, $next);
                    if ($next < 8) notify_stage($next, $id, work_title($w) . ': ' . mb_strtolower(WORK_STAGES[$stage]['log']) . ' — ваш этап «' . WORK_STAGES[$next]['name'] . '»', (int)$user['id']);
                    if ($next === 8) q("UPDATE protocols SET status = 'issued', cert_no = COALESCE(cert_no, ?), updated_by = ?, updated_at = ? WHERE work_id = ?", [$w['cert_no'], $me, now(), $id]);
                }
                sync_sample($w, $me);
                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                if (!is_dup($e)) throw $e;
                $errors[] = 'Этот номер только что занял другой сотрудник. Проверьте номера и сохраните ещё раз.';
            }
            if (!$errors) {
                flash($advance ? WORK_STAGES[$stage]['log'] . '. Заявка передана на этап «' . WORK_STAGES[$stage + 1]['name'] . '»' : 'Сохранено');
                $ret = (string)($_POST['return'] ?? '');
                if (preg_match('~^/admin/(certs\.php|today\.php|$)~', $ret)) redirect($ret);   // действие из журнала сертификатов
                redirect($advance && $stage + 1 < 8 && !can_act($user, $stage + 1) ? $base : "$base?id=$id");
            }
        }
        $card = array_merge($w ?: ['id' => 0, 'stage' => 1], $d);
    }
    if (!isset($card)) $card = $w ?: ['id' => 0, 'stage' => 1, 'app_date' => date('Y-m-d'), 'year' => (int)date('Y')];
}

/* ---------- Карточка заявки ---------- */
$cid = (int)($_GET['id'] ?? 0);
if (!isset($card) && ($cid || isset($_GET['new']))) {
    $card = $cid ? q('SELECT * FROM works WHERE id = ?', [$cid])->fetch() : null;
    if ($cid && !$card) redirect($base);
    if (!$card) {
        if (!can_act($user, 1)) redirect($base);
        $card = ['id' => 0, 'stage' => 1, 'app_date' => date('Y-m-d'), 'year' => (int)date('Y')];
    }
    if ((int)$card['stage'] === 1 && empty($card['app_date'])) $card['app_date'] = date('Y-m-d');
    if ($cid) q('UPDATE notices SET read_at = ? WHERE user_id = ? AND work_id = ? AND read_at IS NULL', [now(), $user['id'], $cid]);
}

if (isset($card)) {
    $st = (int)$card['stage'];
    $wid = (int)$card['id'];
    $isNew = !$wid;
    $act = can_act($user, $st);
    $dirs = work_dirs($wid);
    $prots = work_prots($wid);
    $protBySample = [];
    foreach ($prots as $p) $protBySample[(int)$p['sample_id']][] = $p;
    $log = $isNew ? [] : q('SELECT * FROM work_log WHERE work_id = ? ORDER BY id DESC', [$wid])->fetchAll();
    $done = []; $doneBy = []; $events = [];   // события истории разложены по этапам
    $cur = 1; $stageByName = [];
    foreach (WORK_STAGES as $n => $s) $stageByName[$s['name']] = $n;
    foreach (array_reverse($log) as $l) {
        $hit = 0;
        foreach (WORK_STAGES as $n => $s) if ($s['log'] && str_starts_with($l['what'], $s['log'])) $hit = $n;
        if ($hit) { $done[$hit] = $l['at']; $doneBy[$hit] = $l['user_name']; $cur = min(8, $hit + 1); continue; }
        if (preg_match('~^Возвращено на этап «(.+?)»~u', $l['what'], $m) && isset($stageByName[$m[1]])) $cur = $stageByName[$m[1]];
        $events[$cur][] = $l;
    }
    $val = fn($f) => (string)($card[$f] ?? '');
    $year = (int)($card['year'] ?? 0) ?: (int)date('Y');
    $companies = q("SELECT DISTINCT company FROM works WHERE company IS NOT NULL AND company <> '' ORDER BY company")->fetchAll(PDO::FETCH_COLUMN);
    $people = array_values(array_unique(array_filter(array_merge(
        q("SELECT name FROM users WHERE name IS NOT NULL AND name <> ''")->fetchAll(PDO::FETCH_COLUMN),
        q("SELECT DISTINCT executor FROM works WHERE executor IS NOT NULL AND executor <> ''")->fetchAll(PDO::FETCH_COLUMN)))));

    $field = function (string $f, bool $suggest = false) use ($val) {
        [$label, $type] = WORK_FIELDS[$f];
        $v = $val($f); $id = 'w_' . $f; $chk = isset(WORK_UNIQUE[$f]);
        $h = '<div class="fld' . ($type === 'area' ? ' wide' : '') . '"><label for="' . $id . '">' . e($label) . '</label>';
        if ($type === 'date') $h .= '<input type="date" id="' . $id . '" name="' . $f . '" value="' . e(substr($v, 0, 10)) . '">';
        elseif ($type === 'area') $h .= '<textarea id="' . $id . '" name="' . $f . '" rows="2" style="min-height:60px">' . e($v) . '</textarea>';
        elseif ($type === 'kind') {
            $h .= '<select id="' . $id . '" name="' . $f . '">';
            foreach (SAMPLE_KINDS as $k => $l) $h .= '<option value="' . e($k) . '"' . ($v === $k ? ' selected' : '') . '>' . e($l) . '</option>';
            $h .= '</select>';
        } else $h .= '<input id="' . $id . '" name="' . $f . '" value="' . e($v) . '"' . ($chk ? ' data-check="' . $f . '"' : '') . ($type === 'company' ? ' list="companies"' : '') . ($f === 'executor' ? ' list="people"' : '') . '>';
        if ($suggest && $chk) $h .= take_button($f, $id);
        if ($f === 'due_date') $h .= '<div class="hint">Пусто — дата заявки + ' . (int)setting('work_days', '30') . ' дней.</div>';
        return $h . ($chk ? '<div class="chk"></div>' : '') . '</div>';
    };

    admin_header($isNew ? 'Новая заявка' : work_title($card), 'works', $user);
    ?>
<?= journal_tabs('works', $year) ?>
<div class="ph"><div><a href="<?= e($base) ?>" style="color:var(--muted);text-decoration:none;font-size:14px">← Журнал заявок</a>
  <h1 style="margin-top:6px"><?= e($isNew ? 'Новая заявка' : work_title($card)) ?></h1>
  <?php if (!$isNew): ?><div class="sub"><?= e(implode(' · ', array_filter([$card['product'] ? mb_strimwidth((string)$card['product'], 0, 100, '…') : '', $card['volume'] ?? '', $card['kind'], $card['scheme'] ? 'схема ' . $card['scheme'] : '', $card['source'] === 'web' ? 'заявка с сайта' : '']))) ?></div><?php endif; ?></div>
  <?php if (!empty($card['cert_request_id'])): ?><div class="act"><a class="btn" href="/admin/certification.php?id=<?= (int)$card['cert_request_id'] ?>">Заявка с сайта и файлы ↗</a></div><?php endif; ?>
</div>
<?php if (!$isNew): ?><?= record_chain($wid, 0, 0, 'work') ?><?php endif; ?>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<div class="tl-bar" aria-label="Ход работы: этап <?= $st ?> из 7">
<?php foreach (WORK_STAGES as $n => $s): if ($n === 8) continue; ?><span class="<?= $st > $n ? 'd' : ($st === $n ? 'n' : '') ?>" title="<?= e($s['name']) ?>"></span><?php endforeach; ?>
  <b><?= $st === 8 ? 'Завершено ✓' : 'Этап ' . $st . ' из 7 · ' . e(WORK_STAGES[$st]['name']) ?></b>
</div>

<div class="wgrid">
  <div style="display:grid;gap:16px;align-content:start;min-width:0">
    <div class="card pad">
      <h3 style="margin:0 0 12px">Заявка</h3>
      <dl class="wdl">
        <dt>№ и дата</dt><dd class="m"><?= !empty($card['app_no']) ? '№ ' . e($card['app_no']) . ' от ' . e(ru_d($card['app_date'])) : '<span class="mut">не зарегистрирована</span>' ?></dd>
        <dt>Заявитель</dt><dd><?= e(($card['company'] ?? '') ?: '—') ?><?= !empty($card['phone']) ? ' · ' . e($card['phone']) : '' ?></dd>
        <dt>Объём</dt><dd><?= e(($card['volume'] ?? '') ?: '—') ?></dd>
        <dt>Исполнитель</dt><dd><?= e(($card['executor'] ?? '') ?: '—') ?></dd>
        <dt>Срок выдачи</dt><dd><?= !empty($card['due_date']) ? e(ru_d($card['due_date'])) . ($st < 8 && $card['due_date'] < date('Y-m-d') ? ' <span class="tag" style="background:#FDECEC;color:var(--red)">просрочено</span>' : '') : '—' ?></dd>
        <dt>Испытания</dt><dd><?= !empty($card['test_to']) || !empty($card['test_from']) ? e(trim(ru_d($card['test_from'] ?? null) . ' – ' . ru_d($card['test_to'] ?? null), ' –')) : '—' ?></dd>
        <dt>Сертификат</dt><dd class="m"><?= !empty($card['cert_no']) ? '№ ' . e($card['cert_no']) . ' от ' . e(ru_d($card['cert_date'])) . (!empty($card['cert_valid']) ? ', до ' . e(ru_d($card['cert_valid'])) : '') : '—' ?></dd>
        <dt>Выдан</dt><dd><?= !empty($card['issued_date']) ? e(ru_d($card['issued_date'])) . ($card['issued_to'] ? ' · ' . e($card['issued_to']) : '') : '—' ?></dd>
      </dl>
    </div>

    <?php if (!$isNew): ?>
    <div class="card pad">
      <h3 style="margin:0 0 10px">Направления и протоколы <span class="mut" style="font-weight:500;font-size:14px">· по заявке может быть несколько направлений</span></h3>
      <?php if (!$dirs): ?><p class="mut" style="margin:0 0 10px">Направлений пока нет.</p><?php else: ?>
      <table class="dp"><thead><tr><th>Направление</th><th>Образцы</th><th>Срок</th><th>Протокол</th></tr></thead><tbody>
      <?php foreach ($dirs as $d): ?>
        <tr><td class="n"><a href="/admin/samples.php?id=<?= (int)$d['id'] ?>">№ <?= e($d['rec_no']) ?></a><small><?= e(ru_d($d['rec_date'])) ?></small></td>
          <td class="sm"><?= e(mb_strimwidth((string)$d['product'], 0, 60, '…')) ?><?= $d['qty'] ? '<small>' . e($d['qty']) . '</small>' : '' ?></td>
          <td><?= due_cell($d['due_date'], !empty($protBySample[(int)$d['id']])) ?></td>
          <td><?php foreach ($protBySample[(int)$d['id']] ?? [] as $p): ?><a class="chipn p" href="/admin/protocols.php?id=<?= (int)$p['id'] ?>">№ <?= e($p['prot_no']) ?></a><small><?= e(ru_d($p['prot_date'])) ?> · <?= e($p['author']) ?></small><?php endforeach; ?>
            <?php if (empty($protBySample[(int)$d['id']])): ?>
              <?php if ($st === 4 && ($act || $isAdmin)): ?>
              <form method="post" class="inl" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>"><input type="hidden" name="action" value="add_prot"><input type="hidden" name="sample_id" value="<?= (int)$d['id'] ?>">
                <input name="prot_no" id="p<?= (int)$d['id'] ?>" placeholder="№ протокола" data-check="prot_no" required><input type="date" name="prot_date" value="<?= date('Y-m-d') ?>"><input name="author" list="people" placeholder="составитель" value="<?= e($me) ?>">
                <button class="btn pr sm" type="submit">Оформить</button><?= take_button('prot_no', 'p' . (int)$d['id']) ?><div class="chk"></div></form>
              <?php else: ?><span class="mut">—</span><?php endif; ?>
            <?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
      <?php endif; ?>
      <?php if (($st === 2 && ($act || $isAdmin)) || ($isAdmin && $st > 2 && $st < 8)): ?>
      <form method="post" class="adddir" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>"><input type="hidden" name="action" value="add_dir">
        <b>Выдать направление</b>
        <div class="grid4">
          <div class="fld"><label for="d_no">№ направления</label><input id="d_no" name="rec_no" data-check="rec_no" required><?= take_button('rec_no', 'd_no') ?><div class="chk"></div></div>
          <div class="fld"><label for="d_date">Дата</label><input type="date" id="d_date" name="rec_date" value="<?= date('Y-m-d') ?>"></div>
          <div class="fld"><label for="d_qty">Кол-во образцов</label><input id="d_qty" name="qty" placeholder="6 шт, 30 кг"></div>
          <div class="fld"><label for="d_by">Представил</label><input id="d_by" name="delivered_by"></div>
        </div>
        <div class="grid4"><div class="fld"><label for="d_due">Срок продукции</label><input type="date" id="d_due" name="due_date" value="<?= e((string)($card['due_date'] ?? '')) ?>"></div></div>
        <div class="fld"><label for="d_prod">Продукция (если отличается от заявки)</label><input id="d_prod" name="product" placeholder="<?= e(mb_strimwidth((string)$card['product'], 0, 80, '…')) ?>"></div>
        <div><button class="btn pr" type="submit">+ Выдать направление</button></div>
      </form>
      <?php endif; ?>
    </div>
    <?php endif; ?>

  </div>

  <div style="display:grid;gap:16px;align-content:start">
  <?php if ($st < 8): ?>
    <form method="post" class="card pad stagebox" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>">
      <h3>Этап: <?= e(WORK_STAGES[$st]['name']) ?></h3>
      <?php if (!$act): ?>
        <p class="mut" style="margin:0">Этот этап ведут: <?= e(implode(', ', array_map(fn($u) => $u['name'] ?: $u['login'], array_filter(q('SELECT login, name, stages FROM users')->fetchAll(), fn($u) => in_array($st, user_stages($u), true))))) ?: 'администратор' ?>.</p>
      <?php else: ?>
        <?php if (WORK_STAGES[$st]['fields']): ?><div class="grid2"><?php foreach (WORK_STAGES[$st]['fields'] as $f) echo $field($f, true); ?></div><?php endif; ?>
        <?php if ($st === 2): ?><p class="mut" style="margin:0">Выдайте направление слева (одно или несколько), затем нажмите кнопку.</p><?php endif; ?>
        <?php if ($st === 4): ?><p class="mut" style="margin:0">Оформите протокол по каждому направлению слева, затем нажмите кнопку.</p><?php endif; ?>
        <?php if ($st === 6): ?><p class="mut" style="margin:0">Заполнять ничего не нужно, нажмите кнопку, когда сертификат распечатан.</p><?php endif; ?>
        <button class="btn pr big" type="submit" name="action" value="advance"><?= e(WORK_STAGES[$st]['done']) ?> →</button>
        <?php if (WORK_STAGES[$st]['fields']): ?><button class="btn" type="submit" name="action" value="save">Сохранить, не передавая дальше</button><?php endif; ?>
        <div class="next"><?= $st + 1 < 8 ? 'После нажатия заявка перейдёт на этап «' . e(WORK_STAGES[$st + 1]['name']) . '», и тем, кто его ведёт, придёт уведомление.' : 'После нажатия работа по заявке будет завершена.' ?></div>
      <?php endif; ?>
    </form>
    <?php if (!$isNew && $st > 1 && ($act || $isAdmin)): ?>
    <form method="post" class="card pad" style="display:grid;gap:10px">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>"><input type="hidden" name="action" value="back">
      <div class="fld"><label for="w_reason">Вернуть на этап «<?= e(WORK_STAGES[$st - 1]['name']) ?>»</label><input id="w_reason" name="reason" placeholder="причина, например: ошибка в номере"></div>
      <button class="btn" type="submit">← Вернуть</button>
    </form>
    <?php endif; ?>
  <?php else: ?>
    <div class="card pad"><h3 style="margin:0 0 6px">Работа завершена ✓</h3><p class="mut" style="margin:0"><?= $card['source'] === 'import' ? 'Заявка перенесена из старого журнала.' : 'Сертификат выдан' . (!empty($card['issued_date']) ? ' ' . e(ru_d($card['issued_date'])) : '') . '.' ?></p></div>
  <?php endif; ?>

    <?php if (!$isNew && is_expert($user)): ?>
    <form method="post" class="card pad etabox" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>"><input type="hidden" name="action" value="dates">
      <h3>Сроки <span class="mut">· эксперт</span></h3>
      <div class="fld"><label for="w_eta">Заявка будет готова примерно</label><input type="date" id="w_eta" name="eta_date" value="<?= e(substr((string)($card['eta_date'] ?? ''), 0, 10)) ?>">
        <div class="hint"><?= !empty($card['eta_by']) ? 'Поставил(а): ' . e($card['eta_by']) . '. ' : '' ?>Клиент увидит эту дату на странице статуса.</div></div>
      <?php if ($dirs): ?><div class="eta-dirs"><b>Срок продукции по направлениям</b>
        <?php foreach ($dirs as $d): ?><label><span>№ <?= e($d['rec_no']) ?><small><?= e(mb_strimwidth((string)$d['product'], 0, 40, '…')) ?></small></span><input type="date" name="due[<?= (int)$d['id'] ?>]" value="<?= e(substr((string)$d['due_date'], 0, 10)) ?>"></label><?php endforeach; ?>
      </div><?php else: ?><p class="mut" style="margin:0;font-size:13px">Срок продукции можно будет поставить, когда выдадут направление.</p><?php endif; ?>
      <button class="btn pr" type="submit">Сохранить сроки</button>
    </form>
    <?php endif; ?>
  <?php if (!$isNew): ?>
    <form method="post" class="card pad origbox <?= !empty($card['orig_at']) ? 'ok' : 'wait' ?>">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>"><input type="hidden" name="action" value="orig">
      <?php if (!empty($card['orig_at'])): ?>
        <h3>✓ Оригиналы получены</h3>
        <p class="mut">Заявка и договор подписаны, с печатью. Принял(а): <?= e($card['orig_by'] ?: '—') ?>, <?= e(date('d.m.Y', strtotime($card['orig_at']))) ?>.</p>
        <button class="btn sm" type="submit" name="on" value="">Снять отметку</button>
      <?php else: ?>
        <h3>Ждём подписанные оригиналы</h3>
        <p class="mut">Клиент должен привезти заявку и договор с подписью и печатью<?= $card['source'] === 'web' ? ' (заявка подана на сайте без подписи)' : '' ?>.</p>
        <button class="btn pr" type="submit" name="on" value="1">Оригиналы получены ✓</button>
      <?php endif; ?>
    </form>
    <?php $turl = track_url($card); $cph = preg_replace('/\D/', '', (string)$card['phone']); $cph = strlen($cph) === 9 ? '996' . $cph : (strlen($cph) === 10 && $cph[0] === '0' ? '996' . substr($cph, 1) : $cph);
      $cmail = $card['email'] ?: ($card['cert_request_id'] ? (string)q('SELECT email FROM cert_requests WHERE id = ?', [$card['cert_request_id']])->fetchColumn() : '');
      $wtext = 'Здравствуйте! Ход работы по вашей заявке' . ($card['app_no'] ? ' № ' . $card['app_no'] : '') . ' в НТЦ «Стройстандарт»: ' . $turl; ?>
    <div class="card pad trackbox">
      <h3>Клиент видит ход работы</h3>
      <p class="mut">Отправьте клиенту ссылку — он увидит этап заявки без звонков.<?= $cmail ? ' Письма о регистрации, готовом протоколе и сертификате уходят на ' . e($cmail) . ' сами.' : '' ?></p>
      <div class="tlink"><input id="tr_url" value="<?= e($turl) ?>" readonly onclick="this.select()"><button class="btn" type="button" onclick="var i=document.getElementById('tr_url');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent='Скопировано ✓'">Копировать</button></div>
      <div class="tbtns">
        <a class="btn wa" href="https://wa.me/<?= e($cph) ?>?text=<?= rawurlencode($wtext) ?>" target="_blank" rel="noopener">WhatsApp</a>
        <?php if ($cmail): ?><a class="btn" href="mailto:<?= e($cmail) ?>?subject=<?= rawurlencode('Заявка' . ($card['app_no'] ? ' № ' . $card['app_no'] : '') . ' — ход работы') ?>&amp;body=<?= rawurlencode($wtext) ?>">Письмо</a><?php endif; ?>
        <a class="btn" href="<?= e($turl) ?>" target="_blank" rel="noopener">Как видит клиент ↗</a>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($isAdmin && !$isNew): ?>
    <?php if (!$isNew): ?>
    <div class="card pad tl">
      <h3>История заявки</h3>
      <ol>
      <?php foreach (WORK_STAGES as $n => $s): if ($n === 8) continue;
        $cls = $st > $n ? 'd' : ($st === $n ? 'n' : 'f'); $ev = $events[$n] ?? []; ?>
        <li class="<?= $cls ?>" style="--c:<?= e($s['color']) ?>">
          <i><?= $cls === 'd' ? '✓' : $n ?></i>
          <div>
            <b><?= e($s['name']) ?></b>
            <?php if ($cls === 'd'): ?><small><?= isset($done[$n]) ? e(date('d.m.Y H:i', strtotime($done[$n]))) . ($doneBy[$n] ? ' · ' . e($doneBy[$n]) : '') : 'выполнено' ?></small>
            <?php elseif ($cls === 'n'): ?><small class="now"><?= $act ? 'сейчас у вас' : 'сейчас здесь' ?> · <?= stage_days($card['stage_since'] ?? null) ?: 'с сегодня' ?><?= stage_days($card['stage_since'] ?? null) ? ' дн.' : '' ?></small>
            <?php else: ?><small><?= $n === 7 ? 'выдаёт администратор' : 'впереди' ?></small><?php endif; ?>
            <?php foreach ($ev as $l): ?><p><?= nl2br(e($l['what'])) ?><span><?= e(date('d.m H:i', strtotime($l['at']))) ?> · <?= e($l['user_name']) ?></span></p><?php endforeach; ?>
          </div>
        </li>
      <?php endforeach; ?>
        <li class="<?= $st === 8 ? 'd' : 'f' ?>" style="--c:#34C759"><i><?= $st === 8 ? '✓' : '★' ?></i><div><b>Сертификат у клиента</b><small><?= $st === 8 ? (isset($done[7]) ? e(date('d.m.Y', strtotime($done[7]))) . ($doneBy[7] ? ' · выдал(а) ' . e($doneBy[7]) : '') : 'завершено') : 'финиш' ?></small>
          <?php foreach ($events[8] ?? [] as $l): ?><p><?= nl2br(e($l['what'])) ?><span><?= e(date('d.m H:i', strtotime($l['at']))) ?> · <?= e($l['user_name']) ?></span></p><?php endforeach; ?></div></li>
      </ol>
    </div>
    <?php endif; ?>
    <details class="card pad"><summary style="cursor:pointer;font-weight:700">Исправить данные (администратор)</summary>
      <form method="post" style="margin-top:14px;display:grid;gap:12px" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>"><input type="hidden" name="action" value="edit_all">
        <div class="fld"><label for="w_stage">Этап</label><select id="w_stage" name="stage"><?php foreach (WORK_STAGES as $n => $s): ?><option value="<?= $n ?>" <?= $n === $st ? 'selected' : '' ?>><?= $n < 8 ? $n . '. ' : '' ?><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="grid2"><?php foreach (WORK_FIELDS as $f => $x) if (!in_array($f, ['rec_no', 'dir_no', 'dir_date', 'qty', 'delivered_by', 'prot_no', 'prot_date'], true)) echo $field($f); ?></div>
        <button class="btn pr" type="submit">Сохранить исправления</button>
      </form>
      <form method="post" onsubmit="return confirm('Удалить заявку? Направления и протоколы останутся в своих журналах.')" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $wid ?>"><input type="hidden" name="action" value="delete"><button class="btn danger sm" type="submit">Удалить заявку</button></form>
    </details>
  <?php endif; ?>
  </div>
</div>
<datalist id="companies"><?php foreach ($companies as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?></datalist>
<datalist id="people"><?php foreach ($people as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?></datalist>
<?= journal_js('/admin/works.php', $wid, $year) ?>
<?php
    admin_footer();
    exit;
}

/* ---------- Таблица ---------- */
$years = array_map('intval', q('SELECT DISTINCT year FROM works ORDER BY year DESC')->fetchAll(PDO::FETCH_COLUMN));
if (!in_array((int)date('Y'), $years, true)) array_unshift($years, (int)date('Y'));
$year = (int)($_GET['year'] ?? 0) ?: (int)date('Y');
$defaultView = is_staff($user) && $myStages ? 'my' : 'all';
$view = (string)($_GET['v'] ?? $defaultView);
$qs = trim((string)($_GET['q'] ?? ''));
$today = date('Y-m-d');

$where = ['year = ?']; $args = [$year];
if ($qs !== '') {
    $cols = ['app_no', 'company', 'product', 'volume', 'executor', 'cert_no', 'note'];
    $or = array_map(fn($c) => "$c LIKE ?", $cols);
    $or[] = 'id IN (SELECT work_id FROM samples WHERE rec_no LIKE ?)';
    $or[] = 'id IN (SELECT work_id FROM protocols WHERE prot_no LIKE ?)';
    $where[] = '(' . implode(' OR ', $or) . ')';
    foreach ($cols as $c) $args[] = "%$qs%";
    $args[] = "%$qs%"; $args[] = "%$qs%";
}
$wh = implode(' AND ', $where);
$cnt = ['my' => 0, 'active' => 0, 'late' => 0, 'all' => 0];
$byStage = array_fill_keys(array_keys(WORK_STAGES), 0);
foreach (q("SELECT stage, (CASE WHEN due_date IS NOT NULL AND due_date < ? AND stage < 8 THEN 1 ELSE 0 END) AS late, COUNT(*) AS n FROM works WHERE $wh GROUP BY stage, late", [$today, ...$args])->fetchAll() as $c) {
    $n = (int)$c['n']; $s = (int)$c['stage'];
    $byStage[$s] += $n; $cnt['all'] += $n;
    if ($s < 8) $cnt['active'] += $n;
    if ((int)$c['late']) $cnt['late'] += $n;
    if ($s < 8 && (in_array($s, $myStages, true) || (!is_staff($user) && !$myStages && $s === 1))) $cnt['my'] += $n;
}
if ($view === 'my') { $ms = $myStages ?: (is_staff($user) ? [0] : [1]); $where[] = 'stage IN (' . implode(',', array_map('intval', $ms)) . ')'; }
elseif ($view === 'active') $where[] = 'stage < 8';
elseif ($view === 'noeta') $where[] = 'stage BETWEEN 1 AND 4 AND eta_date IS NULL';
elseif ($view === 'late') { $where[] = 'due_date IS NOT NULL AND due_date < ? AND stage < 8'; $args[] = $today; }
elseif (preg_match('/^s(\d)$/', $view, $m)) { $where[] = 'stage = ?'; $args[] = (int)$m[1]; }

$sort = (string)($_GET['s'] ?? 'no');
$dir = ($_GET['d'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$order = match ($sort) {
    'date' => "app_date $dir, " . num_order('app_no', $dir) . ", id $dir",
    'due'  => "(due_date IS NULL), due_date $dir, id $dir",
    default => "(app_no IS NULL OR app_no = '') DESC, " . num_order('app_no', $dir) . ", app_date $dir, id $dir",
};
$rows = q('SELECT * FROM works WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT 3000", $args)->fetchAll();
$dirMap = []; $protMap = []; $certMap = [];
if ($rows) {
    $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
    foreach (q("SELECT id, work_id, rec_no FROM samples WHERE work_id IN ($ids) ORDER BY " . num_order('rec_no'))->fetchAll() as $x) $dirMap[(int)$x['work_id']][(int)$x['id']] = $x['rec_no'];
    foreach (q("SELECT id, work_id, prot_no, cert_no FROM protocols WHERE work_id IN ($ids) ORDER BY " . num_order('prot_no'))->fetchAll() as $x) {
        $protMap[(int)$x['work_id']][(int)$x['id']] = preg_replace('/\D.*$/u', '', (string)$x['prot_no']) ?: $x['prot_no'];
        if ($x['cert_no']) $certMap[(int)$x['work_id']] ??= $x['cert_no'];
    }
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zhurnal-zayavok-' . $year . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['№', 'Дата регистрации', 'Заявитель', 'Наименование продукции', 'Объём продукции', 'Исполнитель', 'Вид', 'Схема', '№ направлений', '№ протоколов',
        '№ сертификата', 'Дата сертификата', 'Действует до', 'Выдан', 'Этап', 'Срок'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [$r['app_no'], ru_d($r['app_date']), $r['company'], $r['product'], $r['volume'], $r['executor'], $r['kind'], $r['scheme'],
            implode(', ', $dirMap[(int)$r['id']] ?? []), implode(', ', $protMap[(int)$r['id']] ?? []), $r['cert_no'], ru_d($r['cert_date']), ru_d($r['cert_valid']), ru_d($r['issued_date']),
            WORK_STAGES[(int)$r['stage']]['name'], ru_d($r['due_date'])], ';');
    }
    exit;
}

$link = fn(array $set) => $base . '?' . http_build_query(array_filter(array_merge(['year' => $year, 'v' => $view, 'q' => $qs, 's' => $_GET['s'] ?? '', 'd' => $_GET['d'] ?? ''], $set), fn($x) => $x !== '' && $x !== null));
$th = function (string $key, string $label) use ($link) {
    $cur = ($_GET['s'] ?? 'no') === $key; $desc = ($_GET['d'] ?? 'asc') === 'desc';
    return '<a class="sort' . ($cur ? ' on' : '') . '" href="' . e($link(['s' => $key, 'd' => $cur && !$desc ? 'desc' : 'asc'])) . '">' . e($label) . ($cur ? ($desc ? ' ↓' : ' ↑') : '') . '</a>';
};
$chips = fn(array $list, string $c = '') => $list ? implode('', array_map(fn($id, $x) => '<a class="chipn ' . $c . '" href="/admin/' . ($c === 'p' ? 'protocols' : 'samples') . '.php?id=' . $id . '" onclick="event.stopPropagation()" title="Открыть">' . e($x) . '</a>', array_keys($list), $list)) : '<span class="mut">—</span>';

admin_header('Журнал заявок', 'works', $user);
?>
<?= journal_tabs('works', $year) ?>
<div class="ph">
  <div><h1>Журнал заявок</h1><div class="sub">Регистрация заявок на сертификацию · <?= $year ?> год<?= $myStages ? ' · ваши этапы: ' . e(implode(', ', array_map(fn($s) => WORK_STAGES[$s]['name'], $myStages))) : '' ?></div></div>
  <div class="act"><?php if ($isAdmin): ?><a class="btn" href="/admin/journal-import.php?t=works">Перенести из Google Таблицы</a><?php endif; ?><a class="btn" href="<?= e($link(['export' => 'csv'])) ?>">Excel ↓</a><?php if (can_act($user, 1)): ?><a class="btn pr" href="<?= e($base) ?>?new=1">+ Зарегистрировать заявку</a><?php endif; ?></div>
</div>
<div class="tabs">
  <?php if ($myStages || !is_staff($user)): ?><a href="<?= e($link(['v' => 'my'])) ?>" class="<?= $view === 'my' ? 'on' : '' ?>"><?= $myStages ? 'Ждут меня' : 'Новые' ?> <em><?= $cnt['my'] ?></em></a><?php endif; ?>
  <a href="<?= e($link(['v' => 'active'])) ?>" class="<?= $view === 'active' ? 'on' : '' ?>">В работе <em><?= $cnt['active'] ?></em></a>
  <a href="<?= e($link(['v' => 'late'])) ?>" class="<?= $view === 'late' ? 'on' : '' ?>"><i style="background:var(--red)"></i>Просрочено <em><?= $cnt['late'] ?></em></a>
  <a href="<?= e($link(['v' => 'all'])) ?>" class="<?= $view === 'all' ? 'on' : '' ?>">Все <em><?= $cnt['all'] ?></em></a>
</div>
<div class="stagebar">
  <?php foreach (WORK_STAGES as $n => $s): ?><a href="<?= e($link(['v' => 's' . $n])) ?>" class="<?= $view === 's' . $n ? 'on' : '' ?><?= in_array($n, $myStages, true) ? ' mine' : '' ?>"><i style="background:<?= $s['color'] ?>"></i><span><?= $n < 8 ? $n . '. ' : '' ?><?= e($s['name']) ?></span><em><?= $byStage[$n] ?></em></a><?php endforeach; ?>
</div>
<?= next_numbers_panel() ?>
<form class="tools" method="get">
  <input type="hidden" name="v" value="<?= e($view) ?>">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Поиск: № заявки, заявитель, продукция, исполнитель, № направления, протокола, сертификата…">
  <select name="year" onchange="this.form.submit()"><?php foreach ($years as $yy): ?><option <?= $yy === $year ? 'selected' : '' ?>><?= $yy ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">Найти</button>
</form>

<div class="tbl journal works">
<?php if (!$rows): ?>
  <div class="empty"><?= $view === 'my' ? 'Сейчас на ваших этапах ничего нет.' : 'Заявок не найдено.' ?></div>
<?php else: ?>
  <table>
    <thead><tr><th><?= $th('no', '№') ?></th><th><?= $th('date', 'Дата регистрации') ?></th><th>Заявитель</th><th>Наименование продукции</th><th>Объём</th><th>Исполнитель</th><th>Направления</th><th>Протоколы</th><th>Сертификат</th><th>Этап</th><th><?= $th('due', 'Срок') ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $s = (int)$r['stage']; $u = $base . '?id=' . (int)$r['id']; $late = $s < 8 && $r['due_date'] && $r['due_date'] < $today; $soon = $s < 8 && $r['due_date'] && !$late && $r['due_date'] <= date('Y-m-d', strtotime('+2 days')); $mine = $s < 8 && in_array($s, $myStages, true); ?>
      <tr class="click<?= $late ? ' late' : '' ?><?= $s === 1 ? ' is-new' : '' ?><?= $mine ? ' mine' : '' ?>" onclick="location.href='<?= e($u) ?>'">
        <td><a class="t no" href="<?= e($u) ?>"><?= $r['app_no'] ? e($r['app_no']) : '—' ?></a><?= $r['source'] === 'web' ? '<small class="web">с сайта</small>' : '' ?></td>
        <td class="mut"><?= e(ru_d($r['app_date'])) ?></td>
        <td class="co"><b><?= e($r['company'] ?: '—') ?></b><?= $r['kind'] === 'Добровольная' ? '<span class="tag">Добровольная</span>' : '' ?></td>
        <td class="pr"><?= e(mb_strimwidth((string)$r['product'], 0, 110, '…')) ?></td>
        <td class="sm"><?= e(mb_strimwidth((string)($r['volume'] ?: '—'), 0, 40, '…')) ?></td>
        <td class="sm"><?= e($r['executor'] ?: '—') ?></td>
        <td class="chips"><?= $chips($dirMap[(int)$r['id']] ?? []) ?></td>
        <td class="chips"><?= $chips($protMap[(int)$r['id']] ?? [], 'p') ?></td>
        <td class="num"><?= $r['cert_no'] ? e($r['cert_no']) . '<small>' . e(ru_d($r['cert_date'])) . '</small>' : (isset($certMap[(int)$r['id']]) ? e($certMap[(int)$r['id']]) . '<small>из журнала протоколов</small>' : '<span class="mut">—</span>') ?></td>
        <td><?= work_stage_pill($s) ?><?php if ($s < 8 && $s > 1): $dd = stage_days($r['stage_since']); ?><small class="mut"><?= $dd === 0 ? 'сегодня' : $dd . ' ' . plural($dd, 'день', 'дня', 'дней') ?></small><?php endif; ?><?php if ($s < 8 && empty($r['orig_at']) && $r['source'] !== 'import'): ?><small class="noorig" title="Подписанные заявка и договор с печатью ещё не получены">нет оригиналов</small><?php endif; ?></td>
        <td class="due<?= $late ? ' r' : ($soon ? ' y' : '') ?>"><?= $s === 8 ? ($r['issued_date'] ? '✓ ' . e(ru_d($r['issued_date'])) : '✓') : ($r['due_date'] ? e(ru_d($r['due_date'])) . ($late ? '<small>просрочено</small>' : '') : '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php admin_footer();
