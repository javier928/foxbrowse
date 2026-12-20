<?php
declare(strict_types=1);

$databasePath = __DIR__ . '/moi_ebook123.db';

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    http_response_code(500);
    exit('The PDO SQLite extension is required to browse this database.');
}

try {
    $database = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $rows = $database->query('SELECT * FROM "TBL1_PAGINA1" ORDER BY "ID"')->fetchAll();
} catch (PDOException $error) {
    http_response_code(500);
    exit('Could not read TBL1_PAGINA1: ' . escapeHtml($error->getMessage()));
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Browse Table 1</title>
    <style>
        body { font-family: sans-serif; margin: 2rem; }
        table { border-collapse: collapse; margin-bottom: 2rem; }
        th, td { border: 1px solid #ccc; padding: 0.4rem 0.7rem; text-align: left; }
        td.line-text { white-space: pre-wrap; }
    </style>
</head>
<body>
    <h1>Table 1: TBL1_PAGINA1</h1>
    <?php if ($rows === []): ?>
        <p>No rows found.</p>
    <?php else: ?>
        <?php foreach ($rows as $row): ?>
            <h2>Record <?= escapeHtml((string) $row['ID']) ?> — Page <?= escapeHtml((string) $row['PAGENN']) ?></h2>
            <table>
                <thead><tr><th>Line</th><th>Text</th></tr></thead>
                <tbody>
                    <?php for ($lineNumber = 1; $lineNumber <= 25; $lineNumber++): ?>
                        <?php $column = 'LINE' . $lineNumber; ?>
                        <tr>
                            <td><?= $lineNumber ?></td>
                            <td class="line-text"><?= escapeHtml((string) ($row[$column] ?? '')) ?></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
