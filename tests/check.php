<?php
declare(strict_types=1);
$dir = sys_get_temp_dir().'/aeza-test-'.bin2hex(random_bytes(6));
putenv('AEZA_DATA='.$dir);
require dirname(__DIR__).'/src/store.php';
$password = bin2hex(random_bytes(16));
file_put_contents("$dir/master.key", random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
file_put_contents("$dir/admin.hash", password_hash($password, PASSWORD_DEFAULT));
file_put_contents("$dir/initial-password.txt", $password);
echo "Test password saved in $dir/initial-password.txt\n";
require dirname(__DIR__).'/src/billing.php';
require dirname(__DIR__).'/src/locale.php';
date_default_timezone_set('Asia/Tehran');
$preferences = preferences();
check($preferences === ['language'=>'fa','theme'=>'light','calendar'=>'persian']);
if (class_exists(IntlDateFormatter::class)) {
    check(dateText(strtotime('2025-03-20 23:59'))==='۱۴۰۳/۱۲/۳۰ • ۲۳:۵۹');
    check(dateText(strtotime('2025-03-21 00:00'))==='۱۴۰۴/۰۱/۰۱ • ۰۰:۰۰');
}
try { savePreferences('en','invalid','gregory'); check(false); } catch (PanelError) {}
check(preferences()===$preferences);
check(minorAmount('۰٫۰۱')===1 && minorAmount('123.4')===12340);
foreach (['javascript:alert(0)','http://example.org','https://user@evil.example','data:text/html,test'] as $url) {
    check(safePaymentLink($url)===null);
}

function check(bool $passed): void {
    if (!$passed) throw new Exception('Failed at '.debug_backtrace()[0]['line']);
}

$posts = [];
foreach ([1,2] as $i) {
    $key = 'test-key-'.$i;
    $api = new Aeza($key, function($path,$method,$body,$token) use ($i,$key,&$posts) {
        check($token === $key);
        if ($method === 'POST') {
            $posts[] = [$path,$body];
            return [204,''];
        }
        if ($path === '/accounts/me') return [200,json_encode(['id'=>$i,'email'=>"user$i@example.org",'balance'=>15*$i,'currency'=>$i===1?'USD':'EUR'])];
        $id = match ($path) {
            '/services?limit=50&offset=0'=>10*$i,
            '/services?limit=50&offset=1'=>10*$i+1,
        };
        $service = ['id'=>$id,'name'=>"node-$id",'status'=>$id%2?'suspended':'active','ip'=>"192.0.2.$id",
            'expiresAt'=>date('c',time()+86400*$id/2),'productName'=>'SWE-PROMO','autoProlong'=>false,
            'payload'=>['sensitive'=>'discard-this'],'capabilities'=>['ctl','ctl.restart']];
        return [200,json_encode(['items'=>[$service],'total'=>2])];
    });
    $snapshot = $api->snapshot();
    check(count($snapshot[2])===2);
    saveSnapshot(null, "حساب $i", $key, $snapshot);
    $row = query('SELECT * FROM accounts WHERE remote=?',[$i])->fetch();
    check(!str_contains($row['snapshot'],'discard-this'));
    check($row['secret']!==$key && secret($row['secret'],true)===$key);
    try { saveSnapshot(null,'duplicate',$key,$snapshot); check(false); } catch (PanelError) {}
    try { $api->snapshot(999); check(false); } catch (PanelError) {}
    try { $api->control($snapshot[2][1],'restart'); check(false); } catch (PanelError) {}
    $api->control($snapshot[2][0],'restart');
    $api->control($snapshot[2][0],'suspend');
    $api->control($snapshot[2][1],'resume');
}
check(count($posts)===6 && $posts[0]===['/services/10/ctl/restart',['force'=>false]]
    && $posts[1]===['/services/10/ctl/suspend',['force'=>false]] && $posts[2]===['/services/11/ctl/resume',null]);
try { new Aeza("key\r\nheader"); check(false); } catch (PanelError) {}
echo "Checks passed\n";
