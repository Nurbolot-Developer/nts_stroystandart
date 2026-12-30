<?php
/**
 * Отслеживание заявки клиентом: личная ссылка, понятные клиенту этапы, письма при смене этапа.
 */
declare(strict_types=1);
require_once __DIR__ . '/works.php';

/** Личная ссылка клиента на заявку (создаётся при первом обращении). */
function track_token(array $w): string
{
    if (!empty($w['track_token'])) return (string)$w['track_token'];
    $t = bin2hex(random_bytes(12));
    q('UPDATE works SET track_token = ? WHERE id = ?', [$t, $w['id']]);
    return $t;
}

function track_url(array $w): string
{
    $host = $_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http';
    return $scheme . '://' . $host . '/status.php?t=' . track_token($w);
}

/** Заявка по ссылке: личная ссылка заявки или ссылка онлайн-заявки с сайта. Возвращает [работа|null, онлайн-заявка|null]. */
function track_find(string $t): array
{
    if (!preg_match('/^[a-f0-9]{16,64}$/', $t)) return [null, null];
    $w = q('SELECT * FROM works WHERE track_token = ?', [$t])->fetch() ?: null;
    if ($w) return [$w, $w['cert_request_id'] ? (q('SELECT * FROM cert_requests WHERE id = ?', [$w['cert_request_id']])->fetch() ?: null) : null];
    $c = q('SELECT * FROM cert_requests WHERE token = ?', [$t])->fetch() ?: null;
    if (!$c) return [null, null];
    $w = q('SELECT * FROM works WHERE cert_request_id = ? ORDER BY id DESC LIMIT 1', [$c['id']])->fetch() ?: null;
    return [$w, $c];
}

/** Этапы для клиента: [название, пояснение, дата, состояние done|now|wait]. */
function client_steps(?array $w, ?array $c): array
{
    $st = $w ? (int)$w['stage'] : 0;
    $dirs = $w ? work_dirs((int)$w['id']) : [];
    $prots = $w ? work_prots((int)$w['id']) : [];
    $firstDir = $dirs ? min(array_map(fn($s) => (string)$s['rec_date'], $dirs)) : null;
    $lastProt = $prots ? max(array_map(fn($p) => (string)$p['prot_date'], $prots)) : null;
    $state = fn(bool $done, bool $now) => $done ? 'done' : ($now ? 'now' : 'wait');
    $received = $c['created_at'] ?? ($w['created_at'] ?? null);
    $orig = !empty($w['orig_at']);
    return [
        ['Заявка получена', $c ? 'Заявка поступила через сайт.' : 'Заявка принята центром.', $received ? substr((string)$received, 0, 10) : null, 'done'],
        ['Подписанные документы', $orig ? 'Подписанные заявка и договор с печатью получены.' : 'Распечатайте заявку и договор, подпишите, поставьте печать и привезите вместе с образцами.', $orig ? substr((string)$w['orig_at'], 0, 10) : null, $state($orig || $st >= 3, !$orig && $st < 3)],
        ['Регистрация', $w && $w['app_no'] ? 'Зарегистрирована под № ' . $w['app_no'] . '.' : 'Специалист проверит заявку и свяжется с вами.', $w['app_date'] ?? null, $state($st >= 2, $st <= 1)],
        ['Образцы и испытания', $dirs ? 'Образцы приняты' . (count($dirs) > 1 ? ' (' . count($dirs) . ' направления)' : '') . ', проводятся испытания.' : 'Передайте образцы продукции — специалист подскажет, сколько нужно.', $firstDir, $state($st >= 4, $st === 2 || $st === 3)],
        ['Протокол испытаний', $prots ? 'Протокол испытаний оформлен.' : 'Оформляется по результатам испытаний.', $lastProt, $state($st >= 5, $st === 4)],
        ['Оформление сертификата', $st >= 7 && !empty($w['cert_no']) ? 'Сертификат соответствия № ' . $w['cert_no'] . '.' : 'Оформляем и печатаем сертификат соответствия.', $w['cert_date'] ?? null, $state($st >= 7, $st === 5 || $st === 6)],
        ['Готов к выдаче', 'Сертификат можно забрать: ' . setting('address') . '.', null, $state($st >= 8, $st === 7)],
        ['Выдан', $st >= 8 ? 'Сертификат выдан' . (!empty($w['issued_to']) ? ' (получил: ' . $w['issued_to'] . ')' : '') . '.' : 'Работа завершена.', $w['issued_date'] ?? null, $state($st >= 8, false)],
    ];
}

/** Письмо клиенту о важном этапе (если известен email). */
function client_notify(array $w, int $stage): void
{
    $email = trim((string)($w['email'] ?? ''));
    if ($email === '' && !empty($w['cert_request_id'])) $email = (string)q('SELECT email FROM cert_requests WHERE id = ?', [$w['cert_request_id']])->fetchColumn();
    $msg = [
        2 => ['зарегистрирована', 'ваша заявка зарегистрирована под № ' . $w['app_no'] . '. Следующий шаг — передать образцы продукции и подписанные документы.'],
        5 => ['протокол готов', 'испытания завершены, протокол испытаний оформлен. Оформляем сертификат соответствия.'],
        7 => ['сертификат готов', 'сертификат соответствия готов к выдаче. Забрать можно по адресу: ' . setting('address') . '.'],
        8 => ['сертификат выдан', 'сертификат выдан. Спасибо, что выбрали НТЦ «Стройстандарт»!'],
    ][$stage] ?? null;
    if (!$msg) return;
    client_notice($w, 'Заявка' . ($w['app_no'] ? ' № ' . $w['app_no'] : '') . ': ' . $msg[1]);   // колокольчик в личном кабинете
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return;
    $host = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg');
    $no = $w['app_no'] ? ' № ' . $w['app_no'] : '';
    $text = "Здравствуйте!\n\nПо заявке$no" . ($w['product'] ? ' (' . mb_strimwidth((string)$w['product'], 0, 80, '…') . ')' : '') . " {$msg[1]}\n\n"
          . 'Следить за ходом работы: ' . track_url($w) . "\n\nТелефон: " . setting('phone') . "\nНТЦ «Стройстандарт»";
    $subject = '=?UTF-8?B?' . base64_encode("Заявка$no: {$msg[0]}") . '?=';
    $from = '=?UTF-8?B?' . base64_encode('НТЦ Стройстандарт') . "?= <no-reply@$host>";
    @mail($email, $subject, $text, "From: $from\r\nContent-Type: text/plain; charset=UTF-8\r\n");
    work_log((int)$w['id'], 'сайт', 'Клиенту отправлено письмо: ' . $email);
}

require_once __DIR__ . '/client.php';   // личный кабинет клиента (уведомления)
