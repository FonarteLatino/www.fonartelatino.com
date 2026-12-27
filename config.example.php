<?php
/**
 * Plantilla de configuración local por ambiente (copiar a config.local.php).
 *
 * El archivo config.local.php está ignorado en .gitignore para que cada
 * ambiente (local, develop, test, producción) conserve sus propios valores
 * sin provocar conflictos ni filtraciones al hacer merge entre ramas.
 */

return [
    // Opcional: fija una URL o prefijo base explícito (ej. 'https://test.fonartelatino.com/'
    // o '/www.fonartelatino.com/'). Déjalo vacío para detección automática.
    'app_url' => '',
];
