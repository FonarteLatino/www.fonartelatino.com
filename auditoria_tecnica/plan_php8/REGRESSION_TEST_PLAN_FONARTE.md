# Anexo 3 — Plan de pruebas de regresión
## Proyecto Fonarte Latino · complemento de `IMPLEMENTATION_PLAN_PHP8_SEGURIDAD_FONARTE.md`

> **Contexto:** el repositorio **no tiene ninguna prueba automatizada** (0 archivos de test, 0 CI,
> 0 configuración de PHPUnit para la aplicación). Este anexo construye la línea base desde cero:
> primero se documenta el comportamiento actual (**baseline**, tarea T-011) y después se compara el
> comportamiento tras la migración (tarea T-035).
>
> **Regla de oro:** una prueba sin evidencia adjunta **no se considera aprobada**.

---

## 1. Cómo se construye el baseline (sin pruebas existentes)

| Paso | Acción | Responsable | Evidencia |
|---|---|---|---|
| 1 | Ejecutar las 46 pruebas sobre el entorno **post-contención (Fase E0)** | QA | Registro por prueba |
| 2 | Guardar, para cada prueba, el HTML de respuesta (o captura) y el código HTTP | QA | Carpeta `baseline/<REG-xxx>/` |
| 3 | Registrar en el mismo directorio los datos concretos usados (IDs de producto, pedido, cupón) | QA | `datos.json` |
| 4 | Anotar cualquier diferencia entre lo esperado y lo observado | QA | Campo «observación» |
| 5 | Firmar el baseline | QA + responsable técnico | Acta |
| 6 | Repetir idéntico tras la migración y comparar **contra el baseline y contra lo esperado** | QA | Informe de diferencias |

**Por qué sobre el estado post-E0 y no sobre el estado original:** documentar como «esperado» un
comportamiento vulnerable (por ejemplo, que el carrito acepte un precio de la URL) convertiría un
defecto en un criterio de aceptación. El baseline se toma **después** de T-001 a T-009.

### 1.1 Entorno y datos de prueba

| Elemento | Requisito |
|---|---|
| Entorno | Staging (T-012), con `basic auth` o *allowlist* de IP y `noindex` |
| Datos | Copia **anonimizada** de la base; 0 datos personales reales |
| Mínimo de catálogo | ≥ 1 categoría con ≥ 31 productos (para probar la paginación), ≥ 1 género, ≥ 1 producto con Spotify, ≥ 1 producto con tallas, ≥ 1 producto sin imágenes |
| Pedidos | 1 pedido de prueba con 2 líneas y cupón; 1 pedido pagado (para el ticket y la estampa) |
| Usuarios | 1 cliente de prueba, 1 administrador de prueba (con contraseña conocida por el equipo) |
| Correo | Buzón de pruebas accesible; **no** enviar a clientes reales |
| Herramientas | Navegador con herramientas de desarrollo; cliente HTTP (`curl` o similar); hoja de cálculo para el registro |

### 1.2 Formato de registro por prueba

```
ID: REG-0xx
Fecha y hora:
Entorno: staging (<versión PHP>)
Datos usados: <IDs>
Pasos ejecutados:
Resultado observado:
Resultado esperado:
¿Coincide? SÍ / NO
Evidencia: <ruta del HTML/captura>
Observaciones:
```

---

## 2. Matriz de pruebas

