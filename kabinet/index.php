<?php
/**
 * Личный кабинет клиента: мои заявки с этапами, готовые сертификаты, сроки действия.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/front.php';
require __DIR__ . '/../includes/client.php';
$c = require_client();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'resend') {
    check_csrf();
    if (!$c['email_ok_at'] && rate_ok('client-resend', 3)) client_send_confirm($c);
    flash('Письмо для подтверждения отправлено на ' . $c['email']);
    redirect('/kabinet/');
}

$items = client_items($c);
$active = []; $finished = [];
foreach ($items as $it) ((int)($it['w']['stage'] ?? 0) >= 8 ? $finished[] = $it : $active[] = $it);
$ready = array_filter($active, fn($it) => (int)($it['w']['stage'] ?? 0) === 7);
$today = date('Y-m-d');
$soonEnd = array_filter($finished, fn($it) => !empty($it['w']['cert_valid']) && $it['w']['cert_valid'] >= $today && $it['w']['cert_valid'] <= date('Y-m-d', strtotime('+90 days')));
$msg = flash();

/** Одна заявка: этап, полоса, сроки. */
function kab_card(array $it): string
{
    [$w, $r] = [$it['w'], $it['c']];
    $steps = client_steps($w, $r);
    $cur = 0;
    foreach ($steps as $i => $s) if ($s[3] !== 'wait') $cur = $i;
    $st = (int)($w['stage'] ?? 0);
    $no = $w && $w['app_no'] ? 'Заявка № ' . $w['app_no'] . ($w['app_date'] ? ' от ' . date('d.m.Y', strtotime($w['app_date'])) : '') : 'Онлайн-заявка от ' . date('d.m.Y', strtotime((string)($r['created_at'] ?? $w['created_at'] ?? 'now')));
    $prod = (string)($w['product'] ?? ($r['product'] ?? ''));
    $when = '';
    if ($st === 7) $when = '<span class="kab-chip ok">Готов к выдаче' . (!empty($w['issue_plan']) ? ' · забрать ' . e(date('d.m.Y', strtotime($w['issue_plan']))) : '') . '</span>';
    elseif ($st >= 5 && !empty($w['issue_plan'])) $when = '<span class="kab-chip">Выдача ' . e(date('d.m.Y', strtotime($w['issue_plan']))) . '</span>';
    elseif ($st < 8 && ($d = $w['eta_date'] ?? null ?: ($w['due_date'] ?? null))) $when = '<span class="kab-chip">Готово примерно ' . e(date('d.m.Y', strtotime($d))) . '</span>';
    if ($st >= 8 && !empty($w['cert_no'])) $when = '<span class="kab-chip done">Сертификат № ' . e($w['cert_no']) . (!empty($w['cert_valid']) ? ' · до ' . e(date('d.m.Y', strtotime($w['cert_valid']))) : '') . '</span>';
    $orig = $w && empty($w['orig_at']) && $st > 0 && $st < 8 && ($w['source'] ?? '') === 'web';
    $link = $w ? track_url($w) : '/status.php?t=' . rawurlencode((string)$r['token']);
    $h = '<article class="kab-card' . ($st === 7 ? ' is-ready' : '') . '">'
        . '<div class="kab-top"><div><b>' . e($no) . '</b><small>' . e(mb_strimwidth($prod, 0, 140, '…')) . '</small></div>' . $when . '</div>'
        . '<div class="kab-step"><span class="kab-dot">' . ($st >= 8 ? '✓' : $cur + 1) . '</span><div><b>' . e($steps[$cur][0]) . '</b><small>' . e($steps[$cur][1]) . '</small></div></div>'
        . '<div class="kab-bar"><i style="width:' . round($cur * 100 / (count($steps) - 1)) . '%"></i></div>'
        . '<ol class="kab-mini">';
    foreach ($steps as $i => $s) $h .= '<li class="' . $s[3] . '" title="' . e($s[0]) . '"></li>';
    $h .= '</ol><div class="kab-foot">'
        . ($orig ? '<span class="kab-warn">Привезите подписанные заявку и договор с печатью</span>' : '<span></span>')
        . '<a href="' . e($link) . '">Подробнее →</a></div></article>';
    return $h;
}

