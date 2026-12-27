<?php

/**
 * Prefijo de la aplicación para enlaces internos y assets.
 *
 * Calcula automáticamente la ruta raíz del proyecto respecto al DocumentRoot
 * del servidor web (p. ej. "/www.fonartelatino.com/" en XAMPP local o "/" en
 * test/producción), evitando fijar "localhost" o dominios en el código.
 *
 * Para forzar un prefijo o URL por ambiente fuera de Git, definir la variable
 * de entorno APP_URL o crear config.local.php (ignorado en .gitignore) a
 * partir de config.example.php.
 */
if (!function_exists('obtenerRutaAbsoluta')) {
    function obtenerRutaAbsoluta(): string
    {
        $appUrl = getenv('APP_URL');
        if (is_string($appUrl) && trim($appUrl) !== '') {
            return rtrim(trim($appUrl), '/') . '/';
        }

        $localConfigPath = __DIR__ . '/config.local.php';
        if (is_file($localConfigPath)) {
            $localConfig = include $localConfigPath;
            if (is_array($localConfig) && !empty($localConfig['app_url'])) {
                return rtrim(trim((string)$localConfig['app_url']), '/') . '/';
            }
        }

        $docRootRaw = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $docRootReal = $docRootRaw !== '' ? realpath($docRootRaw) : false;
        $appRootReal = realpath(__DIR__);

        if ($docRootReal !== false && $appRootReal !== false) {
            $docRootNorm = rtrim(str_replace('\\', '/', $docRootReal), '/');
            $appRootNorm = rtrim(str_replace('\\', '/', $appRootReal), '/');

            $coincide = PHP_OS_FAMILY === 'Windows'
                ? stripos($appRootNorm, $docRootNorm) === 0
                : strpos($appRootNorm, $docRootNorm) === 0;

            if ($coincide) {
                $resto = substr($appRootNorm, strlen($docRootNorm));
                if ($resto === '' || $resto === false) {
                    return '/';
                }
                if ($resto[0] === '/') {
                    $rel = trim($resto, '/');
                    return $rel === '' ? '/' : '/' . $rel . '/';
                }
            }
        }

        // Respaldo si DOCUMENT_ROOT no coincide (p. ej. Alias de Apache o CLI)
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
        $rutaBase = rtrim(dirname($scriptName), '/.');
        return $rutaBase === '' ? '/' : $rutaBase . '/';
    }
}

$ruta_absoluta = obtenerRutaAbsoluta();
