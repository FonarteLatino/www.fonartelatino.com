# Changelog — Fonarte Latino
Todos los cambios notables en este proyecto serán documentados en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.0.0/).

## [Unreleased] - 2026-12-27

### Agregado
- `auditoria_tecnica/.htaccess` con `Require all denied` / `Deny from all` para bloquear acceso HTTP directo a los documentos de auditoría y planes.
- `config.example.php` como plantilla para overrides locales (`config.local.php`, ignorado por `.gitignore`) sin ensuciar los merges entre ramas.

### Cambiado
- **Rutas agnósticas al ambiente (`rutas_absolutas.php` y `pie.php`):** Reemplazado el cálculo dependiente de `dirname($_SERVER['SCRIPT_NAME'])` por `obtenerRutaAbsoluta()` basado en `DOCUMENT_ROOT` vs `__DIR__` (soporta raíz de dominio `/`, subcarpeta de XAMPP `/www.fonartelatino.com/`, subdirectorios como `firelink/` y overrides opcionales vía `APP_URL` o `config.local.php`). En `pie.php`, movido `include_once("rutas_absolutas.php")` al inicio antes de usar `$ruta_absoluta` en el `<footer>`.
- **Aislamiento y homologación documental:** Movidos `implementation_plan.md` (ahora v3.1) y `DICTAMEN_TECNICO.md` desde la raíz del proyecto hacia `auditoria_tecnica/`, quedando homologados entre sí y con el paquete `auditoria_tecnica/plan_php8/` (tabla de equivalencias de fases/tareas `T-001`–`T-045`, rutas actualizadas y estado de avance tras el Paso 0).

## [2.0.0] - 2026-12-02

### Agregado
- `composer.json` con dependencia `phpmailer/phpmailer` (`^6.9`, instalada v6.12.0 en `vendor/`) para compatibilidad con PHP 8.
- Centralizador de envío de correo `lib/mailer.php` (`obtenerConfiguracionSmtp()` y `enviarCorreo()`) usando `PHPMailer\PHPMailer\PHPMailer` con manejo de excepciones y validación de direcciones.

### Cambiado
- **Paso 0.5 (PHPMailer 5.2.16 → 6.x):** Migrados los 14 archivos de envío de correo (`email_comentario_enviado.php`, `email_comentario_recibido.php`, `email_prueba.php`, `email_respaldo.php`, `mail_compra_deposito_bancario.php`, `mail_confirmacion_compra.php`, `mail_confirmacion_compra_respaldo.php`, `mail_confirmacion_compra_resto_mundo.php`, `mail_confirmacion_pago.php`, `mail_confirmacion_pago_2.php`, `mail_gracias_registro.php`, `mail_gracias_registro_respaldo.php`, `mail_nuevo_pedido_admin.php` y `prueba.php`) para usar `lib/mailer.php` en lugar de `PHPMailer/PHPMailerAutoload.php`.
- **Paso 0.4 (PHP-006):** Convertidos los 4 bloques `do...while` de `index.php` (`lanzamientos`, `novedades`, `disco_semana`, `endetalle`) a `while ($row_...)` con protección `?? ''` en `$row_endetalle['artista']`; protegidos los accesos a `$_GET['letra']` y `$_GET['categoria']` e inicializado `$totalRows_Productos` en `catalogo.php`.

### Corregido
- **Paso 0.4 (PHP-002):** Reemplazadas las 3 etiquetas cortas `<?` por `<?php` en `admin_ver_producto_otro.php` (tallas S, M, L).
- **Paso 0.4 (PHP-003 y limpieza `mysql_*`):** Actualizado `GetSQLValueString` a `mysqli_real_escape_string($conexion, (string)$theValue)` con `global $conexion;` en `admin_precio_envios.php`, `analytic.php` y `bienvenida.php`; eliminada la definición duplicada de `GetSQLValueString` en `admin_precio_envios.php` y `admin_precios.php`; corregido `mysql_error($conexion)` a `mysqli_error($conexion)` en `menu_admin.php`.

### Eliminado
- **Paso 0.4 (PHP-001):** Eliminadas las 4 llamadas fatales a `mysql_free_result()` en `index.php`, `catalogo.php` y `otros.php`.
- **Paso 0.4 / 0.5 (MNT-007):** Eliminado el directorio obsoleto `PHPMailer/` 5.2.16 (incluyendo `PHPMailer/extras/htmlfilter.php` y `PHPMailer/PHPMailerAutoload.php`).

## [1.0.0] - 2026-07-16

