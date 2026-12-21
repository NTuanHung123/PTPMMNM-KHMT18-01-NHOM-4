<?php
declare(strict_types=1);

namespace App;

require_once __DIR__ . '/UserStore.php';

class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('dainam_waste_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function store(array $config): UserStore
    {
        $store = new UserStore($config);
        $store->ensureDefaultAdmin();
        return $store;
    }

    public static function token(): string
    {
        self::startSession();
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function validToken(?string $token): bool
    {
        self::startSession();
        return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals((string) $_SESSION['csrf_token'], $token);
    }

    public static function login(UserStore $store, string $email, string $password): ?array
    {
        self::startSession();
        $user = $store->authenticate($email, $password);
        if ($user === null) {
            return null;
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        return $user;
    }

    public static function user(UserStore $store): ?array
    {
        self::startSession();
        $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
        return $id === false || $id === null ? null : $store->findById((int) $id);
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}
