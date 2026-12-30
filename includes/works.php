<?php
/**
 * Ход работ по заявкам на сертификацию: этапы, поля этапа, номера без повторов, уведомления.
 */
declare(strict_types=1);
require_once __DIR__ . '/samples.php';

/**
 * Этапы. fields — что сотрудник заполняет на этом этапе, need — без чего нельзя нажать кнопку,
 * done — надпись на кнопке, log — запись в истории.
 */
const WORK_STAGES = [
    1 => ['name' => 'Регистрация', 'color' => '#2F80ED', 'done' => 'Зарегистрировать',
          'fields' => ['app_no', 'app_date', 'company', 'phone', 'email', 'product', 'volume', 'kind', 'scheme', 'executor', 'due_date'], 'need' => ['app_no', 'app_date', 'company', 'product'], 'log' => 'Заявка зарегистрирована'],
    2 => ['name' => 'Направление и образцы', 'color' => '#7E57C2', 'done' => 'Образцы приняты',
          'fields' => [], 'need' => ['@dirs'], 'log' => 'Направление выдано, образцы приняты'],
    3 => ['name' => 'Испытания', 'color' => '#E2B93B', 'done' => 'Испытания завершены',
          'fields' => ['test_from', 'test_to'], 'need' => ['test_to'], 'log' => 'Испытания завершены'],
    4 => ['name' => 'Протокол', 'color' => '#F2994A', 'done' => 'Протоколы готовы',
          'fields' => [], 'need' => ['@prots'], 'log' => 'Протокол готов'],
    5 => ['name' => 'Сертификат', 'color' => '#F47B20', 'done' => 'Передать на печать',
          'fields' => ['cert_no', 'cert_date', 'cert_valid'], 'need' => ['cert_no', 'cert_date'], 'log' => 'Сертификат оформлен'],
    6 => ['name' => 'Печать', 'color' => '#9B51E0', 'done' => 'Распечатан — готов к выдаче',
          'fields' => [], 'need' => [], 'log' => 'Сертификат распечатан, готов к выдаче'],
    7 => ['name' => 'Готов к выдаче', 'color' => '#27AE60', 'done' => 'Выдан клиенту',
          'fields' => ['issued_to', 'issued_date'], 'need' => ['issued_date'], 'log' => 'Сертификат выдан'],
    8 => ['name' => 'Завершено', 'color' => '#8A96A3', 'done' => '', 'fields' => [], 'need' => [], 'log' => ''],
];

const WORK_FIELDS = [
    'app_no' => ['№ заявки', 'num'], 'app_date' => ['Дата заявки', 'date'], 'company' => ['Компания-заявитель', 'company'],
    'phone' => ['Телефон', 'text'], 'email' => ['Email клиента', 'text'], 'product' => ['Продукция', 'area'],
    'volume' => ['Объём продукции', 'text'], 'executor' => ['Исполнитель', 'text'],
    'kind' => ['Вид', 'kind'], 'scheme' => ['Схема', 'text'], 'due_date' => ['Срок выдачи', 'date'],
    'dir_no' => ['№ направления', 'num'], 'dir_date' => ['Дата направления', 'date'], 'qty' => ['Кол-во образцов', 'text'],
    'delivered_by' => ['Представил образцы (Ф.И.О.)', 'text'], 'rec_no' => ['№ в журнале образцов', 'num'],
    'test_from' => ['Испытания с', 'date'], 'test_to' => ['Испытания по', 'date'],
    'prot_no' => ['№ протокола', 'num'], 'prot_date' => ['Дата протокола', 'date'],
    'cert_no' => ['№ сертификата', 'num'], 'cert_date' => ['Дата сертификата', 'date'], 'cert_valid' => ['Действует до', 'date'],
    'issued_to' => ['Кому выдан', 'text'], 'issued_date' => ['Дата выдачи', 'date'], 'note' => ['Примечание', 'area'],
];

