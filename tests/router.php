<?php
if (PHP_SAPI !== 'cli-server' || !getenv('AEZA_DATA')) exit;
if (parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) !== '/') return false;
$billingTransport = function($path,$method,$body,$key) {
    $id = match ($key) { 'test-key-1'=>1, 'test-key-2'=>2 };
    $invoice = ['id'=>78,'amount'=>1050,'status'=>'created','payload'=>['paymentUrl'=>'https://pay.example.org/preview']];
    if ($method==='POST') {
        if ($path!=='/billing/invoices' || $body!==['method'=>'test:pay','amount'=>1050] || $id!==2) return [400,''];
        file_put_contents(getenv('AEZA_DATA').'/calls','1',FILE_APPEND);
        return [201,json_encode($invoice)];
    }
    $data = match($path) {
        '/accounts/me'=>['id'=>$id,'email'=>'test@example.org','currency'=>$id===2?'EUR':'USD','balance'=>30],
        '/billing/payment-methods'=>['items'=>[['name'=>'Test Pay','slug'=>'test:pay','fee'=>2,'min'=>100,'max'=>10000]]],
        '/billing/transactions?limit=15&offset=0'=>['total'=>1,'items'=>[['id'=>12,'amount'=>1050,'type'=>'replenishment',
            'createdAt'=>date('c'),'status'=>'performed','invoiceId'=>50]]],
        '/billing/invoices/78'=>array_replace($invoice,['status'=>'performed','receiptUrl'=>'https://pay.example.org/receipt']),
        default=>null,
    };
    return $data ? [200,json_encode($data)] : [404,''];
};
require dirname(__DIR__).'/public/index.php';
