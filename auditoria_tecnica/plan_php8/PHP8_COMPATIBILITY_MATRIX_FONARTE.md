# Anexo 2 — Matriz de compatibilidad PHP 8
## Proyecto Fonarte Latino · complemento de `IMPLEMENTATION_PLAN_PHP8_SEGURIDAD_FONARTE.md`

> **Objetivo de destino:** PHP **8.5.x con parche ≥ 8.5.12** (alternativa aprobada: 8.4.27).
> **Método:** análisis estático del código + `php -l` con PHP 8.2.12 + verificación de existencia
> de funciones + documentación oficial de migración de PHP.
> **Naturaleza:** no se ejecutó la aplicación ni se modificó el repositorio.

## Resumen

| Clasificación | Cantidad | IDs |
|---|---|---|
| **Bloqueante** (el sitio no compila o falla en cada petición) | **7** | CMP-001 a CMP-007 |
| **Cambio de comportamiento de riesgo alto** | 5 | CMP-008 a CMP-012 |
| **Impacto bajo o verificado sin efecto** | 13 | CMP-013 a CMP-025 |
| **Total catalogado** | **25** | |

**Prueba de partida:** `php -l` sobre **358** archivos `.php` del árbol → **355 correctos, 3 con
error** (`admin_ver_producto_otro.php`, `PHPMailer/PHPMailerAutoload.php`,
`PHPMailer/extras/htmlfilter.php`). Comprobación de funciones: `mysql_free_result`,
`mysql_real_escape_string`, `mysql_escape_string`, `mysql_query`, `mysql_connect` y
`get_magic_quotes_gpc` **no existen** en PHP 8.2; `utf8_encode`/`utf8_decode` existen pero están
**deprecadas**.

---

## Bloqueantes

### CMP-001 — `mysql_free_result()` eliminada
- **Archivo y líneas:** `index.php:606`; `catalogo.php:355`; `otros.php:249` y `:251`. (La llamada de `js_desplega_art.php:257` está comentada.)
- **Comportamiento actual:** al terminar de emitir el HTML, se libera el resultado con la API `mysql_*` (eliminada en PHP 7.0).
- **Cambio requerido:** sustituir por `mysqli_free_result()` o **eliminar la llamada** (no es necesaria: `mysqli` libera al finalizar la petición).
- **Funcionalidad afectada:** inicio, catálogo y página de merchandising (tres de las rutas principales).
- **Corrección propuesta:** eliminar las cuatro líneas. Es el cambio de menor riesgo de todo el plan.
- **Prueba de aceptación:** `grep -n "mysql_free_result(" *.php` sin resultados ejecutables; REG-001, REG-003 y REG-006 con `E_ALL` y 0 mensajes; código HTTP 200 completo (contenido hasta `</html>`).
- **Impacto en ejecución:** **Fatal error** inmediato en cada visita. Además es una ruta de error fatal alcanzable, relevante para CVE-2026-109619.
- **Tarea:** T-006, T-019.

### CMP-002 — Etiquetas cortas `<?`
- **Archivo y líneas:** `admin_ver_producto_otro.php:354`, `:357`, `:360`.
- **Comportamiento actual:** `<?php if($row_Otros['s']==1){ ?>checked<?  } ?>`. Con `short_open_tag=Off` (valor por defecto desde PHP 5.4 y recomendado en producción), el `<?` de cierre **no** se interpreta como PHP.
- **Cambio requerido:** reemplazar `<?` por `<?php`.
- **Funcionalidad afectada:** módulo de productos alternativos (merchandising) — edición de tallas S/M/L.
- **Corrección propuesta:** reemplazar las tres etiquetas. Prueba causal realizada: con `-d short_open_tag=1` el archivo **no** presenta errores; sin él, «Unclosed '{' on line 357 … on line 504».
- **Prueba de aceptación:** `php -l admin_ver_producto_otro.php` sin errores con la configuración por omisión; REG-031 (edición de tallas) correcto.
- **Impacto en ejecución:** **Parse error** total del archivo: el módulo «otros» es inoperable.
- **Tarea:** T-006, T-019.

