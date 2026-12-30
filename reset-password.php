<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--reset') exit(1);
require __DIR__.'/src/store.php';
if (!is_file("$dir/master.key") || !is_file("$dir/admin.hash")) {
    exit("Restore the existing installation first.\n");
}
$password = bin2hex(random_bytes(16));
$hash = password_hash($password, PASSWORD_DEFAULT);
if (file_put_contents("$dir/admin.hash", $hash, LOCK_EX) !== strlen($hash)) {
    throw new RuntimeException('Unable to save the password hash.');
}
echo "Save this new admin password securely: $password\n";