/** Номера без повторов в году: поле → [колонка ключа, подпись, проверять ли также журнал образцов]. */
const WORK_UNIQUE = [
    'app_no'  => ['app_key', '№ заявки', false],
    'cert_no' => ['cert_key', '№ сертификата', false],
];

function work_stage_pill(int $st): string
{
    $s = WORK_STAGES[$st] ?? WORK_STAGES[1];
    return '<span class="pill" style="--c:' . $s['color'] . '">' . e($st === 1 ? 'Новая — регистрация' : $s['name']) . '</span>';
}

/** Занят ли номер: сначала в заявках, потом (для направлений и протоколов) в журнале образцов. */
function work_taken(string $field, ?string $value, int $year, int $workId = 0): ?string
{
    if ($field === 'rec_no') {
        $r = sample_taken('rec_no', $value, $year, 0);
        return $r ? '№ направления уже занят: ' . preg_replace('/^.*?занят: /u', '', sample_taken_text('rec_no', $r)) : null;
    }
    if ($field === 'prot_no') return protocol_taken($value, $year);
    if (!isset(WORK_UNIQUE[$field])) return null;
    [$col, $label] = WORK_UNIQUE[$field];
    $key = sample_key($value);
    if ($key === null) return null;
    $w = q("SELECT id, app_no, company FROM works WHERE year = ? AND $col = ? AND id <> ? LIMIT 1", [$year, $key, $workId])->fetch();
    return $w ? $label . ' уже занят: заявка № ' . ($w['app_no'] ?: '—') . ($w['company'] ? ', ' . $w['company'] : '') : null;
}

/** Занят ли номер протокола (журнал протоколов и старые записи журнала направлений). */
function protocol_taken(?string $value, int $year, int $exceptProt = 0): ?string
{
    $key = sample_key($value);
    if ($key === null) return null;
    $p = q('SELECT id, prot_no, prot_date, dir_no, product FROM protocols WHERE year = ? AND prot_key = ? AND id <> ? LIMIT 1', [$year, $key, $exceptProt])->fetch();
    if ($p) return '№ протокола уже занят: ' . $p['prot_no'] . ($p['prot_date'] ? ' от ' . ru_d($p['prot_date']) : '') . ($p['dir_no'] ? ', направление № ' . $p['dir_no'] : '');
    $own = $exceptProt ? (int)q('SELECT sample_id FROM protocols WHERE id = ?', [$exceptProt])->fetchColumn() : 0;
    $r = q('SELECT id, rec_no, rec_date, company, product FROM samples WHERE year = ? AND prot_key = ? AND id <> ? LIMIT 1', [$year, $key, $own])->fetch();
    return $r ? '№ протокола уже указан в журнале направлений: направление № ' . $r['rec_no'] : null;
}

/** Какие этапы ведёт пользователь. Администратор может действовать на любом этапе. */
function user_stages(array $u): array
{
    return array_values(array_filter(array_map('intval', explode(',', (string)($u['stages'] ?? ''))), fn($s) => isset(WORK_STAGES[$s])));
}

/** Эксперт ставит сроки (срок продукции по направлениям и ожидаемую готовность заявки). Отметка — «9» в users.stages. */
const EXPERT_FLAG = 9;
function is_expert(array $u): bool
{
    return !is_staff($u) || in_array(EXPERT_FLAG, array_map('intval', explode(',', (string)($u['stages'] ?? ''))), true);
}

function can_act(array $u, int $stage): bool
{
    if ($stage === 7) return !is_staff($u);   // выдаёт сертификат только администратор
    return $stage < 8 && (!is_staff($u) || in_array($stage, user_stages($u), true));
}

