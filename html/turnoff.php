<?php
// turnoff.php - maintenance ON: foxbrowse.php is replaced by a maintenance page.
// Original is renamed to foxbrowse.php.off (not deleted). Change the password before uploading!
$PASSWORD = '123123';
$target = __DIR__ . '/foxbrowse.php';
$backup = __DIR__ . '/foxbrowse.php.off';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($PASSWORD, $_POST['pass'] ?? '')) { echo 'Wrong password.'; exit; }
    if (file_exists($backup)) { echo 'Already OFF. Nothing changed.'; exit; }
    if (!file_exists($target)) { echo 'foxbrowse.php not found. Nothing changed.'; exit; }
    if (!rename($target, $backup)) { echo 'Could not rename foxbrowse.php. Nothing changed.'; exit; }
    file_put_contents($target, "<?php http_response_code(503); echo 'Maintenance. Please come back later.'; ?>\n");
    echo 'OFF: maintenance page is live.';
    exit;
}
?>
<form method="post">Password: <input type="password" name="pass" autofocus>
<button>Turn OFF foxbrowse</button></form>
