<?php
/**
 * Личный кабинет клиента (/kabinet/): вход по почте, свои заявки, уведомления.
 * Отдельно от сотрудников: таблица clients, cookie nts_client. Заявки клиента —
 * cert_requests.client_id и заявки в журнале с той же подтверждённой почтой.
 */
declare(strict_types=1);
require_once __DIR__ . '/tracking.php';
require_once __DIR__ . '/staff.php';

const CLIENT_COOKIE = 'nts_client';
const CLIENT_TTL = 30 * 86400;

function client_login(array $c): void
{
    $exp = time() + CLIENT_TTL;
    set_cookie(CLIENT_COOKIE, $c['id'] . '.' . $exp . '.' . sign('client|' . $c['id'] . '|' . $exp . '|' . $c['pass_hash']), $exp);
    q('UPDATE clients SET last_login = ? WHERE id = ?', [now(), (int)$c['id']]);
}

function client_logout(): void { set_cookie(CLIENT_COOKIE, '', time() - 3600); }

function current_client(): ?array
{
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    $p = explode('.', (string)($_COOKIE[CLIENT_COOKIE] ?? ''));
    if (count($p) !== 3 || (int)$p[1] < time()) return null;
    $row = q('SELECT * FROM clients WHERE id = ?', [(int)$p[0]])->fetch();
    if ($row && ($row['status'] ?? '') !== 'blocked' && hash_equals(sign('client|' . $row['id'] . '|' . $p[1] . '|' . $row['pass_hash']), $p[2])) $c = $row;
    return $c;
}

function require_client(): array
{
    $c = current_client();
    if (!$c) redirect('/kabinet/vhod.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/kabinet/'));
    header('Cache-Control: no-store');
    return $c;
}

/** Подписанная ссылка для клиента: подтверждение почты (cconfirm) или новый пароль (creset). */
function client_token(string $kind, array $c, int $ttl): string
{
    $exp = time() + $ttl;
    $bind = $kind === 'creset' ? (string)$c['pass_hash'] : strtolower((string)$c['email']);
    return (int)$c['id'] . '.' . $exp . '.' . substr(sign("$kind|{$c['id']}|$bind|$exp"), 0, 40);
}

function client_token_find(string $kind, string $t): ?array
{
    if (!preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{40})$/', $t, $m) || (int)$m[2] < time()) return null;
    $c = q('SELECT * FROM clients WHERE id = ?', [(int)$m[1]])->fetch();
    if (!$c) return null;
    $bind = $kind === 'creset' ? (string)$c['pass_hash'] : strtolower((string)$c['email']);
    return hash_equals(substr(sign("$kind|{$c['id']}|$bind|{$m[2]}"), 0, 40), $m[3]) ? $c : null;
}

function client_send_confirm(array $c): bool
{
    $link = site_base() . '/kabinet/registraciya.php?confirm=' . client_token('cconfirm', $c, 7 * 86400);
    return staff_mail((string)$c['email'], 'Подтвердите почту — личный кабинет',
        'Здравствуйте' . ($c['name'] ? ', ' . $c['name'] : '') . "!\n\nВы создали личный кабинет на сайте НТЦ «Стройстандарт».\n"
        . "Подтвердите почту по ссылке (действует 7 дней):\n$link\n\nПосле подтверждения в кабинете появятся все ваши заявки, поданные с этой почты.");
}

function client_send_reset(array $c): bool
{
    $link = site_base() . '/kabinet/parol.php?t=' . client_token('creset', $c, 3600);
    return staff_mail((string)$c['email'], 'Новый пароль — личный кабинет',
        "Здравствуйте!\n\nЧтобы задать новый пароль для личного кабинета, откройте ссылку (действует 1 час):\n$link\n\nЕсли вы не просили сменить пароль — ничего не делайте.");
}

/**
 * Заявки клиента: из журнала (works) и ещё не зарегистрированные онлайн-заявки (cert_requests без работы).
 * Чужие заявки с той же почтой видны только после подтверждения почты.
 */
function client_items(array $c): array
{
    $email = mb_strtolower((string)$c['email']);
    $ok = !empty($c['email_ok_at']);
    $reqIds = array_map('intval', q('SELECT id FROM cert_requests WHERE client_id = ?' . ($ok ? ' OR LOWER(email) = ?' : ''), $ok ? [(int)$c['id'], $email] : [(int)$c['id']])->fetchAll(PDO::FETCH_COLUMN));
    $where = []; $args = [];
    if ($reqIds) $where[] = 'cert_request_id IN (' . implode(',', $reqIds) . ')';
    if ($ok) { $where[] = 'LOWER(email) = ?'; $args[] = $email; }
    $works = $where ? q('SELECT * FROM works WHERE ' . implode(' OR ', $where) . ' ORDER BY COALESCE(app_date, created_at) DESC, id DESC', $args)->fetchAll() : [];
    $linked = array_filter(array_map(fn($w) => (int)$w['cert_request_id'], $works));
    $reqs = $reqIds ? q('SELECT * FROM cert_requests WHERE id IN (' . implode(',', $reqIds) . ') ORDER BY id DESC')->fetchAll() : [];
    $items = [];
    foreach ($reqs as $r) if (!in_array((int)$r['id'], $linked, true) && $r['status'] !== 'rejected') $items[] = ['w' => null, 'c' => $r];
    foreach ($works as $w) {
        $r = null;
        foreach ($reqs as $x) if ((int)$x['id'] === (int)$w['cert_request_id']) $r = $x;
        $items[] = ['w' => $w, 'c' => $r];
    }
    return $items;
}

/** Клиенты, которым принадлежит заявка из журнала. */
function work_clients(array $w): array
{
    $ids = [];
    if (!empty($w['cert_request_id'])) {
        $cid = (int)q('SELECT client_id FROM cert_requests WHERE id = ?', [(int)$w['cert_request_id']])->fetchColumn();
        if ($cid) $ids[] = $cid;
    }
    $email = mb_strtolower(trim((string)($w['email'] ?? '')));
    if ($email !== '') foreach (q('SELECT id FROM clients WHERE LOWER(email) = ? AND email_ok_at IS NOT NULL', [$email])->fetchAll(PDO::FETCH_COLUMN) as $id) $ids[] = (int)$id;
    return array_values(array_unique($ids));
}

/** Уведомление в кабинет клиента (колокольчик). Письмо отправляется отдельно (client_notify). */
function client_notice(array $w, string $text): void
{
    foreach (work_clients($w) as $cid) q('INSERT INTO client_notices (client_id, work_id, text, created_at) VALUES (?,?,?,?)', [$cid, (int)$w['id'], $text, now()]);
}

function client_unread(array $c): int
{
    return (int)q('SELECT COUNT(*) FROM client_notices WHERE client_id = ? AND read_at IS NULL', [(int)$c['id']])->fetchColumn();
}

/** Шапка кабинета: вкладки. */
function kab_nav(string $active, array $c): string
{
    $n = client_unread($c);
    $tabs = ['index' => ['/kabinet/', 'Мои заявки'], 'uved' => ['/kabinet/uvedomleniya.php', 'Уведомления' . ($n ? ' <em>' . $n . '</em>' : '')], 'profil' => ['/kabinet/profil.php', 'Профиль']];
    $h = '<nav class="kab-nav">';
    foreach ($tabs as $k => [$href, $l]) $h .= '<a href="' . $href . '" class="' . ($k === $active ? 'on' : '') . '">' . $l . '</a>';
    return $h . '<a class="kab-new" href="/certification.php">+ Новая заявка</a><a class="kab-out" href="/kabinet/vhod.php?out=1">Выйти</a></nav>';
}
