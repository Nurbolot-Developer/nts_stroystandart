<?php
/**
 * Перенос журналов из Google Таблицы: файлом Excel (все листы сразу) или копированием одного листа.
 * Листы: «Заявка №», «№ Направление», «Протокол №», «Единое окно». Колонки узнаются по заголовкам.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/works.php';
require __DIR__ . '/../includes/eo.php';
require __DIR__ . '/../includes/xlsx.php';
require __DIR__ . '/_layout.php';
$user = require_admin();
$me = $user['name'] ?: $user['login'];

/* тип => [подпись, лист, журнал, пункт меню, regex названия листа, поля: поле => [подпись, regex заголовка]] */
const IMPORT_TYPES = [
    'works' => ['Заявки', 'лист «Заявка №»', '/admin/works.php', 'works', '/заявк/u', [
        'app_no'   => ['№ заявки', '/^№|номер/u'],
        'app_date' => ['Дата регистрации', '/дата/u'],
        'company'  => ['Заявитель', '/заявит/u'],
        'product'  => ['Наименование продукции', '/наимен|продукц/u'],
        'volume'   => ['Объём', '/объ[её]м|кол/u'],
        'executor' => ['Исполнитель', '/исполн/u'],
    ]],
    'samples' => ['Направления', 'лист «№ Направление»', '/admin/samples.php', 'samples', '/направлен/u', [
        'rec_no'       => ['№ направления', '/^№|номер/u'],
        'rec_date'     => ['Дата', '/^дата/u'],
        'product'      => ['Наименование образцов', '/наимен/u'],
        'raw_dir'      => ['Направление и номер заявителя', '/направлен|заявител/u'],
        'delivered_by' => ['Представил образцы', '/представ/u'],
        'qty'          => ['Кол-во', '/кол/u'],
        'arbitrage'    => ['Арбитраж («аа»)', '/^аа|арбитр/u'],
        'distribution' => ['Распределение / отправлено', '/распред|отправ/u'],
        'received_by'  => ['Принял образцы', '/принявш|принял/u'],
        'status'       => ['Статус', '/статус/u'],
        'test_date'    => ['Дата испытаний', '/провед|испытан/u'],
    ]],
    'protocols' => ['Протоколы', 'лист «Протокол №»', '/admin/protocols.php', 'protocols', '/протокол/u', [
        'row_no'        => ['№ строки', '/^№$|^№\s*п|^n$|^ч$/u'],
        'raw_link'      => ['Направление (Н) / Заявка (З)', '/направлен|заявк/u'],
        'raw_prot'      => ['№ и дата протокола', '/протокол/u'],
        'author'        => ['Составитель', '/составит/u'],
        'product'       => ['Наименование продукции', '/наимен|продукц/u'],
        'received_date' => ['Дата приёма', '/при[её]м/u'],
        'passed_by'     => ['Передал(а)', '/передал/u'],
        'status'        => ['Статус протокола', '/статус/u'],
        'raw_cert'      => ['№ сертификата / компания', '/сертиф|серфик|компан/u'],
        'cert_status'   => ['Статус сертификата', '/статус/u'],
    ]],
    'eo' => ['Единое окно', 'лист «Единое окно»', '/admin/eo.php', 'eo', '/единое|окно/u', [
        'row_no'      => ['№', '/^№$|^№\s*п|^n$/u'],
        'eo_date'     => ['Дата', '/^дата/u'],
        'raw_cert'    => ['№ сертификата и компания', '/сертиф|компан/u'],
        'prot_status' => ['Загружен протокол', '/протокол/u'],
        'cert_status' => ['Загружен сертификат', '/сертиф/u'],
        'info'        => ['Информация', '/информ/u'],
        'scans'       => ['Сканы документов', '/скан/u'],
    ]],
];
const NUM_FIELD = ['works' => 'app_no', 'samples' => 'rec_no', 'protocols' => 'row_no', 'eo' => 'row_no'];
/* без этих колонок строка — заготовка (например, только № и дата), её не переносим */
const NEED_ANY = ['works' => ['company', 'product', 'app_date'], 'samples' => ['product', 'raw_dir'], 'protocols' => ['raw_prot', 'product'], 'eo' => ['raw_cert']];

$t = (string)($_GET['t'] ?? $_POST['t'] ?? 'works');
if (!isset(IMPORT_TYPES[$t])) $t = 'works';

function fit(?string $v, int $n = 0): ?string
{
    $v = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', (string)$v)));
    if ($v === '') return null;
    return $n > 0 ? mb_substr($v, 0, $n) : $v;
}

