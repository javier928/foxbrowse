<?php
declare(strict_types=1);

session_start();

$databaseFiles = [];
foreach (range(101, 125) as $number) {
    $filename = 'moi_ebook' . $number . '.db';
    $path = __DIR__ . '/' . $filename;
    if (is_file($path) && !is_link($path)) {
        $databaseFiles[] = $filename;
    }
}
$defaultDatabase = in_array('moi_ebook123.db', $databaseFiles, true)
    ? 'moi_ebook123.db'
    : ($databaseFiles[0] ?? 'moi_ebook123.db');
$databaseFilename = $_SESSION['foxbrowse_database'] ?? $defaultDatabase;
if (!in_array($databaseFilename, $databaseFiles, true)) {
    $databaseFilename = $defaultDatabase;
}
$_SESSION['foxbrowse_database'] = $databaseFilename;
$databasePath = __DIR__ . '/' . $databaseFilename;
$tableNames = [];
foreach (range(1, 25) as $number) {
    $tableNames[] = 'TBL' . $number . '_PAGINA' . $number;
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fit80(string $value): string
{
    $value = preg_replace('/[\r\n\t]+/', ' ', $value) ?? $value;
    if (strlen($value) <= 82) {
        return $value;
    }
    return substr($value, 0, 79) . '...';
}

function formatRecordLines(array $row): array
{
    $lines = [];
    for ($line = 1; $line <= 25; $line++) {
        $column = 'LINE' . $line;
        $lines[] = fit80(
            sprintf('%2d:', $line) . (string) ($row[$column] ?? '')
        );
    }

    return $lines;
}

function createRecordPdf(array $lines): string
{
    if (!function_exists('iconv')) {
        throw new RuntimeException('The iconv extension is required to create the PDF.');
    }

    $content = "BT\n/F1 10 Tf\n50 750 Td\n14 TL\n";
    foreach ($lines as $line) {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', (string) $line)
            ?? (string) $line;
        $encodedText = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($encodedText === false) {
            throw new RuntimeException('Could not encode the record text for PDF.');
        }
        $escapedText = strtr($encodedText, [
            '\\' => '\\\\',
            '(' => '\\(',
            ')' => '\\)',
        ]);
        $content .= '(' . $escapedText . ") Tj\nT*\n";
    }
    $content .= "ET\n";

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] '
            . '/Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
        '<< /Length ' . strlen($content) . " >>\nstream\n"
            . $content . "endstream",
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1)
        . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";

    return $pdf;
}

function createMarksPdf(array $records, string $reportTitle): string
{
    if (!function_exists('iconv')) {
        throw new RuntimeException('The iconv extension is required to create the PDF.');
    }

    $encodePdfText = static function (string $text): string {
        $text = preg_replace('/[\r\n\t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $text)
            ?? $text;
        $encodedText = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($encodedText === false) {
            throw new RuntimeException('Could not encode the marks text for PDF.');
        }
        return strtr($encodedText, [
            '\\' => '\\\\',
            '(' => '\\(',
            ')' => '\\)',
        ]);
    };

    $wrapPdfText = static function (string $text, int $characterCount): array {
        $text = preg_replace('/[\r\n]+/', ' ', $text) ?? $text;
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if ($text === '') {
            return [''];
        }
        $words = preg_split('/\s+/', $text) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if (strlen($candidate) <= $characterCount) {
                $line = $candidate;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
                $line = '';
            }
            while (strlen($word) > $characterCount) {
                $lines[] = substr($word, 0, $characterCount);
                $word = substr($word, $characterCount);
            }
            $line = $word;
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines === [] ? [''] : $lines;
    };

    $finishPage = static function (array $lines) use (
        $reportTitle,
        $encodePdfText
    ): string {
        $footerText = preg_replace(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F]/',
            ' ',
            'Title: ' . $reportTitle
        ) ?? ('Title: ' . $reportTitle);
        $footerEncoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $footerText);
        if ($footerEncoded === false) {
            throw new RuntimeException('Could not encode the report title for PDF.');
        }
        $footerLength = max(1, strlen($footerEncoded));
        $fontSize = min(8.0, 780 / ($footerLength * 0.6));
        $textWidth = $footerLength * $fontSize * 0.6;
        $x = (841.89 - $textWidth) / 2;
        return implode('', $lines)
            . "BT\n/F1 " . number_format($fontSize, 2, '.', '') . " Tf\n"
            . number_format($x, 2, '.', '') . " 18 Td\n("
            . $encodePdfText($footerText) . ") Tj\nET\n";
    };

    $pages = [];
    $pageLines = [];
    $currentY = 535;
    $pageLines[] = "BT\n/F1 12 Tf\n36 552 Td\n(Email / Marks / Average) Tj\nET\n";
    $pageLines[] = "BT\n/F1 9 Tf\n1 0 0 1 36 535 Tm\n(Email) Tj\nET\n";
    $pageLines[] = "BT\n/F1 9 Tf\n1 0 0 1 336 535 Tm\n(Marks) Tj\nET\n";
    $pageLines[] = "BT\n/F1 9 Tf\n1 0 0 1 720 535 Tm\n(Average) Tj\nET\n";
    $currentY = 515;

    foreach ($records as $record) {
        $email = trim((string) (
            is_string($record['email1'] ?? null) && $record['email1'] !== ''
                ? $record['email1']
                : ($record['email2'] ?? '')
        ));
        $marks = is_string($record['notes'] ?? null) ? $record['notes'] : '';
        $average = $record['average'] === null || $record['average'] === ''
            ? ''
            : (string) $record['average'];
        $emailLines = $wrapPdfText($email, 44);
        $marksLines = $wrapPdfText($marks, 92);
        $rowLineCount = max(count($emailLines), count($marksLines), 1);
        $rowHeight = max(18, $rowLineCount * 12 + 6);

        if ($currentY - $rowHeight < 36) {
            $pages[] = $finishPage($pageLines);
            $pageLines = [];
            $pageLines[] = "BT\n/F1 12 Tf\n36 552 Td\n(Email / Marks / Average) Tj\nET\n";
            $pageLines[] = "BT\n/F1 9 Tf\n1 0 0 1 36 535 Tm\n(Email) Tj\nET\n";
            $pageLines[] = "BT\n/F1 9 Tf\n1 0 0 1 336 535 Tm\n(Marks) Tj\nET\n";
            $pageLines[] = "BT\n/F1 9 Tf\n1 0 0 1 720 535 Tm\n(Average) Tj\nET\n";
            $currentY = 515;
        }

        $pageLines[] = "BT\n/F1 8 Tf\n";
        foreach ($emailLines as $index => $line) {
            $y = $currentY - ($index * 12);
            $pageLines[] = "1 0 0 1 36 " . $y . " Tm\n("
                . $encodePdfText($line) . ") Tj\n";
        }
        foreach ($marksLines as $index => $line) {
            $y = $currentY - ($index * 12);
            $pageLines[] = "1 0 0 1 336 " . $y . " Tm\n("
                . $encodePdfText($line) . ") Tj\n";
        }
        $pageLines[] = "1 0 0 1 720 " . $currentY . " Tm\n("
            . $encodePdfText($average) . ") Tj\n";
        $pageLines[] = "ET\n";
        $currentY -= $rowHeight;
    }
    $pages[] = $finishPage($pageLines);

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Courier '
            . '/Encoding /WinAnsiEncoding >>',
    ];

    $pageIds = [];
    $contentIds = [];
    $nextObjectId = 4;
    foreach ($pages as $pageIndex => $pageContent) {
        $pageIds[] = $nextObjectId;
        $contentIds[] = $nextObjectId + 1;
        $nextObjectId += 2;
    }

    $objects[1] .= implode(' ', array_map(
        static fn (int $pageId): string => $pageId . ' 0 R',
        $pageIds
    )) . '] /Count ' . count($pageIds) . ' >>';

    foreach ($pages as $pageIndex => $pageContent) {
        $pageId = $pageIds[$pageIndex];
        $contentId = $contentIds[$pageIndex];
        $objects[$pageId - 1] =
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 841.89 595.28] '
            . '/Resources << /Font << /F1 3 0 R >> >> '
            . '/Contents ' . $contentId . ' 0 R >>';
        $objects[$contentId - 1] =
            '<< /Length ' . strlen($pageContent) . " >>\nstream\n"
            . $pageContent . "endstream";
    }

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1)
        . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";

    return $pdf;
}

function saveRecordPdf(string $pdf, string $basename): string
{
    if (!is_writable(__DIR__)) {
        throw new RuntimeException('The working folder is not writable.');
    }

    $suffix = 0;
    do {
        $filename = $basename . ($suffix === 0 ? '' : '-' . $suffix) . '.pdf';
        $path = __DIR__ . DIRECTORY_SEPARATOR . $filename;
        $output = @fopen($path, 'xb');
        if ($output !== false) {
            break;
        }
        if (!file_exists($path) && !is_link($path)) {
            throw new RuntimeException('Could not create the PDF file.');
        }
        $suffix++;
    } while (true);

    $pdfLength = strlen($pdf);
    $written = 0;
    while ($written < $pdfLength) {
        $chunkWritten = @fwrite($output, substr($pdf, $written));
        if ($chunkWritten === false || $chunkWritten === 0) {
            fclose($output);
            @unlink($path);
            throw new RuntimeException('Could not save the complete PDF.');
        }
        $written += $chunkWritten;
    }

    if (!fclose($output)) {
        @unlink($path);
        throw new RuntimeException('Could not finish saving the PDF.');
    }

    return $filename;
}

function createPhonebookTable(PDO $database): void
{
    $database->exec(
        'CREATE TABLE "phonebook1" ('
        . '"id" INTEGER PRIMARY KEY, '
        . '"name" TEXT NOT NULL, '
        . '"surname" TEXT NOT NULL, '
        . '"email1" TEXT, '
        . '"email2" TEXT, '
        . '"phone1" TEXT, '
        . '"phone2" TEXT, '
        . '"address" TEXT, '
        . '"address2" TEXT, '
        . '"city" TEXT, '
        . '"region" TEXT, '
        . '"postal_code" TEXT, '
        . '"country" TEXT, '
        . '"company" TEXT, '
        . '"job_title" TEXT, '
        . '"average" NUMERIC(10,2) CHECK ('
        . '"average" IS NULL OR (typeof("average") IN (\'integer\', \'real\') '
        . 'AND "average" BETWEEN -99999999.99 AND 99999999.99)), '
        . '"notes" TEXT, '
        . '"created_at" TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP'
        . ')'
    );
    $columns = $database->query(
        'PRAGMA table_info("phonebook1")'
    )->fetchAll(PDO::FETCH_COLUMN, 1);
    $expectedColumns = [
        'id',
        'name',
        'surname',
        'email1',
        'email2',
        'phone1',
        'phone2',
        'address',
        'address2',
        'city',
        'region',
        'postal_code',
        'country',
        'company',
        'job_title',
        'average',
        'notes',
        'created_at',
    ];

    if ($columns !== $expectedColumns) {
        throw new RuntimeException('The phonebook1 schema could not be verified.');
    }
}

function overwritePhonebookDatabase(PDO $database): void
{
    $database->beginTransaction();
    try {
        foreach (['view', 'table'] as $objectType) {
            $statement = $database->prepare(
                'SELECT "name" FROM "sqlite_master" '
                . 'WHERE "type" = :type AND substr("name", 1, 7) <> :internal_prefix'
            );
            $statement->execute([
                'type' => $objectType,
                'internal_prefix' => 'sqlite_',
            ]);
            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $objectName) {
                $quotedName = '"' . str_replace('"', '""', (string) $objectName) . '"';
                $database->exec(
                    'DROP ' . strtoupper($objectType) . ' IF EXISTS ' . $quotedName
                );
            }
        }

        createPhonebookTable($database);
        $database->commit();
    } catch (PDOException | RuntimeException $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $error;
    }
}

function openPhonebookDatabase(): PDO
{
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('PDO SQLite is not available.');
    }

    $path = __DIR__ . '/phonebook.db';
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('phonebook.db is missing. Run createphonebook.now! first.');
    }

    $database = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $exists = $database->prepare(
        'SELECT 1 FROM "sqlite_master" WHERE "type" = :type AND "name" = :name'
    );
    $exists->execute(['type' => 'table', 'name' => 'phonebook1']);
    if ($exists->fetchColumn() === false) {
        throw new RuntimeException('phonebook1 is missing. Run createphonebook.now! first.');
    }

    return $database;
}

function normalizePhonebookPassphraseWord(string $word): string
{
    $word = mb_strtolower(trim($word), 'UTF-8');
    return strtr($word, [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ]);
}

function phonebookPassphraseWords(int $minLength = 5, int $maxLength = 6): array
{
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('PDO SQLite is not available.');
    }
    $path = __DIR__ . '/moi_ebook_cities.db';
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('moi_ebook_cities.db is missing.');
    }
    $database = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $columns = [];
    for ($line = 1; $line <= 25; $line++) {
        $columns[] = '"LINE' . $line . '"';
    }
    $statement = $database->prepare(
        'SELECT ' . implode(', ', $columns)
        . ' FROM "TBL25_PAGINA25" WHERE "ID" = 25 LIMIT 1'
    );
    $statement->execute();
    $record = $statement->fetch();
    if (!is_array($record)) {
        throw new RuntimeException(
            'Record 25 is missing from table 25 of moi_ebook_cities.db.'
        );
    }
    $words = [];
    foreach ($record as $line) {
        $tokens = preg_split('/[^\p{L}]+/u', (string) $line) ?: [];
        foreach ($tokens as $token) {
            $word = normalizePhonebookPassphraseWord($token);
            if (mb_strlen($word, 'UTF-8') >= $minLength
                && mb_strlen($word, 'UTF-8') <= $maxLength) {
                $words[$word] = true;
            }
        }
    }
    return array_keys($words);
}

function quoteSqliteIdentifier(string $identifier): string
{
    return '"' . str_replace('"', '""', $identifier) . '"';
}

function phonebookFirstTableFields(PDO $database): array
{
    $tableName = $database->query(
        "SELECT \"name\" FROM \"sqlite_master\" WHERE \"type\" = 'table' "
        . "AND substr(\"name\", 1, 7) <> 'sqlite_' ORDER BY \"rowid\" LIMIT 1"
    )->fetchColumn();
    if (!is_string($tableName) || $tableName === '') {
        throw new RuntimeException('phonebook.db has no tables to browse.');
    }

    $fields = $database->query(
        'PRAGMA table_info(' . quoteSqliteIdentifier($tableName) . ')'
    )->fetchAll(PDO::FETCH_COLUMN, 1);
    if ($fields === []) {
        throw new RuntimeException('The first phonebook table has no fields to browse.');
    }

    return [
        'table' => $tableName,
        'fields' => array_map('strval', $fields),
    ];
}

function phonebookFieldLetter(int $index): string
{
    $letter = '';
    for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
        $letter = chr(65 + (($number - 1) % 26)) . $letter;
    }

    return $letter;
}

function phonebookFieldIndex(string $fieldLetter, array $fields): ?int
{
    foreach (array_keys($fields) as $index) {
        if (phonebookFieldLetter((int) $index) === $fieldLetter) {
            return (int) $index;
        }
    }

    return null;
}

function selectedPhonebookFields($fieldLetters, array $fields): ?array
{
    if (!is_array($fieldLetters) || count($fieldLetters) !== 2) {
        return null;
    }

    $fieldsByLetter = [];
    foreach ($fields as $index => $field) {
        $fieldsByLetter[phonebookFieldLetter((int) $index)] = $field;
    }

    $selectedLetters = [];
    $selectedFields = [];
    foreach ($fieldLetters as $fieldLetter) {
        if (!is_string($fieldLetter)
            || !array_key_exists($fieldLetter, $fieldsByLetter)
            || isset($selectedLetters[$fieldLetter])) {
            return null;
        }

        $selectedLetters[$fieldLetter] = true;
        $selectedFields[] = $fieldsByLetter[$fieldLetter];
    }

    return $selectedFields;
}

function phonebookContainsPattern(string $search): string
{
    $escapedSearch = strtr(trim($search), [
        '!' => '!!',
        '%' => '!%',
        '_' => '!_',
    ]);

    return '%' . $escapedSearch . '%';
}

function searchPhonebookFieldRecords(
    PDO $database,
    string $table,
    string $field,
    string $search
): array {
    $statement = $database->prepare(
        'SELECT * FROM '
        . quoteSqliteIdentifier($table)
        . ' WHERE CAST('
        . quoteSqliteIdentifier($field)
        . ' AS TEXT) LIKE :search ESCAPE \'!\''
    );
    $statement->execute(['search' => phonebookContainsPattern($search)]);

    return $statement->fetchAll();
}

function fetchPhonebookContact(PDO $database, string $id): ?array
{
    $statement = $database->prepare(
        'SELECT * FROM "phonebook1" WHERE "id" = :id'
    );
    $statement->execute(['id' => $id]);
    $contact = $statement->fetch();

    return $contact === false ? null : $contact;
}

function phonebookContactsByEmail(PDO $database, string $email): array
{
    $statement = $database->prepare(
        'SELECT * FROM "phonebook1" '
        . 'WHERE TRIM("email1") COLLATE NOCASE = :email1 '
        . 'OR TRIM("email2") COLLATE NOCASE = :email2 '
        . 'ORDER BY "id" LIMIT 2'
    );
    $statement->execute([
        'email1' => $email,
        'email2' => $email,
    ]);

    return $statement->fetchAll();
}

function phonebookEditableFields(): array
{
    return [
        'name' => 'Name',
        'surname' => 'Surname',
        'email1' => 'Email 1',
        'email2' => 'Email 2',
        'phone1' => 'Phone 1',
        'phone2' => 'Phone 2',
        'address' => 'Address',
        'address2' => 'Address 2',
        'city' => 'City',
        'region' => 'State / region',
        'postal_code' => 'Postal code',
        'country' => 'Country',
        'company' => 'Company',
        'job_title' => 'Job title',
        'average' => 'Average',
        'notes' => 'Notes',
    ];
}

function phonebookFieldLabel(string $field): string
{
    return $field === 'average' ? 'Average' : $field;
}

function phonebookDisplayValue(string $field, mixed $value): string
{
    if ($value === null || $value === '') {
        return '';
    }

    $text = (string) $value;
    if ($field === 'average' && is_numeric($text)) {
        return number_format((float) $text, 2, '.', '');
    }

    return $text;
}

function phonebookContactEmail(array $contact): string
{
    foreach (['email1', 'email2'] as $field) {
        $email = trim((string) ($contact[$field] ?? ''));
        if ($email !== '') {
            return $email;
        }
    }

    return '(no email address)';
}

function phonebookAverageFromNotes(string $notes): ?string
{
    $numberPattern = '([+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+))';
    $sum = 0.0;
    for ($index = 1; $index <= 10; $index++) {
        if (preg_match(
            '/\bE' . $index . '\s*-\s*' . $numberPattern . '\s*\./i',
            $notes,
            $match
        ) !== 1) {
            return null;
        }
        $sum += (float) $match[1];
    }

    $average = $sum / 10;
    if (!is_finite($average) || abs($average) > 99999999.99) {
        throw new RuntimeException('A calculated average is outside the supported numeric range.');
    }

    return number_format($average, 2, '.', '');
}

function phonebookMarksFromNotes(string $notes): array
{
    preg_match_all(
        '/\b(E[0-9]+)\s*-\s*([+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+))\s*\./i',
        $notes,
        $matches,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE
    );
    $marks = [];
    foreach ($matches as $match) {
        $marks[] = [
            'label' => $match[1][0],
            'value' => $match[2][0],
            'value_offset' => $match[2][1],
            'value_length' => strlen($match[2][0]),
        ];
    }

    return $marks;
}

function formatPhonebookRecord(array $contact): array
{
    $labels = [
        'name' => 'Name',
        'surname' => 'Surname',
        'email1' => 'Email 1',
        'email2' => 'Email 2',
        'phone1' => 'Phone 1',
        'phone2' => 'Phone 2',
        'address' => 'Address',
        'address2' => 'Address 2',
        'city' => 'City',
        'region' => 'State / region',
        'postal_code' => 'Postal code',
        'country' => 'Country',
        'company' => 'Company',
        'job_title' => 'Job title',
        'average' => 'Average',
        'notes' => 'Notes',
        'created_at' => 'Created',
    ];
    $lines = ['PHONEBOOK1  RECORD ' . (string) $contact['id']];
    foreach ($labels as $field => $label) {
        $lines[] = fit80(
            $label . ': ' . phonebookDisplayValue($field, $contact[$field] ?? null)
        );
    }

    return $lines;
}

$_SESSION['foxbrowse_csrf'] ??= bin2hex(random_bytes(32));
$message = 'Ready.';
$displayLines = [];
$commandHelpEntries = [];
$replaceLines = [];
$closed = false;
$hasMoreLines = false;
$waitingForSpace = false;
$showReplaceDialog = false;
$showDeleteDialog = false;
$showPhonebookDialog = false;
$showResetMarksConfirmDialog = false;
$showPhonebookOptionsDialog = false;
$showPhonebookPassphraseDialog = false;
$phonebookPassphraseTriesLeft = 3;
$showDatabasePassphraseDialog = false;
$databasePassphraseTriesLeft = 3;
$showPhonebookLocateDialog = false;
$showPhonebookEditEmailDialog = false;
$showPhonebookEditDialog = false;
$showPhonebookDeleteDialog = false;
$showPhonebookListDialog = false;
$showMarksPdfTitleDialog = false;
$marksPdfTitle = '';
$showPhonebookReplaceStringDialog = false;
$phonebookTargetValidated = false;
$showPhonebookReplaceConfirmDialog = false;
$showPhonebookReplaceSuccess = false;
$showPhonebookFieldsDialog = false;
$showPhonebookFieldSearchDialog = false;
$showPhonebookComplexFieldsDialog = false;
$showPhonebookComplexSearchDialog = false;
$showChangeMarksLookupDialog = false;
$showChangeMarksRecordListDialog = false;
$showChangeMarksUpdatedNotice = false;
$showChangeMarksMarkWarning = false;
$showReplaceMarkDialog = false;
$replaceMarkCompleted = false;
$replaceMarkStage = 'email';
$replaceMarkFeedback = '';
$replaceMarkLabel = '';
$replaceMarkNewValue = '';
$replaceMarkEmail = '';
$replaceMarkOriginalValue = '';
$showUseDialog = false;
$showBrowseDialog = false;
$showPdfButton = false;
$tableNumber = '1';
$deleteLineNumber = '1';
$pageSize = 25;
$activeTable = '';
$activeRecord = '';
$activeId = '';
$activePageNumber = '';
$phonebookActiveId = $_SESSION['foxbrowse_phonebook_active_id'] ?? '';
$phonebookMode = false;
$phonebookSearch = '';
$phonebookEditEmail = '';
$phonebookEditPhone = '';
$phonebookResults = [];
$phonebookContacts = [];
$phonebookReplaceOldValue = '';
$phonebookReplaceNewValue = '';
$phonebookReplaceRecordNumber = '';
$phonebookReplacementEmail = '';
$phonebookPendingReplacement = null;
$phonebookBrowseTable = '';
$phonebookBrowseFields = [];
$phonebookBrowseFieldNumber = '';
$phonebookBrowseFieldName = '';
$phonebookBrowseSearch = '';
$phonebookBrowseResults = [];
$phonebookBrowseHasSearched = false;
$phonebookComplexFieldLetters = [];
$phonebookComplexFieldNames = [];
$phonebookComplexSearches = ['', ''];
$phonebookComplexResults = [];
$phonebookComplexHasSearched = false;
$changeMarksEmail = '';
$changeMarksContact = null;
$changeMarksContacts = [];
$changeMarksSelectedMarkIndex = null;
$changeMarksSelectedMarkLabel = '';
$changeMarksNewValue = '';
$phonebookEditValues = array_fill_keys(array_keys(phonebookEditableFields()), '');
$phonebookEditingId = '';
$phonebookEditFromBrowse = false;
$phonebookDeleteContact = null;
if (is_int($phonebookActiveId)) {
    $phonebookActiveId = (string) $phonebookActiveId;
}
if (!is_string($phonebookActiveId)
    || ($phonebookActiveId !== '' && !preg_match('/\A[1-9][0-9]*\z/', $phonebookActiveId))) {
    $phonebookActiveId = '';
}

