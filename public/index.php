<?php
declare(strict_types=1);
ini_set('display_errors', '0');
if (!in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/', '/index.php'], true)) {
    http_response_code(404);
    exit;
}
date_default_timezone_set('Asia/Tehran');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
require __DIR__.'/../src/store.php';
require __DIR__.'/../src/billing.php';

require __DIR__.'/../src/locale.php';
$preferences = preferences();

session_name('aeza_panel');
session_start(['use_strict_mode'=>1, 'cookie_httponly'=>1, 'cookie_samesite'=>'Strict',
    'cookie_secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || getenv('AEZA_SECURE') === '1',
    'gc_maxlifetime'=>3600]);
$hash = is_file("$dir/admin.hash") ? file_get_contents("$dir/admin.hash") : '';
$auth = $hash && ($_SESSION['hash'] ?? null) === $hash && time() - ($_SESSION['seen'] ?? 0) < 3600;
if ($auth) $_SESSION['seen'] = time();
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$installer = dirname(__DIR__).'/setup.php';
if (!$hash) {
    if (is_file($installer) && !file_exists("$dir/admin.hash")) {
        define('AEZA_INSTALL', true);
        require $installer;
        exit;
    }
    http_response_code(503);
    exit(t('فایل‌های نصب یا اطلاعات مدیر در دسترس نیستند.'));
}
$justInstalled = !empty($_SESSION['installed']);
unset($_SESSION['installed']);

function field(string $name): string {
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}
function redirectTo(string $page): never {
    header('Location: /?page='.$page, true, 303);
    exit;
}
function handleAction(string $op): string {
    $id = (int)field('account');
    $account = query('SELECT * FROM accounts WHERE id=?', [$id])->fetch();
    if ($op !== 'add' && !$account) throw new PanelError('حساب پیدا نشد.');
    if ($op === 'add') $account = null;
    $label = $account['label'] ?? '';
    if ($op === 'remove') {
        query('DELETE FROM accounts WHERE id=?', [$id]);
        eventLog($label, 'حساب از پنل حذف شد.');
        return 'اتصال حساب حذف شد.';
    }
    if (!in_array($op, ['add','edit','sync','control'], true)) throw new PanelError('درخواست نامعتبر است.');
    $editing = in_array($op, ['add','edit'], true);
    if ($editing) {
        $label = field('label');
        if (!$label || mb_strlen($label) > 60) throw new PanelError('نام حساب را وارد کنید.');
    }
    $key = $editing ? field('key') : '';
    if ($key === '' && $account) $key = secret($account['secret'], true);
    $api = new Aeza($key);
    try {
        $snapshot = $api->snapshot($account['remote'] ?? null);
    } catch (PanelError $e) {
        if (!$editing) query('UPDATE accounts SET error=? WHERE id=? AND revision=?', [$e->getMessage(), $id, $account['revision']]);
        throw $e;
    }
    saveSnapshot($account, $label, $key, $snapshot);
    if ($op === 'sync') return 'اطلاعات حساب به‌روز شد.';
    if ($op === 'control') {
        $command = field('command');
        $service = array_column($snapshot[2], null, 'id')[(int)field('service')] ?? null;
        if (!$service || !isset(Aeza::actions($service)[$command])) throw new PanelError('فرمان برای این سرویس در دسترس نیست.');
        $title = Aeza::actions($service)[$command].' #'.$service['id'];
        try {
            $api->control($service, $command);
        } catch (PanelError $e) {
            eventLog($label, $title.' • '.$e->getMessage());
            throw $e;
        }
        eventLog($label, $title.' • ارسال شد');
        return 'فرمان ارسال شد. چند لحظه بعد وضعیت را به‌روز کنید.';
    }
    $message = $op === 'add' ? 'حساب متصل شد.' : 'حساب ویرایش شد.';
    eventLog($label, $message);
    return $message;
}

$pages = ['home'=>['layout-dashboard',t('نمای کلی')],'accounts'=>['users',t('حساب‌ها')],'services'=>['server',t('سرویس‌ها')],'wallet'=>['wallet',t('کیف پول')],'events'=>['history',t('گزارش فعالیت')],'settings'=>['settings',t('تنظیمات')]];
$page = is_string($_GET['page'] ?? null) && isset($pages[$_GET['page']]) ? $_GET['page'] : 'home';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, field('csrf'))) { http_response_code(403); exit(t('صفحه را تازه کنید.')); }
    $op = field('op');
    $async = $op === 'sync' && field('async') === '1';
    $ok = false;
    try {
        if ($op === 'login' && $hash) {
            $ip = $_SERVER['REMOTE_ADDR'];
            query('DELETE FROM attempts WHERE ts < ?', [time()-600]);
            if (query('SELECT count(*) FROM attempts WHERE ip=?', [$ip])->fetchColumn() >= 8) {
                throw new PanelError('تلاش‌های ناموفق زیاد است. ۱۰ دقیقه بعد تلاش کنید.');
            }
            if (!password_verify(field('password'), $hash)) {
                query('INSERT INTO attempts VALUES(?,?)', [$ip,time()]);
                throw new PanelError('رمز عبور صحیح نیست.');
            }
            query('DELETE FROM attempts WHERE ip=?', [$ip]);
            session_regenerate_id(true);
            $_SESSION = ['hash'=>$hash, 'seen'=>time()];
            redirectTo('home');
        }
        if (!$auth) throw new PanelError('دوباره وارد شوید.');
        if ($op === 'logout') {
            $_SESSION = [];
            session_destroy();
            redirectTo('home');
        }
        if ($async) session_write_close();
        if ($op === 'settings') {
            savePreferences(field('language'), field('theme'), field('calendar'));
            $page = 'settings';
            $message = 'تنظیمات ذخیره شد.';
        } elseif (in_array($op, ['review','invoice'], true)) {
            $page = 'wallet&account='.(int)field('account');
            $message = billingAction($op);
            if ($op === 'review') $page .= '&review=1';
        } else {
            if ($op === 'sync' && $page === 'wallet') $page .= '&account='.(int)field('account');
            $message = handleAction($op);
        }
        $ok = true;
    } catch (PanelError $e) {
        $message = $e->getMessage();
    } catch (Throwable $e) {
        error_log(get_class($e).' in '.basename($e->getFile()).':'.$e->getLine());
        $message = 'خطای داخلی پنل. تنظیمات و فضای ذخیره‌سازی را بررسی کنید.';
    }
    if ($async) {
        header('Content-Type: application/json');
        $message = t($message);
        echo json_encode(compact('ok','message'));
        exit;
    }
    $_SESSION['flash'] = [$ok,$message];
    redirectTo($page);
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
require __DIR__.'/../src/view.php';
