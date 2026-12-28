# Plan Maestro de Modernización e Implementación — Fonarte Latino
### `www.fonartelatino.com` · Documento único: Paso 0 (PHP), Auditoría, Arquitectura y Roadmap por Etapas

> [!NOTE]
> **Versión 3.2 — documento único de implementación (2026-12-26).** Este documento (`auditoria_tecnica/implementation_plan.md`) fue aislado de la raíz del proyecto junto con [`DICTAMEN_TECNICO.md`](DICTAMEN_TECNICO.md) dentro de `auditoria_tecnica/` (protegida con `.htaccess` `Require all denied`). Reemplaza a `implementation_plan.md` (v1), `implementation_plan_v2.md` (retirado), `implementation_plan_fase1.md` (integrado en la Etapa 1) y `plan_php8/IMPLEMENTATION_PLAN_PHP8_SEGURIDAD_FONARTE.md` (integrado y retirado). Conserva el plan de remediación de `DICTAMEN_TECNICO.md` (commit `d11be37`, 2026-10-21) y las referencias técnicas necesarias para ejecutar cada etapa. Qué se movió, qué se corrigió y qué queda pendiente está en el **Anexo A**.
>
> **Estado homologado del Paso 0:** los cambios de código de compatibilidad y correo ya están implementados localmente (0.4 y 0.5: parches bloqueantes, Composer/PHPMailer 6 y `lib/mailer.php`). El Paso 0 **no está cerrado operativamente**: siguen pendientes las tareas exclusivas de infraestructura y validación en DreamHost —inventario real, respaldo restaurado, staging anonimizado, prueba SMTP, selección/cambio de runtime y monitorización—. Esta distinción rige todas las referencias técnicas y evidencias anexas.
>
> Los números de línea citados del código provienen del dictamen (commit `d11be37`); verificarlos antes de editar.

### Nomenclatura y equivalencias

Los documentos fuente usaban nombres distintos para las mismas actividades (Pasos/Etapas, Fases del dictamen, §1–§6 de Fase 1, Fases E0/A–G y tareas `T-001`–`T-045` del plan PHP 8 ya integrado). En este documento único: **Paso 0** = remediación de PHP; **Etapas 1–5** = roadmap. Equivalencias:

| Este plan | Dictamen técnico (`DICTAMEN_TECNICO.md`) | Plan Fase 1 (integrado) | Referencia PHP 8 ya integrada |
|---|---|---|---|
| **Paso 0** | 0.9–0.11, 0.14 · PHP-001/002/003 · MNT-007 · P-01, P-02 | §1 Preparar línea base | Fase E0 (`T-002`, `T-003`, `T-006` **parcial**) · Fase A (`T-010`–`T-014`) · Fase B (`T-015`–`T-018`) · Fase C (`T-019` y `T-020` **implementados localmente**; validación pendiente) · Fase F (`T-038`–`T-041`) |
| **Etapa 1-A, 1-A bis** | Fase 0 (0.1–0.8, 0.12, 0.13) | §2 Archivos sensibles | Fase E0 (`T-001`, `T-004`, `T-005`, `T-007`–`T-009`) · Fase D (`T-026`) |
| **Etapa 1-A ter … 1-H** | Fase 1 (1.1–1.12) y parte de Fase 2 (2.6, 2.7) | §3 CSS · §4 JS · §5 Código obsoleto · §6 Cierre | Fase C (`T-021`, `T-023`, `T-024`) · Fase D (`T-027`–`T-033`) · Fase E (`T-034`–`T-037`) · Fase G (`T-042`, `T-043`) |
| **Etapa 2-0** | Fase 2 (2.1, 2.2, 2.5) | — | Fase C (`T-022` `utf8mb4`) · Fase G (`T-044` índices y tipos) |
| **Etapa 2-A … 2-C** | — (evolución funcional) | — | — (alcance de producto posterior a la remediación PHP) |
| **Etapa 3-A, 3-B, 3-C** | 1.3, 2.3 | «Fase 6 del plan general» = Etapa 3-A (carrito asíncrono) | Fase D (`T-032` CSRF) + checkout idempotente |
| **Etapas 4 y 5** | 3.7 | — | — (alcance cloud/portal/FKs posterior) |
| Fases 3–4 del dictamen | Mantenibilidad y calidad transversal | Transversal: Principio 6 y 1-H; Anexo A.4 | Fase G (`T-045` modularización y automatización) |

---

## PRINCIPIOS Y DECISIONES ESTRATÉGICAS DE ARQUITECTURA

1. **Evolución Incremental (No Big-Bang):** Mantener la infraestructura actual (MySQL y Apache en DreamHost) durante las Etapas 1–3; la versión de PHP se actualiza una sola vez, en el Paso 0. La modernización se realizará de forma paralela y progresiva, manteniendo operativas las rutas legacy sin interrumpir las ventas físicas vigentes.
2. **Separación Progresiva de Capas:** Transicionar de scripts espagueti a una estructura organizada con separación clara de responsabilidades:
   - `app/`: Servicios de negocio, repositorios y modelos de dominio.
   - `public/`: Front-controller, endpoints API y assets públicos.
   - `templates/`: Plantillas de renderizado HTML limpias de lógica SQL.
   - `storage/`: Archivos privados, logs, descargas temporales y cachés.
   - `database/migrations/`: Scripts DDL versionados e idempotentes.
3. **Estándares Modernos de PHP y BD:** Adopción de PHP 8.3 como mínimo (objetivo 8.4, según lo que ofrezca DreamHost y pase la batería del Paso 0; PHP 8.2 pierde soporte de seguridad el 31-dic-2026), `PDO` con manejo estricto de excepciones (`ERRMODE_EXCEPTION`), codificación `utf8mb4` real y sentencias preparadas en el 100% de las consultas. Integración de Composer para gestión de librerías.
4. **Privacidad y Datos First-Party:** Telemetría y analítica propias con identificadores aleatorios pseudónimos, doble opt-in para consentimiento, minimización de datos personales, retención definida y opt-out estricto. Cero almacenamiento de secretos o datos de tarjetas bancarias.
5. **Migraciones Seguras Side-by-Side:** Toda alteración a la base de datos contará con respaldo previo, script de reversión (rollback), validación de checksums/conteo de filas y ventana de despliegue. Las tablas legacy continuarán como fuente de lectura hasta la validación de cada hito.
6. **Un cambio de plataforma a la vez:** PHP, PHPMailer, jQuery, Bootstrap y charset se actualizan en despliegues separados, cada uno con su prueba de humo y su rollback. Actualizar todo de golpe sobre un sistema sin pruebas garantiza una regresión (Dictamen §21.5). Cada bloque de trabajo debe poder revisarse, probarse y desplegarse de forma independiente en DreamHost.
7. **Contención antes de rendimiento o rediseño:** no inicia ningún trabajo de 1-C en adelante (SEO, CSS, imágenes y todas las Etapas 2–5) hasta cerrar 1-A y 1-A bis. Optimizar un sistema con credenciales expuestas es trabajar sobre un sistema comprometido (Dictamen §20.6). El Paso 0 y 1-A corren en paralelo.

---

## PASO 0 · REMEDIACIÓN DE PHP: SALIR DE UNA VERSIÓN SIN SOPORTE Y HACER EL CÓDIGO EJECUTABLE EN PHP MODERNO

**Estado:** parches de código implementados y **desplegados en ambiente de pruebas (staging) bajo PHP 8.4 con operación normal reportada (2026-12-27)**; cierre operacional de producción **pendiente** (0.1/0.2 si no se han documentado, confirmación puntual de correo/módulos admin en staging y cambio de versión a **PHP 8.4** en producción en **0.7**).

> [!WARNING]
> **Por qué es el paso 0.** El dictamen demostró que el código original no podía ejecutarse en ninguna versión de PHP ≥ 7 (PHP-001: `mysql_free_result()` provocaba error fatal en `index.php`, `catalogo.php` y `otros.php`). Esos bloqueantes ya fueron corregidos localmente; falta probar el artefacto completo en staging y confirmar qué runtime atiende producción. Por tanto, producción puede seguir en PHP 5.6/7.0 —sin parches de seguridad— o el artefacto desplegado puede diferir del repositorio (Dictamen §16.1). Todo PHP 7.x y 8.1 están fuera de soporte; **PHP 8.2 deja de recibir parches de seguridad el 31 de diciembre de 2026**, es decir, en unas siete semanas. Mientras producción no ejecute una versión soportada y validada, cualquier otra mejora se construye sobre un runtime vulnerable.

| Versión | Fin de soporte de seguridad | Uso en este plan |
|---|---|---|
| 5.6, 7.x, 8.0, 8.1 | Ya terminado | **No válidas** (producción probablemente aquí) |
| 8.2 | 31-dic-2026 | Solo como escalón de pruebas local (XAMPP auditado: 8.2.12) |
| **8.3** | 31-dic-2027 | **Mínimo aceptable en producción** |
| **8.4** | 31-dic-2028 | **Objetivo preferente**, si el panel de DreamHost la ofrece y pasa la batería de 0.6 |
| 8.5 | 31-dic-2029 | Revisar en el siguiente ciclo |

**Alcance:** versión de runtime, parches de compatibilidad bloqueantes y PHPMailer. **Fuera de alcance** (van en sus etapas): PDO, migración a `utf8mb4`, jQuery/Bootstrap, reescrituras.

### 0.1 Línea base y verificación del entorno (solo lectura)

1. **Determinar la versión de PHP de producción** y sus módulos (Dictamen P-01), desde el panel de DreamHost: versión, SAPI, `short_open_tag`, `display_errors`, y extensiones `mysqli`, `curl`, `gd` (WebP), `mbstring`, `openssl`, `fileinfo`.
2. **Comparar el árbol desplegado con `HEAD`** (P-02) por SFTP de solo lectura (usar las credenciales nuevas si 1-A ya las rotó). Resultado: informe de diferencias.
3. **Decidir según el resultado:**

| Resultado | Interpretación | Acción |
|---|---|---|
| Producción en 5.6 o 7.0, sin diferencias | Versión sin soporte; el repo coincide | Seguir el Paso 0 completo |
| Producción en 7.1–7.4 u 8.x con diferencias | El código desplegado tiene parches que no están en Git | **Traer primero al repositorio lo desplegado**; sin eso no hay base reproducible (OPS-001) |
| Producción ya en 8.x sin errores | Contradice el dictamen | Revisar el informe de diferencias antes de continuar |

4. **Lista de comprobación funcional** (páginas críticas que se validan tras cada cambio, aquí y en cada etapa): inicio · catálogo · detalle de producto · registro · direcciones · carrito y pago · Firelink · panel administrativo. Anotar el comportamiento actual de cada una como referencia.

**Criterio de salida:** versión y módulos de producción documentados; diferencias repo↔producción conocidas; lista de comprobación escrita; entorno local identificado.

### 0.2 Respaldo previo verificado

Respaldo cifrado, **fuera del webroot**, de la base de datos, de `img/` y del árbol de código tal como está desplegado. **Restaurarlo en un entorno de pruebas y comparar conteos de filas** (Dictamen 0.4, P-15). Es requisito para 0.7 y para retirar el dump en 1-A.