/** Колонки → поля: по заголовкам, если первая строка похожа на заголовки, иначе по порядку. */
function map_columns(array $first, array $fields, bool &$hasHeader): array
{
    $map = []; $used = [];
    foreach ($first as $i => $h) {
        $h = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$h)));
        if ($h === '') continue;
        foreach ($fields as $f => [, $re]) {
            if (isset($used[$f]) || !preg_match($re, $h)) continue;
            $map[$i] = $f; $used[$f] = true; break;
        }
    }
    $hasHeader = count($map) >= 3 && !preg_match('/^\d+[а-яa-z]?$/u', trim((string)($first[0] ?? '')));
    if (!$hasHeader) { $map = []; $i = 0; foreach ($fields as $f => $x) $map[$i++] = $f; }
    return $map;
}

/** «№672-СО/НТЦ СТС от 23.06.2026» → [номер, дата] */
function split_no_date(string $s): array
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    $date = preg_match('/(\d{1,2}\.\d{1,2}\.\d{2,4})/u', $s, $m) ? parse_ru_date($m[1]) : null;
    $no = trim(preg_replace('/^№\s*|\s*(от|от:)?\s*\d{1,2}\.\d{1,2}\.\d{2,4}.*$/iu', '', $s), " ,.;");
    return [$no, $date];
}

/** «Н-1205 / З-758», «Направ№1205 … Заявка №758» → [направление, заявка] */
function split_link(string $s): array
{
    $d = parse_direction_cell($s);
    $dir = $d['dir_no']; $app = $d['app_no'];
    if ($dir === '' && preg_match('/(?:^|[^а-яa-z])Н\.?\s*[-№:]?\s*(\d+[а-я]?)/iu', $s, $m)) $dir = $m[1];
    if ($app === '' && preg_match('/(?:^|[^а-яa-z])З\.?\s*[-№:]?\s*(\d+[а-я]?)/iu', $s, $m)) $app = $m[1];
    if ($dir === '' && $app === '' && preg_match('/^\s*№?\s*(\d+[а-я]?)\s*$/u', $s, $m)) $dir = $m[1];
    return [$dir, $app, $d['dir_date'], $d['ext'] ?? ''];
}

function to_row(string $t, array $c, array $map): ?array
{
    $r = [];
    foreach ($map as $i => $f) $r[$f] = trim(str_replace("\r", '', (string)($c[$i] ?? '')));
    // строка, где есть только номер (заготовка на будущее), — пропускаем
    $rest = array_filter($r, fn($v, $k) => $v !== '' && $k !== NUM_FIELD[$t], ARRAY_FILTER_USE_BOTH);
    if (!$rest || !array_filter(NEED_ANY[$t], fn($k) => ($r[$k] ?? '') !== '')) return null;
    $nf = NUM_FIELD[$t];
    $r[$nf] = preg_replace('/^№\s*/u', '', $r[$nf] ?? '');
    $note = [];
    if ($t === 'works') {
        $raw = $r['app_date'] ?? '';
        $r['app_date'] = parse_ru_date($raw);
        if (!$r['app_date'] && $raw !== '') $note[] = 'В таблице вместо даты: ' . $raw;
        $r['_date'] = $r['app_date'];
        $r['_annul'] = (bool)preg_match('/ан+ул/iu', $raw);
    } elseif ($t === 'samples') {
        $r['rec_date'] = parse_ru_date($r['rec_date'] ?? '');
        $d = parse_direction_cell($r['raw_dir'] ?? '');
        $r['app_no'] = $d['app_no']; $r['app_date'] = $d['app_date']; $r['company'] = $d['company']; $r['kind'] = $d['kind'];
        $st = mb_strtolower($r['status'] ?? '');
        $r['status'] = str_contains($st, 'не выдан') ? 'accepted' : (str_contains($st, 'выдан') ? 'issued' : (str_contains($st, 'испыт') ? 'testing' : (str_contains($st, 'протокол') ? 'protocol' : 'accepted')));
        $r['_date'] = $r['rec_date'];
    } elseif ($t === 'protocols') {
        [$r['prot_no'], $r['prot_date']] = split_no_date($r['raw_prot'] ?? '');
        if ($r['prot_no'] === '' && ($r['product'] ?? '') === '') return null;
        [$r['dir_no'], $r['app_no'], $r['dir_date'], $r['ext']] = split_link($r['raw_link'] ?? '');
        $r['received_date'] = parse_ru_date($r['received_date'] ?? '');
        $raw = trim($r['status'] ?? '');
        $st = mb_strtolower($raw);
        $r['status'] = str_contains($st, 'выдан') && !str_contains($st, 'не выдан') ? 'issued' : 'ready';
        if ($st !== '' && $r['status'] !== 'issued' && !str_contains($st, 'не выбран')) $note[] = 'Статус в таблице: ' . $raw;
        $cs = mb_strtolower($r['cert_status'] ?? '');
        $r['cert_status'] = str_contains($cs, 'выдан') && !str_contains($cs, 'не ') ? 'issued' : ($cs !== '' && !str_contains($cs, 'не выбран') ? 'process' : '');
        $cert = trim(preg_replace('/\s+/u', ' ', $r['raw_cert'] ?? ''));
        $r['cert_no'] = ''; $r['company'] = $cert;
        if (preg_match('/((?:KG|КГ)\s*[\d\/.\-]+|№\s*[\w\/.\-]*\d[\w\/.\-]*)/u', $cert, $m)) {
            $r['cert_no'] = trim(preg_replace('/^№\s*/u', '', $m[1]));
            $r['company'] = trim(str_replace($m[1], '', $cert), " ,.;/-");
        }
        $r['_date'] = $r['prot_date'] ?: $r['received_date'];
    } else {
        $r['eo_date'] = parse_ru_date($r['eo_date'] ?? '');
        [$r['cert_no'], $r['company']] = eo_split_cert($r['raw_cert'] ?? '');
        $r['prot_status'] = eo_status($r['prot_status'] ?? '');
        $r['cert_status'] = eo_status($r['cert_status'] ?? '');
        $r['_date'] = $r['eo_date'];
    }
    $r['_note'] = $note;
    return $r;
}

