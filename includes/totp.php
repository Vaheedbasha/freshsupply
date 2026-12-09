<?php
/**
 * FreshSupply - includes/totp.php
 * Time-based one-time passwords (RFC 6238) for admin two-factor sign-in.
 * Works with Google Authenticator, Microsoft Authenticator, Authy, 1Password etc.
 */

const FS_B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function fs_totp_new_secret(int $bytes = 20): string {
    $raw = random_bytes($bytes); $bits = ''; $out = '';
    foreach (str_split($raw) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $chunk) $out .= FS_B32[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function fs_base32_decode(string $s): string {
    $s = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $s)); $bits = '';
    foreach (str_split($s) as $c) $bits .= str_pad(decbin((int)strpos(FS_B32, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function fs_totp_code(string $secret, ?int $time = null, int $step = 30, int $digits = 6): string {
    $counter = intdiv($time ?? time(), $step);
    $hash = hash_hmac('sha1', pack('J', $counter), fs_base32_decode($secret), true);
    $o = ord($hash[19]) & 0x0F;
    $bin = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string)($bin % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
}

/** Accepts the current code and one step either side (clock drift). */
function fs_totp_verify(string $secret, string $code, int $window = 1): bool {
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $now = time(); $ok = false;
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(fs_totp_code($secret, $now + $i * 30), $code)) $ok = true;
    }
    return $ok;
}

function fs_totp_uri(string $secret, string $account, string $issuer = 'FreshSupply'): string {
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
}
