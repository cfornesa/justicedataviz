<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 1) {
    fwrite(STDERR, "Read the password from standard input only.\n");
    exit(1);
}
$terminal = stream_isatty(STDIN);
if ($terminal) {
    exec('stty -echo', $unused, $status);
    if ($status !== 0) {
        fwrite(STDERR, "Unable to disable terminal echo. Use standard input from a pipe.\n");
        exit(1);
    }
}
try {
    $password = stream_get_contents(STDIN);
} finally {
    if ($terminal) {
        exec('stty echo');
    }
}
if ($password === false || rtrim($password, "\r\n") === '') {
    fwrite(STDERR, "A password is required.\n");
    exit(1);
}
$password = rtrim($password, "\r\n");
try {
    echo password_hash($password, PASSWORD_DEFAULT) . "\n";
} catch (Throwable) {
    fwrite(STDERR, "Unable to hash password.\n");
    exit(1);
}