### CMP-003 — `__autoload()` en PHPMailer
- **Archivo y líneas:** `PHPMailer/PHPMailerAutoload.php:45`.
- **Comportamiento actual:** declara `function __autoload()` para cargar las clases de la biblioteca.
- **Cambio requerido:** la función está **eliminada** en PHP 8.0 («__autoload() is no longer supported, use spl_autoload_register() instead»). Debe migrarse a PHPMailer 6.x (usa `spl_autoload_register`/Composer) o cargar las clases explícitamente.
- **Funcionalidad afectada:** **todos** los envíos de correo: confirmaciones de compra, avisos al administrador, gracias por registro, comentario recibido/enviado y copias de respaldo (14 archivos).
- **Corrección propuesta:** migrar a PHPMailer 6.x (bloque H del plan).
- **Prueba de aceptación:** `php -l` sin errores en todo el árbol; REG-044 (14 flujos de correo) en verde; ninguna referencia a `PHPMailerAutoload`.
- **Impacto en ejecución:** **Fatal error de compilación** al incluir el archivo; cualquier página que lo incluya (contacto, checkout, registro) muere. Confirmado por `php -l`.
- **Tarea:** T-020.

### CMP-004 — PHPMailer 5.2.16 incompatible con PHP 8
- **Archivo y líneas:** `PHPMailer/class.phpmailer.php:2627` (`get_magic_quotes_runtime()`), `:2630` y `:2642` (`set_magic_quotes_runtime()`), `PHPMailer/extras/htmlfilter.php:351` (acceso a índice de cadena con llaves).
- **Comportamiento actual:** `encodeFile()` consulta `get_magic_quotes_runtime()` **incondicionalmente** (eliminada en PHP 8.0); `htmlfilter.php` usa la sintaxis `$str{0}` (eliminada en PHP 8.0). `set_magic_quotes_runtime` está protegida por `version_compare(PHP_VERSION,'5.3.0','<')`, por lo que no se alcanza.
- **Cambio requerido:** PHPMailer 6.x; eliminar `extras/htmlfilter.php` (no se usa en la aplicación).
- **Funcionalidad afectada:** envío de correo con adjuntos (comprobantes) y cualquier uso de `htmlfilter`.
- **Corrección propuesta:** misma que CMP-003; la biblioteca 5.2.x está sin soporte.
- **Prueba de aceptación:** `php -l PHPMailer/extras/htmlfilter.php` deja de ser relevante porque el archivo se elimina; REG-044.
- **Impacto en ejecución:** fatal en `encodeFile()` al adjuntar archivos, incluso si se resolviera CMP-003.
- **Tarea:** T-020.

### CMP-005 — `count()` sobre cadena
- **Archivo y líneas:** `producto_detalle.php:355` — `if ((count($a[1])) == 0)`, donde `$a = explode("embed", $row_DetalleProducto['spotify'])` (`:353`).
- **Comportamiento actual:** en PHP 7, `count()` sobre un valor no contable devuelve 1 con aviso; la condición es falsa y se entra en la rama `else` (iframe directo).
- **Cambio requerido:** en PHP 8 `count()` sobre `string` lanza `TypeError`. La comprobación debe hacerse con `isset()`/`array_key_exists()`/`count($a)` (el array) y no sobre un elemento.
- **Funcionalidad afectada:** **ficha de álbum con reproductor de Spotify** (FUN-005), el flujo de mayor visibilidad pública. Afecta a cualquier producto cuya URL de Spotify llegue a esa rama.
- **Corrección propuesta:** reescribir el bloque con `$a = explode("embed", $spotify); if (!isset($a[1]) || trim($a[1]) === '') { … } else { … }`. Además, `:352` imprime `echo explode(...)` (una llamada que en PHP solo muestra «Array»): eliminar.
- **Prueba de aceptación:** REG-005 con tres casos (URL con `embed`, URL con `/album/`, URL con `?si=`), sin `TypeError` y con el iframe correcto; `php -l` correcto.
- **Impacto en ejecución:** **`TypeError` fatal** (PHP 8) en la ficha. No se detecta con `php -l`: es un error en tiempo de ejecución.
- **Tarea:** T-006.