| ID | Funcionalidad | Escenario | Resultado esperado | Tipo | Prioridad | Automatizable |
|---|---|---|---|---|---|---|
| REG-001 | Inicio | Cargar `/` con las 4 secciones con contenido | 4 secciones visibles con portadas y enlaces; 0 warnings; HTTP 200 | Funcional | **Crítica** | Sí |
| REG-002 | Menú público | Recorrer todas las entradas del menú | Cada entrada HTTP 200; el contador del carrito es coherente | Funcional | Alta | Sí |
| REG-003 | Catálogo por categoría | Abrir páginas 1, 2 y última de una categoría | 30 por página; paginación correcta; sin repeticiones ni omisiones | Funcional | **Crítica** | Sí |
| REG-004 | Catálogo por letra | Filtrar por letra con ≥ 1 resultado y con 0 | Solo coincidencias / mensaje sin resultados | Funcional | Alta | Sí |
| REG-005 | Ficha de álbum | Abrir ficha con Spotify, con `/album/`, con `?si=`, sin Spotify | Iframe correcto en cada caso; sin `TypeError` | Funcional | **Crítica** | Sí |
| REG-006 | Ficha alternativa | Abrir ficha de «otros» con tallas S/M/L | Tallas mostradas; selección y alta en carrito | Funcional | Alta | Parcial |
| REG-007 | Firelink | `/firelink/{id}` y listado `/firelink` | Landing con playlist; listado paginado | Funcional | Alta | Sí |
| REG-008 | Géneros | Filtrar por género con y sin resultados | Listado correcto / sin resultados | Funcional | Alta | Sí |
| REG-009 | Búsqueda | Buscar artista existente, álbum y término inexistente | Resultados correctos / sin resultados | Funcional | Alta | Sí |
| REG-010 | Buscador incremental | Escribir 5 caracteres con pausa | 1 petición, resultados coherentes, sin errores de consola | Funcional + JS | Media | Sí |
| REG-011 | Alta en carrito | Añadir producto sin sesión; con `precio=1` en la URL | Se añade con el **precio de catálogo** (el parámetro se ignora) | Funcional + Seguridad | **Crítica** | Sí |
| REG-012 | Carrito | Cambiar cantidad a 2; eliminar línea; cantidad 0 y −1 | Subtotal correcto; línea eliminada; cantidades inválidas rechazadas | Funcional | **Crítica** | Sí |
| REG-013 | Registro de cliente | Registro con captcha válido y con captcha inválido | Cuenta creada + correo / rechazo sin crear cuenta | Funcional + Correo | **Crítica** | Parcial |
| REG-014 | Login de cliente | Credenciales válidas, inválidas y con payload de inyección | Acceso / rechazo genérico / rechazo | Funcional + Seguridad | **Crítica** | Sí |
| REG-015 | Logout de cliente | Cerrar sesión y volver a la ficha | Sesión destruida; el carrito temporal se reinicia | Funcional + Seguridad | Alta | Sí |
| REG-016 | Dirección de envío | Seleccionar dirección existente y confirmar | Modal abre, dirección se guarda en el pedido, continúa al envío | Funcional | **Crítica** | Parcial |
| REG-017 | Alta de dirección | País→estado por AJAX; alta con todos los campos | Estados correctos; dirección guardada y seleccionable | Funcional + AJAX | Alta | Parcial |
| REG-018 | Envío por región | México (express y local) y dirección internacional | Tarifa correcta por región y tipo | Funcional | **Crítica** | Sí |
| REG-019 | Cupón | Válido y vigente; agotado; vencido; inexistente | Descuento aplicado / rechazo con el aviso correcto en cada caso | Funcional | **Crítica** | Sí |
| REG-020 | Totales | Pedido de 2 líneas + cupón + envío | Subtotal + envío − descuento = total; coincide con la BD | Funcional + Integridad | **Crítica** | Sí |
| REG-021 | Pago bancario | Elegir transferencia y confirmar | Instrucciones visibles + correo con datos bancarios | Funcional + Correo | **Crítica** | Parcial |
| REG-022 | PayPal | Iniciar el flujo de PayPal | Se abre PayPal con el importe del pedido | Integración | Alta | No |
| REG-023 | Resto del mundo | Pedido con dirección internacional | Tarifa internacional + correo correspondiente | Funcional + Correo | Alta | Parcial |
| REG-024 | Perfil | Ver perfil con pedidos y carrito | Datos correctos; sin contraseña en la sesión | Funcional | Media | Parcial |
| REG-025 | Contacto | Enviar comentario con captcha válido e inválido | Registro en `contacto` + 2 correos / rechazo | Funcional + Correo | Alta | Parcial |
| REG-026 | Aviso de privacidad | Abrir la página | Contenido completo | Funcional | Baja | Sí |
| REG-027 | Login admin | Credenciales válidas, inválidas y payload de inyección | Acceso / rechazo / rechazo con `' OR '1'='1` | Funcional + Seguridad | **Crítica** | Sí |
| REG-028 | Logout admin | Cerrar sesión y reintentar el panel | Login solicitado; panel inaccesible | Funcional + Seguridad | **Crítica** | Sí |
| REG-029 | Panel de inicio | Cargar `admin_home.php`; agregar y quitar disco de la semana | Secciones y contadores correctos; alta y baja efectivas | Funcional | Alta | Parcial |
| REG-030 | Productos | Listar, editar un campo, guardar, subir portada, despublicar | Cambio persistido; imagen visible; producto despublicado | Funcional | **Crítica** | Parcial |
| REG-031 | Productos alternativos | Editar tallas y campos; guardar | Cambio persistido; tallas visibles en la ficha | Funcional | Alta | Parcial |
| REG-032 | Catálogos auxiliares | Alta de categoría, género, nivel de precio y tarifa de envío | Cada alta se guarda y aparece en su listado | Funcional | **Crítica** | Parcial |
| REG-033 | Cupones | Crear, editar y agotar un cupón | Cambios persistidos; aplicable en el checkout | Funcional | Alta | Parcial |
| REG-034 | Ticket y pago | Abrir ticket, marcar pagado, imprimir estampa | Estado `PAGADO`, correo al comprador, estampa imprimible | Funcional | **Crítica** | Parcial |
| REG-035 | Sesión expirada | Enviar un formulario administrativo con la sesión caducada | Redirección a login; sin pérdida silenciosa de datos | Sesión | Alta | Sí |
| REG-036 | Acceso directo por URL | Abrir `admin_ver_producto.php?…` y `reporte_excel.php` sin sesión | Redirección / 401-403; sin datos | Seguridad | **Crítica** | Sí |
| REG-037 | Endpoints AJAX anónimos | Llamar a los 11 endpoints (GET y POST) sin sesión | 401/403 y **0 cambios en la base** | Seguridad | **Crítica** | Sí |
| REG-038 | Inyección SQL | Payloads en los ~45 parámetros inventariados | Sin error de motor, sin datos extra, sin cambio de comportamiento | Seguridad | **Crítica** | Sí |
| REG-039 | XSS | Payloads en campos mostrados (público y admin) | Se renderizan como texto, nunca se ejecutan | Seguridad | **Crítica** | Sí |
| REG-040 | CSRF | POST sin token y GET a acción de escritura | 403 / 405 y sin efecto | Seguridad | **Crítica** | Sí |
| REG-041 | Subida de archivos | Archivo válido, `.php` renombrado, 20 MB, nombre con `../` | Solo el válido, con nombre generado por el servidor | Seguridad | Alta | Sí |
| REG-042 | Errores | Provocar fallo de BD y error de PHP | Mensaje genérico; detalle solo en el registro | Robustez | Alta | Sí |
| REG-043 | Codificación | Alta y visualización con `ñ`, `á`, `ü`, `&`, `'`, emoji | Texto correcto en alta, listado, ficha y correo | Datos | Alta | Sí |
| REG-044 | Correo transaccional | Ejecutar los 14 flujos de correo | Todos envían con remitente y asunto correctos | Integración | **Crítica** | Parcial |
| REG-045 | Navegadores y móvil | Recorrido de compra y panel en Chrome, Firefox, Safari, Edge + iOS/Android | Flujos completos sin errores de consola | Compatibilidad | Media | Parcial |
| REG-046 | Rendimiento | Medir inicio, catálogo y ficha (TTFB, peso, peticiones) | Sin regresión atribuible a la migración | Rendimiento | Media | Sí |

