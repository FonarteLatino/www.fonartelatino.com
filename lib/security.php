<?php

function fonarte_security_start_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function fonarte_security_abort(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    exit;
}

function fonarte_require_panel_session(): void
{
    fonarte_security_start_session();

    $username = $_SESSION['MM_Username_Panel'] ?? null;
    if (
        !is_string($username)
        || trim($username) === ''
        || !isset($_SESSION['USUARIO'])
        || !is_array($_SESSION['USUARIO'])
    ) {
        fonarte_security_abort(401, 'Se requiere una sesión administrativa.');
    }
}

function fonarte_require_panel_level(int $level): void
{
    fonarte_require_panel_session();

    if ((int) ($_SESSION['USUARIO']['nivel'] ?? 0) !== $level) {
        fonarte_security_abort(403, 'No tienes permiso para realizar esta operación.');
    }
}

function fonarte_require_customer_session(): void
{
    fonarte_security_start_session();

    $username = $_SESSION['MM_Username_Ecommerce'] ?? null;
    $user = $_SESSION['USUARIO_ECOMMERCE'] ?? null;
    if (
        !is_string($username)
        || trim($username) === ''
        || !is_array($user)
        || filter_var($user['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
    ) {
        fonarte_security_abort(401, 'Se requiere una sesión de cliente.');
    }
}

function fonarte_require_get_post_with_csrf(): void
{
    fonarte_security_start_session();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        fonarte_security_abort(405, 'Método HTTP no permitido.');
    }

    if ($method !== 'POST') {
        return;
    }

    $expected = $_SESSION['fonarte_csrf_token'] ?? null;
    $provided = $_POST['_csrf_token'] ?? null;
    if (
        !is_string($expected)
        || $expected === ''
        || !is_string($provided)
        || !hash_equals($expected, $provided)
    ) {
        fonarte_security_abort(403, 'Token de seguridad inválido o vencido.');
    }
}

function fonarte_require_get(): void
{
    fonarte_security_start_session();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        fonarte_security_abort(405, 'Método HTTP no permitido.');
    }
}

function fonarte_csrf_field(): string
{
    fonarte_security_start_session();
    if (
        !isset($_SESSION['fonarte_csrf_token'])
        || !is_string($_SESSION['fonarte_csrf_token'])
        || $_SESSION['fonarte_csrf_token'] === ''
    ) {
        $_SESSION['fonarte_csrf_token'] = bin2hex(random_bytes(32));
    }

    return '<input type="hidden" name="_csrf_token" value="'
        . htmlspecialchars($_SESSION['fonarte_csrf_token'], ENT_QUOTES, 'UTF-8')
        . '">';
}