### CMP-006 — `mysql_real_escape_string()` alcanzable
- **Archivo y líneas:** `admin_precio_envios.php:59` (primera definición de `GetSQLValueString`, invocada desde `:122-123`); `:90` (segunda definición, inerte por `function_exists`); `admin_precios.php:90` (inerte); `analytic.php:75` y `bienvenida.php:75` (activas pero la función nunca se invoca → inertes); `admin_productos_otros.php:59,96` (comentadas).
- **Comportamiento actual:** `$theValue = function_exists("mysql_real_escape_string") ? mysql_real_escape_string($theValue) : mysql_escape_string($theValue);` — ambas funciones **no existen** en PHP 8.
- **Cambio requerido:** `mysqli_real_escape_string($conexion, $theValue)` — y en la práctica, sentencias preparadas.
- **Funcionalidad afectada:** alta de tarifa de envío en el panel (`admin_precio_envios.php`).
- **Corrección propuesta:** parche inmediato a `mysqli_real_escape_string($conexion, …)` en las dos definiciones del archivo; eliminación definitiva de la función en T-029.
- **Prueba de aceptación:** REG-032 (alta de tarifa de envío) funcional en PHP 8 y registro del valor con comillas correctamente escapadas.
- **Impacto en ejecución:** **Fatal error** al guardar una tarifa de envío. Se localizó la alcanzabilidad distinguendo la primera definición (activa) de la segunda (descartada por `function_exists`).
- **Tarea:** T-006, T-021, T-029.

### CMP-007 — `get_magic_quotes_gpc()` y `PHP_VERSION < 6` (bloque muerto)
- **Archivo y líneas:** 66 definiciones de `GetSQLValueString`; 65 usos de `get_magic_quotes_gpc` en 61 archivos. Ejemplo: `index.php:6-8`.
- **Comportamiento actual:** `if (PHP_VERSION < 6) { $theValue = get_magic_quotes_gpc() ? stripslashes($theValue) : $theValue; }`. La comparación es siempre falsa en PHP 7/8, por lo que **la función eliminada nunca se invoca**.
- **Cambio requerido:** `get_magic_quotes_gpc()` está **eliminada** en PHP 8.0. El bloque debe suprimirse íntegro.
- **Funcionalidad afectada:** ninguna en la práctica (código muerto), pero es una trampa: si alguien «arreglara» la comparación, el sitio fallaría de inmediato.
- **Corrección propuesta:** eliminar el bloque de las 66 definiciones y, de paso, las definiciones duplicadas en los 5 archivos que las tienen.
- **Prueba de aceptación:** `grep -rn "get_magic_quotes_gpc\|PHP_VERSION < 6"` sin resultados; REG-001..REG-034.
- **Impacto en ejecución:** ninguno hoy; riesgo latente.
- **Tarea:** T-021.

---

## Cambios de comportamiento de riesgo alto

### CMP-008 — `utf8_encode()` / `utf8_decode()` deprecadas
- **Archivo y líneas:** **238 líneas / 516 invocaciones / 48 archivos** de la raíz. Ejemplos: `index.php:344-347`, `:394-397`, `:448-451`, `:497-500`; `producto_detalle.php:247`; `ajax_contenido_ticket.php:107,124,125,205,270,279,282`; `procesa.php:62,65`; `registrate_procesa.php:65`.
- **Comportamiento actual:** se convierten cadenas entre ISO-8859-1 y UTF-8 para compensar el charset mixto de la base. Muchas llamadas son encadenadas (`utf8_encode(utf8_decode($x))`), lo que es una operación **vacía**: no corrige nada y solo añade ruido.
- **Cambio requerido:** deprecadas en PHP 8.2 (`Deprecated: Function utf8_decode() is deprecated`, verificado con PHP 8.2.12) y **eliminadas en PHP 9**. Deben suprimirse, no sustituirse 1:1.
- **Funcionalidad afectada:** todo el sitio: nombres de artista y álbum, descripciones, correos, tickets.
- **Corrección propuesta:** migrar la base a `utf8mb4`, fijar `set_charset('utf8mb4')` en la conexión, eliminar las 516 llamadas y validar con textos acentuados y emoji (T-022).
- **Prueba de aceptación:** REG-043 (alta y visualización con `ñ`, `á`, `ü`, `&`, `'`, emoji) correcto en alta, listado, ficha y correo; 0 `E_DEPRECATED` en el registro.
- **Impacto en ejecución:** degradación del registro y **fallo futuro garantizado** en PHP 9; hoy no rompe.
- **Tarea:** T-022.

