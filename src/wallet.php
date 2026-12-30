<?php
$byId = array_column($accounts, null, 'id');
$aid = filter_input(INPUT_GET, 'account', FILTER_VALIDATE_INT) ?? $accounts[0]['id'];
$wallet = $byId[$aid] ?? null;
?>
<section class="box wallet-select">
<h2><?= t('انتخاب حساب') ?></h2>
<?php foreach ($accounts as $entry): ?>
<a class="btn <?= $entry['id']===$aid?'primary':'' ?>" href="?page=wallet&amp;account=<?= $entry['id'] ?>"><?= e($entry['label']) ?> #<?= $entry['remote'] ?></a>
<?php endforeach ?></section>
<?php
if (!$wallet) {
    echo '<p class="notice bad">'.t('حساب انتخاب‌شده پیدا نشد.').'</p>';
    return;
}
$base = '?page=wallet&amp;account='.$aid;
$offset = max(0, min(1000000000, (int)filter_input(INPUT_GET,'offset',FILTER_VALIDATE_INT)));
$requested = filter_input(INPUT_GET,'invoice',FILTER_VALIDATE_INT);
$invoice = $_SESSION['newInvoice'][$aid] ?? null;
$review = $_SESSION['review'][$aid] ?? null;
unset($_SESSION['newInvoice'][$aid]);
$methods = [];
$history = null;
$errors = [];
try {
    $api = billingClient($aid);
    if ($requested > 0) $invoice = invoiceDetails($api->invoice($requested));
} catch (PanelError $ex) { $errors[] = $ex->getMessage(); }
if (isset($api)) {
    try { $methods = $api->paymentMethods(); }
    catch (PanelError $ex) { $errors[] = 'روش‌های پرداخت • '.$ex->getMessage(); }
    try { $history = $api->transactions($offset); }
    catch (PanelError $ex) { $errors[] = 'تراکنش‌ها • '.$ex->getMessage(); }
}
$currency = $wallet['profile']['currency'];
$recent = query('SELECT invoice FROM invoices WHERE account=? ORDER BY rowid DESC LIMIT 10', [$aid])->fetchAll(PDO::FETCH_COLUMN);
$types = ['manual'=>t('دستی'),'replenishment'=>t('شارژ'),'prolong'=>t('تمدید'),'buy'=>t('خرید'),'order'=>t('سفارش'),'refund'=>t('بازپرداخت'),
    'change_product'=>t('تغییر پلن'),'edit_resources'=>t('تغییر منابع'),'tips'=>t('انعام'),'paid_task'=>t('خدمات'),'buy_gift'=>t('خرید هدیه'),
    'compensation'=>t('جبران خسارت'),'overdraft_comission'=>t('کارمزد بدهی')];
