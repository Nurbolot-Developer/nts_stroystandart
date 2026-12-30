<?php
/**
 * Онлайн-заявка на обязательную сертификацию продукции.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/front.php';
require __DIR__ . '/includes/certification.php';
require __DIR__ . '/includes/client.php';
$cl = current_client();

$F = cert_fields();

// скачивание заполненных документов по ссылке клиента
if (isset($_GET['doc'], $_GET['t'])) {
    $r = q('SELECT * FROM cert_requests WHERE token = ?', [(string)$_GET['t']])->fetch();
    if (!$r || strtotime($r['created_at']) < time() - 90 * 86400) not_found();
    cert_send_docx($r, (string)$_GET['doc']);
}

// пустые бланки для заполнения у себя
if (isset($_GET['blank'])) {
    $blanks = ['zayavka' => 'Бланк заявки на сертификацию', 'dogovor' => 'Бланк договора на сертификацию'];
    $b = (string)$_GET['blank'];
    if (!isset($blanks[$b])) not_found();
    $path = ROOT . '/includes/templates/blank-' . $b . '.docx';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="blank-' . $b . '.docx"; filename*=UTF-8\'\'' . rawurlencode($blanks[$b] . '.docx'));
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

$mode = (($_GET['mode'] ?? $_POST['mode'] ?? '') === 'file') ? 'file' : 'online';
$FO = [
    'fo_org'     => ['Наименование заявителя', 'text', true, '', 'ОсОО «СтройБетон» или ИП Асанов Бакыт'],
    'fo_contact' => ['Контактное лицо', 'text', false, '', 'Имя и должность'],
    'fo_phone'   => ['Телефон', 'tel', true, '', '+996'],
    'fo_email'   => ['Email', 'email', true, 'На него придёт ответ по заявке.', ''],
    'fo_product' => ['Продукция', 'text', false, 'Коротко, чтобы мы сразу поняли, о чём речь.', 'Кирпич керамический М150'],
    'fo_comment' => ['Комментарий', 'textarea', false, '', ''],
];
foreach ($FO as $k => $f) $val[$k] = trim(str_replace("\r", '', (string)($_POST[$k] ?? '')));

$errors = [];
foreach ($F as $k => $f) $val[$k] = trim(str_replace("\r", '', (string)($_POST[$k] ?? '')));
if (!$_POST) { $val['basis'] = 'Устава'; $val['head_position'] = 'Директор'; $val['country'] = 'Кыргызская Республика'; $val['production'] = 'serial'; }
// клиент из личного кабинета: данные заявителя — из его прошлой заявки или профиля
if (!$_POST && $cl) {
    $last = q('SELECT data FROM cert_requests WHERE client_id = ? ORDER BY id DESC LIMIT 1', [(int)$cl['id']])->fetchColumn();
    $prev = $last ? (json_decode((string)$last, true) ?: []) : [];
    $keep = ['org_name', 'inn', 'okpo', 'reg_doc', 'legal_address', 'actual_address', 'phone', 'email', 'fax', 'head_position', 'head_name', 'head_in_person', 'basis', 'bank', 'bik', 'account', 'gns'];
    foreach ($keep as $k) if (isset($F[$k]) && !empty($prev[$k]) && ($prev['mode'] ?? '') === 'online') $val[$k] = (string)$prev[$k];
    $val['org_name'] = $val['org_name'] ?: (string)$cl['company'];
    $val['phone'] = $val['phone'] ?: (string)$cl['phone'];
    $val['email'] = $val['email'] ?: (string)$cl['email'];
    $val['fo_org'] = (string)$cl['company']; $val['fo_contact'] = (string)$cl['name']; $val['fo_phone'] = (string)$cl['phone']; $val['fo_email'] = (string)$cl['email'];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!empty($_POST['website'])) redirect('/certification.php'); // ловушка для ботов
    $list = $mode === 'file' ? $FO : $F;
    foreach ($list as $k => $f) {
        $val[$k] = mb_substr($val[$k], 0, $f[1] === 'textarea' ? 3000 : 300);
        if ($f[2] && $val[$k] === '') $errors[$k] = 'Заполните это поле.';
    }
    $em = $mode === 'file' ? 'fo_email' : 'email';
    $ph = $mode === 'file' ? 'fo_phone' : 'phone';
    if ($val[$em] !== '' && !filter_var($val[$em], FILTER_VALIDATE_EMAIL)) $errors[$em] = 'Проверьте адрес почты.';
    if ($val[$ph] !== '' && strlen(preg_replace('/\D/', '', $val[$ph])) < 9) $errors[$ph] = 'Проверьте номер телефона.';
    if ($mode === 'online') {
        if (!isset(CERT_PRODUCTION[$val['production']])) $val['production'] = 'serial';
        if ($val['inn'] !== '' && !preg_match('/^\d{10,14}$/', preg_replace('/\s/', '', $val['inn']))) $errors['inn'] = 'ИНН состоит из 10–14 цифр.';
        if (empty($_POST['agree'])) $errors['agree'] = 'Подтвердите обязательства заявителя.';
    }
    if (empty($_POST['consent'])) $errors['consent'] = 'Нужно согласие на обработку данных.';

    // файлы
    $up = [];
    if (!empty($_FILES['files']['name'][0])) {
        $n = count($_FILES['files']['name']);
        if ($n > CERT_FILES_MAX) $errors['files'] = 'Можно приложить не больше ' . CERT_FILES_MAX . ' файлов.';
        for ($i = 0; $i < $n && !isset($errors['files']); $i++) {
            $err = $_FILES['files']['error'][$i];
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $name = (string)$_FILES['files']['name'][$i];
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($err !== UPLOAD_ERR_OK) $errors['files'] = '«' . $name . '» не загрузился: возможно, он слишком большой.';
            elseif ($_FILES['files']['size'][$i] > CERT_FILE_MAX) $errors['files'] = '«' . $name . '» больше 10 МБ.';
            elseif (!in_array($ext, CERT_FILE_EXT, true)) $errors['files'] = '«' . $name . '»: такой формат нельзя приложить. Можно: PDF, JPG, PNG, Word, Excel.';
            else $up[] = ['tmp' => $_FILES['files']['tmp_name'][$i], 'name' => mb_substr($name, 0, 150), 'ext' => $ext, 'size' => (int)$_FILES['files']['size'][$i]];
        }
    }

    if ($mode === 'file' && !$up && !isset($errors['files'])) $errors['files'] = 'Приложите заполненную заявку: Word, PDF или скан.';

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!$errors && (int)q('SELECT COUNT(*) FROM cert_requests WHERE ip = ? AND created_at > ?', [$ip, date('Y-m-d H:i:s', time() - 600)])->fetchColumn() >= 3) {
        $errors['_'] = 'Слишком много заявок подряд. Позвоните нам: ' . setting('phone') . '.';
    }

    if (!$errors) {
        $token = bin2hex(random_bytes(20));
        $t = now();
        if ($mode === 'file') {
            $data = ['mode' => 'file', 'org_name' => $val['fo_org'], 'contact' => $val['fo_contact'], 'phone' => $val['fo_phone'], 'email' => $val['fo_email'], 'product' => $val['fo_product'], 'comment' => $val['fo_comment']];
        } else {
            $data = array_intersect_key($val, $F) + ['mode' => 'online'];
        }
        q("INSERT INTO cert_requests (created_at, updated_at, token, status, org_name, inn, phone, email, product, data, files, ip) VALUES (?,?,?,'new',?,?,?,?,?,?,?,?)",
            [$t, $t, $token, $data['org_name'], preg_replace('/\s/', '', (string)($data['inn'] ?? '')), $data['phone'], $data['email'], $data['product'], json_encode($data, JSON_UNESCAPED_UNICODE), '[]', $ip]);
        $id = (int)db()->lastInsertId();
        if ($cl) q('UPDATE cert_requests SET client_id = ? WHERE id = ?', [(int)$cl['id'], $id]);

        $saved = [];
        if ($up) {
            $dir = cert_dir($id);
            @mkdir($dir, 0755, true);
            foreach ($up as $u) {
                $stored = bin2hex(random_bytes(12)) . '.' . $u['ext'];
                if (@move_uploaded_file($u['tmp'], "$dir/$stored")) $saved[] = ['name' => $u['name'], 'stored' => $stored, 'size' => $u['size']];
            }
            q('UPDATE cert_requests SET files = ? WHERE id = ?', [json_encode($saved, JSON_UNESCAPED_UNICODE), $id]);
        }

        // уведомление
        $admin = rtrim(setting('site_url', 'https://' . ($_SERVER['HTTP_HOST'] ?? '')), '/') . '/admin/certification.php?id=' . $id;
        $msg = "Заявка на сертификацию №$id" . ($mode === 'file' ? ' (файлом)' : '') . "\nЗаявитель: {$data['org_name']}" . (!empty($data['inn']) ? ", ИНН {$data['inn']}" : '')
            . ($data['product'] ? "\nПродукция: {$data['product']}" : '') . "\nТелефон: {$data['phone']}\nEmail: {$data['email']}"
            . ($saved ? "\nПриложено файлов: " . count($saved) : '') . "\nОткрыть: $admin";
        if ($to = setting('notify_email')) {
            $host = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'nts-stroystandart.kg');
            @mail($to, '=?UTF-8?B?' . base64_encode("Заявка на сертификацию №$id: {$data['org_name']}") . '?=', $msg,
                "From: no-reply@$host\r\nReply-To: {$data['email']}\r\nContent-Type: text/plain; charset=UTF-8\r\n");
        }
        if (setting('telegram_token') && setting('telegram_chat')) telegram_send(setting('telegram_token'), setting('telegram_chat'), "🟧 " . $msg);

        redirect('/certification.php?done=' . $token);
    }
}

// экран «Заявка принята»
$done = null;
if (isset($_GET['done'])) $done = q('SELECT * FROM cert_requests WHERE token = ?', [(string)$_GET['done']])->fetch() ?: null;
$doneFile = $done && ((json_decode((string)$done['data'], true) ?: [])['mode'] ?? '') === 'file';

site_header(['title' => 'Заявка на сертификацию продукции', 'description' => 'Онлайн-заявка на обязательную сертификацию строительной продукции в органе по сертификации НТЦ «Стройстандарт». Заполните форму и получите готовые заявку и договор.']);

function cfield(string $k, array $f, array $val, array $errors): void
{
    [$label, $type, $req, $hint, $ph] = $f;
    $id = 'c_' . $k;
    echo '<div class="cf' . (isset($errors[$k]) ? ' bad' : '') . ($type === 'textarea' ? ' wide' : '') . '">';
    echo '<label for="' . $id . '">' . e($label) . ($req ? ' <i>*</i>' : '') . '</label>';
    if ($type === 'textarea') {
        echo '<textarea id="' . $id . '" name="' . $k . '" rows="3"' . ($req ? ' required' : '') . ' placeholder="' . e($ph) . '">' . e($val[$k]) . '</textarea>';
    } elseif ($type === 'select') {
        echo '<select id="' . $id . '" name="' . $k . '">';
        foreach (CERT_PRODUCTION as $ok => $ol) echo '<option value="' . $ok . '"' . ($val[$k] === $ok ? ' selected' : '') . '>' . e($ol) . '</option>';
        echo '</select>';
    } else {
        $list = $k === 'basis' ? ' list="basis-list"' : '';
        echo '<input id="' . $id . '" name="' . $k . '" type="' . ($type === 'tel' ? 'tel' : ($type === 'email' ? 'email' : 'text')) . '" value="' . e($val[$k]) . '"' . ($req ? ' required' : '') . ' placeholder="' . e($ph) . '"' . $list . ' maxlength="300">';
    }
    if (isset($errors[$k])) echo '<div class="msg">' . e($errors[$k]) . '</div>';
    elseif ($hint) echo '<div class="hint">' . e($hint) . '</div>';
    echo '</div>';
}
?>
<main>
  <div class="page-hero">
    <div class="wrap">
      <nav class="crumbs" aria-label="Навигация"><a href="/">Главная</a><span><a href="/service.php?slug=ekspertiza-sertifikaciya">Экспертиза и сертификация</a></span></nav>
      <div class="eyebrow">Орган по сертификации</div>
      <h1><?= $done ? 'Заявка принята' : 'Заявка на сертификацию продукции' ?></h1>
      <p class="lead"><?= $done ? ($doneFile ? 'Мы получили ваши файлы. Специалист свяжется с вами в ближайшее рабочее время.' : 'Скачайте заявку и договор: мы уже заполнили их вашими данными.') : 'Заполните заявку онлайн или отправьте готовый бланк. Ответим в ближайшее рабочее время.' ?></p>
    </div>
  </div>

<?php if ($done && $doneFile): ?>
  <section>
    <div class="wrap cdone">
      <div class="cdone-main">
        <div class="cdone-no">Заявка № <?= (int)$done['id'] ?> · <?= e(date('d.m.Y', strtotime($done['created_at']))) ?></div>
        <h2>Заявка отправлена</h2>
        <p class="cnote" style="margin-top:0">Приложено файлов: <?= count(json_decode((string)$done['files'], true) ?: []) ?>. Мы проверим заявку и свяжемся с вами по телефону или почте, которые вы указали.</p>
        <p class="cnote">Если вы загрузили файл Word без подписи, подписанный оригинал с печатью нужно будет передать нам: привезти по адресу <?= e(setting('address')) ?> вместе с образцами.</p>
        <div class="cbtns"><a class="btn btn-o" href="<?= $cl ? '/kabinet/' : '/status.php?t=' . e($done['token']) ?>"><?= $cl ? 'Открыть личный кабинет →' : 'Следить за заявкой →' ?></a><a class="btn btn-l" href="/instrukciya.php#docs">Какие документы нужны</a></div>
      </div>
      <aside class="csteps">
        <h3>Что дальше</h3>
        <ol>
          <li><b>Проверим заявку</b> и документы.</li>
          <li><b>Свяжемся с вами</b>, уточним схему сертификации и выставим счёт.</li>
          <li><b>После оплаты</b> проводим отбор образцов, испытания и оформляем сертификат соответствия.</li>
        </ol>
        <a class="ph" href="tel:<?= e(tel_href(setting('phone'))) ?>"><?= e(setting('phone')) ?></a>
      </aside>
    </div>
  </section>
<?php elseif ($done): ?>
  <section>
    <div class="wrap cdone">
      <div class="cdone-main">
        <div class="cdone-no">Заявка № <?= (int)$done['id'] ?> · <?= e(date('d.m.Y', strtotime($done['created_at']))) ?></div>
        <h2>Ваши документы готовы</h2>
        <div class="cdocs">
          <a class="cdoc" href="/certification.php?doc=zayavka&amp;t=<?= e($done['token']) ?>">
            <span class="ic">W</span><span><b>Заявка на сертификацию</b><small>Word, заполнена вашими данными</small></span><span class="dl">Скачать</span>
          </a>
          <a class="cdoc" href="/certification.php?doc=dogovor&amp;t=<?= e($done['token']) ?>">
            <span class="ic">W</span><span><b>Договор на сертификацию</b><small>Word, номер и дату поставит центр</small></span><span class="dl">Скачать</span>
          </a>
        </div>
        <p class="cnote">Сохраните эту страницу в закладках: документы можно скачать снова в течение 90 дней. Если заметите ошибку, исправьте её прямо в Word перед печатью.</p>
        <div class="cbtns"><a class="btn btn-o" href="<?= $cl ? '/kabinet/' : '/status.php?t=' . e($done['token']) ?>"><?= $cl ? 'Открыть личный кабинет →' : 'Следить за заявкой →' ?></a><a class="btn btn-l" href="/instrukciya.php">Как заполнить и что принести</a></div>
      </div>
      <aside class="csteps">
        <h3>Что дальше</h3>
        <ol>
          <li><b>Распечатайте и подпишите</b> заявку и договор, поставьте печать организации.</li>
          <li><b>Привезите</b> подписанные документы с печатью, <a href="/instrukciya.php#docs">документы на продукцию</a> и образцы по адресу <?= e(setting('address')) ?>.</li>
          <li><b>Специалист свяжется с вами</b>, уточнит схему сертификации, перечень документов и выставит счёт.</li>
          <li><b>После оплаты</b> проводим отбор образцов, испытания и оформляем сертификат соответствия.</li>
        </ol>
        <a class="ph" href="tel:<?= e(tel_href(setting('phone'))) ?>"><?= e(setting('phone')) ?></a>
      </aside>
    </div>
  </section>
<?php else: ?>
  <section class="light">
    <div class="wrap cwrap">
      <div class="cleft">
        <?php if ($cl): ?><div class="kab-hint">Вы вошли в личный кабинет как <b><?= e($cl['company'] ?: $cl['email']) ?></b> — данные заявителя подставлены, заявка появится в <a href="/kabinet/">кабинете</a>.</div>
        <?php else: ?><div class="kab-hint">Есть личный кабинет? <a href="/kabinet/vhod.php?next=%2Fcertification.php">Войдите</a> — данные компании подставятся сами, а за заявкой можно следить в одном месте. Нет кабинета? <a href="/kabinet/registraciya.php?next=%2Fcertification.php">Создайте за минуту</a>.</div><?php endif; ?>
        <nav class="ctabs" aria-label="Способ подачи заявки">
          <a href="/certification.php" class="<?= $mode === 'online' ? 'on' : '' ?>"><b>Заполнить онлайн</b><span>Сайт сам подготовит заявку и договор</span></a>
          <a href="/certification.php?mode=file" class="<?= $mode === 'file' ? 'on' : '' ?>"><b>Отправить готовую заявку</b><span>Заполненный бланк Word, PDF или скан</span></a>
        </nav>
<?php if ($mode === 'file'): ?>
      <form class="cform" method="post" enctype="multipart/form-data" id="certform" novalidate>
        <input type="hidden" name="mode" value="file">
        <?php if ($errors): ?><div class="cerr"><?= isset($errors['_']) ? e($errors['_']) : 'Проверьте поля, отмеченные красным.' ?></div><?php endif; ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><label for="c_website">Сайт</label><input id="c_website" name="website" tabindex="-1" autocomplete="off"></div>
        <fieldset class="csec">
          <legend><span>1</span>Скачайте и заполните бланк</legend>
          <p class="csec-note">Заполните бланк в Word, распечатайте, подпишите и поставьте печать. Загрузить можно и сам файл Word, и скан или фото подписанной заявки.</p>
          <div class="cdocs">
            <a class="cdoc" href="/certification.php?blank=zayavka"><span class="ic">W</span><span><b>Бланк заявки на сертификацию</b><small>Word, пустой</small></span><span class="dl">Скачать</span></a>
            <a class="cdoc" href="/certification.php?blank=dogovor"><span class="ic">W</span><span><b>Бланк договора на сертификацию</b><small>Word, пустой</small></span><span class="dl">Скачать</span></a>
          </div>
        </fieldset>
        <fieldset class="csec">
          <legend><span>2</span>Загрузите заполненную заявку</legend>
          <p class="csec-note">Заявка и, если готов, договор. Можно добавить свидетельство о регистрации, ТУ, паспорт качества, протоколы. PDF, JPG, PNG, Word или Excel, до 10 МБ каждый, не больше <?= CERT_FILES_MAX ?> файлов.</p>
          <div class="cf<?= isset($errors['files']) ? ' bad' : '' ?>">
            <label class="cdrop" for="c_files"><input type="file" id="c_files" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" data-required="1"><b>Выберите файлы</b><span id="c_files_list">или перетащите их сюда</span></label>
            <?php if (isset($errors['files'])): ?><div class="msg"><?= e($errors['files']) ?></div><?php endif; ?>
          </div>
        </fieldset>
        <fieldset class="csec">
          <legend><span>3</span>Контакты для связи</legend>
          <div class="cgrid">
            <?php foreach ($FO as $k => $f) cfield($k, $f, $val, $errors); ?>
          </div>
          <label class="ccheck<?= isset($errors['consent']) ? ' bad' : '' ?>" style="margin-top:18px"><input type="checkbox" name="consent" value="1" <?= !empty($_POST['consent']) ? 'checked' : '' ?>> Согласен на обработку персональных данных</label>
          <button class="btn btn-o csubmit" type="submit">Отправить заявку →</button>
        </fieldset>
      </form>
<?php else: ?>
      <form class="cform" method="post" enctype="multipart/form-data" id="certform" novalidate>
        <input type="hidden" name="mode" value="online">
        <?php if ($errors): ?><div class="cerr"><?= isset($errors['_']) ? e($errors['_']) : 'Проверьте поля, отмеченные красным.' ?></div><?php endif; ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><label for="c_website">Сайт</label><input id="c_website" name="website" tabindex="-1" autocomplete="off"></div>
        <datalist id="basis-list"><option value="Устава"><option value="Свидетельства о государственной регистрации"><option value="Патента"><option value="Доверенности"></datalist>

        <?php $n = 0; foreach (cert_sections() as $title => $fields): $n++; ?>
        <fieldset class="csec">
          <legend><span><?= $n ?></span><?= e($title) ?></legend>
          <?php if ($n === 3): ?><p class="csec-note">Необязательно: если заполните, реквизиты сразу попадут в договор.</p><?php endif; ?>
          <div class="cgrid">
            <?php foreach ($fields as $k => $f) cfield($k, $f, $val, $errors); ?>
          </div>
        </fieldset>
        <?php endforeach; ?>

        <fieldset class="csec">
          <legend><span>4</span>Документы</legend>
          <p class="csec-note">Необязательно. Можно приложить свидетельство о регистрации, технические условия, паспорт качества, протоколы испытаний. PDF, JPG, PNG, Word или Excel, до 10 МБ каждый, не больше <?= CERT_FILES_MAX ?> файлов.</p>
          <div class="cf<?= isset($errors['files']) ? ' bad' : '' ?>">
            <label class="cdrop" for="c_files"><input type="file" id="c_files" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx"><b>Выберите файлы</b><span id="c_files_list">или перетащите их сюда</span></label>
            <?php if (isset($errors['files'])): ?><div class="msg"><?= e($errors['files']) ?></div><?php endif; ?>
          </div>
        </fieldset>

        <fieldset class="csec">
          <legend><span>5</span>Подтверждение</legend>
          <details class="cobl"><summary>Обязательства заявителя (как в бланке заявки)</summary><ul><?php foreach (CERT_OBLIGATIONS as $o): ?><li><?= e($o) ?></li><?php endforeach; ?></ul></details>
          <label class="ccheck<?= isset($errors['agree']) ? ' bad' : '' ?>"><input type="checkbox" name="agree" value="1" <?= !empty($_POST['agree']) ? 'checked' : '' ?>> Ознакомлен с обязательствами заявителя и принимаю их</label>
          <label class="ccheck<?= isset($errors['consent']) ? ' bad' : '' ?>"><input type="checkbox" name="consent" value="1" <?= !empty($_POST['consent']) ? 'checked' : '' ?>> Согласен на обработку персональных данных</label>
          <button class="btn btn-o csubmit" type="submit">Отправить и получить документы →</button>
        </fieldset>
      </form>
<?php endif; ?>
      </div>

      <aside class="csteps">
        <h3>Как это работает</h3>
        <?php if ($mode === 'file'): ?>
        <ol>
          <li><b>Скачайте бланк</b> заявки и заполните его в Word.</li>
          <li><b>Подпишите и поставьте печать.</b> Можно загрузить и неподписанный Word, а оригинал передать позже.</li>
          <li><b>Загрузите файлы</b> и оставьте контакты.</li>
          <li><b>Мы свяжемся с вами</b>, уточним схему и выставим счёт.</li>
        </ol>
        <?php else: ?>
        <ol>
          <li><b>Заполните форму.</b> Займёт около 10 минут. Поля со звёздочкой обязательны.</li>
          <li><b>Скачайте заявку и договор.</b> Мы заполним их по нашим бланкам.</li>
          <li><b>Подпишите и поставьте печать</b>, привезите или пришлите скан.</li>
          <li><b>Получите сертификат</b> после испытаний и оценки соответствия.</li>
        </ol>
        <?php endif; ?>
        <p>Есть вопросы по заполнению? Позвоните:</p>
        <a class="ph" href="tel:<?= e(tel_href(setting('phone'))) ?>"><?= e(setting('phone')) ?></a>
      </aside>
    </div>
  </section>
<?php endif; ?>
</main>
<script>
(function(){
  var f=document.getElementById('certform');if(!f)return;
  var inp=document.getElementById('c_files'),lst=document.getElementById('c_files_list'),drop=inp.closest('.cdrop');
  function show(){var n=[].map.call(inp.files,function(x){return x.name});lst.textContent=n.length?n.join(', '):'или перетащите их сюда';drop.classList.toggle('has',n.length>0)}
  inp.addEventListener('change',show);
  ['dragover','dragenter'].forEach(function(e){drop.addEventListener(e,function(ev){ev.preventDefault();drop.classList.add('over')})});
  ['dragleave','drop'].forEach(function(e){drop.addEventListener(e,function(){drop.classList.remove('over')})});
  drop.addEventListener('drop',function(ev){ev.preventDefault();if(ev.dataTransfer&&ev.dataTransfer.files.length){inp.files=ev.dataTransfer.files;show()}});
  var prod=document.getElementById('c_production'),batch=document.getElementById('c_batch');
  function tb(){batch.closest('.cf').style.display=prod.value==='batch'?'':'none'}if(prod&&batch){prod.addEventListener('change',tb);tb()}
  f.addEventListener('submit',function(e){
    var bad=null;
    [].forEach.call(f.querySelectorAll('[required]'),function(el){var c=el.closest('.cf');var empty=!el.value.trim();c.classList.toggle('bad',empty);if(empty&&!bad)bad=el});
    ['agree','consent'].forEach(function(n){var el=f.querySelector('[name='+n+']');if(!el)return;var l=el.closest('.ccheck');l.classList.toggle('bad',!el.checked);if(!el.checked&&!bad)bad=el});
    if(inp.getAttribute('data-required')&&!inp.files.length){var c=inp.closest('.cf');c.classList.add('bad');if(!bad)bad=drop}
    if(bad){e.preventDefault();bad.focus();bad.scrollIntoView({block:'center'});return}
    var b=f.querySelector('.csubmit');b.disabled=true;b.textContent='Отправляем…';
  });
  var first=f.querySelector('.cf.bad input, .cf.bad textarea');if(first)first.focus();
})();
</script>
<?php site_footer();