### CMP-009 — Modo de error de `mysqli`: de silencioso a excepciones (PHP 8.1)
- **Archivo y líneas:** `Connections/conexion.php:12` (sin `mysqli_report`); **267** líneas `or die(mysqli_error($conexion))`; 0 bloques `try/catch` en todo el árbol.
- **Comportamiento actual:** ante un fallo, `mysqli_query` devuelve `false`, se evalúa `or die()` y se imprime el mensaje del motor.
- **Cambio requerido:** el manual oficial de cambios incompatibles de PHP 8.1 establece que «el modo de manejo de errores por defecto ha cambiado de "silent" a "exceptions"». Con el nuevo valor por defecto, `mysqli_query` **lanza** `mysqli_sql_exception` y el patrón `or die()` **deja de ejecutarse**.
- **Funcionalidad afectada:** todas las consultas; especialmente las que hoy «fallan y siguen» (por ejemplo, un `INSERT` que falla y el flujo continúa).
- **Corrección propuesta:** fijar el comportamiento de forma **explícita** (`mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT)`), añadir un manejador global de excepciones que registre y muestre una página de error, y sustituir los 267 `die()` por manejo controlado (T-023). Como medida de emergencia documentada: `mysqli_report(MYSQLI_REPORT_OFF)` restaura el comportamiento anterior, pero **no** es el estado final.
- **Prueba de aceptación:** REG-042 (error provocado → mensaje genérico + entrada en registro); REG-001..REG-040 sin `mysqli_sql_exception` no controlada.
- **Impacto en ejecución:** **alto**: convierte errores visibles en 500; y con `display_errors=On`, en divulgación de traza (SEC-029).
- **Tarea:** T-023.