### 0.3 Entorno de staging con la versión objetivo

> ✅ **Avance (2026-12-27):** Instalado en ambiente de pruebas sobre **PHP 8.4** con operación normal reportada (decisión **D-1** resuelta: PHP 8.4 como versión objetivo).

1. Subdominio de pruebas en DreamHost con la versión candidata (8.3 u 8.4), protegido con autenticación.
2. Base de datos de staging con **copia anonimizada** (la base real contiene PII y contraseñas en texto plano; nunca se usa tal cual).
3. Credenciales propias de staging, distintas a las de producción.

### 0.4 Parches de compatibilidad bloqueantes

Todos son retrocompatibles con la versión actual de producción, por lo que **pueden desplegarse antes del cambio de versión** y comprobarse sin riesgo.

| ID | Archivo : línea | Problema | Corrección | Verificación |
|---|---|---|---|---|
| ~~PHP-001~~ ✅ | ~~`index.php:606`, `catalogo.php:355`, `otros.php:249` y `:251`~~ | ~~`mysql_free_result()` fue eliminada en PHP 7.0 → error fatal al final de la página~~ | ~~Eliminar las 4 llamadas (mysqli libera al terminar la petición)~~ **Hecho** | `php -l` limpio; `MYSQL_HITS=0` en escaneo de tokens (pendiente prueba con BD en staging) |
| ~~PHP-002~~ ✅ | ~~`admin_ver_producto_otro.php:354,357,360`~~ | ~~Etiquetas cortas `<?` → el archivo no compila con `short_open_tag=Off`~~ | ~~Reemplazar por `<?php … ?>`~~ **Hecho** | `php -l` sin errores en PHP 8.2.12 (`SHORT_HITS=0`); edición del producto funciona en staging PHP 8.4 (reportado 2026-12-27) |
| ~~PHP-003~~ ✅ | ~~`admin_precio_envios.php:59` y `:90`~~ | ~~`mysql_real_escape_string()` inexistente en PHP 8; además `GetSQLValueString` definida dos veces~~ | ~~Cambiar a `mysqli_real_escape_string($conexion, …)` y eliminar definición duplicada~~ **Hecho** (+ limpieza de `mysql_*` en `admin_precios.php`, `analytic.php`, `bienvenida.php`, `menu_admin.php`) | `php -l` limpio y `MYSQL_HITS=0`; tarifas de envío funcionan en staging PHP 8.4 (reportado 2026-12-27) |
| ~~MNT-007~~ ✅ | ~~`PHPMailer/htmlfilter.php`~~ (`PHPMailer/extras/htmlfilter.php`) | ~~Llaves para índices de cadena (eliminadas en PHP 8.0); archivo sin uso~~ | ~~Eliminarlo~~ **Hecho** (retirado el directorio `PHPMailer/` 5.2.16 completo tras migrar a 6.x) | `php -l` limpio sobre 171 archivos propios |
| ~~PHP-006~~ ✅ | ~~`index.php:312-506` (4 bloques `do…while`), `catalogo.php:95`~~ | ~~Con tablas vacías, PHP 8 emite warnings que ensucian el log y rompen respuestas AJAX~~ | ~~`while ($row = …)`; `isset()` / `?? null`~~ **Hecho** (`while ($row_...)`, `?? ''` en `index.php` y guardas `isset()` en `catalogo.php`) | `php -l` limpio (pendiente prueba con tablas vacías en staging) |

*Limpieza mecánica opcional de bajo riesgo:* el bloque muerto `if (PHP_VERSION < 6) { …get_magic_quotes_gpc()… }` (PHP-005, 66 archivos) puede eliminarse aquí o, mejor, junto con `GetSQLValueString` en 1-A ter.

### 0.5 PHPMailer 5.2.16 → 6.x (despliegue independiente)

PHPMailer 5.2.16 usa `__autoload()` (eliminado en PHP 8.0), está fuera de soporte y tiene CVEs de la rama 5.x. La 6.x cambia la API (`PHPMailer\PHPMailer\PHPMailer`, excepciones) y afecta a **14 archivos** que envían correo, así que:

1. ~~Instalar PHPMailer 6.x con Composer y **centralizar el envío en una sola función** (`lib/mailer.php`) para no tocar 14 veces la API la próxima vez.~~ ✅ **Hecho en local** (`composer.json` con `phpmailer/phpmailer:^6.9`, instalado v6.12.0 en `vendor/`, `lib/mailer.php` con `enviarCorreo()` y los 14 scripts migrados).
2. Probar en staging los envíos reales: registro, pedido/ticket, contacto, recuperación.
3. Desplegar como **commit independiente**; su rollback es revertir ese commit.

Nota: `vendor/` está en `.gitignore`; define cómo se despliega (ver Anexo A.5, D-2).

### 0.6 Batería de pruebas en staging bajo la versión objetivo

1. ~~`php -l` sobre todos los `.php` propios (excluyendo `Plantillas/`, `DistribucionDigital/`, `zebra_pagination/`, `font-awesome/`).~~ ✅ **Verificado en PHP 8.2.12 local** (171 archivos propios, 0 errores; repetir en staging bajo PHP 8.3/8.4).
2. Recorrer la lista de 0.1 con `error_reporting=E_ALL` y revisar el log.
3. Los **238 usos de `utf8_encode`/`utf8_decode`** emitirán `E_DEPRECATED` (no son fatales hasta PHP 9). En producción: `error_reporting = E_ALL & ~E_DEPRECATED` solo para el nivel de reporte, nunca con `@`; se eliminan de raíz en la Etapa 2-0.
4. Si 8.4 produce fallos que 8.3 no, **quedarse en 8.3** y reevaluar antes de dic-2027.

### 0.7 Cambio de versión en producción y rollback

1. Desplegar los parches de 0.4 **mientras producción sigue en la versión actual** y comprobar que nada se rompe.
2. En una ventana de poco tráfico, cambiar la versión de PHP del dominio desde el selector del panel de DreamHost.
3. En el mismo momento: `display_errors=Off`, `log_errors=On` con el log **fuera del webroot** (Dictamen 1.8 / SEC-024), para que los warnings de PHP 8 no se muestren a los visitantes.
4. Recorrer la lista de 0.1 en producción y vigilar el log durante 72 h.
5. **Rollback:** volver a seleccionar la versión anterior en el panel y revertir el último commit. Tener el respaldo de 0.2 a la mano.

### Criterios de salida del Paso 0

- [ ] Versión de PHP de producción documentada y diferencias repo↔producción resueltas.
- [x] Respaldo restaurado con éxito en pruebas. *(Confirmado por el responsable, 2026-12-27.)*
- [ ] Producción corre en PHP ≥ 8.3 (ninguna versión 7.x ni 8.2).
- [ ] Inicio, catálogo y `otros.php` funcionan sin error fatal.
- [x] ~~Edición de producto «otros» y tarifas de envío funcionan sin error fatal.~~ ✅ Reportado en staging PHP 8.4 (2026-12-27).
- [x] ~~0 `mysql_*` ejecutables; `php -l` limpio.~~ *(Verificados.)*
- [ ] El envío de correo funciona con PHPMailer 6.x. *(Migrado a `lib/mailer.php` + PHPMailer 6.12.0; confirmar envío SMTP real en ambiente de pruebas)*
- [ ] `display_errors=Off` en producción y el log está fuera del webroot.

---

## PARTE 1: DIAGNÓSTICO AUDITADO Y ESTADO ACTUAL DEL REPOSITORIO

### 1.1 Matriz de Hallazgos Confirmados en el Repositorio

| Área | Hallazgo Auditado | Evidencia en Código | Impacto / Riesgo | Prioridad |
|---|---|---|---|---|
| **Arquitectura** | Monolito procedimental sin separación de capas. Mezcla de SQL, HTML y lógica de sesión. | `index.php`, `carrito.php`, `pago.php`, `admin_ver_producto.php` | Cambios frágiles, imposibilidad de pruebas automatizadas y duplicación masiva. | **Alta** |
| **Acceso a Datos** | MySQLi procesal (`mysqli_query`), interpolación directa de `$_GET`/`$_POST` en sentencias SQL. | `producto_detalle.php` L42, `pago.php` L67/115, `carrito.php` L110 | Vulnerabilidad crítica a SQL Injection y falta de preparado de sentencias. | **CRÍTICA** |
| **Secretos y Seguridad** | Credenciales de BD en texto plano, contraseñas en comentarios y archivo `pass .txt` versionado. | `Connections/conexion.php` L23, `/pass .txt` | Compromiso total del servidor y base de datos. Rotación inmediata requerida. | **CRÍTICA** |
| **Codificación de Caracteres** | Inconsistencia de Charset (UTF-8 vs ISO-8859-1/latin1), uso masivo de `utf8_encode()`/`utf8_decode()`. | Presente en >80% de archivos PHP. `utf8_decode()` deprecado en PHP 8.2. | Corrupción de acentos ("mojibake"), fallos de búsqueda y bomba de tiempo para upgrade PHP. | **CRÍTICA** |
| **Catálogo y Géneros** | Desnormalización de datos (`productos` guarda cadenas; `genero`, `genero2`, `genero3` en campos de texto). | `productos` table schema, `busqueda.php`, `admin_nuevo_producto.php` | Un género secundario queda invisible en catálogo; sin integridad referencial. | **CRÍTICA** |
| **E-Commerce y Checkout** | Checkout en múltiples páginas (`pago.php`, `pago_paypal.php`). PayPal vía GET sin verificación IPN/Webhook. | `pago_paypal.php`, `pago_bancario.php` | Desincronización de pedidos/pagos, transacciones no idempotentes. | **CRÍTICA** |
| **Formularios y CSRF** | Falta de tokens CSRF en formularios POST. reCAPTCHA aislado solo en `procesa.php`. | Todos los formularios de carrito, checkout y administración. | Vulnerable a ataques CSRF y spam automatizado. | **CRÍTICA** |
| **SEO y Metadatos** | Sin `robots.txt` ni `sitemap.xml`. Metas `description` vacías. OG/Twitter incompletos. | Auditado en raíz y `firelinkPlantilla.php`. | Indexación deficiente en Google, visualizaciones pobres en redes sociales. | **Alta** |
| **Assets y Medios** | 1,517 carátulas (1,334 JPG / 168 JPEG) sin compresión WebP, subidas vía `move_uploaded_file` sin validar MIME real. | `sube_foto_portada.php`, carpeta `img/caratulas/` | LCP y TTFB muy elevados, riesgo de carga de archivos maliciosos. | **Alta** |
| **CSS y Javascript** | Bootstrap 3.x (2013), estilos inline masivos, 2 copias de jQuery (1.11.x), archivos JS dinámicos en PHP. | `css/style.css` (2,241 L), `jquery.js` (91 KB), `js_aplica_cupon.php` | Carga pesada (315 KB CSS), layout no responsivo moderno, mantenimiento complejo. | **Alta** |
| **Runtime PHP** | Producción probablemente en PHP 5.6/7.0 (sin soporte) o con código distinto al repositorio; el código no ejecuta en PHP ≥ 7. | `index.php:606`, `catalogo.php:355`, `otros.php:249,251`, `admin_ver_producto_otro.php:354-360`, `admin_precio_envios.php:59,90` | Sin parches de seguridad del lenguaje; imposible actualizar sin romper inicio y catálogo. | **CRÍTICA** (Paso 0) |
| **Archivos y repositorio expuestos** | Repositorio remoto **público** con credenciales; dump `script_BD/fonartecommerce.sql` (con usuarios admin y contraseñas en texto plano) descargable por HTTP. | SEC-001, SEC-005 | Exfiltración de datos personales y toma de control del hosting. | **CRÍTICA** |
| **Autorización** | Endpoints `ajax_contenido_*.php` sin sesión: un anónimo puede borrar productos, editar precios y aprobar pedidos. Un cliente puede leer pedidos ajenos. | SEC-009/010/011/013 | Manipulación total sin autenticarse. | **CRÍTICA** |
| **Autenticación y precio** | SQL Injection en el login de administración y de clientes; contraseñas en texto plano/MD5; precio, artista y álbum del carrito viajan por URL. | `login.php:57`, SEC-006/007/008/017 | Bypass de login y fraude económico directo. | **CRÍTICA** |
| **XSS** | Salida sin escapar (204 puntos) y XSS almacenado del formulario de registro hacia el administrador. | SEC-014/015/016 | Secuestro de la sesión del administrador. | **Alta** |
| **Dependencias** | PHPMailer 5.2.16 (EOL, incompatible con PHP 8, 14 archivos), jQuery 1.6.4 / 1.11.1 / 1.12.0, Bootstrap 3.3.6, Font Awesome 4. | MNT-007, SEC-025 | CVEs conocidos; bloquea actualizar PHP. | **Alta** |

