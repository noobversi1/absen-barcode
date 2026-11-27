<?php
ob_start();
require_once __DIR__ . '/auth_check.php';

$format = strtolower($_GET['format'] ?? 'xlsx');

$headers = ['nomor_identitas', 'nama', 'jabatan', 'kelas', 'no_wa'];
$samples = [
    ['2026101', 'Andi Pratama', 'Siswa', 'X IPA 1', '081234567890'],
    ['2026102', 'Dewi Lestari', 'Siswa', 'XI IPS 2', '082198765432'],
    ['1987051401', 'Rina Marlina, S.Pd.', 'Guru', '-', '085211223344'],
    ['1990082102', 'Hendra Wijaya', 'Staf', '-', '081355667788'],
];

if ($format === 'csv' || !class_exists('ZipArchive')) {
    if (ob_get_length()) ob_end_clean();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Template_Import_Siswa_Guru.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($samples as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

function xmlEscape($str) {
    return htmlspecialchars((string)$str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function colLetter($index) {
    $letter = '';
    while ($index >= 0) {
        $letter = chr($index % 26 + 65) . $letter;
        $index = intval($index / 26) - 1;
    }
    return $letter;
}

$all_rows = array_merge([$headers], $samples);
$sheet_rows_xml = '';
foreach ($all_rows as $r_idx => $row) {
    $row_num = $r_idx + 1;
    $sheet_rows_xml .= '<row r="' . $row_num . '">';
    foreach ($row as $c_idx => $val) {
        $cell_ref = colLetter($c_idx) . $row_num;
        $sheet_rows_xml .= '<c r="' . $cell_ref . '" t="inlineStr"><is><t>' . xmlEscape($val) . '</t></is></c>';
    }
    $sheet_rows_xml .= '</row>';
}

$content_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
</Types>';

$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="Data_Anggota" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>';

$workbook_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
</Relationships>';

$sheet1 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <cols>
    <col min="1" max="1" width="22" customWidth="1"/>
    <col min="2" max="2" width="32" customWidth="1"/>
    <col min="3" max="3" width="16" customWidth="1"/>
    <col min="4" max="4" width="18" customWidth="1"/>
    <col min="5" max="5" width="20" customWidth="1"/>
  </cols>
  <sheetData>' . $sheet_rows_xml . '</sheetData>
</worksheet>';

$tmp_file = tempnam(sys_get_temp_dir(), 'tpl_xlsx_');
$zip = new ZipArchive();
$zip->open($tmp_file, ZipArchive::OVERWRITE);
$zip->addFromString('[Content_Types].xml', $content_types);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('xl/workbook.xml', $workbook);
$zip->addFromString('xl/_rels/workbook.xml.rels', $workbook_rels);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet1);
$zip->close();

if (ob_get_length()) ob_end_clean();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Template_Import_Siswa_Guru.xlsx"');
header('Content-Length: ' . filesize($tmp_file));
header('Pragma: no-cache');
header('Expires: 0');

readfile($tmp_file);
@unlink($tmp_file);
exit;
