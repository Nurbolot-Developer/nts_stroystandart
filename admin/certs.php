<?php
/**
 * Сертификаты по этапам: протокол пришёл → готовится → на печати → готов к выдаче → выдан.
 * Печатает сотрудник (этап 6), выдаёт клиенту только администратор (этап 7).
 * Кнопки отправляют форму в admin/works.php (action=advance) — вся логика этапов там.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/tracking.php';
$user = require_admin(true);
$isAdmin = !is_staff($user);
$base = '/admin/certs.php';

// администратор назначает дату выдачи (клиент видит её на странице статуса)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    if (!$isAdmin) { http_response_code(403); exit('Дату выдачи назначает администратор.'); }
    $id = (int)($_POST['id'] ?? 0);
    $w = q('SELECT * FROM works WHERE id = ?', [$id])->fetch();
    if ($w && ($_POST['action'] ?? '') === 'plan') {
        $d = parse_ru_date((string)($_POST['issue_plan'] ?? '')) ?: null;
        q('UPDATE works SET issue_plan = ?, updated_at = ? WHERE id = ?', [$d, now(), $id]);
        work_log($id, (string)($user['name'] ?: $user['login']), $d ? 'Назначена дата выдачи сертификата: ' . ru_d($d) : 'Снята дата выдачи сертификата');
        if ($d) {   // клиенту: колокольчик в кабинете и письмо
            $txt = 'Сертификат' . ($w['cert_no'] ? ' № ' . $w['cert_no'] : '') . ' по заявке' . ($w['app_no'] ? ' № ' . $w['app_no'] : '') . ' можно забрать ' . ru_d($d) . '. Адрес: ' . setting('address') . '.';
            client_notice($w, $txt);
            $to = trim((string)$w['email']) ?: (string)q('SELECT email FROM cert_requests WHERE id = ?', [(int)$w['cert_request_id']])->fetchColumn();
            if ($to) staff_mail($to, 'Дата выдачи сертификата', "Здравствуйте!\n\n$txt\n\nСледить за заявкой: " . track_url($w) . "\nТелефон: " . setting('phone'));
        }
        flash($d ? 'Дата выдачи: ' . ru_d($d) : 'Дата выдачи снята');
    }
    $ret = (string)($_POST['return'] ?? '');
    redirect(str_starts_with($ret, '/admin/certs.php') ? $ret : $base);
}

const CERT_FLOW = [
    'all'    => [0, 'Все в работе', 'Оформление, печать и выдача — одним списком', '#007AFF'],
    'prep'   => [5, 'Готовится', 'Протокол пришёл — оформить сертификат', '#F47B20'],
    'print'  => [6, 'На печати', 'Оформлен — распечатать', '#AF52DE'],
    'ready'  => [7, 'Готов к выдаче', 'Распечатан — выдать клиенту', '#34C759'],
    'issued' => [8, 'Выданы', 'Выданы клиентам', '#8E8E93'],
];

$year = (int)($_GET['year'] ?? date('Y')) ?: (int)date('Y');
$counts = [];
foreach (CERT_FLOW as $k => [$st]) {
    if ($st === 0) { $counts[$k] = (int)q('SELECT COUNT(*) FROM works WHERE stage BETWEEN 5 AND 7')->fetchColumn(); continue; }
    $counts[$k] = (int)($st === 8
        ? q("SELECT COUNT(*) FROM works WHERE stage = 8 AND cert_no IS NOT NULL AND cert_no <> '' AND year = ?", [$year])->fetchColumn()
        : q('SELECT COUNT(*) FROM works WHERE stage = ?', [$st])->fetchColumn());
}
$tab = (string)($_GET['t'] ?? '');
if (!isset(CERT_FLOW[$tab])) {                       // открыть то, что ждёт именно этого человека
    $tab = 'prep';
    if ($isAdmin) $tab = 'all';
    elseif (can_act($user, 6) && $counts['print'] && (!can_act($user, 5) || !$counts['prep'])) $tab = 'print';
}
[$stage, $title, $hint, $color] = CERT_FLOW[$tab];
$here = $base . '?t=' . $tab . ($tab === 'issued' ? '&year=' . $year : '');

$rows = $stage === 0
    ? q('SELECT * FROM works WHERE stage BETWEEN 5 AND 7 ORDER BY ' . num_order('cert_no') . ', cert_date, ' . num_order('app_no') . ', id')->fetchAll()
    : ($stage === 8
    ? q("SELECT * FROM works WHERE stage = 8 AND cert_no IS NOT NULL AND cert_no <> '' AND year = ? ORDER BY " . num_order('cert_no') . ', cert_date, id', [$year])->fetchAll()
    : q('SELECT * FROM works WHERE stage = ? ORDER BY ' . ($stage === 5 ? num_order('app_no') . ', app_date' : num_order('cert_no') . ', cert_date') . ', id', [$stage])->fetchAll());

$prots = []; $dirs = [];
if ($rows) {
    $ids = array_map('intval', array_column($rows, 'id'));
    foreach (q('SELECT id, work_id, rec_no, rec_date, product, qty, due_date FROM samples WHERE work_id IN (' . implode(',', $ids) . ') ORDER BY ' . num_order('rec_no'))->fetchAll() as $d) $dirs[(int)$d['work_id']][] = $d;
    foreach (q('SELECT work_id, prot_no, prot_date, author FROM protocols WHERE work_id IN (' . implode(',', $ids) . ') ORDER BY ' . num_order('prot_no'))->fetchAll() as $p) $prots[(int)$p['work_id']][] = $p;
}
$years = q('SELECT DISTINCT year FROM works WHERE stage = 8 ORDER BY year DESC')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($year, array_map('intval', $years), true)) array_unshift($years, $year);

$hidden = fn(array $w) => csrf_field() . '<input type="hidden" name="id" value="' . (int)$w['id'] . '"><input type="hidden" name="action" value="advance"><input type="hidden" name="return" value="' . e($here) . '">';
$card = fn(array $w, string $txt) => '<a class="xl" href="/admin/works.php?id=' . (int)$w['id'] . '">' . e($txt) . '</a>';
$protList = function (array $w) use ($prots): string {
    $p = $prots[(int)$w['id']] ?? [];
    if (!$p) return '<span class="mut">—</span>';
    return implode('<br>', array_map(fn($r) => '№ ' . e($r['prot_no']) . ($r['prot_date'] ? ' <small class="mut">от ' . e(ru_d($r['prot_date'])) . '</small>' : ''), $p));
};
// все данные заявки — для печати сертификата (ИНН не показываем)
$data = function (array $w) use ($prots, $dirs): string {
    $row = fn(string $k, ?string $v) => $v !== null && trim($v) !== '' ? '<dt>' . e($k) . '</dt><dd>' . nl2br(e($v)) . '</dd>' : '';
    $h = '<details class="cf-data"><summary>Все данные заявки</summary><dl>'
        . $row('Заявка', ($w['app_no'] ? '№ ' . $w['app_no'] : '') . ($w['app_date'] ? ' от ' . ru_d($w['app_date']) : ''))
        . $row('Заявитель', $w['company']) . $row('Телефон', $w['phone']) . $row('Email', $w['email'])
        . $row('Продукция', $w['product']) . $row('Объём', $w['volume']) . $row('Вид', $w['kind'])
        . $row('Схема', $w['scheme']) . $row('Исполнитель', $w['executor'])
        . $row('Испытания', trim(ru_d($w['test_from']) . ' – ' . ru_d($w['test_to']), ' –'))
        . $row('Сертификат', ($w['cert_no'] ? '№ ' . $w['cert_no'] : '') . ($w['cert_date'] ? ' от ' . ru_d($w['cert_date']) : '') . ($w['cert_valid'] ? ', действует до ' . ru_d($w['cert_valid']) : ''));
    $ds = $dirs[(int)$w['id']] ?? [];
    if ($ds) $h .= $row('Направления', implode("\n", array_map(fn($d) => '№ ' . $d['rec_no'] . ' от ' . ru_d($d['rec_date']) . ($d['qty'] ? ', ' . $d['qty'] : '') . ($d['product'] && $d['product'] !== $w['product'] ? ' — ' . $d['product'] : ''), $ds)));
    $ps = $prots[(int)$w['id']] ?? [];
    if ($ps) $h .= $row('Протоколы', implode("\n", array_map(fn($p) => '№ ' . $p['prot_no'] . ($p['prot_date'] ? ' от ' . ru_d($p['prot_date']) : '') . ($p['author'] ? ' · ' . $p['author'] : ''), $ps)));
    $h .= $row('Примечание', $w['note']);
    return $h . '</dl><a class="xl" href="/admin/works.php?id=' . (int)$w['id'] . '">Открыть карточку заявки →</a></details>';
};
$printed = fn(array $w) => (int)$w['stage'] >= 7 || !empty($w['printed_at'])
    ? '<span class="cf-ok">✓ распечатан</span>' . ($w['printed_by'] ? '<small>' . e($w['printed_by']) . ($w['printed_at'] ? ', ' . e(date('d.m H:i', strtotime($w['printed_at']))) : '') . '</small>' : '')
    : ((int)$w['stage'] === 6 ? '<span class="cf-warn">✗ ещё не распечатан</span><small>ждёт печати</small>' : '<span class="mut">ещё оформляется</span>');
$planForm = function (array $w) use ($isAdmin, $here): string {
    $v = e(substr((string)($w['issue_plan'] ?? ''), 0, 10));
    if (!$isAdmin) return $v ? '<b>' . e(ru_d($w['issue_plan'])) . '</b>' : '<span class="mut">не назначена</span>';
    return '<form method="post" class="cf-plan">' . csrf_field() . '<input type="hidden" name="action" value="plan"><input type="hidden" name="id" value="' . (int)$w['id'] . '"><input type="hidden" name="return" value="' . e($here) . '">'
        . '<input type="date" name="issue_plan" value="' . $v . '" aria-label="Дата выдачи" onchange="this.form.submit()"></form>';
};

$wait = function (array $w): string {
    $d = stage_days($w['stage_since']);
    return '<span class="cf-wait' . ($d >= 3 ? ' late' : '') . '">' . ($d === 0 ? 'сегодня' : $d . ' дн.') . '</span>';
};

admin_header('Сертификаты', 'certs', $user);
?>
<?= journal_tabs('certs', $year) ?>
<div class="ph">
  <div><h1>Сертификаты</h1><div class="sub">Протокол пришёл → сертификат готовится → распечатан → выдан клиенту</div></div>
</div>

<?php if ($isAdmin || can_act($user, 6)): ?><a class="cf-all<?= $tab === 'all' ? ' on' : '' ?>" href="<?= e($base . '?t=all') ?>">☰ Все в работе — распечатан или нет, даты выдачи <em><?= $counts['all'] ?></em></a><?php endif; ?>
<nav class="cf-flow" aria-label="Этапы сертификата">
<?php $i = 0; foreach (CERT_FLOW as $k => [$st, $l, $h, $c]): if ($k === 'all') continue; $i++; ?>
  <a href="<?= e($base . '?t=' . $k . ($k === 'issued' ? '&year=' . $year : '')) ?>" class="<?= $k === $tab ? 'on' : '' ?>" style="--c:<?= $c ?>">
    <span class="cf-n"><?= $i ?></span>
    <span class="cf-t"><b><?= e($l) ?></b><small><?= e($st === 6 ? 'печатает сотрудник' : ($st === 7 ? 'выдаёт администратор' : $h)) ?></small></span>
    <em><?= $counts[$k] ?></em>
  </a>
<?php endforeach; ?>
</nav>

<div class="cf-head">
  <div><b style="color:<?= $color ?>">●</b> <?= e($hint) ?></div>
  <?php if ($tab === 'issued'): ?>
  <form method="get"><input type="hidden" name="t" value="issued"><select name="year" class="cf-year" onchange="this.form.submit()"><?php foreach ($years as $yy): ?><option <?= (int)$yy === $year ? 'selected' : '' ?>><?= (int)$yy ?></option><?php endforeach; ?></select></form>
  <?php elseif ($tab === 'ready' && !$isAdmin): ?><span class="mut">Выдаёт сертификат администратор</span>
  <?php elseif ($stage && !can_act($user, $stage)): ?><span class="mut">Этот этап ведёт другой сотрудник — здесь только просмотр</span><?php endif; ?>
</div>

<div class="tbl journal cf-tbl">
<?php if (!$rows): ?>
  <div class="empty"><?= e([
      'all' => 'Сейчас нет сертификатов в работе.',
      'prep' => 'Сейчас нет сертификатов на оформлении. Они появятся здесь, когда по заявке будут готовы протоколы.',
      'print' => 'Нечего печатать — все оформленные сертификаты уже распечатаны.',
      'ready' => 'Нет сертификатов, ожидающих выдачи.',
      'issued' => 'За ' . $year . ' год выданных сертификатов пока нет.'][$tab]) ?></div>
<?php else: ?>
  <table>
<?php if ($tab === 'all'): ?>
    <thead><tr><th>№ сертификата · заявка</th><th>Компания · продукция</th><th>Этап</th><th>Печать</th><th>Дата выдачи<?= $isAdmin ? ' <small class="mut">(клиент увидит)</small>' : '' ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $w): $s = (int)$w['stage']; ?>
      <tr>
        <td class="num"><?= $w['cert_no'] ? '<b>' . e($w['cert_no']) . '</b>' : '<span class="mut">№ ещё нет</span>' ?><small><?= $card($w, 'заявка № ' . $w['app_no']) ?></small></td>
        <td class="co"><b><?= e($w['company'] ?: '—') ?></b><small><?= e(mb_strimwidth((string)$w['product'], 0, 80, '…')) ?></small><?= $data($w) ?></td>
        <td><span class="td-st" style="--c:<?= e(WORK_STAGES[$s]['color']) ?>"><?= e(WORK_STAGES[$s]['name']) ?></span><small><?= $wait($w) ?></small></td>
        <td class="sm cf-pr"><?= $printed($w) ?></td>
        <td><?= $planForm($w) ?></td>
        <td><?php if ($s === 7 && $isAdmin): ?><a class="btn pr" href="<?= e($base . '?t=ready') ?>">Выдать →</a><?php elseif ($s === 6 && can_act($user, 6)): ?><form method="post" action="/admin/works.php" class="cf-one"><?= $hidden($w) ?><button class="btn pr" type="submit">Распечатан ✓</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
<?php elseif ($tab === 'prep'): ?>
    <thead><tr><th>№ заявки</th><th>Компания · продукция</th><th>Протоколы</th><th>Срок выдачи</th><th>Ждёт</th><th>Оформить сертификат</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $w): $fid = 'c' . (int)$w['id']; ?>
      <tr>
        <td class="num"><?= $card($w, '№ ' . $w['app_no']) ?><small><?= e(ru_d($w['app_date'])) ?></small></td>
        <td class="co"><b><?= e($w['company'] ?: '—') ?></b><small><?= e(mb_strimwidth((string)$w['product'], 0, 90, '…')) ?></small></td>
        <td class="num"><?= $protList($w) ?></td>
        <td class="mut"><?= e(ru_d($w['due_date']) ?: '—') ?></td>
        <td><?= $wait($w) ?></td>
        <td>
        <?php if (can_act($user, 5)): ?>
          <form method="post" action="/admin/works.php" class="cf-form">
            <?= $hidden($w) ?>
            <label>№ сертификата<input id="<?= $fid ?>" name="cert_no" value="<?= e($w['cert_no']) ?>" placeholder="нажмите «Взять №»" required></label>
            <?= take_button('cert_no', $fid) ?>
            <label>Дата<input type="date" name="cert_date" value="<?= e($w['cert_date'] ?: date('Y-m-d')) ?>" required></label>
            <label>Действует до<input type="date" name="cert_valid" value="<?= e($w['cert_valid']) ?>"></label>
            <button class="btn pr" type="submit">Передать на печать →</button>
          </form>
        <?php else: ?><span class="mut">ведёт другой сотрудник</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
<?php elseif ($tab === 'print'): ?>
    <thead><tr><th>№ сертификата</th><th>Компания · продукция</th><th>Заявка · протоколы</th><th>Действует до</th><th>Ждёт печати</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $w): ?>
      <tr>
        <td class="num"><b><?= e($w['cert_no']) ?></b><small>от <?= e(ru_d($w['cert_date'])) ?></small></td>
        <td class="co"><b><?= e($w['company'] ?: '—') ?></b><small><?= e(mb_strimwidth((string)$w['product'], 0, 90, '…')) ?></small><?= $data($w) ?></td>
        <td class="num"><?= $card($w, 'Заявка № ' . $w['app_no']) ?><small><?= $protList($w) ?></small></td>
        <td class="mut"><?= e(ru_d($w['cert_valid']) ?: '—') ?></td>
        <td><?= $wait($w) ?></td>
        <td><?php if (can_act($user, 6)): ?><form method="post" action="/admin/works.php" class="cf-one"><?= $hidden($w) ?><button class="btn pr" type="submit">🖨 Распечатан — готов к выдаче</button></form><?php else: ?><span class="mut">ждёт печати</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
<?php elseif ($tab === 'ready'): ?>
    <thead><tr><th>№ сертификата</th><th>Компания · телефон</th><th>Печать</th><th>Оригиналы заявки</th><th>Ждёт выдачи</th><th>Выдача</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $w): ?>
      <tr>
        <td class="num"><b><?= e($w['cert_no']) ?></b><small>от <?= e(ru_d($w['cert_date'])) ?> · <?= $card($w, 'заявка № ' . $w['app_no']) ?></small></td>
        <td class="co"><b><?= e($w['company'] ?: '—') ?></b><small><?= e($w['phone'] ?: '') ?></small><?= $data($w) ?></td>
        <td class="sm cf-pr"><?= $printed($w) ?></td>
        <td><?= !empty($w['orig_at']) || $w['source'] === 'import' ? '<span class="cf-ok">✓ получены</span>' : '<span class="cf-warn">нет — взять при выдаче</span>' ?></td>
        <td><?= $wait($w) ?></td>
        <td>
        <?php if ($isAdmin): ?>
          <form method="post" action="/admin/works.php" class="cf-form">
            <?= $hidden($w) ?>
            <label>Кому выдан (Ф.И.О., доверенность)<input name="issued_to" value="<?= e($w['issued_to']) ?>" placeholder="Иванов И. И., дов. № 12"></label>
            <label>Дата выдачи<input type="date" name="issued_date" value="<?= e($w['issued_date'] ?: (substr((string)($w['issue_plan'] ?? ''), 0, 10) ?: date('Y-m-d'))) ?>" required></label>
            <button class="btn pr cf-give" type="submit">✓ Выдан клиенту</button>
          </form>
        <?php else: ?><span class="mut">выдаёт администратор</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
<?php else: ?>
    <thead><tr><th>№ сертификата</th><th>Компания · продукция</th><th>Действует до</th><th>Распечатал</th><th>Выдан</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $w): ?>
      <tr class="click" onclick="location.href='/admin/works.php?id=<?= (int)$w['id'] ?>'">
        <td class="num"><b><?= e($w['cert_no']) ?></b><small>от <?= e(ru_d($w['cert_date'])) ?></small></td>
        <td class="co"><b><?= e($w['company'] ?: '—') ?></b><small><?= e(mb_strimwidth((string)$w['product'], 0, 90, '…')) ?></small></td>
        <td class="mut"><?= e(ru_d($w['cert_valid']) ?: '—') ?></td>
        <td class="sm"><?= e($w['printed_by'] ?: '—') ?></td>
        <td class="sm"><?= e(ru_d($w['issued_date']) ?: '—') ?><?= $w['issued_to'] ? '<small>' . e($w['issued_to']) . '</small>' : '' ?><?= $w['issued_by'] ? '<small class="mut">выдал(а): ' . e($w['issued_by']) . '</small>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
<?php endif; ?>
  </table>
<?php endif; ?>
</div>
<?= journal_js('/admin/works.php', 0, (int)date('Y')) ?>
<?php admin_footer();
