# PLAN DE IMPLEMENTACIÓN — MIGRACIÓN A PHP 8 Y REMEDIACIÓN DE SEGURIDAD
## Sitio web **Fonarte Latino** (`www.fonartelatino.com`)

> [!NOTE]
> **Homologación con el Plan Maestro (2026-12-26):** Este documento actúa como desglose técnico detallado (anexos `SEC-*`, `CMP-*`, `REG-*` y tareas `T-001`–`T-045`) del plan rector vigente [`../implementation_plan.md`](../implementation_plan.md) (v3.1) y del antecedente [`../DICTAMEN_TECNICO.md`](../DICTAMEN_TECNICO.md), todos aislados dentro de `auditoria_tecnica/` con [`.htaccess`](../.htaccess).
> - **Tabla de equivalencias:** ver cabecera de `../implementation_plan.md`.
> - **Convenciones homologadas:** el centralizador de PHPMailer 6 (`T-020`, propuesto aquí como `lib/mail.php`) fue implementado el 2026-12-02 como `lib/mailer.php` (`enviarCorreo()`), junto con los parches bloqueantes de `T-006` y `T-019` (`Paso 0.4` y `0.5`). La versión mínima de producción en el Plan Maestro es PHP 8.3 (objetivo 8.4, o 8.5 si DreamHost la soporta y pasa la batería de pruebas).

---

## 1. Portada y metadatos

| Campo | Valor |
|---|---|
| **Documento** | Plan de implementación para migración de runtime PHP 8 y remediación de seguridad |
| **Sistema** | Catálogo musical y tienda en línea `www.fonartelatino.com` |
| **Repositorio analizado** | `C:\xampp\htdocs\www.fonartelatino.com` (copia de trabajo local) |
| **Remoto / rama / commit** | `https://github.com/FonarteLatino/www.fonartelatino.com.git` · `develop` · `d11be37519a17829e124762c3eb8e208d5e28de3` (2026-07-22) |
| **Fecha de elaboración** | 2026-10-24 (UTC−06:00) |
| **Naturaleza** | Plan de ejecución. **No se modificó el repositorio** (§21) |
| **Documento antecedente** | [`../DICTAMEN_TECNICO.md`](../DICTAMEN_TECNICO.md) (auditoría de código, 91 hallazgos; homologado en `auditoria_tecnica/`) |
| **Plan rector vigente** | [`../implementation_plan.md`](../implementation_plan.md) (v3.1 — consolida Paso 0 y Etapas 1–5) |
| **Ubicación de este plan** | `auditoria_tecnica/plan_php8/` — directorio aislado del webroot mediante `auditoria_tecnica/.htaccess` |
| **Anexos** | `SECURITY_FINDINGS_FONARTE.md` · `PHP8_COMPATIBILITY_MATRIX_FONARTE.md` · `REGRESSION_TEST_PLAN_FONARTE.md` (mismo directorio) |
| **Motivo declarado** | Vulnerabilidad crítica de PHP (php2shell, CVE-2026-109618 / CVE-2026-109619) con explotación remota sin autenticación y pruebas de concepto públicas |
| **Autorización requerida** | Sí. La ejecución de las tareas §12 requiere aprobación explícita (§20) |

### 1.1 Resumen de la decisión técnica central

> **El sistema no puede migrarse «subiendo de versión».** Hoy no se ejecuta en PHP 7 ni 8 (§8.1). Por
> tanto el plan no es una actualización, sino **una secuencia de tres movimientos simultáneos**:
> (1) contener la exposición actual del runtime **vulnerable y sin soporte** con las mitigaciones
> oficiales; (2) eliminar el código que impide ejecutar en PHP 8; (3) desplegar en una rama
> **parcheada** (8.5.12 o superior) y verificar. Cualquier orden distinto deja una ventana de
> exposición de días o semanas.

---

## 2. Resumen ejecutivo

### 2.1 Situación