---

### 1.2 Estructura Exhaustiva de la Base de Datos Legacy (`fonartecommerce`)

A continuación se documenta el esquema real de las 24 tablas extraídas directamente del script de inicialización `script_BD/fonartecommerce.sql`:

#### 1. `carrito`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_usr` | `int` | Identificador de usuario o sesión, NOT NULL |
| `id_producto` | `int` | ID del producto, NOT NULL |
| `id_producto_fonarte` | `text` | Código clave Fonarte, utf8_unicode_ci |
| `tipo` | `text` | Tipo de producto (Físico/Digital), utf8_unicode_ci |
| `artista` | `text` | Nombre del artista (desnormalizado), utf8_unicode_ci |
| `album` | `text` | Título del álbum (desnormalizado), utf8_unicode_ci |
| `precio` | `int` | Precio unitario |
| `cantidad` | `int` | Cantidad de unidades, NOT NULL |
| `fecha` | `date` | Fecha de adición, NOT NULL |
| `hora` | `time` | Hora de adición, NOT NULL |

#### 2. `categoria`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `nombre` | `text` | Nombre de la categoría (CD, Vinil, DVD), NOT NULL |
| `estatus` | `int` | Estado (1=Activo, 0=Inactivo), NOT NULL |

#### 3. `cat_otros`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `nombre` | `text` | Nombre de categoría de mercancía/merch, NOT NULL |
| `estatus` | `int` | Estado, NOT NULL |

#### 4. `cat_tallas`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `talla` | `varchar(4)` | Identificador de talla (S, M, L, XL), NOT NULL |
| `estatus` | `int` | Estado, NOT NULL |

#### 5. `contacto`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `nombre` | `text` | Nombre de quien contacta, NOT NULL |
| `email` | `text` | Correo electrónico, NOT NULL |
| `telefono` | `text` | Teléfono de contacto, NOT NULL |
| `comentario` | `text` | Mensaje del formulario, NOT NULL |
| `fecha` | `date` | Fecha de envío, NOT NULL |
| `hora` | `time` | Hora de envío, NOT NULL |

#### 6. `cupon`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `codigo` | `text` | Código promocional, utf8_unicode_ci, NOT NULL |
| `medida` | `text` | Tipo de cupon (Porcentaje/Monto), utf8_unicode_ci, NOT NULL |
| `descuento` | `int` | Valor del descuento, NOT NULL |
| `vencimiento` | `date` | Fecha límite de validez, NOT NULL |
| `mas_de` | `int` | Monto mínimo de compra requerida, NOT NULL |
| `fecha_creacion` | `date` | Fecha de registro, NOT NULL |
| `fecha_uso` | `date` | Fecha de aplicación, NOT NULL |
| `usado_por_pedido` | `int` | ID del pedido donde se consumió |
| `estatus` | `text` | Estado del cupón, utf8_unicode_ci, NOT NULL |

#### 7. `direcciones`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_usr` | `int` | ID del usuario propietario, NOT NULL |
| `calle` | `text` | Calle y número, utf8_unicode_ci |
| `colonia` | `text` | Colonia / Barrio, utf8_unicode_ci |
| `muni_dele` | `text` | Municipio o Alcaldía, utf8_unicode_ci |
| `cp` | `text` | Código Postal, utf8_unicode_ci |
| `n_ext` | `text` | Número exterior, utf8_unicode_ci |
| `n_int` | `text` | Número interior, utf8_unicode_ci |
| `id_pais` | `int` | FK a tabla `pais` |
| `pais` | `text` | Nombre del país, utf8_unicode_ci |
| `id_estado` | `int` | FK a tabla `estado` |
| `estado` | `text` | Nombre del estado, utf8_unicode_ci |
| `entre_calle_1` | `text` | Referencia vial 1, utf8_unicode_ci |
| `entre_calle_2` | `text` | Referencia vial 2, utf8_unicode_ci |
| `nombre_recibe` | `text` | Nombre del destinatario, utf8_unicode_ci |
| `tel_recibe` | `text` | Teléfono del destinatario, utf8_unicode_ci |
| `estatus` | `int` | Estado de la dirección, NOT NULL |

#### 8. `d_semana` (Discos de la Semana)
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_producto` | `int` | ID del producto destacado, NOT NULL |

#### 9. `envios`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `region` | `text` | Región o zona de envío, utf8_unicode_ci, NOT NULL |
| `precio` | `int` | Costo de envío, NOT NULL |
| `descripcion` | `text` | Detalles del servicio de mensajería, utf8_unicode_ci, NOT NULL |

#### 10. `en_detalle` (Productos Destacados en Detalle)
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_producto` | `int` | ID del producto, NOT NULL |

#### 11. `estado`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `ubicacionpaisid` | `int` | ID del país al que pertenece, NOT NULL |
| `estadonombre` | `text` | Nombre del estado/provincia, utf8_unicode_ci, NOT NULL |

#### 12. `estatus_cupones`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `estatus` | `text` | Nombre del estado de cupón, utf8_unicode_ci, NOT NULL |
| `descripcion` | `text` | Descripción detallada, utf8_unicode_ci, NOT NULL |

#### 13. `estatus_forma_pago`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `estatus` | `int` | Código numérico de estatus, NOT NULL |
| `descripcion` | `text` | Descripción del estado de pago, utf8_unicode_ci, NOT NULL |

#### 14. `genero`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `nombre` | `text` | Nombre del género musical, NOT NULL |
| `estatus` | `int` | Estado, NOT NULL |

#### 15. `lanzamientos`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_producto` | `int` | ID del producto destacado en nuevos lanzamientos, NOT NULL |

#### 16. `novedades`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_producto` | `int` | ID del producto destacado en novedades, NOT NULL |

#### 17. `pais`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `paisnombre` | `varchar(250)` | Nombre del país, utf8_unicode_ci, NOT NULL |

#### 18. `pedido`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_usuario` | `int` | FK a `usuarios_ecommerce`, NOT NULL |
| `id_direccion` | `int` | FK a `direcciones`, NOT NULL |
| `forma_pago` | `text` | Método de pago (PAYPAL, DEPOSITO), utf8_unicode_ci, NOT NULL |
| `subtotal_productos` | `int` | Monto subtotal |
| `id_envio` | `int` | FK a `envios` |
| `precio_envio` | `int` | Costo de envío aplicado |
| `total` | `int` | Monto total transaccionado |
| `cupon_aplicado` | `text` | Código de cupón usado, utf8_unicode_ci |
| `estatus` | `int` | Código numérico de estatus, NOT NULL |
| `descripcion_estatus` | `text` | Descripción del estatus (PENDIENTE, APROBADO), NOT NULL |
| `fecha` | `date` | Fecha de creación del pedido, NOT NULL |
| `hora` | `time` | Hora de creación, NOT NULL |

#### 19. `pedido_productos`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `id_pedido` | `int` | FK a `pedido`, NOT NULL |
| `id_producto` | `int` | FK a `productos`, NOT NULL |
| `id_producto_fonarte` | `text` | Clave Fonarte, utf8_unicode_ci |
| `tipo` | `text` | Tipo de producto, utf8_unicode_ci |
| `artista` | `text` | Nombre del artista snapshot, utf8_unicode_ci |
| `album` | `text` | Título del álbum snapshot, utf8_unicode_ci |
| `cantidad` | `int` | Cantidad comprada, NOT NULL |
| `precio` | `int` | Precio unitario base, NOT NULL |
| `precio_final` | `int` | Precio final cobrado, NOT NULL |
| `fecha_hora` | `date` | Fecha del registro, NOT NULL |

#### 20. `precios`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `clave` | `text` | Clave del nivel de precio (ej. A, B, C), NOT NULL |
| `precio` | `int` | Monto del precio en MXN, NOT NULL |

#### 21. `productos`
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `sku` | `text` | Código de barras / SKU, NOT NULL |
| `id_fonarte` | `text` | Clave del catálogo Fonarte, NOT NULL |
| `clave_precio` | `text` | Clave de precio relacionada a tabla `precios`, NOT NULL |
| `artista` | `text` | Nombre del artista principal, NOT NULL |
| `album` | `text` | Título del álbum o producción, NOT NULL |
| `genero` | `text` | ID o nombre de género principal, NOT NULL |
| `genero2` | `text` | ID o nombre de género secundario, NOT NULL |
| `genero3` | `text` | ID o nombre de género terciario, NOT NULL |
| `categoria` | `int` | FK a `categoria` (CD, Vinil, DVD), NOT NULL |
| `play` | `text` | Enlace a Google Play Music / YouTube Music |
| `spotify` | `text` | Enlace directo a Spotify |
| `itunes` | `text` | Enlace directo a Apple Music / iTunes |
| `amazon` | `text` | Enlace directo a tienda Amazon |
| `google` | `text` | Enlace alternativo Google |
| `amazon_mu` | `text` | Enlace a Amazon Music |
| `youtube` | `text` | Enlace a canal/video YouTube |
| `deezer` | `text` | Enlace directo a Deezer |
| `tidal` | `text` | Enlace directo a Tidal |
| `ruta_img` | `text` | Ruta de la portada principal |
| `ruta_img_2` | `text` | Ruta de portada contraportada/secundaria |
| `video` | `text` | Enlace o ID de video promocional |
| `descripcion` | `text` | Reseña o descripción del producto |
| `fecha_alta` | `date` | Fecha de registro en sistema, NOT NULL |
| `hora_alta` | `time` | Hora de registro en sistema, NOT NULL |
| `prendido` | `int` | Interruptor visible (1=Publicado, 0=Oculto), NOT NULL |
| `estatus` | `text` | Estado comercial (`ACTIVO`, `INACTIVO`, `DIGITAL`), NOT NULL |
| `firelink` | `text` | Identificador de plantilla Firelink |
| `p` | `text` | Atributo promocional / destacado |
| `promo` | `text` | Indicador de precio o campaña en promoción |

