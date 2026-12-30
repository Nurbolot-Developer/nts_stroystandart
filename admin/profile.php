<?php
/**
 * Личный кабинет: мои данные (должность, отдел, филиал), мои этапы, смена пароля и почты.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/staff.php';
require __DIR__ . '/_layout.php';
$user = require_admin(true);
$me = q('SELECT * FROM users WHERE id = ?', [(int)$user['id']])->fetch();
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $a = (string)($_POST['action'] ?? '');
    $v = fn($k) => trim((string)($_POST[$k] ?? ''));
    if ($a === 'info') {
        if (mb_strlen($v('name')) < 3) $errors[] = 'Укажите фамилию и имя.';
        $dept = isset(STAFF_DEPTS[$v('dept')]) ? $v('dept') : null;
        $br = in_array($v('branch'), staff_branches(), true) ? $v('branch') : ($me['branch'] ?: null);
        if (!$errors) {
            q('UPDATE users SET name = ?, phone = ?, position = ?, dept = ?, branch = ? WHERE id = ?',
                [mb_substr($v('name'), 0, 120), mb_substr($v('phone'), 0, 40), mb_substr($v('position'), 0, 160), $dept, $br, (int)$me['id']]);
            flash('Данные сохранены');
            redirect('/admin/profile.php');
        }
    } elseif ($a === 'email') {
        $email = mb_strtolower($v('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Укажите правильную почту.';
        elseif (q('SELECT COUNT(*) FROM users WHERE (LOWER(email) = ? OR LOWER(login) = ?) AND id <> ?', [$email, $email, (int)$me['id']])->fetchColumn()) $errors[] = 'Эта почта уже занята другим сотрудником.';
        elseif (!password_verify((string)($_POST['password'] ?? ''), $me['pass_hash'])) $errors[] = 'Неверный текущий пароль.';
        else {
            $login = mb_strtolower((string)$me['login']) === mb_strtolower((string)$me['email']) ? $email : $me['login'];
            q('UPDATE users SET email = ?, login = ?, email_ok_at = NULL WHERE id = ?', [$email, $login, (int)$me['id']]);
            send_confirm_mail(['email' => $email] + $me);
            flash('Почта изменена. Мы отправили письмо для подтверждения на ' . $email);
            redirect('/admin/profile.php');
        }
    } elseif ($a === 'password') {
        if (!password_verify((string)($_POST['old'] ?? ''), $me['pass_hash'])) $errors[] = 'Неверный текущий пароль.';
        elseif (mb_strlen($_POST['password'] ?? '') < 8) $errors[] = 'Новый пароль — не короче 8 символов.';
        elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) $errors[] = 'Пароли не совпадают.';
        else {
            q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT), (int)$me['id']]);
            login_user(q('SELECT * FROM users WHERE id = ?', [(int)$me['id']])->fetch());   // старые входы на других устройствах закончатся
            flash('Пароль изменён');
            redirect('/admin/profile.php');
        }
    }
}

$stages = array_map(fn($s) => WORK_STAGES[$s]['name'], user_stages($me));
if (is_expert($me) && is_staff($me)) $stages[] = 'Эксперт: сроки';
$name = (string)($me['name'] ?: $me['login']);
$ini = mb_strtoupper(implode('', array_map(fn($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/u', trim($name)), 0, 2))));
$monthDone = (int)q('SELECT COUNT(*) FROM work_log WHERE user_name = ? AND at >= ?', [$name, date('Y-m-01 00:00:00')])->fetchColumn();
$tasks = count(my_tasks($user));

admin_header('Мой профиль', 'profile', $user);
?>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<div class="pf-head card">
  <div class="pf-ava"><?= e($ini ?: '?') ?></div>
  <div class="pf-who">
    <h1><?= e($name) ?></h1>
    <div class="sub"><?= e(implode(' · ', array_filter([$me['position'], dept_name($me['dept']), $me['branch']]))) ?: 'Заполните должность, отдел и филиал ниже' ?></div>
    <div class="pf-tags"><span class="pf-tag"><?= is_staff($me) ? 'Сотрудник' : 'Администратор' ?></span><?php foreach ($stages as $s): ?><span class="pf-tag pf-st"><?= e($s) ?></span><?php endforeach; ?></div>
  </div>
  <div class="pf-num"><a href="/admin/today.php"><b><?= $tasks ?></b><span>дел ждут меня</span></a><div><b><?= $monthDone ?></b><span>действий за месяц</span></div></div>
</div>

<div class="pf-grid">
  <form method="post" class="card pad form pf-card">
    <?= csrf_field() ?><input type="hidden" name="action" value="info">
    <h3>Мои данные</h3>
    <div class="fld"><label for="p_name">Фамилия, имя, отчество</label><input id="p_name" name="name" value="<?= e($me['name']) ?>" required></div>
    <div class="fld"><label for="p_pos">Должность</label><input id="p_pos" name="position" value="<?= e($me['position']) ?>" placeholder="Например: эксперт"></div>
    <div class="fld"><label for="p_dept">Отдел</label><select id="p_dept" name="dept"><option value="">— не указан —</option><?php foreach (STAFF_DEPTS as $k => $l): ?><option value="<?= e($k) ?>" <?= $me['dept'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="fld"><label for="p_br">Филиал</label><select id="p_br" name="branch"><option value="">— не указан —</option><?php foreach (staff_branches() as $b): ?><option <?= $me['branch'] === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select></div>
    <div class="fld"><label for="p_ph">Телефон</label><input id="p_ph" name="phone" type="tel" value="<?= e($me['phone']) ?>"></div>
    <div><button class="btn pr" type="submit">Сохранить</button></div>
  </form>

  <div style="display:grid;gap:16px;align-content:start">
    <form method="post" class="card pad form pf-card">
      <?= csrf_field() ?><input type="hidden" name="action" value="email">
      <h3>Почта для входа</h3>
      <p class="mut" style="margin:0;font-size:14px"><?= $me['email'] ? e($me['email']) . ($me['email_ok_at'] ? ' · <span class="cf-ok">✓ подтверждена</span>' : ' · <span class="cf-warn">не подтверждена</span>') : 'Почта не указана — добавьте, чтобы можно было восстановить пароль.' ?></p>
      <div class="fld"><label for="p_em">Новая почта</label><input id="p_em" name="email" type="email" required autocomplete="email"></div>
      <div class="fld"><label for="p_emp">Текущий пароль</label><input id="p_emp" name="password" type="password" required autocomplete="current-password"></div>
      <div><button class="btn" type="submit">Изменить почту</button></div>
    </form>
    <form method="post" class="card pad form pf-card">
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <h3>Пароль</h3>
      <div class="fld"><label for="p_old">Текущий пароль</label><input id="p_old" name="old" type="password" required autocomplete="current-password"></div>
      <div class="grid2">
        <div class="fld"><label for="p_n1">Новый пароль</label><input id="p_n1" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
        <div class="fld"><label for="p_n2">Ещё раз</label><input id="p_n2" name="password2" type="password" required minlength="8" autocomplete="new-password"></div>
      </div>
      <div><button class="btn" type="submit">Сменить пароль</button></div>
    </form>
  </div>
</div>
<?php admin_footer();
