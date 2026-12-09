<?php
/**
 * FreshSupply — Simple PHPMailer autoloader
 * 
 * Loads PHPMailer classes manually since Composer may not be available.
 * If Composer is installed and vendor/autoload.php exists, use that instead.
 */

// If Composer autoload exists, use it
$composerAutoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
    return;
}

// Manual autoload for PHPMailer
spl_autoload_register(function (string $class): void {
    $prefix = 'PHPMailer\\PHPMailer\\';
    $baseDir = dirname(__DIR__) . '/vendor/phpmailer/phpmailer/src/';

    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});