/** Уведомить всех, кто ведёт этап; если таких нет — администраторов. */
function notify_stage(int $stage, int $workId, string $text, int $exceptUser = 0): void
{
    $ids = [];
    foreach (q('SELECT id, role, stages FROM users')->fetchAll() as $u) {
        if ((int)$u['id'] === $exceptUser) continue;
        if ($stage !== 7 && in_array($stage, user_stages($u), true)) $ids[] = (int)$u['id'];
    }
    if (!$ids) foreach (q("SELECT id FROM users WHERE role <> 'staff' OR role IS NULL")->fetchAll(PDO::FETCH_COLUMN) as $id) if ((int)$id !== $exceptUser) $ids[] = (int)$id;
    foreach (array_unique($ids) as $id) q('INSERT INTO notices (user_id, work_id, text, created_at) VALUES (?,?,?,?)', [$id, $workId, $text, now()]);
}

function work_log(int $workId, string $user, string $what): void
{
    q('INSERT INTO work_log (work_id, user_name, at, what) VALUES (?,?,?,?)', [$workId, $user, now(), $what]);
}

function work_title(array $w): string
{
    return ($w['app_no'] ? 'Заявка № ' . $w['app_no'] : 'Новая заявка') . ($w['company'] ? ' · ' . $w['company'] : '');
}

/** Заявки с сайта (онлайн-сертификация), которых ещё нет в ходе работ, — на этап «Регистрация». */
function import_web_requests(): void
{
    $rows = q("SELECT c.id, c.created_at, c.org_name, c.inn, c.phone, c.email, c.product FROM cert_requests c
               LEFT JOIN works w ON w.cert_request_id = c.id WHERE w.id IS NULL AND c.status <> 'rejected' AND c.created_at >= ? ORDER BY c.id",
               [date('Y-m-d', strtotime('-60 days'))])->fetchAll();
    foreach ($rows as $c) {
        $t = now();
        q('INSERT INTO works (year, stage, stage_since, source, cert_request_id, company, company_inn, phone, email, product, created_by, created_at, updated_at) VALUES (?,1,?,?,?,?,?,?,?,?,?,?,?)',
            [(int)date('Y'), $t, 'web', (int)$c['id'], $c['org_name'], $c['inn'], $c['phone'], $c['email'], $c['product'], 'сайт', $t, $t]);
        $id = (int)db()->lastInsertId();
        work_log($id, 'сайт', 'Заявка поступила с сайта');
        notify_stage(1, $id, 'Новая заявка с сайта: ' . $c['org_name']);
    }
}

/** Заявка выдана — направления по ней тоже «Выдан». */
function sync_sample(array $w, string $user): void
{
    if ((int)$w['stage'] >= 8) q("UPDATE samples SET status = 'issued', updated_by = ?, updated_at = ? WHERE work_id = ?", [$user, now(), $w['id']]);
}

/** Дней на текущем этапе. */
function stage_days(?string $since): int
{
    return $since ? max(0, (int)floor((strtotime(date('Y-m-d')) - strtotime(substr($since, 0, 10))) / 86400)) : 0;
}

/**
 * Следующий порядковый номер в году: увеличивается последнее число в номере,
 * остальное берётся как у последнего номера: 188-КО/НТЦ-СТС → 189-КО/НТЦ-СТС, KG 417/057.0921 → KG 417/057.0922.
 * Возвращает [следующий номер, последний использованный номер целиком].
 */
