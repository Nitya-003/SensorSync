<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/../../db_config.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

header('Content-Type: application/json');
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

/**
 * Pure-PHP ZIP reader using ext-zlib (fallback when ext-zip / ZipArchive is disabled).
 */
function readZipEntriesPurePhp(string $filePath): array {
    $raw = file_get_contents($filePath);
    if ($raw === false || strlen($raw) < 22) {
        throw new Exception('Unable to read uploaded XLSX file.');
    }

    // Locate End of Central Directory record (PK\x05\x06)
    $eocdPos = strrpos($raw, "\x50\x4b\x05\x06");
    if ($eocdPos === false) {
        throw new Exception('Invalid XLSX (ZIP EOCD not found).');
    }

    $eocd = unpack('ventries/VcdSize/VcdOffset', substr($raw, $eocdPos + 10, 10));
    $pos = $eocd['cdOffset'];
    $entries = [];

    for ($i = 0; $i < $eocd['entries']; $i++) {
        if (substr($raw, $pos, 4) !== "\x50\x4b\x01\x02") {
            break;
        }
        $hdr = unpack('vmethod/vtime/vdate/Vcrc/VcSize/VuSize/vfnLen/vexLen/vcmLen/vdisk/vintAttr/VextAttr/VlhOffset', substr($raw, $pos + 10, 36));
        $name = substr($raw, $pos + 46, $hdr['fnLen']);
        $pos += 46 + $hdr['fnLen'] + $hdr['exLen'] + $hdr['cmLen'];

        $lhPos = $hdr['lhOffset'];
        if (substr($raw, $lhPos, 4) !== "\x50\x4b\x03\x04") {
            continue;
        }
        $lh = unpack('vfnLen/vexLen', substr($raw, $lhPos + 26, 4));
        $dataStart = $lhPos + 30 + $lh['fnLen'] + $lh['exLen'];
        $compData = substr($raw, $dataStart, $hdr['cSize']);

        if ($hdr['method'] === 0) {
            $entries[$name] = $compData;
        } elseif ($hdr['method'] === 8) {
            $inflated = @gzinflate($compData);
            if ($inflated !== false) {
                $entries[$name] = $inflated;
            }
        }
    }

    return $entries;
}

function colLettersToIndex(string $col): int {
    $col = strtoupper($col);
    $idx = 0;
    for ($i = 0; $i < strlen($col); $i++) {
        $idx = $idx * 26 + (ord($col[$i]) - 64);
    }
    return $idx - 1;
}

function parseWorksheetXml(string $xmlStr, array $sharedStrings): array {
    $xml = simplexml_load_string($xmlStr);
    if (!$xml) return [];

    $rows = [];
    $maxCol = 0;
    $maxRow = 0;

    if (!isset($xml->sheetData->row)) return [];
    foreach ($xml->sheetData->row as $rowNode) {
        $rIdx = ((int)$rowNode['r']) - 1;
        if ($rIdx < 0) $rIdx = count($rows);
        if ($rIdx > $maxRow) $maxRow = $rIdx;

        foreach ($rowNode->c as $c) {
            $ref = (string)$c['r'];
            preg_match('/^([A-Z]+)/i', $ref, $m);
            $cIdx = isset($m[1]) ? colLettersToIndex($m[1]) : 0;
            if ($cIdx > $maxCol) $maxCol = $cIdx;

            $t = (string)$c['t'];
            $val = '';
            if ($t === 's') {
                $sIdx = (int)$c->v;
                $val = $sharedStrings[$sIdx] ?? '';
            } elseif ($t === 'inlineStr') {
                $val = (string)($c->is->t ?? '');
            } elseif (isset($c->v)) {
                $val = (string)$c->v;
            }
            $rows[$rIdx][$cIdx] = $val;
        }
    }

    $result = [];
    for ($r = 0; $r <= $maxRow; $r++) {
        $rowArr = [];
        for ($c = 0; $c <= $maxCol; $c++) {
            $rowArr[] = $rows[$r][$c] ?? null;
        }
        $result[] = $rowArr;
    }
    return $result;
}