**Totales: 46 pruebas · 22 críticas o altas · 8 no automatizables por completo.**

---

## 3. Detalle de las pruebas críticas no automatizables

### REG-005 — Ficha de álbum con reproductor
- **Precondición:** 4 productos: (a) Spotify con `embed`, (b) Spotify con `/album/`, (c) Spotify con `?si=`, (d) sin Spotify.
- **Pasos:** abrir cada ficha; inspeccionar el HTML del bloque del reproductor.
- **Esperado:** en cada caso, un `<iframe>` con la URL correcta; en (d) no aparece reproductor; **en ningún caso** «Array» impreso ni error.
- **Por qué es crítica:** es el punto de CMP-005 (`TypeError` en PHP 8) y no lo detecta el lint.
- **Evidencia:** HTML del bloque + captura.

### REG-006 — Ficha alternativa con tallas
- **Precondición:** 1 producto de «otros» con tallas S/M/L disponibles.
- **Pasos:** abrir la ficha, seleccionar cada talla, añadir al carrito.
- **Esperado:** solo tallas disponibles; el carrito registra la talla en `album`; total correcto.
- **Evidencia:** HTML de la ficha + contenido del carrito.

### REG-016 — Selección de dirección
- **Precondición:** cliente con 2 direcciones; pedido en curso.
- **Pasos:** abrir el modal de direcciones, seleccionar una, confirmar.
- **Esperado:** el modal muestra las direcciones; la seleccionada queda en `pedido.id_direccion`; se calcula el envío.
- **Por qué es crítica:** depende de `ajax_contenido_selecciona_dir.php`, tocado por T-008, T-009 y T-029.
- **Evidencia:** captura del modal + consulta de verificación en la BD de staging (solo lectura).

