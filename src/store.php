<?php
declare(strict_types=1);
require_once __DIR__.'/Aeza.php';

umask(0077);
$dir = getenv('AEZA_DATA') ?: dirname(__DIR__).'/storage';
if (!is_dir($dir)) mkdir($dir, 0700, true);
$db = new PDO("sqlite:$dir/panel.sqlite", null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec('PRAGMA busy_timeout=5000;
PRAGMA foreign_keys=ON;
CREATE TABLE IF NOT EXISTS accounts (
 id INTEGER PRIMARY KEY AUTOINCREMENT, remote INTEGER UNIQUE NOT NULL, label TEXT NOT NULL,
 secret TEXT NOT NULL, snapshot TEXT NOT NULL, synced INTEGER NOT NULL, error TEXT, revision INTEGER DEFAULT 0
);
CREATE TABLE IF NOT EXISTS preferences (
 id INTEGER PRIMARY KEY CHECK(id=1), language TEXT NOT NULL, theme TEXT NOT NULL, calendar TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS attempts (ip TEXT, ts INTEGER);
CREATE TABLE IF NOT EXISTS invoices (
 account INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,
 invoice INTEGER NOT NULL, PRIMARY KEY(account,invoice)
);
CREATE TABLE IF NOT EXISTS events (ts INTEGER, label TEXT, message TEXT);');

function query(string $sql, array $params = []): PDOStatement
{
    global $db;
    $q = $db->prepare($sql);
    $q->execute($params);
    return $q;
}

function secret(string $value, bool $open = false): string
{
    global $dir;
    $key = file_get_contents("$dir/master.key");
    if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new RuntimeException();
    if (!$open) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce.sodium_crypto_secretbox($value, $nonce, $key));
    }
    $data = base64_decode($value, true);
    $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    return sodium_crypto_secretbox_open(substr($data, $size), substr($data, 0, $size), $key)
        ?: throw new PanelError('کلید رمزگشایی حساب صحیح نیست.');
}

function eventLog(string $label, string $message): void
{
    query('INSERT INTO events VALUES(?,?,?)', [time(), $label, $message]);
}

function saveSnapshot(?array $account, string $label, string $key, array $snapshot): void
{
    [$remote, $profile, $services] = $snapshot;
    $data = [$label, secret($key), json_encode([$profile, $services], JSON_THROW_ON_ERROR), time()];
    if (!$account) {
        $q = query('INSERT INTO accounts(label,secret,snapshot,synced,remote) VALUES(?,?,?,?,?) ON CONFLICT(remote) DO NOTHING', [...$data, $remote]);
        if (!$q->rowCount()) throw new PanelError('این حساب قبلاً اضافه شده است.');
    } else {
        $q = query('UPDATE accounts SET label=?,secret=?,snapshot=?,synced=?,error=NULL,revision=revision+1 WHERE id=? AND revision=?',
            [...$data, $account['id'], $account['revision']]);
        if (!$q->rowCount()) throw new PanelError('حساب تغییر کرده است. صفحه را تازه کنید.');
    }
}