function extractSheetsFromXlsx(string $filePath): array {
    if (class_exists('ZipArchive')) {
        $spreadsheet = IOFactory::load($filePath);
        $metaSheet = $spreadsheet->getSheetByName('MetaData');
        $dataSheet = $spreadsheet->getSheetByName('Data');
        return [
            'MetaData' => $metaSheet ? $metaSheet->toArray() : null,
            'Data' => $dataSheet ? $dataSheet->toArray() : null,
        ];
    }

    $entries = readZipEntriesPurePhp($filePath);

    $sharedStrings = [];
    if (isset($entries['xl/sharedStrings.xml'])) {
        $ssXml = simplexml_load_string($entries['xl/sharedStrings.xml']);
        if ($ssXml && isset($ssXml->si)) {
            foreach ($ssXml->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string)$si->t;
                } elseif (isset($si->r)) {
                    $txt = '';
                    foreach ($si->r as $run) {
                        $txt .= (string)($run->t ?? '');
                    }
                    $sharedStrings[] = $txt;
                } else {
                    $sharedStrings[] = '';
                }
            }
        }
    }

    $rels = [];
    if (isset($entries['xl/_rels/workbook.xml.rels'])) {
        $relsXml = simplexml_load_string($entries['xl/_rels/workbook.xml.rels']);
        if ($relsXml) {
            foreach ($relsXml->Relationship as $rel) {
                $target = ltrim((string)$rel['Target'], '/');
                if (strpos($target, 'xl/') !== 0) {
                    $target = 'xl/' . $target;
                }
                $rels[(string)$rel['Id']] = $target;
            }
        }
    }

    $sheets = ['MetaData' => null, 'Data' => null];
    if (isset($entries['xl/workbook.xml'])) {
        $wbXml = simplexml_load_string($entries['xl/workbook.xml']);
        if ($wbXml && isset($wbXml->sheets->sheet)) {
            foreach ($wbXml->sheets->sheet as $sheet) {
                $name = (string)$sheet['name'];
                $attrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $rId = (string)($attrs['id'] ?? '');
                $path = $rels[$rId] ?? null;
                if ($path && isset($entries[$path]) && array_key_exists($name, $sheets)) {
                    $sheets[$name] = parseWorksheetXml($entries[$path], $sharedStrings);
                }
            }
        }
    }

    return $sheets;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $filePath = $_FILES['file']['tmp_name'];

    try {
        $sheets = extractSheetsFromXlsx($filePath);

        $metaArr = $sheets['MetaData'];
        if ($metaArr === null) {
            echo json_encode(['status' => 'invalid', 'reason' => 'MetaData sheet not found in uploaded file', 'error' => 'MetaData sheet not found in uploaded file']);
            exit;
        }

        $hashFromMeta = $metaArr[0][1] ?? null;
        $fileIdFromMeta = $metaArr[1][1] ?? null;

        if (!$fileIdFromMeta) {
            echo json_encode(['status' => 'invalid', 'reason' => 'FileID not found in MetaData sheet', 'error' => 'FileID not found in MetaData sheet']);
            exit;
        }

        $data = $sheets['Data'];
        if ($data === null) {
            echo json_encode(['status' => 'invalid', 'reason' => 'Data sheet not found in uploaded file', 'error' => 'Data sheet not found in uploaded file']);
            exit;
        }

        $dataString = '';
        foreach ($data as $row) {
            $dataString .= implode(',', $row);
        }
        $computedHash = hash('sha256', $dataString);

        $stmt = $pdo->prepare("SELECT file_hash FROM file_hashes WHERE file_id = :fid LIMIT 1");
        $stmt->execute([':fid' => $fileIdFromMeta]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $storedHash = $row['file_hash'] ?? null;

        if (!$storedHash) {
            echo json_encode([
                'status' => 'invalid',
                'reason' => 'File ID not found in local verification database.',
                'error' => 'File ID not found in database',
                'file_id' => $fileIdFromMeta
            ]);
            exit;
        }

        $valid1 = ($computedHash === $hashFromMeta);
        $valid2 = ($computedHash === $storedHash);
        $finalValid = ($valid1 && $valid2);

        if ($finalValid) {
            echo json_encode([
                'status' => 'success',
                'file_id' => $fileIdFromMeta,
                'hash' => $computedHash,
                'computed_hash' => $computedHash,
                'hidden_sheet_hash' => $hashFromMeta,
                'stored_hash' => $storedHash,
                'valid_hidden_sheet' => $valid1,
                'valid_db' => $valid2,
                'final_valid' => true
            ]);
        } else {
            echo json_encode([
                'status' => 'tampered',
                'file_id' => $fileIdFromMeta,
                'details' => [
                    'expected' => $storedHash,
                    'embedded' => $hashFromMeta,
                    'actual' => $computedHash,
                ],
                'computed_hash' => $computedHash,
                'hidden_sheet_hash' => $hashFromMeta,
                'stored_hash' => $storedHash,
                'valid_hidden_sheet' => $valid1,
                'valid_db' => $valid2,
                'final_valid' => false
            ]);
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'invalid', 'reason' => $e->getMessage(), 'error' => 'Exception: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'invalid', 'reason' => 'Invalid request. POST with file required.', 'error' => 'Invalid request. POST with file required.']);
}
?>
