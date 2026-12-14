<?php
declare(strict_types=1);

use App\Service\RateLimiter;

return [
    'hit() erlaubt genau $max Treffer im Fenster, danach false' => function (): void {
        $pdo = test_pdo();
        $limiter = new RateLimiter($pdo);

        assert_true($limiter->hit('anmeldung', 3, 60), '1. Treffer');
        assert_true($limiter->hit('anmeldung', 3, 60), '2. Treffer');
        assert_true($limiter->hit('anmeldung', 3, 60), '3. Treffer');
        assert_same(false, $limiter->hit('anmeldung', 3, 60), '4. Treffer über Limit');
        assert_same('3', (string) $pdo->query("SELECT hits FROM rate_limits WHERE rl_key = 'anmeldung'")->fetchColumn());
    },
    'Verschiedene Schlüssel zählen getrennt' => function (): void {
        $pdo = test_pdo();
        $limiter = new RateLimiter($pdo);

        assert_true($limiter->hit('login:a', 1, 60));
        assert_true($limiter->hit('login:b', 1, 60), 'anderer Schlüssel bleibt frei');
        assert_same(false, $limiter->hit('login:a', 1, 60));
        assert_same(false, $limiter->hit('login:b', 1, 60));
    },
    'reset() setzt den Zähler zurück' => function (): void {
        $pdo = test_pdo();
        $limiter = new RateLimiter($pdo);

        $limiter->hit('anmeldung', 2, 60);
        $limiter->hit('anmeldung', 2, 60);
        assert_same(false, $limiter->hit('anmeldung', 2, 60));

        $limiter->reset('anmeldung');
        assert_true($limiter->hit('anmeldung', 2, 60), 'nach reset wieder erlaubt');
    },
    'Abgelaufenes Fenster setzt den Zähler zurück (window_start in die Vergangenheit)' => function (): void {
        $pdo = test_pdo();
        $limiter = new RateLimiter($pdo);

        $limiter->hit('anmeldung', 2, 60);
        $limiter->hit('anmeldung', 2, 60);
        assert_same(false, $limiter->hit('anmeldung', 2, 60));

        $pdo->prepare('UPDATE rate_limits SET window_start = ? WHERE rl_key = ?')
            ->execute([date('Y-m-d H:i:s', time() - 60 - 120), 'anmeldung']);

        assert_true($limiter->hit('anmeldung', 2, 60), 'neues Fenster startet');
        assert_same(1, (int) $pdo->query("SELECT hits FROM rate_limits WHERE rl_key = 'anmeldung'")->fetchColumn());
    },
    'Schlüssel länger als 191 Zeichen werden gekürzt (hit() und reset() treffen denselben Eintrag)' => function (): void {
        $pdo = test_pdo();
        $limiter = new RateLimiter($pdo);
        $longKey = str_repeat('x', 300);

        $limiter->hit($longKey, 2, 60);
        $limiter->hit($longKey, 2, 60);
        assert_same(false, $limiter->hit($longKey, 2, 60));

        $stored = (string) $pdo->query("SELECT rl_key FROM rate_limits WHERE hits = 2")->fetchColumn();
        assert_same(191, strlen($stored), 'Eintrag ist auf 191 Zeichen gekürzt');
        assert_same(substr($longKey, 0, 191), $stored);

        $limiter->reset($longKey);
        assert_true($limiter->hit($longKey, 2, 60), 'reset() mit langem Schlüssel wirkt auf denselben Eintrag');
        assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM rate_limits WHERE rl_key = ' . $pdo->quote($stored))->fetchColumn());
    },
    'clientKey(): Scope-Präfix, keine Klartext-IP, stabil pro IP' => function (): void {
        $hadRemoteAddr = array_key_exists('REMOTE_ADDR', $_SERVER);
        $oldRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;

        try {
            $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
            $key = RateLimiter::clientKey('login');
            assert_true(str_starts_with($key, 'login:'), 'Scope-Präfix vorhanden');
            assert_true(!str_contains($key, '203.0.113.10'), 'IP nicht im Klartext');

            $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
            assert_same($key, RateLimiter::clientKey('login'), 'gleiche IP ergibt gleichen Schlüssel');

            $_SERVER['REMOTE_ADDR'] = '198.51.100.23';
            assert_true(RateLimiter::clientKey('login') !== $key, 'andere IP ergibt anderen Schlüssel');
            assert_true(str_starts_with(RateLimiter::clientKey('anmeldung'), 'anmeldung:'), 'anderer Scope');
        } finally {
            if ($hadRemoteAddr) {
                $_SERVER['REMOTE_ADDR'] = $oldRemoteAddr;
            } else {
                unset($_SERVER['REMOTE_ADDR']);
            }
        }
    },
];
