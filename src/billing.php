<?php
declare(strict_types=1);

function billingClient(int $id): Aeza
{
    global $billingTransport;
    $key = query('SELECT secret FROM accounts WHERE id=?', [$id])->fetchColumn();
    if (!$key) throw new PanelError('حساب پیدا نشد.');
    return new Aeza(secret($key, true), $billingTransport ?? null);
}

function minorAmount(string $input): int
{
    $input = strtr($input, array_combine(mb_str_split('۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩٫'), str_split('01234567890123456789.')));
    if (!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', $input, $parts)) {
        throw new PanelError('مبلغ را با حداکثر دو رقم اعشار وارد کنید.');
    }
    $amount = (int)$parts[1] * 100 + (int)str_pad($parts[2] ?? '', 2, '0');
    if ($amount < 1) throw new PanelError('مبلغ باید بیشتر از صفر باشد.');
    return $amount;
}

function cents(int|float $value): string
{
    return number_format($value / 100, 2, '.', ',');
}

function safePaymentLink(mixed $url): ?string
{
    if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')) return null;
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) return null;
    return $url;
}

function invoiceDetails(array $invoice): array
{
    if (!is_numeric($invoice['amount'] ?? null) || !is_string($invoice['status'] ?? null)) {
        throw new PanelError('اطلاعات فاکتور ناقص است.');
    }
    $url = null;
    if ($invoice['status'] === 'created') {
        $payload = $invoice['payload'] ?? [];
        foreach (['paymentUrl','confirmationUrl','redirectUrl','payUrl','payment_url','confirmation_url','url','link'] as $name) {
            $url = safePaymentLink($payload[$name] ?? null);
            if ($url) break;
        }
    }
    return [
        'id'=>$invoice['id'], 'amount'=>$invoice['amount'], 'status'=>$invoice['status'],
        'payment'=>$url, 'receipt'=>safePaymentLink($invoice['receiptUrl'] ?? null),
    ];
}

function billingAction(string $op): string
{
    $id = (int)field('account');
    $account = query('SELECT remote,label FROM accounts WHERE id=?', [$id])->fetch();
    if (!$account) throw new PanelError('حساب پیدا نشد.');
    $api = billingClient($id);
    if ($op === 'review') {
        $amount = minorAmount(field('amount'));
        $profile = $api->profile($account['remote']);
        if ($profile['currency'] !== field('currency')) throw new PanelError('ارز حساب تغییر کرده است.');
        $method = $api->paymentMethods()[field('method')] ?? throw new PanelError('روش پرداخت در دسترس نیست.');
        if ($amount < $method['min'] || (isset($method['max']) && $amount > $method['max'])) {
            throw new PanelError('مبلغ خارج از محدودهٔ مجاز این روش پرداخت است.');
        }
        $_SESSION['review'][$id] = [
            'amount'=>$amount, 'currency'=>$profile['currency'], 'method'=>$method,
            'nonce'=>bin2hex(random_bytes(24)), 'expires'=>time()+300,
        ];
        return 'اطلاعات شارژ را بررسی و تأیید کنید.';
    }
    $review = $_SESSION['review'][$id] ?? null;
    if (!$review || $review['expires'] < time() || !hash_equals($review['nonce'], field('nonce'))) {
        throw new PanelError('درخواست منقضی یا قبلاً ارسال شده است. ابتدا تراکنش‌ها را بررسی کنید.');
    }
    unset($_SESSION['review'][$id]);
    $profile = $api->profile($account['remote']);
    $slug = $review['method']['slug'];
    if ($profile['currency'] !== $review['currency'] || ($api->paymentMethods()[$slug] ?? null) != $review['method']) {
        throw new PanelError('شرایط پرداخت تغییر کرده است. مبلغ و روش را دوباره بررسی کنید.');
    }
    try {
        $invoice = $api->createInvoice($slug, $review['amount']);
        query('INSERT OR IGNORE INTO invoices(account,invoice) VALUES(?,?)', [$id, $invoice['id']]);
        eventLog($account['label'], 'ایجاد فاکتور شارژ #'.$invoice['id']);
        $_SESSION['newInvoice'][$id] = invoiceDetails($invoice);
    } catch (Throwable $e) {
        $reason = $e instanceof PanelError ? $e->getMessage() : 'ثبت نتیجهٔ فاکتور ناموفق بود.';
        throw new PanelError($reason.' پیش از تکرار، تراکنش‌ها را در Aeza بررسی کنید.');
    }
    return 'فاکتور ایجاد شد. وضعیت پرداخت را در جزئیات فاکتور بررسی کنید.';
}

function billingStatus(string $status): string
{
    return ['created'=>'در انتظار پرداخت','performed'=>'انجام‌شده','cancelled'=>'لغوشده',
        'admin_required'=>'نیازمند بررسی','failed'=>'ناموفق'][$status] ?? $status;
}
