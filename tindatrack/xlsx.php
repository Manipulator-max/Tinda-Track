<?php
// Reads the first sheet of an .xlsx file into rows of text
function readXlsx($path) {
    if (!class_exists('ZipArchive')) go('settings.php', 'Turn on extension=zip in php.ini, then restart Apache.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) go('settings.php', 'That Excel file could not be opened.');
    $xml = function ($name) use ($zip) { $t = $zip->getFromName($name); return $t === false ? null : simplexml_load_string($t); };
    $text = function ($node) { $out = (string)$node->t; foreach ($node->r as $run) $out .= (string)$run->t; return $out; };
    $shared = [];
    if ($ss = $xml('xl/sharedStrings.xml')) foreach ($ss->si as $si) $shared[] = $text($si);
    $file = 'xl/worksheets/sheet1.xml';
    $book = $xml('xl/workbook.xml'); $rels = $xml('xl/_rels/workbook.xml.rels');
    if ($book && $rels) {
        $rid = (string)$book->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
        foreach ($rels->Relationship as $r) if ((string)$r['Id'] === $rid) {
            $t = ltrim((string)$r['Target'], '/');
            $file = strpos($t, 'xl/') === 0 ? $t : "xl/$t";
        }
    }
    $sheet = $xml($file);
    if (!$sheet) go('settings.php', 'No sheet found in that Excel file.');
    $rows = [];
    foreach ($sheet->sheetData->row as $row) {
        $cells = []; $col = 0;
        foreach ($row->c as $c) {
            if (preg_match('/^[A-Z]+/', (string)$c['r'], $m)) {
                $col = 0;
                foreach (str_split($m[0]) as $ch) $col = $col * 26 + ord($ch) - 64;
                $col--;
            }
            $type = (string)$c['t'];
            $cells[$col++] = $type === 's' ? ($shared[(int)$c->v] ?? '') : ($type === 'inlineStr' ? $text($c->is) : (string)$c->v);
        }
        $line = [];
        for ($i = 0, $n = $cells ? max(array_keys($cells)) : -1; $i <= $n; $i++) $line[] = $cells[$i] ?? '';
        $rows[] = $line;
    }
    $zip->close();
    return $rows;
}