#### 22. `productos_otros` (Merchandising y Tallas)
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `sku` | `text` | SKU del ítem, NOT NULL |
| `id_fonarte` | `text` | Clave Fonarte, NOT NULL |
| `clave_precio` | `text` | Clave de precio, NOT NULL |
| `artista` | `text` | Artista o marca relacionada, NOT NULL |
| `tipo` | `int` | FK a `cat_otros`, NOT NULL |
| `s` | `int` | Inventario disponible Talla Small |
| `m` | `int` | Inventario disponible Talla Medium |
| `l` | `int` | Inventario disponible Talla Large |
| `ruta_img` | `text` | Imagen principal, NOT NULL |
| `ruta_img_2` | `text` | Imagen secundaria, NOT NULL |
| `descripcion` | `text` | Descripción del producto, NOT NULL |
| `fecha_alta` | `date` | Fecha de alta, NOT NULL |
| `hora_alta` | `time` | Hora de alta, NOT NULL |
| `prendido` | `int` | Estado de publicación, NOT NULL |
| `estatus` | `text` | Estatus comercial, NOT NULL |

#### 23. `usuarios` (Administradores)
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `nombre` | `text` | Nombre del usuario admin, NOT NULL |
| `apepat` | `text` | Apellido paterno, NOT NULL |
| `apemat` | `text` | Apellido materno, NOT NULL |
| `usr` | `text` | Nombre de usuario / login, NOT NULL |
| `psw` | `text` | Contraseña en texto plano o hash antiguo, NOT NULL |
| `nivel` | `int` | Nivel de permisos / Rol, NOT NULL |
| `estatus` | `varchar(1)` | Estado (A=Activo, I=Inactivo), NOT NULL |
| `iframe` | `text` | Configuración o widget personalizado |

#### 24. `usuarios_ecommerce` (Clientes de la Tienda)
| Columna | Tipo | Detalles |
|---|---|---|
| `id` | `int` | PRIMARY KEY, AUTO_INCREMENT, NOT NULL |
| `nombre` | `text` | Nombre del cliente, utf8_unicode_ci, NOT NULL |
| `apepat` | `text` | Apellido paterno, utf8_unicode_ci, NOT NULL |
| `apemat` | `text` | Apellido materno, utf8_unicode_ci, NOT NULL |
| `email` | `text` | Correo electrónico de acceso, utf8_unicode_ci, NOT NULL |
| `psw` | `text` | Contraseña en texto plano o MD5, utf8_unicode_ci, NOT NULL |
| `fecha_alta` | `datetime` | Fecha y hora de registro, NOT NULL |
| `estatus` | `int` | Estado del usuario (1=Activo, 0=Bloqueado), NOT NULL |

---

### 1.3 Mapa de Relaciones Legacy (Diagrama ER)

```mermaid
erDiagram
    usuarios_ecommerce ||--o{ pedido : "realiza (id_usuario)"
    usuarios_ecommerce ||--o{ direcciones : "tiene (id_usr)"
    usuarios_ecommerce ||--o{ carrito : "agrega a (id_usr)"

    direcciones ||--o{ pedido : "se usa en (id_direccion)"
    pais ||--o{ direcciones : "pertenece a (id_pais)"
    estado ||--o{ direcciones : "pertenece a (id_estado)"
    pais ||--o{ estado : "contiene (ubicacionpaisid)"

    envios ||--o{ pedido : "método de envío (id_envio)"

    pedido ||--|{ pedido_productos : "contiene (id_pedido)"
    cupon |o--o{ pedido : "aplica en (cupon_aplicado = codigo)"
    
    productos ||--o{ pedido_productos : "se vende en (id_producto)"
    productos ||--o{ carrito : "se añade a (id_producto)"

    categoria ||--o{ productos : "clasifica (categoria)"
    genero ||--o{ productos : "clasifica (genero, genero2, genero3)"
    precios ||--o{ productos : "define costo (clave = clave_precio)"

    productos ||--o| d_semana : "destacado en (id_producto)"
    productos ||--o| en_detalle : "destacado en (id_producto)"
    productos ||--o| lanzamientos : "destacado en (id_producto)"
    productos ||--o| novedades : "destacado en (id_producto)"
```

---

## PARTE 2: MODELO OBJETIVO DE DATOS Y ARQUITECTURA DE BÚSQUEDA

### 2.1 Esquema Normalizado Objetivo (`utf8mb4_unicode_ci`, InnoDB, FKs)

Para desacoplar el monolito y permitir la extensibilidad a CMS de landings, métricas first-party y multisello, se define el modelo normalizado por dominios:

```
+-----------------------------------------------------------------------------------+
|                                 DOMINIOS OBJETIVO                                 |
+-----------------------------------------------------------------------------------+
| 1. IDENTIDAD EDITORIAL : artists, artist_aliases, releases, release_artists,     |
|                          genres, release_genres, labels                           |
| 2. OFERTA / FORMATOS  : products, product_formats, inventory, price_lists        |
| 3. MEDIOS DIGITALES   : media_assets, release_assets, digital_downloads           |
| 4. PLATAFORMAS/LINKS  : platforms, outbound_links, short_links, destinations      |
| 5. COMERCIO / PEDIDOS : carts, cart_items, orders, order_items, payments          |
| 6. PRIVACIDAD / CRM   : users, contacts, contact_consents, tracking_events        |
+-----------------------------------------------------------------------------------+
```

- **`releases`**: Representa la obra musical/editorial (Single, EP, Álbum, Libro, Merch).
- **`release_genres`**: Tabla pivote Muchos-a-Muchos que elimina la limitación rígida de 3 géneros.
- **`products`**: Representa la unidad vendible comercialmente (SKU, Formato: CD, VINYL, CASSETTE, DVD, DIGITAL, MERCH).
- **`order_items`**: Conserva la evidencia inmutable del título, SKU, precio e impuestos cobrados al momento exacto de la transacción.

---

### 2.2 Estrategia de Búsqueda Normalizada y Tolerante a Fallos