/** Таблица (строки ячеек) → записи для переноса. */
function build_rows(string $t, array $table): array
{
    $rows = []; $problems = []; $mapInfo = []; $hasHeader = false;
    $table = array_values(array_filter($table, fn($c) => (bool)array_filter($c, fn($x) => trim((string)$x) !== '')));
    if (!$table) return [$rows, $problems, $mapInfo, $hasHeader];
    $fields = IMPORT_TYPES[$t][5];
    $map = map_columns($table[0], $fields, $hasHeader);
    if ($hasHeader) array_shift($table);
    foreach ($map as $i => $f) $mapInfo[] = [$i, $fields[$f][0]];
    $lastDate = null;
    foreach ($table as $i => $c) {
        $r = to_row($t, $c, $map);
        if (!$r) continue;
        if (!$r['_date'] && trim((string)($r[NUM_FIELD[$t]] ?? '')) === '') { $problems[] = 'Строка ' . ($i + 1 + (int)$hasHeader) . ': нет ни номера, ни даты — пропущена (' . mb_strimwidth(implode(' ', array_filter(array_map('strval', array_filter($r, 'is_string')))), 0, 60, '…') . ').'; continue; }
        if (!$r['_date']) {
            if ($lastDate) { $r['_date'] = $lastDate; $r['_note'][] = 'Дата не указана в таблице — взята из предыдущей строки.'; }
            else { $problems[] = 'Строка ' . ($i + 1 + (int)$hasHeader) . ': нет даты — пропущена.'; continue; }
        }
        $lastDate = $r['_date'];
        $rows[] = $r;
    }
    return [$rows, $problems, $mapInfo, $hasHeader];
}