### Estado Actual del Proyecto (Auditoría Inicial)
- **Arquitectura:** Monolito PHP ("Spaghetti Code"). Mezcla de lógica de negocio, manipulación de base de datos e interfaz gráfica en los mismos archivos PHP (sin MVC ni separación de capas).
- **Base de Datos:** Implementación en MySQL usando la extensión procesal `mysqli_*`. Se identificó el uso intensivo de consultas SQL concatenadas directamente con strings provenientes del usuario (`$_GET`, `$_POST`), careciendo de *Prepared Statements*.
- **Frontend:** Maquetación HTML estática sin sistema de plantillas. Uso de Bootstrap 3 y múltiples estilos CSS en línea (`style="..."`) que dificultan la tematización.
- **JavaScript:** Dependencia principal de jQuery 1.11.x. La interactividad asíncrona es limitada; se usan principalmente redirecciones completas vía `window.location` en lugar de peticiones `fetch()` o AJAX modernas.
- **Seguridad (Riesgos Identificados):**
  - Vulnerabilidades críticas a Inyección SQL (ej. `producto_detalle.php`, `pago.php`).
  - Ausencia generalizada de tokens CSRF en formularios de estado (carrito, checkout, admin).
  - Contraseñas y credenciales alojadas en texto claro dentro del código fuente comentado y en archivos `.txt`.
- **Infraestructura y SEO:**
  - Desplegado en DreamHost (Shared Hosting) bajo Apache.
  - El `.htaccess` carece de optimizaciones importantes (cabeceras de caché, GZIP/Brotli, directivas de seguridad como X-Frame-Options).
  - Ausencia de herramientas de indexación (`robots.txt`, `sitemap.xml`).
  - Metadatos estáticos sin implementación completa de Open Graph o Twitter Cards.
- **Catálogo Musical:**
  - El campo de estatus actual maneja limitadamente la lógica de formatos (físico/digital), pero no soporta bien formatos híbridos explícitos.
  - Los enlaces de plataformas de streaming apuntan directamente a URL externas desde el frontend, lo que causa links rotos generalizados al compartirlos si la URL destino cambia.

## [0.0.0] - 2019-07-16

### Propósito del Sitio
El sitio www.fonartelatino.com funciona como el catálogo en línea y plataforma de comercio electrónico de Fonarte Latino, un sello discográfico y distribuidora de música independiente mexicana. Su propósito principal es permitir a los usuarios explorar artistas, álbumes y géneros musicales, adquirir formatos físicos (CDs, Vinilos, DVDs) mediante un carrito de compras tradicional, y proporcionar accesos directos a plataformas de streaming digital para el consumo en línea.

### Estado Presente del Sistema (Evaluación Base)

#### Arquitectura y Código Base
- **Monolito sin capas:** El código carece de patrones arquitectónicos (como MVC). La lógica de negocio, el acceso a datos y el maquetado HTML están directamente mezclados en los mismos archivos PHP (Spaghetti Code).
- **Versión de PHP Legacy:** El código presenta funciones y condicionales heredados, como validaciones exclusivas de PHP < 6, el uso de la API procedimental mysqli_* y un extenso uso de funciones como utf8_decode() / utf8_encode() que romperán la aplicación al migrar a PHP 9.

#### Base de Datos (fonartecommerce)
- **Seguridad Crítica:** Existen múltiples vulnerabilidades a Inyección SQL debido a la concatenación de variables ($_GET, $_POST, $_SESSION) directamente en las sentencias SQL. No se emplean consultas preparadas (Prepared Statements).
- **Integridad y Desnormalización:** Las tablas carecen de llaves foráneas estrictas (CONSTRAINT FOREIGN KEY), y se utilizan columnas de texto para almacenar IDs (ej. genero, genero2 en la tabla productos), lo que limita la integridad referencial y merma el rendimiento.
- **Lógica de Formatos Limitada:** El campo de estatus en los productos combina de forma inflexible la lógica de venta física vs disponibilidad digital.

#### Frontend y UI
- **Dependencias Obsoletas:** El sitio depende de Bootstrap 3 (2013), jQuery 1.11.x, y plugins de validación descontinuados (jqBootstrapValidation.js).
- **Navegación Tradicional:** Hay ausencia de interacciones asíncronas modernas (fetch o AJAX). Acciones como agregar al carrito o aplicar cupones se manejan mediante recargas completas de la página con inyecciones de window.location.
- **Estilos CSS Ineficientes:** Abunda el uso de CSS en línea (style="...") y hojas de estilo con bloques duplicados, lo que vuelve casi imposible tematizar el sitio de forma escalable usando variables nativas.

#### Infraestructura, SEO y Seguridad General
- **SEO Ausente:** Faltan componentes básicos como robots.txt, sitemap.xml, URLs semánticas completas (solo están parcialmente cubiertas en el catálogo) y etiquetas semánticas sociales (Open Graph y Twitter Cards).
- **Falta de Prevención CSRF:** No se utilizan tokens anti-falsificación en los formularios (carrito, checkout o panel administrativo).
- **Fugas de Información:** Credenciales de la base de datos se encuentran hardcodeadas en texto claro dentro del historial del archivo de conexión, y existe un archivo pass .txt expuesto en la raíz.
- **Gestión Frágil de Streaming:** Los enlaces a plataformas como Spotify o Apple Music están incrustados directamente, lo que puede causar fallas ("Link rot") a largo plazo si las URLs externas llegan a modificarse.
