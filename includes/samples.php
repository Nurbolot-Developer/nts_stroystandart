<?php
/**
 * Журнал регистрации движения образцов: поля, статусы, проверка номеров, разбор старых записей.
 */
declare(strict_types=1);
require_once __DIR__ . '/front.php';

const SAMPLE_STATUSES = [
    'accepted' => ['Принято', '#2F80ED'],
    'testing'  => ['На испытаниях', '#E2B93B'],
    'protocol' => ['Протокол готов', '#F47B20'],
    'issued'   => ['Выдан', '#27AE60'],
];
const SAMPLE_KINDS = ['' => '—', 'Обязательная' => 'Обязательная', 'Добровольная' => 'Добровольная'];

/** Номера, которые не могут повторяться в одном году: поле → [ключ, подпись]. */
const SAMPLE_UNIQUE = [
    'rec_no'  => ['rec_key', 'Порядковый №'],
    'dir_no'  => ['dir_key', '№ направления'],
    'prot_no' => ['prot_key', '№ протокола'],
];

/** «№ 188 - КО / НТЦ-СТС», «188-ко/нтц-стс» и «188-KO/НТЦ-СТС» (латиница) → один и тот же ключ. */
function sample_key(?string $v): ?string
{
    $v = mb_strtolower(trim((string)$v));
    if ($v === '') return null;
    $v = preg_replace('/^(№|no\.?|n)\s*/u', '', $v);
    $v = strtr($v, ['a' => 'а', 'b' => 'в', 'c' => 'с', 'e' => 'е', 'h' => 'н', 'k' => 'к', 'm' => 'м', 'o' => 'о', 'p' => 'р', 't' => 'т', 'x' => 'х', 'y' => 'у']);
    $v = preg_replace('/[\s№]+/u', '', $v);
    return $v === '' ? null : mb_substr($v, 0, 100);
}

/** Кем уже занят номер (или null, если свободен). */
function sample_taken(string $field, ?string $value, int $year, int $exceptId = 0): ?array
{
    if (!isset(SAMPLE_UNIQUE[$field])) return null;
    $key = sample_key($value);
    if ($key === null) return null;
    $col = SAMPLE_UNIQUE[$field][0];
    $row = q("SELECT id, rec_no, rec_date, company, product, created_by FROM samples WHERE year = ? AND $col = ? AND id <> ? LIMIT 1", [$year, $key, $exceptId])->fetch();
    return $row ?: null;
}

function sample_taken_text(string $field, array $r): string
{
    $parts = ['запись № ' . ($r['rec_no'] ?: $r['id'])];
    if ($r['rec_date']) $parts[] = 'от ' . date('d.m.Y', strtotime($r['rec_date']));
    if ($r['company']) $parts[] = $r['company'];
    elseif ($r['product']) $parts[] = mb_strimwidth($r['product'], 0, 50, '…');
    return SAMPLE_UNIQUE[$field][1] . ' уже занят: ' . implode(', ', $parts);
}

function sample_status_pill(?string $st): string
{
    if (!$st || !isset(SAMPLE_STATUSES[$st])) return '<span class="pill" style="--c:#B8C1CA">не указан</span>';
    [$l, $c] = SAMPLE_STATUSES[$st];
    return '<span class="pill" style="--c:' . $c . '">' . e($l) . '</span>';
}

/** «05.01.26», «5.1.2026», «2026-01-05» → 2026-01-05 */
function parse_ru_date(?string $s): ?string
{
    $s = trim((string)$s);
    if (preg_match('/^(\d{1,2})\.(\d{1,2})$/', $s, $m)) $s .= '.' . date('Y');   // «18.03» — текущий год
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s)) return $s;
    if (preg_match('/(\d{1,2})[.\/](\d{1,2})[.\/](\d{2,4})/', $s, $m)) {
        $y = (int)$m[3]; if ($y < 100) $y += 2000;
        if (checkdate((int)$m[2], (int)$m[1], $y)) return sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]);
    }
    return null;
}

function ru_d(?string $d): string { return $d ? date('d.m.Y', strtotime($d)) : ''; }

/**
 * Разбор ячейки «Направление и номер заявителя» из старого журнала:
 * «Направ№27 От 19.01.2026 (Добровольное) Заявка №140 От 25.11.2025» → номера, даты, вид, организация.
 */
function parse_direction_cell(string $s): array
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    $out = ['dir_no' => '', 'dir_date' => null, 'app_no' => '', 'app_date' => null, 'kind' => '', 'company' => ''];
    $num = '(\d+(?:[а-яa-z](?![а-яa-z]))?(?:[\/-]\d+)?)';
    $date = '(?:от|от:)?\s*(\d{1,2}\.\d{1,2}(?:\.\d{2,4})?)';
    $out['ext'] = '';
    if (preg_match("/Нап\w*\.?\s*№?\s*$num/iu", $s, $m, PREG_OFFSET_CAPTURE)) {
        $out['dir_no'] = str_replace(' ', '', $m[1][0]);
        // текст перед «Направ…» — стороннее направление другой организации со своей нумерацией
        $before = trim(substr($s, 0, $m[0][1]), " ,.;");
        if (preg_match('/[а-яa-z]{3}/iu', $before)) $out['ext'] = $before;
        $after = mb_substr(substr($s, $m[0][1] + strlen($m[0][0])), 0, 200);
        $stop = preg_split('/Заяв/iu', $after)[0];
        if (preg_match("/$date/iu", $stop, $d)) $out['dir_date'] = parse_ru_date($d[1]);
        // текст между номером направления и «От …» / «Заявка» — организация, выдавшая направление
        $org = trim(preg_replace("/$date|\(.*?\)/iu", '', $stop), " ,.;");
        if (preg_match('/[а-яa-z]{3}/iu', $org)) $out['company'] = $org;
    }
    if (preg_match("/Заяв\w*\s*№?\s*$num(?:\s*$date)?/iu", $s, $m)) {
        $out['app_no'] = str_replace(' ', '', $m[1]);
        if (!empty($m[2])) $out['app_date'] = parse_ru_date($m[2]);
    }
    if (preg_match('/доброволь/iu', $s)) $out['kind'] = 'Добровольная';
    return $out;
}

/** Таблица, скопированная из Google Таблиц или Excel (табуляция, ячейки с переносами строк в кавычках). */
function parse_tsv(string $text): array
{
    $rows = []; $row = []; $cell = ''; $q = false;
    $text = str_replace("\r\n", "\n", $text);
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $ch = $text[$i];
        if ($q) {
            if ($ch === '"') {
                if (($text[$i + 1] ?? '') === '"') { $cell .= '"'; $i++; } else $q = false;
            } else $cell .= $ch;
        } elseif ($ch === '"' && $cell === '') {
            $q = true;
        } elseif ($ch === "\t") {
            $row[] = $cell; $cell = '';
        } elseif ($ch === "\n") {
            $row[] = $cell; $rows[] = $row; $row = []; $cell = '';
        } else $cell .= $ch;
    }
    if ($cell !== '' || $row) { $row[] = $cell; $rows[] = $row; }
    return array_values(array_filter($rows, fn($r) => trim(implode('', $r)) !== ''));
}