/** Перенос записей одного журнала. Возвращает [перенесено, уже были, повторы номера]. */
function import_rows(string $t, array $rows, string $me): array
{
    $added = 0; $skipped = []; $dups = 0; $seen = [];
    $ins = function (string $table, array $d): int {
        q("INSERT INTO $table (" . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')', array_values($d));
        return (int)db()->lastInsertId();
    };
    // false — запись уже была до переноса (пропустить); null — повтор номера внутри таблицы (сохранить без защиты номера)
    $dupCheck = function (string $table, string $keyCol, ?string $key, int $year, string $no, array $finger = []) use (&$seen, &$skipped, &$dups) {
        if ($key === null) {
            // без номера: при повторном переносе узнаём строку по дате и содержанию
            if ($finger) {
                $w = implode(' AND ', array_map(fn($c) => "COALESCE($c, '') = ?", array_keys($finger)));
                if (q("SELECT id FROM $table WHERE $keyCol IS NULL AND $w LIMIT 1", array_map(fn($v) => (string)$v, array_values($finger)))->fetch()) { $skipped[] = '(без №)'; return false; }
            }
            return null;
        }
        if (isset($seen["$year|$key"])) { $dups++; return null; }
        if (q("SELECT id FROM $table WHERE year = ? AND $keyCol = ?", [$year, $key])->fetch()) { $skipped[] = $no; return false; }
        $seen["$year|$key"] = 1;
        return $key;
    };
    foreach ($rows as $r) {
        $year = (int)substr($r['_date'], 0, 4);
        $note = $r['_note'];
        $now = now();
        if ($t === 'works') {
            $k0 = sample_key($r['app_no']);
            $key = $dupCheck('works', 'app_key', $k0, $year, $r['app_no'], ['app_date' => $r['app_date'] ?: $r['_date'], 'company' => fit($r['company'] ?? '', 250) ?? '', 'product' => fit($r['product'] ?? '') ?? '']);
            if ($key === false) continue;
            if ($key === null && $k0 !== null) $note[] = '№ заявки повторяется в таблице — проверьте.';
            if ($r['_annul']) $note[] = 'Заявка аннулирована.';
            $id = $ins('works', ['year' => $year, 'stage' => $r['_annul'] ? 8 : 2, 'stage_since' => $now, 'source' => 'import', 'app_no' => fit($r['app_no'], 40), 'app_key' => $key,
                'app_date' => $r['app_date'] ?: $r['_date'], 'company' => fit($r['company'] ?? '', 250), 'product' => fit($r['product'] ?? ''),
                'volume' => fit($r['volume'] ?? '', 250), 'executor' => fit($r['executor'] ?? '', 160),
                'note' => $note ? implode("\n", array_unique($note)) : null, 'created_by' => $me . ' (перенос)', 'created_at' => $now, 'updated_at' => $now]);
            work_log($id, $me, 'Перенесено из Google Таблицы');
        } elseif ($t === 'samples') {
            $k0 = sample_key($r['rec_no']);
            $key = $dupCheck('samples', 'rec_key', $k0, $year, $r['rec_no'], ['rec_date' => $r['rec_date'] ?: $r['_date'], 'product' => fit($r['product'] ?? '') ?? '']);
            if ($key === false) continue;
            if ($key === null && $k0 !== null) $note[] = '№ направления повторяется в таблице — проверьте.';
            if (($r['raw_dir'] ?? '') !== '') $note[] = 'Из таблицы: ' . preg_replace('/\s+/u', ' ', $r['raw_dir']);
            $w = $r['app_no'] !== '' ? find_work_by_no($r['app_no'], $r['app_date'] ? (int)substr($r['app_date'], 0, 4) : $year) : null;
            if ($w && $r['app_date'] && $w['app_date'] && abs(strtotime($r['app_date']) - strtotime($w['app_date'])) > 10 * 86400) {
                $note[] = 'Заявка № ' . $r['app_no'] . ' от ' . ru_d($r['app_date']) . ' не совпадает по дате с заявкой в журнале (' . ru_d($w['app_date']) . ') — не связано.';
                $w = null;
            }
            $d = ['year' => $year, 'rec_no' => fit($r['rec_no'], 20), 'rec_key' => $key, 'rec_date' => $r['rec_date'] ?: $r['_date'],
                  'dir_no' => fit($r['rec_no'], 40), 'dir_key' => $key, 'dir_date' => $r['rec_date'] ?: $r['_date'],
                  'product' => fit($r['product'] ?? ''), 'company' => fit($w['company'] ?? $r['company'], 250), 'kind' => fit($r['kind'], 40),
                  'app_no' => fit($r['app_no'], 40), 'app_date' => $r['app_date'] ?: ($w['app_date'] ?? null), 'work_id' => $w ? (int)$w['id'] : 0, 'due_date' => $w['due_date'] ?? null,
                  'delivered_by' => fit($r['delivered_by'] ?? '', 160), 'qty' => fit($r['qty'] ?? '', 160), 'arbitrage' => fit($r['arbitrage'] ?? '', 160),
                  'distribution' => fit($r['distribution'] ?? '', 250), 'received_by' => fit($r['received_by'] ?? '', 160), 'status' => $r['status'], 'test_date' => fit($r['test_date'] ?? '', 60),
                  'note' => $note ? implode("\n", $note) : null, 'created_by' => $me . ' (перенос)', 'created_at' => $now, 'updated_by' => $me, 'updated_at' => $now];
            try { $sid = $ins('samples', $d); }
            catch (PDOException $e) { $d['dir_key'] = null; $sid = $ins('samples', $d); }   // dir_key занят записью прежнего журнала
            q('INSERT INTO sample_log (sample_id, user_name, at, what) VALUES (?,?,?,?)', [$sid, $me, $now, 'Перенесено из Google Таблицы']);
        } elseif ($t === 'protocols') {
            $k0 = sample_key($r['prot_no']);
            $key = $dupCheck('protocols', 'prot_key', $k0, $year, $r['prot_no'], ['prot_date' => $r['prot_date'] ?: $r['_date'], 'product' => fit(($r['product'] ?? '')) ?? '']);
            if ($key === false) continue;
            if ($key === null && $k0 !== null) $note[] = '№ протокола повторяется в таблице — проверьте.';
            $s = $r['dir_no'] !== '' && $r['ext'] === '' ? find_dir_for_link($r['dir_no'], $r['dir_date'], $r['app_no'] ?: null, $year) : null;
            if ($r['ext'] !== '') $note[] = 'Направление стороннее: ' . $r['ext'] . ' (своя нумерация) — со своим журналом не связано.';
            $app = $r['app_no'] ?: ($s['app_no'] ?? '');
            $w = $s && $s['work_id'] ? (q('SELECT * FROM works WHERE id = ?', [$s['work_id']])->fetch() ?: null) : ($app !== '' ? find_work_by_no($app) : null);
            if (($r['raw_link'] ?? '') !== '' && !$s) $note[] = 'Направление/заявка в таблице: ' . preg_replace('/\s+/u', ' ', $r['raw_link']);
            $d = ['year' => $year, 'prot_no' => fit($r['prot_no'], 80), 'prot_key' => $key, 'prot_date' => $r['prot_date'] ?: $r['_date'],
                  'sample_id' => $s ? (int)$s['id'] : 0, 'work_id' => $w ? (int)$w['id'] : 0, 'dir_no' => fit($r['dir_no'], 40), 'app_no' => fit($app, 40),
                  'author' => fit($r['author'] ?? '', 120), 'product' => fit(($r['product'] ?? '') ?: ($s['product'] ?? '')),
                  'received_date' => $r['received_date'] ?: ($s['rec_date'] ?? null), 'passed_by' => fit($r['passed_by'] ?? '', 120), 'status' => $r['status'],
                  'cert_no' => fit($r['cert_no'], 120), 'company' => fit($r['company'] ?: ($w['company'] ?? $s['company'] ?? ''), 250), 'cert_status' => $r['cert_status'],
                  'note' => $note ? implode("\n", $note) : null, 'created_by' => $me . ' (перенос)', 'created_at' => $now, 'updated_by' => $me, 'updated_at' => $now];
            $ins('protocols', $d);
            if ($key) sync_protocol_to_sample($d, $me);
        } else {
            $k0 = sample_key($r['row_no']);
            $key = $dupCheck('eo', 'row_key', $k0, $year, $r['row_no'], ['eo_date' => $r['_date'], 'company' => fit($r['company'], 250) ?? '']);
            if ($key === false) continue;
            if ($key === null && $k0 !== null) $note[] = '№ повторяется в таблице — проверьте.';
            [$wid, $pid] = eo_link($r['cert_no']);
            $ins('eo', ['year' => $year, 'row_no' => fit($r['row_no'], 20), 'row_key' => $key, 'eo_date' => $r['_date'], 'cert_no' => fit($r['cert_no'], 120), 'cert_key' => sample_key($r['cert_no']),
                'company' => fit($r['company'], 250), 'prot_status' => $r['prot_status'], 'cert_status' => $r['cert_status'],
                'info' => fit(trim(($r['info'] ?? '') . ($note ? "\n" . implode("\n", $note) : ''))), 'scans' => fit($r['scans'] ?? ''), 'work_id' => $wid, 'prot_id' => $pid,
                'created_by' => $me . ' (перенос)', 'created_at' => $now, 'updated_by' => $me, 'updated_at' => $now]);
        }
        $added++;
    }
    return [$added, $skipped, $dups];
}

