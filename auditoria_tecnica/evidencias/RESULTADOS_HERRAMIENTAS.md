# Resultados crudos de herramientas — Auditoría Fonarte Latino

Registro de comandos ejecutados y salidas obtenidas durante la auditoría estática.
Todos los comandos son de solo lectura sobre el repositorio; ninguno modifica archivos,
base de datos ni configuración.

## Entorno

| Elemento | Valor |
|---|---|
| Fecha de ejecución | 2026-10-21 01:19 (-06:00) |
| Ruta analizada | `C:\xampp\htdocs\www.fonartelatino.com` |
| Rama | `develop` |
| Commit HEAD | `d11be37519a17829e124762c3eb8e208d5e28de3` (2026-07-22, "Add basic auth protection and Phase 1 plan") |
| Remoto | `https://github.com/FonarteLatino/www.fonartelatino.com.git` |
| PHP CLI disponible | 8.2.12 (ZTS, x64) en `C:\xampp\php\php.exe` |
| Apache / MySQL locales | **Detenidos** (sin procesos `httpd`/`mysqld`, sin puertos 80/443/3306 en escucha) |
| Tamaño del árbol (sin `.git`) | 776.9 MB / 4 685 archivos |
| Tamaño de `.git` | ~1 115 MB |

## T1 — Lint de sintaxis con PHP 8.2

```
php -l <archivo>   (sobre los 358 archivos .php del árbol)
Resultado: LINTED 358 · OK 355 · ERRORES 3
```

| Archivo | Error |
|---|---|
| `admin_ver_producto_otro.php` | `Parse error: Unclosed '{' on line 357 ... on line 504` |
| `PHPMailer/PHPMailerAutoload.php` | `__autoload() is no longer supported` (línea 45) |
| `PHPMailer/extras/htmlfilter.php` | `Array and string offset access syntax with curly braces is no longer supported` (línea 351) |

## T2 — Comprobación causal del parse error (etiquetas cortas)

```
php -i | short_open_tag => Off
php -d short_open_tag=1 -l admin_ver_producto_otro.php
  -> No syntax errors detected
```

Conclusión: el archivo depende de `short_open_tag=On`. Con el valor recomendado en
producción (`Off`) es un error de sintaxis. Es el único archivo del árbol con etiquetas
cortas `<?` (3 ocurrencias: líneas 354, 357 y 360).

## T3 — Existencia real de funciones en PHP 8.2

```
mysql_free_result          exists=NO
mysql_real_escape_string   exists=NO
mysql_escape_string        exists=NO
mysql_query                exists=NO
mysql_connect              exists=NO
get_magic_quotes_gpc       exists=NO
utf8_encode                exists=SI   (deprecada)
utf8_decode                exists=SI   (deprecada)
split / ereg / each / create_function / money_format / session_register  -> NO
```

Deprecación observada al invocar: `Function utf8_decode() is deprecated` (PHP 8.2.12).

Extensiones relevantes presentes: `mysqli`, `mbstring`, `openssl`, `curl`, `PDO`, `pdo_mysql`.
`gd` **no** aparece en la lista de extensiones cargadas del CLI (relevante para la
propuesta de conversión a WebP del README).

## T4 — Búsqueda de llamadas a la API `mysql_*` eliminada

`41` coincidencias en `35` archivos. Clasificación por alcanzabilidad:

| Sitio | Línea | ¿Se ejecuta? | Efecto en PHP ≥ 7 |
|---|---|---|---|
| `index.php` | 606 | Sí, incondicional | Fatal error tras renderizar |
| `catalogo.php` | 355 | Sí, incondicional | Fatal error tras renderizar |
| `otros.php` | 249 y 251 | Sí, incondicional | Fatal error tras renderizar |
| `admin_precio_envios.php` | 59 | Sí (1.ª definición de `GetSQLValueString`, alcanzable en el alta) | Fatal error al insertar tarifa |
| `menu_admin.php` | 8 | Solo si la consulta falla | Fatal error en el `die()` |
| `admin_precios.php` | 90 | No (2.ª definición, descartada por `function_exists`) | — |
| `analytic.php` / `bienvenida.php` | 75 | No (`GetSQLValueString` nunca se invoca) | — |
| `admin_productos_otros.php` | 59 y 96 | No (comentadas con `#`) | — |

El resto (`index.php:10`, `catalogo.php:15`, etc.) está comentado con `#`.

## T5 — Verificación de exposición del repositorio remoto

```
GET https://github.com/FonarteLatino/www.fonartelatino.com  ->  HTTP 200 (público)
```

