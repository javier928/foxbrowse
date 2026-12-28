<?php
// turnon.php - maintenance OFF: restores the original foxbrowse.php.
// Change the password before uploading! Must match turnoff.php.
$PASSWORD = '123123';
$target = __DIR__ . '/foxbrowse.php';
$backup = __DIR__ . '/foxbrowse.php.off';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($PASSWORD, $_POST['pass'] ?? '')) { echo 'Wrong password.'; exit; }
    if (!file_exists($backup)) { header('Location: foxbrowse.php'); exit; } // already ON
    if (file_exists($target)) { unlink($target); } // maintenance page only
    if (!rename($backup, $target)) { echo 'Could not restore foxbrowse.php.'; exit; }
    header('Location: foxbrowse.php');
    exit;
}
?>
<style>
body{background:black;color:white;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
form{border:3px solid cyan;padding:24px;text-align:center}
</style>
<form method="post">Password: <input type="password" name="pass" autofocus>
<button>Switch on</button></form>