### CMP-010 — Cambio de *flags* por defecto de `htmlspecialchars()` / `htmlentities()` (PHP 8.1)
- **Archivo y líneas:** 24 usos en el árbol; p. ej. `ajax_contenido_borra_prod.php:36` (`htmlentities($_SERVER['QUERY_STRING'])`), y los usos de `htmlspecialchars` en las vistas.
- **Comportamiento actual:** el valor por defecto era `ENT_COMPAT` (no escapa comillas simples).
- **Cambio requerido:** el valor por defecto pasa a `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401`: las comillas simples se convierten en `&#039;` y el UTF-8 malformado se sustituye en lugar de devolver cadena vacía.
- **Funcionalidad afectada:** cualquier salida que contenga comillas simples (nombres como «Guns N' Roses», textos con apóstrofes).
- **Corrección propuesta:** fijar los *flags* de forma explícita en todos los usos: `htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`; forma parte del helper `e()` de T-030.
- **Prueba de aceptación:** un texto con apóstrofo se muestra con la misma apariencia que antes; comparación visual en REG-001, REG-005 y REG-009.
- **Impacto en ejecución:** cambio cosmético salvo que el HTML se procese posteriormente (doble escape).
- **Tarea:** T-024, T-030.

### CMP-011 — Variables y claves de array indefinidas pasan a `E_WARNING` (PHP 8.0)
- **Archivo y líneas:** `index.php:312,364,419,467` (`do/while` que ejecuta el cuerpo aunque `mysqli_fetch_assoc` devuelva `null`); `catalogo.php:95` (`$_GET['letra']==1` sin `isset`); `ajax_contenido_ticket.php:134` (`$row_DatosCupon['descuento']` fuera del ámbito donde se define); `producto_detalle.php:376,383` (`$ssaux[1]` cuando `explode` devuelve un elemento); `pinta_alerta.php:6,8` (`$clase`, `$msj` si el código de alerta no está en el `switch`).
- **Comportamiento actual:** los avisos son `E_NOTICE` (PHP 7), con salida discreta o nula.
- **Cambio requerido:** ahora son `E_WARNING`. Con `display_errors=On` el HTML del aviso se inserta **en medio** de la salida.
- **Funcionalidad afectada:** fragmentos AJAX (un aviso insertado rompe el HTML del modal), descargas `.xls` (`reporte_excel.php`), y cualquier `header()` posterior a la salida.
- **Corrección propuesta:** (1) `display_errors=Off` y `log_errors=On` **antes** de la migración (T-005); (2) corregir los accesos: `while ($row = …)` en lugar de `do…while`, `isset()`/`?? null`, inicializar `$clase` y `$msj`.
- **Prueba de aceptación:** REG-001 con las secciones vacías; REG-030 (modal) sin avisos; REG-042 sin avisos en la respuesta; 0 `E_WARNING` en el registro de las rutas críticas.
- **Impacto en ejecución:** **alto y silencioso**: los avisos pueden corromper respuestas que no son HTML.
- **Tarea:** T-005, T-023.

### CMP-012 — Paso de `null` a parámetros internos no *nullable* (deprecado en PHP 8.1)
- **Archivo y líneas:** afecta a las 516 invocaciones de `utf8_encode`/`utf8_decode` y a los 24 usos de `htmlspecialchars`/`htmlentities`, que reciben valores de BD que pueden ser `null` (columnas `text` sin restricción que no son `NOT NULL`, o filas inexistentes).
- **Comportamiento actual:** PHP convierte `null` a `''` silenciosamente.
- **Cambio requerido:** desde PHP 8.1 se emite `E_DEPRECATED`; en PHP 9 sería `TypeError`.
- **Funcionalidad afectada:** fichas sin descripción, productos sin imagen secundaria, campos opcionales.
- **Corrección propuesta:** coerción explícita `(string)` en el helper de salida y eliminación de las conversiones de codificación (depende de CMP-008).
- **Prueba de aceptación:** 0 `E_DEPRECATED` en el registro al recorrer las 34 funcionalidades; REG-005 con un producto con campos opcionales vacíos.
- **Impacto en ejecución:** ruido de registro hoy; fallo futuro.
- **Tarea:** T-022, T-024.

---

## Impacto bajo o verificado sin efecto

### CMP-013 — `substr()` devuelve `''` en lugar de `false` (PHP 8.0)
- **Archivo y líneas:** `index.php:344,394,448,497` (y otros usos de `substr` en la indexación de textos largos).
- **Comportamiento actual:** en PHP 7, `substr` podía devolver `false`; en PHP 8 devuelve `''`.
- **Cambio requerido:** revisar los puntos donde el resultado se evalúa como booleano.
- **Funcionalidad afectada:** truncado de nombres en las carátulas del inicio.
- **Corrección propuesta:** usar `!== ''` o `mb_substr` con longitud explícita (T-024).
- **Prueba de aceptación:** REG-001 con nombres de artista de menos de 25 caracteres y vacíos.
- **Impacto en ejecución:** bajo.
- **Tarea:** T-024.

### CMP-014 — `mysqli::connect()` devuelve `true` en lugar de `null`
- **Archivo y líneas:** `Connections/conexion.php:12`.
- **Comportamiento actual:** el valor de retorno no se usa.
- **Cambio requerido:** ninguno.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** ninguna.
- **Prueba de aceptación:** REG-001.
- **Impacto en ejecución:** nulo.
- **Tarea:** —

### CMP-015 — `set_magic_quotes_runtime()` (PHPMailer)
- **Archivo y líneas:** `PHPMailer/class.phpmailer.php:2630` y `:2642`.
- **Comportamiento actual:** protegida por `version_compare(PHP_VERSION, '5.3.0', '<')`: no se alcanza en PHP 8.
- **Cambio requerido:** ninguno en el código heredado (se elimina con la migración a PHPMailer 6).
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** incluida en CMP-004.
- **Prueba de aceptación:** `php -l` del nuevo `vendor/`.
- **Impacto en ejecución:** nulo (código inalcanzable).
- **Tarea:** T-020.

### CMP-016 — `mysqli_fetch_fields()` devuelve `max_length = 0` (PHP 8.1)
- **Archivo y líneas:** no se usa en la aplicación.
- **Comportamiento actual:** no aplica.
- **Cambio requerido:** ninguno.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** ninguna.
- **Prueba de aceptación:** —
- **Impacto en ejecución:** nulo.
- **Tarea:** —

### CMP-017 — Restricciones de escritura en `$GLOBALS` (PHP 8.1)
- **Archivo y líneas:** **0** usos de `$GLOBALS` en el árbol.
- **Comportamiento actual:** las variables son globales por ámbito de archivo, no mediante `$GLOBALS`.
- **Cambio requerido:** ninguno.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** ninguna (relacionado con ARC/MNT-001: deuda de diseño, no de compatibilidad).
- **Prueba de aceptación:** —
- **Impacto en ejecución:** nulo.
- **Tarea:** —

### CMP-018 — Parámetro opcional antes de uno requerido (`ArgumentCountError` en 8.1)
- **Archivo y líneas:** **0** funciones propias con esa firma. `GetSQLValueString($theValue, $theType, $theDefinedValue = "", $theNotDefinedValue = "")` e `isAuthorized($strUsers, $strGroups, $UserName, $UserGroup)` colocan los valores por defecto al final.
- **Comportamiento actual:** no aplica.
- **Cambio requerido:** ninguno.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** ninguna.
- **Prueba de aceptación:** `php -l` (el error sería de compilación).
- **Impacto en ejecución:** nulo.
- **Tarea:** —

### CMP-019 — Propiedades dinámicas deprecadas (PHP 8.2)
- **Archivo y líneas:** **0** declaraciones `class` propias en la aplicación (verificado en los 119 archivos de la raíz).
- **Comportamiento actual:** no aplica.
- **Cambio requerido:** ninguno. Si en T-045 se introducen clases, deberán declarar sus propiedades.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** ninguna.
- **Prueba de aceptación:** —
- **Impacto en ejecución:** nulo.
- **Tarea:** —

### CMP-020 — Compatibilidad de tipos de retorno con clases internas (PHP 8.1)
- **Archivo y líneas:** no hay herencia de clases internas en la aplicación (0 clases).
- **Comportamiento actual:** no aplica.
- **Cambio requerido:** ninguno.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** ninguna.
- **Prueba de aceptación:** —
- **Impacto en ejecución:** nulo.
- **Tarea:** —

### CMP-021 — Constante no definida pasa a `Error` (PHP 8.0)
- **Archivo y líneas:** **0** usos de constantes no definidas detectados por búsqueda de identificadores en mayúsculas sin `define`. Las cadenas se usan entrecomilladas.
- **Comportamiento actual:** no aplica.
- **Cambio requerido:** ninguno.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** ninguna.
- **Prueba de aceptación:** `php -l` + recorrido funcional.
- **Impacto en ejecución:** nulo.
- **Tarea:** —

### CMP-022 — Zebra_Pagination 2.2.1 (2016)
- **Archivo y líneas:** `zebra_pagination/Zebra_Pagination.php` (usado en `catalogo.php:4`, `firelink.php:4`, `otros.php`).
- **Comportamiento actual:** paginación basada en enlaces; sin funciones eliminadas (`each`, `create_function`: **0** usos en el archivo).
- **Cambio requerido:** ninguno por PHP 8.
- **Funcionalidad afectada:** paginación del catálogo (FUN-003, FUN-007).
- **Corrección propuesta:** mantener y fijar la versión; verificar con REG-003 y REG-007. Es una dependencia antigua pero compatible: **no debe actualizarse en la misma ventana** que el runtime.
- **Prueba de aceptación:** REG-003 con 3 páginas y REG-007.
- **Impacto en ejecución:** ninguno esperado.
- **Tarea:** T-025, T-035.

### CMP-023 — `count()` sobre cadena en archivo de depuración
- **Archivo y líneas:** `p.php:16` y `:19`.
- **Comportamiento actual:** imprime el resultado de `count()` sobre el array de `explode`, no sobre una cadena (el uso es correcto, aunque el archivo es de depuración).
- **Cambio requerido:** ninguno; el archivo debe **retirarse** por SEC-028.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** eliminar del despliegue (T-004).
- **Prueba de aceptación:** `curl` a `p.php` → 404.
- **Impacto en ejecución:** nulo funcional; riesgo de exposición.
- **Tarea:** T-004.

### CMP-024 — Plantillas de terceros en el árbol (Laravel, React)
- **Archivo y líneas:** `Plantillas/newFonarte/` (aplicación Laravel completa), `Plantillas/fonarte_react/`, `Plantillas/prueba-react/`, `Plantillas/*` (9 plantillas HTML), `DistribucionDigital/`, `lib/`.
- **Comportamiento actual:** **no se ejecutan**; no hay rutas ni inclusiones que las conecten con la aplicación. Contienen `composer.json`/`package.json` propios que podrían confundir un escaneo de dependencias.
- **Cambio requerido:** ninguno por PHP 8.
- **Funcionalidad afectada:** ninguna.
- **Corrección propuesta:** retirarlas del despliegue (superficie, ruido y posibles vulnerabilidades en `package-lock.json`). No requieren migración.
- **Prueba de aceptación:** ninguna ruta de `Plantillas/` responde 200 con contenido de la aplicación.
- **Impacto en ejecución:** nulo (riesgo de exposición, no de compatibilidad).
- **Tarea:** T-004.

### CMP-025 — Requisitos de plataforma (extensiones y directivas)
- **Archivo y líneas:** transversal: `mysqli` (68 archivos), `session` (43), `filter` (4), `json` (2), `mbstring` y `openssl` (PHPMailer), `allow_url_fopen` o `curl` (`procesa.php:11`, `registrate_procesa.php:53`).
- **Comportamiento actual:** el hosting actual satisface presumiblemente estos requisitos para el runtime antiguo.
- **Cambio requerido:** no es una incompatibilidad, sino una **condición de la migración**: la versión nueva debe ofrecer las mismas extensiones y permitir `allow_url_fopen` (o migrar a `curl`, decisión D-05).
- **Funcionalidad afectada:** conexión a BD, sesiones, captcha y correo.
- **Corrección propuesta:** verificar en staging (T-016) y documentar el resultado; `gd`/`imagick` solo si se implementa T-043.
- **Prueba de aceptación:** `phpinfo()` del SAPI web y del CLI coinciden en las extensiones requeridas; REG-013 y REG-016 funcionan.
- **Impacto en ejecución:** **alto si falta alguna**: el sitio no conecta a la base o no envía correo.
- **Tarea:** T-016.

---

## Trazabilidad: incompatibilidad → tarea

| Tarea | Incompatibilidades |
|---|---|
| T-006 | CMP-001, CMP-002, CMP-005, CMP-006 |
| T-016 | CMP-025 |
| T-019 | CMP-001, CMP-002, CMP-006 |
| T-020 | CMP-003, CMP-004, CMP-015 |
| T-021 | CMP-006, CMP-007 |
| T-022 | CMP-008, CMP-012 |
| T-023 | CMP-009, CMP-011 |
| T-024 | CMP-010, CMP-012, CMP-013 |
| T-025 | CMP-014, CMP-016 a CMP-024 (verificación de no regresión) |
| T-004 | CMP-023, CMP-024 |

**Cobertura: 25/25 ítems con tarea asignada o con justificación explícita de no acción.**
