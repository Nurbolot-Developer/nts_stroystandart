<?php
/**
 * Умный поиск по всем разделам и цепочка связей «заявка → направление → протокол → сертификат».
 */
declare(strict_types=1);
require_once __DIR__ . '/works.php';

/** Текст, набранный в английской раскладке, — в русскую: «jcjj» → «осоо». */
function layout_ru(string $s): string
{
    static $map = null;
    $map ??= array_combine(mb_str_split("qwertyuiop[]asdfghjkl;'zxcvbnm,.`QWERTYUIOP{}ASDFGHJKL:\"ZXCVBNM<>~"),
                           mb_str_split('йцукенгшщзхъфывапролджэячсмитьбюёЙЦУКЕНГШЩЗХЪФЫВАПРОЛДЖЭЯЧСМИТЬБЮЁ'));
    return strtr($s, $map);
}

/** Для сравнения названий: без кавычек, «ОсОО/ОАО/ИП», регистра и лишних пробелов. */
function norm_text(string $s): string
{
    $s = mb_strtolower($s);
    $s = str_replace(['«', '»', '"', '“', '”', "'", '`', 'ё'], ['', '', '', '', '', '', '', 'е'], $s);
    return trim(preg_replace('/\s+/u', ' ', $s));
}

/** Разбор запроса: тип номера (Н/П/З/серт), число, дата, слова. */
function parse_query(string $q): array
{
    $q = trim(preg_replace('/\s+/u', ' ', $q));
    $r = ['raw' => $q, 'type' => '', 'no' => '', 'date' => null, 'words' => []];
    $types = ['/^(н|нап\w*|dir)\s*[№#:.-]?\s*/iu' => 'dir', '/^(п|прот\w*|prot)\s*[№#:.-]?\s*/iu' => 'prot',
              '/^(з|заяв\w*|app)\s*[№#:.-]?\s*/iu' => 'app', '/^(с|серт\w*|kg|кг)\s*[№#:.-]?\s*/iu' => 'cert'];
    foreach ($types as $re => $t) {
        if (preg_match($re, $q, $m) && preg_match('/^\d/u', substr($q, strlen($m[0])))) { $r['type'] = $t; $q = substr($q, strlen($m[0])); break; }
    }
    if (preg_match('/^№?\s*(\d[\d\/.\-]*[а-яa-z]?)(?=\s|$|-[а-я])/iu', $q, $m) && !preg_match('/^\d{1,2}\.\d{1,2}(\.\d{2,4})?$/', $m[1])) {
        $r['no'] = $m[1];
    }
    if (preg_match('/\b(\d{1,2})\.(\d{1,2})(?:\.(\d{2,4}))?\b/u', $q, $m)) {
        $y = $m[3] ?? date('Y'); if (strlen($y) === 2) $y = '20' . $y;
        if (checkdate((int)$m[2], (int)$m[1], (int)$y)) $r['date'] = sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]);
    }
    if ($r['type'] === 'cert' && $r['no'] === '') $r['no'] = trim($q);
    foreach (preg_split('/\s+/u', norm_text($q)) as $w) {
        $w = trim($w, '№,.;:()');
        if ($w === '' || in_array($w, ['осоо', 'оао', 'зао', 'ип', 'оао', 'от', 'и', 'в', 'на', '№'], true)) continue;
        $r['words'][] = $w;
    }
    return $r;
}

/** WHERE для «все слова встречаются хотя бы в одном из полей». */
function words_where(array $words, array $cols, array &$args): string
{
    if (!$words) return '1=0';
    $and = [];
    foreach ($words as $w) {
        $and[] = '(' . implode(' OR ', array_map(fn($c) => "LOWER(COALESCE($c, '')) LIKE ?", $cols)) . ')';
        foreach ($cols as $c) $args[] = '%' . $w . '%';
    }
    return implode(' AND ', $and);
}

/**
 * Поиск по журналам (и по онлайн-заявкам для администратора).
 * Возвращает [группы, вариант запроса в русской раскладке или null].
 */