function next_number(string $field, int $year): array
{
    $vals = match ($field) {
        'rec_no'  => q("SELECT rec_no FROM samples WHERE year = ? AND rec_no IS NOT NULL AND rec_no <> ''", [$year])->fetchAll(PDO::FETCH_COLUMN),
        'prot_no' => array_merge(q("SELECT prot_no FROM protocols WHERE year = ? AND prot_no IS NOT NULL AND prot_no <> ''", [$year])->fetchAll(PDO::FETCH_COLUMN),
                                 q("SELECT prot_no FROM samples WHERE year = ? AND prot_no IS NOT NULL AND prot_no <> ''", [$year])->fetchAll(PDO::FETCH_COLUMN)),
        'eo_no' => q("SELECT row_no FROM eo WHERE year = ? AND row_no IS NOT NULL AND row_no <> ''", [$year])->fetchAll(PDO::FETCH_COLUMN),
        'app_no' => q("SELECT app_no FROM works WHERE year = ? AND app_no IS NOT NULL AND app_no <> ''", [$year])->fetchAll(PDO::FETCH_COLUMN),
        'cert_no' => array_merge(q("SELECT cert_no FROM works WHERE year = ? AND cert_no IS NOT NULL AND cert_no <> ''", [$year])->fetchAll(PDO::FETCH_COLUMN),
                                 q("SELECT cert_no FROM protocols WHERE year = ? AND cert_no IS NOT NULL AND cert_no <> ''", [$year])->fetchAll(PDO::FETCH_COLUMN)),
        default => [],
    };
    $max = -1; $best = null;
    foreach ($vals as $v) {
        $v = (string)$v;
        if (!preg_match_all('/\d+/u', $v, $m, PREG_OFFSET_CAPTURE)) continue;
        // в номере протокола «672-СО/НТЦ СТС» порядковое — первое число, в сертификате «KG 417/057.0921» — последнее
        $g = $field === 'prot_no' ? $m[0][0] : end($m[0]);
        if ((int)$g[0] >= $max) { $max = (int)$g[0]; $best = [$v, $g[0], $g[1]]; }
    }
    if (!$best) return [$field === 'prot_no' ? '1-СО/НТЦ СТС' : '1', ''];
    [$v, $digits, $pos] = $best;
    $n = str_pad((string)($max + 1), strlen($digits), '0', STR_PAD_LEFT);
    $next = substr($v, 0, $pos) . $n . substr($v, $pos + strlen($digits));
    $next = preg_replace('/^№\s*/u', '', $next);
    if (preg_match('/^\d+[а-яa-z]$/iu', $next)) $next = $n; // «1а» → «2»
    return [$next, $v];
}

/** Заявка по номеру: сначала в указанном году, потом в любом (последняя). */
function find_work_by_no(?string $appNo, ?int $year = null): ?array
{
    $key = sample_key($appNo);
    if ($key === null) return null;
    if ($year && ($w = q('SELECT * FROM works WHERE app_key = ? AND year = ? LIMIT 1', [$key, $year])->fetch())) return $w;
    $w = q('SELECT * FROM works WHERE app_key = ? ORDER BY year DESC, id DESC LIMIT 1', [$key])->fetch() ?: null;
    // «293-296» — одно направление на несколько заявок: связываем с первой
    if (!$w && preg_match('/^(\d+)\s*[-–]\s*\d+$/u', (string)$appNo, $m)) return find_work_by_no($m[1], $year);
    return $w;
}

/** Подходит ли направление к ссылке из таблицы: совпадает № заявки и дата (± 10 дней), если они указаны. */
function dir_matches(array $s, ?string $dirDate, ?string $appNo): bool
{
    if ($appNo && !empty($s['app_no'])) {
        $a = sample_key($appNo); $b = sample_key($s['app_no']);
        if ($a !== $b && !str_starts_with((string)$b, (string)$a . '-') && !str_starts_with((string)$a, (string)$b . '-')) return false;
    }
    if ($dirDate && !empty($s['rec_date']) && abs(strtotime($dirDate) - strtotime($s['rec_date'])) > 10 * 86400) return false;
    return true;
}

/** Направление по номеру из ссылки «Направ№… от … Заявка №…»: год по дате, проверка заявки и даты. */
function find_dir_for_link(string $dirNo, ?string $dirDate, ?string $appNo, int $year): ?array
{
    $key = sample_key($dirNo);
    if ($key === null) return null;
    $y = $dirDate ? (int)substr($dirDate, 0, 4) : $year;
    foreach (q('SELECT * FROM samples WHERE rec_key = ? ORDER BY (year = ?) DESC, year DESC', [$key, $y])->fetchAll() as $s)
        if (($dirDate ? (int)$s['year'] === $y : true) && dir_matches($s, $dirDate, $appNo)) return $s;
    return null;
}

