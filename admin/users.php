<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_layout.php';
$user = require_admin();
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $pass = (string)($_POST['password'] ?? '');

    if ($action === 'add') {
        $login = trim((string)($_POST['login'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $login)) $errors[] = 'Логин: от 3 до 40 латинских букв, цифр, точки, дефиса или подчёркивания.';
        elseif (q('SELECT COUNT(*) FROM users WHERE login = ?', [$login])->fetchColumn()) $errors[] = 'Такой логин уже есть.';
        if (mb_strlen($pass) < 8) $errors[] = 'Пароль должен быть не короче 8 символов.';
        if (!$errors) {
            q('INSERT INTO users (login, name, pass_hash, created_at) VALUES (?,?,?,?)', [$login, $name, password_hash($pass, PASSWORD_DEFAULT), now()]);
            flash("Пользователь $login добавлен");
            redirect('/admin/users.php');
        }
    } elseif ($action === 'password' && $id) {
        if (mb_strlen($pass) < 8) $errors[] = 'Пароль должен быть не короче 8 символов.';
        else {
            q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
            flash('Пароль изменён');
            redirect('/admin/users.php');
        }
    } elseif ($action === 'delete' && $id) {
        if ($id === (int)$user['id']) $errors[] = 'Нельзя удалить самого себя.';
        else {
            q('DELETE FROM users WHERE id = ?', [$id]);
            flash('Пользователь удалён');
            redirect('/admin/users.php');
        }
    }
}

$users = q('SELECT id, login, name, created_at FROM users ORDER BY id')->fetchAll();
admin_header('Пользователи', 'users', $user);
?>
<div class="ph"><div><h1>Пользователи</h1><div class="sub">Кто может входить в админ-панель.</div></div></div>
<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<div class="tbl" style="margin-bottom:22px">
  <table>
    <thead><tr><th>Логин</th><th>Имя</th><th>Добавлен</th><th>Новый пароль</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><b><?= e($u['login']) ?></b><?= (int)$u['id'] === (int)$user['id'] ? ' <span class="tag on">это вы</span>' : '' ?></td>
        <td><?= e($u['name']) ?></td>
        <td class="mut"><?= $u['created_at'] ? e(date('d.m.Y', strtotime($u['created_at']))) : '' ?></td>
        <td>
          <form method="post" style="display:flex;gap:6px;margin:0" class="fld">
            <?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input type="password" name="password" placeholder="не короче 8 символов" autocomplete="new-password" style="padding:8px 10px;min-width:170px">
            <button class="btn sm" type="submit">Сменить</button>
          </form>
        </td>
        <td><?php if ((int)$u['id'] !== (int)$user['id']): ?>
          <form method="post" style="margin:0" onsubmit="return confirm('Удалить пользователя <?= e($u['login']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn danger sm" type="submit">Удалить</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<form method="post" class="form" style="max-width:640px">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <fieldset>
    <legend>Добавить пользователя</legend>
    <div class="grid2">
      <div class="fld"><label for="u_login">Логин</label><input id="u_login" name="login" autocomplete="off" value="<?= e($_POST['login'] ?? '') ?>"></div>
      <div class="fld"><label for="u_name">Имя</label><input id="u_name" name="name" value="<?= e($_POST['name'] ?? '') ?>" placeholder="Например: Айбек"></div>
    </div>
    <div class="fld"><label for="u_pass">Пароль</label><input id="u_pass" name="password" type="password" autocomplete="new-password"><div class="hint">Не короче 8 символов.</div></div>
    <div><button class="btn pr" type="submit">Добавить</button></div>
  </fieldset>
</form>
<?php admin_footer();