El sitio es un monolito PHP procesal (119 archivos en la raíz, 21 890 líneas) con `mysqli` sin
sentencias preparadas, jQuery 1.11 y PHPMailer 5.2.16. La auditoría previa identificó 91 hallazgos
(12 críticos, 27 altos). Este plan añade la capa de **urgencia externa**: una vulnerabilidad de PHP
con CVSS 4.0 **9.2**, explotable **sin autenticación** y que, en el caso de `mod_php`, se dispara
**antes de que se ejecute una sola línea de la aplicación** ([php.net, 21-10-2026](https://www.php.net/archive/2026.php#2026-10-21-5)).

### 2.2 Los cinco hechos que determinan el plan

| # | Hecho verificado | Consecuencia para el plan |
|---|---|---|
| 1 | `php2shell` (CVE-2026-109618 y CVE-2026-109619), CVSS 9.2, RCE sin autenticación, PoC circulando desde el 21-10-2026 | **Ningún control de aplicación mitiga el ataque**: no sirve autenticar, escapar ni filtrar. Solo el runtime parcheado o las mitigaciones INI oficiales |
| 2 | Parcheado en **8.5.12 / 8.4.27 / 8.3.36 / 8.2.35** | La versión objetivo debe ser ≥ 8.5.12 (o 8.4.27 como alternativa) |
| 3 | Las ramas **8.1 y anteriores ya no reciben actualizaciones** del proyecto PHP | Si producción corre 5.6/7.x, **no hay parche oficial**: la única salida es migrar o aplicar backports de fuente/vendor |
| 4 | El repositorio **no se ejecuta en PHP ≥ 7** (`mysql_free_result()` en `index.php:606`, `catalogo.php:355`, `otros.php:249,251`; etiquetas cortas en `admin_ver_producto_otro.php`; `__autoload()` en PHPMailer) | La migración **no es opcional ni puede posponerse**: es la única vía hacia un runtime soportado. Y no puede hacerse en un solo paso |
| 5 | El sitio tiene **secretos publicados** y **errores fatales alcanzables en cada visita** | Un RCE pre-autenticación sobre un sistema ya comprometible multiplica el daño. La contención de secretos y la eliminación de fatales son parte de la respuesta al CVE, no un extra |

### 2.3 Estrategia

```
AHORA        ──► Mitigaciones INI oficiales sobre el runtime actual   (horas, sin código)
             ──► Rotación de secretos + respaldo verificado          (horas, administrativo)
             ──► Eliminación de los 6 errores fatales confirmados     (1-2 días, código)
             ──► Cierre de los endpoints sin autorización e inyecciones de login

DESPUÉS      ──► Entorno de staging con PHP 8.5.12 + baseline funcional
             ──► Depuración de compatibilidad hasta paridad funcional
             ──► Resto de la remediación de seguridad (CSRF, XSS, subidas, sesiones)
             ──► Regresión completa → ventana de cambio → producción en 8.5.12
```

### 2.4 Versión objetivo

**PHP 8.5, nivel de parche ≥ 8.5.12** (hoy la última disponible es 8.5.12). Alternativa justificada:
**PHP 8.4.27**. Justificación completa en §6.

### 2.5 Esfuerzo y estructura

| Métrica | Valor |
|---|---|
| Tareas de implementación propuestas | **45** (T-001 a T-045) |
| Hallazgos de seguridad registrados | **29** (26 confirmados, 3 probables) |
| Incompatibilidades PHP 8 catalogadas | **25** (7 bloqueantes) |
| Pruebas de regresión definidas | **46** |
| Funcionalidades inventariadas | **34** |
| Fases | 8 (E0 contención, A-G) |

### 2.6 Riesgo residual declarado

Aun completando el plan, **el sistema no quedará «seguro»**: no hay entorno de pruebas previo, no
existen pruebas automatizadas, la arquitectura no tiene capas y el modelo de contraseñas nace en
texto plano. Al final de la Fase F el sistema habrá pasado de *«vulnerable, sin soporte y sin
capacidad de recuperación»* a *«runtime parcheado, sin vulnerabilidades críticas conocidas, con
respaldo restaurable y pruebas mínimas»*. Es una mejora sustancial y verificable, **no una garantía
de invulnerabilidad** (§19.5).

---

## 3. Estado del repositorio

### 3.1 Verificación de partida (hechos)

| Comprobación | Resultado |
|---|---|
| Archivos totales / tamaño (sin `.git`) | 4 685 / 776.9 MB |
| Archivos PHP / líneas en la raíz | 119 / 21 890 |
| Directorios servidos con contenido sensible | `Connections/`, `script_BD/`, `.git/` (1 115 MB) |
| `composer.json` / `composer.lock` en la aplicación | **No existen** (solo dentro de `PHPMailer/`, `zebra_pagination/`, `Plantillas/newFonarte/`) |
| `package.json` en la aplicación | **No existe** |
| Pruebas automatizadas de la aplicación | **0** |
| CI / linters / análisis estático | **0** |
| `php.ini` propio versionado | **No existe** |
| Configuración de servidor versionada | Solo `.htaccess` (42 líneas) |
| Migraciones de base de datos | **No existen** (un dump parcial de 25 productos) |
| Entorno de staging | **No evidenciado** |
| Procedimiento de respaldo | **No documentado ni automatizado** |
| Documentación de instalación | `README.md` (describe una arquitectura inexistente) |

### 3.2 Confirmación de la tecnología real

| Capa | Realidad verificada |
|---|---|
| Servidor | Apache con `mod_rewrite`; destino declarado DreamHost *shared* |
| PHP | Procesal, sin framework, sin autoload, sin namespaces; **idioma de destino: 8.5** |
| BD | MySQL/MariaDB, `InnoDB`, base `fonartecommerce`, 24 tablas, solo PK (0 FK, 0 índices secundarios) |
| Acceso a datos | `mysqli_*` procesal; **0 sentencias preparadas**; `mysqli_report` no configurado |
| Front-end | jQuery 1.11.1 + Bootstrap 3.3.6; jQuery 1.12.0 por CDN en `login.php:139` |
| Correo | PHPMailer **5.2.16** (EOL, incompatible con PHP 8) |
| Paginación | Zebra_Pagination 2.2.1 (2016) |
| Gestión de dependencias | Manual (copias en el árbol) |

### 3.3 Riesgo específico del estado actual frente a php2shell

| Escenario | Exposición |
|---|---|
| **A. Producción corre PHP 5.6/7.0** (compatible con el código tal como está) | **Máxima.** Rama EOL: el proyecto PHP **no** publica parches (solo backports de fuente para 7.4/8.0/8.1). Suele implicar `mod_php` en hosting compartido: la combinación de mayor riesgo según php.net |
| **B. Producción corre PHP 7.4/8.0/8.1** | Alta. Existen backports de fuente ([PHP-7.4-CVE-2026-109618-109619](https://github.com/php/php-src/tree/PHP-7.4-CVE-2026-109618-109619), idem 8.0 y 8.1), pero requieren compilar; el hosting compartido normalmente no lo hará. El código además fallaría en ≥ 7.0 |
| **C. Producción difiere del repositorio** | Indeterminada y no auditable. Es la hipótesis que el plan debe descartar en la primera tarea (T-010) |

**Conclusión de §3.3:** los tres escenarios exigen lo mismo: mitigar INI de inmediato y migrar a una
rama parcheada en días, no en meses.

---

## 4. Inventario tecnológico

### 4.1 Componentes (entregable de la Fase 1 del encargo)

| Componente | Ubicación | Tecnología | Función | Criticidad | Estado de análisis |
|---|---|---|---|---|---|
| Configuración de BD | `Connections/conexion.php` (42 líneas) | PHP + `mysqli_connect` | Conexión, 3 entornos comentados | **Crítica** | Analizado — SEC-002 |
| Conexión de correo | `configuraciones_email.php` (34 líneas) | PHP | Host SMTP, puerto, remitentes, contraseña | **Crítica** | Analizado — SEC-003 |
| URL base | `rutas_absolutas.php` | PHP | `$ruta_absoluta` por entorno | Alta | Analizado — ARC-003 |
| Inicio público | `index.php` (608 líneas) | PHP + HTML | 4 secciones, 4 consultas `RAND()` | **Crítica** | Analizado — PHP-001, PERF-003/004 |
| Catálogo | `catalogo.php` (356) | PHP + Zebra | Filtro por categoría y letra, paginación | **Crítica** | Analizado — SEC-012, PHP-001, PERF-005 |
| Ficha de producto | `producto_detalle.php` (584) | PHP + HTML | Detalle, player Spotify, alta en carrito | **Crítica** | Analizado — SEC-017, CMP-005 |
| Fichas alternativas | `producto_detalle_otro.php`, `firelinkPlantilla.php`, `firelinkPlantillav1.php`, `katylaoruga.php` | PHP + HTML | Variantes de ficha/landing | Media | Analizado — ARC-005 |
| Géneros / búsqueda | `generos.php`, `busqueda.php`, `busca_alfabeto*.php`, `firelink.php` | PHP | Filtros | Alta | Analizado — SEC-012/014 |
| Carrito | `carrito.php` (10 KB) | PHP + sesión | Alta/baja de líneas | **Crítica** | Analizado |
| Autenticación de clientes | `cuenta.php`, `registrate_procesa.php`, `salir_ecommerce.php` | PHP + sesión | Alta e inicio de sesión | **Crítica** | Analizado — SEC-007/008 |
| Checkout | `direcciones_envio.php`, `ajax_contenido_selecciona_dir.php`, `pago.php`, `pago_bancario.php`, `pago_paypal.php`, `pedido_resto_mundo.php` | PHP + sesión | Dirección, envío, totales, pago | **Crítica** | Analizado — SEC-017, DB-006 |
| Autenticación administrativa | `login.php`, `salir.php`, guardas `isAuthorized()` | PHP + sesión | Acceso al panel | **Crítica** | Analizado — SEC-006/021 |
| Panel administrativo | 16 archivos `admin_*.php` + `analytic.php`, `bienvenida.php`, `estampa.php` | PHP + jQuery | CRUD de catálogo, cupones, precios, pedidos | **Crítica** | Analizado — SEC-009/018 |
| Endpoints AJAX | 12 archivos `ajax_contenido_*.php` | PHP + jQuery `.load()` | Modales de edición/borrado/ticket | **Crítica** | Analizado — SEC-009/010/011 |
| Generadores de fragmentos | `js_despliega_art.php`, `js_estados.php`, `js_tipo_otro.php`, `js_nombre_artista.php`, `js_registrate.php`, `js_otros.php`, `js_result_busqueda.php`, `js_cupon_config.php`, `js_aplica_cupon.php` | PHP que emite HTML/JS | Búsqueda incremental, combos dependientes | Alta | Analizado — SEC-012, JS-003 |
| Subida de archivos | `sube_foto_portada.php`, `sube_foto_secundaria.php`, `sube_foto_portada_play.php`, `sube_foto_secundaria_play.php` | PHP `move_uploaded_file` | Portadas de disco | **Crítica** | Analizado — SEC-020 |
| Envío de correo | 9 × `mail_*.php`, 4 × `email_*.php`, `prueba.php`, `PHPMailer/` (129 archivos, 5.2.16) | PHPMailer 5.2.16 | Confirmaciones, avisos | **Crítica** | Analizado — CMP-003/004 |
| Mensajes flash | `alertas.php`, `pinta_alerta.php` | PHP | Avisos por código | Media | Analizado — patrón correcto |
| Menú / pie / estilos | `menu.php`, `menu_admin.php`, `pie.php`, `pie_admin.php`, `estilos.php`, `estilos_producto_detalle.php` | PHP + `<style>` | Layout y CSS inline | Alta | Analizado — PERF-006, CSS-004 |
| Hojas de estilo | `css/` (9 archivos) | CSS plano | Tema | Media | Analizado — CSS-001..005 |
| JavaScript | `js/` (15 archivos) + `jquery.js` raíz + `funciones.js` | jQuery 1.11.1 / JS | Interactividad | Media | Analizado — JS-001..006 |
| Paginación | `zebra_pagination/` (21 archivos, 2.2.1) | PHP (LGPL) | Paginación | Alta | Analizado — compatible, ver CMP-025 |
| Iconografía | `font-awesome/` (4.x) | CSS + fuentes | Iconos | Baja | Analizado |
| Esquema de BD | `script_BD/fonartecommerce.sql` (2.27 MB) | MySQL dump | Esquema + datos (parcial) | **Crítica** | Analizado — SEC-005, DB-001..007 |
| Imágenes | `img/` (1 671 archivos, 663 MB) | JPEG/PNG | Carátulas y banners | Alta | Analizado — PERF-001/002 |
| Configuración Apache | `.htaccess` (42 líneas), `htaccess` (duplicado sin punto) | Apache | Rewrite, HTTPS | **Crítica** | Analizado — OPS-002, SEC-022/023 |
| Plantillas de terceros | `Plantillas/` (2 442 archivos), `DistribucionDigital/`, `lib/`, `KatyFiles/`, `newsLetter/` | Laravel/React/HTML | Sin integración | Baja (ruido) | Analizado — no se ejecutan |
| Documentación | `README.md`, `CHANGELOG.md`, 3 × `implementation_plan*.md`, `pasos.txt`, `.docx` | Markdown/Word | Estado y planes | Media | Analizado — ARC-004, SEC-023 |
| Tareas programadas | `bin/` (solo `contact_me.php`) | — | **No existen** las declaradas | Media | Analizado — OPS-006 |
| Generación de imágenes | **No existe** en la aplicación | — | — | — | No observado: la subida guarda el archivo original sin procesar |

### 4.2 Áreas que requieren investigación en el servidor (no resolubles en el repositorio)

| Área | Qué falta | Tarea |
|---|---|---|
| Runtime real | Versión PHP, SAPI (`mod_php` / FPM / CGI), extensiones, `php.ini` | T-010 |
| Divergencia repositorio↔producción | `diff` del árbol desplegado | T-010 |
| Estado del parche php2shell en el hosting | ¿El proveedor ya publicó 8.5.12/8.4.27? | T-014 |
| Base de datos real | Esquema, volúmenes, privilegios del usuario | T-011 |
| Respaldos del proveedor | Existencia, frecuencia, retención | T-012 |
| Explotación previa | Registros de acceso y de errores desde 2019 | T-001 |

### 4.3 Componentes críticos para el funcionamiento (no se puede prescindir de ellos)

`Connections/conexion.php` · `index.php` · `catalogo.php` · `producto_detalle.php` · `carrito.php` ·
`cuenta.php` · `ajax_contenido_selecciona_dir.php` · `pago.php` · `login.php` · las 19 páginas
administrativas protegidas · los 11 endpoints AJAX funcionales · el envío de correo · `menu.php` +
`estilos.php` (de los que depende el layout) · `img/caratulas/` (contenido del catálogo).

---

## 5. Mapa funcional

### 5.1 Flujos reconstruidos a partir del código

| ID | Funcionalidad | Página / endpoint | Archivos implicados | Dependencias | Prueba necesaria |
|---|---|---|---|---|---|
| FUN-001 | Inicio con 4 secciones (lanzamientos, novedades, disco de la semana, en detalle) | `/` → `index.php` | `index.php`, `menu.php`, `pie.php`, `estilos.php`, `alertas.php`, `pinta_alerta.php`, `rutas_absolutas.php` | BD (`productos`, `lanzamientos`, `novedades`, `d_semana`, `en_detalle`), imágenes | REG-001 |
| FUN-002 | Navegación del menú público | `menu.php` en toda página | `menu.php`, `estilos.php` | Sesión (contador de carrito) | REG-002 |
| FUN-003 | Catálogo por categoría con paginación | `/catalogo` → `catalogo.php?categoria=N` | `catalogo.php`, `zebra_pagination/` | BD (`productos`, `categoria`, `genero`) | REG-003 |
| FUN-004 | Catálogo por letra inicial | `catalogo.php?letra=X` | `catalogo.php` | BD | REG-004 |
| FUN-005 | Ficha de álbum con player y relacionados | `/producto_detalle/{id}/{slug}` | `producto_detalle.php`, `estilos.php` | BD, Spotify embed | REG-005 |
| FUN-006 | Fichas alternativas (merchandising / "otros") | `producto_detalle_otro.php`, `otros.php` | ídem + `cat_tallas`, `productos_otros` | BD | REG-006 |
| FUN-007 | Landings de artista (Firelink) | `/firelink/{id}`, `firelink.php` | `firelinkPlantilla.php`, `firelinkPlantillav1.php`, `katylaoruga.php`, `firelink.php` | BD, Spotify | REG-007 |
| FUN-008 | Filtro por género | `generos.php?genero=N` | `generos.php` | BD | REG-008 |
| FUN-009 | Búsqueda por artista/álbum | `busqueda.php`, `js_despliega_art.php` | `busqueda.php`, `menu_RESPALDO_BUSCADOR.php` | BD | REG-009 |
| FUN-010 | Buscador incremental (AJAX) | `.load('js_despliega_art.php?…')` | `js_despliega_art.php` | jQuery | REG-010 |
| FUN-011 | Alta en carrito | `producto_detalle.php?add_carrito=1` | `producto_detalle.php`, `carrito.php` | Sesión (`CARRITO_TEMP` / `USUARIO_ECOMMERCE`) | REG-011 |
| FUN-012 | Modificación de cantidades y baja de líneas | `carrito.php` | `carrito.php`, `mi_perfil.php` | Sesión, BD `carrito` | REG-012 |
| FUN-013 | Registro de cliente con captcha | `cuenta.php` → `registrate_procesa.php` | `cuenta.php`, `js_registrate.php`, `registrate_procesa.php`, `valida_registro.js` | reCAPTCHA, BD, correo | REG-013 |
| FUN-014 | Inicio de sesión de cliente | `cuenta.php` | `cuenta.php` | BD `usuarios_ecommerce` | REG-014 |
| FUN-015 | Cierre de sesión de cliente | `salir_ecommerce.php` | ídem | Sesión | REG-015 |
| FUN-016 | Selección de dirección de envío | `direcciones_envio.php` | `direcciones_envio.php`, `ajax_contenido_borra_dir.php`, `ajax_contenido_selecciona_dir.php` | Sesión, BD `direcciones`, `pais`, `estado` | REG-016 |
| FUN-017 | Alta de dirección nueva | `form_nueva_direccion.php` | ídem + `js_estados.php`, `valida_direccion_nueva.js` | BD, AJAX | REG-017 |
| FUN-018 | Cálculo de envío por región y tipo | `ajax_contenido_selecciona_dir.php` | ídem | BD `envios` | REG-018 |
| FUN-019 | Aplicación de cupón | `pago.php` | `pago.php`, `js/valida_cupon_*.js`, `js_cupon_config.php`, `js_aplica_cupon.php` | BD `cupon`, sesión `PEDIDO_NUEVO` | REG-019 |
| FUN-020 | Cierre de pedido y totales | `pago.php`, `ajax_contenido_selecciona_dir.php` | ídem | BD `pedido`, `pedido_productos` | REG-020 |
| FUN-021 | Pago por transferencia bancaria | `pago_bancario.php` | `pago_bancario.php`, `mail_compra_deposito_bancario.php` | BD, correo | REG-021 |
| FUN-022 | Pago con PayPal | `pago_paypal.php` | `pago_paypal.php` | Integración externa PayPal | REG-022 |
| FUN-023 | Pedido al resto del mundo | `pedido_resto_mundo.php` | `pedido_resto_mundo.php`, `mail_confirmacion_compra_resto_mundo.php` | BD, correo | REG-023 |
| FUN-024 | Perfil del cliente | `mi_perfil.php` | `mi_perfil.php`, `menu.php` | Sesión, BD `carrito` | REG-024 |
| FUN-025 | Formulario de contacto con captcha | `contacto.php` → `procesa.php` | `contacto.php`, `procesa.php`, `validacion_contacto.js`, `email_comentario_*.php` | reCAPTCHA, BD `contacto`, correo | REG-025 |
| FUN-026 | Aviso de privacidad | `aviso_privacidad.php` | — | — | REG-026 |
| FUN-027 | Inicio de sesión administrativo | `/panel-admin` → `login.php` | `login.php`, `alertas.php`, `pinta_alerta.php` | BD `usuarios` | REG-027 |
| FUN-028 | Cierre de sesión administrativo | `salir.php`, `redirecciona.php` | ídem | Sesión | REG-028 |
| FUN-029 | Panel de inicio administrativo | `admin_home.php`, `bienvenida.php` | + `menu_admin.php`, `d_semana.php`, `lanzamientos.php`, `novedades.php`, `en_detalle.php` | BD | REG-029 |
| FUN-030 | Listado y edición de productos | `admin_productos.php`, `admin_ver_producto.php`, `admin_nuevo_producto.php` | + `ajax_contenido_borra_prod.php`, `sube_foto_*.php` | BD, subida de archivos | REG-030 |
| FUN-031 | Productos alternativos | `admin_productos_otros.php`, `admin_ver_producto_otro.php`, `admin_nuevo_otro.php` | + `ajax_contenido_borra_prod_otro.php` | BD | REG-031 |
| FUN-032 | Gestión de categorías, géneros, precios y envíos | `admin_categorias.php`, `admin_generos.php`, `admin_precios.php`, `admin_precio_envios.php` | + `ajax_contenido_categoria/genero/precio/precio_envio.php` | BD | REG-032 |
| FUN-033 | Gestión de cupones | `admin_cupon.php`, `admin_edita_cupon.php` | + `ajax_contenido_edita_cupon.php` | BD `cupon` | REG-033 |
| FUN-034 | Ticket de pedido y aprobación de pago | `ajax_contenido_ticket.php`, `estampa.php`, `admin_reporte.php`, `reporte_excel.php` | + `mail_confirmacion_pago*.php` | BD, correo, sesión | REG-034 |

### 5.2 Integraciones externas verificadas

| Integración | Uso | Archivo | Riesgo de migración |
|---|---|---|---|
| reCAPTCHA v2 (`siteverify`) | Antispam de registro y contacto | `procesa.php:11`, `registrate_procesa.php:53` | Nulo por PHP 8; requiere `allow_url_fopen` o `curl` |
| SMTP DreamHost | Envío de correo | `configuraciones_email.php` + PHPMailer | **Alto**: PHPMailer 5.2.16 incompatible con PHP 8 |
| Spotify embed | Reproductor en ficha | `producto_detalle.php:350-386`, `firelinkPlantillav1.php:745-771` | Alto: contiene el `TypeError` de CMP-005 |
| PayPal | Pago | `pago_paypal.php` | Medio: sin SDK (formulario), verificar en regresión |
| Google Fonts / Facebook SDK / Twitter widgets | Front-end | `index.php:215,521-555` | Nulo por PHP 8 |
| Power BI (iframe) | Panel analítico | `analytic.php` | Nulo |

### 5.3 Funcionalidades **no** observadas (no se planifican)

No existe: API pública, exportación/importación masiva, gestión de usuarios administradores desde el
panel (solo el alta directa en base), tareas programadas operativas, generación de miniaturas, envío
de correo asíncrono, ni recuperación de contraseña. **No se inventan** tareas para lo que no existe.

---

## 6. Versión PHP objetivo y justificación

### 6.1 Datos oficiales (consultados el 2026-10-24)

Calendario de soporte ([php.net/supported-versions.php](https://www.php.net/supported-versions.php)):

| Rama | Lanzamiento | Soporte activo hasta | **Soporte de seguridad hasta** | Último parche | ¿Corrige php2shell? |
|---|---|---|---|---|---|
| 8.2 | 8 dic 2022 | 31 dic 2024 | **31 dic 2026** (≈2 meses) | 8.2.35 | Sí (8.2.35) |
| 8.3 | 23 nov 2023 | 31 dic 2025 | **31 dic 2027** | 8.3.36 | Sí (8.3.36) |
| 8.4 | 21 nov 2024 | 31 dic 2026 | **31 dic 2028** | 8.4.27 | Sí (8.4.27) |
| 8.5 | 20 nov 2025 | 31 dic 2027 | **31 dic 2029** | 8.5.12 | Sí (8.5.12) |
| 8.6 | — | — | — | RC4 (no producción) | Sí (en RC4) |
| ≤ 8.1 | — | — | **Sin soporte** | — | Solo backport de fuente (7.4/8.0/8.1) |

### 6.2 Decisión

> **Objetivo primario: PHP 8.5, parche mínimo 8.5.12.**
> **Alternativa aprobada: PHP 8.4, parche mínimo 8.4.27**, solo si el proveedor o una extensión
> imprescindible no ofrecen 8.5.

**Motivos:**

1. **Cumple los cinco requisitos del encargo:** soporte vigente (hasta 2029), incluye la corrección
   de CVE-2026-109618/109619, dispone de las extensiones que la aplicación usa (§6.4), es ofertable
   en hosting compartido y será validada por regresión.
2. **Maximiza el plazo antes de la próxima migración obligatoria:** 3 años y 2 meses de soporte de
   seguridad desde hoy, frente a 2 meses de 8.2.
3. **Es la rama que el propio proyecto PHP destaca** en su portada y en la que se aplicó primero el
   parche de seguridad.
4. **Es la rama donde las mitigaciones adicionales están disponibles:** `fatal_error_backtraces=0`
   (recomendación oficial para CVE-2026-109619) es una directiva de PHP 8.5.
5. **Evita repetir el error actual:** el sistema hoy depende de una rama sin soporte. Elegir 8.2
   (a dos meses de su EOL) reproduciría exactamente esa situación.

**Por qué no 8.6:** está en Release Candidate (RC4 el 21-10-2026); php.net indica expresamente
«DO NOT use this version in production».

**Por qué no 8.1 o anteriores:** sin soporte del proyecto; el código además no se ejecuta (§8.1).

### 6.3 Condición de bloqueo de la decisión

La elección entre 8.5.12 y 8.4.27 **no puede cerrarse** sin verificar (T-014):

- que el panel del hosting ofrezca la rama y el parche;
- que el SAPI sea compatible (preferible PHP-FPM o CGI sobre `mod_php`, dado que php.net considera
  `mod_php` la configuración de mayor riesgo);
- que estén disponibles las extensiones de §6.4.

Si el proveedor no ofrece ni 8.5 ni 8.4 parcheados, **la decisión pendiente D-02** (cambio de
proveedor o de plan) pasa a ser bloqueante del plan.

### 6.4 Requisitos de plataforma derivados del código

| Requisito | Evidencia | Obligatorio |
|---|---|---|
| `mysqli` | 68 archivos incluyen `Connections/conexion.php`; 267 consultas | **Sí** |
| `session` | 43 archivos con `session_start()` | **Sí** |
| `filter` | 4 usos de `filter_var` | Sí (compilada por defecto) |
| `json` | 2 usos de `json_decode` (reCAPTCHA) | Sí (compilada por defecto) |
| `pcre`, `date`, `standard`, `hash` | Uso general; `hash()` solo en PHPMailer (DKIM) | Sí |
| `mbstring` | Solo PHPMailer (`mb_strlen`, `mb_substr`) | Sí, si se conserva el envío de correo |
| `openssl` | SMTP sobre TLS (puerto 587) | Sí |
| `allow_url_fopen` **o** `curl` | `file_get_contents()` a la API de reCAPTCHA (`procesa.php:11`) | Sí |
| `gd` / `imagick` | **No usados hoy**; necesarios solo si se implementa PERF-001 | No |
| `session.upload_progress.enabled=0` | Mitigación oficial CVE-2026-109619/115560; la app no usa progreso de subida | **Sí** |
| `memory_limit=-1` (vía `php_admin_value`) | Mitigación oficial CVE-2026-109618 | **Sí** (temporal, §7.3) |
| `post_max_size` 8M o 32M | Mitigación oficial; la app sube imágenes → 32M | **Sí** (temporal) |
| `display_errors=Off`, `log_errors=On` | SEC-024; con `E_ALL` las advertencias de PHP 8 romperían salidas AJAX y descargas | **Sí** |

---

## 7. Investigación de la vulnerabilidad crítica

### 7.1 Verificación de la hipótesis inicial

La hipótesis del encargo (**«PHP2Shell», CVE-2026-109618 y CVE-2026-109619**) **se confirma** con
fuentes oficiales y de organismos de respuesta:

| Dato | Valor verificado | Fuente |
|---|---|---|
| Nombre | php2shell | [Ubuntu](https://ubuntu.com/blog/php2shell-vulnerability-fixes-available) |
| CVE-2026-109618 | RCE por corrupción en el manejo de *out of memory* (OOM); GHSA-w8hw-w9fx-j79w | [php.net](https://www.php.net/archive/2026.php#2026-10-21-5) · [CERT-EU 2026-018](https://cert.europa.eu/publications/security-advisories/2026-018/) |
| CVE-2026-109619 | RCE por estado global obsoleto (*stale global state*); GHSA-6wmf-4rv5-p3rp | ídem |
| Severidad | **CVSS v4.0 = 9.2 (CRITICAL)** en ambas | php.net · CERT-EU |
| Tipo de ataque | **RCE sin autenticación**; con `mod_php`, un único requerimiento puede desencadenarlo **antes de ejecutar código de la aplicación** | php.net · CERT-EU |
| Divulgación | 21 oct 2026 (adelantada desde el 22 por filtración pública) | Ubuntu · CERT-EU |
| Versiones corregidas | **8.5.12 · 8.4.27 · 8.3.36 · 8.2.35** | php.net (notas de lanzamiento del 21-10) |
| Versiones afectadas | 8.5 < 8.5.12 · 8.4 < 8.4.27 · 8.3 < 8.3.36 · 8.2 < 8.2.35 · **todas las ramas EOL (8.1 y anteriores)** | CERT-EU |
| Explotación | «las PoC iniciales han empezado a circular… aumenta la probabilidad de que los atacantes ya estén explotando» | CERT-EU 2026-018 |
| Recomendación de CERT-EU | Parchear de inmediato; si no es viable, **aislar de la red** las aplicaciones expuestas hasta aplicar y verificar el parche | CERT-EU 2026-018 |
| Tercera vulnerabilidad | **CVE-2026-115560** (revelada el 23-10-2026, sin detalle técnico); sin parche fuera de ciclo; se mitiga con `session.upload_progress.enabled=0` | php.net (advisoría informativa 23-10) · CERT-EU |

### 7.2 Detalle técnico que afecta al diseño del plan

**CVE-2026-109618 (OOM):** PHP aplica `memory_limit` con `longjmp()`, abortando la petición al
superar el límite. La interrupción puede ocurrir mientras datos internos de la petición están
parcialmente inicializados (por ejemplo, al analizar una subida de archivo multipart). La limpieza
posterior puede tratar datos inválidos como válidos y liberar memoria no inicializada que aún
contiene datos controlados por el atacante.

**CVE-2026-109619 (estado obsoleto):** estado interno propiedad de una petición sobrevive a la
liberación de su memoria —**por ejemplo, tras un error fatal**—. Una petición posterior atendida por
el mismo *worker* puede usar ese estado obsoleto antes de que la inicialización normal lo reinicie.

> **Conexión directa con este repositorio:** el código tiene **errores fatales garantizados en cada
> visita** en PHP ≥ 7 (`index.php:606`, `catalogo.php:355`, `otros.php:249,251`) y varios más
> alcanzables (`admin_ver_producto_otro.php` por etiquetas cortas, todo el envío de correo por
> `__autoload`, `producto_detalle.php:355` por `TypeError`). La recomendación oficial para
> CVE-2026-109619 incluye, literalmente, **«corregir los errores fatales y los tiempos de espera que
> los atacantes puedan alcanzar»**. Es decir: la eliminación de las incompatibilidades de PHP 8 no es
> solo un requisito de compatibilidad, es **parte de la mitigación del CVE**.

### 7.3 Mitigaciones oficiales (aplicables antes de migrar)

> **Advertencia que el plan asume explícitamente:** ninguna de estas medidas hace segura la
> instalación, ni sustituye al parche. Y **ningún control de aplicación** (login, WAF de aplicación,
> validación de entrada, CSRF) detiene php2shell, porque el ataque se produce en el motor.

| Medida | CVE | Cómo se aplica en este entorno | Efecto | Límite |
|---|---|---|---|---|
| `memory_limit=-1` con `php_admin_value` (Apache/FPM), sin valores que lo reviertan | 109618 | Configuración del dominio en el panel + `.htaccess` si el proveedor lo permite | Elimina el fallo controlable de límite de memoria | Una falla real de asignación aún puede alcanzar la ruta vulnerable |
| `post_max_size=32M`, `upload_max_filesize<32M` | 109618 | ídem (la app sube imágenes: no se puede poner 8M) | Reduce la superficie de análisis multipart | No cubre otras rutas |
| Límites en el servidor/proxy (tamaño decodificado, nº de campos, partes multipart, cabeceras, profundidad) | 109618 | Apache `LimitRequestFields`, `LimitRequestBody`, `LimitRequestFieldSize`; proxy del proveedor | Limita la entrada controlable | No sustituye al parche |
| Límite de memoria de contenedor/cgroup como frontera de disponibilidad | 109618 | Solo si el plan cambia a VPS/contenedor | Contención del daño | No usar `RLIMIT_AS`/`RLIMIT_DATA` |
| `session.upload_progress.enabled=0` **antes** del análisis de la petición (no `ini_set`, no `.user.ini`) | 109619, 115560 | `php_admin_value` / `php.ini` del dominio; reiniciar todos los *workers* | Bloquea las rutas de sesión confirmadas | No cubre otras variantes |
| `fatal_error_backtraces=0` | 109619 | Solo disponible en PHP 8.5 | Bloquea la ruta de traza de error fatal | Solo esa ruta |
| Eliminar ajustes obsoletos por petición que emitan diagnósticos antes de la inicialización | 109619 | Revisar `.htaccess` (`php_flag`/`php_value`) y `ini_set` en código | Reduce rutas | Ocultar con `error_reporting`/`@` **no** ayuda |
| **Corregir errores fatales alcanzables y tiempos de espera** | 109619 | **T-008** de este plan (CMP-001, 002, 005) | Elimina rutas y reduce *churn* de *workers* | — |
| Aislar de la red las aplicaciones expuestas | ambas | Solo como último recurso | Elimina exposición | Coste operativo y de negocio |

**Nota sobre `allow_url_fopen`:** la aplicación lo usa para reCAPTCHA (`procesa.php:11`). Si una
política lo desactiva, el formulario de contacto dejará de funcionar: debe migrarse a `curl` o
mantenerse la directiva (decisión D-05).

### 7.4 Backports para ramas sin soporte

El proyecto PHP publicó *backports* mínimos de código fuente para **7.4, 8.0 y 8.1** (ramas
`PHP-7.4-CVE-2026-109618-109619`, etc.). Implicaciones para este plan:

- **No cubren PHP 5.6 ni 7.0–7.3**, que es probablemente el runtime real de este sitio (§3.3).
- Requieren **compilar** PHP, lo que en hosting compartido no es posible.
- Por tanto, **los backports no son una solución para este sistema**: solo sirven si el proveedor los
  empaqueta. Se registra como decisión D-03.

### 7.5 Fuentes no concluyentes

- `https://www.ncsc.gov.uk/news/critical-security-issue-affecting-php`: **consultado (HTTP 200)**; el
  contenido útil quedó truncado en la consulta, por lo que **no se extraen conclusiones propias** de
  esa página. Los datos técnicos de este plan proceden de php.net, CERT-EU y Ubuntu, que coinciden
  entre sí.
- `https://www.php.net/manual/es/migration85.php` y `migration80.incompatible.php`: consultadas como
  referencia de cambios de comportamiento; los casos concretos que afectan a este código están en el
  anexo `PHP8_COMPATIBILITY_MATRIX_FONARTE.md` con su propia cita por versión.

## 8. Matriz de compatibilidad

Registro completo con los siete campos exigidos (comportamiento actual, cambio requerido,
funcionalidad afectada, corrección propuesta, prueba de aceptación, impacto y condiciones) en
**`PHP8_COMPATIBILITY_MATRIX_FONARTE.md`**. Aquí se resume y se clasifica.

### 8.1 Incompatibilidades bloqueantes (el sitio no arranca en PHP 8)

| ID | Elemento | Ubicación | Comportamiento actual | Cambio requerido | Efecto en PHP 8.5 |
|---|---|---|---|---|---|
| CMP-001 | `mysql_free_result()` | `index.php:606`; `catalogo.php:355`; `otros.php:249` y `:251` | Se libera el resultado con la API `mysql_*` | Sustituir por `mysqli_free_result()` o eliminar la llamada | **Fatal error** al final de cada página |
| CMP-002 | Etiquetas cortas `<?` | `admin_ver_producto_otro.php:354`, `:357`, `:360` | `<?  } ?>` se interpreta como PHP | Reemplazar por `<?php … ?>` | **Parse error** con `short_open_tag=Off` (valor por defecto) |
| CMP-003 | `__autoload()` | `PHPMailer/PHPMailerAutoload.php:45` | Autocarga con `__autoload` | Actualizar PHPMailer a 6.x (usa `spl_autoload_register`/Composer) | **Fatal error** al incluir el archivo: todo envío de correo cae |
| CMP-004 | PHPMailer 5.2.16 | `PHPMailer/` (129 archivos); `class.phpmailer.php:2627` (`get_magic_quotes_runtime()`), `:2630,2642` (`set_magic_quotes_runtime()`); `extras/htmlfilter.php:351` | Biblioteca EOL | Migrar a PHPMailer 6.x; eliminar `extras/htmlfilter.php` (no usado) | Fatal en `encodeFile()` (adjuntos) y en el archivo con llaves |
| CMP-005 | `count()` sobre `string` | `producto_detalle.php:355` (`count($a[1])`, donde `$a[1]` es cadena) | En PHP 7 devuelve 1 con aviso | Reemplazar por comprobación de existencia: `isset($a[1])` | **`TypeError` fatal** en toda ficha con Spotify |
| CMP-006 | `mysql_real_escape_string()` alcanzable | `admin_precio_envios.php:59` (1.ª definición, invocada en `:122-123`) | Escapa con la API `mysql_*` | Usar `mysqli_real_escape_string($conexion, …)` o preparadas | **Fatal error** al dar de alta una tarifa de envío |
| CMP-007 | `get_magic_quotes_gpc()` en bloque muerto | 66 definiciones (p. ej. `index.php:6-8`); 65 usos en 61 archivos | Bloque `if (PHP_VERSION < 6)` nunca se ejecuta | Eliminar el bloque junto con la función | No falla hoy, pero es una **trampa latente** |

**Consecuencia:** el sistema **no puede ejecutarse** en PHP 8 hasta cerrar CMP-001, 002, 003/004, 005
y 006. Son siete correcciones de alcance pequeño (una línea por sitio, salvo la migración de
PHPMailer).

### 8.2 Cambios de comportamiento con riesgo alto (no rompen la compilación, sí el funcionamiento)

| ID | Cambio en PHP | Evidencia en el repositorio | Riesgo | Corrección |
|---|---|---|---|---|
| CMP-008 | `utf8_encode()`/`utf8_decode()` **deprecadas** en 8.2 | **238 líneas / 516 invocaciones / 48 archivos** de la raíz (p. ej. `index.php:344-347`, `ajax_contenido_ticket.php:270`) | `E_DEPRECATED` en cada petición; **eliminadas en PHP 9**; conversiones en cadena (`utf8_encode(utf8_decode($x))`) no hacen nada | Normalizar la BD a `utf8mb4` + `set_charset()` y **eliminar** las 516 llamadas (no sustituirlas 1:1) |
| CMP-009 | **Modo de error de `mysqli` cambia de «silencioso» a «excepciones»** en 8.1 | 267 líneas `or die(mysqli_error($conexion))`; 0 usos de `mysqli_report` | El patrón `or die(...)` **deja de ejecutarse**: cualquier error de consulta lanza `mysqli_sql_exception` no capturada → 500 y traza en registro | Añadir `mysqli_report()` explícito y un manejador global de excepciones; sustituir los 267 `die()` por manejo controlado |
| CMP-010 | `htmlspecialchars()`/`htmlentities()` cambian sus *flags* por defecto a `ENT_QUOTES\|ENT_SUBSTITUTE` en 8.1 | 24 usos | Las comillas simples pasan a `&#039;`; el UTF-8 inválido se sustituye en vez de devolver cadena vacía | Revisar los 24 usos y fijar *flags* explícitos |
| CMP-011 | Variables y claves de array indefinidas pasan a **warning** (8.0) | `index.php:312,364,419,467` (`do/while` sobre resultado nulo); `catalogo.php:95` (`$_GET['letra']` sin `isset`); `ajax_contenido_ticket.php:134` (`$row_DatosCupon` fuera de alcance); `producto_detalle.php:376,383` (`$ssaux[1]`) | Con `display_errors=On` el HTML del *warning* se **inserta en fragmentos AJAX**, en descargas `.xls` y antes de `header()` | `display_errors=Off` + corregir los accesos (`isset`, `?? null`, `while` en vez de `do/while`) |
| CMP-012 | Pasar `null` a parámetros internos no *nullable* está **deprecado** (8.1) | 516 `utf8_*` y 24 `htmlspecialchars` reciben valores de BD que pueden ser `null` | `E_DEPRECATED` masivo; en PHP 9 sería `TypeError` | Coerción explícita `(string)` o eliminación de las conversiones (CMP-008) |
| CMP-013 | `substr()` devuelve `''` en lugar de `false` (8.0) | Uso intensivo de `substr()` en indexación de textos (`index.php:344,394,448,497`) | Comparaciones `if (substr(...))` cambian de resultado | Revisar los puntos donde el resultado se usa como booleano |
| CMP-014 | `mysqli::connect()` devuelve `true` en vez de `null` | `Connections/conexion.php:12` | Sin efecto en este código | Ninguna |

### 8.3 Elementos auditados que **no** suponen incompatibilidad (no observado)

Verificado por búsqueda en todo el árbol: `create_function`, `each`, `money_format`, `ereg*`, `split`,
`mcrypt_*`, `strftime`, `FILTER_SANITIZE_STRING`, `unserialize`, `assert()` con cadena,
`implode()` con orden legado, `parse_str()` con un argumento, `libxml_disable_entity_loader`,
`openssl_free_key`, `openssl_x509_free`, `read_exif_data`, `hebrevc`, `convert_cyr_string`,
`gzgetss`, `png2wbmp`/`jpeg2wbmp`/`image2wbmp`, `session_register`, `sql_regcase`,
`call_user_method`, `define_syslog_variables`: **0 usos**. Tampoco hay clases propias (0
declaraciones `class`), por lo que la deprecación de propiedades dinámicas (8.2) y la compatibilidad
de tipos de retorno en clases internas (8.1) **no aplican**.

### 8.4 Dependencias y su estado de compatibilidad

| Dependencia | Versión actual | ¿Compatible con PHP 8.5? | Acción | Riesgo de la actualización |
|---|---|---|---|---|
| PHPMailer | 5.2.16 | **No** (fatal) | Migrar a 6.x (idealmente vía Composer) | **Alto**: cambia API (`PHPMailer\PHPMailer\PHPMailer`, excepciones, `addAddress` valida) en 14 archivos |
| Zebra_Pagination | 2.2.1 (2016) | Compatible (sin API retirada) | Mantener; fijar versión | Bajo; verificar con regresión de catálogo |
| reCAPTCHA (sin SDK) | `file_get_contents` | Compatible | Migrar a `curl` solo si se restringe `allow_url_fopen` | Bajo |
| jQuery | 1.11.1 local + 1.12.0 CDN + 1.6.4 raíz | **Independiente de PHP** | Postergar a Fase G | Medio (`.load()`, `.size()`, `.andSelf()` en plantillas) |
| Bootstrap | 3.3.6 | Independiente de PHP | Postergar a Fase G | Alto (rejilla, glyphicons) |
| Font Awesome | 4.x | Independiente | Postergar | Bajo |
| Plantillas de terceros | Laravel / React / HTML | **No se ejecutan**; su presencia en el webroot es un riesgo (SEC-023) | Retirar del despliegue | Nulo |

### 8.5 Herramientas de análisis: disponibilidad y uso previsto

| Herramienta | ¿Ejecutada en esta fase? | Motivo | Cómo debe usarse |
|---|---|---|---|
| `php -l` (lint) | **Sí** | Disponible en el entorno local (PHP 8.2.12) | `php -l` sobre los 358 archivos `.php` en cada *commit* (T-013) |
| PHPCompatibility (PHP_CodeSniffer) | **No** | No instalada; instalarla modifica el entorno y no está autorizado | Instalar en el entorno de desarrollo y analizar con `testVersion 8.5` (T-013) |
| PHPStan | **No** | Ídem | Nivel 0→2 sobre los archivos nuevos o modificados; no es viable en todo el árbol heredado |
| Psalm | **No** | Ídem | Alternativa a PHPStan; no usar ambos |
| Composer | **No hay** `composer.json` en la aplicación | La aplicación no gestiona dependencias | Introducirlo **solo** para PHPMailer 6 (T-022), sin migrar el resto |
| PHPUnit | **No** | No hay pruebas | Usar solo para la capa nueva (`lib/`); la regresión del monolito se hará con pruebas HTTP (T-032) |
| `composer audit` / OSV | **No** | Sin manifiesto que auditar hoy | Tras introducir Composer (T-022) |

**Declaración expresa:** el análisis de esta fase es **estático**. No se ejecutó la aplicación, no se
consultó la base de datos, no se instaló ninguna herramienta y no se envió ninguna petición al sitio
en producción.

---

## 9. Registro de hallazgos de seguridad

Los 29 hallazgos con los once campos exigidos (evidencia, escenario de riesgo, archivos a modificar,
prueba de corrección y riesgo de regresión) están en **`SECURITY_FINDINGS_FONARTE.md`**. Resumen
trazable:

| ID | Categoría | Ubicación (archivo:líneas) | Estado | Severidad | Impacto | Recomendación | Prueba de corrección | Riesgo de regresión | Tarea |
|---|---|---|---|---|---|---|---|---|---|
| SEC-001 | Exposición de secretos | `pass .txt` (raíz) | Confirmado | Crítica | Compromiso de hosting, BD, correo, GitHub y 2FA | Rotar + privatizar + purgar historial | Credenciales viejas no autentican | Nulo | T-001 |
| SEC-002 | Exposición de secretos | `Connections/conexion.php:20-39` | Confirmado | Crítica | Acceso directo a BD de producción | Rotar + variables de entorno + denegar HTTP | `curl` a `Connections/` → 403 | Medio (config) | T-001, T-025 |
| SEC-003 | Exposición de secretos | `configuraciones_email.php:23` | Confirmado | Crítica | Suplantación de correo corporativo | Rotar + variable de entorno + SPF/DKIM/DMARC | Correo sale con nueva credencial | Medio (SMTP) | T-001, T-025 |
| SEC-004 | Exposición de secretos | `procesa.php:6`, `registrate_procesa.php:45-46` | Confirmado | Alta | Captcha anulable | Regenerar claves + validar `hostname` | Token de otro dominio rechazado | Bajo | T-001, T-026 |
| SEC-005 | Exposición de datos | `script_BD/fonartecommerce.sql` | Confirmado | Crítica | Dump con PII y contraseñas descargable | Respaldo privado → retirada → bloqueo | `curl` → 403 | Nulo | T-003 |
| SEC-006 | Inyección SQL | `login.php:57` | Confirmado | Crítica | **Bypass de autenticación** | Preparadas + `password_verify` | `' OR '1'='1` rechazado | Medio | T-006, T-028 |
| SEC-007 | Inyección SQL | `cuenta.php:67` | Confirmado | Crítica | Suplantación de cliente | Preparadas + hash | ídem | Medio | T-006, T-028 |
| SEC-008 | Autenticación | `usuarios.psw`, `usuarios_ecommerce.psw`; `registrate_procesa.php:64-71` | Confirmado | Crítica | Contraseñas en claro | `password_hash` + rehash progresivo | Columna con prefijo `$2y$`/`$argon2` | **Alto** (flujo de cambio) | T-028 |
| SEC-009 | Autorización | 9 archivos `ajax_contenido_*.php` (ver anexo) | Confirmado | Crítica | Escrituras anónimas en catálogo | Guarda común + POST + CSRF | Anónimo → 401/403 sin efecto | Medio (modales) | T-005 |
| SEC-010 | Autorización | `ajax_contenido_ticket.php:149-172`, `:323` | Confirmado | Crítica | Pedidos marcados «PAGADO» sin pago | POST autenticado + correo desde BD | GET anónimo → 403 | Medio | T-005 |
| SEC-011 | Autorización (IDOR) | `ajax_contenido_ticket.php:67,100`; `estampa.php:54,129` | Confirmado | Alta | Lectura de pedidos ajenos | Verificar propiedad o rol | Dos sesiones no se cruzan | Bajo | T-005 |
| SEC-012 | Inyección SQL | ~45 sitios (tabla en el anexo) | Confirmado | Crítica | Extracción de toda la BD | Preparadas en el 100 % | Batería de inyección en verde | **Alto** (volumen) | T-029 |
| SEC-013 | Autorización | `reporte_excel.php:1-3,53,60,67` | Confirmado | Alta | Descarga del histórico de pedidos | Sesión + validación de fechas | POST anónimo → 401 | Bajo | T-005 |
| SEC-014 | XSS reflejado | `ajax_contenido_borra_prod.php:109,135`; `busqueda.php:126`; otros 5 | Confirmado | Alta | Ejecución de script en el origen | Escape contextual | Payload renderizado como texto | Bajo | T-030 |
| SEC-015 | XSS almacenado | `ajax_contenido_ticket.php:270-285`; `js/ticket_handler.js:74` | Confirmado | Alta | Secuestro de sesión de administrador | Escape + DOM seguro | Nombre malicioso se muestra literal | Bajo | T-030 |
| SEC-016 | XSS almacenado | 204 puntos (p. ej. `index.php:347`) | Confirmado | Media | Persistencia de código en público | Escape sistemático | 0 emisiones sin escapar | Bajo | T-030 |
| SEC-017 | Lógica de negocio | `producto_detalle.php:194-222` (precio en `:212`) | Confirmado | Crítica | **Fraude económico** | Precio desde catálogo en servidor | Precio manipulado se ignora | **Medio-alto** | T-007 |
| SEC-018 | CSRF | Todos los formularios; `d_semana.php:60-70`, `lanzamientos.php:70-80`, `novedades.php:63-72`, `en_detalle.php:62-71` | Confirmado | Alta | Acciones en nombre de la víctima | Token por sesión + solo POST | POST sin token → 403 | Medio | T-027 |
| SEC-019 | Inyección SQL (causa raíz) | 60 archivos; `index.php:10`, `login.php:15`, `catalogo.php:15` | Confirmado | Alta | Invalida cualquier parche aislado | Eliminar la función | 0 definiciones de `GetSQLValueString` | Medio | T-029 |
| SEC-020 | Subida de archivos | `sube_foto_portada.php:16-41` y 3 variantes | Confirmado | Alta | Escritura anónima en el webroot | Sesión + CSRF + MIME + renombrado | Subida anónima → 401 | Medio | T-031 |
| SEC-021 | Sesiones | `login.php:2-4,67`; `cuenta.php:84`; `salir.php:10-14` | Probable | Media | Fijación / robo de sesión | Flags + regeneración + `session_destroy` | Cookie con HttpOnly/Secure/SameSite | Bajo | T-026 |
| SEC-022 | Exposición de archivos | `.git/` en el webroot | Probable | Alta | Código e historial públicos | Mover fuera y bloquear | `/.git/config` → 404 | Nulo | T-025 |
| SEC-023 | Exposición de información | `README.md`, `implementation_plan*.md`, `*.xlsx`, `*.docx`, `pasos.txt` | Confirmado | Media | Mapa del ataque y datos de negocio | Retirar del webroot + bloquear extensiones | `curl` → 403 | Nulo | T-003 |
| SEC-024 | Exposición de información | 267 `or die(mysqli_error())` | Confirmado | Media | Errores internos en la respuesta | `display_errors=Off` + log + manejador | Error genérico + entrada en log | Bajo | T-009, T-033 |
| SEC-025 | Dependencias | jQuery 1.11.1/1.12.0/1.6.4; Bootstrap 3.3.6; PHPMailer 5.2.16 | Confirmado | Media | XSS de cliente y EOL | Unificar jQuery 3.7; PHPMailer 6 | Una versión por biblioteca | Medio | T-022, T-042 |
| SEC-026 | Inyección de cabeceras | `mail/contact.php:19`; `bin/contact_me.php:18-23` | Confirmado | Baja | Correo malformado | Eliminar si no se usan | 0 referencias en HTML público | Nulo | T-003 |
| SEC-027 | Exposición de datos | `cuenta.php:84`; `login.php:72` | Confirmado | Baja | Contraseña en la sesión | Seleccionar solo columnas necesarias | `var_dump($_SESSION)` sin `psw` | Bajo | T-026 |
| SEC-028 | Exposición de información | `p.php`, `pruebas.php`, `sdss.php`, `blank.php`, `blank_2.php`, `version.php`, `prueba.php`, `email_prueba.php`, `valida_psw.php` | Confirmado | Media | Superficie y salida de depuración servidas | Retirar del despliegue | Rutas → 404 | Nulo | T-003 |
| SEC-029 | Manejo de errores | Consecuencia de CMP-009 (8.1) con `display_errors` activo | Probable | Media | Trazas y rutas del servidor en la respuesta | `display_errors=Off` + manejador global | Respuesta sin rutas | Bajo | T-009, T-033 |

**Totales del registro: 29 hallazgos — 26 confirmados · 3 probables · 0 pendientes.**
Severidad: 11 críticos · 8 altos · 10 medios · 3 bajos (detalle por fila arriba).

### 9.1 Priorización de los hallazgos (criterio)

| Nivel | Criterio | Hallazgos |
|---|---|---|
| **Contención inmediata (horas)** | Explotable por Internet sin credenciales, o compromete infraestructura | SEC-001 a SEC-005, SEC-006, SEC-007, SEC-009, SEC-010, SEC-017, SEC-019 |
| **Antes de cambiar el runtime** | Debe estar cerrado para que la migración no amplíe la superficie | SEC-011, SEC-013, SEC-024 |
| **Después de estabilizar** | Requiere cambios amplios o coordinación con el front-end | SEC-012, SEC-014, SEC-015, SEC-016, SEC-018, SEC-020, SEC-031 |
| **Con la infraestructura** | Depende del servidor | SEC-021, SEC-022, SEC-025, SEC-029 |
| **Higiene** | Sin impacto directo | SEC-023, SEC-026, SEC-027, SEC-028 |

### 9.2 Hallazgos de seguridad **no observados** (declaración de alcance)

Se buscó explícitamente y **no se encontró evidencia** de: ejecución de comandos del sistema
(`eval`, `system`, `exec`, `shell_exec`, `passthru`, `popen`, comillas invertidas): **0 usos**;
inclusión de archivos con variable (`include $var`): **0**; deserialización insegura
(`unserialize`): **0**; XXE: **0** parsers XML propios; SSRF: la única petición saliente es a una URL
fija de Google; inyección de plantillas: no hay motor de plantillas; carga de archivos ejecutables:
bloqueada por la lista blanca de extensiones (debe conservarse al corregir SEC-020).
**La ausencia no descarta el riesgo**: es consecuencia del alcance estático.

---

## 10. Hallazgos de rendimiento y mantenibilidad relevantes para la migración

Solo se incluyen los que **condicionan la migración o su ventana de riesgo**; el resto está en
`DICTAMEN_TECNICO.md`.

### 10.1 Rendimiento

| ID | Hallazgo | Evidencia | Por qué importa para la migración | Fase |
|---|---|---|---|---|
| PERF-001 | Imágenes servidas a tamaño completo (663 MB, media 408 KB, 1 517 carátulas; 1 163 > 200 KB) | `index.php:340,390,444,493` fijan 165 px sobre el original | PHP 8.1+ añade avisos; y la ventana de cambio incluye *cache warm*: el peso afecta a la verificación | G |
| PERF-003 | `ORDER BY RAND()` en 4 consultas del inicio, sin `LIMIT` | `index.php:65,103,140,177` | Con `mysqli` en modo excepción, un fallo aquí tumba el inicio entero (CMP-009) | G |
| PERF-005 | Conteo de paginación con `SELECT *` + `mysqli_num_rows` | `catalogo.php:46-49`, `:103-106` | Duplica la carga en la ruta más visitada tras el cambio de runtime | G |
| PERF-006 | CSS crítico en línea en cada petición | `menu.php:87` → `estilos.php` | No cacheable; irrelevante para la migración, relevante para la verificación de rendimiento | G |
| PERF-007 | Sin compresión ni caché HTTP | `.htaccess` (42 líneas) | Se aborda junto con las cabeceras de seguridad en la misma edición del `.htaccess` | D |
| DB-002 | 0 índices secundarios | 24 tablas del dump | Añadir índices **antes** de la ventana de cambio reduce el tiempo de verificación | G (o D si se autoriza) |
| DB-003 | Importes `int`, FKs `text` | `pedido.total int`, `productos.genero text` | Migrar tipos es un cambio de datos: **no** debe coincidir con la ventana de runtime | G |

### 10.2 Mantenibilidad

| ID | Hallazgo | Evidencia | Impacto en la migración | Fase |
|---|---|---|---|---|
| MNT-001 | 119 archivos en la raíz sin módulos | inventario §4.1 | Dificulta el inventario de puntos a tocar; obliga a trabajar con listas verificadas por `grep` | G |
| MNT-002 | 66 copias de `GetSQLValueString`, 22 de `isAuthorized` | conteo por patrón | El escapado está comentado en 60 archivos: una corrección manual archivo por archivo tiene alta probabilidad de omisión | T-029 (centralizar) |
| MNT-003 | 0 pruebas, 0 CI | repositorio | **Riesgo principal de la migración**: no hay red de seguridad; obliga a crear el *baseline* manual (T-012) | A/E |
| MNT-004 | 17 archivos de respaldo/prueba en el webroot | p. ej. `ajax_contenido_selecciona_dir_RESPALDO.php` | Duplican la superficie y **también** deben corregirse o retirarse: no se migran | E0 |
| ARC-001/002 | Sin capas, con duplicación | §3 | Impiden aplicar un cambio transversal en un solo punto; motivo del orden de tareas | G |
| OPS-005 | Sin respaldo ni restauración probada | `bin/` (solo `contact_me.php`) | Sin respaldo **no se puede** iniciar la migración: es la condición de avance de la Fase A | A |
| OPS-001 | Despliegue manual por FTP | `README.md:194-231` | Aumenta la probabilidad de desplegar un árbol inconsistente; exige lista de comprobación (T-036) | F |
| OPS-004 | Sin observabilidad | 0 `error_log` | Sin registro no se puede diagnosticar la migración; se resuelve antes de la ventana | D |

---

## 11. Diseño de correcciones

Cada bloque sigue los doce puntos exigidos. Se agrupan por causa común para evitar repetir el mismo
diseño en hallazgos que comparten solución.

### 11.1 Bloque A — Capa de datos con sentencias preparadas (SEC-012, SEC-019, SEC-006, SEC-007, CMP-009)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | Las consultas se construyen por concatenación (≈45 sitios) o con `GetSQLValueString()`, cuya línea de escapado está comentada en 60 archivos (p. ej. `index.php:10`). El caso `"text"` solo añade comillas. `mysqli` no tiene `mysqli_report` configurado. |
| **2. Problema** | Inyección SQL estructural, con bypass de autenticación en `login.php:57` y `cuenta.php:67`. En PHP 8.1 el modo de error cambia a excepciones y los 267 `or die()` dejan de ejecutarse. |
| **3. Comportamiento que debe conservarse** | Las mismas consultas, los mismos filtros, el mismo orden de resultados, el mismo HTML. Las páginas deben seguir tolerando valores ausentes (p. ej. `catalogo.php` sin `categoria` cae en `categoria=1` por diseño, `:97-100`). |
| **4. Cambio recomendado** | Crear `lib/db.php` con: `db()` (conexión única, `set_charset('utf8mb4')`, `mysqli_report(MYSQLI_REPORT_ERROR \| MYSQLI_REPORT_STRICT)`), `db_query(string $sql, array $params = [])` con `mysqli_prepare`/`bind_param`/`get_result()`, y `e()` (escape contextual). Migrar consulta por consulta, empezando por los 10 puntos públicos y los 11 endpoints. |
| **5. Archivos implicados** | `Connections/conexion.php`, nuevo `lib/db.php`; `login.php`, `cuenta.php`, `catalogo.php`, `generos.php`, `firelink.php`, `js_despliega_art.php`, `js_estados.php`, `pago.php`, `reporte_excel.php`, `form_nueva_direccion.php`, `estampa.php`, `admin_edita_cupon.php`, `admin_ver_producto.php`, los 11 `ajax_contenido_*.php` |
| **6. Dependencias** | T-006 (parche urgente de los dos logins) se ejecuta antes y de forma aislada; T-019 (vendor de `lib/` fuera del webroot o protegido) |
| **7. Efectos secundarios** | `get_result()` requiere `mysqlnd`; si no está, usar `bind_result`/`fetch`. El cambio a excepciones convierte errores silenciosos en 500: **debe** desplegarse junto con el manejador global (T-033) y `display_errors=Off` |
| **8. Estrategia** | Por lotes de 5-8 archivos, con *canary* en staging; matriz de funcionalidades como lista de verificación; nunca mezclar con cambios de presentación |
| **9. Pruebas de seguridad** | Conjunto de cargas por parámetro (`'`, `"`, `--`, `UNION SELECT`, `OR 1=1`, `%`, `_`) inyectadas en los ~45 parámetros inventariados; todas deben devolver resultados vacíos, error controlado o valor literal |
| **10. Pruebas funcionales** | REG-003, REG-004, REG-005, REG-008, REG-009, REG-014, REG-019, REG-027, REG-030, REG-033, REG-034 |
| **11. Criterio de aceptación** | `grep -c "function GetSQLValueString"` = 0 · 0 concatenaciones de `$_GET/$_POST` en SQL · `grep -c "or die(mysqli_error"` = 0 · toda la matriz funcional en verde |
| **12. Reversión** | Revertir el lote de archivos (despliegue por archivos, no por base de datos); `lib/db.php` es adicional y puede quedar sin uso |

### 11.2 Bloque B — Autorización centralizada y CSRF (SEC-009, SEC-010, SEC-011, SEC-013, SEC-018)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | La guarda `isAuthorized()` está copiada en 22 archivos y aplicada en 19 páginas administrativas, pero **no** en los 11 endpoints AJAX funcionales. No existe ningún token CSRF. Varias acciones de estado se ejecutan por `GET` (`d_semana.php:60`, `lanzamientos.php:70`, `novedades.php:63`, `en_detalle.php:62`, `ajax_contenido_ticket.php:149`). |
| **2. Problema** | Cualquier visitante puede ejecutar escrituras administrativas; cualquier página externa puede dispararlas con una imagen. |
| **3. Comportamiento que debe conservarse** | Los modales del panel deben seguir funcionando con la sesión activa; el ticket y el botón «Pagado» deben conservar su flujo (el administrador abre el ticket, pulsa Pagado, se envía el correo al comprador y se imprime la estampa). |
| **4. Cambio recomendado** | `lib/auth.php` con `require_admin()`, `require_cliente()`, `csrf_token()`, `csrf_check()`, `is_admin()`. Los 11 endpoints pasan a: `session_start` → `require_admin()` → exigir `POST` para escrituras → `csrf_check()` → responder JSON. El botón «Pagado» pasa a ser un `POST` con token dentro del formulario del modal, y el correo se toma de `usuarios_ecommerce.email` (nunca de la URL). |
| **5. Archivos implicados** | Nuevo `lib/auth.php`; los 11 `ajax_contenido_*.php`; `d_semana.php`, `lanzamientos.php`, `novedades.php`, `en_detalle.php`; las 19 páginas administrativas (para emitir el token en sus formularios); `reporte_excel.php`, `estampa.php` |
| **6. Dependencias** | T-019; coordinación con `js/ticket_handler.js` y con los `$.load()` de los modales (T-035) |
| **7. Efectos secundarios** | Si el token no se emite correctamente, los modales dejan de guardar. Si la sesión caduca mientras el modal está abierto, el usuario verá 401 en lugar de la recarga silenciosa actual. **Es el cambio con mayor riesgo de romper la operación diaria del panel**: requiere prueba manual guiada |
| **8. Estrategia** | (1) Guarda de sesión sola (sin CSRF) en los 11 endpoints, desplegada primero; (2) verificación en staging de todos los modales; (3) CSRF en una segunda entrega; (4) paso de `GET` a `POST` para las 4 acciones destructivas, con enlaces convertidos en formularios |
| **9. Pruebas de seguridad** | Petición anónima a cada endpoint (GET y POST) → 401/403 sin efecto; petición autenticada sin token → 403; petición autenticada con token de otra sesión → 403; `GET` a acción de escritura → 405 |
| **10. Pruebas funcionales** | REG-016, REG-029, REG-030, REG-031, REG-032, REG-033, REG-034 |
| **11. Criterio de aceptación** | 0 endpoints sin `require_admin()` · 0 formularios de escritura sin token · 0 acciones de escritura por `GET` · modales del panel operativos al 100 % |
| **12. Reversión** | Revertir los archivos del lote; el token es aditivo (campo oculto), por lo que puede desactivarse con una constante de configuración |

### 11.3 Bloque C — Integridad del precio y del pedido (SEC-017, DB-006)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | `producto_detalle.php?add_carrito=1&…&precio=X` inserta en `carrito` el precio que envía el cliente (`:212`), junto con `artista`, `album` e `id_producto_fonarte`. Ese precio se propaga a `pedido_productos` (`ajax_contenido_selecciona_dir.php:265-266`) y al total del pedido (`:273,285,288-294`). No hay transacción. |
| **2. Problema** | El importe del pedido es controlable por el usuario. |
| **3. Comportamiento que debe conservarse** | El flujo de compra completo (añadir, cambiar cantidad, elegir dirección, envío, cupón, pago), el cálculo de envío por región, y la posibilidad de comprar sin sesión (carrito temporal `CARRITO_TEMP`). |
| **4. Cambio recomendado** | El enlace de «agregar» envía **solo** `id_producto` (y `talla` cuando aplique). El servidor lee `productos` + `precios` y toma `precio`, `artista`, `album`, `id_producto_fonarte` de la base. Se valida `cantidad` en 1..99. El total se recalcula siempre en servidor al crear el pedido. Se envuelve el alta de pedido en una transacción con `last_insert_id()`. |
| **5. Archivos implicados** | `producto_detalle.php` (`:194-226`), `producto_detalle_otro.php` (`:172-179`), `carrito.php` (`:54-60`, `:111`), `ajax_contenido_selecciona_dir.php` (`:171-297`), `pago.php` (totales), `firelinkPlantilla.php`/`katylaoruga.php` (si emiten enlaces de compra) |
| **6. Dependencias** | Bloque A (para leer el precio con preparadas); BD-003 (`precio` es `int`) si se quieren decimales |
| **7. Efectos secundarios** | Enlaces antiguos con `precio` en la URL deberán seguir funcionando **ignorando** el parámetro (compatibilidad con enlaces compartidos y con caché de navegador); no deben devolver error |
| **8. Estrategia** | Cambiar el emisor y el receptor en el mismo despliegue; mantener el parámetro aceptado pero ignorado durante una versión |
| **9. Pruebas de seguridad** | `?add_carrito=1&id_producto=5&precio=1` → el carrito debe mostrar el precio de catálogo; `cantidad=-1` y `cantidad=0` → rechazadas; `id_producto` inexistente → error controlado sin escritura |
| **10. Pruebas funcionales** | REG-011, REG-012, REG-018, REG-019, REG-020, REG-021, REG-023 |
| **11. Criterio de aceptación** | El total del pedido coincide siempre con la suma de precios de catálogo × cantidad + envío − cupón; ningún parámetro de entrada interviene en un importe |
| **12. Reversión** | Revertir los 3 archivos implicados; no hay cambio de esquema |

### 11.4 Bloque D — Escape contextual de salida (SEC-014, SEC-015, SEC-016, CMP-010, CMP-011)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | 204 emisiones de datos de BD sin escapar, frente a 24 usos de `htmlspecialchars`. `js/ticket_handler.js:74` inserta HTML del servidor con `innerHTML`; `:133-155` usa `document.write`. |
| **2. Problema** | XSS reflejado (parámetros de URL) y almacenado (cliente → administrador; administrador → público). |
| **3. Comportamiento que debe conservarse** | El contenido debe verse **igual**: acentos, símbolos, nombres con `&` o comillas. Los campos que hoy admiten HTML (`promo`, `descripcion`) deben seguir renderizándolo. |
| **4. Cambio recomendado** | Función `e($v)` para contexto HTML (`htmlspecialchars($v ?? '', ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`), `e_attr()` para atributos, `e_url()` para `href/src` (validación de esquema) y `raw()` explícita para el HTML permitido. En JS: sustituir `innerHTML` por construcción de DOM con `textContent`. Para `descripcion`/`promo`: sanear al guardar con lista blanca (HTML Purifier) y renderizar con `raw()` consciente. |
| **5. Archivos implicados** | Nuevo `lib/view.php`; `index.php`, `catalogo.php`, `producto_detalle.php`, `producto_detalle_otro.php`, `ajax_contenido_ticket.php`, `ajax_contenido_borra_prod.php`, `busqueda.php`, `mi_perfil.php`, `pedido_resto_mundo.php`, `admin_ver_producto.php` (30 emisiones), `admin_cupon.php`, `js/ticket_handler.js` |
| **6. Dependencias** | Ninguna dura; conviene hacerlo **después** de la migración para no mezclar causas |
| **7. Efectos secundarios** | Riesgo de **doble escape** (`&amp;amp;`) si el dato ya está escapado en la BD; riesgo de romper el HTML de `descripcion` si se escapa sin lista blanca. Mitigación: inventario previo de los campos que contienen HTML |
| **8. Estrategia** | Por archivo, con captura de pantalla comparativa antes/después en staging; empezar por los sinks de mayor riesgo (ticket, buscador, título) |
| **9. Pruebas de seguridad** | Payloads `<script>`, `<img onerror>`, `"><svg onload>`, `</title><script>` en cada campo mostrado; ninguno debe ejecutarse |
| **10. Pruebas funcionales** | REG-001, REG-005, REG-009, REG-013, REG-030, REG-034 |
| **11. Criterio de aceptación** | 0 emisiones de datos de BD sin `e()`/`raw()` explícito; `ticket_handler.js` sin `innerHTML` con datos del servidor; comparación visual sin diferencias |
| **12. Reversión** | Revertir por archivo; el helper es aditivo |

### 11.5 Bloque E — Sesiones, contraseñas y errores (SEC-008, SEC-021, SEC-024, SEC-027, SEC-029)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | `session_start()` sin parámetros en 43 archivos; 0 flags de cookie; `session_regenerate_id` comentado en `login.php:67`; cierre por `unset` sin `session_destroy`; contraseñas en texto plano; la fila completa del usuario (con `psw`) se guarda en sesión; 267 `die(mysqli_error())`. |
| **2. Problema** | Fijación y robo de sesión; contraseñas recuperables; errores internos expuestos; pérdida de la contraseña en un volcado de sesión. |
| **3. Comportamiento que debe conservarse** | El inicio de sesión (usuario/contraseña), la persistencia de la sesión entre páginas, el carrito asociado a la sesión y el cierre de sesión con redirección a `index.php?alerta=2`. |
| **4. Cambio recomendado** | `lib/session.php`: `session_set_cookie_params(['httponly'=>true,'secure'=>true,'samesite'=>'Lax'])`, `session.use_strict_mode=1`, arranque único; `session_regenerate_id(true)` al autenticar; `session_destroy()` + borrado de cookie al salir; guardar en sesión solo `id`, `nombre`, `email`. Contraseñas con `password_hash`/`password_verify` y rehash progresivo (`password_needs_rehash`). Errores: `display_errors=Off`, `log_errors=On` fuera del webroot, manejador global que registra y devuelve una página genérica. |
| **5. Archivos implicados** | Nuevo `lib/session.php`; `login.php`, `cuenta.php`, `salir.php`, `salir_ecommerce.php`, `menu.php`, `carrito.php`, `mi_perfil.php`, `direcciones_envio.php`, las 19 páginas administrativas; `Connections/conexion.php` (manejador de errores) |
| **6. Dependencias** | `password_hash` existe desde PHP 5.5, por lo que **puede aplicarse antes de migrar**; el flag `secure` exige HTTPS, que ya está forzado por `.htaccess:37-38` |
| **7. Efectos secundarios** | **Todos los usuarios administradores deberán cambiar su contraseña** (decisión D-04). `session_regenerate_id` invalida el identificador: si el flujo de login emite HTML antes del `Location`, hay que reordenar (hoy usa `<script>window.location`). Los flags de cookie pueden impedir la sesión si alguien accede por HTTP: el `301` a HTTPS lo cubre |
| **8. Estrategia** | (1) Flags y regeneración con contraseñas aún en claro; (2) migración de hash con rehash al iniciar sesión; (3) forzado de cambio para las cuentas administrativas; (4) manejador de errores |
| **9. Pruebas de seguridad** | Cookie con `HttpOnly`, `Secure`, `SameSite=Lax`; identificador distinto antes/después del login; sesión inválida tras cerrar; `password_verify` correcto; error provocado sin traza en la respuesta |
| **10. Pruebas funcionales** | REG-013, REG-014, REG-015, REG-024, REG-027, REG-028 |
| **11. Criterio de aceptación** | 0 contraseñas legibles en la base · sesión regenerada en el login · `session_destroy` en el cierre · respuesta sin rutas del servidor ante error |
| **12. Reversión** | Los flags de sesión se pueden desactivar con una constante; la migración de hash es **irreversible** sin conservar las contraseñas originales (decisión D-04) |

### 11.6 Bloque F — Subida de archivos (SEC-020)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | Cuatro manejadores sin sesión ni CSRF; validación solo por extensión; nombre original concatenado (`sube_foto_portada.php:24,37`); sin límite de tamaño propio; sin procesamiento de imagen. |
| **2. Problema** | Escritura anónima en `img/caratulas/` y posible *path traversal* en el nombre. |
| **3. Comportamiento que debe conservarse** | La subida de portada y de imagen secundaria desde el panel de producto, con los formatos usados hoy (`.jpg`, `.jpeg`, `.png`), y que la imagen se muestre en la ficha. |
| **4. Cambio recomendado** | `lib/upload.php`: exigir `require_admin()` + CSRF; validar `finfo` contra `image/jpeg`, `image/png`; validar dimensiones y tamaño (≤ 5 MB); generar el nombre en servidor (`bin2hex(random_bytes(8))` + extensión derivada del MIME); re-codificar con GD (elimina contenido embebido) si la extensión está disponible; conservar la ruta resultante en `productos.ruta_img`. |
| **5. Archivos implicados** | Nuevo `lib/upload.php`; `sube_foto_portada.php`, `sube_foto_secundaria.php`, `sube_foto_portada_play.php`, `sube_foto_secundaria_play.php`; formularios de `admin_nuevo_producto.php`, `admin_ver_producto.php`, `admin_nuevo_firelinkPlaylist.php` |
| **6. Dependencias** | GD **no** está en uso hoy: si se activa la re-codificación, hay que confirmar la extensión en el hosting (T-014) |
| **7. Efectos secundarios** | Cambian los nombres de archivo existentes solo en las subidas nuevas; las rutas antiguas en `productos.ruta_img` **no se tocan**. Si se aplica re-codificación, puede variar ligeramente el peso y la calidad |
| **8. Estrategia** | Desplegar la guarda de sesión primero (corta el abuso) y la validación de contenido después |
| **9. Pruebas de seguridad** | `POST` anónimo → 401; nombre con `../` → rechazado; archivo `.png` con contenido PHP → re-codificado o rechazado; archivo de 20 MB → rechazado; `Content-Type` falsificado → rechazado por `finfo` |
| **10. Pruebas funcionales** | REG-030, REG-031 |
| **11. Criterio de aceptación** | Ninguna subida sin sesión administrativa; nombre generado por el servidor; tipo real validado; la imagen se ve en la ficha |
| **12. Reversión** | Revertir los 4 manejadores; las imágenes ya subidas siguen siendo válidas |

### 11.7 Bloque G — Secretos y configuración (SEC-001, SEC-002, SEC-003, SEC-004, SEC-005, SEC-022, SEC-023, SEC-025)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | Credenciales de hosting, BD de producción/prueba, correo, GitHub y 2FA en `pass .txt` (rastreado y en remoto público); credenciales de BD comentadas en `Connections/conexion.php`; contraseña SMTP en `configuraciones_email.php:23`; claves de reCAPTCHA en `procesa.php:6` y `registrate_procesa.php:46`; dump con PII en `script_BD/`; `.git` en el webroot; documentación interna servida. |
| **2. Problema** | Compromiso de infraestructura independiente de la aplicación. |
| **3. Comportamiento que debe conservarse** | La aplicación debe seguir conectando a la BD y enviando correo **sin cambios funcionales**, solo cambiando el origen de los valores. |
| **4. Cambio recomendado** | `lib/config.php` que lee de variables de entorno con valores por defecto **no sensibles**, y un archivo de configuración **fuera del *document root*** (`/home/<usuario>/fonarte-config/`) cargado por ruta absoluta. Rotación de todas las credenciales. Purga del historial de Git. Retirada del webroot del dump, de `pass .txt` y de la documentación interna. Bloqueo por `.htaccess` de `Connections/`, `script_BD/`, `.git/` y extensiones `.sql/.md/.txt/.xlsx/.docx/.log`. |
| **5. Archivos implicados** | `Connections/conexion.php`, `configuraciones_email.php`, `procesa.php`, `registrate_procesa.php`, los 14 archivos que envían correo, `.htaccess`, `.gitignore`, `pass .txt` (eliminar), `script_BD/*.sql` (mover) |
| **6. Dependencias** | Respaldo verificado (T-004) **antes** de retirar el dump; acceso al panel del hosting para las variables; coordinación con el equipo para el reemplazo de clones tras la purga |
| **7. Efectos secundarios** | Cualquier error en la carga de configuración **impide el arranque** de la aplicación. Requiere *fail fast* con mensaje controlado y verificación en staging. La purga de historial invalida los clones existentes (decisión D-01) |
| **8. Estrategia** | Rotar → privatizar → purgar → mover fuera del webroot → introducir la carga por variables → verificar. Nunca al revés: mover primero sin rotar deja las credenciales válidas en el historial |
| **9. Pruebas de seguridad** | `curl` a cada ruta sensible → 403/404; `git log --all -- pass .txt` vacío; búsqueda de patrones de secreto en el árbol actual e histórico; las credenciales antiguas ya no autentican |
| **10. Pruebas funcionales** | REG-001, REG-013, REG-025, REG-027 (la aplicación debe seguir operando con la nueva configuración) |
| **11. Criterio de aceptación** | 0 secretos en el árbol y en el historial · 0 rutas sensibles servidas · la aplicación funciona con la configuración externa |
| **12. Reversión** | Conservar los valores rotados en el gestor de secretos del equipo; el código admite valores por defecto locales para desarrollo |

### 11.8 Bloque H — Migración de PHPMailer (CMP-003, CMP-004, SEC-025)

| Punto | Contenido |
|---|---|
| **1. Estado actual** | PHPMailer 5.2.16 incluido manualmente; `PHPMailerAutoload.php` declara `__autoload()` (fatal en PHP 8); `encodeFile()` usa `get_magic_quotes_runtime()` (eliminada en 8.0); `extras/htmlfilter.php` usa llaves para índices (eliminado en 8.0). |
| **2. Problema** | Todo el envío de correo es inviable en PHP 8. |
| **3. Comportamiento que debe conservarse** | Los 14 flujos de correo: confirmación de compra, confirmación de depósito, aviso al administrador, gracias por registro, comentario recibido/enviado, copias de respaldo. Asunto, remitente, destinatarios y cuerpo **idénticos**. |
| **4. Cambio recomendado** | Introducir Composer **solo** para esta dependencia (`phpmailer/phpmailer:^6.9`), con `vendor/` fuera del webroot o protegido; adaptar los 14 archivos: `use PHPMailer\PHPMailer\PHPMailer; use PHPMailer\PHPMailer\SMTP; use PHPMailer\PHPMailer\Exception;`, `new PHPMailer(true)` con `try/catch`, sustituir `$mail->Send()` por `$mail->send()`, y `addAddress` con validación. Eliminar `PHPMailer/` (129 archivos) del despliegue. |
| **5. Archivos implicados** | `composer.json` (nuevo), `lib/mail.php` (nuevo, fábrica de PHPMailer), `mail_compra_deposito_bancario.php`, `mail_confirmacion_compra.php`, `mail_confirmacion_compra_respaldo.php`, `mail_confirmacion_compra_resto_mundo.php`, `mail_confirmacion_pago.php`, `mail_confirmacion_pago_2.php`, `mail_gracias_registro.php`, `mail_gracias_registro_respaldo.php`, `mail_nuevo_pedido_admin.php`, `email_comentario_enviado.php`, `email_comentario_recibido.php`, `email_prueba.php`, `email_respaldo.php`, `prueba.php` |
| **6. Dependencias** | Acceso a Composer en el entorno de despliegue **o** vendorizado del árbol; requiere `mbstring` y `openssl` |
| **7. Efectos secundarios** | PHPMailer 6 lanza **excepciones** (no devuelve `false`): hay que capturarlas o un fallo de SMTP romperá el flujo de compra. La validación de `addAddress` puede rechazar direcciones que hoy se aceptan |
| **8. Estrategia** | Crear `lib/mail.php` con una función `enviar($plantilla, $datos, $destinatarios)` que encapsule PHPMailer 6; migrar los 14 archivos a esa función; probar con `email_prueba.php` (archivo de prueba existente) antes de tocar los flujos de compra |
| **9. Pruebas de seguridad** | Sin `__autoload`; sin `get_magic_quotes_runtime`; `vendor/` no accesible por HTTP; cabeceras `From`/`Reply-To` no controlables por el usuario |
| **10. Pruebas funcionales** | REG-013, REG-021, REG-023, REG-025, REG-034 |
| **11. Criterio de aceptación** | Los 14 flujos envían correo real desde staging con el mismo asunto y remitente; 0 referencias a `PHPMailerAutoload` |
| **12. Reversión** | Mantener `PHPMailer/` 5.2.16 fuera del despliegue pero disponible en el repositorio hasta validar la Fase F; revertir los 14 archivos |

## 12. Plan de implementación por tareas

### 12.0 Convenciones

| Campo | Significado |
|---|---|
| **Fase** | E0 contención · A preparación · B runtime · C compatibilidad · D seguridad · E pruebas · F despliegue · G modernización |
| **Prioridad** | P0 bloqueante/inmediata · P1 antes de la ventana · P2 en la ventana · P3 posterior |
| **Esfuerzo** | P pequeño (≤ 1 archivo o administrativo) · M mediano (2-10 archivos) · G grande (> 10 archivos o cambio transversal) |
| **Avance** | Condición objetiva para poder iniciar la tarea siguiente |

### 12.1 Fase E0 — Contención inmediata (paralela a todo lo demás)

#### T-001 — Rotación de secretos y privatización del repositorio
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** P (administrativo)
- **Objetivo:** Neutralizar el compromiso de infraestructura ya materializado en términos de exposición.
- **Hallazgos:** SEC-001, SEC-002, SEC-003, SEC-004, SEC-005
- **Archivos:** `pass .txt` (eliminar), `Connections/conexion.php`, `configuraciones_email.php`, `procesa.php`, `registrate_procesa.php`
- **Dependencias:** ninguna — **es la primera acción del plan**
- **Riesgos:** rotar sin actualizar la configuración tumba el sitio; coordinar en el mismo momento
- **Entregable:** credenciales nuevas en gestor de secretos; repositorio privado; historial purgado
- **Pruebas:** las credenciales antiguas no autentican; `GET` a la URL del repositorio devuelve 404
- **Aceptación:** 0 secretos válidos fuera del gestor; repositorio inaccesible sin autenticación
- **Avance:** T-026 puede comenzar
- **Reversión:** los valores anteriores se conservan **deshabilitados** en el gestor hasta confirmar el servicio

#### T-002 — Mitigaciones INI oficiales de php2shell
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Reducir la exposición a CVE-2026-109618 y CVE-2026-109619 mientras se completa la migración.
- **Hallazgos:** §7.3 (respuesta al CVE)
- **Archivos:** configuración del dominio en el panel del hosting; `.htaccess` si el proveedor admite `php_admin_value`
- **Dependencias:** acceso al panel (T-014)
- **Riesgos:** `memory_limit=-1` mal aplicado puede agotar la memoria del *worker*; `post_max_size` por debajo del tamaño de las imágenes rompería la subida (usar 32M)
- **Entregable:** directivas aplicadas y verificadas con `phpinfo()`
- **Pruebas:** `memory_limit` efectivo = −1 vía `php_admin_value`; `session.upload_progress.enabled` = 0; **reinicio de todos los workers** confirmado
- **Aceptación:** los tres valores aparecen activos en la salida de `phpinfo()` del servidor web (no del CLI)
- **Avance:** ninguna (puede convivir con toda la Fase C)
- **Reversión:** restaurar los valores previos documentados

#### T-003 — Respaldo verificado y prueba de restauración
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** P-M
- **Objetivo:** Garantizar que existe un punto de retorno antes de tocar código o retirar el dump.
- **Hallazgos:** OPS-005, DB-007
- **Archivos:** fuera del repositorio (respaldo de BD + `img/`); script nuevo en `bin/`
- **Dependencias:** ninguna
- **Riesgos:** un respaldo no probado no es un respaldo
- **Entregable:** respaldo cifrado fuera del *webroot* + acta de restauración en entorno aislado
- **Pruebas:** restaurar en entorno aislado y comparar conteo de filas por tabla y número de archivos de `img/`
- **Aceptación:** restauración completa y verificada, con diferencias explicadas
- **Avance:** T-004
- **Reversión:** no aplica

#### T-004 — Retirada y bloqueo de artefactos sensibles del webroot
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Dejar de servir dump, secretos, documentación interna, hojas de cálculo y archivos de depuración.
- **Hallazgos:** SEC-005, SEC-022, SEC-023, SEC-026, SEC-028
- **Archivos:** `script_BD/fonartecommerce.sql`, `pass .txt`, `implementation_plan*.md`, `README.md`, `CHANGELOG.md`, `pasos.txt`, `*.xlsx`, `*.docx`, `p.php`, `pruebas.php`, `sdss.php`, `blank*.php`, `version.php`, `prueba.php`, `email_prueba.php`, `valida_psw.php`, `htaccess`, `.DS_Store`, `.git/`, `.htaccess`
- **Dependencias:** **T-003** (respaldo) y **T-001** (rotación)
- **Riesgos:** retirar un archivo en uso; verificar referencias antes (`grep`)
- **Entregable:** árbol depurado + `.htaccess` con `Require all denied` para `Connections/`, `script_BD/`, `.git/` y extensiones sensibles
- **Pruebas:** `curl` a cada ruta → 403/404; la aplicación sigue funcionando
- **Aceptación:** ninguna ruta sensible responde 200
- **Avance:** T-005
- **Reversión:** los archivos se conservan en el repositorio privado; restaurar es copiar de vuelta (sin secretos)

#### T-005 — Endurecimiento de errores y registro
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Evitar el filtrado de errores internos y disponer de registro antes de cambiar nada.
- **Hallazgos:** SEC-024, SEC-029
- **Archivos:** configuración del hosting / `php.ini` del dominio; `Connections/conexion.php` (manejador mínimo)
- **Dependencias:** ninguna
- **Riesgos:** activar `E_ALL` con `display_errors=On` rompería AJAX y descargas → **debe hacerse en ese orden inverso**: primero `display_errors=Off`
- **Entregable:** `display_errors=Off`, `log_errors=On`, ruta de registro fuera del webroot, `error_reporting=E_ALL`
- **Pruebas:** provocar un error controlado: el usuario ve mensaje genérico y el detalle aparece en el registro
- **Aceptación:** 0 rutas del servidor en respuestas HTTP
- **Avance:** T-006
- **Reversión:** restaurar directivas previas

#### T-006 — Eliminación de errores fatales alcanzables (mitigación directa del CVE)
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Suprimir las rutas de error fatal que la recomendación oficial de CVE-2026-109619 señala como explotables, y desbloquear la ejecución en PHP ≥ 7.
- **Hallazgos:** CMP-001, CMP-002, CMP-005, CMP-006
- **Archivos:** `index.php:606`, `catalogo.php:355`, `otros.php:249,251`, `admin_ver_producto_otro.php:354,357,360`, `producto_detalle.php:355`, `admin_precio_envios.php:59,90`
- **Dependencias:** T-003
- **Riesgos:** bajo; cambios de una línea salvo `producto_detalle.php` (requiere comprobar el flujo del player)
- **Entregable:** parche + evidencia de lint y ejecución
- **Pruebas:** REG-001, REG-003, REG-005, REG-006, REG-031, REG-032 con `E_ALL` y 0 mensajes
- **Aceptación:** `grep -n "mysql_free_result("` sin resultados ejecutables; 0 fatales en las rutas críticas
- **Avance:** T-019 valida el barrido completo
- **Reversión:** revertir los 6 archivos

#### T-007 — Corrección urgente de inyección en los inicios de sesión
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Cerrar el bypass de autenticación sin esperar a la refactorización completa de la capa de datos.
- **Hallazgos:** SEC-006, SEC-007
- **Archivos:** `login.php:57`, `cuenta.php:67`
- **Dependencias:** ninguna (puede ejecutarse en el runtime actual)
- **Riesgos:** bajo; `mysqli_prepare` está disponible desde PHP 5
- **Entregable:** dos consultas con preparadas, con el mismo comportamiento de redirección
- **Pruebas:** REG-014, REG-027 con payloads `' OR '1'='1`, `--`, `UNION SELECT`
- **Aceptación:** ninguna carga altera el resultado de autenticación
- **Avance:** T-028 (hash de contraseñas) puede apoyarse en esta base
- **Reversión:** revertir los dos archivos

#### T-008 — Integridad del precio del carrito
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Impedir que el importe del pedido dependa de la URL.
- **Hallazgos:** SEC-017
- **Archivos:** `producto_detalle.php:194-226`, `producto_detalle_otro.php:172-179`, `carrito.php:54-60`, `ajax_contenido_selecciona_dir.php:248-297`
- **Dependencias:** ninguna
- **Riesgos:** **medio-alto**: es el flujo de compra; un error impide vender
- **Entregable:** alta en carrito con datos leídos del catálogo; validación de `cantidad`; total recalculado en servidor
- **Pruebas:** REG-011, REG-012, REG-018, REG-020 + prueba de precio manipulado
- **Aceptación:** ningún parámetro de entrada define un importe
- **Avance:** T-029
- **Reversión:** revertir los 4 archivos (los enlaces antiguos se siguen aceptando e ignorando el precio)

#### T-009 — Guarda de autorización en los endpoints AJAX
- **Fase:** E0 · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Cerrar las escrituras anónimas en el catálogo y la aprobación anónima de pedidos.
- **Hallazgos:** SEC-009, SEC-010, SEC-011, SEC-013
- **Archivos:** 11 `ajax_contenido_*.php` funcionales; `reporte_excel.php`; `estampa.php`; `direcciones_envio.php` (revisar la variante de cliente)
- **Dependencias:** T-005 (para devolver error sin traza)
- **Riesgos:** **alto operativo**: si la guarda es incorrecta, el panel deja de operar. Requiere prueba manual guiada
- **Entregable:** guarda común (versión mínima en E0; definitiva en T-032) + verificación de propiedad en el ticket
- **Pruebas:** REG-029 a REG-034 y prueba anónima de los 11 endpoints
- **Aceptación:** anónimo → 401/403 sin efecto en BD; el panel conserva todas sus operaciones
- **Avance:** T-032 añade CSRF y POST
- **Reversión:** revertir los endpoints (el sistema vuelve a ser vulnerable pero operativo: decisión explícita a registrar)

### 12.2 Fase A — Preparación

#### T-010 — Verificación del runtime real y del artefacto desplegado
- **Fase:** A · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Determinar qué PHP se está ejecutando realmente y comparar el árbol desplegado con `HEAD`.
- **Hallazgos:** §3.3 escenarios A/B/C, OPS-001
- **Archivos:** acceso de solo lectura al servidor (SFTP); `phpinfo()` temporal fuera del webroot o vía panel
- **Dependencias:** ninguna
- **Riesgos:** nulo (solo lectura)
- **Entregable:** informe con versión PHP, SAPI, extensiones y `diff` del árbol
- **Pruebas:** `phpinfo()` del SAPI web (no CLI); `git rev-parse` del código desplegado si existe `.git`
- **Aceptación:** versión y SAPI documentados; diferencias repositorio↔producción listadas
- **Avance:** T-014 (selección de versión) y T-015
- **Reversión:** no aplica

#### T-011 — Baseline funcional documentado
- **Fase:** A · **Prioridad:** P0 · **Esfuerzo:** G
- **Objetivo:** Crear la línea base contra la que se medirá la regresión, dado que no existen pruebas.
- **Hallazgos:** MNT-003
- **Archivos:** `auditoria_tecnica/plan_php8/REGRESSION_TEST_PLAN_FONARTE.md` (evidencia), capturas y respuestas guardadas
- **Dependencias:** T-003 (respaldo), entorno accesible
- **Riesgos:** ejecutar el baseline **después** de contener (E0) para no documentar comportamiento vulnerable como esperado
- **Entregable:** 46 pruebas (REG-001..REG-046) ejecutadas y registradas sobre el estado post-E0
- **Pruebas:** la propia matriz
- **Aceptación:** cada funcionalidad tiene resultado esperado registrado y captura/HTML de referencia
- **Avance:** T-034, T-035 (sin baseline no hay regresión válida)
- **Reversión:** no aplica

#### T-012 — Entorno de staging con copia anonimizada
- **Fase:** A · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Disponer de un entorno donde ejecutar pruebas destructivas sin riesgo.
- **Hallazgos:** §19 (riesgo residual), P-03 del dictamen
- **Archivos:** infraestructura (subdominio con `basic auth` o IP restringida); copia de BD anonimizada
- **Dependencias:** T-010 (versión), T-016
- **Riesgos:** **alto si se expone**: un staging con datos es un objetivo más
- **Entregable:** staging con PHP parcheado, `basic auth`, `noindex` y datos anonimizados
- **Pruebas:** acceso restringido verificado; la aplicación arranca
- **Aceptación:** staging accesible solo desde el equipo; 0 datos personales reales
- **Avance:** T-017, T-034 a T-037
- **Reversión:** destruir el entorno

#### T-013 — Herramientas de análisis y lint continuo
- **Fase:** A · **Prioridad:** P1 · **Esfuerzo:** P
- **Objetivo:** Poder detectar incompatibilidades y errores de sintaxis antes de la ventana de cambio.
- **Hallazgos:** MNT-003, CMP-001..007
- **Archivos:** entorno de desarrollo (no el servidor); `.git/hooks` o *pipeline* mínimo
- **Dependencias:** autorización para instalar herramientas de desarrollo
- **Riesgos:** nulo en producción
- **Entregable:** `php -l` sobre 358 archivos + PHPCompatibility `testVersion 8.5` + PHPStan nivel 0 sobre `lib/`
- **Pruebas:** el conjunto debe detectar los 7 bloqueantes ya conocidos
- **Aceptación:** los 7 bloqueantes aparecen en el informe de la herramienta (validación de la herramienta)
- **Avance:** T-019 a T-025 se ejecutan con esta red
- **Reversión:** no aplica

#### T-014 — Decisión de versión y verificación en el proveedor
- **Fase:** A · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Confirmar que la rama elegida está disponible parcheada y decidir entre 8.5.12 y 8.4.27.
- **Hallazgos:** §6.3
- **Archivos:** panel del hosting
- **Dependencias:** T-010, T-002
- **Riesgos:** si el proveedor no ofrece ninguna rama parcheada, se activa la decisión **D-02**
- **Entregable:** decisión documentada con la versión exacta y su fecha de soporte
- **Pruebas:** `phpinfo()` en staging con la versión candidata
- **Aceptación:** versión ≥ 8.5.12 o ≥ 8.4.27 confirmada y soportada
- **Avance:** T-015
- **Reversión:** volver a la versión anterior en el panel (solo durante staging)

### 12.3 Fase B — Actualización del runtime en staging

#### T-015 — Cambio de versión en staging y verificación del SAPI
- **Fase:** B · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Ejecutar la aplicación en la versión objetivo y observar todos los fallos.
- **Hallazgos:** CMP-001 a CMP-007
- **Archivos:** configuración del hosting / staging
- **Dependencias:** T-012, T-014
- **Riesgos:** el sitio no arranca (esperado); no hacerlo en producción
- **Entregable:** listado completo de errores observados, contrastado con la matriz
- **Pruebas:** RECORRIDO de las 34 funcionalidades en staging
- **Aceptación:** todos los fatales observados están catalogados en la matriz (sin sorpresas)
- **Avance:** T-019
- **Reversión:** volver a la versión anterior en staging

#### T-016 — Verificación de extensiones y directivas
- **Fase:** B · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Confirmar que están disponibles los requisitos de §6.4 y que las mitigaciones siguen activas.
- **Hallazgos:** §6.4, §7.3
- **Archivos:** `php.ini`/panel
- **Dependencias:** T-015
- **Riesgos:** la ausencia de `mbstring` impide migrar PHPMailer; la ausencia de `allow_url_fopen`/`curl` rompe el captcha
- **Entregable:** tabla de verificación de extensiones y directivas
- **Pruebas:** `php -m` (CLI) **y** `phpinfo()` (SAPI web): ambos deben coincidir
- **Aceptación:** todos los requisitos marcados como disponibles, o plan alternativo por cada ausencia
- **Avance:** T-020
- **Reversión:** no aplica

#### T-017 — Pruebas de humo iniciales
- **Fase:** B · **Prioridad:** P1 · **Esfuerzo:** M
- **Objetivo:** Medir el estado real tras el cambio de runtime antes de tocar código.
- **Hallazgos:** —
- **Archivos:** staging
- **Dependencias:** T-015
- **Riesgos:** nulo
- **Entregable:** informe de humo con estado HTTP y errores por ruta
- **Pruebas:** 12 rutas críticas (inicio, catálogo, ficha, género, carrito, cuenta, checkout, contacto, login admin, panel, ticket, reporte)
- **Aceptación:** estado documentado de las 12 rutas
- **Avance:** T-019
- **Reversión:** no aplica

#### T-018 — Confirmación del runtime que atiende peticiones web
- **Fase:** B · **Prioridad:** P0 · **Esfuerzo:** P
- **Objetivo:** Evitar el error clásico de actualizar solo el CLI.
- **Hallazgos:** —
- **Archivos:** `phpinfo()` temporal (retirar después)
- **Dependencias:** T-015
- **Riesgos:** dejar el `phpinfo()` accesible expone información
- **Entregable:** captura de `phpinfo()` del SAPI web con versión y directivas, y retirada del archivo
- **Pruebas:** `curl -I` + contenido; verificación de que el archivo fue eliminado
- **Aceptación:** versión del SAPI web = versión objetivo; archivo de prueba eliminado
- **Avance:** Fase F
- **Reversión:** no aplica

### 12.4 Fase C — Compatibilidad

#### T-019 — Barrido completo de la API `mysql_*` y de las etiquetas cortas
- **Fase:** C · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Asegurar que no queda ningún punto de la API eliminada en todo el árbol (incluidos respaldos y archivos huérfanos).
- **Hallazgos:** CMP-001, CMP-002, CMP-006
- **Archivos:** los 6 de T-006 + `js_desplega_art.php:257`, `admin_precios.php:59,90`, `admin_productos_otros.php:59,96`, `analytic.php:75`, `bienvenida.php:75`, `menu_admin.php:8`; todos los `*_RESPALDO*`
- **Dependencias:** T-013, T-015
- **Riesgos:** bajo
- **Entregable:** árbol sin `mysql_*` alcanzable; 0 etiquetas cortas
- **Pruebas:** `php -l` + búsqueda por patrón + REG-001 a REG-034
- **Aceptación:** `grep -rn "mysql_[a-z_]*(" --include=*.php` sin resultados ejecutables
- **Avance:** T-021
- **Reversión:** revertir por archivo

#### T-020 — Migración de PHPMailer a 6.x
- **Fase:** C · **Prioridad:** P0 · **Esfuerzo:** G
- **Objetivo:** Restaurar el envío de correo, hoy imposible en PHP 8.
- **Hallazgos:** CMP-003, CMP-004
- **Archivos:** §11.8 (14 archivos + `composer.json` + `lib/mail.php`)
- **Dependencias:** T-016 (`mbstring`, `openssl`), T-026 (credenciales)
- **Riesgos:** **alto**: PHPMailer 6 lanza excepciones y valida `addAddress`; un fallo de SMTP rompería el flujo de compra
- **Entregable:** `lib/mail.php` + 14 archivos adaptados + `PHPMailer/` retirado del despliegue
- **Pruebas:** REG-013, REG-021, REG-023, REG-025, REG-034 con correo real en staging
- **Aceptación:** los 14 flujos envían con el mismo asunto y remitente; 0 referencias a `PHPMailerAutoload`
- **Avance:** T-034
- **Reversión:** restaurar los 14 archivos y el `PHPMailer/` 5.2.16 (solo si el runtime sigue siendo < 8)

#### T-021 — Eliminación del código muerto de compatibilidad
- **Fase:** C · **Prioridad:** P1 · **Esfuerzo:** M
- **Objetivo:** Quitar el bloque `PHP_VERSION < 6` / `get_magic_quotes_gpc` y las definiciones duplicadas.
- **Hallazgos:** CMP-007
- **Archivos:** 61 archivos (65 usos); especialmente los 5 archivos con definición duplicada de `GetSQLValueString`
- **Dependencias:** T-020 (para no reabrir PHPMailer)
- **Riesgos:** bajo; el bloque nunca se ejecuta
- **Entregable:** 0 usos de `get_magic_quotes_gpc` y 0 comparaciones `PHP_VERSION < 6`
- **Pruebas:** `php -l` + REG-001..REG-034
- **Aceptación:** patrón ausente en el árbol
- **Avance:** T-029 (elimina la función completa)
- **Reversión:** revertir por archivo

#### T-022 — Normalización de codificación y eliminación de `utf8_*`
- **Fase:** C · **Prioridad:** P1 · **Esfuerzo:** G
- **Objetivo:** Sustituir 516 conversiones deprecadas por una codificación consistente de extremo a extremo.
- **Hallazgos:** CMP-008, CMP-012, DB-004
- **Archivos:** 48 archivos de la raíz; `Connections/conexion.php` (`set_charset`); migración SQL de la BD
- **Dependencias:** T-021; **migración de datos** (no debe coincidir con la ventana de runtime)
- **Riesgos:** **alto**: si la BD no se migra primero, eliminar las conversiones produce caracteres corruptos en todo el sitio
- **Entregable:** base en `utf8mb4` + `set_charset('utf8mb4')` + 0 llamadas a `utf8_encode/decode`
- **Pruebas:** REG-001, REG-005, REG-013, REG-030 con `ñ`, `á`, `ü`, `&`, emoji y comillas
- **Aceptación:** 0 llamadas; comparación byte a byte de los textos de catálogo antes/después
- **Avance:** T-024
- **Reversión:** la migración de charset se revierte desde el respaldo; las conversiones en PHP se restauran desde Git

#### T-023 — Manejo de errores y modo de `mysqli` en PHP 8.1
- **Fase:** C · **Prioridad:** P0 · **Esfuerzo:** G
- **Objetivo:** Que el cambio de «silencioso» a «excepciones» no convierta cada error en una pantalla en blanco.
- **Hallazgos:** CMP-009, CMP-011, SEC-024, SEC-029
- **Archivos:** `Connections/conexion.php`; los 267 `or die(mysqli_error())`; `index.php:312,364,419,467`; `catalogo.php:95`; `ajax_contenido_ticket.php:134`; `producto_detalle.php:376,383`
- **Dependencias:** T-005 (`display_errors=Off` primero)
- **Riesgos:** **alto**: tocar 267 puntos; mitigado por sustitución mecánica y revisión por lotes
- **Entregable:** `mysqli_report` explícito + manejador global de excepciones + 0 `die(mysqli_error)`
- **Pruebas:** provocar fallo de consulta en staging → página de error controlada + entrada en registro; REG-001..REG-034
- **Aceptación:** ningún error de BD llega al usuario; todas las rutas siguen operando
- **Avance:** T-029
- **Reversión:** revertir por lotes; `mysqli_report(MYSQLI_REPORT_OFF)` restaura el comportamiento previo (documentado como medida de emergencia, no como estado final)

#### T-024 — Ajuste de `htmlspecialchars` y `substr`
- **Fase:** C · **Prioridad:** P2 · **Esfuerzo:** P
- **Objetivo:** Absorber los cambios de *flags* por defecto (8.1) y de valor de retorno de `substr` (8.0).
- **Hallazgos:** CMP-010, CMP-013
- **Archivos:** 24 usos de `htmlspecialchars`/`htmlentities`; usos de `substr` en `index.php:344,394,448,497`
- **Dependencias:** T-022
- **Riesgos:** doble escape o cambio visual
- **Entregable:** *flags* explícitos y comparaciones de `substr` corregidas
- **Pruebas:** REG-001, REG-005, REG-009
- **Aceptación:** comparación visual sin diferencias y 0 `E_DEPRECATED`
- **Avance:** T-030
- **Reversión:** revertir por archivo

#### T-025 — Verificación integral de compatibilidad
- **Fase:** C · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Demostrar que la aplicación se ejecuta en la versión objetivo sin errores nuevos.
- **Hallazgos:** todos los CMP
- **Archivos:** árbol completo
- **Dependencias:** T-019 a T-024
- **Riesgos:** nulo
- **Entregable:** informe con 0 fatales, 0 *parse errors*, listado de `E_DEPRECATED`/`E_WARNING` residuales clasificado
- **Pruebas:** lint de 358 archivos + PHPCompatibility 8.5 + recorrido de las 34 funcionalidades con `E_ALL` y `display_errors=Off`
- **Aceptación:** 0 fatales, 0 parse errors, 0 deprecaciones en rutas críticas
- **Avance:** Fase D y E
- **Reversión:** no aplica

### 12.5 Fase D — Seguridad

#### T-026 — Secretos fuera del código y configuración externa
- **Fase:** D · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Que ningún secreto viva en el repositorio ni en el webroot.
- **Hallazgos:** SEC-002, SEC-003, SEC-004, SEC-022, SEC-023
- **Archivos:** §11.7
- **Dependencias:** T-001, T-004
- **Riesgos:** un fallo de carga impide el arranque → *fail fast* controlado y verificación en staging
- **Entregable:** `lib/config.php` + archivo de configuración fuera del webroot + `.htaccess` con bloqueos
- **Pruebas:** REG-001, REG-013, REG-025, REG-027; `curl` a rutas sensibles
- **Aceptación:** 0 secretos en el árbol; la aplicación opera con la configuración externa
- **Avance:** T-020, T-038
- **Reversión:** conservar el mecanismo anterior con los valores rotados en el gestor

#### T-027 — Endurecimiento de sesiones y cookies
- **Fase:** D · **Prioridad:** P1 · **Esfuerzo:** M
- **Objetivo:** Eliminar fijación y robo de sesión sin romper los flujos.
- **Hallazgos:** SEC-021, SEC-027
- **Archivos:** §11.5
- **Dependencias:** T-005 (HTTPS ya forzado)
- **Riesgos:** el flag `secure` rompe la sesión si alguien accede por HTTP (el 301 lo cubre); `session_regenerate_id` puede requerir reordenar el login que hoy responde con `<script>`
- **Entregable:** `lib/session.php` + 43 archivos usando un arranque único
- **Pruebas:** REG-013, REG-014, REG-015, REG-024, REG-027, REG-028
- **Aceptación:** cookie con `HttpOnly`/`Secure`/`SameSite`; identificador nuevo tras el login; `session_destroy` al salir
- **Avance:** T-028
- **Reversión:** desactivar flags por constante

#### T-028 — Migración de contraseñas a hash
- **Fase:** D · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Que ninguna contraseña sea legible en la base.
- **Hallazgos:** SEC-008
- **Archivos:** `login.php`, `cuenta.php`, `registrate_procesa.php:64-71`; alta de usuarios en base
- **Dependencias:** T-007 (preparadas en login), T-027
- **Riesgos:** **alto**: `password_hash` es irreversible; se requiere decisión D-04 sobre el forzado de cambio
- **Entregable:** rehash progresivo en el login + forzado de cambio para cuentas administrativas
- **Pruebas:** inicio de sesión con contraseña antigua (rehash) y nueva; REG-014, REG-027
- **Aceptación:** 0 contraseñas recuperables en claro; los usuarios acceden
- **Avance:** T-034
- **Reversión:** volver al respaldo de la tabla `usuarios`/`usuarios_ecommerce` (solo dentro de la ventana)

#### T-029 — Sentencias preparadas en toda la aplicación
- **Fase:** D · **Prioridad:** P0 · **Esfuerzo:** G
- **Objetivo:** Eliminar la clase de vulnerabilidad completa, no instancia por instancia.
- **Hallazgos:** SEC-012, SEC-019
- **Archivos:** §11.1
- **Dependencias:** T-023 (manejo de excepciones), T-021
- **Riesgos:** **alto** por volumen (≈45 puntos + 150 `SELECT *`); exige trabajo por lotes
- **Entregable:** `lib/db.php` + 0 concatenaciones de entrada + 0 `GetSQLValueString`
- **Pruebas:** batería de inyección completa (§22, P-03) + REG-003, 004, 005, 008, 009, 014, 019, 027, 030, 033, 034
- **Aceptación:** 0 definiciones de `GetSQLValueString`; batería en verde
- **Avance:** T-030
- **Reversión:** por lotes de archivos

#### T-030 — Escape contextual de salida y DOM seguro
- **Fase:** D · **Prioridad:** P1 · **Esfuerzo:** G
- **Objetivo:** Eliminar XSS reflejado y almacenado.
- **Hallazgos:** SEC-014, SEC-015, SEC-016
- **Archivos:** §11.4 (incluye `js/ticket_handler.js`)
- **Dependencias:** T-024
- **Riesgos:** doble escape y rotura del HTML de `descripcion`/`promo`
- **Entregable:** `lib/view.php` + 204 emisiones corregidas + DOM sin `innerHTML`
- **Pruebas:** REG-001, 005, 009, 013, 030, 034 + batería XSS
- **Aceptación:** 0 ejecuciones de payload; comparación visual sin diferencias
- **Avance:** T-034
- **Reversión:** por archivo

#### T-031 — Endurecimiento de la subida de archivos
- **Fase:** D · **Prioridad:** P1 · **Esfuerzo:** M
- **Objetivo:** Permitir subir portadas sin permitir escribir lo que el atacante quiera.
- **Hallazgos:** SEC-020
- **Archivos:** §11.6
- **Dependencias:** T-009 (guarda), T-026
- **Riesgos:** si se activa re-codificación sin GD, hay que usar solo validación estricta
- **Entregable:** `lib/upload.php` + 4 manejadores
- **Pruebas:** REG-030, REG-031 + batería de subida maliciosa
- **Aceptación:** ninguna subida sin sesión y CSRF; nombre generado; MIME verificado
- **Avance:** T-034
- **Reversión:** revertir los 4 manejadores

#### T-032 — CSRF y paso de escrituras a POST
- **Fase:** D · **Prioridad:** P1 · **Esfuerzo:** M
- **Objetivo:** Impedir acciones forzadas desde terceros.
- **Hallazgos:** SEC-018
- **Archivos:** formularios de las 19 páginas administrativas, del carrito y del checkout; `d_semana.php`, `lanzamientos.php`, `novedades.php`, `en_detalle.php`; 11 endpoints
- **Dependencias:** T-009, T-030
- **Riesgos:** medio; un token mal emitido bloquea el panel
- **Entregable:** token por sesión + formularios con campo oculto + `GET` destructivos convertidos en `POST`
- **Pruebas:** REG-011, 016, 029, 030, 031, 032, 033 + prueba CSRF
- **Aceptación:** 0 escrituras sin token; 0 escrituras por `GET`
- **Avance:** T-034
- **Reversión:** constante de configuración que desactiva la exigencia del token

#### T-033 — Cabeceras de seguridad y caché en `.htaccess`
- **Fase:** D · **Prioridad:** P2 · **Esfuerzo:** P
- **Objetivo:** Defensa en profundidad y reducción de superficie de clic-secuestro.
- **Hallazgos:** OPS-002, PERF-007
- **Archivos:** `.htaccess`
- **Dependencias:** T-004 (bloqueos), T-030 (para que una CSP no rompa nada)
- **Riesgos:** una CSP mal ajustada rompe el sitio → desplegar en `Report-Only` primero
- **Entregable:** `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS (tras verificar HTTPS), CSP en `Report-Only`, compresión y caché
- **Pruebas:** `curl -I` en 5 rutas; consola sin violaciones de CSP
- **Aceptación:** cabeceras presentes; 0 violaciones en el recorrido completo
- **Avance:** T-039
- **Reversión:** restaurar el `.htaccess` anterior (conservar copia)

### 12.6 Fase E — Pruebas

#### T-034 — Pruebas de seguridad
- **Fase:** E · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Demostrar que las vulnerabilidades críticas están cerradas.
- **Hallazgos:** SEC-006 a SEC-020
- **Archivos:** staging
- **Dependencias:** T-025, T-026 a T-032
- **Riesgos:** **nunca** ejecutar contra producción
- **Entregable:** informe con resultado por hallazgo y evidencia de la prueba
- **Pruebas:** inyección (45 parámetros), XSS (204 sinks priorizados), CSRF, autorización anónima (11 endpoints), IDOR, subida maliciosa, sesión
- **Aceptación:** 0 hallazgos críticos o altos reproducibles
- **Avance:** T-039
- **Reversión:** no aplica

#### T-035 — Regresión funcional completa
- **Fase:** E · **Prioridad:** P0 · **Esfuerzo:** G
- **Objetivo:** Demostrar paridad funcional con el baseline.
- **Hallazgos:** —
- **Archivos:** staging
- **Dependencias:** T-011 (baseline), T-025
- **Riesgos:** medio (tiempo)
- **Entregable:** 46 pruebas ejecutadas con comparación contra el baseline
- **Pruebas:** REG-001..REG-046
- **Aceptación:** 100 % de las pruebas críticas en verde; diferencias documentadas y aprobadas
- **Avance:** T-039
- **Reversión:** no aplica

#### T-036 — Pruebas de rendimiento
- **Fase:** E · **Prioridad:** P2 · **Esfuerzo:** M
- **Objetivo:** Detectar regresiones de rendimiento introducidas por la migración.
- **Hallazgos:** PERF-001 a PERF-008
- **Archivos:** staging
- **Dependencias:** T-035
- **Riesgos:** medir con datos anonimizados no representativos
- **Entregable:** comparación antes/después de TTFB, peso transferido y nº de peticiones en 3 rutas
- **Pruebas:** inicio, catálogo, ficha
- **Aceptación:** sin regresión significativa atribuible a la migración (las mejoras son Fase G)
- **Avance:** T-039
- **Reversión:** no aplica

#### T-037 — Pruebas de navegador y dispositivo
- **Fase:** E · **Prioridad:** P1 · **Esfuerzo:** M
- **Objetivo:** Verificar que los cambios de JS y de escape no rompen la interfaz.
- **Hallazgos:** JS-001..JS-006, SEC-014/015
- **Archivos:** staging
- **Dependencias:** T-030, T-032
- **Riesgos:** bajo
- **Entregable:** matriz de navegadores (Chrome, Firefox, Safari, Edge) y móvil (iOS/Android) con los flujos de compra y panel
- **Pruebas:** modales AJAX, buscador incremental, carrito, checkout, ticket
- **Aceptación:** flujos completos sin errores de consola
- **Avance:** T-039
- **Reversión:** no aplica

### 12.7 Fase F — Despliegue

#### T-038 — Preparación de la ventana de cambio
- **Fase:** F · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Ejecutar el despliegue con un procedimiento, no con improvisación.
- **Hallazgos:** OPS-001, OPS-005
- **Archivos:** `auditoria_tecnica/plan_php8/` (procedimiento), panel del hosting
- **Dependencias:** T-034, T-035
- **Riesgos:** alto si se ejecuta sin respaldo del momento
- **Entregable:** lista de comprobación (§17), respaldo fresco verificado, responsable de aprobación designado, ventana acordada
- **Pruebas:** ensayo completo del procedimiento en staging
- **Aceptación:** checklist completo; aprobación registrada
- **Avance:** T-039
- **Reversión:** no aplica

#### T-039 — Cambio de runtime y despliegue en producción
- **Fase:** F · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Poner en producción el runtime parcheado con el código compatible.
- **Hallazgos:** §7, CMP-001..007
- **Archivos:** árbol desplegado + panel
- **Dependencias:** T-038
- **Riesgos:** **máximo**: es la ventana de cambio
- **Entregable:** sitio en 8.5.12 (o 8.4.27), verificaciones registradas
- **Pruebas:** humo en producción (§17.4) + verificación de que el SAPI web usa la versión nueva
- **Aceptación:** todos los criterios de §19 en verde
- **Avance:** T-040
- **Reversión:** §18

#### T-040 — Verificación post-despliegue y monitorización
- **Fase:** F · **Prioridad:** P0 · **Esfuerzo:** M
- **Objetivo:** Detectar fallos que solo aparecen con tráfico y datos reales.
- **Hallazgos:** OPS-004
- **Archivos:** registros del servidor
- **Dependencias:** T-039
- **Riesgos:** nulo
- **Entregable:** informe de 72 h con errores, latencia y resultado de las 12 rutas de humo
- **Pruebas:** humo periódico + revisión de registro cada 30 min las primeras 4 h
- **Aceptación:** 0 errores críticos nuevos; los flujos de compra se completan
- **Avance:** T-041
- **Reversión:** §18 si aparecen fallos críticos

#### T-041 — Cierre documental
- **Fase:** F · **Prioridad:** P2 · **Esfuerzo:** P
- **Objetivo:** Dejar constancia de lo desplegado y del estado real.
- **Hallazgos:** ARC-004, MNT-006
- **Archivos:** `README.md` (reescrito), `CHANGELOG.md`, `ROADMAP.md`
- **Dependencias:** T-040
- **Riesgos:** nulo
- **Entregable:** README con el estado real (no el objetivo), changelog con lo desplegado, runbook de operación
- **Pruebas:** revisión: cada elemento del README existe en el árbol
- **Aceptación:** documentación coherente con el sistema
- **Avance:** Fase G
- **Reversión:** no aplica

### 12.8 Fase G — Modernización posterior

#### T-042 — Actualización de jQuery y limpieza de JS
- **Fase:** G · **Prioridad:** P3 · **Esfuerzo:** M
- **Objetivo:** Eliminar una versión con XSS conocido y las copias múltiples.
- **Hallazgos:** JS-001, SEC-025
- **Archivos:** `js/jquery.js`, `jquery.js` (raíz), `login.php:139,233`, `js/*.js`, `funciones.js`, `js/index.php`
- **Dependencias:** T-041
- **Riesgos:** medio (`.load()`, `.size()`, `.andSelf()` en plantillas)
- **Entregable:** una sola versión 3.7.x local; `defer`; archivos inválidos eliminados
- **Pruebas:** REG-010, REG-016, REG-017, REG-029, REG-034
- **Aceptación:** una etiqueta `script` de jQuery por página; modales y buscador operativos
- **Avance:** —
- **Reversión:** conservar la copia 1.11.1 hasta validar

#### T-043 — Optimización de imágenes
- **Fase:** G · **Prioridad:** P2 · **Esfuerzo:** G
- **Objetivo:** Servir miniaturas del tamaño real.
- **Hallazgos:** PERF-001, PERF-002
- **Archivos:** `sube_foto_*.php`, `lib/img.php`, emisiones de `index.php`, `catalogo.php`, `producto_detalle.php`
- **Dependencias:** T-031
- **Riesgos:** medio (procesamiento por lotes de 1 517 archivos)
- **Entregable:** variantes 165/330/800 en WebP + `srcset` + `loading="lazy"`
- **Pruebas:** REG-001, REG-003, REG-005; medición de peso transferido
- **Aceptación:** reducción medida del peso del inicio y del catálogo
- **Avance:** —
- **Reversión:** conservar los originales (no se sobrescriben)

#### T-044 — Índices, tipos y consultas
- **Fase:** G · **Prioridad:** P2 · **Esfuerzo:** G
- **Objetivo:** Corregir la causa estructural de la lentitud.
- **Hallazgos:** DB-001, DB-002, DB-003, DB-005, PERF-003, PERF-004, PERF-005
- **Archivos:** migraciones SQL nuevas + `index.php`, `catalogo.php`
- **Dependencias:** T-041, T-003
- **Riesgos:** **alto** (migración de datos y tipos en producción)
- **Entregable:** índices + tipos normalizados + consultas con `LIMIT` y `COUNT(*)`
- **Pruebas:** `EXPLAIN` de 12 consultas + REG-001, REG-003, REG-020
- **Aceptación:** sin `filesort` masivo; totales de pedido exactos con decimales
- **Avance:** —
- **Reversión:** script de reversión de la migración + respaldo

#### T-045 — Modularización y automatización
- **Fase:** G · **Prioridad:** P3 · **Esfuerzo:** G
- **Objetivo:** Reducir la deuda que hizo posible esta crisis.
- **Hallazgos:** ARC-001, ARC-002, MNT-001, MNT-003, MNT-005
- **Archivos:** carpetas por dominio; `lib/`; CI
- **Dependencias:** T-041
- **Riesgos:** medio
- **Entregable:** endpoints en `api/`, administración en `admin/`, pruebas automatizadas de las rutas críticas en CI, observabilidad
- **Pruebas:** suite automatizada en cada *push*
- **Aceptación:** un *PR* con un error de sintaxis o una ruta rota queda bloqueado
- **Avance:** —
- **Reversión:** por módulo

---

## 13. Archivos y módulos afectados

### 13.1 Concentración del cambio por archivo

| Archivo | Tareas | Motivo | Riesgo |
|---|---|---|---|
| `Connections/conexion.php` | T-005, T-022, T-023, T-026 | Conexión, charset, errores, configuración | **Alto** (afecta a 68 archivos) |
| `configuraciones_email.php` | T-001, T-026 | Secretos SMTP | Alto (correo) |
| `procesa.php` | T-001, T-026 | Secreto reCAPTCHA | Bajo |
| `registrate_procesa.php` | T-001, T-026, T-028 | Secreto reCAPTCHA, alta de usuarios | Medio |
| `login.php` | T-007, T-027, T-028 | Autenticación | **Alto** |
| `cuenta.php` | T-007, T-027, T-028 | Autenticación de clientes | **Alto** |
| `salir.php`, `salir_ecommerce.php` | T-027 | Cierre de sesión | Bajo |
| `index.php` | T-006, T-023, T-024, T-030 | Fatal, warnings, escape | Alto |
| `catalogo.php` | T-006, T-023, T-029 | Fatal, warnings, inyección | Alto |
| `otros.php` | T-006 | Fatal | Medio |
| `producto_detalle.php` | T-006, T-008, T-030 | TypeError, precio, escape | **Alto** |
| `producto_detalle_otro.php` | T-008, T-030 | Precio, escape | Alto |

| `carrito.php` | T-008, T-032 | Cantidades, CSRF | Alto |
| `ajax_contenido_selecciona_dir.php` | T-008, T-009, T-029 | Totales, autorización, inyección | **Alto** |
| `ajax_contenido_ticket.php` | T-009, T-030 | Aprobación anónima, XSS | **Alto** |
| `ajax_contenido_borra_prod.php` (+3 variantes) | T-009, T-014, T-029 | Escritura anónima, inyección | Alto |
| `ajax_contenido_categoria/genero/precio/precio_envio/edita_cupon.php` | T-009, T-029 | Escritura anónima, inyección | Alto |
| `admin_*.php` (16 archivos) | T-009, T-027, T-030, T-032 | Guardas, sesión, escape, CSRF | Alto |
| `admin_ver_producto_otro.php` | T-006 | Parse error por etiquetas cortas | Bajo |
| `admin_precio_envios.php` | T-006, T-021 | Función eliminada, definición duplicada | Bajo |
| `d_semana.php`, `lanzamientos.php`, `novedades.php`, `en_detalle.php` | T-032 | Borrado por GET | Medio |
| `reporte_excel.php` | T-009 | Exportación anónima | Medio |
| `estampa.php` | T-009 | IDOR | Bajo |
| `sube_foto_*.php` (4) | T-031 | Subida insegura | Medio |
| `mail_*.php` (9) + `email_*.php` (4) + `prueba.php` | T-020 | PHPMailer 6 | **Alto** |
| `PHPMailer/` (129 archivos) | T-020 | Retirada del despliegue | Medio |
| 48 archivos con `utf8_*` | T-022 | Codificación | **Alto** (transversal) |
| 60 archivos con `GetSQLValueString` | T-029 | Capa de datos | **Alto** (transversal) |
| `.htaccess` | T-004, T-033 | Bloqueos, cabeceras, caché | Medio |
| `estilos.php`, `menu.php` | T-030, T-033 | CSS/escape | Bajo |
| `js/ticket_handler.js` | T-030 | `innerHTML`, `document.write` | Bajo |
| `menu_RESPALDO_BUSCADOR.php`, `ajax_contenido_selecciona_dir_RESPALDO.php`, `pago_paypal_RESPALDO.php`, `mail_*_respaldo.php` (2) | T-004 | Duplicados vulnerables | **Alto si se olvidan** |
| `composer.json`, `lib/mail.php`, `lib/db.php`, `lib/auth.php`, `lib/view.php`, `lib/session.php`, `lib/config.php`, `lib/upload.php`, `lib/img.php` | T-020, T-026, T-027, T-029, T-030, T-031 | Archivos nuevos de la capa compartida | Bajo (aditivos) |

### 13.2 Módulos funcionales y su cobertura de pruebas

| Módulo | Funcionalidades | Pruebas de regresión | Cobertura |
|---|---|---|---|
| Público (inicio, catálogo, fichas, géneros, búsqueda) | FUN-001 a FUN-010 | REG-001 a REG-010 | **Completa** |
| Carrito y checkout | FUN-011, FUN-012, FUN-016 a FUN-023 | REG-011, 012, 016 a 023 | **Completa** |
| Cuenta de cliente | FUN-013 a FUN-015, FUN-024 | REG-013, 014, 015, 024 | **Completa** |
| Contacto | FUN-025, FUN-026 | REG-025, 026 | Completa |
| Administración | FUN-027 a FUN-034 | REG-027 a REG-034 | **Completa** |
| Correo transaccional | Transversal a FUN-013, 021, 023, 025, 034 | Incluido en REG-013, 021, 023, 025, 034 | Completa |
| Subida de imágenes | FUN-030, FUN-031 | Incluido en REG-030, REG-031 | Completa |

## 14. Matriz de pruebas de regresión

Detalle completo (precondiciones, datos de prueba, evidencia a capturar) en
**`REGRESSION_TEST_PLAN_FONARTE.md`**. Cada prueba se ejecutó como **baseline** en T-011 y se
repite idéntica en T-035.

| ID | Funcionalidad | Escenario | Resultado esperado | Tipo | Prioridad | Automatizable |
|---|---|---|---|---|---|---|
| REG-001 | FUN-001 Inicio | Cargar `/` con las 4 secciones con contenido | Se muestran las 4 secciones con portadas y enlaces correctos; 0 warnings | Funcional | **Crítica** | Sí (HTTP + assert) |
| REG-002 | FUN-002 Menú | Navegar todas las entradas del menú público | Cada entrada responde 200 y el contador de carrito refleja el estado | Funcional | Alta | Sí |
| REG-003 | FUN-003 Catálogo por categoría | `/catalogo?categoria=1`, pagina 1, 2 y última | 30 resultados por página, paginación correcta, sin duplicados | Funcional | **Crítica** | Sí |
| REG-004 | FUN-004 Catálogo por letra | `/catalogo?letra=A` | Solo artistas que empiezan por A, paginado | Funcional | Alta | Sí |
| REG-005 | FUN-005 Ficha de álbum | Abrir una ficha con Spotify | Player renderizado, datos correctos, relacionados visibles | Funcional | **Crítica** | Sí |
| REG-006 | FUN-006 Ficha alternativa | Abrir una ficha de "otros" con tallas | Tallas disponibles, selección y alta en carrito | Funcional | Alta | Parcial |
| REG-007 | FUN-007 Firelink | `/firelink/{id}` y `/firelink` | Landing del artista con playlist | Funcional | Alta | Sí |
| REG-008 | FUN-008 Géneros | `/generos?genero=N` | Listado filtrado correcto | Funcional | Alta | Sí |
| REG-009 | FUN-009 Búsqueda | Buscar un artista existente y uno inexistente | Resultados correctos / mensaje sin resultados | Funcional | Alta | Sí |
| REG-010 | FUN-010 Buscador incremental | Escribir 5 caracteres | 1 petición (tras debounce) y resultados coherentes; sin errores de consola | Funcional + JS | Media | Sí |
| REG-011 | FUN-011 Alta en carrito | Añadir un producto sin sesión | Aparece en el carrito con el **precio de catálogo** | Funcional + Seguridad | **Crítica** | Sí |
| REG-012 | FUN-012 Carrito | Cambiar cantidad a 2 y eliminar la línea | Subtotal y contador actualizados; línea eliminada | Funcional | **Crítica** | Sí |
| REG-013 | FUN-013 Registro de cliente | Registrarse con captcha válido | Cuenta creada, correo de bienvenida recibido, sesión iniciada | Funcional + Correo | **Crítica** | Parcial |
| REG-014 | FUN-014 Login de cliente | Credenciales válidas e inválidas | Acceso correcto / rechazo sin revelar cuál dato falló | Funcional + Seguridad | **Crítica** | Sí |
| REG-015 | FUN-015 Logout de cliente | Cerrar sesión | Sesión destruida; carrito no accesible | Funcional + Seguridad | Alta | Sí |
| REG-016 | FUN-016 Dirección de envío | Seleccionar dirección existente | Continúa al cálculo de envío | Funcional | **Crítica** | Parcial |
| REG-017 | FUN-017 Alta de dirección | País→estado, alta y guardado | Estados cargados por AJAX; dirección guardada y seleccionable | Funcional + AJAX | Alta | Parcial |
| REG-018 | FUN-018 Envío por región | Elegir envío express y local con dirección en México | Se aplica la tarifa correcta según región y tipo | Funcional | **Crítica** | Sí |
| REG-019 | FUN-019 Cupón | Aplicar cupón válido, agotado y vencido | Descuento aplicado / rechazo con el aviso correcto | Funcional | **Crítica** | Sí |
| REG-020 | FUN-020 Totales del pedido | Cerrar pedido con 2 líneas y cupón | Subtotal + envío − descuento = total; coincide con la BD | Funcional + Integridad | **Crítica** | Sí |
| REG-021 | FUN-021 Pago bancario | Elegir transferencia | Instrucciones mostradas y correo con datos bancarios | Funcional + Correo | **Crítica** | Parcial |
| REG-022 | FUN-022 PayPal | Iniciar flujo PayPal | Se abre PayPal con el importe correcto | Integración | Alta | No |
| REG-023 | FUN-023 Resto del mundo | Pedido internacional | Tarifa internacional y correo correspondiente | Funcional + Correo | Alta | Parcial |
| REG-024 | FUN-024 Perfil | Ver perfil con pedidos | Datos del usuario y carrito correctos | Funcional | Media | Parcial |
| REG-025 | FUN-025 Contacto | Enviar comentario con captcha | Registro en `contacto` + correo al admin y al usuario | Funcional + Correo | Alta | Parcial |
| REG-026 | FUN-026 Aviso de privacidad | Abrir la página | Contenido completo | Funcional | Baja | Sí |
| REG-027 | FUN-027 Login admin | Credenciales válidas, inválidas e intento de inyección | Acceso / rechazo / rechazo sin alterar el resultado | Funcional + Seguridad | **Crítica** | Sí |
| REG-028 | FUN-028 Logout admin | Cerrar sesión y volver al panel | Redirección a login; panel inaccesible | Funcional + Seguridad | **Crítica** | Sí |
| REG-029 | FUN-029 Panel de inicio | Cargar `admin_home.php` | Secciones y contadores correctos | Funcional | Alta | Parcial |
| REG-030 | FUN-030 Productos | Listar, editar un campo, guardar, subir portada | Cambio persistido, imagen visible en la ficha | Funcional | **Crítica** | Parcial |
| REG-031 | FUN-031 Productos alternativos | Editar tallas y guardar | Cambio persistido, tallas visibles en la ficha | Funcional | Alta | Parcial |
| REG-032 | FUN-032 Catálogos auxiliares | Alta de categoría, género, precio y tarifa de envío | Cada alta se guarda y aparece en el listado | Funcional | **Crítica** | Parcial |
| REG-033 | FUN-033 Cupones | Crear, editar y agotar un cupón | Cambios persistidos y aplicables en el checkout | Funcional | Alta | Parcial |
| REG-034 | FUN-034 Ticket y pago | Abrir un ticket, marcarlo pagado, imprimir estampa | Estado `PAGADO`, correo al comprador, estampa imprimible | Funcional | **Crítica** | Parcial |
| REG-035 | Formulario con sesión expirada | Enviar un formulario administrativo tras caducar la sesión | Redirección a login, sin pérdida de datos silenciosa | Sesión | Alta | Sí |
| REG-036 | Acceso directo por URL | Abrir `admin_ver_producto.php` y `reporte_excel.php` sin sesión | Redirección / 401-403, sin datos | Seguridad | **Crítica** | Sí |
| REG-037 | Endpoints AJAX anónimos | Llamar a los 11 endpoints sin sesión (GET y POST) | 401/403 y **0 cambios en la BD** | Seguridad | **Crítica** | Sí |
| REG-038 | Inyección SQL | Payloads en los ~45 parámetros inventariados | Sin error de motor, sin datos extra, sin cambio de comportamiento | Seguridad | **Crítica** | Sí |
| REG-039 | XSS | Payloads en los campos mostrados (público y admin) | Renderizado como texto, nunca ejecutado | Seguridad | **Crítica** | Sí |
| REG-040 | CSRF | POST sin token desde origen externo | 403 y sin efecto | Seguridad | **Crítica** | Sí |
| REG-041 | Subida de archivos | Archivo válido, `.php` renombrado, 20 MB, nombre con `../` | Solo el válido se acepta, con nombre generado | Seguridad | Alta | Sí |
| REG-042 | Errores | Provocar un fallo de BD y uno de PHP | Mensaje genérico al usuario; detalle solo en el registro | Robustez | Alta | Sí |
| REG-043 | Codificación | Alta y visualización con `ñ`, `á`, `ü`, `&`, `'`, emoji | Texto correcto en alta, listado, ficha y correo | Datos | Alta | Sí |
| REG-044 | Correo transaccional | Ejecutar los 14 flujos de correo | Todos envían con el remitente y asunto correctos | Integración | **Crítica** | Parcial |
| REG-045 | Móvil y navegadores | Recorrido de compra y panel en 4 navegadores + 2 móviles | Flujos completos sin errores de consola | Compatibilidad | Media | Parcial |
| REG-046 | Rendimiento | Medir inicio, catálogo y ficha | Sin regresión atribuible a la migración | Rendimiento | Media | Sí |

### 14.1 Pruebas críticas sin automatización posible (requieren ejecución manual guiada)

FUN-006 (tallas), FUN-016 (modales de dirección), FUN-022 (PayPal), FUN-030/031/032/033/034
(panel administrativo con subida de imágenes), REG-044 (correo real), REG-045 (dispositivos).
**Ninguna de ellas se puede aprobar sin evidencia adjunta** (captura o registro).

---

## 15. Ruta crítica y dependencias

### 15.1 Ruta crítica

```
T-001 (rotar secretos)  ─┐
T-003 (respaldo)        ─┼─► T-004 (retirar del webroot) ─► T-026 (config externa)
T-002 (mitigaciones INI)─┘                                        │
                                                                  ▼
T-010 (runtime real) ─► T-014 (versión) ─► T-012 (staging) ─► T-015 (runtime staging)
                                                                  │
                          T-011 (baseline) ───────────────────────┤
                                                                  ▼
                                        T-019 ─► T-020 ─► T-021 ─► T-022 ─► T-023 ─► T-024
                                                                                │
                                                                                ▼
                                                                          T-025 (compat OK)
                                                                                │
   T-006/T-007/T-008/T-009 (E0, ya hechos) ─► T-027 ─► T-028 ─► T-029 ─► T-030 ─► T-031 ─► T-032 ─► T-033
                                                                                │
                                                                                ▼
                                              T-034 ─► T-035 ─► T-036 ─► T-037 ─► T-038 ─► T-039 ─► T-040 ─► T-041
```

**Camino de mayor duración (bloqueante de la fecha):**
`T-003 → T-004 → T-010 → T-014 → T-012 → T-015 → T-019 → T-020 → T-022 → T-023 → T-025 → T-029 →
T-030 → T-034 → T-035 → T-038 → T-039 → T-040`.

**Bloqueo duro:** T-039 (producción) **no puede** ejecutarse antes de T-034 y T-035 en verde y de
T-002 aplicado. Si T-014 concluye que no hay rama parcheada disponible, se activa D-02 y la ruta
crítica se detiene hasta resolverla (posible cambio de proveedor).

### 15.2 Diagrama de secuencia y decisiones

```mermaid
flowchart TD
    A["T-001 Rotar secretos<br/>T-002 Mitigaciones INI<br/>T-003 Respaldo"] --> B["T-004 Retirar webroot<br/>T-005 Errores/log<br/>T-006 Fatales<br/>T-007 Logins<br/>T-008 Precio<br/>T-009 Guarda AJAX"]
    B --> C["T-010 Runtime real<br/>divergencia repo/prod"]
    C --> D{"T-014 ¿El hosting ofrece<br/>8.5.12 o 8.4.27?"}
    D -- "Sí 8.5.x" --> E["Objetivo 8.5.12+"]
    D -- "Solo 8.4.x" --> F["Objetivo 8.4.27"]
    D -- "No" --> G["D-02: cambiar hosting<br/>o aislar servicio"]
    G --> E
    E --> H["T-012 Staging<br/>T-011 Baseline<br/>T-015 Runtime staging"]
    F --> H
    H --> I["T-019 mysql_* / short tags<br/>T-020 PHPMailer 6<br/>T-021 Código muerto<br/>T-022 utf8mb4<br/>T-023 Excepciones mysqli<br/>T-024 flags/substr"]
    I --> J{"T-025<br/>¿0 fatales y 0 parse errors?"}
    J -- "No" --> I
    J -- "Sí" --> K["T-026 Config externa<br/>T-027 Sesiones<br/>T-028 Hash<br/>T-029 Preparadas<br/>T-030 Escape<br/>T-031 Uploads<br/>T-032 CSRF<br/>T-033 Cabeceras"]
    K --> L{"T-034 Seguridad<br/>T-035 Regresión"}
    L -- "Hallazgo crítico" --> K
    L -- "Todo verde" --> M["T-037 Navegadores<br/>T-036 Rendimiento"]
    M --> N["T-038 Ventana de cambio<br/>respaldo fresco + aprobación"]
    N --> O["T-039 Cambio de runtime<br/>y despliegue"]
    O --> P{"T-040 Humo 72 h<br/>¿errores críticos?"}
    P -- "Sí" --> Q["§18 Rollback<br/>reparar hacia adelante"]
    Q --> K
    P -- "No" --> R["T-041 Cierre documental<br/>Fase G"]
```

### 15.3 Tareas paralelizables

| Grupo | Tareas | Condición |
|---|---|---|
| Contención administrativa | T-001, T-002, T-003 | Simultáneas; T-001 y T-002 no requieren código |
| Contención de código (E0) | T-005 → T-006, T-007, T-008, T-009 | Tras T-003; T-006/007/008 pueden ir en paralelo entre sí |
| Preparación | T-010, T-011, T-012, T-013 | T-011 requiere el estado post-E0; T-012 requiere T-010 |
| Compatibilidad | T-019, T-020, T-021 en paralelo; T-022 y T-023 dependen de T-021/T-020 | Un solo responsable por archivo para evitar conflictos |
| Seguridad | T-026, T-027, T-031, T-033 en paralelo; T-028→T-029→T-030 en serie | T-029 toca 60 archivos: no solapar con T-030 en los mismos archivos |

---

## 16. Riesgos, dependencias y mitigaciones

| ID | Riesgo | Probabilidad | Impacto | Mitigación | Responsable |
|---|---|---|---|---|---|
| R-01 | El hosting no ofrece ninguna rama parcheada | Media | **Muy alto** | Verificar en T-014 el primer día; D-02 preparada; mientras, T-002 aplicado | Infraestructura |
| R-02 | El código desplegado difiere del repositorio y la migración se hace sobre un artefacto equivocado | **Alta** | **Muy alto** | T-010 obligatoria y previa; desplegar el árbol del repositorio como parte del cambio | Arquitectura |
| R-03 | El sitio queda inoperante en la ventana de cambio | Media | **Muy alto** | Staging con paridad; T-035 completo; §18 preparado; ventana en horario de bajo tráfico | DevOps |
| R-04 | La migración de PHPMailer rompe los correos de compra | **Alta** | Alto | `lib/mail.php` único + `email_prueba.php` + REG-044 antes de tocar los flujos de compra | Desarrollo |
| R-05 | El paso a excepciones de `mysqli` (8.1) convierte errores en pantallas blancas | **Alta** | Alto | T-023 con manejador global y `display_errors=Off` desplegados juntos; `MYSQLI_REPORT_OFF` como emergencia | Desarrollo |
| R-06 | La normalización a `utf8mb4` corrompe texto | Media | **Muy alto** | Migración con respaldo y comparación byte a byte; T-022 al final de C, nunca junto a la ventana | BD |
| R-07 | La guarda en los endpoints AJAX rompe la operación del panel | Media | Alto | Despliegue en dos pasos (guarda, luego CSRF); prueba manual guiada de las 11 operaciones | Desarrollo |
| R-08 | Las contraseñas migradas a hash dejan fuera a un administrador | Media | Alto | Rehash progresivo + procedimiento de restablecimiento manual documentado (D-04) | Desarrollo |
| R-09 | La purga del historial de Git rompe clones del equipo | **Alta** | Medio | Aviso previo, ventana acordada, instrucciones de re-clonado (D-01) | Todos |
| R-10 | Las pruebas de seguridad se ejecutan contra producción | Baja | **Muy alto** | Regla explícita: solo staging; bloqueo por IP; revisión del plan de pruebas | QA |
| R-11 | Se introduce una regresión funcional silenciosa (sin pruebas automatizadas) | **Alta** | Alto | Baseline manual (T-011) + 46 pruebas + checklist firmado por funcionalidad | QA |
| R-12 | El `memory_limit=-1` provoca agotamiento de memoria del *worker* | Media | Medio | Límite de cgroup/contenedor como frontera de disponibilidad; monitorizar | Infraestructura |
| R-13 | La CSP rompe widgets sociales o el player | Media | Medio | Desplegar en `Report-Only` y observar antes de aplicar | Desarrollo |
| R-14 | Aparece un tercer CVE (CVE-2026-115560) con parche pendiente | Alta | Medio | `session.upload_progress.enabled=0` sostenido hasta el próximo *bugfix*; seguimiento de php.net | Infraestructura |
| R-15 | Se pierde el respaldo durante la retirada del dump | Baja | **Muy alto** | T-003 antes de T-004; restauración probada | DevOps |

### 16.1 Dependencias externas

| Dependencia | Qué se necesita | Estado | Riesgo si falla |
|---|---|---|---|
| Proveedor de hosting | Acceso al panel, selección de versión PHP, `php_admin_value`, reinicio de *workers* | **Por verificar** (T-014) | Bloquea Fases B y F |
| Proveedor de correo/SMTP | Credenciales rotadas y funcionando | **Por verificar** (T-001) | Bloquea REG-044 y los correos de compra |
| Composer en el entorno | Para PHPMailer 6 | Por verificar | Alternativa: vendorizar el árbol de PHPMailer 6 |
| Gestor de secretos del equipo | Custodia de credenciales rotadas | Por definir (D-01) | Riesgo de pérdida de acceso |
| GitHub | Privatización y purga del repositorio | Por verificar | Secretos siguen públicos |

---

## 17. Estrategia de despliegue

### 17.1 Principios

1. **Un solo cambio grande, no varios pequeños:** la migración de runtime y el código compatible se
   despliegan **juntos**. Subir el runtime primero rompe el sitio; desplegar el código compatible con
   el runtime antiguo es posible pero no aporta.
2. **Excepción: la contención (E0) se despliega antes y por separado**, sobre el runtime actual.
3. **Nunca en horario de mayor tráfico.** Ventana propuesta: día laborable por la noche, con dos
   responsables disponibles (decisión D-07).
4. **Respaldo fresco y restauración probada** en las 24 h previas, no del mes anterior.

### 17.2 Antes de la ventana (T-038)

| # | Comprobación | Criterio |
|---|---|---|
| 1 | Respaldo completo (BD + `img/`) y prueba de restauración | Restauración verificada en el mismo día |
| 2 | T-034 y T-035 en verde en staging | 0 hallazgos críticos, 100 % de pruebas críticas |
| 3 | Lista de archivos a desplegar (árbol del repositorio, sin `.git`, sin `Plantillas/`, sin `*.md`, sin `*.xlsx`, sin `script_BD/`) | Revisada por dos personas |
| 4 | Configuración externa creada con los valores rotados | Verificada en staging |
| 5 | Versión PHP parcheada disponible en el panel | Confirmada (T-014) |
| 6 | `php.ini`/panel con las mitigaciones de §7.3 | Verificadas por `phpinfo()` |
| 7 | Procedimiento de rollback impreso y con responsable designado | Firmado |

### 17.3 Durante la ventana (T-039)

| Paso | Acción | Verificación |
|---|---|---|
| 1 | Activar modo mantenimiento (página estática o `.htaccess` con IP allowlist) | Solo el equipo accede |
| 2 | Aplicar respaldo del momento | Registro con hora |
| 3 | Desplegar el árbol de archivos | Recuento de archivos y `diff` contra staging |
| 4 | Cambiar la versión PHP a la parcheada en el panel | Panel confirma |
| 5 | Reiniciar *workers* (FPM o Apache) | Procesos nuevos confirmados |
| 6 | Verificar `phpinfo()` del SAPI web | Versión ≥ 8.5.12/o ≥ 8.4.27 |
| 7 | Desactivar modo mantenimiento | Sitio accesible |

### 17.4 Después de la ventana (T-040)

| Momento | Verificación |
|---|---|
| +5 min | 12 rutas de humo: inicio, catálogo, ficha, género, búsqueda, carrito, cuenta, login admin, panel, ticket, reporte, contacto |
| +15 min | Revisión de registro: 0 fatales, 0 `Parse error`, 0 `mysqli_sql_exception` no controlada |
| +30 min | Compra de prueba completa (producto de bajo precio) y verificación del correo |
| +2 h | Revisión de registro y de tiempos de respuesta |
| +24 h | Comparación de tráfico/errores con la línea base; revisión de la compra de prueba |
| +72 h | Cierre: informe, lecciones, actualización del runbook |

### 17.5 Monitorización mínima (se crea en T-033/T-040)

| Señal | Fuente | Umbral de alerta |
|---|---|---|
| Disponibilidad del inicio | Comprobación externa cada 5 min | 2 fallos consecutivos |
| Errores 5xx | Registro de Apache | > 5 en 5 min |
| `mysqli_sql_exception` | Registro de aplicación | Cualquiera |
| Tiempo de respuesta del inicio | Comprobación externa | > 3 s sostenido |
| Fallos de envío de correo | Registro de `lib/mail.php` | Cualquiera |

---

## 18. Plan de rollback

### 18.1 Regla fundamental

> **No se revierte a una versión de PHP vulnerable.** El rollback del *código* es aceptable; el
> rollback del *runtime* a una rama vulnerable **no** es una opción normal, porque reinstala
> exactamente el riesgo que motivó el proyecto (CVE-2026-109618/109619, CVSS 9.2, explotación sin
> autenticación y PoC pública).

### 18.2 Opciones en orden de preferencia

| Opción | Cuándo | Qué se hace | Riesgo |
|---|---|---|---|
| **1. Reparar hacia adelante** | Fallo localizado (una página, un formulario) | Corregir en caliente el archivo afectado, con el runtime parcheado ya activo | Bajo |
| **2. Revertir solo el código** | Fallo extendido atribuible a un lote de cambios | Restaurar los archivos del lote desde el repositorio (versión previa), manteniendo el runtime parcheado | Medio: la versión previa del código podría no ser compatible con el runtime nuevo → solo si el lote revertido no es de compatibilidad |
| **3. Cambiar a otra rama parcheada** | La rama elegida presenta un problema (extensión, rendimiento) | Migrar de 8.5.12 a 8.4.27 (ambas corregidas) | Bajo: ambas están parcheadas; requiere revalidar humo |
| **4. Aislar el servicio** | No hay forma de operar con el runtime parcheado | Modo mantenimiento + allowlist de IP; restaurar el servicio cuando se resuelva | Alto coste de negocio, **pero mantiene la seguridad** |
| **5. Revertir el runtime a la versión anterior** | **Prohibido como solución normal** | Solo con autorización escrita de la dirección y con las mitigaciones de §7.3 aplicadas y documentadas | **Inaceptable**: reinstala una vulnerabilidad crítica conocida |

### 18.3 Procedimiento de rollback de código (opción 2)

| Paso | Acción |
|---|---|
| 1 | Activar modo mantenimiento |
| 2 | Identificar el último lote desplegado (registro de la ventana) |
| 3 | Restaurar los archivos del lote desde el repositorio (rama/tag previo), **sin tocar la configuración externa** |
| 4 | Verificar sintaxis (`php -l`) de los archivos restaurados |
| 5 | Reiniciar *workers* si hubo cambios de configuración |
| 6 | Ejecutar el humo de 12 rutas |
| 7 | Revisar registro 30 min |
| 8 | Documentar la causa y abrir la corrección |

### 18.4 Criterios de activación del rollback

| Criterio | Umbral |
|---|---|
| Inicio no responde o responde 5xx | 2 comprobaciones consecutivas |
| Compra no completable | Cualquier caso reproducible |
| Panel administrativo inoperable | Cualquier operación esencial bloqueada |
| Error fatal en más del 1 % de las peticiones | 5 min de observación |
| Envío de correo caído | Cualquier fallo confirmado |

### 18.5 Lo que **no** se revierte

- La rotación de credenciales (T-001): es irreversible por diseño y correcta.
- La retirada de secretos y del dump del webroot (T-004): revertirla reabriría una exposición crítica.
- Las mitigaciones INI de php2shell (T-002): deben permanecer.
- Las correcciones de inyección y de autorización (T-006 a T-009): revertirlas reabriría
  vulnerabilidades críticas. Si una de ellas causa el fallo, se corrige, no se revierte.

---

## 19. Criterios de aceptación

### 19.1 Seguridad

| # | Criterio | Verificación |
|---|---|---|
| 1 | El runtime de producción está parcheado (≥ 8.5.12 o ≥ 8.4.27) y con soporte vigente | `phpinfo()` del SAPI web + fecha de soporte documentada |
| 2 | Las mitigaciones de §7.3 están aplicadas mientras se complete la migración | Directivas verificadas, *workers* reiniciados |
| 3 | Las 11 vulnerabilidades críticas confirmadas están corregidas, o existe una contención formal registrada | T-034 con evidencia por hallazgo |
| 4 | Los endpoints administrativos aplican autenticación y autorización | REG-037 en verde |
| 5 | Las operaciones de escritura están protegidas contra CSRF | REG-040 en verde |
| 6 | Las consultas usan parámetros seguros | 0 concatenaciones + REG-038 |
| 7 | La salida se escapa según el contexto | 0 emisiones sin `e()`/`raw()` + REG-039 |
| 8 | Las cargas de archivo tienen validación de sesión, CSRF, MIME y nombre | REG-041 en verde |
| 9 | No se exponen secretos ni errores internos | 0 rutas sensibles + REG-042 |
| 10 | Las dependencias críticas están en versiones mantenidas | PHPMailer 6.x; jQuery ≥ 3.7 (Fase G) |
| 11 | Existe un procedimiento de actualización de seguridad | Runbook con periodicidad y responsable |

### 19.2 Compatibilidad

| # | Criterio | Verificación |
|---|---|---|
| 1 | La aplicación se ejecuta en la versión seleccionada | T-025: 0 fatales, 0 *parse errors* |
| 2 | No hay errores críticos nuevos | Registro de 72 h sin `E_ERROR` nuevos |
| 3 | Las extensiones requeridas están disponibles y coinciden CLI/web | T-016 |
| 4 | Las dependencias son compatibles | PHPMailer 6 + Zebra operativos |
| 5 | Los flujos críticos funcionan | 100 % de pruebas críticas en verde |

### 19.3 Funcionalidad

| # | Criterio | Verificación |
|---|---|---|
| 1 | Los flujos identificados antes de la migración siguen funcionando | REG-001 a REG-034 |
| 2 | El panel conserva todas sus operaciones legítimas | REG-029 a REG-034 |
| 3 | Las respuestas AJAX mantienen contrato compatible | REG-010, 016, 017, 037 |
| 4 | Los datos conservan su integridad | Comparación de conteos y de totales de pedido |
| 5 | Formularios, archivos y sesiones funcionan | REG-013, 030, 035 |
| 6 | Rutas públicas y enlaces importantes disponibles | REG-002, REG-007, REG-036 |

### 19.4 Operación

| # | Criterio | Verificación |
|---|---|---|
| 1 | Existe respaldo restaurable y probado | T-003 + prueba del día de la ventana |
| 2 | Existe procedimiento de despliegue documentado | §17 + T-038 |
| 3 | Se conoce la versión PHP real del servidor web | T-018 |
| 4 | Los registros están disponibles y protegidos (fuera del webroot) | T-005 |
| 5 | Existe plan de reversión y responsable | §18 + D-07 |
| 6 | Los responsables de aprobación están documentados | §20 |

### 19.5 Alcance de las pruebas y riesgo residual

**Qué demuestra este plan:** que el runtime está parcheado, que las rutas conocidas de inyección,
XSS, CSRF, autorización y subida están cerradas *según las pruebas de §14*, y que los 34 flujos
inventariados se comportan igual que el baseline.

**Qué no demuestra:**

- Que no existan vulnerabilidades no detectadas: la auditoría fue **estática** y no hubo pentest
  completo por un tercero.
- Que el código no contenga rutas no inventariadas: la cobertura se basa en los archivos analizados
  y en las pruebas diseñadas.
- Que la arquitectura sea mantenible a largo plazo: eso es la Fase G.
- Que la base de datos esté correctamente dimensionada o indexada: es T-044.
- Que las dependencias de JavaScript estén libres de vulnerabilidades: es T-042 y requiere auditoría
  continua.

**Riesgo residual aceptado hasta la Fase G:** ausencia de pruebas automatizadas completas, contraseñas
en texto plano *histórico* (si algún usuario no vuelve a entrar, su contraseña antigua permanece
hasta el rehash o el forzado), y consultas sin índices.

---

## 20. Decisiones pendientes de aprobación humana

| ID | Decisión | Contexto | Opciones | Recomendación | Responsable | Bloquea |
|---|---|---|---|---|---|---|
| **D-01** | Purga del historial de Git y privatización del repositorio | Contiene credenciales desde 2019 en un remoto público | (a) Purgar + privatizar; (b) solo privatizar; (c) recrear repositorio limpio | **(a)**, con aviso al equipo y re-clonado | Dirección técnica | T-001, T-041 |
| **D-02** | Proveedor y rama de PHP | El hosting debe ofrecer 8.5.12 o 8.4.27 | (a) Mantener hosting si ofrece parche; (b) cambio de plan; (c) cambio de proveedor | Verificar primero (T-014); (a) si es posible | Dirección + Infraestructura | Fases B, F |
| **D-03** | Uso de backports para ramas EOL | Existen backports solo para 7.4/8.0/8.1; el runtime probable es ≤ 7.0 | (a) No usarlos (migrar); (b) solicitarlos al proveedor | **(a)**; (b) solo como contención temporal si el proveedor empaqueta | Infraestructura | T-002, T-014 |
| **D-04** | Forzado de cambio de contraseña | La migración a `password_hash` es irreversible y las contraseñas actuales son débiles (5-8 caracteres) | (a) Forzar cambio a todos; (b) solo a administradores; (c) rehash silencioso | **(b)** como mínimo; (a) ideal | Dirección + Soporte | T-028 |
| **D-05** | `allow_url_fopen` vs `curl` para reCAPTCHA | Una política restrictiva rompería el formulario de contacto | (a) Mantener `allow_url_fopen`; (b) migrar a `curl` | **(b)** a medio plazo; (a) durante la ventana | Desarrollo | T-016 |
| **D-06** | Retirada definitiva de los archivos `*_RESPALDO*` y de desarrollo | Duplican la superficie de ataque | (a) Eliminar del despliegue y del repositorio; (b) solo del despliegue | **(a)**, conservando historial en Git | Arquitectura | T-004 |
| **D-07** | Ventana de cambio y responsables | Requiere baja audiencia y dos personas | Fecha, franja y quién aprueba | Propuesta: laborable por la noche, aprobación de dirección técnica | Dirección técnica | T-038, T-039 |
| **D-08** | Alcance del aviso a clientes | Hay datos personales expuestos (dump) y posibilidad de acceso no autorizado | (a) Notificar; (b) no notificar; (c) evaluar con asesoría legal | Evaluación legal con la evidencia de T-001 (registros) | Dirección + Legal | T-041 |
| **D-09** | Continuidad del correo durante la rotación | Cambiar la contraseña SMTP afecta a los correos de compra | (a) Rotar en la ventana; (b) rotar antes con periodo de coexistencia | (b) con ventana de coexistencia de 24 h | Infraestructura | T-001, T-020 |
| **D-10** | Aceptación del cambio de UX en el botón «Pagado» | Pasa de enlace GET a formulario POST (puede requerir un clic adicional) | (a) Aceptar; (b) mantener apariencia con envío por JS con token | (a); (b) como refinamiento posterior | Negocio | T-032 |

---

## 21. Limitaciones del análisis

1. **Análisis exclusivamente estático.** No se ejecutó la aplicación, no se consultó la base de datos,
   no se instalaron herramientas y no se envió ninguna petición al sitio en producción. Las
   conclusiones de comportamiento en ejecución se derivan de la documentación oficial de PHP y de la
   inspección del código.
2. **Runtime real desconocido.** No se pudo determinar la versión de PHP en producción
   (Apache y MySQL locales están detenidos; no hay `php.ini` en el repositorio; el `.htaccess` no
   fija versión). Es la limitación de mayor impacto: condiciona D-02 y toda la Fase B.
3. **Posible divergencia repositorio↔producción.** El repositorio no se ejecuta en PHP ≥ 7, lo que
   sugiere que el artefacto desplegado difiere o que el runtime es una rama EOL. No verificable sin
   acceso al servidor (T-010).
4. **Esquema de base de datos parcial.** El dump contiene 25 productos frente a 1 517 carátulas; los
   volúmenes y el esquema reales pueden diferir. Las afirmaciones sobre rendimiento son
   **cualitativas**: no se ejecutó `EXPLAIN` ni ninguna medición.
5. **Sin pruebas de penetración.** No se realizaron ataques ni pruebas dinámicas. La explotabilidad
   de los hallazgos se razona a partir del código; no se demostró ejecutando payloads.
6. **Sin verificación de dependencias por CVE.** No se ejecutó escáner de dependencias; las versiones
   se determinaron por firma en el código y no se asignan identificadores de CVE concretos a las
   bibliotecas front-end.
7. **Esfuerzo sin horas.** La asignación pequeño/mediano/grande es relativa; no se estiman horas ni
   fechas porque no se conoce el tamaño real del equipo, la disponibilidad de staging ni la
   complejidad del artefacto desplegado.
8. **Fuentes**: la página del NCSC no se pudo leer completa (contenido truncado); los datos técnicos
   se tomaron de php.net, CERT-EU y Ubuntu, coincidentes entre sí. La información del CVE es de
   fecha 2026-10-24 y **puede cambiar** (hay un tercer CVE, CVE-2026-115560, sin parche al momento
   de redactar).
9. **No se modificó el repositorio.** Este documento es un plan; todas las tareas están **sin
   ejecutar**. La verificación de esta afirmación está en §21.1.

### 21.1 Declaración de integridad

| Comprobación | Resultado |
|---|---|
| Archivos del proyecto modificados por esta fase | **0** |
| Archivos creados por esta fase | 4 documentos en `auditoria_tecnica/plan_php8/` (este plan + 3 anexos) |
| Bases de datos consultadas o modificadas | **Ninguna** |
| Servicios del entorno iniciados o detenidos | **Ninguno** |
| Dependencias instaladas | **Ninguna** |
| Peticiones enviadas al sitio en producción | **Ninguna** |
| Secretos reproducidos en el documento | **Ninguno** (todos como `[REDACTADO]`) |

---

## 22. Fuentes consultadas

### 22.1 Fuentes oficiales de PHP

| Fuente | Uso en este plan | Fecha de consulta |
|---|---|---|
| [php.net — Supported Versions](https://www.php.net/supported-versions.php) | Calendario de soporte por rama; decisión de versión (§6) | 2026-10-24 |
| [php.net — Security advisory: Critical remote code execution vulnerabilities (21-10-2026)](https://www.php.net/archive/2026.php#2026-10-21-5) | Identificadores, GHSA, severidad, versiones corregidas, mitigaciones (§7) | 2026-10-24 |
| [php.net — Informational advisory: Session upload progress (23-10-2026)](https://www.php.net/archive/2026.php#2026-10-23-1) | CVE-2026-115560 y `session.upload_progress.enabled=0` | 2026-10-24 |
| [php.net — Notas de lanzamiento 8.5.12 / 8.4.27 / 8.3.36 / 8.2.35](https://www.php.net/archive/2026.php) | Versiones parcheadas; EOL de 8.2 el 31-12-2026 | 2026-10-24 |
| [php.net — Migrating from PHP 8.0 to 8.1 (cambios incompatibles)](https://www.php.net/manual/en/migration81.incompatible.php) | Modo de error de `mysqli` → excepciones; *flags* de `htmlspecialchars`; `$GLOBALS`; parámetros opcionales | 2026-10-24 |
| [php.net — Guía de migración a 8.0](https://www.php.net/manual/es/migration80.incompatible.php) | Funciones eliminadas (API `mysql_*`, `get_magic_quotes_gpc`, `__autoload`) | 2026-10-24 |
| [php.net — Guía de migración a 8.2](https://www.php.net/manual/es/migration82.php) | Deprecación de `utf8_encode`/`utf8_decode` | 2026-10-24 |
| [php.net — Guía de migración a 8.5](https://www.php.net/manual/es/migration85.php) | Cambios de comportamiento de la rama objetivo (verificación de no regresión) | 2026-10-24 |
| [GHSA-w8hw-w9fx-j79w](https://github.com/php/php-src/security/advisories/GHSA-w8hw-w9fx-j79w) | Detalle de CVE-2026-109618 | 2026-10-24 |
| [GHSA-6wmf-4rv5-p3rp](https://github.com/php/php-src/security/advisories/GHSA-6wmf-4rv5-p3rp) | Detalle de CVE-2026-109619 y mitigación de sesión | 2026-10-24 |
| Backports de fuente: [PHP-7.4](https://github.com/php/php-src/tree/PHP-7.4-CVE-2026-109618-109619), [PHP-8.0](https://github.com/php/php-src/tree/PHP-8.0-CVE-2026-109618-109619), [PHP-8.1](https://github.com/php/php-src/tree/PHP-8.1-CVE-2026-109618-109619) | Decisión D-03 | 2026-10-24 |

### 22.2 Organismos de respuesta a incidentes y distribuidores

| Fuente | Uso | Fecha |
|---|---|---|
| [CERT-EU — Security Advisory 2026-018](https://cert.europa.eu/publications/security-advisories/2026-018/) | Detalle técnico, productos afectados, mitigaciones, CVE-2026-115560, recomendación de aislamiento, circulación de PoC | 2026-10-24 |
| [Ubuntu — php2shell (CVE-2026-109618 y CVE-2026-109619)](https://ubuntu.com/blog/php2shell-vulnerability-fixes-available) | Confirmación de severidad CVSS 9.2, versiones por distribución, adelanto de la divulgación | 2026-10-24 |
| [NCSC (UK) — Critical security issue affecting PHP](https://www.ncsc.gov.uk/news/critical-security-issue-affecting-php) | Consultada (HTTP 200); contenido truncado en la consulta, **sin conclusiones propias** | 2026-10-24 |

### 22.3 Fuentes internas del proyecto

| Documento | Uso |
|---|---|
| `DICTAMEN_TECNICO.md` (auditoría, 91 hallazgos) | Base de los hallazgos SEC/PERF/DB/MNT y de las líneas citadas |
| `workflow` de evidencias: `auditoria_tecnica/evidencias/RESULTADOS_HERRAMIENTAS.md` | Pruebas T1–T10 (lint, sondas PHP 8.2, Git, métricas, dump) |
| `auditoria_tecnica/evidencias/probe_php82.php` | Sonda reproducible de funciones eliminadas/deprecadas |
| Repositorio (rama `develop`, commit `d11be37`) | Código, configuración y esquema analizados |

### 22.4 Advertencia sobre la vigencia de las fuentes

La información sobre php2shell corresponde al **2026-10-24**. Existe un tercer CVE
(CVE-2026-115560) **sin parche** al momento de redactar, y el propio proyecto PHP anunció que
publicará una advisoría completa con el siguiente *release* regular. **Este plan debe revisarse
contra php.net antes de ejecutar la Fase F.**

---

*Fin del plan. Documento generado el 2026-10-24 sobre el commit `d11be37` de la rama `develop`.
Ninguna tarea de este plan ha sido ejecutada: es un plan sujeto a la autorización de §20.*
