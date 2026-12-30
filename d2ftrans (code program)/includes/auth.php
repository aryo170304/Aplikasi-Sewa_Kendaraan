<?php

declare(strict_types=1);

function startAppSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function bearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
        return trim($matches[1]);
    }
    startAppSession();
    if (!empty($_SESSION['d2f_token']) && is_string($_SESSION['d2f_token'])) {
        return $_SESSION['d2f_token'];
    }
    return null;
}

function findUserByToken(PDO $pdo, ?string $token): ?array
{
    if (!$token) {
        return null;
    }

    $query = $pdo->prepare(
        'SELECT users.id, users.name, users.email, users.phone, users.role
         FROM user_sessions
         JOIN users ON users.id = user_sessions.user_id
         WHERE user_sessions.token_hash = ? AND user_sessions.expires_at > NOW()'
    );
    $query->execute([hash('sha256', $token)]);
    $user = $query->fetch();

    return $user ?: null;
}

function currentUser(PDO $pdo, bool $adminOnly = false): array
{
    $token = bearerToken();
    if (!$token) {
        respondJson(401, ['message' => 'Silakan login terlebih dahulu.']);
    }

    $user = findUserByToken($pdo, $token);
    if (!$user) {
        respondJson(401, ['message' => 'Sesi telah berakhir. Silakan login kembali.']);
    }
    if ($adminOnly && $user['role'] !== 'admin') {
        respondJson(403, ['message' => 'Fitur ini hanya dapat digunakan admin.']);
    }
    return $user;
}