/** После переноса в любом порядке: связать направления с заявками, протоколы с направлениями, единое окно с сертификатами. */
function relink_journals(): void
{
    foreach (q("SELECT id, app_no, app_date, year FROM samples WHERE (work_id IS NULL OR work_id = 0) AND app_no IS NOT NULL AND app_no <> '' AND (note IS NULL OR note NOT LIKE '%не связано%')")->fetchAll() as $s)
        if (($w = find_work_by_no($s['app_no'], $s['app_date'] ? (int)substr($s['app_date'], 0, 4) : (int)$s['year'])) && (!$s['app_date'] || !$w['app_date'] || abs(strtotime($s['app_date']) - strtotime($w['app_date'])) <= 10 * 86400))
            q('UPDATE samples SET work_id = ?, company = COALESCE(company, ?) WHERE id = ?', [$w['id'], $w['company'], $s['id']]);
    foreach (q("SELECT * FROM protocols WHERE (sample_id IS NULL OR sample_id = 0 OR work_id IS NULL OR work_id = 0) AND (note IS NULL OR note NOT LIKE '%стороннее%')")->fetchAll() as $p) {
        $sid = (int)$p['sample_id']; $wid = (int)$p['work_id'];
        if (!$sid && $p['dir_no']) {
            $s = find_dir_for_link($p['dir_no'], null, $p['app_no'] ?: null, (int)$p['year']);
            if ($s) { $sid = (int)$s['id']; $wid = $wid ?: (int)$s['work_id']; }
        }
        if (!$wid && $sid) $wid = (int)q('SELECT work_id FROM samples WHERE id = ?', [$sid])->fetchColumn();
        if (!$wid && $p['app_no'] && ($w = find_work_by_no($p['app_no']))) $wid = (int)$w['id'];
        if ($sid !== (int)$p['sample_id'] || $wid !== (int)$p['work_id']) {
            q('UPDATE protocols SET sample_id = ?, work_id = ? WHERE id = ?', [$sid, $wid, $p['id']]);
            if ($sid && $p['prot_key']) sync_protocol_to_sample(['sample_id' => $sid] + $p, 'перенос');
        }
    }
    foreach (q("SELECT id, cert_no FROM eo WHERE (work_id = 0 OR prot_id = 0) AND cert_no IS NOT NULL AND cert_no <> ''")->fetchAll() as $e) {
        [$wid, $pid] = eo_link($e['cert_no']);
        if ($wid || $pid) q('UPDATE eo SET work_id = ?, prot_id = ? WHERE id = ?', [$wid, $pid, $e['id']]);
    }
}