Metadatos expuestos por la página pública: nombre y descripción del repositorio.
No se descargó ni se reprodujo ningún secreto.

## T6 — Archivos sensibles rastreados por Git

```
git ls-files --error-unmatch:
  pass .txt                        -> TRACKED
  Connections/conexion.php         -> TRACKED
  configuraciones_email.php        -> TRACKED
  script_BD/fonartecommerce.sql    -> TRACKED
  implementation_plan.md           -> TRACKED
  Analisis Orchard.xlsx            -> TRACKED
  menu_RESPALDO_BUSCADOR.php       -> TRACKED
  pago_paypal_RESPALDO.php         -> TRACKED
```

Historial del archivo de credenciales (mensajes de commit): `73efe18 nuevo pass`,
`c36142c cambios a pagina y contraseñas`, `951a4e5 nuevas contraseñas`,
`b07a720 Update pass .txt`. Primer commit del repositorio: `fce2383` (2019-03-12).

## T7 — Métricas estáticas agregadas

| Métrica | Valor |
|---|---|
| Archivos `.php` en la raíz | 119 |
| Líneas de PHP en la raíz | 21 890 (media 184) |
| Definiciones de `GetSQLValueString` | 66 |
| Definiciones de `isAuthorized` | 22 |
| `or die(mysqli_error(...))` | 267 |
| `utf8_encode` / `utf8_decode` | 238 |
| Consultas preparadas (`prepare`/`bind_param`) | 0 |
| Transacciones (`START TRANSACTION`/`commit`/`rollback`) | 0 |
| `error_log()` / `syslog()` | 0 |
| `SELECT *` | 150 |
| `ORDER BY RAND()` | 7 (4 en `index.php`) |
| `window.location` como mecanismo de navegación | 87 |
| Atributos `style="..."` en PHP | 546 |
| `echo $row_*[...]` sin escapar | 204 |
| `htmlspecialchars` / `htmlentities` | 24 |
| `session_set_cookie_params` / `HttpOnly` / `SameSite` | 0 |
| Atributos `aria-*` | 204 |
| `img` sin atributo `alt` (16 páginas públicas) | 29 de 34 |

## T8 — Base de datos (dump `script_BD/fonartecommerce.sql`, 2.27 MB)

| Elemento | Hallazgo |
|---|---|
| Tablas | 24, todas `InnoDB` |
| Claves primarias | 24 (una por tabla) |
| Claves foráneas (`FOREIGN KEY`) | 0 |
| Restricciones `UNIQUE` | 0 |
| Índices secundarios (`KEY`) | 0 |
| Charset | Mixto: 13 tablas `latin1`, 11 `utf8mb3`, con columnas `utf8` locales |
| Formato de contraseñas en `usuarios` | Texto plano (longitudes 5–8 caracteres, sin firma de hash) |
| Filas del dump | `productos` 25, `pedido` 2, `usuarios` 5, `usuarios_ecommerce` 1 |
| Tablas `pedido` | `total`, `subtotal_productos`, `precio_envio` declarados `int` |

## T9 — Activos de imagen

| Métrica | Valor |
|---|---|
| Imágenes raster en `img/` | 1 665 (663.2 MB) |
| Peso medio | 408 KB |
| Imagen más pesada | 5.9 MB |
| Carátulas (`img/caratulas/`) | 1 517 · 1 163 > 200 KB · 538 > 500 KB |
| `loading="lazy"` / `srcset` / `.webp` | 0 |

## T10 — Dependencias front-end

| Biblioteca | Versión encontrada | Ubicación |
|---|---|---|
| jQuery | 1.11.1 | `js/jquery.js` (cargada por todas las páginas) |
| jQuery (CDN) | 1.12.0 | `login.php:139` |
| jQuery | 1.6.4 | `jquery.js` (raíz, sin uso confirmado) |
| Bootstrap | 3.3.6 | `css/bootstrap.min.css`, `js/bootstrap.min.js` |
| jQuery UI / DataTables | 2.1.3 (jQuery) | `tablas_dinamicas/` |
| PHPMailer | 5.2.16 | `PHPMailer/` |
| Zebra_Pagination | — | `zebra_pagination/` |
| Font Awesome | 4.x | `font-awesome/` |

Sin `composer.json` en la raíz (solo dentro de `PHPMailer/`, `zebra_pagination/` y la
plantilla Laravel `Plantillas/newFonarte/`). Sin `package.json` en la raíz. Sin
configuración de PHPUnit, PHPStan, ESLint ni CI para la aplicación principal.
