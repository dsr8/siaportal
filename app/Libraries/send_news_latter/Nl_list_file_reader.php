<?php
namespace App\Libraries\send_news_latter;

/**
 * Reads email lists from any common format and hands each row to a callback, one at a time,
 * so a 1-lakh-row file never sits in memory. No checks happen here (format, duplicates) —
 * rows are only shaped; checking is done later, in chunks, by the import processor.
 *
 * Formats: .xlsx (every visible sheet), .csv, .txt / .tsv (any delimiter, UTF-8 / UTF-16 / ANSI),
 * and pasted text. A file with a header row containing an email column is read column-wise
 * (name, phone, country ... are picked up); anything else is scanned for email addresses.
 *
 * Every row given to $sink: [_row, _raw, email, first_name, last_name, phone, country, city, source]
 */
class Nl_list_file_reader
{
    public const EXTENSIONS = ['xlsx', 'csv', 'txt', 'tsv'];

    // Entries are separated by comma, semicolon, tab, pipe or new line (not inside "quotes").
    // A space is NOT a separator inside an entry that also has plain words: "user name@example.com"
    // is one broken email and is reported invalid as a whole, never read as "name@example.com".
    // One entry = run of characters up to a separator; a "quoted part" may hold separators. Linear time.
    private const ENTRY_TOKEN = '/(?:"[^"]*"|"|[^,;\t|\r\n"])+/u';

    // Normalised header (lower-case, letters/digits only) → contact field.
    private const HEADER_MAP = [
        'email' => 'email', 'emailaddress' => 'email', 'mail' => 'email', 'emailid' => 'email', 'mailid' => 'email', 'emails' => 'email',
        'firstname' => 'first_name', 'fname' => 'first_name', 'prenom' => 'first_name', 'givenname' => 'first_name',
        'lastname' => 'last_name', 'lname' => 'last_name', 'surname' => 'last_name', 'nom' => 'last_name', 'familyname' => 'last_name',
        'name' => 'full_name', 'fullname' => 'full_name', 'clientname' => 'full_name', 'studentname' => 'full_name', 'agentname' => 'full_name', 'contactname' => 'full_name',
        'phone' => 'phone', 'mobile' => 'phone', 'sms' => 'phone', 'phonenumber' => 'phone', 'number' => 'phone', 'whatsapp' => 'phone', 'mobileno' => 'phone', 'phoneno' => 'phone', 'contactno' => 'phone', 'contact' => 'phone',
        'country' => 'country', 'city' => 'city', 'source' => 'source',
    ];

    private const MAX_LEN = ['email' => 255, 'first_name' => 100, 'last_name' => 100, 'phone' => 40, 'country' => 100, 'city' => 100, 'source' => 100];

    /** @var callable */
    private $sink;
    private ?array $map = null;   // column index → field, once a header row is found
    private ?array $header = null;
    private bool $started = false;
    private int $count = 0;
    private ?string $sheet = null; // set only for workbooks with more than one sheet
    private bool $paste = false;   // pasted text: every entry counts, even one with no "@"

    private function __construct(callable $sink)
    {
        $this->sink = $sink;
    }

