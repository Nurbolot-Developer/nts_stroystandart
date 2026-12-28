<?php
/**
 * Чтение .xlsx (Excel, «Скачать как Microsoft Excel» из Google Таблиц) без сторонних библиотек.
 * Возвращает листы: [имя листа => [[ячейка, ...], ...]]; даты — «дд.мм.гггг», целые числа — без «.0».
 */
declare(strict_types=1);

function xlsx_read(string $path): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('На сервере нет модуля ZipArchive.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Файл не похож на Excel (.xlsx).');
    $get = function (string $name) use ($zip): ?SimpleXMLElement {
        $s = $zip->getFromName($name);
        if ($s === false) return null;
        $x = @simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        return $x ?: null;
    };
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    // общие строки
    $shared = [];
    if ($sx = $get('xl/sharedStrings.xml')) {
        foreach ($sx->children($ns)->si as $si) {
            $t = '';
            $c = $si->children($ns);
            if (isset($c->t)) $t = (string)$c->t;
            foreach ($c->r as $r) $t .= (string)$r->children($ns)->t;
            $shared[] = $t;
        }
    }
    // какие стили — даты
    $dateStyle = [];
    if ($st = $get('xl/styles.xml')) {
        $custom = [];
        $c = $st->children($ns);
        if (isset($c->numFmts)) foreach ($c->numFmts->children($ns)->numFmt as $f) $custom[(int)$f->attributes()['numFmtId']] = (string)$f->attributes()['formatCode'];
        $i = 0;
        if (isset($c->cellXfs)) foreach ($c->cellXfs->children($ns)->xf as $xf) {
            $id = (int)$xf->attributes()['numFmtId'];
            $code = $custom[$id] ?? '';
            $code = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code);
            $dateStyle[$i++] = ($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($code !== '' && preg_match('/[dy]|m{3,}/i', $code) && !preg_match('/^[#0.,% ]+$/', $code));
        }
    }
    // листы по порядку
    $wb = $get('xl/workbook.xml');
    $rels = $get('xl/_rels/workbook.xml.rels');
    if (!$wb || !$rels) throw new RuntimeException('Файл Excel повреждён.');
    $target = [];
    foreach ($rels->children('http://schemas.openxmlformats.org/package/2006/relationships')->Relationship as $r) $target[(string)$r->attributes()['Id']] = (string)$r->attributes()['Target'];
    $out = [];
    foreach ($wb->children($ns)->sheets->children($ns)->sheet as $sh) {
        $rid = (string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $file = $target[$rid] ?? '';
        $file = str_starts_with($file, '/') ? ltrim($file, '/') : 'xl/' . $file;
        $xml = $get($file);
        if (!$xml) continue;
        $rows = [];
        foreach ($xml->children($ns)->sheetData->children($ns)->row as $row) {
            $cells = [];
            foreach ($row->children($ns)->c as $c) {
                $ref = (string)$c->attributes()['r'];
                $col = 0;
                for ($k = 0; $k < strlen($ref) && ctype_alpha($ref[$k]); $k++) $col = $col * 26 + (ord(strtoupper($ref[$k])) - 64);
                $col = max(0, $col - 1);
                $t = (string)$c->attributes()['t'];
                $ch = $c->children($ns);
                $v = isset($ch->v) ? (string)$ch->v : '';
                if ($t === 's') $v = $shared[(int)$v] ?? '';
                elseif ($t === 'inlineStr') $v = (string)($ch->is->children($ns)->t ?? '');
                elseif ($t === 'b') $v = $v === '1' ? 'TRUE' : 'FALSE';
                elseif ($t !== 'str' && $t !== 'e' && $v !== '' && is_numeric($v)) {
                    if (!empty($dateStyle[(int)$c->attributes()['s']]) && (float)$v > 0 && (float)$v < 2958466) {
                        $v = gmdate('d.m.Y', (int)round(((float)$v - 25569) * 86400));
                    } elseif (floor((float)$v) == (float)$v && abs((float)$v) < 1e15) {
                        $v = (string)(int)$v;
                    }
                }
                $cells[$col] = $v;
            }
            if (!$cells) { $rows[] = []; continue; }
            $line = array_fill(0, max(array_keys($cells)) + 1, '');
            foreach ($cells as $k => $v) $line[$k] = $v;
            $rows[] = $line;
        }
        $out[(string)$sh->attributes()['name']] = $rows;
    }
    $zip->close();
    return $out;
}
