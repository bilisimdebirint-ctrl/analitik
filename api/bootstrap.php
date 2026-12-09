<?php
declare(strict_types=1);
session_name('ANALYTICS_SESSION');
session_start();

if (PHP_SESSION_ACTIVE === session_status()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

final class Database {
    private static ?PDO $pdo = null;

    public static function connect(): PDO {
        if (self::$pdo) return self::$pdo;

        $dsn = 'mysql:host=' . ($_ENV['DB_HOST'] ?? '127.0.0.1') . ';dbname=' . ($_ENV['DB_NAME'] ?? 'analytics') . ';charset=utf8mb4';
        self::$pdo = new PDO($dsn, $_ENV['DB_USER'] ?? 'root', $_ENV['DB_PASS'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return self::$pdo;
    }
}

function envValue(string $name, ?string $default = null): ?string {
    $value = $_ENV[$name] ?? getenv($name);
    return $value === false || $value === null || $value === '' ? $default : (string)$value;
}

function jsonResponse(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clientIp(): string {
    // Trust proxy headers only when explicitly configured and from a trusted proxy.
    $trusted = array_filter(array_map('trim', explode(',', envValue('TRUSTED_PROXY_IPS', '') ?? '')));
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($trusted && in_array($remote, $trusted, true)) {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        $first = trim(explode(',', $forwarded)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) return $first;
    }
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

function ipHash(string $ip): string {
    $salt = envValue('IP_HASH_SALT', 'change-this-secret');
    return hash_hmac('sha256', $ip, $salt);
}

function isValidUuid(string $value): bool {
    return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value);
}

function requireDashboardAuth(): void {
    if (($_SESSION['analytics_authenticated'] ?? false) !== true) {
        jsonResponse(['error' => 'Authentication required'], 401);
    }
}

function requireCsrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        jsonResponse(['error' => 'Invalid CSRF token'], 403);
    }
}