/** Направления и протоколы заявки. */
function work_dirs(int $workId): array
{
    return $workId ? q('SELECT * FROM samples WHERE work_id = ? ORDER BY ' . num_order('rec_no') . ', id', [$workId])->fetchAll() : [];
}
function work_prots(int $workId): array
{
    return $workId ? q('SELECT * FROM protocols WHERE work_id = ? ORDER BY ' . num_order('prot_no') . ', id', [$workId])->fetchAll() : [];
}

/** Сортировка номера как числа (9 раньше 10) в MySQL и SQLite. */
function num_order(string $col, string $dir = 'ASC'): string
{
    $cast = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? "CAST($col AS INTEGER)" : "CAST($col AS UNSIGNED)";
    return "$cast $dir, $col $dir";
}

/** Протокол появился или изменился — переносим его номер и статус в строку журнала направлений. */
function sync_protocol_to_sample(array $p, string $user): void
{
    if (empty($p['sample_id'])) return;
    $status = ($p['status'] ?? '') === 'issued' ? 'issued' : 'protocol';
    try {
        q('UPDATE samples SET prot_no = ?, prot_key = ?, prot_date = ?, status = ?, updated_by = ?, updated_at = ? WHERE id = ?',
          [$p['prot_no'], sample_key($p['prot_no']), $p['prot_date'], $status, $user, now(), $p['sample_id']]);
    } catch (PDOException $e) { /* в старом журнале этот номер стоит у другой строки — оставляем как было */ }
}

