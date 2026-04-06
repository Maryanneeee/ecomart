<?php
// api/set-lang.php
require_once __DIR__ . '/../includes/bootstrap.php';
$lang = $_GET['lang'] ?? DEFAULT_LANG;
if (array_key_exists($lang, SUPPORTED_LANGS)) {
    $_SESSION['lang'] = $lang;
    if (isLoggedIn()) {
        $db = getDB();
        $db->prepare('UPDATE users SET preferred_lang = ? WHERE id = ?')
            ->execute([$lang, $_SESSION['user_id']]);
    }
}
// Redirect to account preferences so user can see/confirm language change
// If not logged in, go back to where they came from
if (isLoggedIn()) {
    header('Location: ' . url('pages/account.php') . '#preferences');
} else {
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? url('')));
}
exit;