$activeTable = $_SESSION['foxbrowse_active_table'] ?? '';
$activeRecord = $_SESSION['foxbrowse_active_record'] ?? '';
$activeId = $_SESSION['foxbrowse_active_id'] ?? '';
$activePageNumber = $_SESSION['foxbrowse_active_pagenn'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $command = trim((string) ($_POST['command'] ?? ''));
    $action = $_POST['action'] ?? 'command';

    if (!is_string($token) || !hash_equals($_SESSION['foxbrowse_csrf'], $token)) {
        http_response_code(400);
        $message = 'Invalid command token. Reload the screen.';
    } elseif ($action === 'export_record_pdf') {
        $recordLines = $_SESSION['foxbrowse_page_lines'] ?? null;
        $showPdfButton = in_array($activeTable, $tableNames, true)
            && $activeId !== ''
            && is_array($recordLines)
            && $recordLines !== [];

        if (!in_array($activeTable, $tableNames, true)
            || !preg_match('/\ATBL([1-9]|1[0-9]|2[0-5])_PAGINA\1\z/', $activeTable, $tableMatch)
            || !preg_match('/\A[1-9][0-9]*\z/', $activeId)
            || !is_array($recordLines)
            || $recordLines === []) {
            http_response_code(400);
            $message = 'Browse a record before exporting it as a PDF.';
        } else {
            $validRecordLines = true;
            foreach ($recordLines as $recordLine) {
                if (!is_string($recordLine)) {
                    $validRecordLines = false;
                    break;
                }
            }

            if (!$validRecordLines) {
                http_response_code(400);
                $message = 'The displayed record data is invalid.';
            } else {
                $pdfLines = [
                    'DATABASE: ' . $databaseFilename,
                    $activeTable . ' ' . $activeRecord
                        . ' ID=' . $activeId . ' PAGENN=' . $activePageNumber,
                    '',
                    ...$recordLines,
                ];
                $pdf = null;
                try {
                    $pdf = createRecordPdf($pdfLines);
                    $databaseName = pathinfo($databaseFilename, PATHINFO_FILENAME);
                    $filename = saveRecordPdf(
                        $pdf,
                        'tbl' . $tableMatch[1]
                            . 'pagina' . $tableMatch[1]
                            . $databaseName . date('His')
                    );
                } catch (RuntimeException $error) {
                    http_response_code(500);
                    $message = 'Could not create the PDF: ' . $error->getMessage();
                }

                if ($pdf !== null && isset($filename)) {
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: attachment; filename="' . $filename . '"');
                    header('Content-Length: ' . strlen($pdf));
                    header('Cache-Control: no-store');
                    echo $pdf;
                    exit;
                }
            }
        }

        if (is_array($recordLines)) {
            $displayLines = array_slice($recordLines, 0, $pageSize);
            $hasMoreLines = count($recordLines) > count($displayLines);
            $waitingForSpace = $hasMoreLines;
        }
    } elseif ($action === 'open_table') {
        $showBrowseDialog = true;
        $tableNumber = $_POST['table_number'] ?? '1';

        if (!is_string($tableNumber)
            || !preg_match('/\A(?:[1-9]|1[0-9]|2[0-5])\z/', $tableNumber)) {
            $message = 'Enter a table or page number from 1 to 25.';
        } elseif (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            http_response_code(500);
            $message = 'PDO SQLite is not available.';
        } else {
            try {
                $selectedTable = 'TBL' . $tableNumber . '_PAGINA' . $tableNumber;
                $database = new PDO('sqlite:' . $databasePath, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $exists = $database->prepare(
                    'SELECT 1 FROM sqlite_master WHERE type = :type AND name = :name'
                );
                $exists->execute(['type' => 'table', 'name' => $selectedTable]);

                if ($exists->fetchColumn() === false) {
                    $message = $selectedTable . ' was not found in the active database.';
                } else {
                    $statement = $database->prepare(
                        'SELECT * FROM "' . $selectedTable . '" WHERE "ID" = :id'
                    );
                    $statement->execute(['id' => 1]);
                    $row = $statement->fetch();

                    if ($row === false) {
                        $message = 'Record 1 was not found in ' . $selectedTable . '.';
                    } else {
                        $activeTable = $selectedTable;
                        $activeRecord = 'RECORD 1';
                        $activeId = (string) $row['ID'];
                        $activePageNumber = (string) $row['PAGENN'];
                        $_SESSION['foxbrowse_active_table'] = $activeTable;
                        $_SESSION['foxbrowse_active_record'] = $activeRecord;
                        $_SESSION['foxbrowse_active_id'] = $activeId;
                        $_SESSION['foxbrowse_active_pagenn'] = $activePageNumber;

                        $displayLines = formatRecordLines($row);
                        $_SESSION['foxbrowse_page_lines'] = $displayLines;
                        $_SESSION['foxbrowse_page_offset'] = min($pageSize, count($displayLines));
                        $displayLines = array_slice($displayLines, 0, $pageSize);
                        $hasMoreLines = $_SESSION['foxbrowse_page_offset']
                            < count($_SESSION['foxbrowse_page_lines']);
                        $waitingForSpace = $hasMoreLines;
                        $showBrowseDialog = false;
                        $showPdfButton = true;
                        $message = $hasMoreLines
                            ? 'Press SPACE to continue viewing lines.'
                            : $selectedTable . ' displayed.';
                    }
                }
            } catch (PDOException $error) {
                http_response_code(500);
                $message = 'Could not browse ' . $selectedTable . ': ' . $error->getMessage();
            }
        }
    } elseif ($action === 'select_database') {
        $showUseDialog = true;
        $selectedFilename = $_POST['database_filename'] ?? '';
        $selectedNumber = $_POST['database_number'] ?? '';

        if (is_string($selectedFilename) && $selectedFilename !== '') {
            $candidate = $selectedFilename;
        } elseif (is_string($selectedNumber)
            && preg_match('/\A[1-9][0-9]*\z/', $selectedNumber)) {
            $number = (int) $selectedNumber;
            $candidate = $databaseFiles[$number - 1] ?? '';
        } else {
            $candidate = '';
        }

        if (!is_string($candidate) || !in_array($candidate, $databaseFiles, true)) {
            $message = 'Choose a database from the list or enter its number.';
        } else {
            $selectedPath = __DIR__ . '/' . $candidate;
            if (!is_file($selectedPath) || is_link($selectedPath)) {
                $message = 'That database is no longer available.';
            } else {
                $databaseFilename = $candidate;
                $databasePath = $selectedPath;
                $_SESSION['foxbrowse_database'] = $databaseFilename;
                $activeTable = '';
                $activeRecord = '';
                $activeId = '';
                $activePageNumber = '';
                unset(
                    $_SESSION['foxbrowse_active_table'],
                    $_SESSION['foxbrowse_active_record'],
                    $_SESSION['foxbrowse_active_id'],
                    $_SESSION['foxbrowse_active_pagenn'],
                    $_SESSION['foxbrowse_page_lines'],
                    $_SESSION['foxbrowse_page_offset'],
                    $_SESSION['foxbrowse_replace_lines']
                );
                $showUseDialog = false;
                $message = 'Now using ' . $databaseFilename . '.';
            }
        }
    } elseif ($action === 'replace_line') {
        $showReplaceDialog = true;
        $replaceLines = $_SESSION['foxbrowse_replace_lines'] ?? [];
        $lineNumber = $_POST['line_number'] ?? '';
        $newText = $_POST['new_text'] ?? '';

        if (!is_string($lineNumber) || !preg_match('/\A(?:[1-9]|1[0-9]|2[0-5])\z/', $lineNumber)) {
            $message = 'Enter a line number from 1 to 25.';
        } elseif (!is_string($newText)) {
            $message = 'Enter text for the selected line.';
        } elseif (!in_array($activeTable, $tableNames, true) || $activeId === '') {
            $message = 'Browse the active table before replacing a line.';
        } elseif (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            http_response_code(500);
            $message = 'PDO SQLite is not available.';
        } else {
            try {
                $database = new PDO('sqlite:' . $databasePath, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $column = 'LINE' . $lineNumber;
                $update = $database->prepare(
                    'UPDATE "' . $activeTable . '" SET "' . $column . '" = :text WHERE "ID" = :id'
                );
                $update->execute([
                    'text' => $newText,
                    'id' => $activeId,
                ]);

                $statement = $database->prepare(
                    'SELECT * FROM "' . $activeTable . '" WHERE "ID" = :id'
                );
                $statement->execute(['id' => $activeId]);
                $row = $statement->fetch();

                if ($row === false) {
                    $message = 'The active record was not found.';
                } elseif ((string) $row[$column] !== $newText) {
                    http_response_code(500);
                    $message = 'The line replacement could not be verified.';
                } else {
                    $activePageNumber = (string) $row['PAGENN'];
                    $_SESSION['foxbrowse_active_pagenn'] = $activePageNumber;
                    $displayLines = formatRecordLines($row);
                    $replaceLines = $displayLines;
                    $_SESSION['foxbrowse_replace_lines'] = $replaceLines;
                    $_SESSION['foxbrowse_page_lines'] = $displayLines;
                    $displayLines = array_slice($displayLines, 0, $pageSize);
                    $_SESSION['foxbrowse_page_offset'] = count($displayLines);
                    $hasMoreLines = $_SESSION['foxbrowse_page_offset']
                        < count($_SESSION['foxbrowse_page_lines']);
                    $waitingForSpace = $hasMoreLines;
                    $showReplaceDialog = false;
                    $message = 'LINE' . $lineNumber . ' replaced.';
                }
            } catch (PDOException $error) {
                http_response_code(500);
                $message = 'Could not replace LINE' . $lineNumber . ': ' . $error->getMessage();
            }
        }
    } elseif ($action === 'delete_line') {
        $showDeleteDialog = true;
        $deleteLineNumber = $_POST['line_number'] ?? '1';

        if (!is_string($deleteLineNumber)
            || !preg_match('/\A(?:[1-9]|1[0-9]|2[0-5])\z/', $deleteLineNumber)) {
            $message = 'Enter a line number from 1 to 25.';
        } elseif (!in_array($activeTable, $tableNames, true) || $activeId === '') {
            $message = 'Browse the active table before deleting a line.';
        } elseif (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            http_response_code(500);
            $message = 'PDO SQLite is not available.';
        } else {
            try {
                $database = new PDO('sqlite:' . $databasePath, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $column = 'LINE' . $deleteLineNumber;
                $database->beginTransaction();
                $update = $database->prepare(
                    'UPDATE "' . $activeTable . '" SET "' . $column . '" = :text WHERE "ID" = :id'
                );
                $update->execute([
                    'text' => ' ',
                    'id' => $activeId,
                ]);

                $statement = $database->prepare(
                    'SELECT * FROM "' . $activeTable . '" WHERE "ID" = :id'
                );
                $statement->execute(['id' => $activeId]);
                $row = $statement->fetch();

                if ($row === false) {
                    $database->rollBack();
                    $message = 'The active record was not found.';
                } elseif ((string) ($row[$column] ?? '') !== ' ') {
                    $database->rollBack();
                    http_response_code(500);
                    $message = 'The line deletion could not be verified.';
                } else {
                    $database->commit();
                    $activePageNumber = (string) $row['PAGENN'];
                    $_SESSION['foxbrowse_active_pagenn'] = $activePageNumber;
                    $displayLines = formatRecordLines($row);
                    $_SESSION['foxbrowse_page_lines'] = $displayLines;
                    $displayLines = array_slice($displayLines, 0, $pageSize);
                    $_SESSION['foxbrowse_page_offset'] = count($displayLines);
                    $hasMoreLines = $_SESSION['foxbrowse_page_offset']
                        < count($_SESSION['foxbrowse_page_lines']);
                    $waitingForSpace = $hasMoreLines;
                    $showDeleteDialog = false;
                    $message = 'LINE' . $deleteLineNumber . ' replaced with one space.';
                }
            } catch (PDOException $error) {
                if (isset($database) && $database->inTransaction()) {
                    $database->rollBack();
                }
                http_response_code(500);
                $message = 'Could not delete LINE' . $deleteLineNumber . ': ' . $error->getMessage();
            }
        }
    } elseif ($action === 'overwrite_phonebook') {
        $showPhonebookDialog = true;
        $phonebookPath = __DIR__ . '/phonebook.db';
        $overwriteChoice = $_POST['overwrite_phonebook'] ?? '';

        if ($overwriteChoice !== 'yes') {
            $message = 'Confirm overwrite or cancel.';
        } elseif (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            http_response_code(500);
            $message = 'PDO SQLite is not available.';
        } elseif (is_link($phonebookPath)
            || (file_exists($phonebookPath) && !is_file($phonebookPath))) {
            $message = 'phonebook.db is not a regular file; no changes were made.';
        } else {
            try {
                $phonebookDatabase = new PDO('sqlite:' . $phonebookPath, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                overwritePhonebookDatabase($phonebookDatabase);
                $showPhonebookDialog = false;
                $message = 'Overwrote phonebook.db with a new phonebook1 table.';
            } catch (PDOException | RuntimeException $error) {
                if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                    $phonebookDatabase->rollBack();
                }
                http_response_code(500);
                $message = 'Could not overwrite phonebook.db: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'list_changemarks_records') {
        $phonebookMode = true;
        $showChangeMarksLookupDialog = true;
        $showChangeMarksRecordListDialog = true;
        $submittedEmail = $_POST['email'] ?? '';

        if (is_string($submittedEmail)) {
            $changeMarksEmail = trim($submittedEmail);
        }

        try {
            $phonebookDatabase = openPhonebookDatabase();
            $changeMarksContacts = $phonebookDatabase->query(
                'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
            )->fetchAll();
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not list phonebook records: ' . $error->getMessage();
        }
    } elseif ($action === 'select_changemarks_email') {
        $phonebookMode = true;
        $showChangeMarksLookupDialog = true;
        $submittedEmail = $_POST['email'] ?? '';

        if (!is_string($submittedEmail)
            || filter_var(trim($submittedEmail), FILTER_VALIDATE_EMAIL) === false) {
            $message = 'Choose a valid email address.';
        } else {
            $changeMarksEmail = trim($submittedEmail);
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $matches = phonebookContactsByEmail(
                    $phonebookDatabase,
                    $changeMarksEmail
                );
                if ($matches === []) {
                    $message = 'No phonebook record matches that email address.';
                } elseif (count($matches) > 1) {
                    $message = 'That email address matches multiple phonebook records.';
                } else {
                    $changeMarksContact = $matches[0];
                }
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open the selected phonebook record: '
                    . $error->getMessage();
            }
        }
    } elseif ($action === 'lookup_changemarks_record') {
        $phonebookMode = true;
        $showChangeMarksLookupDialog = true;
        $submittedEmail = $_POST['email'] ?? '';

        if (!is_string($submittedEmail)) {
            $message = 'Enter a valid email address.';
        } else {
            $changeMarksEmail = trim($submittedEmail);
            if (filter_var($changeMarksEmail, FILTER_VALIDATE_EMAIL) === false) {
                $message = 'Enter a valid email address.';
            } else {
                try {
                    $phonebookDatabase = openPhonebookDatabase();
                    $matches = phonebookContactsByEmail(
                        $phonebookDatabase,
                        $changeMarksEmail
                    );
                    if ($matches === []) {
                        $message = 'No phonebook record matches that email address.';
                    } elseif (count($matches) > 1) {
                        $message = 'That email address matches multiple phonebook records.';
                    } else {
                        $changeMarksContact = $matches[0];
                    }
                } catch (PDOException | RuntimeException $error) {
                    http_response_code(500);
                    $message = 'Could not search phonebook by email: '
                        . $error->getMessage();
                }
            }
        }
    } elseif ($action === 'recalculate_changemarks_average') {
        $phonebookMode = true;
        $showChangeMarksLookupDialog = true;
        $submittedEmail = $_POST['email'] ?? '';

        if (!is_string($submittedEmail)) {
            $message = 'Enter a valid email address.';
        } else {
            $changeMarksEmail = trim($submittedEmail);
            if (filter_var($changeMarksEmail, FILTER_VALIDATE_EMAIL) === false) {
                $message = 'Enter a valid email address.';
            } else {
                try {
                    $phonebookDatabase = openPhonebookDatabase();
                    $phonebookDatabase->beginTransaction();
                    $matches = phonebookContactsByEmail(
                        $phonebookDatabase,
                        $changeMarksEmail
                    );
                    if ($matches === []) {
                        $phonebookDatabase->rollBack();
                        $message = 'No phonebook record matches that email address.';
                    } elseif (count($matches) > 1) {
                        $phonebookDatabase->rollBack();
                        $message = 'That email address matches multiple phonebook records.';
                    } else {
                        $contact = $matches[0];
                        $changeMarksContact = $contact;
                        $notes = is_string($contact['notes'] ?? null)
                            ? $contact['notes']
                            : '';
                        $average = phonebookAverageFromNotes($notes);
                        if ($average === null) {
                            $phonebookDatabase->rollBack();
                            $message = 'Notes must contain numeric values E1 through E10 '
                                . 'before an average can be calculated.';
                        } else {
                            $update = $phonebookDatabase->prepare(
                                'UPDATE "phonebook1" SET "average" = :average '
                                . 'WHERE "id" = :id'
                            );
                            $update->execute([
                                'average' => $average,
                                'id' => $contact['id'],
                            ]);
                            $savedContact = fetchPhonebookContact(
                                $phonebookDatabase,
                                (string) $contact['id']
                            );
                            if ($savedContact === null
                                || phonebookDisplayValue(
                                    'average',
                                    $savedContact['average'] ?? null
                                ) !== $average) {
                                throw new RuntimeException(
                                    'The recalculated average could not be verified.'
                                );
                            }

                            $phonebookDatabase->commit();
                            $changeMarksContact = $savedContact;
                            $staleAverageIds = $_SESSION[
                                'foxbrowse_changemarks_stale_average_ids'
                            ] ?? [];
                            unset($staleAverageIds[(string) $contact['id']]);
                            if ($staleAverageIds === []) {
                                unset($_SESSION['foxbrowse_changemarks_stale_average_ids']);
                            } else {
                                $_SESSION['foxbrowse_changemarks_stale_average_ids']
                                    = $staleAverageIds;
                            }
                            $showChangeMarksUpdatedNotice = true;
                        }
                    }
                } catch (PDOException | RuntimeException $error) {
                    if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                        $phonebookDatabase->rollBack();
                    }
                    http_response_code(500);
                    $message = 'Could not recalculate average: ' . $error->getMessage();
                }
            }
        }
    } elseif ($action === 'select_changemarks_mark') {
        $phonebookMode = true;
        $showChangeMarksLookupDialog = true;
        $submittedEmail = $_POST['email'] ?? '';
        $submittedMarkIndex = $_POST['mark_index'] ?? '';

        if (!is_string($submittedEmail)
            || filter_var(trim($submittedEmail), FILTER_VALIDATE_EMAIL) === false
            || !is_string($submittedMarkIndex)
            || !preg_match('/\A(?:0|[1-9][0-9]*)\z/', $submittedMarkIndex)) {
            $message = 'Choose a valid email address and mark.';
        } else {
            $changeMarksEmail = trim($submittedEmail);
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $matches = phonebookContactsByEmail(
                    $phonebookDatabase,
                    $changeMarksEmail
                );
                if ($matches === []) {
                    $message = 'No phonebook record matches that email address.';
                } elseif (count($matches) > 1) {
                    $message = 'That email address matches multiple phonebook records.';
                } else {
                    $changeMarksContact = $matches[0];
                    $marks = phonebookMarksFromNotes(
                        (string) ($changeMarksContact['notes'] ?? '')
                    );
                    $markIndex = (int) $submittedMarkIndex;
                    if (!array_key_exists($markIndex, $marks)) {
                        $message = 'That mark is no longer available.';
                    } else {
                        $changeMarksSelectedMarkIndex = $markIndex;
                        $changeMarksSelectedMarkLabel = $marks[$markIndex]['label'];
                        $changeMarksNewValue = $marks[$markIndex]['value'];
                    }
                }
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open the selected phonebook record: '
                    . $error->getMessage();
            }
        }
    } elseif ($action === 'save_changemarks_mark') {
        $phonebookMode = true;
        $showChangeMarksLookupDialog = true;
        $submittedEmail = $_POST['email'] ?? '';
        $submittedMarkIndex = $_POST['mark_index'] ?? '';
        $submittedOriginalMark = $_POST['original_mark'] ?? '';
        $submittedNewValue = $_POST['new_value'] ?? '';
        $validEmail = is_string($submittedEmail)
            && filter_var(trim($submittedEmail), FILTER_VALIDATE_EMAIL) !== false;
        $validMarkIndex = is_string($submittedMarkIndex)
            && preg_match('/\A(?:0|[1-9][0-9]*)\z/', $submittedMarkIndex) === 1;
        $validNewValue = is_string($submittedNewValue)
            && strlen(trim($submittedNewValue)) <= 40
            && preg_match(
                '/\A[+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)\z/',
                trim($submittedNewValue)
            ) === 1;
        $changeMarksEmail = $validEmail ? trim($submittedEmail) : '';
        $changeMarksNewValue = is_string($submittedNewValue)
            ? trim($submittedNewValue)
            : '';

        if (!$validEmail || !$validMarkIndex) {
            $message = 'Choose a valid email address and mark.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookDatabase->beginTransaction();
                $matches = phonebookContactsByEmail(
                    $phonebookDatabase,
                    $changeMarksEmail
                );
                if ($matches === []) {
                    $phonebookDatabase->rollBack();
                    $message = 'No phonebook record matches that email address.';
                } elseif (count($matches) > 1) {
                    $phonebookDatabase->rollBack();
                    $message = 'That email address matches multiple phonebook records.';
                } else {
                    $contact = $matches[0];
                    $changeMarksContact = $contact;
                    $notes = (string) ($contact['notes'] ?? '');
                    $marks = phonebookMarksFromNotes($notes);
                    $markIndex = (int) $submittedMarkIndex;
                    if (!array_key_exists($markIndex, $marks)) {
                        $phonebookDatabase->rollBack();
                        $message = 'That mark is no longer available.';
                    } else {
                        $selectedMark = $marks[$markIndex];
                        $changeMarksSelectedMarkIndex = $markIndex;
                        $changeMarksSelectedMarkLabel = $selectedMark['label'];
                        if (!$validNewValue) {
                            $phonebookDatabase->rollBack();
                            $message = 'Enter a numeric mark value.';
                        } elseif (!is_string($submittedOriginalMark)
                            || $submittedOriginalMark !== $selectedMark['label']) {
                            $phonebookDatabase->rollBack();
                            $message = 'The mark changed. Review it before saving again.';
                        } else {
                            $updatedNotes = substr_replace(
                                $notes,
                                $changeMarksNewValue,
                                $selectedMark['value_offset'],
                                $selectedMark['value_length']
                            );
                            $update = $phonebookDatabase->prepare(
                                'UPDATE "phonebook1" SET "notes" = :notes WHERE "id" = :id'
                            );
                            $update->execute([
                                'notes' => $updatedNotes,
                                'id' => $contact['id'],
                            ]);
                            $savedContact = fetchPhonebookContact(
                                $phonebookDatabase,
                                (string) $contact['id']
                            );
                            if ($savedContact === null
                                || ($savedContact['notes'] ?? null) !== $updatedNotes) {
                                throw new RuntimeException(
                                    'The updated mark could not be verified.'
                                );
                            }

                            $phonebookDatabase->commit();
                            $changeMarksContact = $savedContact;
                            $changeMarksSelectedMarkIndex = null;
                            $changeMarksSelectedMarkLabel = '';
                            $changeMarksNewValue = '';
                            $_SESSION['foxbrowse_changemarks_stale_average_ids'] ??= [];
                            $_SESSION['foxbrowse_changemarks_stale_average_ids']
                                [(string) $contact['id']] = true;
                            $showChangeMarksMarkWarning = true;
                        }
                    }
                }
            } catch (PDOException | RuntimeException $error) {
                if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                    $phonebookDatabase->rollBack();
                }
                http_response_code(500);
                $message = 'Could not save the mark: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'reset_all_marks') {
        $phonebookMode = true;
        $decision = $_POST['decision'] ?? '';
        if ($decision === 'no') {
            $showPhonebookOptionsDialog = true;
            $message = 'Reset cancelled. No marks were changed.';
        } elseif ($decision !== 'yes') {
            $showResetMarksConfirmDialog = true;
            $message = 'Confirm or cancel resetting all phonebook marks.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookDatabase->beginTransaction();
                $contacts = $phonebookDatabase->query(
                    'SELECT "id", "notes", "average" FROM "phonebook1" ORDER BY "id"'
                )->fetchAll();
                $updateContact = $phonebookDatabase->prepare(
                    'UPDATE "phonebook1" SET "notes" = :notes, "average" = :average '
                    . 'WHERE "id" = :id'
                );
                $verifyContact = $phonebookDatabase->prepare(
                    'SELECT "notes", "average" FROM "phonebook1" WHERE "id" = :id'
                );
                $missingMarkCount = 0;
                $processedRecordCount = 0;
                $markPattern = '/\b(E[0-9]+)\s*-\s*'
                    . '([+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+))\s*\./i';

                foreach ($contacts as $contact) {
                    $notes = is_string($contact['notes'] ?? null)
                        ? $contact['notes']
                        : '';
                    preg_match_all(
                        $markPattern,
                        $notes,
                        $marks,
                        PREG_SET_ORDER | PREG_OFFSET_CAPTURE
                    );
                    $presentMarkNumbers = [];
                    foreach ($marks as $mark) {
                        if (preg_match('/\AE([0-9]+)\z/i', $mark[1][0], $numberMatch) === 1) {
                            $number = (int) $numberMatch[1];
                            if ($number >= 1 && $number <= 10) {
                                $presentMarkNumbers[$number] = true;
                            }
                        }
                    }
                    $updatedNotes = $notes;
                    foreach (array_reverse($marks) as $mark) {
                        $updatedNotes = substr_replace(
                            $updatedNotes,
                            '5',
                            $mark[2][1],
                            strlen($mark[2][0])
                        );
                    }
                    $missingMarks = [];
                    for ($markNumber = 1; $markNumber <= 10; $markNumber++) {
                        if (!isset($presentMarkNumbers[$markNumber])) {
                            $missingMarks[] = 'E' . $markNumber . '-5.';
                        }
                    }
                    if ($missingMarks !== []) {
                        $separator = $updatedNotes !== ''
                            && preg_match('/\s\z/', $updatedNotes) !== 1
                            ? ' '
                            : '';
                        $updatedNotes .= $separator . implode(' ', $missingMarks);
                    }
                    $missingMarkCount += count($missingMarks);
                    $average = phonebookAverageFromNotes($updatedNotes);
                    if ($average === null) {
                        throw new RuntimeException(
                            'Could not calculate the average for record '
                            . (string) $contact['id'] . '.'
                        );
                    }

                    $updateContact->execute([
                        'notes' => $updatedNotes,
                        'average' => $average,
                        'id' => $contact['id'],
                    ]);
                    $verifyContact->execute(['id' => $contact['id']]);
                    $savedContact = $verifyContact->fetch();
                    if ($savedContact === false
                        || $savedContact['notes'] !== $updatedNotes
                        || phonebookDisplayValue(
                            'average',
                            $savedContact['average'] ?? null
                        ) !== $average) {
                        throw new RuntimeException(
                            'Updated marks and average could not be verified for record '
                            . (string) $contact['id'] . '.'
                        );
                    }
                    $processedRecordCount++;
                }

                $phonebookDatabase->commit();
                unset($_SESSION['foxbrowse_changemarks_stale_average_ids']);
                $showPhonebookOptionsDialog = true;
                if ($processedRecordCount === 0) {
                    $message = 'No phonebook records were found.';
                } else {
                    $message = 'Reset all marks to 5 and recalculated averages for '
                        . $processedRecordCount . ' records. Added '
                        . $missingMarkCount . ' missing E1-E10 marks.';
                }
            } catch (PDOException | RuntimeException $error) {
                if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                    $phonebookDatabase->rollBack();
                }
                http_response_code(500);
                $showPhonebookOptionsDialog = true;
                $message = 'Could not reset phonebook marks and averages: '
                    . $error->getMessage();
            }
        }
    } elseif ($action === 'phonebook_passphrase') {
        $phonebookMode = true;
        $attempts = $_SESSION['foxbrowse_phonebook_passphrase_attempts'] ?? 0;
        if (!is_int($attempts) || $attempts < 0 || $attempts > 3) {
            $attempts = 0;
        }
        try {
            $entered = normalizePhonebookPassphraseWord(
                (string) ($_POST['passphrase'] ?? '')
            );
            $validWords = phonebookPassphraseWords();
            $romanSums = [15 => 'xv', 16 => 'xvi', 17 => 'xvii', 18 => 'xviii'];
            if (preg_match(
                    '/^([a-z]{5,6})([56])([a-z]{5,6})([56])([a-z]{5,6})([56])(xv|xvi|xvii|xviii)$/',
                    $entered,
                    $matches
                ) === 1
                && in_array($matches[1], $validWords, true)
                && in_array($matches[3], $validWords, true)
                && in_array($matches[5], $validWords, true)
                && strlen($matches[1]) === (int) $matches[2]
                && strlen($matches[3]) === (int) $matches[4]
                && strlen($matches[5]) === (int) $matches[6]
                && strcmp($matches[1], $matches[3]) < 0
                && strcmp($matches[3], $matches[5]) < 0
                && ($romanSums[(int) $matches[2] + (int) $matches[4] + (int) $matches[6]] ?? '')
                    === $matches[7]) {
                $_SESSION['foxbrowse_phonebook_passphrase_ok'] = true;
                $passphrasePurpose = $_SESSION['foxbrowse_phonebook_passphrase_purpose'] ?? '';
                unset(
                    $_SESSION['foxbrowse_phonebook_passphrase_pending'],
                    $_SESSION['foxbrowse_phonebook_passphrase_attempts'],
                    $_SESSION['foxbrowse_phonebook_passphrase_purpose']
                );
                if ($passphrasePurpose === 'append.now!') {
                    openPhonebookDatabase();
                    $showPhonebookEditDialog = true;
                    $phonebookEditingId = '';
                    $phonebookEditValues = array_fill_keys(
                        array_keys(phonebookEditableFields()),
                        ''
                    );
                    $displayLines = [];
                    $message = 'Ready.';
                } elseif ($passphrasePurpose === 'marks.do!') {
                    openPhonebookDatabase();
                    $showChangeMarksLookupDialog = true;
                    $displayLines = [];
                    $message = 'Ready.';
                } elseif ($passphrasePurpose === 'replacemark.now!') {
                    openPhonebookDatabase();
                    $showReplaceMarkDialog = true;
                    $displayLines = [];
                    $message = 'Ready.';
                } elseif ($passphrasePurpose === 'resetmarks.now!') {
                    openPhonebookDatabase();
                    $showResetMarksConfirmDialog = true;
                    $displayLines = [];
                    $message = 'Ready.';
                } elseif ($passphrasePurpose === 'showmecodes.now!') {
                    $path = __DIR__ . '/moi_ebook_cities.db';
                    if (!is_file($path) || is_link($path)) {
                        throw new RuntimeException('moi_ebook_cities.db is missing.');
                    }
                    $database = new PDO('sqlite:' . $path, null, null, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    ]);
                    $columns = [];
                    for ($line = 1; $line <= 25; $line++) {
                        $columns[] = '"LINE' . $line . '"';
                    }
                    $statement = $database->prepare(
                        'SELECT ' . implode(', ', $columns)
                        . ' FROM "TBL25_PAGINA25" WHERE "ID" = 25 LIMIT 1'
                    );
                    $statement->execute();
                    $record = $statement->fetch();
                    if (!is_array($record)) {
                        $message = 'Record 25 is missing from table 25 of moi_ebook_cities.db.';
                        $displayLines = [];
                    } else {
                        $displayLines = [];
                        for ($line = 1; $line <= 25; $line++) {
                            $displayLines[] = 'LINE' . $line . '='
                                . (string) ($record['LINE' . $line] ?? '');
                        }
                        $message = '';
                    }
                } elseif ($passphrasePurpose === 'createphonebook.now!') {
                    $phonebookPath = __DIR__ . '/phonebook.db';
                    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                        http_response_code(500);
                        $message = 'PDO SQLite is not available.';
                    } elseif (is_link($phonebookPath) || (file_exists($phonebookPath) && !is_file($phonebookPath))) {
                        $message = 'phonebook.db is not a regular file; no changes were made.';
                    } elseif (file_exists($phonebookPath)) {
                        $showPhonebookDialog = true;
                        $message = 'phonebook.db already exists. Overwriting removes its existing tables and records.';
                    } else {
                        $phonebookDatabase = new PDO('sqlite:' . $phonebookPath, null, null, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        ]);
                        createPhonebookTable($phonebookDatabase);
                        $message = 'Created phonebook.db with the phonebook1 table.';
                    }
                    $displayLines = [];
                } else {
                $phonebookDatabase = openPhonebookDatabase();
                $contact = fetchPhonebookContact($phonebookDatabase, '1');
                if ($contact === null) {
                    $phonebookActiveId = '';
                    unset($_SESSION['foxbrowse_phonebook_active_id']);
                    $displayLines = ['PHONEBOOK1 has no record with ID 1.'];
                } else {
                    $phonebookActiveId = '1';
                    $_SESSION['foxbrowse_phonebook_active_id'] = $phonebookActiveId;
                    $displayLines = formatPhonebookRecord($contact);
                }
                $showPhonebookOptionsDialog = true;
                $message = 'Ready.';
                }
            } else {
                $attempts++;
                if ($attempts >= 3) {
                    $closed = true;
                    $displayLines = [];
                    $message = 'Session closed.';
                    $activeTable = '';
                    $activeRecord = '';
                    $activeId = '';
                    $activePageNumber = '';
                    $phonebookActiveId = '';
                    unset(
                        $_SESSION['foxbrowse_phonebook_passphrase_purpose'],
                        $_SESSION['foxbrowse_phonebook_passphrase_pending'],
                        $_SESSION['foxbrowse_phonebook_passphrase_attempts'],
                        $_SESSION['foxbrowse_phonebook_passphrase_ok'],
                        $_SESSION['foxbrowse_phonebook_active_id'],
                        $_SESSION['foxbrowse_active_table'],
                        $_SESSION['foxbrowse_active_record'],
                        $_SESSION['foxbrowse_active_id'],
                        $_SESSION['foxbrowse_active_pagenn']
                    );
                } else {
                    $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                    $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = $attempts;
                    $phonebookPassphraseTriesLeft = 3 - $attempts;
                    $showPhonebookPassphraseDialog = true;
                    $displayLines = [];
                    $message = 'Incorrect passphrase. '
                        . $phonebookPassphraseTriesLeft
                        . ($phonebookPassphraseTriesLeft === 1 ? ' try' : ' tries')
                        . ' left.';
                }
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $showPhonebookPassphraseDialog = true;
            $phonebookPassphraseTriesLeft = max(1, 3 - $attempts);
            $message = 'Could not check passphrase: ' . $error->getMessage();
        }
    } elseif ($action === 'database_passphrase') {
        $attempts = $_SESSION['foxbrowse_database_passphrase_attempts'] ?? 0;
        if (!is_int($attempts) || $attempts < 0 || $attempts > 3) {
            $attempts = 0;
        }
        try {
            $entered = normalizePhonebookPassphraseWord(
                (string) ($_POST['passphrase'] ?? '')
            );
            $validWords = phonebookPassphraseWords(5, 10);
            if (preg_match(
                    '/^([a-z]{5,10})([0-9]{1,2})([a-z]{5,10})([0-9]{1,2})$/',
                    $entered,
                    $matches
                ) === 1
                && in_array($matches[1], $validWords, true)
                && in_array($matches[3], $validWords, true)
                && strlen($matches[1]) === (int) $matches[2]
                && strlen($matches[3]) === (int) $matches[4]
                && strcmp($matches[1], $matches[3]) < 0) {
                $_SESSION['foxbrowse_database_passphrase_ok'] = true;
                unset(
                    $_SESSION['foxbrowse_database_passphrase_pending'],
                    $_SESSION['foxbrowse_database_passphrase_attempts']
                );
                $showUseDialog = true;
                $message = 'Ready.';
            } else {
                $attempts++;
                if ($attempts >= 3) {
                    $closed = true;
                    $displayLines = [];
                    $message = 'Session closed.';
                    $activeTable = '';
                    $activeRecord = '';
                    $activeId = '';
                    $activePageNumber = '';
                    unset(
                        $_SESSION['foxbrowse_database_passphrase_pending'],
                        $_SESSION['foxbrowse_database_passphrase_attempts'],
                        $_SESSION['foxbrowse_database_passphrase_ok'],
                        $_SESSION['foxbrowse_active_table'],
                        $_SESSION['foxbrowse_active_record'],
                        $_SESSION['foxbrowse_active_id'],
                        $_SESSION['foxbrowse_active_pagenn']
                    );
                } else {
                    $_SESSION['foxbrowse_database_passphrase_pending'] = true;
                    $_SESSION['foxbrowse_database_passphrase_attempts'] = $attempts;
                    $databasePassphraseTriesLeft = 3 - $attempts;
                    $showDatabasePassphraseDialog = true;
                    $displayLines = [];
                    $message = 'Incorrect passphrase. '
                        . $databasePassphraseTriesLeft
                        . ($databasePassphraseTriesLeft === 1 ? ' try' : ' tries')
                        . ' left.';
                }
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $showDatabasePassphraseDialog = true;
            $databasePassphraseTriesLeft = max(1, 3 - $attempts);
            $message = 'Could not check passphrase: ' . $error->getMessage();
        }
    } elseif ($action === 'phonebook_option'
        && empty($_SESSION['foxbrowse_phonebook_passphrase_ok'])) {
        $phonebookMode = true;
        $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
        $_SESSION['foxbrowse_phonebook_passphrase_attempts'] ??= 0;
        $attempts = $_SESSION['foxbrowse_phonebook_passphrase_attempts'];
        $phonebookPassphraseTriesLeft = is_int($attempts)
            ? max(1, 3 - $attempts)
            : 3;
        $showPhonebookPassphraseDialog = true;
        $displayLines = [];
        $message = 'Enter passphrase of today:';
    } elseif ($action === 'phonebook_option') {
        $phonebookMode = true;
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $currentContact = $phonebookActiveId !== ''
                ? fetchPhonebookContact($phonebookDatabase, $phonebookActiveId)
                : null;
            if ($currentContact !== null) {
                $phonebookActiveId = (string) $currentContact['id'];
                $_SESSION['foxbrowse_phonebook_active_id'] = $phonebookActiveId;
                $displayLines = formatPhonebookRecord($currentContact);
            } else {
                $phonebookActiveId = '';
                unset($_SESSION['foxbrowse_phonebook_active_id']);
                $displayLines = ['PHONEBOOK1 has no selected contact.'];
            }

            $phonebookOption = $_POST['phonebook_option'] ?? '';
            if ($phonebookOption === 'locate') {
                $showPhonebookLocateDialog = true;
            } elseif ($phonebookOption === 'create') {
                $showPhonebookEditDialog = true;
                $phonebookEditingId = '';
                $phonebookEditValues = array_fill_keys(
                    array_keys(phonebookEditableFields()),
                    ''
                );
            } elseif ($phonebookOption === 'edit') {
                $showPhonebookEditEmailDialog = true;
            } elseif ($phonebookOption === 'delete') {
                if ($currentContact === null) {
                    $showPhonebookOptionsDialog = true;
                    $message = 'Select a contact before deleting.';
                } else {
                    $phonebookDeleteContact = $currentContact;
                    $showPhonebookDeleteDialog = true;
                }
            } elseif ($phonebookOption === 'list') {
                $phonebookContacts = $phonebookDatabase->query(
                    'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
                )->fetchAll();
                $showPhonebookListDialog = true;
            } elseif ($phonebookOption === 'browse_fields') {
                $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
                $phonebookBrowseTable = $phonebookTable['table'];
                $phonebookBrowseFields = $phonebookTable['fields'];
                $showPhonebookFieldsDialog = true;
            } elseif ($phonebookOption === 'browse_complex_fields') {
                $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
                $phonebookBrowseTable = $phonebookTable['table'];
                $phonebookBrowseFields = $phonebookTable['fields'];
                $showPhonebookComplexFieldsDialog = true;
            } elseif ($phonebookOption === 'reset_marks') {
                $showResetMarksConfirmDialog = true;
            } else {
                $showPhonebookOptionsDialog = true;
                $message = 'Choose a phonebook option.';
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not open phonebook: ' . $error->getMessage();
        }
    } elseif ($action === 'show_phonebook_replace_string_dialog') {
        $phonebookMode = true;
        $showPhonebookListDialog = true;
        $showPhonebookReplaceStringDialog = true;
        unset($_SESSION['foxbrowse_pending_note_replacement']);
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookContacts = $phonebookDatabase->query(
                'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
            )->fetchAll();
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not open phonebook: ' . $error->getMessage();
        }
    } elseif ($action === 'check_phonebook_note_target') {
        $phonebookMode = true;
        $showPhonebookListDialog = true;
        $showPhonebookReplaceStringDialog = true;
        unset($_SESSION['foxbrowse_pending_note_replacement']);
        $oldValue = $_POST['old_value'] ?? '';
        $newValue = $_POST['new_value'] ?? '';
        $recordIdentifier = $_POST['record_identifier'] ?? '';
        $validInput = is_string($oldValue)
            && is_string($newValue)
            && is_string($recordIdentifier);
        $phonebookReplaceOldValue = is_string($oldValue) ? trim($oldValue) : '';
        $phonebookReplaceNewValue = is_string($newValue) ? trim($newValue) : '';
        $phonebookReplaceRecordNumber = is_string($recordIdentifier)
            ? trim($recordIdentifier)
            : '';

        if (!$validInput
            || $phonebookReplaceOldValue === ''
            || $phonebookReplaceNewValue === ''
            || strlen($phonebookReplaceOldValue) > 500
            || strlen($phonebookReplaceNewValue) > 500
            || $phonebookReplaceRecordNumber === ''
            || strlen($phonebookReplaceRecordNumber) > 500) {
            $message = 'Enter both marks and a valid email address or record number.';
        }

        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookContacts = $phonebookDatabase->query(
                'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
            )->fetchAll();

            if ($message === 'Ready.') {
                $contact = null;
                if (preg_match(
                    '/\A[1-9][0-9]*\z/',
                    $phonebookReplaceRecordNumber
                )) {
                    $contact = fetchPhonebookContact(
                        $phonebookDatabase,
                        $phonebookReplaceRecordNumber
                    );
                    if ($contact === null) {
                        $message = 'No contact exists for record '
                            . $phonebookReplaceRecordNumber . '.';
                    }
                } elseif (filter_var(
                    $phonebookReplaceRecordNumber,
                    FILTER_VALIDATE_EMAIL
                ) !== false) {
                    $findByEmail = $phonebookDatabase->prepare(
                        'SELECT * FROM "phonebook1" '
                        . 'WHERE "email1" COLLATE NOCASE = :email1 '
                        . 'OR "email2" COLLATE NOCASE = :email2 '
                        . 'ORDER BY "id" LIMIT 2'
                    );
                    $findByEmail->execute([
                        'email1' => $phonebookReplaceRecordNumber,
                        'email2' => $phonebookReplaceRecordNumber,
                    ]);
                    $matches = $findByEmail->fetchAll();
                    if ($matches === []) {
                        $message = 'Email address was not found in the phonebook.';
                    } elseif (count($matches) > 1) {
                        $message = 'Email address matches multiple contacts; use a record number.';
                    } else {
                        $contact = $matches[0];
                    }
                } else {
                    $message = 'Enter a valid email address or record number.';
                }

                if ($contact !== null) {
                    $notes = is_string($contact['notes'] ?? null)
                        ? $contact['notes']
                        : '';
                    $replacementCount = substr_count(
                        $notes,
                        $phonebookReplaceOldValue
                    );
                    if ($replacementCount === 0) {
                        $message = 'The value was not found in Notes for record '
                            . (string) $contact['id'] . '.';
                    } else {
                        $phonebookPendingReplacement = [
                            'old_value' => $phonebookReplaceOldValue,
                            'new_value' => $phonebookReplaceNewValue,
                            'record_number' => (string) $contact['id'],
                            'record_identifier' => $phonebookReplaceRecordNumber,
                            'email' => phonebookContactEmail($contact),
                        ];
                        $_SESSION['foxbrowse_pending_note_replacement'] =
                            $phonebookPendingReplacement;
                        $phonebookTargetValidated = true;
                        $message = 'Record verified. Click Replace value to continue.';
                    }
                }
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not verify the replacement target: ' . $error->getMessage();
        }
    } elseif ($action === 'replace_phonebook_note_string') {
        $phonebookMode = true;
        $phonebookTargetValidated = true;
        $showPhonebookListDialog = true;
        $showPhonebookReplaceStringDialog = true;
        $submittedOldValue = $_POST['old_value'] ?? '';
        $submittedNewValue = $_POST['new_value'] ?? '';
        $submittedIdentifier = $_POST['record_identifier'] ?? '';
        $pending = $_SESSION['foxbrowse_pending_note_replacement'] ?? null;
        $pendingIsValid = is_array($pending)
            && is_string($pending['old_value'] ?? null)
            && $pending['old_value'] !== ''
            && is_string($pending['new_value'] ?? null)
            && $pending['new_value'] !== ''
            && is_string($pending['record_number'] ?? null)
            && preg_match('/\A[1-9][0-9]*\z/', $pending['record_number']) === 1
            && is_string($pending['record_identifier'] ?? null)
            && $pending['record_identifier'] !== ''
            && is_string($pending['email'] ?? null);
        $submittedValuesMatch = is_string($submittedOldValue)
            && is_string($submittedNewValue)
            && is_string($submittedIdentifier)
            && $pendingIsValid
            && trim($submittedOldValue) === $pending['old_value']
            && trim($submittedNewValue) === $pending['new_value']
            && trim($submittedIdentifier) === $pending['record_identifier'];
        $phonebookReplaceOldValue = is_string($submittedOldValue)
            ? trim($submittedOldValue)
            : '';
        $phonebookReplaceNewValue = is_string($submittedNewValue)
            ? trim($submittedNewValue)
            : '';
        $phonebookReplaceRecordNumber = is_string($submittedIdentifier)
            ? trim($submittedIdentifier)
            : '';

        if ($pendingIsValid && $submittedValuesMatch) {
            $phonebookPendingReplacement = $pending;
            $phonebookReplacementEmail = $pending['email'];
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookContacts = $phonebookDatabase->query(
                    'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
                )->fetchAll();
                $contact = fetchPhonebookContact(
                    $phonebookDatabase,
                    $pending['record_number']
                );
                $notes = is_string($contact['notes'] ?? null)
                    ? $contact['notes']
                    : '';
                if ($contact === null
                    || !str_contains($notes, $pending['old_value'])) {
                    unset($_SESSION['foxbrowse_pending_note_replacement']);
                    $phonebookTargetValidated = false;
                    $message = 'The record or mark changed. Check the target again.';
                } else {
                    $phonebookPendingReplacement['email'] =
                        phonebookContactEmail($contact);
                    $_SESSION['foxbrowse_pending_note_replacement'] =
                        $phonebookPendingReplacement;
                    $phonebookReplacementEmail =
                        $phonebookPendingReplacement['email'];
                    $showPhonebookReplaceStringDialog = false;
                    $showPhonebookReplaceConfirmDialog = true;
                }
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not recheck the replacement target: '
                    . $error->getMessage();
            }
        } else {
            unset($_SESSION['foxbrowse_pending_note_replacement']);
            $phonebookTargetValidated = false;
            $message = 'Check the email address or record number again before replacing.';
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookContacts = $phonebookDatabase->query(
                    'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
                )->fetchAll();
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not reopen phonebook: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'confirm_phonebook_note_replacement') {
        $phonebookMode = true;
        $showPhonebookListDialog = true;
        $decision = $_POST['decision'] ?? '';
        $pending = $_SESSION['foxbrowse_pending_note_replacement'] ?? null;
        $pendingIsValid = is_array($pending)
            && is_string($pending['old_value'] ?? null)
            && $pending['old_value'] !== ''
            && is_string($pending['new_value'] ?? null)
            && $pending['new_value'] !== ''
            && is_string($pending['record_number'] ?? null)
            && preg_match('/\A[1-9][0-9]*\z/', $pending['record_number']) === 1
            && is_string($pending['record_identifier'] ?? null)
            && $pending['record_identifier'] !== ''
            && is_string($pending['email'] ?? null);

        if ($decision === 'no') {
            unset($_SESSION['foxbrowse_pending_note_replacement']);
            $message = 'Replacement cancelled.';
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookContacts = $phonebookDatabase->query(
                    'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
                )->fetchAll();
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not reopen phonebook: ' . $error->getMessage();
            }
        } elseif (!$pendingIsValid) {
            unset($_SESSION['foxbrowse_pending_note_replacement']);
            $message = 'There is no valid pending replacement to confirm.';
        } else {
            $phonebookPendingReplacement = $pending;
            $phonebookReplaceOldValue = $pending['old_value'];
            $phonebookReplaceNewValue = $pending['new_value'];
            $phonebookReplaceRecordNumber = $pending['record_identifier'];
            $phonebookReplacementEmail = $pending['email'];
            $showPhonebookReplaceConfirmDialog = true;

            if ($decision !== 'yes') {
                $message = 'Choose Yes or No.';
                try {
                    $phonebookDatabase = openPhonebookDatabase();
                    $phonebookContacts = $phonebookDatabase->query(
                        'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
                    )->fetchAll();
                } catch (PDOException | RuntimeException $error) {
                    http_response_code(500);
                    $message = 'Could not reopen phonebook: ' . $error->getMessage();
                }
            } else {
                try {
                    $phonebookDatabase = openPhonebookDatabase();
                    $phonebookContacts = $phonebookDatabase->query(
                        'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
                    )->fetchAll();
                    $phonebookDatabase->beginTransaction();
                    $phonebookPendingRecordId = $pending['record_number'];
                    $contact = fetchPhonebookContact(
                        $phonebookDatabase,
                        $phonebookPendingRecordId
                    );
                    $notes = is_string($contact['notes'] ?? null)
                        ? $contact['notes']
                        : '';
                    if ($contact === null
                        || !str_contains($notes, $phonebookReplaceOldValue)) {
                        $phonebookDatabase->rollBack();
                        unset($_SESSION['foxbrowse_pending_note_replacement']);
                        $showPhonebookReplaceConfirmDialog = false;
                        $showPhonebookReplaceStringDialog = true;
                        $message = 'The contact or mark changed before confirmation. '
                            . 'Review the replacement and try again.';
                    } else {
                        $updatedNotes = str_replace(
                            $phonebookReplaceOldValue,
                            $phonebookReplaceNewValue,
                            $notes
                        );
                        $update = $phonebookDatabase->prepare(
                            'UPDATE "phonebook1" SET "notes" = :notes WHERE "id" = :id'
                        );
                        $update->execute([
                            'notes' => $updatedNotes,
                            'id' => $phonebookPendingRecordId,
                        ]);
                        $savedContact = fetchPhonebookContact(
                            $phonebookDatabase,
                            $phonebookPendingRecordId
                        );
                        if ($savedContact === null
                            || ($savedContact['notes'] ?? null) !== $updatedNotes) {
                            throw new RuntimeException(
                                'The replacement could not be verified after saving.'
                            );
                        }

                        $phonebookReplacementEmail = phonebookContactEmail($savedContact);
                        $phonebookContacts = $phonebookDatabase->query(
                            'SELECT * FROM "phonebook1" '
                            . 'ORDER BY "surname", "name", "id"'
                        )->fetchAll();
                        $phonebookDatabase->commit();
                        unset($_SESSION['foxbrowse_pending_note_replacement']);
                        $showPhonebookReplaceConfirmDialog = false;
                        $showPhonebookReplaceSuccess = true;
                    }
                } catch (PDOException | RuntimeException $error) {
                    if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                        $phonebookDatabase->rollBack();
                    }
                    http_response_code(500);
                    $message = 'Could not replace the Notes value: ' . $error->getMessage();
                }
            }
        }
    } elseif ($action === 'export_phonebook_marks_pdf') {
        $phonebookMode = true;
        $showPhonebookListDialog = true;
        $showMarksPdfTitleDialog = true;
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookContacts = $phonebookDatabase->query(
                'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
            )->fetchAll();
        } catch (RuntimeException | PDOException $error) {
            $showMarksPdfTitleDialog = false;
            http_response_code(500);
            $message = 'Could not open phonebook for PDF export: ' . $error->getMessage();
        }
    } elseif ($action === 'create_phonebook_marks_pdf') {
        $phonebookMode = true;
        $showPhonebookListDialog = true;
        $showMarksPdfTitleDialog = true;
        $submittedTitle = $_POST['report_title'] ?? null;
        if (!is_string($submittedTitle)) {
            $message = 'Enter a title for the report.';
        } else {
            $marksPdfTitle = trim($submittedTitle);
            if ($marksPdfTitle === ''
                || preg_match('/\A.{1,200}\z/us', $marksPdfTitle) !== 1) {
                $message = 'Enter a report title of 1 to 200 characters.';
            } else {
                try {
                    $phonebookDatabase = openPhonebookDatabase();
                    $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
                    $phonebookBrowseTable = $phonebookTable['table'];
                    $phonebookBrowseFields = $phonebookTable['fields'];
                    if (array_diff(
                        ['email1', 'email2', 'notes', 'average'],
                        $phonebookBrowseFields
                    ) !== []) {
                        throw new RuntimeException(
                            'The first phonebook table is missing Email, Notes, or Average fields.'
                        );
                    }

                    $quotedTable = quoteSqliteIdentifier($phonebookBrowseTable);
                    $records = $phonebookDatabase->query(
                        'SELECT "email1", "email2", "notes", "average" FROM '
                        . $quotedTable . ' ORDER BY "surname", "name", "id"'
                    )->fetchAll();
                    $phonebookContacts = $phonebookDatabase->query(
                        'SELECT * FROM ' . $quotedTable
                        . ' ORDER BY "surname", "name", "id"'
                    )->fetchAll();

                    $pdf = createMarksPdf($records, $marksPdfTitle);
                    $filename = 'phonebook-marks-' . date('Ymd-His') . '.pdf';
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: attachment; filename="' . $filename . '"');
                    header('Content-Length: ' . strlen($pdf));
                    header('Cache-Control: no-store');
                    echo $pdf;
                    exit;
                } catch (RuntimeException | PDOException $error) {
                    http_response_code(500);
                    $message = 'Could not export marks to PDF: ' . $error->getMessage();
                }
            }

            if ($phonebookContacts === []) {
                try {
                    $phonebookDatabase = openPhonebookDatabase();
                    $phonebookContacts = $phonebookDatabase->query(
                        'SELECT * FROM "phonebook1" ORDER BY "surname", "name", "id"'
                    )->fetchAll();
                } catch (RuntimeException | PDOException $error) {
                    http_response_code(500);
                    $message = 'Could not open phonebook for PDF export: '
                        . $error->getMessage();
                }
            }
        }
    } elseif ($action === 'calculate_phonebook_averages') {
        $phonebookMode = true;
        $showPhonebookListDialog = true;
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
            $phonebookBrowseTable = $phonebookTable['table'];
            $phonebookBrowseFields = $phonebookTable['fields'];
            if (array_diff(
                array_merge(['id'], array_keys(phonebookEditableFields())),
                $phonebookBrowseFields
            ) !== []) {
                throw new RuntimeException(
                    'The first phonebook table is missing required contact fields.'
                );
            }

            $quotedTable = quoteSqliteIdentifier($phonebookBrowseTable);
            $phonebookDatabase->beginTransaction();
            $records = $phonebookDatabase->query(
                'SELECT "id", "notes" FROM ' . $quotedTable
            )->fetchAll();
            $update = $phonebookDatabase->prepare(
                'UPDATE ' . $quotedTable . ' SET "average" = :average WHERE "id" = :id'
            );
            $calculatedAverages = [];
            foreach ($records as $record) {
                if (!is_string($record['notes'] ?? null)) {
                    continue;
                }
                $average = phonebookAverageFromNotes($record['notes']);
                if ($average === null) {
                    continue;
                }

                $update->execute([
                    'average' => $average,
                    'id' => $record['id'],
                ]);
                $calculatedAverages[(string) $record['id']] = $average;
            }

            $verifiedAverages = [];
            foreach ($phonebookDatabase->query(
                'SELECT "id", "average" FROM ' . $quotedTable
            )->fetchAll() as $record) {
                $verifiedAverages[(string) $record['id']] =
                    phonebookDisplayValue('average', $record['average'] ?? null);
            }
            foreach ($calculatedAverages as $id => $average) {
                if (($verifiedAverages[$id] ?? null) !== $average) {
                    throw new RuntimeException(
                        'A calculated average could not be verified after saving.'
                    );
                }
            }

            $phonebookContacts = $phonebookDatabase->query(
                'SELECT * FROM ' . $quotedTable
                . ' ORDER BY "surname", "name", "id"'
            )->fetchAll();
            $phonebookDatabase->commit();
            $skippedCount = count($records) - count($calculatedAverages);
            $message = $calculatedAverages === []
                ? 'No contacts had all E1 through E10 values in Notes.'
                : 'Updated Average for ' . count($calculatedAverages)
                    . ' contact(s); ' . $skippedCount
                    . ' record(s) did not have all ten values in Notes.';
        } catch (PDOException | RuntimeException $error) {
            if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                $phonebookDatabase->rollBack();
            }
            http_response_code(500);
            $message = 'Could not calculate averages: ' . $error->getMessage();
        }
    } elseif ($action === 'find_phonebook_edit_email') {
        $phonebookMode = true;
        $showPhonebookEditEmailDialog = true;
        $phonebookEditEmail = $_POST['email1'] ?? '';
        $phonebookEditPhone = $_POST['phone'] ?? '';
        if (!is_string($phonebookEditEmail) || !is_string($phonebookEditPhone)) {
            $phonebookEditEmail = '';
            $phonebookEditPhone = '';
            $message = 'Enter a valid Email 1 address or phone number.';
        } else {
            $phonebookEditEmail = trim($phonebookEditEmail);
            $phonebookEditPhone = trim($phonebookEditPhone);
            if ($phonebookEditEmail === '' && $phonebookEditPhone === '') {
                $message = 'Enter an Email 1 address, a phone number, or both.';
            } else {
                try {
                    $phonebookDatabase = openPhonebookDatabase();
                    $conditions = [];
                    $parameters = [];
                    if ($phonebookEditEmail !== '') {
                        $conditions[] = '"email1" = :email COLLATE NOCASE';
                        $parameters['email'] = $phonebookEditEmail;
                    }
                    if ($phonebookEditPhone !== '') {
                        $conditions[] = '("phone1" = :phone1 OR "phone2" = :phone2)';
                        $parameters['phone1'] = $phonebookEditPhone;
                        $parameters['phone2'] = $phonebookEditPhone;
                    }
                    $statement = $phonebookDatabase->prepare(
                        'SELECT * FROM "phonebook1" '
                        . 'WHERE (' . implode(' OR ', $conditions) . ')'
                        . ' ORDER BY "id" LIMIT 2'
                    );
                    $statement->execute($parameters);
                    $matches = $statement->fetchAll();

                    if ($matches === []) {
                        $message = 'No contact matches the entered criteria.';
                    } elseif (count($matches) > 1) {
                        $message = 'More than one contact matches the entered criteria.';
                    } else {
                        $currentContact = $matches[0];
                        $phonebookEditingId = (string) $currentContact['id'];
                        foreach (array_keys(phonebookEditableFields()) as $field) {
                            $phonebookEditValues[$field] =
                                phonebookDisplayValue(
                                    $field,
                                    $currentContact[$field] ?? null
                                );
                        }
                        $showPhonebookEditEmailDialog = false;
                        $showPhonebookEditDialog = true;
                    }
                } catch (PDOException | RuntimeException $error) {
                    http_response_code(500);
                    $message = 'Could not find contact by the entered criteria: '
                        . $error->getMessage();
                }
            }
        }
    } elseif ($action === 'select_phonebook_field') {
        $phonebookMode = true;
        $fieldLetter = $_POST['field_letter'] ?? '';
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
            $phonebookBrowseTable = $phonebookTable['table'];
            $phonebookBrowseFields = $phonebookTable['fields'];
            $fieldIndex = is_string($fieldLetter)
                ? phonebookFieldIndex($fieldLetter, $phonebookBrowseFields)
                : null;

            if ($fieldIndex === null) {
                $showPhonebookFieldsDialog = true;
                $message = 'Choose a valid field letter.';
            } else {
                $phonebookBrowseFieldNumber = (string) ($fieldIndex + 1);
                $phonebookBrowseFieldName = $phonebookBrowseFields[$fieldIndex];
                $showPhonebookFieldSearchDialog = true;
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not browse phonebook fields: ' . $error->getMessage();
        }
    } elseif ($action === 'search_phonebook_field') {
        $phonebookMode = true;
        $showPhonebookFieldSearchDialog = true;
        $phonebookBrowseFieldNumber = $_POST['field_number'] ?? '';
        $phonebookBrowseSearch = $_POST['search'] ?? '';
        if (!is_string($phonebookBrowseFieldNumber)) {
            $phonebookBrowseFieldNumber = '';
        }
        if (!is_string($phonebookBrowseSearch)) {
            $phonebookBrowseSearch = '';
        }
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
            $phonebookBrowseTable = $phonebookTable['table'];
            $phonebookBrowseFields = $phonebookTable['fields'];

            if (!is_string($phonebookBrowseFieldNumber)
                || !preg_match('/\A[1-9][0-9]*\z/', $phonebookBrowseFieldNumber)
                || !array_key_exists((int) $phonebookBrowseFieldNumber - 1, $phonebookBrowseFields)) {
                $showPhonebookFieldSearchDialog = false;
                $showPhonebookFieldsDialog = true;
                $message = 'Choose a valid field number.';
            } elseif (!is_string($phonebookBrowseSearch)) {
                $phonebookBrowseSearch = '';
                $message = 'Enter text to search for.';
            } else {
                $phonebookBrowseFieldName =
                    $phonebookBrowseFields[(int) $phonebookBrowseFieldNumber - 1];
                if (trim($phonebookBrowseSearch) === '') {
                    $message = 'Enter text to search for.';
                } else {
                    $phonebookBrowseResults = searchPhonebookFieldRecords(
                        $phonebookDatabase,
                        $phonebookBrowseTable,
                        $phonebookBrowseFieldName,
                        $phonebookBrowseSearch
                    );
                    $phonebookBrowseHasSearched = true;
                    $message = count($phonebookBrowseResults) . ' matching contact(s).';
                }
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not search phonebook fields: ' . $error->getMessage();
        }
    } elseif ($action === 'edit_phonebook_field_contact') {
        $phonebookMode = true;
        $showPhonebookFieldSearchDialog = true;
        $phonebookBrowseFieldNumber = $_POST['field_number'] ?? '';
        $phonebookBrowseSearch = $_POST['search'] ?? '';
        if (!is_string($phonebookBrowseFieldNumber)) {
            $phonebookBrowseFieldNumber = '';
        }
        if (!is_string($phonebookBrowseSearch)) {
            $phonebookBrowseSearch = '';
        }
        $contactId = $_POST['contact_id'] ?? '';
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
            $phonebookBrowseTable = $phonebookTable['table'];
            $phonebookBrowseFields = $phonebookTable['fields'];

            if (!is_string($phonebookBrowseFieldNumber)
                || !preg_match('/\A[1-9][0-9]*\z/', $phonebookBrowseFieldNumber)
                || !array_key_exists((int) $phonebookBrowseFieldNumber - 1, $phonebookBrowseFields)) {
                $message = 'Choose a valid field.';
            } elseif (!is_string($phonebookBrowseSearch)
                || trim($phonebookBrowseSearch) === '') {
                $phonebookBrowseSearch = '';
                $message = 'Enter text to search for.';
            } else {
                $phonebookBrowseFieldName =
                    $phonebookBrowseFields[(int) $phonebookBrowseFieldNumber - 1];
                $phonebookBrowseResults = searchPhonebookFieldRecords(
                    $phonebookDatabase,
                    $phonebookBrowseTable,
                    $phonebookBrowseFieldName,
                    $phonebookBrowseSearch
                );
                $phonebookBrowseHasSearched = true;
                $currentContact = null;
                if (!is_string($contactId)
                    || !preg_match('/\A[1-9][0-9]*\z/', $contactId)) {
                    $message = 'Select a contact before editing.';
                } else {
                    foreach ($phonebookBrowseResults as $result) {
                        if ((string) ($result['id'] ?? '') === $contactId) {
                            $currentContact = $result;
                            break;
                        }
                    }
                    if ($currentContact === null) {
                        $message = 'That contact is not in the current search results.';
                    } elseif (array_diff(
                        array_keys(phonebookEditableFields()),
                        $phonebookBrowseFields
                    ) !== []) {
                        $message = 'The first phonebook table does not contain all editable contact fields.';
                    } else {
                        $phonebookEditingId = $contactId;
                        foreach (array_keys(phonebookEditableFields()) as $field) {
                            $phonebookEditValues[$field] = phonebookDisplayValue(
                                $field,
                                $currentContact[$field] ?? null
                            );
                        }
                        $phonebookEditFromBrowse = true;
                        $showPhonebookFieldSearchDialog = false;
                        $showPhonebookEditDialog = true;
                    }
                }
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not open contact for editing: ' . $error->getMessage();
        }
    } elseif ($action === 'select_phonebook_complex_fields') {
        $phonebookMode = true;
        $phonebookComplexFieldLetters = $_POST['field_letters'] ?? [];
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
            $phonebookBrowseTable = $phonebookTable['table'];
            $phonebookBrowseFields = $phonebookTable['fields'];
            $phonebookComplexFieldNames = selectedPhonebookFields(
                $phonebookComplexFieldLetters,
                $phonebookBrowseFields
            ) ?? [];

            if (count($phonebookComplexFieldNames) !== 2) {
                $showPhonebookComplexFieldsDialog = true;
                $message = 'Select exactly two different fields.';
            } else {
                $showPhonebookComplexSearchDialog = true;
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not browse phonebook fields: ' . $error->getMessage();
        }
    } elseif ($action === 'search_phonebook_complex_fields') {
        $phonebookMode = true;
        $showPhonebookComplexSearchDialog = true;
        $phonebookComplexFieldLetters = $_POST['field_letters'] ?? [];
        $phonebookComplexSearches = [
            $_POST['search_one'] ?? '',
            $_POST['search_two'] ?? '',
        ];
        try {
            $phonebookDatabase = openPhonebookDatabase();
            $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
            $phonebookBrowseTable = $phonebookTable['table'];
            $phonebookBrowseFields = $phonebookTable['fields'];
            $phonebookComplexFieldNames = selectedPhonebookFields(
                $phonebookComplexFieldLetters,
                $phonebookBrowseFields
            ) ?? [];

            if (count($phonebookComplexFieldNames) !== 2) {
                $showPhonebookComplexSearchDialog = false;
                $showPhonebookComplexFieldsDialog = true;
                $message = 'Select exactly two different fields.';
            } elseif (!is_string($phonebookComplexSearches[0])
                || !is_string($phonebookComplexSearches[1])) {
                $phonebookComplexSearches = ['', ''];
                $message = 'Enter text for both selected fields.';
            } elseif (trim($phonebookComplexSearches[0]) === ''
                || trim($phonebookComplexSearches[1]) === '') {
                $message = 'Enter text for both selected fields.';
            } else {
                $statement = $phonebookDatabase->prepare(
                    'SELECT * FROM '
                    . quoteSqliteIdentifier($phonebookBrowseTable)
                    . ' WHERE CAST('
                    . quoteSqliteIdentifier($phonebookComplexFieldNames[0])
                    . ' AS TEXT) LIKE :search_one ESCAPE \'!\' AND CAST('
                    . quoteSqliteIdentifier($phonebookComplexFieldNames[1])
                    . ' AS TEXT) LIKE :search_two ESCAPE \'!\''
                );
                $statement->execute([
                    'search_one' => phonebookContainsPattern($phonebookComplexSearches[0]),
                    'search_two' => phonebookContainsPattern($phonebookComplexSearches[1]),
                ]);
                $phonebookComplexResults = $statement->fetchAll();
                $phonebookComplexHasSearched = true;
                $message = count($phonebookComplexResults) . ' matching contact(s).';
            }
        } catch (PDOException | RuntimeException $error) {
            http_response_code(500);
            $message = 'Could not search phonebook fields: ' . $error->getMessage();
        }
    } elseif ($action === 'locate_phonebook_contact') {
        $phonebookMode = true;
        $showPhonebookLocateDialog = true;
        $phonebookSearch = $_POST['search'] ?? '';

        if (!is_string($phonebookSearch)) {
            $phonebookSearch = '';
            $message = 'Enter a search term.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $currentContact = $phonebookActiveId !== ''
                    ? fetchPhonebookContact($phonebookDatabase, $phonebookActiveId)
                    : null;
                if ($currentContact !== null) {
                    $displayLines = formatPhonebookRecord($currentContact);
                } else {
                    $phonebookActiveId = '';
                    unset($_SESSION['foxbrowse_phonebook_active_id']);
                    $displayLines = ['PHONEBOOK1 has no selected contact.'];
                }
                if (trim($phonebookSearch) !== '') {
                    $searchFields = [
                        'name', 'surname', 'email1', 'email2', 'phone1', 'phone2',
                        'address', 'address2', 'city', 'region', 'postal_code',
                        'country', 'company', 'job_title', 'average', 'notes',
                    ];
                    $conditions = ['CAST("id" AS TEXT) LIKE ?'];
                    foreach ($searchFields as $field) {
                        $conditions[] = '"' . $field . '" LIKE ?';
                    }
                    $statement = $phonebookDatabase->prepare(
                        'SELECT * FROM "phonebook1" WHERE ('
                        . implode(' OR ', $conditions)
                        . ') ORDER BY "surname", "name", "id"'
                    );
                    $statement->execute(array_fill(
                        0,
                        count($conditions),
                        '%' . trim($phonebookSearch) . '%'
                    ));
                    $phonebookResults = $statement->fetchAll();
                    $message = count($phonebookResults) . ' matching contact(s).';
                } else {
                    $message = 'Enter a name, email, phone, or other search detail.';
                }
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not locate contacts: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'select_phonebook_contact') {
        $phonebookMode = true;
        $contactId = $_POST['contact_id'] ?? '';
        if (!is_string($contactId) || !preg_match('/\A[1-9][0-9]*\z/', $contactId)) {
            $message = 'Choose a valid contact.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $currentContact = fetchPhonebookContact($phonebookDatabase, $contactId);
                if ($currentContact === null) {
                    $message = 'That contact was not found.';
                } else {
                    $phonebookActiveId = (string) $currentContact['id'];
                    $_SESSION['foxbrowse_phonebook_active_id'] = $phonebookActiveId;
                    $displayLines = formatPhonebookRecord($currentContact);
                    $showPhonebookOptionsDialog = true;
                    $message = 'Contact selected.';
                }
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not select contact: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'save_phonebook_contact') {
        $phonebookMode = true;
        $showPhonebookEditDialog = true;
        $phonebookEditFromBrowse = ($_POST['return_to_field_search'] ?? '') === 'yes';
        if ($phonebookEditFromBrowse) {
            $phonebookBrowseFieldNumber = $_POST['field_number'] ?? '';
            $phonebookBrowseSearch = $_POST['search'] ?? '';
            if (!is_string($phonebookBrowseFieldNumber)) {
                $phonebookBrowseFieldNumber = '';
            }
            if (!is_string($phonebookBrowseSearch)) {
                $phonebookBrowseSearch = '';
            }
        }
        $phonebookEditingId = $_POST['contact_id'] ?? '';
        $invalidEditingId = !is_string($phonebookEditingId);
        if ($invalidEditingId) {
            $phonebookEditingId = '';
        }
        $fields = array_keys(phonebookEditableFields());
        $validValues = true;
        $validAverage = true;
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? '';
            if (!is_string($value)) {
                $validValues = false;
                break;
            }
            $phonebookEditValues[$field] = $field === 'notes' ? $value : trim($value);
            $maximumLength = $field === 'notes' ? 4000 : 500;
            if (strlen($phonebookEditValues[$field]) > $maximumLength) {
                $validValues = false;
                break;
            }
            if ($field === 'average'
                && $phonebookEditValues[$field] !== ''
                && !preg_match(
                    '/\A-?\d{1,8}(?:\.\d{1,2})?\z/',
                    $phonebookEditValues[$field]
                )) {
                $validAverage = false;
            }
        }

        if ($invalidEditingId
            || ($phonebookEditingId !== ''
                && !preg_match('/\A[1-9][0-9]*\z/', $phonebookEditingId))) {
            $message = 'Choose a valid contact to edit.';
        } elseif (!$validValues) {
            $message = 'Some contact fields are invalid or too long.';
        } elseif (!$validAverage) {
            $message = 'Average must be numeric with at most two decimal places.';
        } elseif ($phonebookEditValues['name'] === ''
            || $phonebookEditValues['surname'] === '') {
            $message = 'Name and surname are required.';
        } elseif ($phonebookEditFromBrowse
            && (!is_string($phonebookBrowseFieldNumber)
                || !preg_match('/\A[1-9][0-9]*\z/', $phonebookBrowseFieldNumber)
                || !is_string($phonebookBrowseSearch)
                || trim($phonebookBrowseSearch) === '')) {
            $message = 'The browse search details are invalid.';
        } else {
            if ($phonebookEditValues['average'] === '') {
                $phonebookEditValues['average'] = null;
            }
            $phonebookSaveTable = 'phonebook1';
            try {
                $phonebookDatabase = openPhonebookDatabase();
                if ($phonebookEditFromBrowse) {
                    $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
                    $phonebookBrowseTable = $phonebookTable['table'];
                    $phonebookBrowseFields = $phonebookTable['fields'];
                    if (!array_key_exists(
                        (int) $phonebookBrowseFieldNumber - 1,
                        $phonebookBrowseFields
                    )) {
                        throw new RuntimeException('The browse field no longer exists.');
                    }
                    if (array_diff(
                        array_merge(['id'], array_keys(phonebookEditableFields())),
                        $phonebookBrowseFields
                    ) !== []) {
                        throw new RuntimeException(
                            'The first phonebook table does not contain all editable contact fields.'
                        );
                    }
                    $phonebookBrowseFieldName =
                        $phonebookBrowseFields[(int) $phonebookBrowseFieldNumber - 1];
                    $phonebookSaveTable = $phonebookBrowseTable;
                }
                $phonebookDatabase->beginTransaction();
                if ($phonebookEditFromBrowse) {
                    $phonebookBrowseResults = searchPhonebookFieldRecords(
                        $phonebookDatabase,
                        $phonebookBrowseTable,
                        $phonebookBrowseFieldName,
                        $phonebookBrowseSearch
                    );
                }
                if ($phonebookEditingId !== '') {
                    $assignments = [];
                    foreach ($fields as $field) {
                        $assignments[] = '"' . $field . '" = :' . $field;
                    }
                    $phonebookEditValues['id'] = $phonebookEditingId;
                    $statement = $phonebookDatabase->prepare(
                        'UPDATE ' . quoteSqliteIdentifier($phonebookSaveTable)
                        . ' SET ' . implode(', ', $assignments)
                        . ' WHERE "id" = :id'
                    );
                    $statement->execute($phonebookEditValues);
                    $savedId = $phonebookEditingId;
                } else {
                    $quotedFields = '"' . implode('", "', $fields) . '"';
                    $placeholders = ':' . implode(', :', $fields);
                    $statement = $phonebookDatabase->prepare(
                        'INSERT INTO "phonebook1" (' . $quotedFields . ') VALUES ('
                        . $placeholders . ')'
                    );
                    $statement->execute($phonebookEditValues);
                    $savedId = $phonebookDatabase->lastInsertId();
                }

                $savedContactStatement = $phonebookDatabase->prepare(
                    'SELECT * FROM '
                    . quoteSqliteIdentifier($phonebookSaveTable)
                    . ' WHERE "id" = :id'
                );
                $savedContactStatement->execute(['id' => $savedId]);
                $savedContact = $savedContactStatement->fetch();
                if ($savedContact === false) {
                    $savedContact = null;
                }
                $matchesSubmittedValues = $savedContact !== null;
                foreach ($fields as $field) {
                    if ($savedContact === null
                        || phonebookDisplayValue(
                            $field,
                            $savedContact[$field] ?? null
                        ) !== phonebookDisplayValue(
                            $field,
                            $phonebookEditValues[$field] ?? null
                        )) {
                        $matchesSubmittedValues = false;
                        break;
                    }
                }
                if (!$matchesSubmittedValues) {
                    throw new RuntimeException('The saved contact could not be verified.');
                }
                if ($phonebookEditFromBrowse) {
                    foreach ($phonebookBrowseResults as &$browseResult) {
                        if ((string) ($browseResult['id'] ?? '') === $savedId) {
                            $browseResult = $savedContact;
                            break;
                        }
                    }
                    unset($browseResult);
                    $phonebookBrowseHasSearched = true;
                }
                $phonebookDatabase->commit();
                $phonebookActiveId = $savedId;
                $_SESSION['foxbrowse_phonebook_active_id'] = $phonebookActiveId;
                $displayLines = formatPhonebookRecord($savedContact);
                $showPhonebookEditDialog = false;
                if ($phonebookEditFromBrowse) {
                    $showPhonebookFieldSearchDialog = true;
                    $message = 'Contact updated.';
                } else {
                    $showPhonebookOptionsDialog = true;
                    $message = $phonebookEditingId === ''
                        ? 'Contact created.'
                        : 'Contact updated.';
                }
            } catch (PDOException | RuntimeException $error) {
                if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                    $phonebookDatabase->rollBack();
                }
                http_response_code(500);
                $message = 'Could not save contact: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'check_replacemark_email') {
        $phonebookMode = true;
        $showReplaceMarkDialog = true;
        $submittedEmail = $_POST['email'] ?? '';
        $replaceMarkEmail = is_string($submittedEmail) ? trim($submittedEmail) : '';

        if (strlen($replaceMarkEmail) > 500
            || filter_var($replaceMarkEmail, FILTER_VALIDATE_EMAIL) === false) {
            $message = 'Enter a valid student email address.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $matches = phonebookContactsByEmail($phonebookDatabase, $replaceMarkEmail);
                if ($matches === []) {
                    $message = 'No phonebook record matches that email address.';
                } elseif (count($matches) > 1) {
                    $message = 'That email address matches multiple phonebook records.';
                } else {
                    $replaceMarkStage = 'email_found';
                    $replaceMarkFeedback = 'Record found!';
                }
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not find the student record: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'check_replacemark_mark') {
        $phonebookMode = true;
        $showReplaceMarkDialog = true;
        $replaceMarkStage = 'mark';
        $submittedEmail = $_POST['email'] ?? '';
        $submittedMark = $_POST['mark'] ?? '';
        $submittedNewValue = $_POST['new_mark'] ?? '';
        $replaceMarkEmail = is_string($submittedEmail) ? trim($submittedEmail) : '';
        $replaceMarkLabel = is_string($submittedMark) ? trim($submittedMark) : '';
        $replaceMarkNewValue = is_string($submittedNewValue)
            ? trim($submittedNewValue)
            : '';
        $validEmail = strlen($replaceMarkEmail) <= 500
            && filter_var($replaceMarkEmail, FILTER_VALIDATE_EMAIL) !== false;
        $validMark = preg_match('/\AE[0-9]{1,3}\z/i', $replaceMarkLabel) === 1;
        $validNewValue = strlen($replaceMarkNewValue) <= 40
            && preg_match(
                '/\A[+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)\z/',
                $replaceMarkNewValue
            ) === 1;

        if (!$validEmail) {
            $message = 'Enter a valid student email address.';
        } elseif (!$validMark || !$validNewValue) {
            $message = 'Enter a mark such as E1 and a numeric new mark.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $matches = phonebookContactsByEmail($phonebookDatabase, $replaceMarkEmail);
                if ($matches === []) {
                    $message = 'No phonebook record matches that email address.';
                } elseif (count($matches) > 1) {
                    $message = 'That email address matches multiple phonebook records.';
                } else {
                    $contact = $matches[0];
                    $marks = phonebookMarksFromNotes((string) ($contact['notes'] ?? ''));
                    $matchingMarks = array_values(array_filter(
                        $marks,
                        static fn(array $candidate): bool =>
                            strcasecmp($candidate['label'], $replaceMarkLabel) === 0
                    ));
                    if ($matchingMarks === []) {
                        $message = 'That mark was not found for this student email.';
                    } elseif (count($matchingMarks) > 1) {
                        $message = 'That mark appears more than once for this student email.';
                    } else {
                        $replaceMarkOriginalValue = $matchingMarks[0]['value'];
                        $replaceMarkStage = 'mark_found';
                        $replaceMarkFeedback = 'Mark for that student email found!';
                    }
                }
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not find the requested mark: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'confirm_replacemark') {
        $phonebookMode = true;
        $showReplaceMarkDialog = true;
        $replaceMarkStage = 'mark';
        $submittedMark = $_POST['mark'] ?? '';
        $submittedNewValue = $_POST['new_mark'] ?? '';
        $submittedEmail = $_POST['email'] ?? '';
        $submittedOriginalValue = $_POST['original_value'] ?? '';
        $replaceMarkLabel = is_string($submittedMark) ? trim($submittedMark) : '';
        $replaceMarkNewValue = is_string($submittedNewValue)
            ? trim($submittedNewValue)
            : '';
        $replaceMarkEmail = is_string($submittedEmail) ? trim($submittedEmail) : '';
        $replaceMarkOriginalValue = is_string($submittedOriginalValue)
            ? trim($submittedOriginalValue)
            : '';
        $validEmail = strlen($replaceMarkEmail) <= 500
            && filter_var($replaceMarkEmail, FILTER_VALIDATE_EMAIL) !== false;
        $validMark = preg_match('/\AE[0-9]{1,3}\z/i', $replaceMarkLabel) === 1;
        $validNewValue = strlen($replaceMarkNewValue) <= 40
            && preg_match(
                '/\A[+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)\z/',
                $replaceMarkNewValue
            ) === 1;
        $validOriginalValue = preg_match(
            '/\A[+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)\z/',
            $replaceMarkOriginalValue
        ) === 1;

        if (!$validEmail || !$validMark || !$validNewValue || !$validOriginalValue) {
            $message = 'The replacement details are invalid. Review the mark again.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookDatabase->beginTransaction();
                $matches = phonebookContactsByEmail($phonebookDatabase, $replaceMarkEmail);
                if ($matches === []) {
                    $phonebookDatabase->rollBack();
                    $message = 'No phonebook record matches that email address.';
                } elseif (count($matches) > 1) {
                    $phonebookDatabase->rollBack();
                    $message = 'That email address matches multiple phonebook records.';
                } else {
                    $contact = $matches[0];
                    $notes = (string) ($contact['notes'] ?? '');
                    $marks = phonebookMarksFromNotes($notes);
                    $matchingMarks = array_values(array_filter(
                        $marks,
                        static fn(array $candidate): bool =>
                            strcasecmp($candidate['label'], $replaceMarkLabel) === 0
                    ));
                    if (count($matchingMarks) !== 1) {
                        $phonebookDatabase->rollBack();
                        $message = $matchingMarks === []
                            ? 'That mark was not found for this student email.'
                            : 'That mark appears more than once for this student email.';
                    } elseif ($matchingMarks[0]['value'] !== $replaceMarkOriginalValue) {
                        $phonebookDatabase->rollBack();
                        $message = 'The mark changed since review. Please find the mark again.';
                    } else {
                        $selectedMark = $matchingMarks[0];
                        $updatedNotes = substr_replace(
                            $notes,
                            $replaceMarkNewValue,
                            $selectedMark['value_offset'],
                            $selectedMark['value_length']
                        );
                        $update = $phonebookDatabase->prepare(
                            'UPDATE "phonebook1" SET "notes" = :notes WHERE "id" = :id'
                        );
                        $update->execute([
                            'notes' => $updatedNotes,
                            'id' => $contact['id'],
                        ]);
                        $savedContact = fetchPhonebookContact(
                            $phonebookDatabase,
                            (string) $contact['id']
                        );
                        if ($savedContact === null
                            || ($savedContact['notes'] ?? null) !== $updatedNotes) {
                            throw new RuntimeException(
                                'The updated mark could not be verified.'
                            );
                        }
                        $phonebookDatabase->commit();
                        $_SESSION['foxbrowse_changemarks_stale_average_ids'] ??= [];
                        $_SESSION['foxbrowse_changemarks_stale_average_ids']
                            [(string) $contact['id']] = true;
                        $replaceMarkStage = 'complete';
                        $replaceMarkCompleted = true;
                        $message = 'Mark replacement saved. The average must be recalculated.';
                    }
                }
            } catch (PDOException | RuntimeException $error) {
                if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                    $phonebookDatabase->rollBack();
                }
                http_response_code(500);
                $message = 'Could not replace the mark: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'delete_phonebook_contact') {
        $phonebookMode = true;
        $showPhonebookDeleteDialog = true;
        $contactId = $_POST['contact_id'] ?? '';
        $confirmDelete = $_POST['confirm_delete'] ?? '';

        if (!is_string($contactId) || !preg_match('/\A[1-9][0-9]*\z/', $contactId)) {
            $message = 'Choose a valid contact to delete.';
        } else {
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookDeleteContact = fetchPhonebookContact($phonebookDatabase, $contactId);
                if ($phonebookDeleteContact === null) {
                    $showPhonebookDeleteDialog = false;
                    $showPhonebookOptionsDialog = true;
                    $phonebookActiveId = '';
                    unset($_SESSION['foxbrowse_phonebook_active_id']);
                    $displayLines = ['PHONEBOOK1 has no selected contact.'];
                    $message = 'That contact was not found.';
                } elseif ($confirmDelete !== 'yes') {
                    $message = 'Confirm deletion or cancel.';
                    $displayLines = formatPhonebookRecord($phonebookDeleteContact);
                } else {
                    $phonebookDatabase->beginTransaction();
                    $delete = $phonebookDatabase->prepare(
                        'DELETE FROM "phonebook1" WHERE "id" = :id'
                    );
                    $delete->execute(['id' => $contactId]);
                    if ($delete->rowCount() !== 1) {
                        throw new RuntimeException('The contact could not be deleted.');
                    }
                    $nextContact = $phonebookDatabase->query(
                        'SELECT * FROM "phonebook1" ORDER BY "id" LIMIT 1'
                    )->fetch();
                    $phonebookDatabase->commit();
                    if ($nextContact === false) {
                        $phonebookActiveId = '';
                        unset($_SESSION['foxbrowse_phonebook_active_id']);
                        $displayLines = ['PHONEBOOK1 has no contacts.'];
                    } else {
                        $phonebookActiveId = (string) $nextContact['id'];
                        $_SESSION['foxbrowse_phonebook_active_id'] = $phonebookActiveId;
                        $displayLines = formatPhonebookRecord($nextContact);
                    }
                    $showPhonebookDeleteDialog = false;
                    $showPhonebookOptionsDialog = true;
                    $message = 'Contact deleted.';
                }
            } catch (PDOException | RuntimeException $error) {
                if (isset($phonebookDatabase) && $phonebookDatabase->inTransaction()) {
                    $phonebookDatabase->rollBack();
                }
                http_response_code(500);
                $message = 'Could not delete contact: ' . $error->getMessage();
            }
        }
    } elseif ($action === 'continue') {
        $pageLines = $_SESSION['foxbrowse_page_lines'] ?? [];
        $pageOffset = $_SESSION['foxbrowse_page_offset'] ?? 0;

        if (is_array($pageLines) && is_int($pageOffset)
            && $pageOffset < count($pageLines)) {
            $displayLines = array_slice($pageLines, $pageOffset, $pageSize);
            $pageOffset += count($displayLines);
            $_SESSION['foxbrowse_page_offset'] = $pageOffset;
            $hasMoreLines = $pageOffset < count($pageLines);
            $waitingForSpace = $hasMoreLines;
            $message = $hasMoreLines
                ? 'Press SPACE to continue viewing lines.'
                : 'End of table.';
        } else {
            unset($_SESSION['foxbrowse_page_lines'], $_SESSION['foxbrowse_page_offset']);
            $message = 'No more lines to display.';
        }
    } else {
        unset($_SESSION['foxbrowse_page_lines'], $_SESSION['foxbrowse_page_offset']);
        $normalized = strtolower($command);

        if (in_array($normalized, ['help.me!', 'hlp.me!', 'helpme.now!', 'listcommands.now!'], true)) {
            $commandHelpEntries = [
                ['browsetable', 'Browse a table or page'],
                ['use', 'Select an ebook database (passphrase)'],
                ['usedatabase', 'Select an ebook database (passphrase)'],
                ['createphonebook.now!', 'Creates a new blank phonebook. All records will be erased.'],
                ['usephonebook.now!', 'Open the phonebook menu'],
                ['phonebook.use!', 'Alias for usephonebook.now!'],
                ['resetmarks.now!', 'Reset every phonebook mark to 5 for a new course'],
                ['changemarks.now!', 'Look up a phonebook record by email'],
                ['marks.do!', 'Alias for changemarks.now!'],
                ['replacemark.now!', 'Replace a phonebook mark for a student email'],
                ['changemark.now!', 'Alias for replacemark.now!'],
                ['browserecordsinphonebook.now!', 'Browse phonebook records by one field'],
                ['addnewrecordtophonebook.now!', 'Create a new phonebook contact'],
                ['append.now!', 'Create a new phonebook record'],
                ['replaceline', 'Replace a line in the active record'],
                ['deleteline', 'Delete a line in the active record'],
                ['replaceline1.now! (or replaceline1.php)', 'Replace LINE1'],
                ['find.now!', 'Browse phonebook records by one field'],
                ['findrecord.now!', 'Run find.now!'],
                ['help.me! / hlp.me! / helpme.now! / listcommands.now!', 'Show this command list'],
                ['cropnow / crop.now / crop2 / crop2p', 'Open crop2plus.php (interactive crop, Up/Down + Escape)'],
                ['q / quit', 'Close the session'],
            ];
            usort(
                $commandHelpEntries,
                static fn(array $left, array $right): int => strcasecmp($left[0], $right[0])
            );
            $displayLines = ['AVAILABLE COMMANDS'];
            foreach ($commandHelpEntries as [$commandName, $description]) {
                $displayLines[] = $commandName . ' - ' . $description;
            }
            $message = '';
        } elseif ($normalized === 'q' || $normalized === 'quit') {
            $closed = true;
            $message = 'Session closed.';
            $activeTable = '';
            $activeRecord = '';
            $activeId = '';
            $activePageNumber = '';
            unset(
                $_SESSION['foxbrowse_active_table'],
                $_SESSION['foxbrowse_active_record'],
                $_SESSION['foxbrowse_active_id'],
                $_SESSION['foxbrowse_active_pagenn']
            );
        } elseif (in_array($normalized, ['use', 'usedatabase'], true)) {
            try {
                phonebookPassphraseWords(5, 10);
                $_SESSION['foxbrowse_database_passphrase_pending'] = true;
                $_SESSION['foxbrowse_database_passphrase_attempts'] = 0;
                unset($_SESSION['foxbrowse_database_passphrase_ok']);
                $databasePassphraseTriesLeft = 3;
                $showDatabasePassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today (Example: Arona5Madrid?):';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open database selection: '
                    . $error->getMessage();
            }
        } elseif ($normalized === 'createphonebook.now!') {
            $phonebookMode = true;
            try {
                phonebookPassphraseWords();
                $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = 0;
                $_SESSION['foxbrowse_phonebook_passphrase_purpose'] = 'createphonebook.now!';
                unset($_SESSION['foxbrowse_phonebook_passphrase_ok']);
                $phonebookPassphraseTriesLeft = 3;
                $showPhonebookPassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today:';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open phonebook: ' . $error->getMessage();
            }
        } elseif (in_array($normalized, ['usephonebook.now!', 'phonebook.use!'], true)) {
            $phonebookMode = true;
            try {
                openPhonebookDatabase();
                phonebookPassphraseWords();
                $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = 0;
                unset($_SESSION['foxbrowse_phonebook_passphrase_ok']);
                $phonebookPassphraseTriesLeft = 3;
                $showPhonebookPassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today:';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open phonebook: ' . $error->getMessage();
            }
        } elseif ($normalized === 'resetmarks.now!') {
            $phonebookMode = true;
            try {
                openPhonebookDatabase();
                phonebookPassphraseWords();
                $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = 0;
                $_SESSION['foxbrowse_phonebook_passphrase_purpose'] = 'resetmarks.now!';
                unset($_SESSION['foxbrowse_phonebook_passphrase_ok']);
                $phonebookPassphraseTriesLeft = 3;
                $showPhonebookPassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today:';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open phonebook: ' . $error->getMessage();
            }
        } elseif (in_array($normalized, ['changemarks.now!', 'marks.do!'], true)) {
            $phonebookMode = true;
            try {
                phonebookPassphraseWords();
                $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = 0;
                $_SESSION['foxbrowse_phonebook_passphrase_purpose'] = 'marks.do!';
                unset($_SESSION['foxbrowse_phonebook_passphrase_ok']);
                $phonebookPassphraseTriesLeft = 3;
                $showPhonebookPassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today:';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open phonebook: ' . $error->getMessage();
            }
        } elseif (in_array($normalized, ['replacemark.now!', 'changemark.now!'], true)) {
            $phonebookMode = true;
            try {
                phonebookPassphraseWords();
                $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = 0;
                $_SESSION['foxbrowse_phonebook_passphrase_purpose'] = 'replacemark.now!';
                unset($_SESSION['foxbrowse_phonebook_passphrase_ok']);
                $phonebookPassphraseTriesLeft = 3;
                $showPhonebookPassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today:';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open phonebook: ' . $error->getMessage();
            }
        } elseif (in_array(
            $normalized,
            ['browserecordsinphonebook.now!', 'find.now!', 'findrecord.now!'],
            true
        )) {
            $phonebookMode = true;
            try {
                $phonebookDatabase = openPhonebookDatabase();
                $phonebookTable = phonebookFirstTableFields($phonebookDatabase);
                $phonebookBrowseTable = $phonebookTable['table'];
                $phonebookBrowseFields = $phonebookTable['fields'];
                $showPhonebookFieldsDialog = true;
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not browse phonebook fields: ' . $error->getMessage();
            }
        } elseif (in_array($normalized, ['addnewrecordtophonebook.now!', 'append.now!'], true)) {
            $phonebookMode = true;
            try {
                phonebookPassphraseWords();
                $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = 0;
                $_SESSION['foxbrowse_phonebook_passphrase_purpose'] = 'append.now!';
                unset($_SESSION['foxbrowse_phonebook_passphrase_ok']);
                $phonebookPassphraseTriesLeft = 3;
                $showPhonebookPassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today:';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not open phonebook: ' . $error->getMessage();
            }
        } elseif ($normalized === 'replaceline') {
            if (in_array($activeTable, $tableNames, true) && $activeId !== '') {
                if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                    http_response_code(500);
                    $message = 'PDO SQLite is not available.';
                } else {
                    try {
                        $database = new PDO('sqlite:' . $databasePath, null, null, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        ]);
                        $statement = $database->prepare(
                            'SELECT * FROM "' . $activeTable . '" WHERE "ID" = :id'
                        );
                        $statement->execute(['id' => $activeId]);
                        $row = $statement->fetch();

                        if ($row === false) {
                            $message = 'The active record was not found.';
                        } else {
                            $replaceLines = formatRecordLines($row);
                            $_SESSION['foxbrowse_replace_lines'] = $replaceLines;
                            $activePageNumber = (string) $row['PAGENN'];
                            $_SESSION['foxbrowse_active_pagenn'] = $activePageNumber;
                            $showReplaceDialog = true;
                        }
                    } catch (PDOException $error) {
                        http_response_code(500);
                        $message = 'Could not load the active record: ' . $error->getMessage();
                    }
                }
            } else {
                $message = 'Browse the active table before replacing a line.';
            }
        } elseif ($normalized === 'deleteline') {
            if (in_array($activeTable, $tableNames, true) && $activeId !== '') {
                $showDeleteDialog = true;
            } else {
                $message = 'Browse the active table before deleting a line.';
            }
        } elseif ($normalized === 'browsetable') {
            $showBrowseDialog = true;
        } elseif ($normalized === 'replaceline1.now!' || $normalized === 'replaceline1.php'
            || $normalized === 'replaceline1.now!') {
            if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                http_response_code(500);
                $message = 'PDO SQLite is not available.';
            } else {
                try {
                    $activeTable = 'TBL1_PAGINA1';
                    $activeRecord = 'RECORD 1';
                    $activeId = '1';
                    $_SESSION['foxbrowse_active_table'] = $activeTable;
                    $_SESSION['foxbrowse_active_record'] = $activeRecord;
                    $_SESSION['foxbrowse_active_id'] = $activeId;
                    $database = new PDO('sqlite:' . $databasePath, null, null, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    ]);
                    $database->beginTransaction();
                    $update = $database->prepare(
                        'UPDATE "TBL1_PAGINA1" SET "LINE1" = :text WHERE "ID" = :id'
                    );
                    $update->execute([
                        'text' => 'Welcome, commands!',
                        'id' => 1,
                    ]);

                    if ($update->rowCount() !== 1) {
                        $database->rollBack();
                        $message = 'Record 1 was not found or LINE1 was unchanged.';
                    } else {
                        $database->commit();

                        $verify = $database->prepare(
                            'SELECT "LINE1", "PAGENN" FROM "TBL1_PAGINA1" WHERE "ID" = :id'
                        );
                        $verify->execute(['id' => 1]);
                        $verifiedRow = $verify->fetch();
                        $savedValue = $verifiedRow['LINE1'] ?? null;
                        $activePageNumber = (string) ($verifiedRow['PAGENN'] ?? '');
                        $_SESSION['foxbrowse_active_pagenn'] = $activePageNumber;

                        if ($savedValue === 'Welcome, commands!') {
                            $message = 'LINE1 replaced with "Welcome, commands!"';
                            $displayLines[] = 'LINE1=' . (string) $savedValue;
                        } else {
                            http_response_code(500);
                            $message = 'The update could not be verified.';
                        }
                    }
                } catch (PDOException $error) {
                    if (isset($database) && $database->inTransaction()) {
                        $database->rollBack();
                    }
                    http_response_code(500);
                    $message = 'Could not replace LINE1: ' . $error->getMessage();
                }
            }
        } elseif (in_array($normalized, ['cropnow', 'crop.now', 'crop2', 'crop2p'], true)) {
            header('Location: crop2plus.php');
            exit;
        } elseif ($normalized === 'switchoff' || $normalized === 'turnoff') {
            header('Location: turnoff.php');
            exit;
        } elseif ($normalized === 'showmecodes.now!') {
            $phonebookMode = true;
            try {
                phonebookPassphraseWords();
                $_SESSION['foxbrowse_phonebook_passphrase_pending'] = true;
                $_SESSION['foxbrowse_phonebook_passphrase_attempts'] = 0;
                $_SESSION['foxbrowse_phonebook_passphrase_purpose'] = 'showmecodes.now!';
                unset($_SESSION['foxbrowse_phonebook_passphrase_ok']);
                $phonebookPassphraseTriesLeft = 3;
                $showPhonebookPassphraseDialog = true;
                $displayLines = [];
                $message = 'Enter passphrase of today:';
            } catch (PDOException | RuntimeException $error) {
                http_response_code(500);
                $message = 'Could not show codes: ' . $error->getMessage();
            }
        } elseif ($command === '') {
            $message = 'Enter a command.';
        } else {
            $message = 'Unknown command: ' . fit80($command);
        }
    }
}

