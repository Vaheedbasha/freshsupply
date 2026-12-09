<?php
/**
 * FreshSupply — seed.php
 * Creates default public user when missing (DB unchanged).
 */
require_once __DIR__ . '/config.php';

function ensureDefaultUsers(): void {
    try {
        require_once BASEPATH . '/includes/db.php';
        $pdo = db();

        $stmt = $pdo->prepare('SELECT id FROM public_users WHERE email = ? LIMIT 1');
        $stmt->execute([DEFAULT_PUBLIC_EMAIL]);
        if (!$stmt->fetch()) {
            $hash = password_hash(DEFAULT_PUBLIC_PASSWORD, PASSWORD_BCRYPT);
            $pdo->prepare(
                'INSERT INTO public_users (name, email, phone, password, email_verified, is_active)
                 VALUES (?, ?, ?, ?, 1, 1)'
            )->execute([
                DEFAULT_PUBLIC_NAME,
                DEFAULT_PUBLIC_EMAIL,
                DEFAULT_PUBLIC_PHONE,
                $hash,
            ]);
        }
    } catch (Exception $e) {
        // DB unavailable — skip silently (guest mode still works)
    }
}