/** Для перенесённых из Google Таблицы заявок — этап по тому, что уже есть в журналах. */
function recompute_imported_stages(): void
{
    foreach (q("SELECT id, stage FROM works WHERE source = 'import' AND (note IS NULL OR note NOT LIKE '%аннулирован%')")->fetchAll() as $w) {
        $id = (int)$w['id'];
        $prots = q('SELECT status FROM protocols WHERE work_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
        $dirs = (int)q('SELECT COUNT(*) FROM samples WHERE work_id = ?', [$id])->fetchColumn();
        $st = $prots ? (in_array('issued', $prots, true) ? 8 : 5) : ($dirs ? 3 : 2);
        if ($st !== (int)$w['stage']) q('UPDATE works SET stage = ?, stage_since = COALESCE(stage_since, ?) WHERE id = ?', [$st, now(), $id]);
    }
}

/** Срок направления: дата и сколько осталось; красный — просрочено, жёлтый — 2 дня и меньше. */
function due_cell(?string $due, bool $done): string
{
    if (!$due) return '<span class="mut">—</span>';
    $days = (int)floor((strtotime($due) - strtotime(date('Y-m-d'))) / 86400);
    if ($done) return '<span class="duec ok">' . e(ru_d($due)) . '<small>✓ выполнено</small></span>';
    $txt = $days < 0 ? 'просрочено на ' . -$days . ' ' . plural(-$days, 'день', 'дня', 'дней') : ($days === 0 ? 'сегодня' : 'осталось ' . $days . ' ' . plural($days, 'день', 'дня', 'дней'));
    return '<span class="duec ' . ($days < 0 ? 'r' : ($days <= 2 ? 'y' : '')) . '">' . e(ru_d($due)) . '<small>' . $txt . '</small></span>';
}

/** Вкладки трёх журналов — как листы в Google Таблице. */
function journal_tabs(string $active, int $year): string
{
    $tabs = [
        'control'   => ['/admin/control.php', 'Сводка', null],
        'works'     => ['/admin/works.php', 'Заявки', (int)q('SELECT COUNT(*) FROM works WHERE year = ?', [$year])->fetchColumn()],
        'samples'   => ['/admin/samples.php', 'Направления', (int)q('SELECT COUNT(*) FROM samples WHERE year = ?', [$year])->fetchColumn()],
        'protocols' => ['/admin/protocols.php', 'Протоколы', (int)q('SELECT COUNT(*) FROM protocols WHERE year = ?', [$year])->fetchColumn()],
        'certs'     => ['/admin/certs.php', 'Сертификаты', (int)q('SELECT COUNT(*) FROM works WHERE stage BETWEEN 5 AND 7')->fetchColumn()],
        'eo'        => ['/admin/eo.php', 'Единое окно', (int)q('SELECT COUNT(*) FROM eo WHERE year = ?', [$year])->fetchColumn()],
    ];
    $h = '<nav class="jtabs" aria-label="Журналы">';
    foreach ($tabs as $k => [$href, $label, $n]) $h .= '<a href="' . $href . ($n === null ? '' : '?year=' . $year) . '" class="' . ($k === $active ? 'on' : '') . ($n === null ? ' one' : '') . '"><b>' . e($label) . '</b>' . ($n === null ? '' : '<em>' . $n . '</em>') . '</a>';
    return $h . '</nav>';
}

/** Кнопка «Взять № …» под полем номера. */
function take_button(string $field, string $inputId, ?int $year = null): string
{
    [$next, $last] = next_number($field, $year ?? (int)date('Y'));
    return '<div class="takeno"><button type="button" class="btn sm take" data-for="' . e($inputId) . '" data-v="' . e($next) . '">Взять № ' . e($next) . '</button>'
        . '<span class="hint">' . ($last !== '' ? 'последний: ' . e($last) : 'первый в этом году') . '</span></div>';
}

/** Панель «Следующие свободные номера» над журналами. */
function next_numbers_panel(?int $year = null): string
{
    $year = $year ?? (int)date('Y');
    $h = '<div class="nextnums"><span class="lbl">Следующие свободные номера:</span>';
    foreach (['app_no' => 'Заявка', 'rec_no' => 'Направление', 'prot_no' => 'Протокол', 'cert_no' => 'Сертификат'] as $f => $l) {
        [$nx, $ls] = next_number($f, $year);
        $h .= '<span class="nn" title="' . ($ls !== '' ? 'Последний: ' . e($ls) : 'В этом году ещё не было') . '"><small>' . e($l) . '</small><b>№ ' . e($nx) . '</b></span>';
    }
    return $h . '</div>';
}

/** Общий скрипт форм журналов: кнопки «Взять №» и проверка номера на лету. */
function journal_js(string $checkUrl, int $id, int $year): string
{
    return '<script>(function(){var U=' . json_encode($checkUrl) . ',id=' . $id . ',Y="' . $year . '";
  [].forEach.call(document.querySelectorAll(".take"),function(b){b.addEventListener("click",function(){
    var i=document.getElementById(b.dataset.for);i.value=b.dataset.v;i.dispatchEvent(new Event("input"));i.focus();
    var f=i.form,d=f&&f.querySelector("input[type=date]");if(d&&!d.value)d.value=new Date().toISOString().slice(0,10)})});
  [].forEach.call(document.querySelectorAll("[data-check]"),function(inp){
    var box=inp.parentNode.querySelector(".chk"),tm;if(!box)return;
    function run(){var v=inp.value.trim();if(!v){box.textContent="";inp.classList.remove("bad","good");return}
      var d=inp.form&&inp.form.querySelector("input[type=date]"),y=(d&&d.value||"").slice(0,4)||Y;
      fetch(U+"?check=1&f="+inp.dataset.check+"&v="+encodeURIComponent(v)+"&year="+y+"&id="+id,{credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){
        inp.classList.toggle("bad",!j.ok);inp.classList.toggle("good",j.ok);box.className="chk "+(j.ok?"ok":"no");box.textContent=j.ok?"✓ Номер свободен":"✖ "+j.msg})}
    inp.addEventListener("input",function(){clearTimeout(tm);tm=setTimeout(run,350)});if(inp.value)run();
  });})();</script>';
}

/**
 * «Мои дела»: заявки, которые сейчас ждут именно этого человека.
 * Сотрудник — его этапы; администратор — его этапы, этапы без ответственного и выдача (7).
 * Сначала просроченные, потом те, что дольше ждут.
 */