/** Лист Excel → тип журнала: по названию листа, иначе по заголовкам. */
function sheet_type(string $name, array $rows): ?string
{
    $n = mb_strtolower($name);
    foreach (['eo', 'protocols', 'samples', 'works'] as $t) if (preg_match(IMPORT_TYPES[$t][4], $n)) return $t;
    $first = array_values(array_filter($rows, fn($c) => (bool)array_filter($c, fn($x) => trim((string)$x) !== '')))[0] ?? [];
    $best = null; $bestN = 2;
    foreach (IMPORT_TYPES as $tt => $x) { $h = false; $m = map_columns($first, $x[5], $h); if ($h && count($m) > $bestN) { $best = $tt; $bestN = count($m); } }
    return $best;
}

/* ---------- Обработка ---------- */
$text = (string)($_POST['text'] ?? '');
$sheets = [];    // тип => [лист, записи, проблемы, колонки, есть заголовки]
$fileToken = (string)($_POST['file'] ?? '');
$err = null;
$tmpDir = ROOT . '/storage';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    @set_time_limit(600);
    @ini_set('memory_limit', '512M');
    try {
        if (!empty($_FILES['xlsx']['tmp_name']) && is_uploaded_file($_FILES['xlsx']['tmp_name'])) {
            if (!preg_match('/\.xlsx$/i', (string)$_FILES['xlsx']['name'])) throw new RuntimeException('Нужен файл Excel с расширением .xlsx. В Google Таблице: Файл → Скачать → Microsoft Excel (.xlsx).');
            if (!is_dir($tmpDir)) @mkdir($tmpDir, 0775, true);
            $fileToken = bin2hex(random_bytes(8));
            if (!move_uploaded_file($_FILES['xlsx']['tmp_name'], "$tmpDir/import-$fileToken.xlsx")) throw new RuntimeException('Не удалось сохранить файл на сервере.');
        } elseif (isset($_FILES['xlsx']) && ($_FILES['xlsx']['error'] ?? 0) === UPLOAD_ERR_INI_SIZE) {
            throw new RuntimeException('Файл слишком большой для сервера. Удалите из таблицы пустые строки или переносите листы по одному копированием.');
        }
        if ($fileToken !== '') {
            if (!preg_match('/^[a-f0-9]{16}$/', $fileToken) || !is_file("$tmpDir/import-$fileToken.xlsx")) throw new RuntimeException('Файл не найден — загрузите его ещё раз.');
            foreach (xlsx_read("$tmpDir/import-$fileToken.xlsx") as $name => $rows) {
                $st = sheet_type((string)$name, $rows);
                if (!$st || isset($sheets[$st])) continue;
                [$rr, $pp, $mi, $hh] = build_rows($st, $rows);
                $sheets[$st] = [(string)$name, $rr, $pp, $mi, $hh];
            }
            if (!$sheets) throw new RuntimeException('В файле не нашлось листов журналов (Заявка, Направление, Протокол, Единое окно).');
            $order = array_keys(IMPORT_TYPES);
            uksort($sheets, fn($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
        } elseif (trim($text) !== '') {
            [$rr, $pp, $mi, $hh] = build_rows($t, parse_tsv($text));
            $sheets[$t] = ['вставленная таблица', $rr, $pp, $mi, $hh];
        }
        if (($_POST['action'] ?? '') === 'import' && $sheets) {
            $pdo = db();
            $pdo->beginTransaction();
            $msg = [];
            foreach ($sheets as $st => [, $rr]) {
                if (!$rr) continue;
                [$added, $skipped, $dups] = import_rows($st, $rr, $me);
                $msg[] = IMPORT_TYPES[$st][0] . ': +' . $added . ($skipped ? ' (уже были: ' . count($skipped) . ')' : '') . ($dups ? ", повторов № $dups" : '');
            }
            relink_journals();
            recompute_imported_stages();
            $pdo->commit();
            if ($fileToken !== '') @unlink("$tmpDir/import-$fileToken.xlsx");
            flash('Перенесено. ' . implode(' · ', $msg) . '. Повторы и непонятные места отмечены в примечаниях.');
            redirect(count($sheets) > 1 ? '/admin/control.php' : IMPORT_TYPES[array_key_first($sheets)][2]);
        }
    } catch (RuntimeException $e) {
        $err = $e->getMessage();
    }
}
foreach (glob("$tmpDir/import-*.xlsx") ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old);

[$tLabel, $tSheet, $tBack, $tActive] = IMPORT_TYPES[$t];
admin_header('Перенос из Google Таблицы', $tActive, $user);
$total = array_sum(array_map(fn($s) => count($s[1]), $sheets));
$pill = fn(string $v) => isset(EO_ST[$v]) ? '<span class="pill" style="--c:' . EO_ST[$v][1] . '">' . EO_ST[$v][0] . '</span>' : '<span class="mut">—</span>';
?>
<div class="ph"><div><a href="<?= e($tBack) ?>" style="color:var(--muted);text-decoration:none;font-size:14px">← Журнал: <?= e(mb_strtolower($tLabel)) ?></a>
  <h1 style="margin-top:6px">Перенести из Google Таблицы</h1>
  <div class="sub">Сначала покажем, что получилось, потом сохраним. Номера, которые уже есть в журнале, не дублируются — переносить можно повторно.</div></div></div>
<?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>

<?php if (!$sheets): ?>
<div class="imp2">
  <form method="post" enctype="multipart/form-data" class="card pad">
    <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="action" value="preview">
    <h3>Весь файл сразу <span class="tag">быстрее</span></h3>
    <p class="mut">В Google Таблице: <b>Файл → Скачать → Microsoft Excel (.xlsx)</b>. Загрузите этот файл — заявки, направления, протоколы и единое окно перенесутся вместе и сразу свяжутся.</p>
    <label class="drop"><input type="file" name="xlsx" accept=".xlsx" required onchange="this.form.submit()"><b>Выбрать файл .xlsx</b><small>или перетащите сюда</small></label>
  </form>
  <form method="post" class="card pad">
    <?= csrf_field() ?><input type="hidden" name="action" value="preview"><input type="hidden" name="t" value="<?= e($t) ?>">
    <h3>Один лист копированием</h3>
    <nav class="jtabs" style="margin:6px 0 12px"><?php foreach (IMPORT_TYPES as $k => [$l]): ?><a href="?t=<?= $k ?>" class="<?= $k === $t ? 'on' : '' ?>"><b><?= e($l) ?></b></a><?php endforeach; ?></nav>
    <textarea name="text" style="width:100%;font-family:Consolas,monospace;font-size:12.5px;white-space:pre;min-height:170px" placeholder="Откройте <?= e($tSheet) ?>, нажмите на клетку A1, затем Ctrl+A и Ctrl+C. Здесь щёлкните и нажмите Ctrl+V."><?= e($text) ?></textarea>
    <div class="hint">Колонки: <?= e(implode(' · ', array_map(fn($x) => $x[0], IMPORT_TYPES[$t][5]))) ?></div>
    <button class="btn" type="submit" style="margin-top:10px">Показать, что получится</button>
  </form>
</div>
<?php else: ?>
<form method="post" class="card pad impgo">
  <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="file" value="<?= e($fileToken) ?>"><input type="hidden" name="action" value="import">
  <?php if ($fileToken === ''): ?><textarea name="text" hidden><?= e($text) ?></textarea><?php endif; ?>
  <div class="imps">
    <?php foreach ($sheets as $st => [$name, $rr, $pp]): ?><div><small>лист «<?= e($name) ?>»</small><b><?= count($rr) ?></b><span><?= e(IMPORT_TYPES[$st][0]) ?><?= $pp ? ' · ' . count($pp) . ' пропущено' : '' ?></span></div><?php endforeach; ?>
  </div>
  <div class="act"><a class="btn" href="?t=<?= e($t) ?>">Отмена</a><button class="btn pr" type="submit" onclick="var b=this;setTimeout(function(){b.disabled=true;b.textContent='Переносим… это может занять минуту'},10)">Перенести всё: <?= $total ?> <?= plural($total, 'запись', 'записи', 'записей') ?></button></div>
</form>
<?php foreach ($sheets as $st => [$name, $rr, $pp, $mi, $hh]): ?>
  <h2 style="margin:26px 0 6px"><?= e(IMPORT_TYPES[$st][0]) ?> <span class="mut" style="font-weight:500;font-size:15px">· лист «<?= e($name) ?>» · <?= count($rr) ?> <?= plural(count($rr), 'запись', 'записи', 'записей') ?><?= count($rr) > 15 ? ', показаны первые 15' : '' ?></span></h2>
  <?php if ($mi): ?><div class="hint" style="margin-bottom:8px"><?= $hh ? 'Колонки узнаны по заголовкам' : 'Заголовков нет — колонки взяты по порядку' ?>: <?= e(implode(' · ', array_map(fn($m) => ($m[0] < 26 ? chr(65 + $m[0]) : '#' . ($m[0] + 1)) . ' → ' . $m[1], $mi))) ?></div><?php endif; ?>
  <?php if ($pp): ?><div class="err" style="margin-bottom:8px"><?= implode('<br>', array_map('e', array_slice($pp, 0, 8))) ?><?= count($pp) > 8 ? '<br>…и ещё ' . (count($pp) - 8) : '' ?></div><?php endif; ?>
  <?php if ($rr): ?><div class="tbl journal"><table>
  <?php if ($st === 'works'): ?>
    <thead><tr><th>№</th><th>Дата</th><th>Заявитель</th><th>Наименование продукции</th><th>Объём</th><th>Исполнитель</th></tr></thead>
    <tbody><?php foreach (array_slice($rr, 0, 15) as $r): ?><tr><td class="num"><?= e($r['app_no']) ?></td><td class="mut"><?= e(ru_d($r['_date'])) ?><?= $r['_annul'] ? '<small class="r">аннулирована</small>' : '' ?></td><td class="co"><?= e($r['company'] ?? '') ?></td><td class="pr"><?= e(mb_strimwidth((string)($r['product'] ?? ''), 0, 90, '…')) ?></td><td class="sm"><?= e(mb_strimwidth((string)($r['volume'] ?? ''), 0, 60, '…')) ?></td><td class="sm"><?= e($r['executor'] ?? '') ?></td></tr><?php endforeach; ?></tbody>
  <?php elseif ($st === 'samples'): ?>
    <thead><tr><th>№</th><th>Дата</th><th>Наименование образцов</th><th>Заявка</th><th>Кто выдал</th><th>Представил</th><th>Кол-во</th><th>Принял</th></tr></thead>
    <tbody><?php foreach (array_slice($rr, 0, 15) as $r): ?><tr><td class="num"><?= e($r['rec_no']) ?></td><td class="mut"><?= e(ru_d($r['_date'])) ?></td><td class="pr"><?= e(mb_strimwidth((string)($r['product'] ?? ''), 0, 80, '…')) ?></td>
      <td class="num"><?= $r['app_no'] !== '' ? '№ ' . e($r['app_no']) . '<small>' . e(ru_d($r['app_date'])) . '</small>' : '<span class="mut">—</span>' ?></td><td class="sm"><?= e($r['company']) ?></td>
      <td class="sm"><?= e($r['delivered_by'] ?? '') ?></td><td class="sm"><?= e(mb_strimwidth((string)($r['qty'] ?? ''), 0, 50, '…')) ?></td><td class="sm"><?= e($r['received_by'] ?? '') ?></td></tr><?php endforeach; ?></tbody>
  <?php elseif ($st === 'protocols'): ?>
    <thead><tr><th>№ протокола</th><th>Дата</th><th>Направление · Заявка</th><th>Составитель</th><th>Продукция</th><th>Статус</th></tr></thead>
    <tbody><?php foreach (array_slice($rr, 0, 15) as $r): ?><tr><td class="num"><?= e($r['prot_no']) ?></td><td class="mut"><?= e(ru_d($r['_date'])) ?></td>
      <td class="num"><?= $r['dir_no'] !== '' ? '<span class="lbl2">Н</span> ' . e($r['dir_no']) : '' ?><?= $r['app_no'] !== '' ? '<small><span class="lbl2">З</span> ' . e($r['app_no']) . '</small>' : '' ?></td>
      <td class="sm"><?= e($r['author'] ?? '') ?></td><td class="pr"><?= e(mb_strimwidth((string)($r['product'] ?? ''), 0, 70, '…')) ?></td>
      <td><?= $r['status'] === 'issued' ? '<span class="pill" style="--c:#27AE60">Выдан</span>' : '<span class="pill" style="--c:#F47B20">Готов</span>' ?></td></tr><?php endforeach; ?></tbody>
  <?php else: ?>
    <thead><tr><th>№</th><th>Дата</th><th>№ сертификата</th><th>Компания</th><th>Протокол</th><th>Сертификат</th><th>Информация</th></tr></thead>
    <tbody><?php foreach (array_slice($rr, 0, 15) as $r): ?><tr><td class="num"><?= e($r['row_no']) ?></td><td class="mut"><?= e(ru_d($r['_date'])) ?></td><td class="num"><?= e($r['cert_no']) ?></td><td class="co"><?= e($r['company']) ?></td>
      <td><?= $pill($r['prot_status']) ?></td><td><?= $pill($r['cert_status']) ?></td><td class="sm"><?= e($r['info'] ?? '') ?></td></tr><?php endforeach; ?></tbody>
  <?php endif; ?>
  </table></div><?php endif; ?>
<?php endforeach; ?>
<?php endif; ?>
<?php admin_footer();