function smart_search(string $q, bool $admin, int $limit = 8): array
{
    $res = smart_search_once($q, $admin, $limit);
    $alt = null;
    if (!array_sum(array_map('count', $res)) && preg_match('/[a-z]/i', $q)) {
        $ru = layout_ru($q);
        $r2 = smart_search_once($ru, $admin, $limit);
        if (array_sum(array_map('count', $r2))) { $res = $r2; $alt = $ru; }
    }
    return [$res, $alt];
}

function smart_search_once(string $q, bool $admin, int $limit): array
{
    $p = parse_query($q);
    $out = ['works' => [], 'samples' => [], 'protocols' => [], 'eo' => [], 'requests' => []];
    if ($p['raw'] === '' || mb_strlen($p['raw']) < 1) return $out;
    $key = $p['no'] !== '' ? sample_key($p['no']) : null;
    $words = $p['words'];
    $onlyNo = $p['no'] !== '' && count($words) <= 1;     // запрос — просто номер
    $want = fn(string $t) => $p['type'] === '' || $p['type'] === $t || ($p['type'] === 'cert' && in_array($t, ['app', 'prot'], true));
    $score = function (array $row, array $exactCols, array $textCols) use ($key, $p, $words): int {
        $s = 0;
        foreach ($exactCols as $c) { $k = sample_key((string)($row[$c] ?? '')); if ($key !== null && $k === $key) $s += 100; elseif ($key !== null && $k !== null && str_starts_with($k, $key)) $s += 40; }
        foreach ($textCols as $c) foreach ($words as $w) if (str_contains(norm_text((string)($row[$c] ?? '')), $w)) $s += 5;
        if ($p['date']) foreach ($row as $v) if (is_string($v) && str_starts_with($v, $p['date'])) { $s += 30; break; }
        return $s + (int)substr((string)($row['year'] ?? 0), -2);
    };
    $run = function (string $table, array $noCols, array $textCols, array $dateCols, string $type) use ($p, $key, $words, $onlyNo, $limit, $score) {
        $or = []; $args = [];
        if ($key !== null) {
            $plain = mb_strtolower(str_replace(' ', '', preg_replace('/^№\s*/u', '', $p['no'])));
            foreach ($noCols as $c => $kc) {
                if ($kc) { $or[] = "$kc = ?"; $args[] = $key; $or[] = "$kc LIKE ?"; $args[] = $key . '%'; }
                else { $or[] = "LOWER(REPLACE(COALESCE($c, ''), ' ', '')) LIKE ?"; $args[] = '%' . $plain . '%'; }
            }
        }
        if ($p['date']) foreach ($dateCols as $c) { $or[] = "$c = ?"; $args[] = $p['date']; }
        if (!$onlyNo && $words) { $a2 = []; $or[] = '(' . words_where($words, array_merge(array_keys($noCols), $textCols), $a2) . ')'; array_push($args, ...$a2); }
        if (!$or) return [];
        $rows = q("SELECT * FROM $table WHERE " . implode(' OR ', $or) . ' ORDER BY id DESC LIMIT 200', $args)->fetchAll();
        foreach ($rows as &$r) $r['_score'] = $score($r, array_keys($noCols), $textCols);
        unset($r);
        usort($rows, fn($a, $b) => $b['_score'] <=> $a['_score'] ?: $b['id'] <=> $a['id']);
        return array_slice($rows, 0, $limit);
    };

    if ($want('app'))
        foreach ($run('works', $p['type'] === 'cert' ? ['cert_no' => null] : ($p['type'] === 'app' ? ['app_no' => 'app_key'] : ['app_no' => 'app_key', 'cert_no' => null]), ['company', 'product', 'executor', 'volume', 'phone', 'note'], ['app_date', 'cert_date', 'issued_date'], 'works') as $w)
            $out['works'][] = ['type' => 'З', 'url' => '/admin/works.php?id=' . $w['id'], 'no' => $w['app_no'] ?: '—', 'date' => $w['app_date'],
                'title' => (string)$w['company'], 'sub' => mb_strimwidth((string)$w['product'], 0, 80, '…'), 'tag' => WORK_STAGES[(int)$w['stage']]['name'] ?? '', 'tagc' => WORK_STAGES[(int)$w['stage']]['color'] ?? '#999',
                'extra' => $w['cert_no'] ? 'сертификат ' . $w['cert_no'] : ($w['executor'] ? 'исполнитель ' . $w['executor'] : '')];
    if ($want('dir') && $p['type'] !== 'cert')
        foreach ($run('samples', $p['type'] === 'dir' ? ['rec_no' => 'rec_key'] : ['rec_no' => 'rec_key', 'app_no' => null, 'prot_no' => 'prot_key'], ['company', 'product', 'delivered_by', 'received_by', 'qty', 'note'], ['rec_date', 'due_date'], 'samples') as $s)
            $out['samples'][] = ['type' => 'Н', 'url' => '/admin/samples.php?id=' . $s['id'], 'no' => $s['rec_no'] ?: '—', 'date' => $s['rec_date'],
                'title' => (string)($s['company'] ?: $s['product']), 'sub' => mb_strimwidth((string)$s['product'], 0, 80, '…'), 'tag' => SAMPLE_STATUSES[$s['status']][0] ?? '', 'tagc' => SAMPLE_STATUSES[$s['status']][1] ?? '#999',
                'extra' => trim(($s['app_no'] ? 'заявка № ' . $s['app_no'] : '') . ($s['due_date'] ? ' · срок ' . ru_d($s['due_date']) : ''), ' ·')];
    if ($want('prot'))
        foreach ($run('protocols', $p['type'] === 'cert' ? ['cert_no' => null] : ($p['type'] === 'prot' ? ['prot_no' => 'prot_key'] : ['prot_no' => 'prot_key', 'dir_no' => null, 'app_no' => null, 'cert_no' => null]), ['company', 'product', 'author', 'passed_by', 'note'], ['prot_date', 'received_date'], 'protocols') as $r)
            $out['protocols'][] = ['type' => 'П', 'url' => '/admin/protocols.php?id=' . $r['id'], 'no' => $r['prot_no'], 'date' => $r['prot_date'],
                'title' => (string)($r['company'] ?: $r['product']), 'sub' => mb_strimwidth((string)$r['product'], 0, 80, '…'), 'tag' => $r['status'] === 'issued' ? 'Выдан' : 'Готов', 'tagc' => $r['status'] === 'issued' ? '#27AE60' : '#F47B20',
                'extra' => trim(($r['dir_no'] ? 'направление № ' . $r['dir_no'] : '') . ($r['author'] ? ' · ' . $r['author'] : '') . ($r['cert_no'] ? ' · ' . $r['cert_no'] : ''), ' ·')];
    if ($p['type'] === '' || $p['type'] === 'cert')
        foreach ($run('eo', $p['type'] === 'cert' ? ['cert_no' => 'cert_key'] : ['cert_no' => 'cert_key', 'row_no' => 'row_key'], ['company', 'info', 'scans'], ['eo_date'], 'eo') as $r) {
            $ok = ($r['prot_status'] ?? '') === 'yes' && ($r['cert_status'] ?? '') === 'yes';
            $out['eo'][] = ['type' => 'Е', 'url' => '/admin/eo.php?id=' . $r['id'], 'no' => $r['cert_no'] ?: $r['row_no'], 'date' => $r['eo_date'],
                'title' => (string)$r['company'], 'sub' => 'Единое окно, запись № ' . $r['row_no'], 'tag' => $ok ? 'Загружено' : 'Не всё загружено', 'tagc' => $ok ? '#27AE60' : '#B42318',
                'extra' => (string)($r['info'] ?? '')];
        }
    if ($admin && $p['type'] === '' && !$onlyNo && $words) {
        $args = [];
        foreach (q('SELECT * FROM cert_requests WHERE ' . words_where($words, ['org_name', 'inn', 'phone', 'product', 'email'], $args) . ' ORDER BY id DESC LIMIT ' . $limit, $args)->fetchAll() as $c)
            $out['requests'][] = ['type' => 'С', 'url' => '/admin/certification.php?id=' . $c['id'], 'no' => '#' . $c['id'], 'date' => substr((string)$c['created_at'], 0, 10),
                'title' => (string)$c['org_name'], 'sub' => mb_strimwidth((string)$c['product'], 0, 80, '…'), 'tag' => 'Онлайн-заявка на сертификацию', 'tagc' => '#2F80ED', 'extra' => (string)$c['phone']];
        $args = [];
        foreach (q('SELECT * FROM requests WHERE ' . words_where($words, ['name', 'phone', 'email', 'task', 'work_type'], $args) . ' ORDER BY id DESC LIMIT ' . $limit, $args)->fetchAll() as $c)
            $out['requests'][] = ['type' => 'О', 'url' => '/admin/requests.php?id=' . $c['id'], 'no' => '#' . $c['id'], 'date' => substr((string)$c['created_at'], 0, 10),
                'title' => (string)$c['name'], 'sub' => mb_strimwidth((string)$c['task'], 0, 80, '…'), 'tag' => 'Обращение с сайта', 'tagc' => '#8A96A3', 'extra' => (string)$c['phone']];
    }
    return $out;
}

