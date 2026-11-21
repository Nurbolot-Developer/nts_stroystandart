<?php
/**
 * Приём заявки с формы сайта. Ответ — JSON {ok, id} или {ok:false, error}.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function reply(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405, ['ok' => false, 'error' => 'Метод не поддерживается']);

$in = $_POST;
if (empty($in) && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
}
if (!empty($in['website'])) reply(200, ['ok' => true, 'id' => 0]); // ловушка для ботов

$clean = fn($v, $max) => mb_substr(trim(strip_tags((string)($v ?? ''))), 0, $max);
$name  = $clean($in['name'] ?? '', 120);
$phone = $clean($in['phone'] ?? '', 40);
$email = $clean($in['email'] ?? '', 160);
$type  = $clean($in['type'] ?? '', 80);
$task  = $clean($in['task'] ?? '', 3000);
$callUs = 'Позвоните нам: ' . setting('phone') . '.';

if ($name === '' || strlen(preg_replace('/\D/', '', $phone)) < 9) {
    reply(422, ['ok' => false, 'error' => 'Укажите имя и номер телефона, чтобы специалист мог с вами связаться.']);
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) reply(422, ['ok' => false, 'error' => 'Проверьте адрес электронной почты.']);
if (!in_array($type, WORK_TYPES, true)) $type = 'Консультация';

try {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $recent = (int)q('SELECT COUNT(*) FROM requests WHERE ip = ? AND created_at > ?', [$ip, date('Y-m-d H:i:s', time() - 600)])->fetchColumn();
    if ($recent >= 5) reply(429, ['ok' => false, 'error' => 'Слишком много заявок подряд. ' . $callUs]);

    $t = now();
    q("INSERT INTO requests (created_at, updated_at, name, phone, email, work_type, task, status, ip, source) VALUES (?,?,?,?,?,?,?,'new',?,?)",
        [$t, $t, $name, $phone, $email ?: null, $type, $task ?: null, $ip, mb_substr($_SERVER['HTTP_REFERER'] ?? '', 0, 255)]);
    $id = (int)db()->lastInsertId();

    notify_new_request(['id' => $id, 'name' => $name, 'phone' => $phone, 'email' => $email, 'work_type' => $type, 'task' => $task]);
    reply(200, ['ok' => true, 'id' => $id]);
} catch (Throwable $ex) {
    error_log('[nts requests] ' . $ex->getMessage());
    reply(500, ['ok' => false, 'error' => 'Не удалось отправить заявку. ' . $callUs]);
}
