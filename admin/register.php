<?php
/**
 * Регистрация сотрудника: почта, Ф.И.О., должность, отдел, филиал, пароль.
 * Дальше: письмо со ссылкой → почта подтверждена → администратор подтверждает и даёт этапы → можно входить.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/staff.php';
header('Cache-Control: no-store');
if (current_user()) redirect('/admin/');

$errors = []; $done = null; $v = [];

// ссылка из письма
if (isset($_GET['confirm'])) {
    $u = staff_token_user('confirm', (string)$_GET['confirm']);
    if (!$u) $done = ['err', 'Ссылка устарела или уже не действует', 'Войдите с почтой и паролем — если почта ещё не подтверждена, мы отправим новое письмо.'];
    else {
        if (!$u['email_ok_at']) {
            q('UPDATE users SET email_ok_at = ? WHERE id = ?', [now(), (int)$u['id']]);
            if (($u['status'] ?? '') === 'pending') notify_admins('Новый сотрудник ждёт подтверждения: ' . $u['name'] . ' (' . dept_name($u['dept']) . ', ' . $u['branch'] . '). Пользователи → «Ждут подтверждения».');
        }
        $done = ($u['status'] ?? '') === 'pending'
            ? ['ok', 'Почта подтверждена ✓', 'Администратор проверит ваши данные и откроет доступ. Когда это случится, вы сможете войти с почтой и паролем.']
            : ['ok', 'Почта подтверждена ✓', 'Можно входить в кабинет.'];
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $v = array_map(fn($x) => is_string($x) ? trim($x) : '', $_POST);
    if (!csrf_ok()) $errors[] = 'Страница была открыта слишком давно. Заполните форму ещё раз.';
    elseif (($v['site'] ?? '') !== '') $errors[] = 'Ошибка формы.';           // поле-ловушка для ботов
    elseif (!rate_ok('register', 5)) $errors[] = 'Слишком много попыток. Попробуйте через час.';
    else {
        $email = mb_strtolower($v['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Укажите правильную электронную почту.';
        elseif (q('SELECT COUNT(*) FROM users WHERE LOWER(email) = ? OR LOWER(login) = ?', [$email, $email])->fetchColumn()) $errors[] = 'С этой почтой уже есть кабинет. Войдите или восстановите пароль.';
        if (mb_strlen($v['name'] ?? '') < 5) $errors[] = 'Укажите фамилию и имя.';
        if (($v['position'] ?? '') === '') $errors[] = 'Укажите должность.';
        if (!isset(STAFF_DEPTS[$v['dept'] ?? ''])) $errors[] = 'Выберите отдел.';
        if (!in_array($v['branch'] ?? '', staff_branches(), true)) $errors[] = 'Выберите филиал.';
        if (mb_strlen($_POST['password'] ?? '') < 8) $errors[] = 'Пароль — не короче 8 символов.';
        elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) $errors[] = 'Пароли не совпадают.';
        if (!$errors) {
            q('INSERT INTO users (login, name, pass_hash, role, created_at, email, phone, position, dept, branch, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                $email, mb_substr($v['name'], 0, 120), password_hash((string)$_POST['password'], PASSWORD_DEFAULT), 'staff', now(),
                $email, mb_substr($v['phone'] ?? '', 0, 40), mb_substr($v['position'], 0, 160), $v['dept'], $v['branch'], 'pending']);
            $u = q('SELECT * FROM users WHERE login = ?', [$email])->fetch();
            $sent = send_confirm_mail($u);
            $done = ['ok', 'Почти готово — проверьте почту', 'Мы отправили письмо на ' . $email . '. Откройте ссылку в письме, чтобы подтвердить почту. Потом администратор проверит данные и откроет доступ.'
                . ($sent ? '' : ' Если письма нет (проверьте «Спам») — сообщите администратору, он подтвердит вручную.')];
        }
    }
}

auth_page_start('Регистрация сотрудника');
?>
<div class="login-card form reg-card">
  <?= auth_logo('КАБИНЕТ СОТРУДНИКА') ?>
<?php if ($done): ?>
  <div class="reg-done <?= $done[0] ?>"><b><?= e($done[1]) ?></b><p><?= e($done[2]) ?></p></div>
  <a class="btn pr" href="/admin/login.php" style="padding:14px;justify-content:center">Ко входу</a>
<?php else: ?>
  <form method="post" style="display:grid;gap:14px" autocomplete="on">
    <h1 style="font-size:24px;margin:0">Регистрация сотрудника</h1>
    <p class="mut" style="margin:-6px 0 0;font-size:14px">После подтверждения почты администратор проверит данные и откроет доступ к вашим этапам работы.</p>
    <?php if ($errors): ?><div class="err" style="margin:0"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <input type="text" name="site" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
    <div class="fld"><label for="r_name">Фамилия, имя, отчество</label><input id="r_name" name="name" value="<?= e($v['name'] ?? '') ?>" required autocomplete="name" placeholder="Фамилия Имя Отчество"></div>
    <div class="grid2">
      <div class="fld"><label for="r_email">Электронная почта</label><input id="r_email" name="email" type="email" value="<?= e($v['email'] ?? '') ?>" required autocomplete="email"></div>
      <div class="fld"><label for="r_phone">Телефон</label><input id="r_phone" name="phone" type="tel" value="<?= e($v['phone'] ?? '') ?>" autocomplete="tel" placeholder="+996 …"></div>
    </div>
    <div class="fld"><label for="r_pos">Кем работаете (должность)</label><input id="r_pos" name="position" value="<?= e($v['position'] ?? '') ?>" required list="positions" placeholder="Например: эксперт, инженер-испытатель">
      <datalist id="positions"><option>Эксперт</option><option>Ведущий эксперт</option><option>Инженер-испытатель</option><option>Лаборант</option><option>Заведующий лабораторией</option><option>Руководитель органа по сертификации</option><option>Делопроизводитель</option><option>Бухгалтер</option></datalist></div>
    <fieldset class="reg-dept"><legend>Отдел</legend>
      <?php foreach (STAFF_DEPTS as $k => $l): ?><label><input type="radio" name="dept" value="<?= e($k) ?>" <?= ($v['dept'] ?? '') === $k ? 'checked' : '' ?> required><span><?= e($l) ?></span></label><?php endforeach; ?>
    </fieldset>
    <div class="fld"><label for="r_br">Филиал</label><select id="r_br" name="branch" required><option value="">— выберите —</option><?php foreach (staff_branches() as $b): ?><option <?= ($v['branch'] ?? '') === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select></div>
    <div class="grid2">
      <div class="fld"><label for="r_p1">Пароль</label><input id="r_p1" name="password" type="password" required minlength="8" autocomplete="new-password"><div class="hint">Не короче 8 символов</div></div>
      <div class="fld"><label for="r_p2">Пароль ещё раз</label><input id="r_p2" name="password2" type="password" required minlength="8" autocomplete="new-password"></div>
    </div>
    <button class="btn pr" type="submit" style="padding:14px">Зарегистрироваться</button>
    <a href="/admin/login.php" style="color:var(--muted);font-size:14px;text-align:center">Уже есть кабинет? Войти</a>
  </form>
<?php endif; ?>
</div>
</body></html>