/**
 * Цепочка связей для карточки: онлайн-заявка → заявка → направления → протоколы → сертификат.
 * $focus — что открыто сейчас: 'work' | 'sample:<id>' | 'prot:<id>'.
 */
function record_chain(int $workId, int $sampleId = 0, int $protId = 0, string $focus = ''): string
{
    $w = $workId ? (q('SELECT * FROM works WHERE id = ?', [$workId])->fetch() ?: null) : null;
    if ($w) { $dirs = work_dirs((int)$w['id']); $prots = work_prots((int)$w['id']); }
    else {
        $dirs = $sampleId ? q('SELECT * FROM samples WHERE id = ?', [$sampleId])->fetchAll() : [];
        $prots = $sampleId ? q('SELECT * FROM protocols WHERE sample_id = ?', [$sampleId])->fetchAll() : [];
        if ($protId && !$prots) $prots = q('SELECT * FROM protocols WHERE id = ?', [$protId])->fetchAll();
    }
    $cell = function (string $lbl, string $cls, array $items, string $empty) {
        $h = '<div class="ch ' . $cls . '"><span class="chl">' . $lbl . '</span>';
        $h .= $items ? implode('', $items) : '<span class="che">' . $empty . '</span>';
        return $h . '</div>';
    };
    $a = fn(string $url, string $txt, string $sub, bool $on) => '<a href="' . e($url) . '" class="' . ($on ? 'on' : '') . '"><b>' . e($txt) . '</b>' . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</a>';
    $h = '<nav class="chain" aria-label="Связанные записи">';
    if ($w && !empty($w['cert_request_id'])) $h .= $cell('Онлайн', 'k0', [$a('/admin/certification.php?id=' . (int)$w['cert_request_id'], 'Заявка с сайта', 'файлы и данные', false)], '') . '<i>→</i>';
    $h .= $cell('Заявка', 'k1', $w ? [$a('/admin/works.php?id=' . $w['id'], '№ ' . ($w['app_no'] ?: 'без номера'), ($w['app_date'] ? ru_d($w['app_date']) . ' · ' : '') . (WORK_STAGES[(int)$w['stage']]['name'] ?? ''), $focus === 'work')] : [], 'не связана') . '<i>→</i>';
    $h .= $cell('Направления', 'k2', array_map(fn($s) => $a('/admin/samples.php?id=' . $s['id'], '№ ' . $s['rec_no'], ru_d($s['rec_date']) . ($s['due_date'] ? ' · срок ' . ru_d($s['due_date']) : ''), $focus === 'sample:' . $s['id']), $dirs), 'ещё нет') . '<i>→</i>';
    $h .= $cell('Протоколы', 'k3', array_map(fn($p) => $a('/admin/protocols.php?id=' . $p['id'], '№ ' . $p['prot_no'], ru_d($p['prot_date']) . ($p['author'] ? ' · ' . $p['author'] : ''), $focus === 'prot:' . $p['id']), $prots), 'ещё нет') . '<i>→</i>';
    $certs = [];
    if ($w && $w['cert_no']) $certs[$w['cert_no']] = ru_d($w['cert_date']) . ($w['issued_date'] ? ' · выдан ' . ru_d($w['issued_date']) : '');
    foreach ($prots as $p) if ($p['cert_no'] && !isset($certs[$p['cert_no']])) $certs[$p['cert_no']] = $p['company'] ?: '';
    $h .= $cell('Сертификат', 'k4', array_map(fn($no, $sub) => '<span class="cert"><b>' . e((string)$no) . '</b>' . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</span>', array_keys($certs), $certs), 'ещё нет');
    return $h . '</nav>';
}