site_header(['title' => 'Личный кабинет', 'noindex' => true]);
?>
<main class="kab">
  <div class="wrap">
    <div class="kab-head">
      <div><div class="eyebrow">Личный кабинет</div><h1><?= e($c['company'] ?: $c['email']) ?></h1>
        <p class="kab-lead"><?= e(implode(' · ', array_filter([$c['name'], $c['phone'], $c['email']]))) ?></p></div>
    </div>
    <?= kab_nav('index', $c) ?>
    <?php if ($msg): ?><div class="kab-ok"><?= e($msg) ?></div><?php endif; ?>
    <?php if (!$c['email_ok_at']): ?>
      <form method="post" class="kab-note"><?= csrf_field() ?><input type="hidden" name="action" value="resend">
        <span><b>Подтвердите почту.</b> Мы отправили письмо на <?= e($c['email']) ?>. После подтверждения здесь появятся и прежние заявки, поданные с этой почты.</span>
        <button class="btn btn-l" type="submit">Отправить ещё раз</button></form>
    <?php endif; ?>

    <?php if ($ready): ?>
      <div class="kab-ready">🎉 <b>Сертификат готов к выдаче<?= count($ready) > 1 ? ' (' . count($ready) . ')' : '' ?>.</b> Забрать можно по адресу: <?= e(setting('address')) ?>. Телефон: <?= e(setting('phone')) ?>.</div>
    <?php endif; ?>

    <div class="kab-sec"><h2>В работе <span><?= count($active) ?></span></h2><a class="btn btn-o" href="/certification.php">+ Подать новую заявку</a></div>
    <?php if (!$active): ?>
      <div class="kab-empty"><b>Сейчас заявок в работе нет</b><p>Подайте заявку онлайн — данные компании подставятся сами. Нужна помощь? <a href="/instrukciya.php">Инструкция и список документов</a>.</p></div>
    <?php else: ?>
      <div class="kab-list"><?php foreach ($active as $it) echo kab_card($it); ?></div>
    <?php endif; ?>

    <?php if ($finished): ?>
      <div class="kab-sec"><h2>Мои сертификаты <span><?= count($finished) ?></span></h2></div>
      <?php if ($soonEnd): ?><div class="kab-note"><span><b>Скоро заканчивается срок действия: <?= count($soonEnd) ?>.</b> Подайте заявку заранее, чтобы не остаться без сертификата.</span><a class="btn btn-l" href="/certification.php">Подать на новый срок</a></div><?php endif; ?>
      <div class="kab-tbl"><table>
        <thead><tr><th>Сертификат</th><th>Продукция</th><th>Действует до</th><th>Выдан</th></tr></thead>
        <tbody>
        <?php foreach ($finished as $it): $w = $it['w']; $v = $w['cert_valid'] ?? null; ?>
          <tr><td class="mono"><?= $w['cert_no'] ? '№ ' . e($w['cert_no']) : '—' ?><small><?= $w['app_no'] ? 'заявка № ' . e($w['app_no']) : '' ?></small></td>
            <td><?= e(mb_strimwidth((string)$w['product'], 0, 90, '…')) ?></td>
            <td><?php if ($v): ?><span class="kab-chip <?= $v < $today ? 'bad' : ($v <= date('Y-m-d', strtotime('+90 days')) ? 'warn' : 'done') ?>"><?= e(date('d.m.Y', strtotime($v))) ?><?= $v < $today ? ' · истёк' : '' ?></span><?php else: ?>—<?php endif; ?></td>
            <td><?= $w['issued_date'] ? e(date('d.m.Y', strtotime($w['issued_date']))) : '—' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
  </div>
</main>
<?php site_footer();
