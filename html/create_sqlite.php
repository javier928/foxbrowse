<?php
$filename = 'paginas.SQLite';

try {
    // 1. Create or connect to the SQLite database file
    $pdo = new PDO('sqlite:' . $filename);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 2. Create the table 'pagina99' with two fields: line1 and line2
    $pdo->exec("CREATE TABLE IF NOT EXISTS pagina99 (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        line1 TEXT(79),
        line2 TEXT(79)
    )");

    // 3. Insert the record with your specified text
    $stmt = $pdo->prepare("INSERT INTO pagina99 (line1, line2) VALUES (:line1, :line2)");
    $stmt->execute([
        'line1' => 'this is line 1',
        'line2' => 'this is line2'
    ]);

    // 4. Read back record 1 to display on the screen
    $query = $pdo->query("SELECT line1, line2 FROM pagina99 LIMIT 1");
    $record = $query->fetch(PDO::FETCH_ASSOC);

    $line1 = $record ? $record['line1'] : '';
    $line2 = $record ? $record['line2'] : '';

} catch (PDOException $e) {
    die("Database error: " . htmlspecialchars($e->getMessage()));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Create and Read SQLite</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 30px; background: #fdfdfd; }
        .success { color: green; font-weight: bold; font-size: 18px; }
        .box { background: #fff; padding: 15px; border: 1px solid #ddd; margin-top: 15px; width: 400px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        ul { padding-left: 20px; }
    </style>
</head>
<body>

    <div class="success">File created</div>

    <div class="box">
        <p><strong>SQLite File Name:</strong> <?php echo htmlspecialchars($filename); ?></p>
        <hr>
        <p><strong>Record 1 Contents:</strong></p>
        <ul>
            <li><strong>line1:</strong> <?php echo htmlspecialchars($line1); ?></li>
            <li><strong>line2:</strong> <?php echo htmlspecialchars($line2); ?></li>
        </ul>
    </div>

</body>
</html>