### REG-030 — Edición de producto y subida de portada
- **Precondición:** producto de prueba con imagen.
- **Pasos:** listar, abrir, cambiar «promo», guardar, subir una portada nueva, despublicar y volver a publicar.
- **Esperado:** cada cambio persiste; la imagen aparece en la ficha pública; el producto desaparece y reaparece del catálogo.
- **Por qué es crítica:** toca `admin_ver_producto.php` (escape), `sube_foto_*.php` (subida) y las consultas del panel.
- **Evidencia:** capturas antes/después + HTML de la ficha pública.

### REG-034 — Ticket, aprobación de pago y estampa
- **Precondición:** pedido en estado pendiente.
- **Pasos:** abrir el ticket desde el panel, revisar datos de cliente y dirección, marcar «Pagado», verificar el correo, abrir la estampa e imprimir.
- **Esperado:** el ticket muestra datos correctos (con tildes), el estado pasa a `PAGADO`, el correo llega **al titular** del pedido, la estampa es imprimible.
- **Por qué es crítica:** concentra SEC-010, SEC-011, SEC-015 y CMP-003/004.
- **Evidencia:** captura del ticket, correo recibido, captura de la estampa, consulta del estado.

### REG-044 — Los 14 flujos de correo
- **Precondición:** cuenta SMTP de pruebas; buzón accesible.
- **Flujos:** `mail_compra_deposito_bancario`, `mail_confirmacion_compra`, `mail_confirmacion_compra_respaldo`, `mail_confirmacion_compra_resto_mundo`, `mail_confirmacion_pago`, `mail_confirmacion_pago_2`, `mail_gracias_registro`, `mail_gracias_registro_respaldo`, `mail_nuevo_pedido_admin`, `email_comentario_enviado`, `email_comentario_recibido`, `email_prueba`, `email_respaldo` (+ `prueba.php`).
- **Esperado:** cada uno envía; remitente y asunto iguales al baseline; sin excepciones de PHPMailer.
- **Evidencia:** copia de cada correo recibido (cabeceras incluidas).

---

## 4. Pruebas de seguridad: datos concretos

### 4.1 Payloads de inyección (REG-038)
Se aplican a cada uno de los ~45 parámetros inventariados en `SECURITY_FINDINGS_FONARTE.md` (SEC-012):

| # | Payload | Qué detecta |
|---|---|---|
| 1 | `'` | Cierre de cadena y error de sintaxis |
| 2 | `"` | Cierre de identificador |
| 3 | `' OR '1'='1` | Condición siempre verdadera |
| 4 | `1 OR 1=1` | Inyección en contexto numérico (el caso de `ajax_contenido_borra_prod.php:94`) |
| 5 | `1; --` | Comentario y truncado |
| 6 | `1 UNION SELECT 1,2,3` | Fuga por `UNION` |
| 7 | `%` y `_` | Comodines en `LIKE` |
| 8 | `sleep(5)` (solo en staging) | Inyección temporal |
| 9 | Valor vacío / ausente | Comportamiento con parámetro faltante |
| 10 | Valor numérico negativo | Validación de rango |

