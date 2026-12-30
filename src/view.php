<?php
function e(mixed $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function icon(string $name): string {
    return file_get_contents(__DIR__."/icons/$name.svg");
}
function fields(string $op, int $id = 0): string {
    global $csrf;
    return "<input type=hidden name=csrf value='$csrf'><input type=hidden name=op value='$op'><input type=hidden name=account value='$id'>";
}
function brand(): string {
    return '<strong class="brand" dir="ltr"><i></i>Aeza<span>Manager</span></strong>';
}
function addButton(): string {
    return '<button class="btn primary" data-add>'.icon('plus').' '.t('افزودن حساب').'</button>';
}
if ($auth) {
    $accounts = query('SELECT id,remote,label,snapshot,synced,error FROM accounts ORDER BY id DESC')->fetchAll();
    $services = [];
    $active = $soon = 0;
    $balances = [];
    foreach ($accounts as $index => $a) {
        [$profile,$items] = json_decode($a['snapshot'], true);
        $accounts[$index]['profile'] = $profile;
        $accounts[$index]['count'] = count($items);
        $currency = $profile['currency'];
        $balances[$currency] = ($balances[$currency] ?? 0) + $profile['balance'];
        foreach ($items as $item) {
            $expires = strtotime($item['expiresAt'] ?? '') ?: 0;
            $near = $expires >= time() && $expires <= time()+604800 && $item['status'] !== 'deleted';
            $services[] = $item + ['aid'=>$a['id'],'label'=>$a['label'],'expires'=>$expires,'near'=>$near];
            $active += (int)($item['status'] === 'active');
            $soon += (int)$near;
        }
    }
    usort($services, fn($a,$b)=>($a['expires'] ?: PHP_INT_MAX) <=> ($b['expires'] ?: PHP_INT_MAX));
    $statuses = ['active'=>t('فعال'),'suspended'=>t('متوقف'),'blocked'=>t('مسدود'),'deleted'=>t('حذف‌شده'),'activation_wait'=>t('در انتظار فعال‌سازی'),'prolong_wait'=>t('در انتظار تمدید'),'rescue'=>t('بازیابی')];
}
?>
<!doctype html>
<html lang="<?= $preferences['language'] ?>" dir="<?= $preferences['language']==='fa'?'rtl':'ltr' ?>" data-theme="<?= $preferences['theme'] ?>" data-calendar="<?= $preferences['calendar'] ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Aeza Manager | <?= $auth ? $pages[$page][1] : t('ورود مدیر') ?></title>
<link rel="stylesheet" href="/assets/ui.css"><link rel="stylesheet" href="/assets/style.css">
<script defer src="/assets/app.js"></script>
</head>
<body>
<?php if (!$auth): ?>
<main class="login">
<section class="entry"><?= brand() ?>
<form method="post"><?= fields('login') ?>
<div class="key"><?= icon('key-round') ?></div>
<h1><?= t('ورود به پنل مدیریت') ?></h1>
<p><?= t('برای مدیریت حساب‌های Aeza رمز عبور مدیر را وارد کنید.') ?></p>
<?php if ($justInstalled): ?>
<div class="notice"><?= t('راه‌اندازی کامل شد. حتماً فایل setup.php را از ریشهٔ پروژه حذف کنید.') ?></div>
<?php endif ?>
<?php if ($flash): ?><div class="notice bad"><?= e(t($flash[1])) ?></div><?php endif ?>
<label for="password"><?= t('رمز عبور') ?></label>
<div class="password"><input class="input" type="password" dir="ltr" id="password" name="password" autocomplete="current-password" required><button type="button" aria-label="<?= t('نمایش رمز عبور') ?>" data-eye><?= icon('eye') ?></button></div>
<button class="btn primary"><?= t('ورود به پنل') ?> <?= icon('arrow-left') ?></button>
</form>
<small><?= icon('shield-check') ?> <?= t('کلیدهای API به‌صورت رمزنگاری‌شده ذخیره می‌شوند.') ?></small>
</section>
<section class="art"><img src="/assets/rack.svg" alt=""><h2><?= t('همهٔ حساب‌ها، یک پنل') ?></h2><p><?= t('موجودی، وضعیت سرویس‌ها و زمان تمدید را یک‌جا ببینید.') ?></p></section>
</main>
<?php else: ?>
<aside><?= brand() ?><nav>
<?php foreach ($pages as $slug=>[$symbol,$title]): ?>
<a href="?page=<?= $slug ?>" class="<?= $page===$slug?'selected':'' ?>"><?= icon($symbol).$title ?></a>
<?php endforeach ?>
</nav><form method="post"><?= fields('logout') ?><button><?= icon('log-out') ?> <?= t('خروج') ?></button></form></aside>
<main class="panel">
<?php if (is_file($installer)): ?>
<div class="notice bad setup-warning"><?= t('راه‌اندازی کامل شد. حتماً فایل setup.php را از ریشهٔ پروژه حذف کنید.') ?></div>
<?php endif ?>
<header><h1><?= $pages[$page][1] ?></h1><div class="tools">
<?php if ($accounts): ?><button class="btn" data-sync><?= icon('refresh-cw') ?> <?= t('به‌روزرسانی همه') ?></button><?php endif ?>
<?= addButton() ?></div></header>
<form hidden id="syncForm"><?= fields('sync') ?><?php foreach ($accounts as $a): ?><input data-id="<?= $a['id'] ?>"><?php endforeach ?></form>
<?php if ($flash): ?><div class="notice <?= $flash[0]?'':'bad' ?>"><?= e(t($flash[1])) ?></div><?php endif ?>
<?php foreach ($accounts as $a): if ($a['error']): ?><div class="notice bad"><?= e($a['label']) ?> • <?= e(t($a['error'])) ?> <?= t('آخرین دادهٔ ذخیره‌شده نمایش داده می‌شود.') ?></div><?php endif; endforeach ?>
<?php if ($page==='settings'): ?>
<section class="box preferences">
<h2><?= t('نمایش پنل') ?></h2>
<form method="post">
<?= fields('settings') ?>
<?php foreach (PREFERENCES as $name=>[$heading,$choices]): ?>
<label for="<?= $name ?>"><?= t($heading) ?></label>
<select id="<?= $name ?>" name="<?= $name ?>" class="select">
<?php foreach ($choices as $value=>$label): ?>
<option value="<?= $value ?>" <?= $preferences[$name]===$value?'selected':'' ?>><?= t($label) ?></option>
<?php endforeach ?>
</select>
<?php endforeach ?>
<p><?= t('زمان‌ها به وقت تهران نمایش داده می‌شوند.') ?></p>
<button class="btn primary"><?= t('ذخیره تنظیمات') ?></button>
</form>
</section>
<?php elseif ($page==='events'): ?>
<section class="box"><h2><?= t('آخرین فعالیت‌ها') ?></h2>
<?php $events=query('SELECT * FROM events ORDER BY rowid DESC LIMIT 100')->fetchAll();
if (!$events): ?><p><?= t('هنوز فعالیتی ثبت نشده است.') ?></p><?php endif ?>
<?php foreach ($events as $event): ?><div class="event"><b><?= e($event['label']) ?></b><?= e(t($event['message'])) ?><time dir="ltr"><?= dateText($event['ts']) ?></time></div><?php endforeach ?></section>
<?php elseif (!$accounts): ?>
<section class="box empty"><img src="/assets/rack.svg" alt=""><h2><?= t('اولین حساب Aeza را متصل کنید') ?></h2><p><?= t('برای مشاهدهٔ موجودی و سرویس‌ها، کلید API حساب را وارد کنید.') ?></p><?= addButton() ?></section>
<?php else: ?>
<?php if ($page==='wallet'): require __DIR__.'/wallet.php'; else: ?>
<?php if ($page==='home'): ?>
<div class="metrics">
<?php foreach ([['users',t('حساب‌های متصل'),count($accounts)],['layers',t('کل سرویس‌ها'),count($services)],['activity',t('سرویس‌های فعال'),$active],['clock',t('انقضا تا ۷ روز آینده'),$soon]] as [$symbol,$title,$count]): ?>
<section class="box"><i><?= icon($symbol) ?></i><?= $title ?><strong><?= digits($count) ?></strong></section>
<?php endforeach ?></div>
<section class="balance"><?= icon('layers') ?> <?= t('مجموع موجودی') ?>
<?php foreach ($balances as $currency=>$amount): ?><b dir="ltr"><?= number_format($amount,2).' '.e($currency) ?></b><?php endforeach ?>
<small><?= t('قدیمی‌ترین به‌روزرسانی') ?> <bdi dir="ltr"><?= dateText(min(array_column($accounts,'synced'))) ?></bdi></small></section>
<?php endif ?>
<?php if ($page!=='services'): ?>
<section class="box"><h2><?= t('حساب‌ها') ?></h2><div class="scroll"><table class="table"><thead><tr><th><?= t('حساب') ?></th><th><?= t('موجودی') ?></th><th><?= t('سرویس‌ها') ?></th><th><?= t('آخرین به‌روزرسانی') ?></th><th><?= t('مدیریت') ?></th></tr></thead><tbody>
<?php foreach ($accounts as $a): $profile=$a['profile']; ?>
<tr><td><b><?= e($a['label']) ?></b><small dir="ltr"><?= e($profile['email']) ?> · #<?= $a['remote'] ?></small></td>
<td><bdi dir="ltr"><?= number_format($profile['balance'],2).' '.e($profile['currency']) ?></bdi><small><a href="?page=wallet&amp;account=<?= $a['id'] ?>"><?= t('شارژ کیف پول') ?></a></small></td>
<td><a href="?page=services&amp;account=<?= $a['id'] ?>"><?= digits($a['count']) ?> <?= $a['count']===1?t('سرویس'):t('سرویس‌ها') ?></a></td>
<td><bdi dir="ltr"><?= dateText($a['synced']) ?></bdi></td>
<td><div class="tools"><form method="post"><?= fields('sync',$a['id']) ?><button class="btn btn-square" aria-label="<?= t('به‌روزرسانی') ?>"><?= icon('refresh-cw') ?></button></form>
<button class="btn btn-square" aria-label="<?= t('ویرایش') ?>" data-edit="<?= $a['id'] ?>" data-label="<?= e($a['label']) ?>"><?= icon('pencil') ?></button>
<form method="post" data-confirm="<?= t('اتصال حساب') ?> <?= e($a['label']) ?> <?= t('از پنل حذف شود؟ سرویس‌های Aeza باقی می‌مانند.') ?>"><?= fields('remove',$a['id']) ?><button class="btn btn-square danger" aria-label="<?= t('حذف') ?>"><?= icon('trash-2') ?></button></form></div></td></tr>
<?php endforeach ?></tbody></table></div></section>
<?php endif ?>
<?php if ($page!=='accounts'): ?>
<section class="box"><div class="filters"><h2><?= t('سرویس‌ها') ?></h2>
<input type="search" class="input" id="search" placeholder="<?= t('جستجوی نام، IP یا شناسه') ?>" aria-label="<?= t('جستجو') ?>">
<select class="select" id="owner" aria-label="<?= t('حساب') ?>"><option value=""><?= t('همهٔ حساب‌ها') ?></option>
<?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>" <?= ($_GET['account']??'')===(string)$a['id']?'selected':'' ?>><?= e($a['label']) ?> #<?= $a['remote'] ?></option><?php endforeach ?></select>
<select class="select" id="status" aria-label="<?= t('وضعیت') ?>"><option value=""><?= t('همهٔ وضعیت‌ها') ?></option><option value="soon"><?= t('انقضا تا ۷ روز') ?></option>
<?php foreach ($statuses as $v=>$title): ?><option value="<?= $v ?>"><?= $title ?></option><?php endforeach ?></select></div>
<div class="scroll"><table class="table"><thead><tr><th><?= t('سرویس') ?></th><th><?= t('حساب') ?></th><th>IP</th><th><?= t('وضعیت') ?></th><th><?= t('انقضا') ?></th><th><?= t('عملیات') ?></th></tr></thead><tbody>
<?php foreach ($services as $s): ?>
<tr data-owner="<?= $s['aid'] ?>" data-status="<?= e($s['status']) ?>" data-soon="<?= (int)$s['near'] ?>">
<td><b><?= e($s['name']) ?></b><small><?= e($s['productName']) ?> #<?= $s['id'] ?></small></td><td><?= e($s['label']) ?></td><td><bdi><?= e($s['ip']) ?></bdi></td>
<td><span class="badge <?= $s['status']==='active'?'live':'' ?>"><?= e($statuses[$s['status']]??$s['status']) ?></span></td>
<td class="<?= $s['near']?'danger':'' ?>"><bdi dir="ltr"><?= $s['expires']?dateText($s['expires']):'—' ?></bdi><small><?= t('تمدید خودکار') ?> <?= $s['autoProlong']?t('روشن'):t('خاموش') ?></small></td>
<td><div class="tools">
<?php foreach (Aeza::actions($s) as $cmd=>$title): ?>
<form method="post" data-confirm="<?= t($title) ?> <?= t('سرویس') ?> <?= e($s['name']) ?> #<?= $s['id'] ?> <?= t('در حساب') ?> <?= e($s['label']) ?> <?= t('انجام شود؟') ?>"><?= fields('control',$s['aid']) ?><input type="hidden" name="service" value="<?= $s['id'] ?>"><button class="btn btn-sm" name="command" value="<?= $cmd ?>"><?= t($title) ?></button></form>
<?php endforeach ?>
<?= $s['busy']?t('در حال پردازش'):(!Aeza::actions($s)?'—':'') ?></div></td></tr>
<?php endforeach ?></tbody></table></div><p id="none" hidden><?= t('سرویسی پیدا نشد.') ?></p></section>
<?php endif; endif; endif ?>
</main>
<dialog class="modal" id="accountDialog"><form method="post" class="modal-box">
<?= fields('add') ?><button type="button" class="btn btn-square close" aria-label="<?= t('بستن') ?>"><?= icon('x') ?></button>
<h2><?= t('افزودن حساب') ?></h2><label for="label"><?= t('نام دلخواه حساب') ?></label><input class="input" name="label" id="label" maxlength="60" required>
<label for="key"><?= t('کلید API حساب Aeza') ?></label><input class="input" type="password" dir="ltr" name="key" id="key" autocomplete="new-password" maxlength="2048" required>
<p><?= t('کلید باید مجوز خواندن اطلاعات حساب و سرویس‌ها را داشته باشد.') ?></p>
<button class="btn primary"><?= t('بررسی و ذخیره') ?></button></form></dialog>
<?php endif ?>
</body></html>
