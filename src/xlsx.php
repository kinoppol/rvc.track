<?php
declare(strict_types=1);

/**
 * Minimal streaming .xlsx reader (ZipArchive + XMLReader) — no composer needed.
 * Reads cell values only (shared strings, inline strings, numbers, booleans).
 * The ศธ.02 export has a wrong <dimension>, so we never trust it: rows are streamed as found.
 */
final class XlsxReader
{
    private ZipArchive $zip;
    /** @var string[] */
    private array $shared = [];
    /** @var array<string,string> sheet name => zip path */
    private array $sheets = [];
    /** @var array<int,bool> style index => is date format */
    private array $dateStyles = [];

    public function __construct(string $path)
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('เซิร์ฟเวอร์ไม่มีส่วนขยาย zip ของ PHP — เปิด extension=zip ใน php.ini');
        }
        $this->zip = new ZipArchive();
        if ($this->zip->open($path) !== true) {
            throw new RuntimeException('เปิดไฟล์ไม่ได้ — ไม่ใช่ไฟล์ .xlsx หรือไฟล์เสีย');
        }
        $this->loadSheets();
        $this->loadSharedStrings();
        $this->loadStyles();
    }

    public function __destruct()
    {
        $this->zip->close();
    }

    /** @return string[] */
    public function sheetNames(): array
    {
        return array_keys($this->sheets);
    }

    private function xml(string $name): ?string
    {
        $s = $this->zip->getFromName($name);
        return $s === false ? null : $s;
    }

    private function loadSheets(): void
    {
        $wb = $this->xml('xl/workbook.xml');
        $rels = $this->xml('xl/_rels/workbook.xml.rels');
        if ($wb === null) {
            throw new RuntimeException('ไม่พบ workbook ในไฟล์');
        }
        $targets = [];
        if ($rels !== null) {
            $rx = simplexml_load_string($rels);
            foreach ($rx->Relationship as $r) {
                $t = (string) $r['Target'];
                $t = str_starts_with($t, '/') ? ltrim($t, '/') : 'xl/' . $t;
                $targets[(string) $r['Id']] = $t;
            }
        }
        $wx = simplexml_load_string($wb);
        $wx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $i = 0;
        foreach ($wx->xpath('//m:sheets/m:sheet') ?: [] as $sh) {
            $i++;
            $rid = (string) ($sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
            $this->sheets[(string) $sh['name']] = $targets[$rid] ?? "xl/worksheets/sheet{$i}.xml";
        }
    }

    private function loadSharedStrings(): void
    {
        if ($this->zip->locateName('xl/sharedStrings.xml') === false) {
            return;
        }
        $r = new XMLReader();
        $r->XML((string) $this->xml('xl/sharedStrings.xml'), 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);
        $buf = null;
        $inT = false;
        $inRPh = false;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'si') {
                    $buf = '';
                } elseif ($r->localName === 'rPh') {
                    $inRPh = true;
                } elseif ($r->localName === 't' && !$inRPh) {
                    $inT = !$r->isEmptyElement;
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'si') {
                    $this->shared[] = (string) $buf;
                    $buf = null;
                } elseif ($r->localName === 't') {
                    $inT = false;
                } elseif ($r->localName === 'rPh') {
                    $inRPh = false;
                }
            } elseif ($inT && ($r->nodeType === XMLReader::TEXT || $r->nodeType === XMLReader::SIGNIFICANT_WHITESPACE || $r->nodeType === XMLReader::CDATA)) {
                $buf .= $r->value;
            }
        }
        $r->close();
    }

    private function loadStyles(): void
    {
        $x = $this->xml('xl/styles.xml');
        if ($x === null) {
            return;
        }
        $sx = simplexml_load_string($x);
        $custom = [];
        if (isset($sx->numFmts)) {
            foreach ($sx->numFmts->numFmt as $f) {
                $code = strtolower((string) $f['formatCode']);
                $code = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code);
                $custom[(int) $f['numFmtId']] = (bool) preg_match('/[dy]/', (string) $code);
            }
        }
        $i = 0;
        if (isset($sx->cellXfs)) {
            foreach ($sx->cellXfs->xf as $xf) {
                $id = (int) $xf['numFmtId'];
                $this->dateStyles[$i++] = ($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($custom[$id] ?? false);
            }
        }
    }

    /** Column letters → 0-based index. */
    private static function colIndex(string $ref): int
    {
        $letters = preg_replace('/\d+/', '', $ref);
        $n = 0;
        foreach (str_split(strtoupper((string) $letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }
        return $n - 1;
    }

    /**
     * Stream rows of a sheet. Yields [rowNumber => array<int, string|float|null>].
     * Numbers in date-formatted cells are returned as 'Y-m-d' strings.
     */
    public function rows(string $sheetName): Generator
    {
        $path = $this->sheets[$sheetName] ?? null;
        if ($path === null) {
            throw new RuntimeException('ไม่พบชีต "' . $sheetName . '"');
        }
        $stream = $this->zip->getStream($path);
        if (!$stream) {
            throw new RuntimeException('อ่านชีตไม่ได้');
        }
        $tmp = tmpfile();
        stream_copy_to_stream($stream, $tmp);
        fclose($stream);
        $meta = stream_get_meta_data($tmp);
        $r = new XMLReader();
        $r->open($meta['uri'], 'UTF-8', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        $row = [];
        $rowNo = 0;
        $col = 0;
        $type = '';
        $style = 0;
        $val = null;
        $inV = false;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                switch ($r->localName) {
                    case 'row':
                        $row = [];
                        $rowNo = (int) $r->getAttribute('r') ?: $rowNo + 1;
                        $col = -1;
                        if ($r->isEmptyElement) {
                            yield $rowNo => [];
                        }
                        break;
                    case 'c':
                        $ref = (string) $r->getAttribute('r');
                        $col = $ref !== '' ? self::colIndex($ref) : $col + 1;
                        $type = (string) $r->getAttribute('t');
                        $style = (int) $r->getAttribute('s');
                        $val = null;
                        if ($r->isEmptyElement) {
                            $row[$col] = null;
                        }
                        break;
                    case 'v':
                    case 't':
                        $inV = !$r->isEmptyElement;
                        if ($inV && $val === null) {
                            $val = '';
                        }
                        break;
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'v' || $r->localName === 't') {
                    $inV = false;
                } elseif ($r->localName === 'c') {
                    $row[$col] = $this->cellValue($type, $style, $val);
                } elseif ($r->localName === 'row') {
                    yield $rowNo => $row;
                }
            } elseif ($inV && ($r->nodeType === XMLReader::TEXT || $r->nodeType === XMLReader::SIGNIFICANT_WHITESPACE || $r->nodeType === XMLReader::CDATA)) {
                $val .= $r->value;
            }
        }
        $r->close();
        fclose($tmp);
    }

    private function cellValue(string $type, int $style, ?string $raw): string|float|null
    {
        if ($raw === null) {
            return null;
        }
        switch ($type) {
            case 's':
                return $this->shared[(int) $raw] ?? '';
            case 'inlineStr':
            case 'str':
                return $raw;
            case 'b':
                return $raw === '1' ? 'TRUE' : 'FALSE';
            case 'e':
                return null;
        }
        if (!is_numeric($raw)) {
            return $raw;
        }
        $n = (float) $raw;
        if (($this->dateStyles[$style] ?? false) && $n > 0 && $n < 2958466) {
            return excel_serial_to_date($n);
        }
        return $n;
    }
}

function excel_serial_to_date(float $serial): string
{
    $days = (int) floor($serial);
    return date('Y-m-d', (int) gmmktime(0, 0, 0, 12, 30, 1899) + $days * 86400);
}