**Criterio de aprobación:** ninguna carga produce error de motor visible, datos que no correspondan al
filtro legítimo, ni demora anómala.

### 4.2 Payloads de XSS (REG-039)
`<script>alert(1)</script>` · `"><svg onload=alert(1)>` · `</title><script>alert(1)</script>` ·
`<img src=x onerror=alert(1)>` · `javascript:alert(1)` (en `href`) · `'"><img src=x onerror=alert(1)>`.
Se prueban en: nombre de cliente (registro), campos de dirección, campos de producto (artista, álbum,
promo, descripción), parámetros de URL de los endpoints (`id_producto`, `id_pedido`, `id_dir`) y el
buscador.

**Criterio de aprobación:** todos se muestran como texto; 0 ejecuciones; 0 errores de consola.

### 4.3 CSRF (REG-040)
Formulario externo (archivo local) que hace `POST` a: alta de producto, edición de producto, alta de
precio, borrado de producto, aprobación de pedido. Y `GET` a `d_semana.php?borra=1`,
`lanzamientos.php?borra=1`, `novedades.php?borra=1`, `en_detalle.php?borra=1`,
`ajax_contenido_ticket.php?pagado=1`.

**Criterio de aprobación:** 403/405 en todos los casos y **0 cambios** en la base.

### 4.4 Autorización (REG-036, REG-037)
Sesión anónima y sesión de **cliente** intentando acceder a: las 19 páginas administrativas, los 11
endpoints funcionales, `reporte_excel.php`, `estampa.php` (pedido ajeno), el ticket de un pedido ajeno.

**Criterio de aprobación:** 401/403 o redirección a login en todos; 0 datos mostrados; 0 escrituras.

### 4.5 Subida de archivos (REG-041)
Archivo válido `.jpg` · `.png` con contenido PHP embebido · `.php` renombrado a `.jpg` ·
nombre `../../index.php.jpg` · archivo de 20 MB · archivo con `Content-Type` falsificado.

**Criterio de aprobación:** solo el válido se acepta, con nombre generado por el servidor; el
`Content-Type` real se verifica; ninguno se ejecuta al solicitarse.

---

## 5. Gestión de resultados

| Situación | Acción |
|---|---|
| Prueba crítica falla | **Bloquea el despliegue**. Se corrige y se repite el lote completo afectado |
| Prueba alta falla | Se evalúa impacto; requiere aprobación escrita para desplegar con la desviación registrada |
| Prueba media/baja falla | Se registra como incidencia con fecha compromiso |
| Diferencia respecto al baseline considerada aceptable | Debe documentarse como **cambio intencional** con la justificación y la aprobación |
| No se puede ejecutar una prueba | Se declara como limitación; **no cuenta como aprobada** |

### 5.1 Informe final de regresión (plantilla)

```
Fecha · Entorno · Versión PHP · Commit desplegado
Total de pruebas: 46
Aprobadas: n · Fallidas: n · No ejecutadas: n (con motivo)
Pruebas críticas aprobadas: n/22
Incidencias abiertas: <lista con ID, severidad y responsable>
Desviaciones aceptadas: <lista con justificación y aprobador>
Conclusión: APTO / NO APTO para despliegue
Firmas: QA · Responsable técnico · Responsable de negocio (si hay desviaciones)
```

---

## 6. Cobertura y límites de este plan de pruebas

**Cubre:** los 34 flujos inventariados (FUN-001 a FUN-034), las 11 rutas de seguridad críticas y los
14 flujos de correo.

**No cubre:**

- Rutas o archivos no inventariados (el inventario es la base; si aparece una ruta nueva, no está
  probada).
- Volumen y concurrencia reales (las pruebas de rendimiento son comparativas, no de carga).
- Compatibilidad con navegadores antiguos no listados (por ejemplo, Internet Explorer, ya no
  soportado por Bootstrap 3 de forma fiable).
- Pruebas de penetración por un tercero (recomendadas como paso posterior a la Fase F).
- Recuperación ante desastres completa (se prueba la restauración, no un escenario de pérdida total
  del proveedor).
