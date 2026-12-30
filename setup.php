<?php
declare(strict_types=1);

// Loaded by public/index.php only on an unconfigured installation.
if (!defined('AEZA_INSTALL')) { http_response_code(404); exit; }

function createPrivateFile(string $path, string $contents): void
{
    $file = fopen($path, 'xb');
    if (!$file) throw new RuntimeException();
    try {
        if (fwrite($file, $contents) !== strlen($contents) || !fflush($file)) {
            throw new RuntimeException();
        }
    } catch (Throwable $e) {
        fclose($file);
        unlink($path);
        throw $e;
    }
    fclose($file);
}

function installPanel(string $dir, string $csrf): bool
{
    $lock = fopen("$dir/install.lock", 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException();
    try {
        clearstatcache();
        if (filesize("$dir/install.lock") !== 0 || file_exists("$dir/admin.hash")
            || file_exists("$dir/master.key") || query('SELECT EXISTS(SELECT 1 FROM accounts)')->fetchColumn()) {
            throw new RuntimeException();
        }
        $path = "$dir/setup.token";
        if (!file_exists($path)) createPrivateFile($path, bin2hex(random_bytes(24)));
        $token = file_get_contents($path);
        if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/D', $token)) throw new RuntimeException();
        $verified = ($_SESSION['setupUntil'] ?? 0) > time()
            && hash_equals(hash('sha256', $token), $_SESSION['setupProof'] ?? '');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return $verified;
        if (!hash_equals($csrf, field('csrf'))) {
            http_response_code(403);
            throw new PanelError('صفحه را تازه کنید.');
        }
        if (field('op') === 'verify') {
            if (!hash_equals($token, field('token'))) throw new PanelError('کد راه‌اندازی صحیح نیست.');
            session_regenerate_id(true);
            $_SESSION = ['setupProof'=>hash('sha256', $token), 'setupUntil'=>time()+600];
            redirectTo('setup');
        }
        if (!$verified || field('op') !== 'install') throw new PanelError('کد راه‌اندازی را دوباره وارد کنید.');
        $password = field('password');
        if (mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new PanelError('رمز باید حداقل ۱۲ نویسه و حداکثر ۷۲ بایت باشد.');
        }
        if (!hash_equals($password, field('confirm'))) throw new PanelError('رمزها یکسان نیستند.');
        if ($_SESSION['setupLang'] === 'en') savePreferences('en', 'light', 'gregory');
        $hash = password_hash($password, PASSWORD_DEFAULT);
        createPrivateFile("$dir/master.key", random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        try {
            createPrivateFile("$dir/admin.hash", $hash);
        } catch (Throwable $e) {
            unlink("$dir/master.key");
            throw $e;
        }
        fwrite($lock, "installed\n");
        unlink($path);
        session_regenerate_id(true);
        $_SESSION = ['installed'=>true];
        redirectTo('home');
    } finally {
        fclose($lock);
    }
}

$en = ($_GET['lang'] ?? $_SESSION['setupLang'] ?? '') === 'en';
$_SESSION['setupLang'] = $preferences['language'] = $en ? 'en' : 'fa';
$error = '';
try {
    $verified = installPanel($dir, $csrf);
} catch (PanelError $e) {
    $error = t($e->getMessage());
    $verified = ($_SESSION['setupUntil'] ?? 0) > time();
} catch (Throwable $e) {
    http_response_code(503);
    exit($en ? 'Setup locked. Check private storage or restore the existing installation.' : 'راه‌اندازی قفل است. دسترسی پوشهٔ داده‌ها و فایل‌های نصب قبلی را بررسی کنید.');
}
?>
<!doctype html>
<html lang="<?= $en?'en':'fa' ?>" dir="<?= $en?'ltr':'rtl' ?>" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Aeza Manager | <?= $en?'Setup':'راه‌اندازی' ?></title>
<link rel="stylesheet" href="/assets/ui.css"><link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<main class="wizard box">
<header><strong class="brand" dir="ltr"><i></i>Aeza<span>Manager</span></strong>
<a class="wallet-link" href="?lang=<?= $en?'fa':'en' ?>"><?= $en?'فارسی':'English' ?></a></header>
<small><?= $verified ? ($en?'Step 2 of 2':'مرحلهٔ ۲ از ۲') : ($en?'Step 1 of 2':'مرحلهٔ ۱ از ۲') ?></small>
<h1><?= $verified ? ($en?'Create admin password':'ساخت رمز مدیر') : ($en?'Verify ownership':'تأیید دسترسی به هاست') ?></h1>
<?php if ($error): ?><div class="notice bad"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif ?>
<form method="post">
<input type="hidden" name="csrf" value="<?= $csrf ?>">
<?php if (!$verified): ?>
<p><?= $en?'Open the following file in your private data directory using the hosting file manager. Paste its contents below.':'در فایل‌منیجر هاست، فایل زیر را از پوشهٔ خصوصی داده‌ها باز کنید و کد داخل آن را وارد کنید.' ?></p>
<code dir="ltr"><?= getenv('AEZA_DATA')?'AEZA_DATA':'storage' ?>/setup.token</code>
<label for="token"><?= $en?'One-time setup code':'کد یک‌بارمصرف راه‌اندازی' ?></label>
<input id="token" class="input" type="password" dir="ltr" name="token" autocomplete="off" required>
<button class="btn primary" name="op" value="verify"><?= $en?'Continue':'ادامه' ?></button>
<?php else: ?>
<p><?= $en?'Use at least 12 characters, up to 72 bytes. Save your password in a password manager.':'حداقل ۱۲ نویسه و حداکثر ۷۲ بایت وارد کنید. رمز را در مدیر رمز عبور نگه دارید.' ?></p>
<label for="password"><?= $en?'Admin password':'رمز مدیر' ?></label>
<input class="input" type="password" dir="ltr" id="password" name="password" autocomplete="new-password" minlength="12" required>
<label for="confirm"><?= $en?'Confirm password':'تکرار رمز' ?></label>
<input class="input" type="password" dir="ltr" id="confirm" name="confirm" autocomplete="new-password" required>
<button class="btn primary" name="op" value="install"><?= $en?'Finish setup':'تکمیل راه‌اندازی' ?></button>
<?php endif ?>
</form>
</main>
</body></html>