1. **Normalización Unicode en PHP:** Función `normalizarTexto($string)` que remueve diacríticos (acentos, diéresis), convierte a minúsculas, remueve caracteres especiales y colapsa espacios.
2. **Tabla Proyección `catalog_search`:**
```sql
CREATE TABLE catalog_search (
    release_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NULL,
    title_normalized VARCHAR(255) NOT NULL,
    artist_normalized VARCHAR(255) NOT NULL,
    genre_normalized VARCHAR(255) NOT NULL,
    sku_normalized VARCHAR(100) NULL,
    format_type VARCHAR(50) NOT NULL,
    is_available TINYINT(1) DEFAULT 1,
    release_date DATE NULL,
    PRIMARY KEY (release_id, format_type),
    FULLTEXT KEY ft_search (title_normalized, artist_normalized, genre_normalized, sku_normalized)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
3. **Casos de Aceptación:**
   - Búsqueda `leon` encuentra coincidentes con `León`.
   - Búsqueda `real   de catorce` encuentra `Real de Catorce`.
   - Coincidencias en géneros secundarios (`genero2`/`genero3`) devuelven el producto correctamente.

---

## PARTE 3: PLAN DE MODERNIZACIÓN DETALLADO POR ETAPAS

---

### ETAPA 1 · Infraestructura Base, Seguridad, PDO y Git

> **Alcance de la Etapa 1:** establecer una base segura, mantenible y reversible sin alterar el funcionamiento público ni reescribir el sistema. Cada bloque (1-A … 1-H) se revisa, prueba y despliega de forma independiente. **No hay cambios de esquema de base de datos** (van en 2-0, 2-A y 5-C) **y el carrito no se migra a AJAX** (va en 3-A). Requiere el Paso 0 cerrado o en curso.

#### 1-A · Gestión de Secretos, `.gitignore` y Estructura de Proyecto

> **Prerrequisitos reportados como completos (2026-12-27):** respaldo restaurado, credenciales rotadas y repositorio remoto privado. La purga del historial no se realizó en este avance.

1. **Secuencia de contención de secretos** (el orden importa; Dictamen 0.1–0.5):
   1. **Respaldo privado** de la base y de `img/` (ya hecho en el Paso 0.2).
   2. **Rotar** todas las credenciales expuestas —hosting, BD de producción y de prueba, cuentas de correo, GitHub, claves reCAPTCHA— y **regenerar** los códigos de doble factor. Comprobar que las antiguas ya no autentican.
   3. **Privatizar el repositorio remoto** (hoy responde HTTP 200 de forma anónima). Verificar con `curl` anónimo → 404.
   4. **Purgar el historial de Git** (`git filter-repo`) de `pass .txt`, `Connections/conexion.php`, `configuraciones_email.php` y `script_BD/*.sql`; push forzado y aviso a todos los clones. Es una reescritura de historial: respaldo total previo y coordinación del equipo. Confirmar antes si `pass .txt` fue rastreado históricamente; **rotar antes de eliminar**.
   5. **Retirar del webroot** el dump, `pass .txt`, los `.xlsx`/`.docx`, `pasos.txt`, `htaccess` y `*.DS_Store`; bloquearlos además en `.htaccess` (1-B). *(Nota: `implementation_plan.md` y `DICTAMEN_TECNICO.md` ya fueron movidos a `auditoria_tecnica/`, bloqueada por `auditoria_tecnica/.htaccess` con `Require all denied`).*
   6. **Revisar los registros del hosting desde 2019** (accesos, panel, base de datos) para saber si los secretos fueron explotados (P-14).
   7. Revisar qué archivos sensibles están **rastreados** por Git aunque `.gitignore` los cubra (`git rm --cached` si hace falta).
2. **`.gitignore` Definitivo:**
```gitignore
# macOS / Windows
.DS_Store
Thumbs.db

# Credenciales y variables de entorno
Connections/conexion_produccion.php
pass*.txt
*.env
config.local.php

# Assets subidos por usuarios (no versionar binarios pesados)
img/caratulas/
img/slider/uploads/
img/banners/uploads/

# Archivos de trabajo y respaldos
*.xlsx
*.bak
pruebas.php
prueba.php
sdss.php
*_RESPALDO*.php

# Volcados de base de datos (el esquema versionado vive en database/migrations/)
script_BD/*.sql

# PHP logs
*.log
php_errors.log
vendor/
```

3. **Estructura del `README.md` Corporativo:**
```markdown
# Fonarte Latino — CMS de Catálogo Musical

## Arquitectura
- Backend: PHP 8.3+ (PDO MySQL)
- Base de datos: MySQL 5.7+ / 8.0 (fonartecommerce)
- Frontend: Vanilla CSS (Custom Properties) + Vanilla JS ES6
- Hosting: Apache (DreamHost Shared Hosting / HTTPS)

## Configuración Local y Producción
Copiar `config.example.php` a `config.local.php` y definir variables de entorno:
- `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_CHARSET`
```

**Criterio de salida de 1-A:** no hay secretos activos en archivos rastreados ni en el historial; las credenciales antiguas no autentican; el repositorio es privado; ninguna ruta sensible responde 200; `Connections/conexion.php` lee configuración local o variables de entorno y no hay configuración de producción lista para subirse por error.

---

#### 1-A bis · Contención de seguridad de aplicación (Dictamen Fase 0)

Los fallos que permiten, hoy y sin autenticarse, borrar productos, aprobar pedidos o evadir el login. Son independientes entre sí y pueden hacerse en paralelo. **Se prueban en staging, nunca contra producción** (P-03, P-08).

| Acción | Hallazgo | Criterio de aceptación | Prueba de regresión |
|---|---|---|---|
| Guarda común de sesión + método `POST` + token CSRF en los 11 endpoints funcionales `ajax_contenido_*.php`. **Riesgo medio:** puede romper modales si la sesión caduca. | SEC-009, SEC-010 | Petición anónima → 401/403 sin efectos | Prueba automatizada anónima sobre los 11 endpoints |
| Convertir los dos inicios de sesión (`login.php`, `cuenta.php`) a sentencias preparadas | SEC-006, SEC-007 | Inyección clásica rechazada | `' OR '1'='1` en ambos formularios |
| Quitar `precio`, `artista`, `album` e `id_producto_fonarte` de la URL del carrito; el servidor lee el precio del catálogo y valida `cantidad`. **Riesgo medio:** toca el flujo de compra. | SEC-017 | El pedido refleja siempre el precio de catálogo | Precio manipulado y cantidad negativa |
| Exigir sesión administrativa y validar fechas en `reporte_excel.php` | SEC-013 | Exportación anónima rechazada | `POST` anónimo → 401 |
| Verificar la propiedad del pedido en `ajax_contenido_ticket.php` y `estampa.php` | SEC-011 | Un cliente no puede leer pedidos ajenos | Dos sesiones distintas |

> **Avance local (2026-12-27):** guardas de sesión y CSRF implementadas en los endpoints de esta etapa; la confirmación de pago ya no modifica el pedido por `GET` y las operaciones sobre direcciones validan su propietario. Pruebas CLI: CSRF válido aceptado, token inválido rechazado (403), acceso anónimo rechazado (401) en las rutas protegidas y método no permitido rechazado (405). **Pendiente:** prueba funcional con base de datos en staging; no se desplegó a producción.

**Criterio de salida de 1-A bis:** ningún endpoint de escritura es alcanzable anónimo; ambos logins resisten inyección; el precio sale siempre del servidor.

---

#### 1-A ter · Capa de acceso a datos PDO

1. **Conexión central** `Connections/conexion_pdo.php`, que usan todos los snippets de este plan:

```php
<?php
// Configuración desde variables de entorno (ver README). No versionar credenciales.
$charset = getenv('DB_CHARSET');   // OBLIGATORIA: debe coincidir con la conexión mysqli vigente
if (!$charset) { throw new RuntimeException('DB_CHARSET no definido'); }   // hasta completar 2-0 (ver Anexo A.5, D-3)

$dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', getenv('DB_HOST'), getenv('DB_NAME'), $charset);
$pdo = new PDO($dsn, getenv('DB_USER'), getenv('DB_PASS'), [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);
```

   En hosting compartido las variables de entorno pueden no estar disponibles para PHP; alternativa: `config.local.php` **fuera del document root**, incluido con `require`.

2. **Orden de migración de consultas** (de mayor a menor riesgo): login de administración y clientes → carrito, pago y cupones → endpoints `ajax_contenido_*.php` → el resto (~45 puntos de concatenación, Dictamen §11.2).
3. Al migrar un archivo, **eliminar su copia de `GetSQLValueString`** (66 copias, con el escapado comentado) y el bloque muerto de `get_magic_quotes_gpc`. No «arreglar» agregando `mysqli_real_escape_string` en cada archivo: es exactamente el estado que produjo la inyección.
4. Sustituir los 267 `die(mysqli_error())` por manejo controlado (mensaje genérico + registro en el log).
5. Contraseñas: migrar a `password_hash` / `password_verify` con rehash progresivo y forzar el cambio de las administrativas (SEC-008). Requiere un flujo de cambio de contraseña; riesgo alto, esfuerzo grande.
6. Sesión endurecida (HttpOnly, Secure, SameSite, `use_strict_mode`, regeneración tras login) y no guardar la contraseña en sesión (SEC-021/027). Token CSRF en todos los formularios y solo `POST` para escrituras (SEC-018). Escapar en la emisión con `htmlspecialchars(..., ENT_QUOTES)` en los 204 puntos (SEC-014/016).

**Criterio de salida de 1-A ter:** 0 concatenaciones de entrada en SQL; ninguna contraseña legible en la base; `POST` sin token → 403; ninguna emisión sin escapar de datos de BD. (Cierra la batería P-03, P-09 y P-17.)

---

#### 1-B · Configuración de Servidor `.htaccess` Corporativo Completo

> **Fusionar con el `.htaccess` vigente, no reemplazarlo a ciegas:** ya fuerza HTTPS y `AddDefaultCharset`, y puede tener reglas que el sitio usa hoy. Verificar después con `curl -I` cada ruta sensible (→ 403/404) y las cabeceras (P-11). `/.git/config` debe responder 404; mover `.git` fuera del webroot.

```apache
# ==========================================
# FONARTE LATINO — .htaccess de Producción
# Apache / DreamHost Shared Hosting
# ==========================================

AddDefaultCharset UTF-8
Options -Indexes

# Forzar HTTPS
RewriteEngine on
RewriteCond %{HTTPS} !=on
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

# Cabeceras de Seguridad OWASP
<IfModule mod_headers.c>
  Header always set X-Frame-Options "SAMEORIGIN"
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
  Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
</IfModule>

# Compresión Gzip
<IfModule mod_deflate.c>
  AddOutputFilterByType DEFLATE text/html text/css application/javascript text/xml image/svg+xml
</IfModule>

# Caché de Assets Estáticos
<IfModule mod_expires.c>
  ExpiresActive On
  ExpiresByType image/jpeg "access plus 1 month"
  ExpiresByType image/webp "access plus 1 month"
  ExpiresByType text/css "access plus 1 week"
  ExpiresByType application/javascript "access plus 1 week"
</IfModule>

# Bloqueo de carpetas sensibles (por RUTA de directorio, no por nombre de archivo)
RewriteRule ^(Connections|script_BD|mail|bin|newsLetter|storage|\.git)(/|$) - [F,L]

# Bloqueo de archivos sensibles por nombre/extensión
<FilesMatch "(^\.env|^pass.*\.txt$|^pasos\.txt$|^htaccess$|\.(sql|bak|log|xlsx|docx|md)$)">
  Require all denied
</FilesMatch>

# NOTA: no se bloquea ^ajax_ en bloque: el sitio los invoca desde el navegador (.load()).
# Su protección es la guarda de sesión + CSRF de la etapa 1-A bis.

# ---- RUTAS SEMÁNTICAS REESCRIBIBLES ----
RewriteRule ^$                         index.php [L]
RewriteRule ^catalogo/?$               catalogo.php [L]
RewriteRule ^contacto/?$               contacto.php [L]
RewriteRule ^distribucion/?$           digital.php [L]
RewriteRule ^nosotros/?$               fonarte_latino.php [L]
RewriteRule ^aviso-privacidad/?$       aviso_privacidad.php [L]

# Panel Admin
RewriteRule ^panel-admin/?$            login.php [L]

# Slugs SEO
RewriteRule ^disco/([0-9]+)/([a-z0-9_-]+)/?$ producto_detalle.php?id_producto=$1 [L,QSA]
RewriteRule ^catalogo/(vinil|cd|dvd|colecciones)/?$ catalogo_router.php?tipo=$1 [L,QSA]
RewriteRule ^genero/([a-z0-9-]+)/?$    genero_router.php?slug=$1 [L,QSA]
RewriteRule ^artista/([a-z0-9-]+)/?$   artista_router.php?slug=$1 [L,QSA]

# Redirecciones Resilientes y Landings
RewriteRule ^firelink/([0-9]+)/?$      firelinkPlantilla.php?id_producto=$1 [L]
RewriteRule ^streaming/([0-9]+)/([a-z]+)/?$ streaming_redirect.php?id=$1&plataforma=$2 [L]
RewriteRule ^l/([a-z0-9_-]+)/?$        landing_view.php?slug=$1 [L]
RewriteRule ^link/([a-z0-9_-]+)/?$      shortlink_redirect.php?slug=$1 [L]

# Sitemap XML Dinámico
RewriteRule ^sitemap\.xml$             sitemap_generator.php [L]
```

---

#### 1-C · Plantilla Meta SEO, Sitemap XML y Analytics

**Archivo `includes/head_meta.php`:**
```php
<?php
// Uso: include('includes/head_meta.php');
$meta_title       = $meta_title ?? 'Fonarte Latino | Música Independiente de México';
$meta_description = $meta_description ?? 'Fonarte Latino es uno de los sellos líderes en distribución física y digital de música independiente.';
$og_image         = $og_image ?? 'https://www.fonartelatino.com/img/og-default.jpg';
$og_url           = $og_url ?? 'https://www.fonartelatino.com' . $_SERVER['REQUEST_URI'];
$og_type          = $og_type ?? 'website';
?>
<meta charset="UTF-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title><?= htmlspecialchars($meta_title) ?></title>
<meta name="description" content="<?= htmlspecialchars($meta_description) ?>">
<meta name="robots" content="index, follow">
<link rel="canonical" href="<?= htmlspecialchars($og_url) ?>">

<!-- Open Graph -->
<meta property="og:type"        content="<?= htmlspecialchars($og_type) ?>">
<meta property="og:title"       content="<?= htmlspecialchars($meta_title) ?>">
<meta property="og:description" content="<?= htmlspecialchars($meta_description) ?>">
<meta property="og:image"       content="<?= htmlspecialchars($og_image) ?>">
<meta property="og:url"         content="<?= htmlspecialchars($og_url) ?>">
<meta property="og:site_name"   content="Fonarte Latino">

<!-- Twitter Card -->
<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:title"       content="<?= htmlspecialchars($meta_title) ?>">
<meta name="twitter:description" content="<?= htmlspecialchars($meta_description) ?>">
<meta name="twitter:image"       content="<?= htmlspecialchars($og_image) ?>">
```

**Archivo `sitemap_generator.php`:**
```php
<?php
require_once('Connections/conexion_pdo.php');
header('Content-Type: application/xml; charset=UTF-8');

$base = 'https://www.fonartelatino.com';
$stmt = $pdo->query("SELECT id, artista, album FROM productos WHERE prendido=1 ORDER BY fecha_alta DESC LIMIT 5000");

echo '<?xml version="1.0" encoding="UTF-8"?>';
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

$statics = ['/', '/catalogo', '/contacto', '/distribucion', '/nosotros'];
foreach ($statics as $p) {
    echo "<url><loc>{$base}{$p}</loc><changefreq>weekly</changefreq><priority>0.8</priority></url>";
}

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $row['artista'] . '-' . $row['album']));
    $url  = "{$base}/disco/{$row['id']}/{$slug}";
    echo "<url><loc>" . htmlspecialchars($url) . "</loc><changefreq>monthly</changefreq><priority>0.6</priority></url>";
}
echo '</urlset>';
```

**Archivo `robots.txt`:**
```
User-agent: *
Disallow: /Connections/
Disallow: /script_BD/
Disallow: /admin_
Disallow: /ajax_
Disallow: /storage/
Disallow: /login.php

Allow: /catalogo
Allow: /disco/
Allow: /genero/
Allow: /artista/
Allow: /l/

Sitemap: https://www.fonartelatino.com/sitemap.xml
```

---

#### 1-D · Modernización de CSS y Desacoplamiento de Javascript

**Variables Nativa CSS en `css/style.css`:**
```css
:root {
  --color-primary:    #244e58;
  --color-secondary:  #FDBE33;
  --color-dark:       #20212B;
  --color-text:       #555555;
  --color-heading:    #222222;
  --color-bg:         #ffffff;
  --color-border:     #e5e5e5;
  --font-main:        'Roboto Condensed', system-ui, sans-serif;
  --radius-sm:        4px;
  --radius-md:        8px;
}
```


**Reglas de ejecución (diseño estable, sin cambios visuales):**

1. Añadir el bloque `:root` en la parte superior de `css/style.css`.
2. Inventariar colores, tipografías y reglas repetidas en las hojas de estilo activas.
3. Reemplazar valores de color por variables CSS de forma gradual, por bloque visual, comprobando las páginas afectadas.
4. Crear `css/components/` solo para componentes ya reutilizables, empezando por uno: tarjetas de catálogo, botones de streaming o panel administrativo.
5. Firelink: corregir primero la carga duplicada de `estiloFirelink1.css` en `firelinkPlantilla.php`; comparar visualmente antes de fusionar `estiloFirelink1.css` y `estiloFirelink3.css`.
6. **No actualizar Bootstrap ni eliminar compatibilidad heredada** en esta etapa (Bootstrap 3→5 rompe la rejilla `.col-xs-*`, `panel`/`well` y glyphicons en todas las páginas; se planifica aparte).

**Criterio de salida de 1-D:** el diseño se mantiene estable y los valores corporativos se centralizan progresivamente en variables CSS.

---

#### 1-E · Procesamiento de Imágenes (Optimización GD WebP)

**Archivo `includes/image_processor.php`:**
```php
<?php
function convertirAWebP(string $origen, string $destino, int $calidad = 80): bool {
    if (!extension_loaded('gd')) return false;
    $info = getimagesize($origen);
    if (!$info) return false;
    
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $img = imagecreatefromjpeg($origen); break;
        case IMAGETYPE_PNG:  $img = imagecreatefrompng($origen);  break;
        case IMAGETYPE_GIF:  $img = imagecreatefromgif($origen);  break;
        default: return false;
    }
    
    $ancho_orig = imagesx($img);
    $alto_orig  = imagesy($img);
    $max        = 800;
    
    if ($ancho_orig > $max || $alto_orig > $max) {
        $ratio   = min($max / $ancho_orig, $max / $alto_orig);
        $nuevo_w = (int)($ancho_orig * $ratio);
        $nuevo_h = (int)($alto_orig  * $ratio);
        $nuevo   = imagecreatetruecolor($nuevo_w, $nuevo_h);
        imagecopyresampled($nuevo, $img, 0, 0, 0, 0, $nuevo_w, $nuevo_h, $ancho_orig, $alto_orig);
        $img = $nuevo;
    }
    
    $webpPath = preg_replace('/\.(jpe?g|png|gif)$/i', '.webp', $destino);
    imagewebp($img, $webpPath, $calidad);
    imagedestroy($img);
    return file_exists($webpPath);
}
```

---

#### 1-F · Modernización de JavaScript por flujo funcional

1. Documentar, para cada formulario: página, script cliente, endpoint PHP y comportamiento esperado.
2. Migrar en este orden: **(1) aplicación de cupón, (2) registro de usuario, (3) alta de dirección.**
3. Sustituir la validación visual dependiente de jQuery por validación nativa HTML5 y Constraint Validation API.
4. La **validación del lado de PHP sigue siendo la definitiva**.
5. Sustituir `window.location` por `header('Location: …')` (303 tras escrituras) solo cuando el archivo no haya enviado salida, validando cada flujo por separado (87 ocurrencias).
6. **El carrito no se migra a peticiones asíncronas aquí**: corresponde a la Etapa 3-A.

**Criterio de salida:** los tres formularios funcionan sin jQuery para su validación de interfaz y conservan la validación del servidor.

---

#### 1-G · Retiro controlado de código obsoleto

1. Buscar todos los consumidores activos **antes** de eliminar una dependencia o archivo.
2. No eliminar `js/jqBootstrapValidation.js` hasta migrar y comprobar sus consumidores (`digitales.php` y plantillas que lo usen).
3. Eliminar `funciones.js` solo si no tiene consumidores; eliminar `js/prueba.js` solo tras confirmar que no se carga en páginas activas.
4. Retirar los 17 archivos de respaldo/prueba y los recursos de plantillas de terceros (`Plantillas/`, `DistribucionDigital/`) del despliegue, salvo que formen parte del sitio publicado.
5. Unificar jQuery en una sola versión local (3.7.x) **solo después** de migrar los consumidores de `.load()`, `.size()`, `.andSelf()` y `$.browser`.

**Criterio de salida:** sin referencias rotas a archivos eliminados; el sitio público y las plantillas en uso no se afectan.

---

#### 1-H · Validación y cierre de la Etapa 1

1. Probar la lista de páginas críticas (Paso 0.1) en escritorio y móvil.
2. Revisar consola del navegador, errores PHP y carga de recursos estáticos.
3. Mantener cambios pequeños y **separados por tema**: configuración y seguridad · variables CSS · cada flujo de formulario · limpieza de código obsoleto.
4. Registrar las pruebas realizadas antes de integrar a `develop`.
5. Añadir lint de PHP en pre-commit y un script de humo con `curl` sobre las rutas críticas (base para el CI del Dictamen 3.3).

**Criterio de salida:** cada cambio está validado, es reversible y puede desplegarse de forma independiente en DreamHost.

---

### ETAPA 2 · Hibridación del Catálogo y CMS de Landings con Enlaces Resilientes

#### 2-0 · Saneamiento de datos: índices, tipos y codificación (prerrequisito de 2-A y 5-C)

> Cada paso con respaldo previo, copia anonimizada en staging y script de rollback (Principio 5). Requiere P-07 (`SHOW CREATE TABLE` de producción; el dump auditado es parcial: 25 productos frente a 1,517 carátulas) y P-04 (`EXPLAIN` de las 12 consultas críticas).

1. **Verificar motor y esquema real.** Las llaves foráneas de 5-C exigen InnoDB; confirmar el motor de cada tabla y convertir lo necesario.
2. **Índices secundarios** en columnas de filtro y unión, tras limpiar duplicados (DB-001/002).
3. **Tipos:** `genero`, `categoria` y `clave_precio` a enteros; importes `int` a `DECIMAL(10,2)` (DB-003).
4. **`utf8mb4` real:** `set_charset` en la conexión y eliminación de los 238 `utf8_encode`/`utf8_decode` (DB-004, PHP-004). Después, actualizar `DB_CHARSET` a `utf8mb4`.

**Criterio de salida:** `EXPLAIN` sin escaneos completos en las 12 consultas críticas; `ñ`, `á` y emoji correctos en alta, listado, detalle y correo (P-18).

#### 2-A · Hibridación Físico / Digital

1. **Alteración Segura de la Tabla `productos`:**
```sql
ALTER TABLE productos 
  ADD COLUMN disponible_fisico  TINYINT(1) DEFAULT 0 AFTER estatus,
  ADD COLUMN disponible_digital TINYINT(1) DEFAULT 0 AFTER disponible_fisico;

UPDATE productos SET disponible_fisico=1, disponible_digital=0 WHERE estatus='ACTIVO';
UPDATE productos SET disponible_fisico=0, disponible_digital=1 WHERE estatus='DIGITAL';
UPDATE productos SET disponible_fisico=0, disponible_digital=0 WHERE estatus='INACTIVO';
```

2. **Estilos de Badges de Formato (`css/components/format-badges.css`):**
```css
.badge-formato {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 4px 10px; border-radius: 16px; font-size: 11px; font-weight: 700;
}
.badge-fisico  { background: var(--color-primary); color: #ffffff; }
.badge-digital { background: var(--color-secondary); color: var(--color-dark); }
```

---

#### 2-B · Redirección Resiliente de Links de Streaming

**Archivo `streaming_redirect.php`:**
```php
<?php
require_once('Connections/conexion_pdo.php');

$id         = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$plataforma = filter_input(INPUT_GET, 'plataforma', FILTER_DEFAULT);

$permitidas = ['spotify','itunes','amazon','google','amazon_mu','youtube','deezer','tidal'];
if (!$id || !in_array($plataforma, $permitidas, true)) {
    header("Location: /"); exit;
}

$stmt = $pdo->prepare("SELECT {$plataforma} FROM productos WHERE id = :id AND prendido = 1");
$stmt->execute(['id' => $id]);
$url = $stmt->fetchColumn();

if (empty($url) || !preg_match('#^https?://#i', $url)) {
    header("Location: /"); exit;
}

header("Location: " . $url, true, 302);
exit;
```

**Cron de Validación de Links Caídos (`bin/check_streaming_links.php`):**
```php
<?php
// Ejecutado semanalmente vía Cron Job en DreamHost
require_once(dirname(__DIR__) . '/Connections/conexion_pdo.php');

$plataformas = ['spotify','itunes','amazon','deezer','tidal'];
$errores = [];

$stmt = $pdo->query("SELECT id, artista, album, " . implode(',', $plataformas) . " FROM productos WHERE prendido=1");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    foreach ($plataformas as $p) {
        if (empty($row[$p])) continue;
        $ch = curl_init($row[$p]);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_RETURNTRANSFER => true
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($code >= 400 || $code === 0) {
            $errores[] = "[{$p}] ID:{$row['id']} - {$row['artista']} - {$row['album']} (HTTP {$code})";
        }
    }
}

if (!empty($errores)) {
    mail('admin@fonartelatino.com', 'Reporte de Enlaces de Streaming Caídos', implode("\n", $errores));
}
```

---

#### 2-C · CMS de Landings / Micrositios y Shortlinks (`/l/{slug}` y `/link/{slug}`)

- **Módulo Administrador:** Permite a editores crear landings promocionales mediante bloques configurables (Hero, reproductor de audio, grid de plataformas, video embebido, botón de compra física).
- **Controlador `/link/{slug}`:** Enrutador de acortador propio que intercepta los clics salientes, almacena estadísticas agregadas por dispositivo/región y redirige de forma transparente al destino configurado.

---

### ETAPA 3 · Módulo de Tienda Asíncrono, First-Party Tracking y Recomendaciones

#### 3-A · Carrito Asíncrono (`fetch` API + CSRF)

**Endpoint AJAX (`api/carrito_add.php`).** El cliente envía **solo** `id_producto` y el token; precio, artista y álbum los lee el servidor del catálogo (SEC-017):

```php
<?php
session_start();
require_once('../Connections/conexion_pdo.php');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); echo json_encode(['error' => 'Método no permitido']); exit;
}

$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403); echo json_encode(['error' => 'Token CSRF inválido']); exit;
}

// carrito.id_usr es INT: solo clientes con sesión (carrito de invitado: ver Anexo A.5, D-4)
$usuario_id = $_SESSION['USUARIO_ECOMMERCE']['id'] ?? null;
if (!$usuario_id) {
    http_response_code(401); echo json_encode(['error' => 'Inicia sesión']); exit;
}

$id_producto = filter_input(INPUT_POST, 'id_producto', FILTER_VALIDATE_INT);
if (!$id_producto) {
    http_response_code(400); echo json_encode(['error' => 'Datos de producto incompletos']); exit;
}

// Precio y datos desde el catálogo, nunca desde el cliente
$prod = $pdo->prepare("SELECT p.id_fonarte, p.artista, p.album, pr.precio
                         FROM productos p JOIN precios pr ON pr.clave = p.clave_precio
                        WHERE p.id = :id AND p.prendido = 1");
$prod->execute(['id' => $id_producto]);
$row = $prod->fetch();
if (!$row) {
    http_response_code(404); echo json_encode(['error' => 'Producto no disponible']); exit;
}

// Se guardan los datos tal cual; el escapado se hace al emitir HTML
$stmt = $pdo->prepare("INSERT INTO carrito (id_usr, id_producto, id_producto_fonarte, artista, album, precio, cantidad, fecha, hora)
                       VALUES (:usr, :prod, :fon, :art, :alb, :pre, 1, CURDATE(), CURTIME())");
$ok = $stmt->execute([
    'usr' => $usuario_id, 'prod' => $id_producto, 'fon' => $row['id_fonarte'],
    'art' => $row['artista'], 'alb' => $row['album'], 'pre' => $row['precio'],
]);

$countStmt = $pdo->prepare("SELECT SUM(cantidad) FROM carrito WHERE id_usr = :usr");
$countStmt->execute(['usr' => $usuario_id]);

echo json_encode(['success' => $ok, 'cart_count' => (int)$countStmt->fetchColumn()]);
```

**JavaScript en cliente (`js/cart.js`):**
```javascript
document.querySelectorAll('.btn-add-cart').forEach(button => {
  button.addEventListener('click', async function() {
    const formData = new FormData();
    formData.append('id_producto', this.dataset.id);
    formData.append('csrf_token',  document.querySelector('meta[name="csrf-token"]').content);

    this.disabled = true;
    this.textContent = 'Agregando...';

    try {
      const response = await fetch('/api/carrito_add.php', { method: 'POST', body: formData });
      const data = await response.json();
      if (data.success) {
        document.getElementById('cart-count').textContent = data.cart_count;
        this.textContent = '✓ Agregado';
      } else {
        this.textContent = data.error || 'Error';
      }
    } catch (e) {
      this.textContent = 'Error de red';
    } finally {
      this.disabled = false;
    }
  });
});
```

---

#### 3-B · First-Party Consent Tracking & Motor de Recomendaciones Explicables

1. **Script de Telemetría Ligero:** Integración de `navigator.sendBeacon` hacia `/api/events` posterior al otorgamiento de consentimiento explícito (banner GDPR/LFPDPPP).
2. **Engine de Recomendación Basado en Reglas:** Muestra lanzamientos similares evaluando el historial de navegación de la sesión (`visitor_id`), popularidad del género y disponibilidad de stock físico sin requerir modelos complejos de machine learning.

---

#### 3-C · Checkout Físico Idempotente y Confirmación de Pago

> Cubre una brecha del plan v1: el título de la Etapa 1 anunciaba «Checkout Físico», pero ningún paso lo desarrollaba. Depende de 1-A ter (PDO).

1. **Transacción** en el alta de pedido (`ajax_contenido_selecciona_dir.php`) y `lastInsertId()` en lugar de `SELECT max(id)`; evita pedidos con líneas cruzadas bajo concurrencia (DB-006, P-13).
2. **Confirmación de pago por servidor:** verificación IPN/Webhook de PayPal; hoy `pago_paypal.php` confirma por GET sin verificación.
3. **`Idempotency-Key`** en la creación de pedidos y en la confirmación de pago, para impedir cobros o pedidos duplicados.
4. **Cupones:** marcar como usado dentro de la misma transacción del pedido y cerrar los vencidos con cron (OPS-006).
5. Unificar el flujo `pago.php` / `pago_paypal.php` / `pago_bancario.php` sin cambiar las URLs públicas.

**Criterio de salida:** dos pedidos simultáneos no se mezclan; reintentar una confirmación no duplica el pedido; el estado del pago solo cambia por verificación del servidor.

---

### ETAPA 4 · Nube/CDN, Radio Web Continua y Operaciones de Pedidos (Fulfillment)

1. **Migración Progresiva a Nube (AWS / Azure):**
   - CDN (CloudFront / Azure Front Door) para entrega de assets estáticos y portadas.
   - Object Storage (S3 / Blob Storage) con URLs firmadas con tiempo de expiración para descargas digitales de alta resolución y contenidos protegidos.
2. **Reproductor Continuo SPA (Radio Web):**
   - Mini-player global montado sobre la estructura persistente del sitio.
   - Navegación sin interrupción del audio mediante HTML5 History API.
   - Integración con la **Media Session API** del navegador para mostrar metadatos (portada, artista, título) en la pantalla de bloqueo y controles multimedia del sistema operativo.
3. **Módulo de Operaciones y Fulfillment de Pedidos:**
   - Tablero administrativo para procesar lotes de despacho (`fulfillment_runs`) programados para envío (ej. días Martes y Viernes).
   - Generación de guías de envío e integración con proveedores de mensajería (Correos de México / APIs de logística).

---

### ETAPA 5 · Portal de Artistas, IA Insights y Refactorización Final de Base de Datos

#### 5-A · Portal de Artistas y Sellos Independientes
- Autenticación aislada (`/artista/login`) con control de acceso basado en roles (RBAC).
- Dashboard visual con métricas agregadas de reproducciones, clics en plataformas, conversiones a venta física y distribución geográfica (sin exponer datos PII de compradores).

#### 5-B · Resúmenes de IA Insights (Privacidad Preservada)
- Módulo opcional que consume agregados anonimizados de métricas y genera recomendaciones en lenguaje natural para la toma de decisiones promocionales.

#### 5-C · Refactorización Final y Normalización de BD (InnoDB + FKs)

Prerrequisito: **2-0 cerrado** (motor InnoDB confirmado, tipos e índices normalizados).

> [!CAUTION]
> Esta fase se ejecutará únicamente al finalizar la modernización del código PHP para evitar la ruptura de consultas legacy.

0. **Pre-auditoría de géneros.** `genero`, `genero2` y `genero3` pueden contener nombres en lugar de IDs; el traspaso de abajo solo copia valores numéricos y **perdería los demás sin avisar**. Revisar primero:
```sql
SELECT id, genero, genero2, genero3 FROM productos
 WHERE (genero  <> '' AND genero  NOT REGEXP '^[0-9]+$')
    OR (genero2 <> '' AND genero2 NOT REGEXP '^[0-9]+$')
    OR (genero3 <> '' AND genero3 NOT REGEXP '^[0-9]+$');
```
   Resolver cada fila (mapear nombre → `genero.id`) antes de ejecutar el DDL, y validar conteos tras el traspaso.

1. **Script DDL de Migración a Tabla Pivote `producto_genero`:**
```sql
CREATE TABLE producto_genero (
    id_producto INT NOT NULL,
    id_genero INT NOT NULL,
    PRIMARY KEY (id_producto, id_genero),
    FOREIGN KEY (id_producto) REFERENCES productos(id) ON DELETE CASCADE,
    FOREIGN KEY (id_genero) REFERENCES genero(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Traspaso automatizado de géneros históricos (genero, genero2, genero3)
INSERT IGNORE INTO producto_genero (id_producto, id_genero)
SELECT id, CAST(genero AS UNSIGNED) FROM productos WHERE CHAR_LENGTH(genero) > 0 AND genero REGEXP '^[0-9]+$';

INSERT IGNORE INTO producto_genero (id_producto, id_genero)
SELECT id, CAST(genero2 AS UNSIGNED) FROM productos WHERE CHAR_LENGTH(genero2) > 0 AND genero2 REGEXP '^[0-9]+$';

INSERT IGNORE INTO producto_genero (id_producto, id_genero)
SELECT id, CAST(genero3 AS UNSIGNED) FROM productos WHERE CHAR_LENGTH(genero3) > 0 AND genero3 REGEXP '^[0-9]+$';
```

2. **Aplicación de Llaves Foráneas e Integridad Referencial:**
```sql
ALTER TABLE pedido_productos
  ADD CONSTRAINT fk_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_prod FOREIGN KEY (id_producto) REFERENCES productos(id) ON DELETE RESTRICT;  -- id_producto es NOT NULL: SET NULL no es válido; el historial conserva el snapshot

-- Solo si el carrito no admite invitados (id_usr = id de sesión): ver Anexo A.5, D-4. Limpiar huérfanos antes.
ALTER TABLE carrito
  ADD CONSTRAINT fk_usr_cart FOREIGN KEY (id_usr) REFERENCES usuarios_ecommerce(id) ON DELETE CASCADE;
```

---

## PARTE 4: MATRIZ DE RIESGOS, SEGURIDAD Y CRITERIOS DE ACEPTACIÓN

### 4.1 Matriz de Orden de Ejecución y Mitigación de Riesgos

| Orden | Hito / Dependencia | Riesgo Asociado | Estrategia de Mitigación |
|---|---|---|---|
| **0** | **Paso 0 · Remediación de PHP** (parches, PHPMailer 6, cambio de versión) | Romper el sitio al cambiar de versión; correo caído; log lleno de avisos. | Parches retrocompatibles desplegados antes del cambio; staging con la versión objetivo; PHPMailer en despliegue aparte; rollback = reseleccionar versión en el panel + revertir commit. |
| **1** | 1-A · Rotación de secretos, repositorio privado y purga de historial (en paralelo con el Paso 0) | Fuga de credenciales o pérdida de código. | Respaldo total fuera de Git y restauración probada antes de reescribir historial; rotar **antes** de purgar. |
| **2** | 1-A bis · Guarda de sesión/CSRF en endpoints, login preparado, precio del servidor | Modales rotos por sesiones caducadas; flujo de compra afectado. | Pruebas anónimas automatizadas en staging; nunca pruebas de inyección contra producción. |
| **3** | 1-A ter · PDO, hash de contraseñas, CSRF y escapado global | Interrupción de consultas en producción; usuarios sin poder iniciar sesión. | Migración por orden de riesgo; rehash progresivo; staging antes de reemplazar scripts en raíz. |
| **4** | 1-B…1-H · `.htaccess`, SEO, CSS, JS, limpieza | Pérdida de posicionamiento SEO; bloqueo accidental de rutas legítimas. | Fusionar con el `.htaccess` vigente; redirecciones 301 desde URLs históricas; `curl -I` por ruta. |
| **5** | 2-0 · Índices, tipos, `utf8mb4` | Corrupción de acentos; migración de datos. | Copia anonimizada, respaldo, rollback y validación con `ñ á` y emoji. |
| **6** | 3-C · Checkout idempotente | Duplicación de cobros o pedidos fantasma. | `Idempotency-Key`, transacción y confirmación por Webhook. |
| **7** | 5-C · Refactorización de BD (`producto_genero`, FKs) | Ruptura de consultas SQL legacy; pérdida silenciosa de géneros. | Pre-auditoría de valores no numéricos, estrategia side-by-side con vistas de compatibilidad. |

---

### 4.2 Checklist de Criterios de Aceptación por Etapa

- [ ] **Paso 0:** producción en PHP ≥ 8.3; versión y diferencias repo↔producción documentadas; ~~0 `mysql_*` ejecutables; `php -l` limpio;~~ *(verificado en local 8.2.12)* inicio, catálogo, `otros.php`, edición de «otros» y tarifas de envío sin error fatal; PHPMailer 6.x enviando *(código migrado a `lib/mailer.php`; falta prueba SMTP en staging)*; `display_errors=Off`.
- [ ] **Etapa 1:** cero credenciales expuestas en código e historial y repositorio privado; endpoints sin acceso anónimo; ambos logins resisten inyección; precio del carrito siempre del servidor; 100% de consultas migradas a PDO con sentencias preparadas; contraseñas con hash; `.htaccess` forzando HTTPS, bloqueando rutas sensibles y con cabeceras OWASP; `sitemap.xml` y `robots.txt` funcionando; formularios de cupón, registro y dirección sin jQuery para validación; cada cambio validado y reversible.
- [ ] **Etapa 2:** `EXPLAIN` sin escaneos completos; `utf8mb4` correcto de extremo a extremo; distintivos Físico/Digital visibles en tarjetas y detalle; enrutador `/link/{slug}` registrando clics y redirigiendo de forma resiliente; CMS de Landings sin tocar código.
- [ ] **Etapa 3:** adición al carrito vía `fetch()` con CSRF y precio del servidor; checkout idempotente confirmado por Webhook; motor de tracking operando previa aceptación de cookies; panel de pedidos actualizado en tiempo real.
- [ ] **Etapa 4:** assets y medios entregados vía CDN/S3 con URLs firmadas; reproductor web continuo funcionando en background; lotes de despacho consolidados.
- [ ] **Etapa 5:** portal de artistas con aislamiento estricto de datos; migraciones DDL completadas con integridad referencial (FKs) en InnoDB sin pérdida de datos históricos.

---

## ANEXO A · REGISTRO DE HOMOLOGACIÓN

### A.1 Destino y ubicación homologada de cada documento

| Documento | Estado | Ubicación / Dónde quedó |
|---|---|---|
| `auditoria_tecnica/implementation_plan.md` (antes en raíz, v1/v3) | **Plan rector vigente (v3.2)** | Todo su contenido consolidado y aislado en `auditoria_tecnica/`, con correcciones de A.3 y Paso 0 implementado en código (0.4, 0.5), pendiente de cierre operacional |
| `implementation_plan_v2.md` | **Retirado** (solo contenía un puntero) | Eliminado de la raíz |
| `implementation_plan_fase1.md` | **Retirado** (integrado) | Eliminado de la raíz: §1 → Paso 0.1 · §2 → 1-A · §3 → 1-D · §4 → 1-F · §5 → 1-G · §6 → 1-H · restricciones → Etapa 1 |
| `auditoria_tecnica/DICTAMEN_TECNICO.md` (antes en raíz) | **Evidencia base de auditoría** | Movido a `auditoria_tecnica/` y homologado: Fase 0 → Paso 0 y 1-A/1-A bis · Fase 1 → 1-A ter…1-H · Fase 2 → 2-0 y 3-C |
| `auditoria_tecnica/evidencias/` (`RESULTADOS_HERRAMIENTAS.md`, `probe_php82.php`) | **Evidencias de herramientas** | Conservado en `auditoria_tecnica/evidencias/` (pruebas T1–T10 del 2026-10-21) |
| `auditoria_tecnica/plan_php8/IMPLEMENTATION_PLAN_PHP8_SEGURIDAD_FONARTE.md` | **Retirado e integrado** | Su secuencia de migración PHP, estado de Paso 0, criterios de staging y despliegue se integraron en este documento único. Los anexos técnicos de hallazgos, compatibilidad y regresión se conservan como evidencia, no como planes paralelos. |
| `auditoria_tecnica/.htaccess` | **Aislamiento HTTP** | `Require all denied` (Apache 2.4) / `Deny from all` (2.2) sobre toda la carpeta `auditoria_tecnica/` |

### A.2 Discrepancias resueltas entre documentos

| Discrepancia | Resolución |
|---|---|
| Tres nomenclaturas (Etapas / Fases / «Fase 6 del plan general», que no existe) + Fases E0/A–G (`T-001`–`T-045`) del plan PHP 8 | Tabla de equivalencias unificada en la cabecera; «Fase 6» = Etapa 3-A |
| Ubicación dispersa en raíz (`implementation_plan.md`, `DICTAMEN_TECNICO.md`) frente a `auditoria_tecnica/` | Todo consolidado dentro de `auditoria_tecnica/` y bloqueado por HTTP con `auditoria_tecnica/.htaccess` |
| Versión objetivo PHP (`8.2+` en v1 vs `8.3/8.4` en el plan integrado) | Mínimo **8.3**, objetivo **8.4** (o 8.5 si DreamHost lo ofrece y pasa 0.6; 8.2 solo escalón local hasta 31-dic-2026) |
| Nombre del centralizador de correo (`lib/mail.php` propuesto vs `lib/mailer.php` implementado) | Implementado como `lib/mailer.php` (`enviarCorreo()`) con PHPMailer 6.12.0 en Paso 0.5 |
| «Paso 0 implementado» frente a tareas de hosting aún abiertas | Se homologa como **implementación local completa de 0.4/0.5 y parcial de T-006/T-019/T-020**, no como cierre: T-002, T-003, T-005, T-010–T-018, la prueba SMTP y T-038–T-041 siguen pendientes de DreamHost/staging. |
| Fase 1 sin párrafo introductorio (su «Alcance» arrancaba con viñetas huérfanas) | Restricciones recuperadas en la cabecera de la Etapa 1 |
| La v1 no cubría las vulnerabilidades más graves del dictamen (endpoints sin autenticación, dump descargable, repositorio público, SQLi en login, precio por URL) | Matriz 1.1, 1-A y nueva 1-A bis |
| Etapa 1 se titulaba «PDO y Checkout Físico» pero no tenía pasos de PDO ni de checkout | Nueva 1-A ter (PDO) y 3-C (checkout) |
| Plan v1 fijaba PHP 8.2+; 8.2 pierde soporte el 31-dic-2026 | Mínimo 8.3, objetivo 8.4 |
| La v1 mencionaba `utf8mb4` como principio sin ningún paso para lograrlo | Nueva 2-0 |
| «22 tablas» en el texto; el detalle lista 24 | Corregido a 24 |

### A.3 Correcciones a los fragmentos de código de la v1

| Fragmento | Problema | Corrección |
|---|---|---|
| `.htaccess` · bloque `<FilesMatch>` de carpetas sensibles | `FilesMatch` compara el **nombre del archivo**, no la ruta: no bloqueaba el contenido de esas carpetas. Además `Order/Deny` es sintaxis de Apache 2.2 | `RewriteRule` por directorio + `Require all denied` |
| `.htaccess` · `RewriteRule ^ajax_ - [F,L]` | Bloquearía los endpoints que el sitio usa legítimamente vía `.load()` | Retirada; la protección es la guarda de 1-A bis |
| `.htaccess` · `X-XSS-Protection` | Cabecera obsoleta | Retirada |
| `api/carrito_add.php` | Confiaba en `precio`, `artista` y `album` enviados por el cliente (SEC-017); `session_id()` en una columna `INT`; CSRF sin `isset` ni `hash_equals`; `htmlspecialchars` al guardar (doble escapado) | Precio y datos desde el catálogo; solo clientes con sesión; `hash_equals`; escapado al emitir |
| `js/cart.js` | Enviaba precio, artista y álbum | Envía solo `id_producto` y token |
| `streaming_redirect.php` | Redirigía a cualquier URL almacenada; `in_array` no estricto | Solo `http(s)://`; `in_array(..., true)` |
| `head_meta.php` | `og:type` sin `htmlspecialchars` | Escapado |
| DDL de 5-C | `ON DELETE SET NULL` sobre una columna `NOT NULL` (inválido); traspaso de géneros descartaba silenciosamente valores no numéricos; FK de `carrito` incompatible con carrito de invitado | `RESTRICT`; pre-auditoría; nota D-4 |

### A.4 Elementos del dictamen sin etapa propia (pendientes de ubicar)

Dictamen Fase 3 y 4: consolidar `lib/db.php` y `lib/auth.php` (3.1), capa de vista `render_head()` (3.2), CI y PHPStan (3.3), Bootstrap 5 (3.4), *debounce* y `encodeURIComponent` en AJAX (3.5), unificar `productos`/`productos_otros` (3.7), cabeceras CSP en `Report-Only` (4.1), observabilidad y alertas (4.2), cobertura de pruebas (4.3), auditoría periódica de dependencias (4.4), accesibilidad (ACC-001 a 006) y respaldos automáticos con restauración verificada (2.9). Se recomienda abrir una **Etapa 6 · Calidad transversal** cuando se cierre la Etapa 1.

### A.5 Decisiones pendientes

| ID | Decisión | Depende de |
|---|---|---|
| ~~D-1~~ ✅ | **Resuelta: PHP 8.4** (soporte de seguridad hasta 31-dic-2028) | Validada en ambiente de pruebas (staging) con operación normal |
| D-2 | Cómo se despliega `vendor/` (está en `.gitignore`): `composer install` por SSH o subir el build | OPS-001 (despliegue no reproducible) |
| D-3 | Charset de la conexión PDO mientras la base sea mixta | P-07 y la conexión mysqli vigente |
| D-4 | ¿El carrito admite invitados? Hoy `carrito.id_usr` es `INT`; condiciona 3-A y la FK de 5-C | Decisión de negocio |
| D-5 | Qué reglas del `.htaccess` actual deben conservarse al fusionar | Lectura del archivo desplegado (P-02) |