$screenLines = array_fill(0, 25, '');
if ($closed) {
    $screenLines[11] = 'Session closed.';
    $screenLines[12] = 'Reload the page to start again.';
} else {
    $contentStart = 0;
    $visibleLines = array_slice($displayLines, 0, 25);
    foreach ($visibleLines as $index => $line) {
        $screenLines[$contentStart + $index] = fit80($line);
    }
    if ($message !== 'Press SPACE to continue viewing lines.'
        && count($visibleLines) < 25) {
        $screenLines[count($visibleLines)] = fit80($message);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fox Browse</title>
    <style>
        :root {
            color-scheme: dark;
        }
        * {
            box-sizing: border-box;
        }
        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            background: #0b0b0b;
            color: #f4f4f4;
            font-family: "Courier New", Courier, monospace;
        }
        .retro-screen {
            width: 88ch;
            border: 2px solid #d7d7d7;
            border-radius: 4px;
            padding: 0 2ch 1px;
            background: #050505;
            box-shadow:
                inset 0 0 0 2px #222,
                0 0 24px rgba(255, 255, 255, 0.12);
        }
        .screen-line {
            width: 82ch;
            height: 1.2em;
            margin: 0;
            overflow: hidden;
            white-space: pre;
            line-height: 1.2;
            font-family: "Courier New", Courier, monospace;
        }
        .command-help-command {
            color: #00ffff;
        }
        .command-help-command-exclamation {
            color: #00ff00;
        }
        .screen {
            padding: 1px 0;
        }
        .command-row {
            display: flex;
            width: 82ch;
            height: 1.2em;
            align-items: center;
        }
        .commands-status button {
            padding: 0;
            border: 0;
            background: transparent;
            color: inherit;
            font: inherit;
            cursor: pointer;
        }
        .commands-status-label {
            color: #ffff00;
        }
        .commands-status button:hover,
        .commands-status button:focus-visible,
        .commands-status button.is-active {
            background: #00ffff;
            color: #050505;
            outline: 1px solid #00ffff;
        }
        .commands-status button:disabled {
            color: #777;
            cursor: not-allowed;
        }
        .prompt {
            flex: 0 0 auto;
        }
        .command-row input {
            width: 78ch;
            height: 1.2em;
            margin: 0;
            padding: 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: #7cff7c;
            font: inherit;
            caret-color: #7cff7c;
            caret-shape: block;
        }
        .command-row input:disabled {
            color: #777;
        }
        .warning-window {
            position: fixed;
            top: 16px;
            right: 16px;
            max-width: min(360px, calc(100vw - 32px));
            padding: 12px 16px;
            border: 2px solid #ffd54a;
            background: #211b05;
            color: #ffe486;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.6);
            font-weight: bold;
        }
        .browser-status {
            position: fixed;
            bottom: 12px;
            z-index: 10;
            color: #00ffff;
            font-family: "Courier New", Courier, monospace;
            font-size: 14px;
            font-weight: bold;
            white-space: nowrap;
        }
        .dialog-backdrop {
            position: fixed;
            inset: 0;
            z-index: 20;
            display: grid;
            place-items: center;
            padding: 16px;
            background: rgba(0, 0, 0, 0.75);
        }
        .dialog-backdrop[hidden] {
            display: none;
        }
        .phonebook-passphrase-backdrop {
            z-index: 40;
        }
        .phonebook-passphrase-window {
            width: min(460px, 100%);
            text-align: center;
        }
        .phonebook-passphrase-window label {
            display: block;
            margin: 0 0 16px;
            color: #00ffff;
            font-size: 18px;
            font-weight: bold;
        }
        .phonebook-passphrase-window input {
            width: min(280px, 100%);
            padding: 10px;
            border: 2px solid #00ffff;
            background: #000;
            color: #7cff7c;
            font: inherit;
            font-size: 20px;
            text-align: center;
        }
        .phonebook-passphrase-window .dialog-actions {
            justify-content: center;
        }
        .replace-dialog,
        .delete-dialog,
        .phonebook-dialog,
        .use-dialog,
        .browse-dialog {
            position: fixed;
            top: 50%;
            left: 50%;
            width: min(440px, 100%);
            max-height: calc(100vh - 32px);
            overflow-y: auto;
            padding: 20px;
            border: 2px solid #00ffff;
            background: #050505;
            color: #f4f4f4;
            box-shadow: 0 0 24px rgba(0, 255, 255, 0.25);
            transform: translate(-50%, -50%);
        }
        .replace-dialog {
            width: min(calc(440px + 10cm), calc(100vw - 32px));
        }
        .phonebook-window {
            position: fixed;
            top: 50%;
            left: 50%;
            width: min(560px, 100%);
            max-height: calc(100vh - 32px);
            overflow-y: auto;
            padding: 20px;
            border: 2px solid #00ffff;
            background: #050505;
            color: #f4f4f4;
            box-shadow: 0 0 24px rgba(0, 255, 255, 0.25);
            transform: translate(-50%, -50%);
        }
        .changemarks-window {
            width: min(calc(1600px - 1cm), calc(100vw - 32px - 1cm));
        }
        .phonebook-list-dialog {
            width: min(1100px, 100%);
        }
        .marks-pdf-title-window {
            width: min(460px, 100%);
        }
        .changemarks-email-list-window {
            width: min(480px, calc(100vw - 32px));
        }
        .phonebook-list-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }
        .phonebook-list-header h1 {
            margin-bottom: 20px;
        }
        .phonebook-list-header-actions {
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }
        .phonebook-list-header form {
            display: flex;
            gap: 8px;
            margin: 0 0 20px;
        }
        .phonebook-list-header button {
            padding: 8px 12px;
            font: inherit;
            cursor: pointer;
        }
        .phonebook-target-verified {
            color: #ffff00;
        }
        .phonebook-replacement-success {
            position: fixed;
            z-index: 30;
            top: 50%;
            left: 50%;
            max-width: calc(100vw - 32px);
            padding: 18px 24px;
            transform: translate(-50%, -50%);
            border: 2px solid #00ffff;
            background: #050505;
            color: #7cff7c;
            font-weight: bold;
            text-align: center;
        }
        .replace-dialog h1,
        .delete-dialog h1,
        .phonebook-dialog h1,
        .use-dialog h1,
        .browse-dialog h1 {
            margin: 0 0 20px;
            color: #00ffff;
            font-size: 18px;
            cursor: move;
            touch-action: none;
            user-select: none;
        }
        .phonebook-window h1 {
            margin: 0 0 20px;
            color: #00ffff;
            font-size: 18px;
            cursor: move;
            touch-action: none;
            user-select: none;
        }
        .replace-preview-label {
            margin: 0 0 6px;
        }
        .replace-preview {
            max-height: 38vh;
            overflow: auto;
            padding: 8px;
            border: 1px solid #555;
            background: #111;
            color: #7cff7c;
            font-size: 13px;
            line-height: 1.25;
            white-space: pre;
        }
        .replace-preview div {
            min-height: 1.25em;
        }
        .replace-dialog label,
        .replace-dialog input,
        .delete-dialog label,
        .delete-dialog input,
        .phonebook-dialog label,
        .phonebook-dialog input,
        .use-dialog label,
        .use-dialog input,
        .browse-dialog label,
        .browse-dialog input {
            display: block;
            width: 100%;
        }
        .replace-dialog label,
        .delete-dialog label,
        .phonebook-dialog label,
        .use-dialog label,
        .browse-dialog label {
            margin: 12px 0 6px;
        }
        .replace-dialog input,
        .delete-dialog input,
        .phonebook-dialog input,
        .use-dialog input,
        .browse-dialog input {
            padding: 8px;
            border: 1px solid #777;
            background: #111;
            color: #f4f4f4;
            font: inherit;
        }
        .phonebook-window label,
        .phonebook-window input,
        .phonebook-window textarea {
            display: block;
            width: 100%;
        }
        .phonebook-window label {
            margin: 12px 0 6px;
        }
        .phonebook-window input,
        .phonebook-window textarea {
            padding: 8px;
            border: 1px solid #777;
            background: #111;
            color: #f4f4f4;
            font: inherit;
        }
        .phonebook-window input[type="radio"] {
            display: inline-block;
            width: auto;
            margin: 0;
            padding: 0;
        }
        .phonebook-window textarea {
            min-height: 100px;
            resize: vertical;
        }
        .phonebook-options {
            display: grid;
            gap: 8px;
        }
        .phonebook-field-list {
            display: grid;
            gap: 6px;
            max-height: 55vh;
            overflow-y: auto;
            margin: 12px 0;
            padding: 0;
            list-style: none;
        }
        .phonebook-single-field-list {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            max-height: none;
            overflow: visible;
        }
        .phonebook-window .phonebook-field-choice {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            padding: 8px;
            border: 1px solid transparent;
            cursor: pointer;
        }
        .phonebook-window .phonebook-field-choice:hover,
        .phonebook-window .phonebook-field-choice:focus-within {
            border-color: #00ffff;
            background: #00ffff;
            color: #050505;
        }
        .phonebook-window .phonebook-field-choice input {
            display: inline-block;
            width: auto;
            margin: 0;
            cursor: pointer;
        }
        .phonebook-field-letter {
            min-width: 2ch;
            color: #00ffff;
            font-weight: bold;
        }
        .phonebook-field-choice:hover .phonebook-field-letter,
        .phonebook-field-choice:focus-within .phonebook-field-letter {
            color: #050505;
        }
        .phonebook-option-button {
            padding: 10px 12px;
            border: 1px solid #555;
            background: #111;
            color: #7cff7c;
            font: inherit;
            text-align: left;
            cursor: pointer;
        }
        .phonebook-option-button:hover,
        .phonebook-option-button:focus-visible {
            border-color: #00ffff;
            background: #00ffff;
            color: #050505;
        }
        .phonebook-single-field-list .phonebook-option-button {
            width: 100%;
            padding: 6px;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .phonebook-list-scroll {
            max-height: 60vh;
            overflow: auto;
        }
        .phonebook-list-scroll table {
            border-collapse: collapse;
            white-space: pre-wrap;
        }
        .phonebook-list-scroll th,
        .phonebook-list-scroll td {
            padding: 6px;
            border: 1px solid #555;
            text-align: left;
            vertical-align: top;
        }
        .phonebook-result {
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid #555;
        }
        .phonebook-mark-record {
            display: grid;
            grid-template-columns: max-content minmax(0, 1fr);
            gap: 8px 12px;
            margin: 16px 0;
            padding-left: 2cm;
        }
        .phonebook-mark-record dt {
            color: #00ffff;
            font-weight: bold;
        }
        .phonebook-mark-record dd {
            margin: 0;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }
        .changemarks-updated-notice {
            color: #ffff00;
            font-weight: bold;
            text-align: center;
        }
        .changemarks-mark-warning {
            color: #ffff00;
            font-weight: bold;
            text-align: center;
        }
        .changemarks-average-stale {
            color: #ffff00;
        }
        .changemarks-average-recalculated {
            color: #ffffff;
            animation: changemarks-average-blink 3.6s linear 1 forwards;
        }
        @keyframes changemarks-average-blink {
            0%, 16.67%, 33.33%, 50%, 66.67%, 83.33%, 100% {
                color: #ffffff;
            }
            8.33%, 25%, 41.67%, 58.33%, 75%, 91.67% {
                color: #ffff00;
            }
        }
        .changemarks-average-value {
            font-family: "Courier New", monospace;
        }
        .changemarks-average-typewriter {
            animation: changemarks-average-typewriter 1s steps(1, end) forwards;
            clip-path: inset(0 100% 0 0);
            display: inline-block;
            white-space: nowrap;
        }
        @keyframes changemarks-average-typewriter {
            to {
                clip-path: inset(0 0 0 0);
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .changemarks-average-recalculated,
            .changemarks-average-typewriter {
                animation: none;
            }
        }
        .changemarks-mark-list {
            display: flex;
            flex-wrap: nowrap;
            gap: 6px;
            margin: 8px 0 16px;
            position: relative;
            top: -2cm;
        }
        .changemarks-mark-form {
            flex: 1 1 0;
            min-width: 0;
            max-width: 100%;
            margin: 0;
        }
        .phonebook-window .changemarks-mark-form button {
            padding: 6px 10px;
            border: 1px solid #555;
            background: #111;
            color: #7cff7c;
            font: inherit;
            cursor: pointer;
            width: 100%;
            min-width: 0;
            max-width: 100%;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .phonebook-window .changemarks-mark-form button:hover,
        .phonebook-window .changemarks-mark-form button:focus {
            border-color: #0000ff;
            background: #0000ff;
            color: #ffffff;
        }
        .changemarks-mark-editor {
            margin: 12px 0;
        }
        .phonebook-result button {
            padding: 6px 10px;
            border: 1px solid #555;
            background: #111;
            color: #7cff7c;
            font: inherit;
            cursor: pointer;
        }
        .changemarks-email-choice {
            display: flex;
            align-items: center;
            gap: 8px;
            font-family: "Courier New", Courier, monospace;
            text-align: left;
        }
        .changemarks-email-choice-number {
            white-space: nowrap;
        }
        .phonebook-result button:hover,
        .phonebook-result button:focus-visible {
            border-color: #00ffff;
            color: #00ffff;
        }
        .dialog-actions {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 18px;
        }
        .dialog-actions button {
            padding: 8px 12px;
            font: inherit;
            cursor: pointer;
        }
        .database-options {
            display: grid;
            gap: 6px;
            max-height: 35vh;
            overflow-y: auto;
            margin: 12px 0;
        }
        .database-option {
            padding: 8px;
            border: 1px solid #555;
            background: #111;
            color: #7cff7c;
            font: inherit;
            text-align: left;
            cursor: pointer;
        }
        .database-option:hover,
        .database-option:focus {
            border-color: #00ffff;
            color: #00ffff;
        }
        .database-status {
            left: 16px;
        }
        .commands-status {
            right: 16px;
        }
        .browser-title {
            position: fixed;
            top: 12px;
            left: 16px;
            z-index: 10;
            color: #00ffff;
            font-family: "Courier New", Courier, monospace;
            font-size: 18px;
            font-weight: bold;
        }
        .pdf-button-form {
            position: fixed;
            top: 8px;
            right: 16px;
            z-index: 20;
            margin: 0;
        }
        .pdf-button {
            padding: 6px 12px;
            border: 1px solid #00ffff;
            background: #050505;
            color: #00ffff;
            font: inherit;
            cursor: pointer;
        }
        .pdf-button:hover,
        .pdf-button:focus-visible {
            background: #00ffff;
            color: #050505;
        }
        .table-status {
            position: fixed;
            top: 12px;
            left: calc(50% - 2ch);
            transform: translateX(-50%);
            z-index: 10;
            color: #00ffff;
            font-family: "Courier New", Courier, monospace;
            font-size: 14px;
            font-weight: bold;
            white-space: nowrap;
        }
        @media (max-width: 900px) {
            .retro-screen {
                transform: scale(0.8);
            }
        }
    </style>
</head>
<body>
    <?php if ($hasMoreLines): ?>
        <aside class="warning-window" role="status">
            Press SPACE to continue viewing lines.
        </aside>
    <?php endif; ?>
    <div class="browser-title">FOX BROWSE</div>
    <?php if ($showPdfButton): ?>
        <form class="pdf-button-form" method="post">
            <input type="hidden" name="action" value="export_record_pdf">
            <input type="hidden" name="csrf_token"
                value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
            <button class="pdf-button" type="submit">PDF</button>
        </form>
    <?php endif; ?>
    <?php if ($phonebookMode): ?>
        <div class="table-status">
            PHONEBOOK1 TABLE 1
            <?= $phonebookActiveId !== ''
                ? '&nbsp; ID=' . escapeHtml($phonebookActiveId)
                : '&nbsp; NO CONTACT SELECTED' ?>
        </div>
    <?php elseif ($activeTable !== ''): ?>
        <div class="table-status">
            <?= escapeHtml($activeTable) ?>
            <?= escapeHtml($activeRecord) ?>
            &nbsp; ID=<?= escapeHtml($activeId) ?>
            &nbsp; PAGENN=<?= escapeHtml($activePageNumber) ?>
        </div>
    <?php endif; ?>
    <main class="retro-screen" aria-label="Retro database screen">
        <div class="screen" id="screen">
            <?php for ($line = 0; $line < 25; $line++): ?>
                <div class="screen-line"><?php if ($line > 0
                    && isset($commandHelpEntries[$line - 1])): ?><span class="<?= str_contains($commandHelpEntries[$line - 1][0], '!') ? 'command-help-command-exclamation' : 'command-help-command' ?>"><?= escapeHtml(
                        $commandHelpEntries[$line - 1][0]
                    ) ?></span><span> - <?= escapeHtml($commandHelpEntries[$line - 1][1]) ?></span><?php else: ?><?= escapeHtml(
                        $screenLines[$line]
                    ) ?><?php endif; ?></div>
            <?php endfor; ?>
            <form class="command-row" method="post" autocomplete="off">
                <span class="prompt">&gt;</span>
                <input
                    type="text"
                    name="command"
                    maxlength="80"
                    aria-label="Command"
                    <?= $waitingForSpace ? 'readonly aria-readonly="true"' : '' ?>
                    <?= $closed ? 'disabled'
                        : (!$showReplaceDialog && !$showDeleteDialog && !$showPhonebookDialog
                            && !$showPhonebookOptionsDialog && !$showPhonebookLocateDialog
                            && !$showPhonebookEditEmailDialog
                            && !$showPhonebookEditDialog && !$showPhonebookDeleteDialog
                            && !$showPhonebookListDialog && !$showPhonebookFieldsDialog
                            && !$showPhonebookFieldSearchDialog
                            && !$showPhonebookComplexFieldsDialog
                            && !$showPhonebookComplexSearchDialog
                            && !$showUseDialog && !$showBrowseDialog
                            && !$showChangeMarksLookupDialog
                            && !$showReplaceMarkDialog
                            && !$showPhonebookPassphraseDialog
                            ? 'autofocus' : '') ?>
                >
                <input type="hidden" name="action" value="command">
                <input type="hidden" name="csrf_token"
                    value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
            </form>
        </div>
    </main>
    <?php if ($showReplaceDialog): ?>
        <div class="dialog-backdrop">
            <section class="replace-dialog" role="dialog" aria-modal="true"
                aria-labelledby="replace-dialog-title">
                <h1 id="replace-dialog-title">Replace a line</h1>
                <p class="replace-preview-label">
                    Current lines in <?= escapeHtml($activeTable) ?>:
                </p>
                <div class="replace-preview" aria-label="All 25 lines of the active record">
                    <?php foreach (array_slice($replaceLines, 0, 25) as $previewLine): ?>
                        <div><?= escapeHtml((string) $previewLine) ?></div>
                    <?php endforeach; ?>
                </div>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="replace_line">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="line-number">Line number to be changed?</label>
                    <input id="line-number" name="line_number" type="number"
                        min="1" max="25" required autofocus
                        value="<?= isset($lineNumber) && is_string($lineNumber)
                            ? escapeHtml($lineNumber) : '' ?>">
                    <label for="new-text">New Text?</label>
                    <input id="new-text" name="new_text" type="text" required
                        value="<?= isset($newText) && is_string($newText)
                            ? escapeHtml($newText) : '' ?>">
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Replace line</button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showDeleteDialog): ?>
        <div class="dialog-backdrop">
            <section class="delete-dialog" role="dialog" aria-modal="true"
                aria-labelledby="delete-dialog-title">
                <h1 id="delete-dialog-title">Delete a line</h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="delete_line">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="delete-line-number">Line number to be deleted?</label>
                    <input id="delete-line-number" name="line_number" type="number"
                        min="1" max="25" required autofocus
                        value="<?= is_string($deleteLineNumber)
                            ? escapeHtml($deleteLineNumber) : '1' ?>">
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Delete line</button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-dialog" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-dialog-title">
                <h1 id="phonebook-dialog-title">Overwrite phonebook?</h1>
                <form method="post">
                    <input type="hidden" name="action" value="overwrite_phonebook">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <p><?= escapeHtml($message) ?></p>
                    <p>Overwriting removes all existing tables and records in phonebook.db.</p>
                    <div class="dialog-actions">
                        <button type="submit" name="overwrite_phonebook" value="yes">
                            Overwrite phonebook.db
                        </button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showResetMarksConfirmDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="reset-marks-confirm-title">
                <h1 id="reset-marks-confirm-title">Reset all marks for a new course?</h1>
                <p>
                    This will replace every recognized mark in every phonebook record
                    with 5 (for example: E1-5. E2-5. E3-5.). Other note text will be
                    kept. Missing E1-E10 marks will be added as 5, and every record's
                    average will be recalculated and saved. This change cannot be undone.
                </p>
                <form method="post">
                    <input type="hidden" name="action" value="reset_all_marks">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <div class="dialog-actions">
                        <button type="submit" name="decision" value="yes">
                            Yes, reset all marks
                        </button>
                        <button type="submit" name="decision" value="no" autofocus>
                            Cancel
                        </button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookOptionsDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window phonebook-options-dialog" role="dialog"
                aria-modal="true" aria-labelledby="phonebook-options-title">
                <h1 id="phonebook-options-title">Phonebook Options</h1>
                <p>
                    <?php if ($phonebookActiveId !== ''): ?>
                        Current contact ID: <?= escapeHtml($phonebookActiveId) ?>
                    <?php else: ?>
                        No contact selected. Edit contact information to create one.
                    <?php endif; ?>
                </p>
                <form method="post">
                    <input type="hidden" name="action" value="phonebook_option">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <div class="phonebook-options">
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="locate">Locate a contact</button>
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="create">Create a new contact</button>
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="edit">
                            Edit a contact information
                        </button>
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="delete">Delete a contact</button>
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="list">
                            List contacts. Change marks. Work out averages
                        </button>
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="browse_fields">
                            Browse records that match one criteria
                        </button>
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="browse_complex_fields">
                            Browse records that match complex criteria
                        </button>
                        <button class="phonebook-option-button" type="submit"
                            name="phonebook_option" value="reset_marks">
                            Reset all marks for new course
                        </button>
                    </div>
                </form>
                <div class="dialog-actions">
                    <button type="button" data-cancel-dialog>Close</button>
                </div>
                <?php if ($message !== 'Ready.'): ?>
                    <p role="status"><?= escapeHtml($message) ?></p>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookPassphraseDialog): ?>
        <div class="dialog-backdrop phonebook-passphrase-backdrop">
            <section class="phonebook-window phonebook-passphrase-window"
                role="dialog" aria-modal="true"
                aria-labelledby="phonebook-passphrase-label">
                <form method="post">
                    <input type="hidden" name="action" value="phonebook_passphrase">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label id="phonebook-passphrase-label" for="phonebook-passphrase">
                        Enter passphrase of today:
                    </label>
                    <input id="phonebook-passphrase" name="passphrase" type="text"
                        maxlength="32" autocomplete="off" autocapitalize="none"
                        spellcheck="false" autofocus required>
                    <p><?= escapeHtml((string) $phonebookPassphraseTriesLeft) ?>
                        <?= $phonebookPassphraseTriesLeft === 1 ? 'try' : 'tries' ?> left</p>
                    <?php if (str_starts_with($message, 'Incorrect passphrase.')): ?>
                        <p role="alert"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Continue</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showDatabasePassphraseDialog): ?>
        <div class="dialog-backdrop phonebook-passphrase-backdrop">
            <section class="phonebook-window phonebook-passphrase-window"
                role="dialog" aria-modal="true"
                aria-labelledby="database-passphrase-label">
                <form method="post">
                    <input type="hidden" name="action" value="database_passphrase">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label id="database-passphrase-label" for="database-passphrase">
                        Enter passphrase of today (Example: Arona5Madrid?):
                    </label>
                    <input id="database-passphrase" name="passphrase" type="text"
                        maxlength="32" autocomplete="off" autocapitalize="none"
                        spellcheck="false" autofocus required>
                    <p><?= escapeHtml((string) $databasePassphraseTriesLeft) ?>
                        <?= $databasePassphraseTriesLeft === 1 ? 'try' : 'tries' ?> left</p>
                    <?php if (str_starts_with($message, 'Incorrect passphrase.')): ?>
                        <p role="alert"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Continue</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookFieldsDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-fields-title">
                <h1 id="phonebook-fields-title">Browse fields</h1>
                <p>Fields in <?= escapeHtml($phonebookBrowseTable) ?>. Select a letter:</p>
                <form id="phonebook-single-field-form" method="post">
                    <input type="hidden" name="action" value="select_phonebook_field">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <ul class="phonebook-field-list phonebook-single-field-list">
                        <?php foreach ($phonebookBrowseFields as $index => $field): ?>
                            <li>
                                <button class="phonebook-option-button" type="submit"
                                    name="field_letter"
                                    data-field-letter
                                    value="<?= escapeHtml(phonebookFieldLetter((int) $index)) ?>">
                                    <?= escapeHtml(phonebookFieldLetter((int) $index)) ?>.
                                    <?= escapeHtml(phonebookFieldLabel((string) $field)) ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </form>
                <?php if ($message !== 'Ready.'): ?>
                    <p role="status"><?= escapeHtml($message) ?></p>
                <?php endif; ?>
                <div class="dialog-actions">
                    <button type="button" data-cancel-dialog>Close</button>
                </div>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookComplexFieldsDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-complex-fields-title">
                <h1 id="phonebook-complex-fields-title">
                    Browse records that match complex criteria
                </h1>
                <p>Fields in <?= escapeHtml($phonebookBrowseTable) ?>. Select two letters:</p>
                <form id="phonebook-complex-fields-form" method="post">
                    <input type="hidden" name="action" value="select_phonebook_complex_fields">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <ul class="phonebook-field-list">
                        <?php foreach ($phonebookBrowseFields as $index => $field): ?>
                            <?php $fieldLetter = phonebookFieldLetter((int) $index); ?>
                            <li>
                                <label class="phonebook-field-choice">
                                    <input type="checkbox" name="field_letters[]"
                                        value="<?= escapeHtml($fieldLetter) ?>"
                                        <?= is_array($phonebookComplexFieldLetters)
                                            && in_array($fieldLetter, $phonebookComplexFieldLetters, true)
                                            ? 'checked' : '' ?>>
                                    <span class="phonebook-field-letter">
                                        <?= escapeHtml($fieldLetter) ?>.
                                    </span>
                                    <span><?= escapeHtml(phonebookFieldLabel((string) $field)) ?></span>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Continue</button>
                        <button type="button" data-cancel-dialog>Close</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookComplexSearchDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window phonebook-list-dialog" role="dialog"
                aria-modal="true" aria-labelledby="phonebook-complex-search-title">
                <h1 id="phonebook-complex-search-title">Enter both search criteria</h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="search_phonebook_complex_fields">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <?php foreach ($phonebookComplexFieldLetters as $fieldLetter): ?>
                        <input type="hidden" name="field_letters[]"
                            value="<?= escapeHtml($fieldLetter) ?>">
                    <?php endforeach; ?>
                    <?php foreach ($phonebookComplexFieldNames as $index => $fieldName): ?>
                        <label for="phonebook-complex-search-<?= $index ?>">
                            Text to find in <?= escapeHtml(phonebookFieldLabel($fieldName)) ?>
                        </label>
                        <input id="phonebook-complex-search-<?= $index ?>"
                            name="<?= $index === 0 ? 'search_one' : 'search_two' ?>"
                            type="search" value="<?= escapeHtml($phonebookComplexSearches[$index]) ?>"
                            <?= $index === 0 ? 'autofocus' : '' ?>>
                    <?php endforeach; ?>
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Search</button>
                        <button type="button" data-cancel-dialog>Close</button>
                    </div>
                </form>
                <?php if ($phonebookComplexHasSearched): ?>
                    <?php if ($phonebookComplexResults === []): ?>
                        <p>No matching contacts found.</p>
                    <?php else: ?>
                        <div class="phonebook-list-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <?php foreach ($phonebookBrowseFields as $field): ?>
                                            <th><?= escapeHtml(phonebookFieldLabel((string) $field)) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($phonebookComplexResults as $contact): ?>
                                        <tr>
                                            <?php foreach ($phonebookBrowseFields as $field): ?>
                                                <td><?= escapeHtml(phonebookDisplayValue(
                                                    (string) $field,
                                                    $contact[$field] ?? null
                                                )) ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookFieldSearchDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window phonebook-list-dialog" role="dialog"
                aria-modal="true" aria-labelledby="phonebook-field-search-title">
                <h1 id="phonebook-field-search-title">Search
                    <?= escapeHtml(phonebookFieldLabel($phonebookBrowseFieldName)) ?>
                </h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <input type="hidden" name="field_number"
                        value="<?= escapeHtml($phonebookBrowseFieldNumber) ?>">
                    <label for="phonebook-field-search">
                        Enter text to find in
                        <?= escapeHtml(phonebookFieldLabel($phonebookBrowseFieldName)) ?>
                    </label>
                    <input id="phonebook-field-search" name="search" type="search"
                        value="<?= escapeHtml($phonebookBrowseSearch) ?>"
                        <?= !$phonebookBrowseHasSearched || $phonebookBrowseResults === []
                            ? 'autofocus' : '' ?>>
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <?php if ($phonebookBrowseHasSearched): ?>
                        <?php if ($phonebookBrowseResults === []): ?>
                            <p>No matching contacts found.</p>
                        <?php else: ?>
                            <p>Use Up/Down to select a contact; choose Edit (Alt+E) to edit it.</p>
                            <div class="phonebook-list-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Select</th>
                                            <?php foreach ($phonebookBrowseFields as $field): ?>
                                                <th><?= escapeHtml(phonebookFieldLabel((string) $field)) ?></th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($phonebookBrowseResults as $index => $contact): ?>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="contact_id"
                                                        value="<?= escapeHtml((string) ($contact['id'] ?? '')) ?>"
                                                        aria-label="Select contact ID <?= escapeHtml((string) ($contact['id'] ?? '')) ?>"
                                                        <?= $index === 0 ? 'checked autofocus' : '' ?>>
                                                </td>
                                                <?php foreach ($phonebookBrowseFields as $field): ?>
                                                    <td><?= escapeHtml(phonebookDisplayValue(
                                                        (string) $field,
                                                        $contact[$field] ?? null
                                                    )) ?></td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit" name="action" value="search_phonebook_field">Search</button>
                        <?php if ($phonebookBrowseHasSearched && $phonebookBrowseResults !== []): ?>
                            <button id="phonebook-field-edit-button" type="submit"
                                name="action" value="edit_phonebook_field_contact"
                                accesskey="e">Edit</button>
                        <?php endif; ?>
                        <button type="button" data-cancel-dialog>Close</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showChangeMarksLookupDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window changemarks-window" role="dialog" aria-modal="true"
                aria-labelledby="changemarks-lookup-title">
                <h1 id="changemarks-lookup-title">Find a phonebook record by email</h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="changemarks-email">Enter the email of the record</label>
                    <input id="changemarks-email" name="email" type="email"
                        maxlength="500" required
                        <?= !$showChangeMarksRecordListDialog
                            && $changeMarksSelectedMarkIndex === null
                            ? 'autofocus' : '' ?>
                        value="<?= escapeHtml($changeMarksEmail) ?>">
                    <div class="dialog-actions">
                        <button type="submit" name="action"
                            value="list_changemarks_records" formnovalidate>
                            Choose from all records (Enter)
                        </button>
                        <?php if ($changeMarksContact !== null): ?>
                            <button type="submit" name="action"
                                value="recalculate_changemarks_average" formnovalidate>
                                Recalculate average
                            </button>
                        <?php endif; ?>
                        <button type="submit" name="action" value="lookup_changemarks_record">
                            Search
                        </button>
                        <button type="button" data-cancel-dialog>Close</button>
                    </div>
                </form>
                <?php if ($message !== 'Ready.' && !$showChangeMarksRecordListDialog): ?>
                    <p role="alert"><?= escapeHtml($message) ?></p>
                <?php endif; ?>
                <?php if ($changeMarksContact !== null): ?>
                    <?php
                    $changeMarksStoredAverage = phonebookDisplayValue(
                        'average',
                        $changeMarksContact['average'] ?? null
                    );
                    $changeMarksAverageIsStale = $showChangeMarksMarkWarning
                        || isset(
                            $_SESSION['foxbrowse_changemarks_stale_average_ids']
                                [(string) ($changeMarksContact['id'] ?? '')]
                        );
                    ?>
                    <dl class="phonebook-mark-record">
                        <dt>Email 1</dt>
                        <dd><?= escapeHtml((string) ($changeMarksContact['email1'] ?? '')) ?></dd>
                        <dt>Name</dt>
                        <dd><?= escapeHtml((string) ($changeMarksContact['name'] ?? '')) ?></dd>
                        <dt>Surname</dt>
                        <dd><?= escapeHtml((string) ($changeMarksContact['surname'] ?? '')) ?></dd>
                        <dt>Notes</dt>
                        <dd><?= escapeHtml((string) ($changeMarksContact['notes'] ?? '')) ?></dd>
                        <dt>Average</dt>
                        <dd class="<?= $changeMarksAverageIsStale
                            ? 'changemarks-average-stale'
                            : ($showChangeMarksUpdatedNotice
                                ? 'changemarks-average-recalculated'
                                : '') ?>"><?= $showChangeMarksUpdatedNotice
                            ? '<span id="changemarks-average-value" '
                                . 'class="changemarks-average-value">'
                                . escapeHtml($changeMarksStoredAverage) . '</span>'
                            : escapeHtml($changeMarksStoredAverage) ?></dd>
                        <dt>Marks</dt>
                        <dd>
                            <?php $changeMarksMarks = phonebookMarksFromNotes(
                                (string) ($changeMarksContact['notes'] ?? '')
                            ); ?>
                            <?php if ($changeMarksMarks === []): ?>
                                No numeric marks found.
                            <?php else: ?>
                                <div class="changemarks-mark-list">
                                    <?php foreach ($changeMarksMarks as $markIndex => $mark): ?>
                                        <form method="post" class="changemarks-mark-form">
                                            <input type="hidden" name="action"
                                                value="select_changemarks_mark">
                                            <input type="hidden" name="csrf_token"
                                                value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                                            <input type="hidden" name="email"
                                                value="<?= escapeHtml($changeMarksEmail) ?>">
                                            <input type="hidden" name="mark_index"
                                                value="<?= escapeHtml((string) $markIndex) ?>">
                                            <button type="submit"
                                                aria-label="Change mark <?= escapeHtml($mark['label']) ?>">
                                                <?= escapeHtml($mark['label']) ?>
                                            </button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </dd>
                    </dl>
                    <?php if ($changeMarksSelectedMarkIndex !== null): ?>
                        <form method="post" class="changemarks-mark-editor" autocomplete="off">
                            <input type="hidden" name="action" value="save_changemarks_mark">
                            <input type="hidden" name="csrf_token"
                                value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                            <input type="hidden" name="email"
                                value="<?= escapeHtml($changeMarksEmail) ?>">
                            <input type="hidden" name="mark_index"
                                value="<?= escapeHtml((string) $changeMarksSelectedMarkIndex) ?>">
                            <input type="hidden" name="original_mark"
                                value="<?= escapeHtml($changeMarksSelectedMarkLabel) ?>">
                            <label for="changemarks-new-value">
                                New numeric value for <?= escapeHtml($changeMarksSelectedMarkLabel) ?>
                            </label>
                            <input id="changemarks-new-value" name="new_value" type="text"
                                inputmode="decimal" required autofocus
                                value="<?= escapeHtml($changeMarksNewValue) ?>">
                            <div class="dialog-actions">
                                <button type="submit">Save value</button>
                            </div>
                        </form>
                    <?php endif; ?>
                    <?php if ($showChangeMarksUpdatedNotice): ?>
                        <p id="changemarks-updated-notice"
                            class="changemarks-updated-notice" role="status">
                            Marks updated.
                        </p>
                    <?php endif; ?>
                    <?php if ($showChangeMarksMarkWarning): ?>
                        <p id="changemarks-mark-warning"
                            class="changemarks-mark-warning" role="status">
                            Average must be recalculated
                        </p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showReplaceMarkDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="replace-mark-title">
                <h1 id="replace-mark-title">Replace a mark<?= $replaceMarkEmail !== ''
                    ? ' for ' . escapeHtml($replaceMarkEmail) : '' ?></h1>
                <?php if ($replaceMarkFeedback !== ''): ?>
                    <p id="replace-mark-feedback" role="status" aria-live="polite">
                        <?= escapeHtml($replaceMarkFeedback) ?>
                    </p>
                <?php endif; ?>
                <?php if ($message !== 'Ready.'): ?>
                    <p role="<?= $replaceMarkCompleted ? 'status' : 'alert' ?>">
                        <?= escapeHtml($message) ?>
                    </p>
                <?php endif; ?>
                <?php if ($replaceMarkStage === 'email'): ?>
                    <form method="post" autocomplete="off">
                        <input type="hidden" name="action" value="check_replacemark_email">
                        <input type="hidden" name="csrf_token"
                            value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                        <label for="replace-mark-email">Student email</label>
                        <input id="replace-mark-email" name="email" type="email"
                            maxlength="500" required autofocus
                            value="<?= escapeHtml($replaceMarkEmail) ?>">
                        <div class="dialog-actions">
                            <button type="submit">Find record</button>
                            <button type="button" data-cancel-dialog>Cancel</button>
                        </div>
                    </form>
                <?php elseif ($replaceMarkStage === 'email_found'): ?>
                    <form id="replace-mark-next-stage" method="post"
                        autocomplete="off" hidden>
                        <input type="hidden" name="action" value="check_replacemark_mark">
                        <input type="hidden" name="csrf_token"
                            value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                        <input type="hidden" name="email"
                            value="<?= escapeHtml($replaceMarkEmail) ?>">
                        <label for="replace-mark-label">Mark to be changed (Ejemplo: E1)</label>
                        <input id="replace-mark-label" name="mark" type="text"
                            maxlength="4" required autofocus
                            value="<?= escapeHtml($replaceMarkLabel) ?>">
                        <label for="replace-mark-value">New mark</label>
                        <input id="replace-mark-value" name="new_mark" type="text"
                            inputmode="decimal" maxlength="40" required
                            value="<?= escapeHtml($replaceMarkNewValue) ?>">
                        <div class="dialog-actions">
                            <button type="submit">Find mark</button>
                            <button type="button" data-cancel-dialog>Cancel</button>
                        </div>
                    </form>
                <?php elseif ($replaceMarkStage === 'mark'): ?>
                    <form method="post" autocomplete="off">
                        <input type="hidden" name="action" value="check_replacemark_mark">
                        <input type="hidden" name="csrf_token"
                            value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                        <input type="hidden" name="email"
                            value="<?= escapeHtml($replaceMarkEmail) ?>">
                        <label for="replace-mark-label">Mark to be changed (Ejemplo: E1)</label>
                        <input id="replace-mark-label" name="mark" type="text"
                            maxlength="4" required autofocus
                            value="<?= escapeHtml($replaceMarkLabel) ?>">
                        <label for="replace-mark-value">New mark</label>
                        <input id="replace-mark-value" name="new_mark" type="text"
                            inputmode="decimal" maxlength="40" required
                            value="<?= escapeHtml($replaceMarkNewValue) ?>">
                        <div class="dialog-actions">
                            <button type="submit">Find mark</button>
                            <button type="button" data-cancel-dialog>Cancel</button>
                        </div>
                    </form>
                <?php elseif ($replaceMarkStage === 'mark_found'): ?>
                    <form id="replace-mark-confirmation-form" method="post"
                        autocomplete="off" hidden>
                        <input type="hidden" name="action" value="confirm_replacemark">
                        <input type="hidden" name="csrf_token"
                            value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                        <input type="hidden" name="mark"
                            value="<?= escapeHtml($replaceMarkLabel) ?>">
                        <input type="hidden" name="new_mark"
                            value="<?= escapeHtml($replaceMarkNewValue) ?>">
                        <input type="hidden" name="email"
                            value="<?= escapeHtml($replaceMarkEmail) ?>">
                        <input type="hidden" name="original_value"
                            value="<?= escapeHtml($replaceMarkOriginalValue) ?>">
                        <p>
                            REPLACE mark <?= escapeHtml($replaceMarkLabel) ?>
                            WITH <?= escapeHtml($replaceMarkNewValue) ?>
                            FOR <?= escapeHtml($replaceMarkEmail) ?>
                        </p>
                        <div class="dialog-actions">
                            <button type="submit">Confirm replacement</button>
                            <button type="button" data-cancel-dialog>Cancel</button>
                        </div>
                    </form>
                <?php elseif ($replaceMarkCompleted): ?>
                    <div class="dialog-actions">
                        <button type="button" data-cancel-dialog>Close</button>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showChangeMarksRecordListDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window phonebook-list-dialog changemarks-email-list-window"
                role="dialog"
                aria-modal="true" aria-labelledby="changemarks-record-list-title">
                <h1 id="changemarks-record-list-title">Choose an email from all records</h1>
                <p>Select an email address to open its phonebook record. Use Tab or Shift+Tab to move between options.</p>
                <?php if ($message !== 'Ready.'): ?>
                    <p role="alert"><?= escapeHtml($message) ?></p>
                <?php elseif ($changeMarksContacts === []): ?>
                    <p>No phonebook records found.</p>
                <?php else: ?>
                    <div class="phonebook-list-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Email</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $changeMarksEmailCount = 0; ?>
                                <?php foreach ($changeMarksContacts as $contact): ?>
                                    <?php foreach (['email1', 'email2'] as $emailField): ?>
                                        <?php
                                        $recordEmail = trim(
                                            (string) ($contact[$emailField] ?? '')
                                        );
                                        if (filter_var(
                                            $recordEmail,
                                            FILTER_VALIDATE_EMAIL
                                        ) === false) {
                                            continue;
                                        }
                                        $changeMarksEmailCount++;
                                        ?>
                                        <tr>
                                            <td>
                                                <form method="post">
                                                    <input type="hidden" name="action"
                                                        value="select_changemarks_email">
                                                    <input type="hidden" name="csrf_token"
                                                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                                                    <input type="hidden" name="email"
                                                        value="<?= escapeHtml($recordEmail) ?>">
                                                    <button class="changemarks-email-choice" type="submit"
                                                        <?= $changeMarksEmailCount === 1
                                                            ? 'autofocus' : '' ?>>
                                                        <span class="changemarks-email-choice-number"><span>
                                                            <?= escapeHtml((string) $changeMarksEmailCount) ?>
                                                        </span>.</span>
                                                        <span><?= escapeHtml($recordEmail) ?></span>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                                <?php if ($changeMarksEmailCount === 0): ?>
                                    <tr><td>No valid email addresses found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <div class="dialog-actions">
                    <button type="button" data-cancel-dialog>Close</button>
                </div>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookLocateDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-locate-title">
                <h1 id="phonebook-locate-title">Locate a contact</h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="locate_phonebook_contact">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="phonebook-search">Search name, email, phone, or other details</label>
                    <input id="phonebook-search" name="search" type="search"
                        value="<?= escapeHtml($phonebookSearch) ?>" autofocus>
                    <div class="dialog-actions">
                        <button type="submit">Search</button>
                        <button type="button" data-cancel-dialog>Close</button>
                    </div>
                </form>
                <?php if ($message !== 'Ready.'): ?>
                    <p role="status"><?= escapeHtml($message) ?></p>
                <?php endif; ?>
                <?php foreach ($phonebookResults as $result): ?>
                    <div class="phonebook-result">
                        <strong>
                            ID <?= escapeHtml((string) $result['id']) ?>:
                            <?= escapeHtml(trim((string) $result['name'] . ' ' . (string) $result['surname'])) ?>
                        </strong>
                        <p>
                            <?= escapeHtml((string) $result['email1']) ?>
                            <?= escapeHtml((string) $result['phone1']) ?>
                        </p>
                        <form method="post">
                            <input type="hidden" name="action" value="select_phonebook_contact">
                            <input type="hidden" name="csrf_token"
                                value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                            <input type="hidden" name="contact_id"
                                value="<?= escapeHtml((string) $result['id']) ?>">
                            <button type="submit">Select contact</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookEditEmailDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-edit-email-title">
                <h1 id="phonebook-edit-email-title">Find contact to edit</h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="find_phonebook_edit_email">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="phonebook-edit-email">Email 1 (optional)</label>
                    <input id="phonebook-edit-email" name="email1" type="email"
                        maxlength="500" autofocus
                        value="<?= escapeHtml($phonebookEditEmail) ?>">
                    <label for="phonebook-edit-phone">Phone number (optional)</label>
                    <input id="phonebook-edit-phone" name="phone" type="tel" maxlength="500"
                        value="<?= escapeHtml($phonebookEditPhone) ?>">
                    <p>Enter Email 1, a phone number, or both. If both are entered, either can match.</p>
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Find contact</button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookEditDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-edit-title">
                <h1 id="phonebook-edit-title">
                    <?= $phonebookEditingId === ''
                        ? 'Create a contact'
                        : 'Edit contact ' . escapeHtml($phonebookEditingId) ?>
                </h1>
                <?php if ($phonebookEditFromBrowse): ?>
                    <p>Press Enter to save. Use Tab or Shift+Tab to move between fields.</p>
                <?php endif; ?>
                <form class="phonebook-edit-form" method="post" autocomplete="off">
                    <input type="hidden" name="action" value="save_phonebook_contact">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <input type="hidden" name="contact_id"
                        value="<?= escapeHtml($phonebookEditingId) ?>">
                    <?php if ($phonebookEditFromBrowse): ?>
                        <input type="hidden" name="return_to_field_search" value="yes">
                        <input type="hidden" name="field_number"
                            value="<?= escapeHtml($phonebookBrowseFieldNumber) ?>">
                        <input type="hidden" name="search"
                            value="<?= escapeHtml($phonebookBrowseSearch) ?>">
                    <?php endif; ?>
                    <?php foreach (phonebookEditableFields() as $field => $label): ?>
                        <label for="phonebook-<?= escapeHtml($field) ?>">
                            <?= escapeHtml($label) ?>
                        </label>
                        <?php if ($field === 'notes'): ?>
                            <textarea id="phonebook-<?= escapeHtml($field) ?>"
                                name="<?= escapeHtml($field) ?>" maxlength="4000"><?= escapeHtml(
                                    (string) ($phonebookEditValues[$field] ?? '')
                                ) ?></textarea>
                        <?php else: ?>
                            <input id="phonebook-<?= escapeHtml($field) ?>"
                                name="<?= escapeHtml($field) ?>"
                                type="<?= $field === 'average' ? 'number' : 'text' ?>"
                                <?= $field === 'average'
                                    ? 'step="0.01" min="-99999999.99" max="99999999.99"'
                                    : 'maxlength="500"' ?>
                                <?= in_array($field, ['name', 'surname'], true) ? 'required' : '' ?>
                                value="<?= escapeHtml((string) ($phonebookEditValues[$field] ?? '')) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Save contact</button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookDeleteDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-delete-title">
                <h1 id="phonebook-delete-title">Delete contact?</h1>
                <?php if ($phonebookDeleteContact !== null): ?>
                    <p>
                        Delete
                        <?= escapeHtml(trim(
                            (string) $phonebookDeleteContact['name'] . ' '
                            . (string) $phonebookDeleteContact['surname']
                        )) ?>
                        (ID <?= escapeHtml((string) $phonebookDeleteContact['id']) ?>)?
                    </p>
                <?php endif; ?>
                <?php if ($message !== 'Ready.'): ?>
                    <p role="status"><?= escapeHtml($message) ?></p>
                <?php endif; ?>
                <form method="post">
                    <input type="hidden" name="action" value="delete_phonebook_contact">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <input type="hidden" name="contact_id"
                        value="<?= escapeHtml((string) ($phonebookDeleteContact['id'] ?? '')) ?>">
                    <div class="dialog-actions">
                        <button type="submit" name="confirm_delete" value="yes">
                            Delete contact
                        </button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookListDialog): ?>
        <?php
        $phonebookListFields = phonebookEditableFields();
        $phonebookEmail1Label = $phonebookListFields['email1'];
        unset($phonebookListFields['email1']);
        $phonebookListFields['email1'] = $phonebookEmail1Label;
        ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window phonebook-list-dialog" role="dialog"
                aria-modal="true" aria-labelledby="phonebook-list-title">
                <div class="phonebook-list-header">
                    <h1 id="phonebook-list-title">All contacts</h1>
                    <div class="phonebook-list-header-actions">
                        <form method="post">
                            <input type="hidden" name="csrf_token"
                                value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                            <input type="hidden" name="action" value="command">
                            <button type="submit" name="command" value="marks">
                                Change marks
                            </button>
                        </form>
                        <form method="post">
                            <input type="hidden" name="csrf_token"
                                value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                            <button type="submit" name="action"
                                value="calculate_phonebook_averages">Calculate Averages</button>
                        </form>
                        <form method="post">
                            <input type="hidden" name="csrf_token"
                                value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                            <button type="submit" name="action"
                                value="export_phonebook_marks_pdf">Export marks to PDF</button>
                        </form>
                    </div>
                </div>
                <?php if ($message !== 'Ready.'
                    && !$showPhonebookReplaceStringDialog
                    && !$showPhonebookReplaceConfirmDialog): ?>
                    <p role="status"><?= escapeHtml($message) ?></p>
                <?php endif; ?>
                <?php if ($phonebookContacts === []): ?>
                    <p>No contacts found.</p>
                <?php else: ?>
                    <div class="phonebook-list-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <?php foreach ($phonebookListFields as $label): ?>
                                        <th><?= escapeHtml($label) ?></th>
                                    <?php endforeach; ?>
                                    <th>Created</th>
                                    <th>Select</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($phonebookContacts as $contact): ?>
                                    <tr>
                                        <td><?= escapeHtml((string) $contact['id']) ?></td>
                                        <?php foreach ($phonebookListFields as $field => $label): ?>
                                            <td><?= escapeHtml(phonebookDisplayValue(
                                                (string) $field,
                                                $contact[$field] ?? null
                                            )) ?></td>
                                        <?php endforeach; ?>
                                        <td><?= escapeHtml((string) ($contact['created_at'] ?? '')) ?></td>
                                        <td>
                                            <form method="post">
                                                <input type="hidden" name="action"
                                                    value="select_phonebook_contact">
                                                <input type="hidden" name="csrf_token"
                                                    value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                                                <input type="hidden" name="contact_id"
                                                    value="<?= escapeHtml((string) $contact['id']) ?>">
                                                <button type="submit">Select</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <div class="dialog-actions">
                    <button type="button" data-cancel-dialog>Close</button>
                </div>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showMarksPdfTitleDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window marks-pdf-title-window" role="dialog"
                aria-modal="true" aria-labelledby="marks-pdf-title-heading">
                <h1 id="marks-pdf-title-heading">Title for the marks report</h1>
                <form method="post">
                    <input type="hidden" name="action" value="create_phonebook_marks_pdf">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="marks-pdf-report-title">Report title</label>
                    <input id="marks-pdf-report-title" name="report_title" type="text"
                        maxlength="200" required autofocus
                        value="<?= escapeHtml($marksPdfTitle) ?>">
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="alert"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Create PDF</button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookReplaceStringDialog): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-replace-string-title">
                <h1 id="phonebook-replace-string-title">Replace a Notes value</h1>
                <form id="phonebook-note-target-form" method="post" autocomplete="off">
                    <input type="hidden" name="action"
                        value="<?= $phonebookTargetValidated
                            ? 'replace_phonebook_note_string'
                            : 'check_phonebook_note_target' ?>"
                        data-target-action>
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="phonebook-old-value">
                        What value do you want to change? Example E1-5.
                    </label>
                    <input id="phonebook-old-value" name="old_value" type="text"
                        maxlength="500" required autofocus
                        value="<?= escapeHtml($phonebookReplaceOldValue) ?>">
                    <label for="phonebook-new-value">
                        Replace with? Example E1-10.
                    </label>
                    <input id="phonebook-new-value" name="new_value" type="text"
                        maxlength="500" required
                        value="<?= escapeHtml($phonebookReplaceNewValue) ?>">
                    <label for="phonebook-record-identifier">
                        For record number or email address?
                    </label>
                    <input id="phonebook-record-identifier" name="record_identifier"
                        type="text" maxlength="500" required
                        value="<?= escapeHtml($phonebookReplaceRecordNumber) ?>">
                    <p>Enter an existing record number or email address. The target is checked first.</p>
                    <?php if ($message !== 'Ready.'): ?>
                        <?php $targetVerifiedMessage =
                            $message === 'Record verified. Click Replace value to continue.'; ?>
                        <p role="<?= $targetVerifiedMessage ? 'status' : 'alert' ?>"
                            <?= $targetVerifiedMessage
                                ? 'class="phonebook-target-verified"' : '' ?>>
                            <?= escapeHtml($message) ?>
                        </p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit" data-target-submit>
                            <?= $phonebookTargetValidated
                                ? 'Replace value'
                                : 'Check email or record' ?>
                        </button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookReplaceConfirmDialog
        && is_array($phonebookPendingReplacement)): ?>
        <div class="dialog-backdrop">
            <section class="phonebook-window" role="dialog" aria-modal="true"
                aria-labelledby="phonebook-replace-confirm-title">
                <h1 id="phonebook-replace-confirm-title">Confirm mark change</h1>
                <p>
                    The mark
                    <strong><?= escapeHtml($phonebookPendingReplacement['old_value']) ?></strong>
                    will be replaced with
                    <strong><?= escapeHtml($phonebookPendingReplacement['new_value']) ?></strong>
                    for
                    <strong><?= escapeHtml($phonebookPendingReplacement['email']) ?></strong>.
                    Okay? (Yes/No).
                </p>
                <?php if ($message !== 'Ready.'): ?>
                    <p role="alert"><?= escapeHtml($message) ?></p>
                <?php endif; ?>
                <form method="post">
                    <input type="hidden" name="action"
                        value="confirm_phonebook_note_replacement">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <div class="dialog-actions">
                        <button type="submit" name="decision" value="yes"
                            accesskey="y" autofocus>Yes</button>
                        <button type="submit" name="decision" value="no"
                            accesskey="n">No</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showPhonebookReplaceSuccess): ?>
        <div id="phonebook-replacement-success" class="phonebook-replacement-success"
            role="status">
            Record of <?= escapeHtml($phonebookReplacementEmail) ?> updated!
        </div>
    <?php endif; ?>
    <?php if ($showBrowseDialog): ?>
        <div class="dialog-backdrop">
            <section class="browse-dialog" role="dialog" aria-modal="true"
                aria-labelledby="browse-dialog-title">
                <h1 id="browse-dialog-title">Browse a table or page</h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="open_table">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="table-number">What table or page number must be open?</label>
                    <input id="table-number" name="table_number" type="number"
                        min="1" max="25" required autofocus
                        value="<?= is_string($tableNumber) ? escapeHtml($tableNumber) : '' ?>">
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                    <div class="dialog-actions">
                        <button type="submit">Open table</button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <?php if ($showUseDialog): ?>
        <div class="dialog-backdrop">
            <section class="use-dialog" role="dialog" aria-modal="true"
                aria-labelledby="use-dialog-title">
                <h1 id="use-dialog-title">Select a database</h1>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="select_database">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeHtml($_SESSION['foxbrowse_csrf']) ?>">
                    <label for="database-number">Type a file number:</label>
                    <input id="database-number" name="database_number" type="number"
                        min="1" max="<?= count($databaseFiles) ?>" autofocus
                        value="<?= isset($selectedNumber) && is_string($selectedNumber)
                            ? escapeHtml($selectedNumber) : '' ?>">
                    <div class="dialog-actions">
                        <button type="submit" name="select_by_number" value="1">
                            Activate number
                        </button>
                        <button type="button" data-cancel-dialog>Cancel</button>
                    </div>
                    <p>Or click a database file:</p>
                    <div class="database-options">
                        <?php foreach ($databaseFiles as $index => $filename): ?>
                            <button class="database-option" type="submit"
                                name="database_filename"
                                value="<?= escapeHtml($filename) ?>">
                                <?= $index + 1 ?>. <?= escapeHtml($filename) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($databaseFiles === []): ?>
                        <p>No approved database files are available.</p>
                    <?php endif; ?>
                    <?php if ($message !== 'Ready.'): ?>
                        <p role="status"><?= escapeHtml($message) ?></p>
                    <?php endif; ?>
                </form>
            </section>
        </div>
    <?php endif; ?>
    <div class="browser-status database-status">
        DATABASE being used <?= escapeHtml($phonebookMode ? 'phonebook.db' : $databaseFilename) ?>
    </div>
    <div class="browser-status commands-status">
        <span class="commands-status-label">COMMANDS:</span>
        <?php foreach ([
            'browsetable' => 'Browse table',
            'replaceline' => 'Replace line',
            'deleteline' => 'Delete line',
            'usedatabase' => 'Use database',
            'usephonebook.now!' => 'Use phonebook',
            'quit' => 'Quit',
        ] as $commandValue => $commandLabel): ?>
            <button type="button" data-command="<?= escapeHtml($commandValue) ?>"
                <?= $closed ? 'disabled' : '' ?>><?= escapeHtml($commandLabel) ?></button>
            &nbsp;&nbsp;
        <?php endforeach; ?>
    </div>
    <script>
        const phonebookPassphraseInput = document.getElementById(
            'phonebook-passphrase'
        ) || document.getElementById('database-passphrase');
        if (phonebookPassphraseInput) {
            phonebookPassphraseInput.focus();
            window.requestAnimationFrame(() => {
                phonebookPassphraseInput.focus();
            });
        }
        const phonebookReplacementSuccess = document.getElementById(
            'phonebook-replacement-success'
        );
        if (phonebookReplacementSuccess) {
            window.setTimeout(() => {
                phonebookReplacementSuccess.remove();
            }, 3000);
        }
        const replaceMarkFeedback = document.getElementById('replace-mark-feedback');
        if (replaceMarkFeedback) {
            const nextReplaceMarkStage = document.querySelector(
                '#replace-mark-next-stage, #replace-mark-confirmation-form'
            );
            if (nextReplaceMarkStage) {
                window.setTimeout(() => {
                    replaceMarkFeedback.hidden = true;
                    nextReplaceMarkStage.hidden = false;
                    const focusTarget = nextReplaceMarkStage.querySelector(
                        '[autofocus], button'
                    );
                    focusTarget?.focus();
                }, 2000);
            }
        }
        const changeMarksUpdatedNotice = document.getElementById(
            'changemarks-updated-notice'
        );
        if (changeMarksUpdatedNotice) {
            window.setTimeout(() => {
                changeMarksUpdatedNotice.remove();
            }, 3000);
        }
        const recalculatedAverage = document.getElementById(
            'changemarks-average-value'
        );
        const recalculatedAverageRecord = recalculatedAverage?.closest(
            '.changemarks-average-recalculated'
        );
        if (recalculatedAverage && recalculatedAverageRecord) {
            recalculatedAverageRecord.addEventListener('animationend', (event) => {
                if (event.animationName !== 'changemarks-average-blink') {
                    return;
                }
                const characterCount = Array.from(
                    recalculatedAverage.textContent ?? ''
                ).length;
                recalculatedAverage.style.animationDuration =
                    `${Math.max(0.6, characterCount * 0.12)}s`;
                recalculatedAverage.style.animationTimingFunction =
                    `steps(${Math.max(1, characterCount)}, end)`;
                recalculatedAverage.classList.add('changemarks-average-typewriter');
            }, { once: true });
        }
        const changeMarksNewValueInput = document.getElementById('changemarks-new-value');
        if (changeMarksNewValueInput) {
            changeMarksNewValueInput.focus();
            changeMarksNewValueInput.select();
        }
        const changeMarksMarkWarning = document.getElementById(
            'changemarks-mark-warning'
        );
        if (changeMarksMarkWarning) {
            window.setTimeout(() => {
                changeMarksMarkWarning.remove();
            }, 3000);
        }
        const changeMarksEmailInput = document.getElementById('changemarks-email');
        const changeMarksButtons = Array.from(
            document.querySelectorAll('.changemarks-mark-form button')
        );
        if (changeMarksEmailInput && changeMarksButtons.length > 0) {
            changeMarksEmailInput.addEventListener('keydown', (event) => {
                if (event.key === 'Tab' && !event.shiftKey) {
                    event.preventDefault();
                    changeMarksButtons[0].focus();
                }
            });
            changeMarksButtons.forEach((button, index) => {
                button.addEventListener('keydown', (event) => {
                    if (event.code === 'Space') {
                        event.preventDefault();
                    }
                    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
                        event.preventDefault();
                        changeMarksButtons[(index + 1) % changeMarksButtons.length].focus();
                    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        changeMarksButtons[
                            (index - 1 + changeMarksButtons.length)
                                % changeMarksButtons.length
                        ].focus();
                    }
                    if (event.key === 'Tab' && event.shiftKey && index === 0) {
                        event.preventDefault();
                        changeMarksEmailInput.focus();
                    }
                });
            });
        }
        const phonebookNoteTargetForm = document.getElementById(
            'phonebook-note-target-form'
        );
        if (phonebookNoteTargetForm) {
            const targetAction = phonebookNoteTargetForm.querySelector(
                '[data-target-action]'
            );
            const targetSubmit = phonebookNoteTargetForm.querySelector(
                '[data-target-submit]'
            );
            phonebookNoteTargetForm.querySelectorAll(
                'input[name="old_value"], input[name="new_value"], '
                    + 'input[name="record_identifier"]'
            ).forEach((input) => {
                input.addEventListener('input', () => {
                    targetAction.value = 'check_phonebook_note_target';
                    targetSubmit.textContent = 'Check email or record';
                });
            });
        }
        const commandForm = document.querySelector('.command-row');
        const commandInput = commandForm.querySelector('input[name="command"]');
        const commandButtons = Array.from(
            document.querySelectorAll('.commands-status [data-command]')
        );
        const dialog = document.querySelector(
            '.replace-dialog, .delete-dialog, .phonebook-dialog, .phonebook-window, .use-dialog, .browse-dialog'
        );
        let activeCommandIndex = -1;
        const activateCommand = (index) => {
            activeCommandIndex = (index + commandButtons.length) % commandButtons.length;
            commandButtons.forEach((button, buttonIndex) => {
                button.classList.toggle('is-active', buttonIndex === activeCommandIndex);
            });
            commandButtons[activeCommandIndex].focus();
        };
        const activatePrompt = () => {
            activeCommandIndex = -1;
            commandButtons.forEach((button) => button.classList.remove('is-active'));
            if (!commandInput.disabled) {
                commandInput.focus();
            }
        };
        commandButtons.forEach((button) => {
            button.addEventListener('click', () => {
                commandInput.value = button.dataset.command;
                commandForm.requestSubmit();
            });
        });
        document.querySelector('.retro-screen').addEventListener('mousemove', () => {
            if (!dialog) {
                activatePrompt();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (dialog || commandInput.disabled) {
                return;
            }
            if (event.key === 'Tab') {
                if (activeCommandIndex >= 0) {
                    event.preventDefault();
                    activatePrompt();
                } else if (document.activeElement === commandInput) {
                    event.preventDefault();
                    activateCommand(0);
                }
                return;
            }
            if (event.key === '/' && document.activeElement === commandInput) {
                event.preventDefault();
                activateCommand(0);
                return;
            }
            if (activeCommandIndex >= 0) {
                if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
                    event.preventDefault();
                    activateCommand(activeCommandIndex + 1);
                } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    activateCommand(activeCommandIndex - 1);
                }
            }
        });
        if (dialog) {
            const dragHandle = dialog.querySelector('h1');
            let dragOffsetX = 0;
            let dragOffsetY = 0;

            dragHandle.addEventListener('pointerdown', (event) => {
                if (event.button !== 0) {
                    return;
                }
                const bounds = dialog.getBoundingClientRect();
                dragOffsetX = event.clientX - bounds.left;
                dragOffsetY = event.clientY - bounds.top;
                dragHandle.setPointerCapture(event.pointerId);
            });
            dragHandle.addEventListener('pointermove', (event) => {
                if (!dragHandle.hasPointerCapture(event.pointerId)) {
                    return;
                }
                const bounds = dialog.getBoundingClientRect();
                const left = Math.max(
                    0,
                    Math.min(window.innerWidth - bounds.width, event.clientX - dragOffsetX)
                );
                const top = Math.max(
                    0,
                    Math.min(window.innerHeight - bounds.height, event.clientY - dragOffsetY)
                );
                dialog.style.left = `${left}px`;
                dialog.style.top = `${top}px`;
                dialog.style.transform = 'none';
            });
            dragHandle.addEventListener('pointerup', (event) => {
                if (dragHandle.hasPointerCapture(event.pointerId)) {
                    dragHandle.releasePointerCapture(event.pointerId);
                }
            });
        }
        document.querySelectorAll('[data-cancel-dialog]').forEach((cancelButton) => {
            cancelButton.addEventListener('click', () => {
                cancelButton.closest('.dialog-backdrop').remove();
                commandInput.focus();
            });
        });
        const fieldEditButton = document.getElementById('phonebook-field-edit-button');
        if (fieldEditButton) {
            document.addEventListener('keydown', (event) => {
                if (event.altKey && event.key.toLowerCase() === 'e') {
                    event.preventDefault();
                    fieldEditButton.click();
                }
            });
        }
        const phonebookEditForm = document.querySelector('.phonebook-edit-form');
        if (phonebookEditForm) {
            phonebookEditForm.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' && !event.isComposing) {
                    event.preventDefault();
                    phonebookEditForm.requestSubmit();
                }
            });
        }
        const complexFieldsForm = document.getElementById('phonebook-complex-fields-form');
        if (complexFieldsForm) {
            complexFieldsForm.querySelectorAll('input[name="field_letters[]"]')
                .forEach((fieldChoice) => {
                    fieldChoice.addEventListener('change', () => {
                        if (complexFieldsForm.querySelectorAll(
                            'input[name="field_letters[]"]:checked'
                        ).length === 2) {
                            complexFieldsForm.requestSubmit();
                        }
                    });
                });
        }
        const singleFieldForm = document.getElementById('phonebook-single-field-form');
        if (singleFieldForm) {
            document.addEventListener('keydown', (event) => {
                if (event.altKey || event.ctrlKey || event.metaKey
                    || !/^[a-z]$/i.test(event.key)) {
                    return;
                }
                const fieldChoice = Array.from(
                    singleFieldForm.querySelectorAll('[data-field-letter]')
                ).find((button) => button.value === event.key.toUpperCase());
                if (fieldChoice) {
                    event.preventDefault();
                    fieldChoice.click();
                }
            });
        }
        if (commandInput.readOnly) {
            document.addEventListener('keydown', (event) => {
                if (event.code === 'Space' && !event.repeat) {
                    event.preventDefault();
                    commandForm.querySelector('input[name="action"]').value = 'continue';
                    commandForm.requestSubmit();
                }
            });
        }
    </script>
</body>
</html>