    /** Returns the number of rows sent to $sink, or an error string. */
    public static function readFile(string $path, string $ext, callable $sink)
    {
        $ext = strtolower($ext);
        if ($ext === 'xls') {
            return 'Old Excel format (.xls) is not supported. In Excel use File > Save As > "Excel Workbook (.xlsx)" or CSV.';
        }
        if (!in_array($ext, self::EXTENSIONS, true)) {
            return 'Please upload an Excel (.xlsx), CSV or TXT file.';
        }
        $r = new self($sink);
        try {
            if ($ext === 'xlsx') {
                // Every visible sheet is read; each sheet gets its own header detection.
                $book = self::xlsxSheets($path);
                if (is_string($book)) {
                    return $book;
                }
                $multi = count($book['sheets']) > 1;
                foreach ($book['sheets'] as [$name, $sheetPath]) {
                    $r->beginSheet($multi ? $name : null);
                    foreach (self::sheetGenerator($path, $sheetPath, $book['shared']) as $lineNo => $cells) {
                        $r->take((int) $lineNo, $cells);
                    }
                }
            } else {
                $rows = self::textFileRows($path);
                if (is_string($rows)) {
                    return $rows;
                }
                foreach ($rows as $lineNo => $cells) {
                    $r->take((int) $lineNo, $cells);
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter list read failed: ' . $e->getMessage());
            return 'Could not read this file. Please check it opens in Excel, or save it as CSV and try again.';
        }
        return $r->count ?: 'No emails found in this file.';
    }

    /** Pasted text: any mix of emails separated by commas, spaces, semicolons or new lines. */
    public static function readText(string $text, callable $sink)
    {
        $r = new self($sink);
        $r->started = true; // pasted text never has a header row
        $r->paste = true;
        $lineNo = 0;
        foreach (preg_split('/\r\n|\r|\n/', self::toUtf8($text)) as $line) {
            $lineNo++;
            if (trim($line) !== '') {
                $r->take($lineNo, [$line]);
            }
        }
        return $r->count ?: 'No emails found in the pasted text.';
    }

    // ── row handling ──────────────────────────────────────────────

    private function beginSheet(?string $name): void
    {
        $this->sheet   = $name;
        $this->started = false;
        $this->map     = null;
        $this->header  = null;
    }

    private function take(int $lineNo, array $cells): void
    {
        $cells = array_map(static fn ($v) => trim(self::toUtf8((string) $v)), $cells);
        if (implode('', $cells) === '') {
            return;
        }
        // Look for a header row until the first row that holds an email. This also finds a header
        // that sits below a title line ("Client list 2026" in row 1, "Name | Email" in row 2).
        if (!$this->started) {
            if ($this->detectHeader($cells)) {
                $this->started = true;
                return; // header row itself is not data
            }
            if (strpos(implode(' ', $cells), '@') === false) {
                return; // title / note line above the data
            }
            $this->started = true; // data has begun, no header in this file / sheet
        }
        $this->map !== null ? $this->takeMapped($lineNo, $cells) : $this->takeLoose($lineNo, $cells);
    }

    private function detectHeader(array $cells): bool
    {
        $map = [];
        $looseEmailCol = null;
        foreach ($cells as $i => $h) {
            if (strpos($h, '@') !== false) {
                return false; // a real email in row 1 → no header
            }
            $key = preg_replace('/[^a-z0-9]/', '', strtolower($h));
            if (isset(self::HEADER_MAP[$key]) && !in_array(self::HEADER_MAP[$key], $map, true)) {
                $map[$i] = self::HEADER_MAP[$key];
            } elseif ($looseEmailCol === null && strpos($key, 'mail') !== false) {
                $looseEmailCol = $i; // e.g. "Client E-mail", "Email Address 1"
            }
        }
        // "…mail…" guess only for a real header row (2+ filled cells), not a one-cell title like "Email List".
        $filled = count(array_filter($cells, static fn ($c) => $c !== ''));
        if (!in_array('email', $map, true) && $looseEmailCol !== null && $filled >= 2) {
            $map[$looseEmailCol] = 'email';
        }
        if (!in_array('email', $map, true)) {
            return false;
        }
        $this->map = $map;
        $this->header = $cells;
        return true;
    }

    private function takeMapped(int $lineNo, array $cells): void
    {
        $raw = [];
        foreach ($cells as $i => $v) {
            if ($v !== '') {
                $raw[(string) ($this->header[$i] ?? ('col' . ($i + 1)))] = $v;
            }
        }
        $r = [];
        foreach ($this->map as $i => $field) {
            $r[$field] = $cells[$i] ?? '';
        }
        if (!empty($r['full_name']) && empty($r['first_name']) && empty($r['last_name'])) {
            $parts = preg_split('/\s+/', $r['full_name'], 2);
            $r['first_name'] = $parts[0];
            $r['last_name']  = $parts[1] ?? '';
        }
        unset($r['full_name']);

        // The email cell may hold several emails ("a@x.com, b@y.com") → one row each, same details.
        // Every entry of this cell is sent on, so "abc", "12345" or "user name@x.com" in the
        // email column is reported invalid, never skipped or cut down to a part of it.
        $cell = (string) ($r['email'] ?? '');
        $emails = [];
        foreach (self::entries($cell) as $entry) {
            $emails = array_merge($emails, self::entryEmails($entry) ?: [$entry]);
        }
        foreach ($emails ?: [''] as $e) {
            $this->emit($lineNo, $raw, ['email' => $e] + $r);
        }
    }

    private function takeLoose(int $lineNo, array $cells): void
    {
        $cells = array_values(array_filter($cells, static fn ($v) => $v !== ''));
        $line  = implode(' ', $cells);
        $raw   = ['line' => $line];

        if ($this->paste) {
            // Pasted text is a list of emails: every entry is one row, good or bad.
            foreach (self::entries($line) as $entry) {
                foreach (self::entryEmails($entry) ?: [$entry] as $e) {
                    $this->emit($lineNo, $raw, ['email' => $e]);
                }
            }
            return;
        }

        // File without a header: a cell with no "@" is another column (name, phone…) and is
        // ignored, but inside a cell that has an email, every other entry is reported.
        $emails = [];
        foreach ($cells as $cell) {
            if (strpos($cell, '@') === false) {
                continue;
            }
            foreach (self::entries($cell) as $entry) {
                $emails = array_merge($emails, self::entryEmails($entry) ?: [$entry]);
            }
        }
        // A data row with no email at all is reported once (it is counted, not silently lost).
        foreach ($emails ?: [$line] as $e) {
            $this->emit($lineNo, $raw, ['email' => $e]);
        }
    }

    /** "a@x.com, b@y.com; c@z.com" → ['a@x.com', 'b@y.com', 'c@z.com'] (commas inside "quotes" kept). */
    private static function entries(string $text): array
    {
        $out = [];
        preg_match_all(self::ENTRY_TOKEN, $text, $m);
        foreach ($m[0] as $p) {
            if (($p = trim($p)) !== '') {
                $out[] = $p;
            }
        }
        return $out;
    }

    /**
     * The email(s) in one entry, or [] when it has no "@" at all.
     *   "john@x.com"                    → [john@x.com]
     *   "John Smith <john@x.com>"       → [john@x.com]
     *   "Email: john@x.com"             → [john@x.com]
     *   "a@x.com b@y.com" (only emails) → [a@x.com, b@y.com]
     *   "user name@example.com"         → [user name@example.com]  (reported invalid, never cut)
     */
    private static function entryEmails(string $entry): array
    {
        $entry = trim($entry);
        if (strpos($entry, '@') === false) {
            return [];
        }
        if (preg_match('/^[^<>@]*<\s*([^<>\s]+)\s*>$/u', $entry, $m)) {
            return [$m[1]];
        }
        $entry = preg_replace('/^(?:e-?mail(?:\s*(?:id|address))?|mail(?:\s*id)?|mailto)\s*:\s*/iu', '', $entry);
        $words = preg_split('/\s+/u', $entry, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($words as $w) {
            if (strpos($w, '@') === false) {
                return [$entry]; // plain words next to an email → one broken entry
            }
        }
        return $words;
    }

    private function emit(int $lineNo, array $raw, array $r): void
    {
        if ($this->sheet !== null) {
            $raw = ['Sheet' => $this->sheet] + $raw;
        }
        $row = ['_row' => $lineNo, '_raw' => $raw, '_sheet' => $this->sheet];
        foreach (self::MAX_LEN as $f => $len) {
            $v = trim((string) ($r[$f] ?? ''));
            if ($f === 'email') {
                $v = mb_strtolower(trim($v, " \t\n\r\0\x0B<>\"'();,:"));
                $v = rtrim((string) preg_replace('/^mailto:/', '', $v), '.!?'); // end of a sentence
            }
            $row[$f] = mb_substr($v, 0, $len);
        }
        $this->count++;
        ($this->sink)($row);
    }

    private static function toUtf8(string $v): string
    {
        if ($v === '' || mb_check_encoding($v, 'UTF-8')) {
            return $v;
        }
        return mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
    }

    // ── CSV / TXT ─────────────────────────────────────────────────

    /** @return iterable|string  line number → cells */
    private static function textFileRows(string $path)
    {
        $fh = fopen($path, 'rb');
        if (!$fh) {
            return 'Could not read the uploaded file.';
        }
        $bom = fread($fh, 4);
        // Excel "Unicode Text" (.txt) is UTF-16 → convert to a UTF-8 temp copy first.
        if (strncmp($bom, "\xFF\xFE", 2) === 0 || strncmp($bom, "\xFE\xFF", 2) === 0) {
            fclose($fh);
            $enc = $bom[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE';
            $tmp = tempnam(sys_get_temp_dir(), 'nl');
            file_put_contents($tmp, mb_convert_encoding(substr((string) file_get_contents($path), 2), 'UTF-8', $enc));
            return self::csvGenerator($tmp, true);
        }
        fclose($fh);
        return self::csvGenerator($path, false);
    }

    private static function csvGenerator(string $path, bool $deleteAfter): \Generator
    {
        $fh = fopen($path, 'rb');
        $first = (string) fgets($fh);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t"), '|' => substr_count($first, '|')];
        arsort($counts);
        $delim = (string) key($counts);
        if (reset($counts) === 0) {
            $delim = ',';
        }
        rewind($fh);
        if (fread($fh, 3) !== "\xEF\xBB\xBF") {
            rewind($fh);
        }
        try {
            $lineNo = 0;
            while (($cells = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
                $lineNo++;
                if ($cells === [null]) {
                    continue;
                }
                yield $lineNo => $cells;
            }
        } finally {
            fclose($fh);
            if ($deleteAfter) {
                @unlink($path);
            }
        }
    }

    // ── XLSX (streamed with XMLReader; first worksheet) ───────────

    /** @return array{sheets: array<int, array{0: string, 1: string}>, shared: array}|string */
    private static function xlsxSheets(string $path)
    {
        if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
            return 'Excel upload is not available on this server. Please save the file as CSV and upload that.';
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return 'This does not look like a valid .xlsx file.';
        }
        $sheets = self::sheetPaths($zip);
        if (empty($sheets)) {
            $zip->close();
            return 'No worksheet found in this Excel file.';
        }
        $shared = self::sharedStrings($zip);
        $zip->close();
        return ['sheets' => $sheets, 'shared' => $shared];
    }

    // Visible sheets in workbook order: [[name, path inside zip], ...]. Hidden sheets are skipped.
    private static function sheetPaths(\ZipArchive $zip): array
    {
        $wb   = (string) $zip->getFromName('xl/workbook.xml');
        $rels = (string) $zip->getFromName('xl/_rels/workbook.xml.rels');
        $targets = [];
        if (preg_match_all('/<Relationship\b[^>]*>/', $rels, $rm)) {
            foreach ($rm[0] as $tag) {
                if (preg_match('/\bId="([^"]+)"/', $tag, $i) && preg_match('/\bTarget="([^"]+)"/', $tag, $t)) {
                    $p = ltrim($t[1], '/');
                    $targets[$i[1]] = strpos($p, 'xl/') === 0 ? $p : 'xl/' . $p;
                }
            }
        }
        $out = [];
        if (preg_match_all('/<(?:\w+:)?sheet\b[^>]*>/', $wb, $sm)) {
            foreach ($sm[0] as $n => $tag) {
                if (preg_match('/\bstate="(hidden|veryHidden)"/', $tag)) {
                    continue;
                }
                $name = preg_match('/\bname="([^"]*)"/', $tag, $nm) ? html_entity_decode($nm[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : 'Sheet' . ($n + 1);
                if (preg_match('/\br:id="([^"]+)"/', $tag, $id) && isset($targets[$id[1]]) && $zip->locateName($targets[$id[1]]) !== false) {
                    $out[] = [$name, $targets[$id[1]]];
                }
            }
        }
        if (empty($out) && $zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            $out[] = ['Sheet1', 'xl/worksheets/sheet1.xml'];
        }
        return $out;
    }

    private static function sharedStrings(\ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $out = [];
        $x = new \XMLReader();
        // Streamed straight from the zip (not loaded as one big string) to keep memory low.
        if (!$x->open('zip://' . str_replace('\\', '/', (string) $zip->filename) . '#xl/sharedStrings.xml', null, LIBXML_NONET | LIBXML_COMPACT)) {
            $x->XML((string) $zip->getFromName('xl/sharedStrings.xml'), null, LIBXML_NONET | LIBXML_COMPACT);
        }
        while ($x->read()) {
            if ($x->nodeType === \XMLReader::ELEMENT && $x->localName === 'si') {
                $text = '';
                $depth = $x->depth;
                while ($x->read() && !($x->nodeType === \XMLReader::END_ELEMENT && $x->localName === 'si' && $x->depth === $depth)) {
                    if ($x->nodeType === \XMLReader::ELEMENT && $x->localName === 'rPh') {
                        $x->next(); // skip phonetic hints
                        continue;
                    }
                    if ($x->nodeType === \XMLReader::TEXT || $x->nodeType === \XMLReader::CDATA || $x->nodeType === \XMLReader::WHITESPACE || $x->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE) {
                        $text .= $x->value;
                    }
                }
                $out[] = $text;
            }
        }
        $x->close();
        return $out;
    }

    private static function sheetGenerator(string $path, string $sheet, array $shared): \Generator
    {
        $x = new \XMLReader();
        if (!$x->open('zip://' . str_replace('\\', '/', $path) . '#' . $sheet, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new \RuntimeException('Cannot open worksheet ' . $sheet);
        }
        $rowNo = 0;
        $cells = null;
        $col = 0;
        $type = '';
        $val = '';
        $inCell = false;
        try {
            while ($x->read()) {
                if ($x->nodeType === \XMLReader::ELEMENT) {
                    switch ($x->localName) {
                        case 'row':
                            $rowNo = (int) ($x->getAttribute('r') ?: $rowNo + 1);
                            $cells = [];
                            $col = 0;
                            if ($x->isEmptyElement) {
                                $cells = null;
                            }
                            break;
                        case 'c':
                            $ref  = (string) $x->getAttribute('r');
                            $col  = $ref !== '' ? self::colIndex($ref) : $col + 1;
                            $type = (string) $x->getAttribute('t');
                            $val  = '';
                            $inCell = !$x->isEmptyElement;
                            break;
                        case 'v':
                        case 't':
                            if ($inCell) {
                                $val .= $x->readString();
                            }
                            break;
                    }
                } elseif ($x->nodeType === \XMLReader::END_ELEMENT) {
                    if ($x->localName === 'c' && $inCell) {
                        $inCell = false;
                        if ($type === 's') {
                            $val = $shared[(int) $val] ?? '';
                        }
                        if ($val !== '' && $cells !== null) {
                            $cells[$col] = $val;
                        }
                    } elseif ($x->localName === 'row' && $cells !== null) {
                        if (!empty($cells)) {
                            $max = max(array_keys($cells));
                            $filled = array_fill(1, $max, '');
                            foreach ($cells as $k => $v) {
                                $filled[$k] = $v;
                            }
                            yield $rowNo => array_values($filled);
                        }
                        $cells = null;
                    }
                }
            }
        } finally {
            $x->close();
        }
    }

    // "AB12" → 28
    private static function colIndex(string $ref): int
    {
        $n = 0;
        $len = strlen($ref);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($ref[$i]);
            if ($c < 65 || $c > 90) {
                break;
            }
            $n = $n * 26 + ($c - 64);
        }
        return max(1, $n);
    }
}
