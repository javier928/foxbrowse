<?php
declare(strict_types=1);

session_start();

$databasePath = __DIR__ . '/moi_ebook123.db';

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$message = '';
$isError = false;
$savedValue = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(400);
        $message = 'Invalid request token. Reload the page and try again.';
        $isError = true;
    } elseif (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        http_response_code(500);
        $message = 'The PDO SQLite extension is required to update this database.';
        $isError = true;
    } else {
        try {
            $database = new PDO('sqlite:' . $databasePath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            $database->beginTransaction();
            $firstRow = $database->query(
                'SELECT "ID" FROM "TBL1_PAGINA1" ORDER BY "ID" LIMIT 1'
            )->fetch();

            if ($firstRow === false) {
                $database->rollBack();
                $message = 'TBL1_PAGINA1 has no rows to update.';
                $isError = true;
            } else {
                $update = $database->prepare(
                    'UPDATE "TBL1_PAGINA1" SET "LINE1" = :text WHERE "ID" = :id'
                );
                $update->execute([
                    'text' => 'Welcome!',
                    'id' => $firstRow['ID'],
                ]);
                $database->commit();

                $verify = $database->prepare(
                    'SELECT "LINE1" FROM "TBL1_PAGINA1" WHERE "ID" = :id'
                );
                $verify->execute(['id' => $firstRow['ID']]);
                $savedValue = $verify->fetchColumn();

                if ($savedValue === 'Welcome!') {
                    $message = 'Update saved and verified by reading the table again.';
                } else {
                    http_response_code(500);
                    $message = 'The update was attempted, but the saved value could not be verified.';
                    $isError = true;
                }
            }
        } catch (PDOException $error) {
            if (isset($database) && $database->inTransaction()) {
                $database->rollBack();
            }
            http_response_code(500);
            $message = 'Could not update TBL1_PAGINA1: ' . $error->getMessage();
            $isError = true;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Replace First Line</title>
</head>
<body>
    <h1>Replace the first line</h1>
    <?php if ($message !== ''): ?>
        <p role="<?= $isError ? 'alert' : 'status' ?>"><?= escapeHtml($message) ?></p>
    <?php endif; ?>
    <?php if ($savedValue !== null && $savedValue !== false): ?>
        <p>LINE1 read back from the database: <strong><?= escapeHtml((string) $savedValue) ?></strong></p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['csrf_token']) ?>">
        <button type="submit">Replace LINE1 with "Welcome!"</button>
    </form>
</body>
</html>
