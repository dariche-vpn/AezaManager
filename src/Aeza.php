<?php
declare(strict_types=1);

class PanelError extends RuntimeException {}

final class Aeza
{
    public function __construct(private string $key, private ?Closure $transport = null)
    {
        if (!preg_match('/^[!-~]{1,2048}$/D', $key)) {
            throw new PanelError('کلید API معتبر نیست.');
        }
    }

    private function request(string $path, string $method = 'GET', ?array $body = null): array
    {
        if ($this->transport) {
            [$status, $raw] = ($this->transport)($path, $method, $body, $this->key);
        } else {
            $ch = curl_init('https://my.aeza.net/api/v2' . $path);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'x-api-key: ' . $this->key],
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
            }
            $raw = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        }
        if ($status === 204 && $method === 'POST') return [];
        $expectedStatus = $method === 'POST' && $path === '/billing/invoices' ? 201 : 200;
        if ($status !== $expectedStatus || !is_string($raw)) {
            throw new PanelError(match ($status) {
                401, 403 => 'کلید API یا مجوز دسترسی را بررسی کنید.',
                429 => 'تعداد درخواست‌ها زیاد است. کمی بعد دوباره تلاش کنید.',
                0 => 'پاسخی دریافت نشد. قبل از تکرار عملیات، وضعیت را بررسی کنید.',
                default => "درخواست در Aeza ناموفق بود (HTTP $status).",
            });
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) throw new PanelError('پاسخ Aeza معتبر نیست.');
        return $json;
    }

    public function profile(?int $expected = null): array
    {
        $me = $this->request('/accounts/me');
        $id = $me['id'] ?? null;
        if (!is_int($id) || !is_string($me['email'] ?? null) || !is_numeric($me['balance'] ?? null)
            || !is_string($me['currency'] ?? null)) throw new PanelError('اطلاعات حساب ناقص است.');
        if ($expected !== null && $id !== $expected) throw new PanelError('کلید متعلق به حساب دیگری است.');
        return array_intersect_key($me, array_flip(['id','email','balance','currency','status']));
    }

    public function paymentMethods(): array
    {
        $items = $this->request('/billing/payment-methods')['items'] ?? null;
        if (!is_array($items)) throw new PanelError('پاسخ روش‌های پرداخت معتبر نیست.');
        $methods = [];
        foreach ($items as $item) {
            if (!is_string($item['slug'] ?? null) || !is_string($item['name'] ?? null)
                || !is_numeric($item['fee'] ?? null) || !is_numeric($item['min'] ?? null)
                || (isset($item['max']) && !is_numeric($item['max']))) continue;
            $methods[$item['slug']] = array_intersect_key($item, array_flip(['name','slug','fee','min','max']));
        }
        return $methods;
    }

    public function transactions(int $offset): array
    {
        $page = $this->request("/billing/transactions?limit=15&offset=$offset");
        if (!is_array($page['items'] ?? null) || !is_int($page['total'] ?? null)) {
            throw new PanelError('فهرست تراکنش‌ها معتبر نیست.');
        }
        return $page;
    }

    public function invoice(int $id): array
    {
        $invoice = $this->request("/billing/invoices/$id");
        if (($invoice['id'] ?? null) !== $id) throw new PanelError('شناسهٔ فاکتور تطابق ندارد.');
        return $invoice;
    }

    public function createInvoice(string $method, int $amount): array
    {
        $invoice = $this->request('/billing/invoices', 'POST', compact('method','amount'));
        if (!is_int($invoice['id'] ?? null) || $invoice['id'] < 1) throw new PanelError('شناسهٔ فاکتور دریافت نشد.');
        return $invoice;
    }

    public function snapshot(?int $expected = null): array
    {
        $me = $this->profile($expected);
        $id = $me['id'];
        $services = [];
        do {
            $offset = count($services);
            $page = $this->request("/services?limit=50&offset=$offset");
            if (!is_array($page['items'] ?? null) || !is_int($page['total'] ?? null)) {
                throw new PanelError('فهرست سرویس‌ها معتبر نیست.');
            }
            foreach ($page['items'] as $s) {
                if (!is_int($s['id'] ?? null) || !is_string($s['status'] ?? null) || isset($services[$s['id']])
                    || !is_string($s['name'] ?? null) || !is_string($s['productName'] ?? null)
                    || !is_string($s['expiresAt'] ?? null) || !is_bool($s['autoProlong'] ?? null)) {
                    throw new PanelError('فهرست سرویس‌ها تغییر کرده یا ناقص است. دوباره تلاش کنید.');
                }
                $s['ip'] = is_string($s['ip'] ?? null) ? $s['ip'] : '';
                $item = array_intersect_key($s, array_flip(['id','name','ip','status','productName','expiresAt','autoProlong','capabilities']));
                $item['busy'] = !empty($s['currentTask']);
                $services[$s['id']] = $item;
            }
            if (count($services) === $offset && $offset < $page['total']) throw new PanelError('فهرست سرویس‌ها ناقص است.');
        } while (count($services) < $page['total']);
        return [$id, array_intersect_key($me, array_flip(['email','balance','currency','status'])), array_values($services)];
    }

    public static function actions(array $service): array
    {
        if ($service['busy'] ?? false) return [];
        $caps = (array)($service['capabilities'] ?? []);
        $ctl = in_array('ctl', $caps, true);
        $actions = [];
        if ($service['status'] === 'active') {
            if ($ctl || in_array('ctl.restart', $caps, true)) $actions['restart'] = 'ری‌استارت';
            if ($ctl) $actions['suspend'] = 'توقف';
        } elseif ($service['status'] === 'suspended' && $ctl) {
            $actions['resume'] = 'راه‌اندازی';
        }
        return $actions;
    }

    public function control(array $service, string $action): void
    {
        if (!isset(self::actions($service)[$action])) throw new PanelError('این فرمان برای سرویس فعال نیست.');
        $this->request('/services/' . (int)$service['id'] . '/ctl/' . $action, 'POST',
            $action === 'resume' ? null : ['force' => false]);
    }
}