?>
<section class="balance"><?= icon('wallet') ?><b><?= e($wallet['label']) ?></b>
<bdi><?= e($wallet['profile']['email']) ?></bdi>
<b dir="ltr"><?= number_format($wallet['profile']['balance'],2).' '.e($currency) ?></b>
<small><?= t('آخرین موجودی ذخیره‌شده') ?> <bdi dir="ltr"><?= dateText($wallet['synced']) ?></bdi></small>
<form method="post" action="<?= $base ?>"><?= fields('sync',$aid) ?><button class="btn btn-sm"><?= icon('refresh-cw') ?> <?= t('به‌روزرسانی موجودی') ?></button></form></section>
<?php foreach ($errors as $error): ?><div class="notice bad"><?= e(t($error)) ?></div><?php endforeach ?>
<?php if ($invoice): ?>
<section class="box wallet-invoice">
<h2><?= t('فاکتور #') ?><?= $invoice['id'] ?></h2>
<div class="wallet-select"><b dir="ltr"><?= cents($invoice['amount']).' '.e($currency) ?></b>
<span class="badge <?= $invoice['status']==='performed'?'live':'' ?>"><?= e(t(billingStatus($invoice['status']))) ?></span>
<a class="btn" href="<?= $base ?>&amp;invoice=<?= $invoice['id'] ?>"><?= t('بررسی وضعیت') ?></a>
<?php foreach (['payment'=>t('پرداخت'),'receipt'=>t('رسید')] as $key=>$text): if ($url=$invoice[$key]): ?>
<a href="<?= e($url) ?>" class="btn primary" target="_blank" rel="noopener noreferrer"><?= $text ?> <?= t('در') ?> <bdi><?= e(parse_url($url, PHP_URL_HOST)) ?></bdi></a>
<?php endif; endforeach ?></div>
<?php if ($invoice['status']==='created' && !$invoice['payment']): ?>
<p><?= t('لینک مستقیم درگاه در پاسخ قابل شناسایی نبود. فاکتور را در') ?> <a class="wallet-link" target="_blank" rel="noopener noreferrer" href="https://my.aeza.net/"><?= t('حساب Aeza') ?></a> <?= t('بررسی کنید.') ?></p>
<?php endif ?>
</section>
<?php endif ?>
<div class="wallet-grid">
<section class="box">
<?php if (isset($_GET['review']) && $review && $review['expires'] >= time()): ?>
<h2><?= t('تأیید شارژ کیف پول') ?></h2>
<form method="post" action="<?= $base ?>">
<?= fields('invoice',$aid) ?><input type="hidden" name="nonce" value="<?= e($review['nonce']) ?>">
<div class="event"><?= t('حساب') ?> <bdi><?= e($wallet['label']) ?> #<?= $wallet['remote'] ?></bdi></div>
<div class="event"><?= t('مبلغ شارژ') ?> <b dir="ltr"><?= cents($review['amount']).' '.e($review['currency']) ?></b></div>
<div class="event"><?= t('روش') ?> <bdi><?= e($review['method']['name']) ?></bdi> • <?= t('کارمزد') ?> <?= e($review['method']['fee']) ?><?= t('٪') ?></div>
<p><?= t('مبلغ نهایی را پیش از پرداخت در درگاه بررسی کنید.') ?></p>
<div class="wallet-select"><button class="btn primary"><?= t('تأیید و ساخت فاکتور') ?></button><a class="btn" href="<?= $base ?>"><?= t('بازگشت') ?></a></div>
</form>
<?php else: ?>
<h2><?= t('شارژ کیف پول') ?></h2>
<p><?= t('بعد از تأیید، فاکتور در Aeza ساخته می‌شود. برای پرداخت روی لینک درگاه کلیک کنید.') ?></p>
<?php if (!$methods): ?><p><?= t('روش پرداختی برای این حساب در دسترس نیست.') ?></p>
<?php else: ?>
<form method="post" action="<?= $base ?>">
<?= fields('review',$aid) ?><input name="currency" type="hidden" value="<?= e($currency) ?>">
<label for="method"><?= t('روش پرداخت') ?></label>
<select id="method" class="select" name="method" required>
<?php foreach ($methods as $method): ?>
<option value="<?= e($method['slug']) ?>" data-range="<?= t('حداقل') ?> <?= cents($method['min']) ?><?= isset($method['max'])?' '.t('• حداکثر').' '.cents($method['max']):'' ?> <?= e($currency) ?> • <?= t('کارمزد') ?> <?= e($method['fee']) ?><?= t('٪') ?>"><?= e($method['name']) ?></option>
<?php endforeach ?></select><small id="range" aria-live="polite"></small>
<label for="amount"><?= t('مبلغ شارژ (') ?><?= e($currency) ?>)</label>
<input id="amount" class="input" name="amount" dir="ltr" inputmode="decimal" maxlength="13" placeholder="10.00" required>
<button class="btn primary"><?= t('بررسی شارژ') ?> <?= icon('arrow-left') ?></button>
</form>
<?php endif; endif ?>
</section>
<section class="box"><h2><?= t('پیگیری فاکتور') ?></h2>
<form method="get">
<input type="hidden" name="page" value="wallet"><input type="hidden" name="account" value="<?= $aid ?>">
<label for="invoice"><?= t('شماره فاکتور Aeza') ?></label><input id="invoice" name="invoice" inputmode="numeric" pattern="[1-9][0-9]*" maxlength="18" dir="ltr" required class="input">
<button class="btn"><?= t('بررسی وضعیت') ?></button></form>
<?php if ($recent): ?><p><?= t('فاکتورهای اخیر این پنل') ?></p><div class="wallet-select">
<?php foreach ($recent as $number): ?><a class="btn btn-sm" href="<?= $base ?>&amp;invoice=<?= $number ?>">#<?= $number ?></a><?php endforeach ?></div><?php endif ?>
</section></div>
<section class="box"><div class="wallet-select"><h2><?= t('تراکنش‌های حساب') ?></h2><a class="btn btn-sm" href="<?= $base ?>"><?= icon('refresh-cw') ?> <?= t('تازه‌سازی') ?></a></div>
<?php if ($history): ?>
<small><?= t('مبالغ این فهرست به همان واحد گزارش‌شده در API نمایش داده می‌شوند.') ?></small>
<?php foreach ($history['items'] as $tx): ?>
<div class="wallet-row">
<div><b><?= e($types[$tx['type']] ?? $tx['type']) ?></b> #<?= (int)$tx['id'] ?><small><bdi dir="ltr"><?= dateText(strtotime($tx['createdAt']) ?: 0) ?></bdi></small></div>
<div><bdi dir="ltr"><?= e($tx['amount']) ?></bdi><?php if (!empty($tx['bonusAmount'])): ?><small><?= t('اعتبار هدیه') ?> <?= e($tx['bonusAmount']) ?></small><?php endif ?></div>
<span><?= e(t(billingStatus($tx['status']))) ?></span>
<?php if (!empty($tx['invoiceId'])): ?><a class="wallet-link" href="<?= $base ?>&amp;invoice=<?= (int)$tx['invoiceId'] ?>"><?= t('فاکتور #') ?><?= (int)$tx['invoiceId'] ?></a><?php endif ?>
</div>
<?php endforeach ?>
<?php if (!$history['items']): ?><p><?= t('تراکنشی پیدا نشد.') ?></p><?php endif ?>
<div class="wallet-select">
<?php if ($offset): ?><a class="btn" href="<?= $base ?>&amp;offset=<?= max(0,$offset-15) ?>"><?= t('قبلی') ?></a><?php endif ?>
<?php if ($offset+15<$history['total']): ?><a class="btn" href="<?= $base ?>&amp;offset=<?= $offset+15 ?>"><?= t('بعدی') ?></a><?php endif ?>
</div><?php endif ?></section>