function my_task_stages(array $u): array
{
    $mine = array_values(array_filter(user_stages($u), fn($s) => $s >= 1 && $s <= 7 && ($s !== 7 || !is_staff($u))));
    if (is_staff($u)) return $mine;
    $taken = [];
    foreach (q("SELECT stages FROM users WHERE role = 'staff'")->fetchAll(PDO::FETCH_COLUMN) as $s)
        foreach (array_map('intval', explode(',', (string)$s)) as $n) $taken[$n] = true;
    for ($n = 1; $n <= 7; $n++) if (empty($taken[$n]) || $n === 7) $mine[] = $n;
    $mine = array_values(array_unique($mine));
    sort($mine);
    return $mine;
}

function my_tasks(array $u, int $limit = 0): array
{
    $st = my_task_stages($u);
    if (!$st) return [];
    $rows = q('SELECT * FROM works WHERE stage IN (' . implode(',', $st) . ')')->fetchAll();
    $today = date('Y-m-d');
    foreach ($rows as &$w) {
        $w['_wait'] = stage_days($w['stage_since']);
        $w['_late'] = $w['due_date'] && $w['due_date'] < $today;
        $w['_soon'] = !$w['_late'] && $w['due_date'] && $w['due_date'] <= date('Y-m-d', strtotime('+3 days'));
    }
    unset($w);
    usort($rows, fn($a, $b) => [$b['_late'], $b['_soon'], $b['_wait'], (int)$a['id']] <=> [$a['_late'], $a['_soon'], $a['_wait'], (int)$b['id']]);
    return $limit ? array_slice($rows, 0, $limit) : $rows;
}

/** Одна строка дела: этап, кто/что, сколько ждёт, кнопка следующего шага. */
function task_row(array $w, array $u, string $return): string
{
    $st = (int)$w['stage']; $s = WORK_STAGES[$st];
    $title = trim(($w['cert_no'] && $st >= 6 ? $w['cert_no'] : ($w['app_no'] ? 'Заявка № ' . $w['app_no'] : 'Новая заявка с сайта')));
    $meta = [];
    $meta[] = $w['company'] ?: '—';
    if ($w['product']) $meta[] = mb_strimwidth((string)$w['product'], 0, 60, '…');
    $flag = $w['_late'] ? '<span class="td-flag late">просрочено · срок ' . e(ru_d($w['due_date'])) . '</span>'
        : ($w['_soon'] ? '<span class="td-flag soon">срок ' . e(ru_d($w['due_date'])) . '</span>' : '');
    $wait = ($w['_wait'] === 0 ? 'пришло сегодня' : 'ждёт ' . $w['_wait'] . ' дн.')
        . (!empty($w['issue_plan']) ? ' · выдача ' . ru_d($w['issue_plan']) : (!empty($w['eta_date']) ? ' · готовность ~' . ru_d($w['eta_date']) : ''));
    $card = '/admin/works.php?id=' . (int)$w['id'];
    if ($st === 6 && can_act($u, 6)) {
        $btn = '<form method="post" action="/admin/works.php">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$w['id'] . '"><input type="hidden" name="action" value="advance"><input type="hidden" name="return" value="' . e($return) . '"><button class="btn pr" type="submit">Распечатан ✓</button></form>';
    } else {
        $href = $st === 5 ? '/admin/certs.php?t=prep' : ($st === 7 ? '/admin/certs.php?t=ready' : $card);
        $btn = '<a class="btn pr" href="' . e($href) . '">' . e($s['done']) . ' →</a>';
    }
    return '<div class="td-row' . ($w['_late'] ? ' is-late' : '') . '" style="--c:' . e($s['color']) . '">'
        . '<span class="td-st">' . e($s['name']) . '</span>'
        . '<a class="td-main" href="' . e($card) . '"><b>' . e($title) . '</b><small>' . e(implode(' · ', $meta)) . '</small></a>'
        . '<span class="td-when">' . $flag . '<small>' . e($wait) . '</small></span>'
        . '<span class="td-act">' . $btn . '</span></div>';
}
