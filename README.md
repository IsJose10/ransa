# RANSA — panel web

## Páginas HTML y plantillas

La página estática `login.html` generada por Pug en la raíz se compila desde
`src/pug/pages/login.pug` y `src/pug/partials/content/login.html`. No edites
`login.html` directamente.

Edita la fuente Pug y regenera el HTML:

```sh
npm run dev       # Vite, Sass y Pug con recarga durante el desarrollo
npm run build:pug # Genera las páginas HTML
npm test          # Ejecuta las pruebas
```

## Dónde está el JavaScript

Los scripts compartidos se incluyen desde `src/pug/partials/footer-scripts.pug`.
El orden importa: las utilidades se cargan primero, y las capas RANSA después de
la conexión con el servidor y de las reglas de negocio.

El panel PHP usa Tailwind solo para algunas utilidades de layout. Sus clases llevan
el prefijo `tw-` para distinguirlas de Bootstrap, y no se incluye el reset global
de Tailwind. La fuente está en `src/tailwind.css`; la compilación genera
`css/tailwind.css`.

| Archivo | Responsabilidad |
| --- | --- |
| `js/vanilla-utils.js` | Ayudantes DOM globales (`$`, `$$`, eventos, clases, animaciones y `ready`). |
| `js/bootstrap5-init.js` | Activa tooltips y popovers de Bootstrap. |
| `js/main-vanilla.js` | Gráficos de los dashboards y comportamiento general de la plantilla: menú, panel lateral, temas, notificaciones, buscador de comandos y tablas. |
| `js/modern-plugins.js` | Contadores animados, barras de progreso modernas y visor de imágenes. |
| `js/layers/connection.js` | Peticiones HTTP y carga de fragmentos PHP/HTML en la vista. |
| `js/layers/logic.js` | Validaciones, normalización de búsquedas y preparación de datos; no manipula el DOM. |
| `js/layers/ui.js` | Presentación y acciones para roles, asociaciones, cambio de contraseña, filtros y navegación. |
| `js/layers/auth-ui.js` | Validación visual del login, mostrar/ocultar contraseña y mensajes de retorno. |
| `js/layers/legacy-bridges.js` | Mantiene los nombres globales que usan las páginas PHP antiguas. |
| `js/layers/response-ui.js` | Procesa mensajes y solicitudes de recarga declarados por las respuestas del servidor. |
| `js/pages/login-splash.js` | Redirige la pantalla de entrada `index.php` al login. |

`legacy-bridges.js` y `response-ui.js` se cargan en `contexto.php`, no en el pie de
página común. Los comportamientos propios de un ejemplo se encuentran junto a su
contenido en archivos `src/pug/partials/content/*.scripts.html` y se incluyen desde
la plantilla correspondiente.

## Flujo de JavaScript y llamadas del panel PHP

El panel PHP tiene una cadena de scripts independiente de las páginas Pug:

1. `contexto.php` carga `vanilla-utils.js`, Bootstrap y los scripts visuales.
2. `connection.js` se carga antes de `logic.js` y `ui.js`; así, la UI puede validar
   los datos y delegar las peticiones HTTP.
3. Las vistas PHP (`roles.php`, `roles_aplicaciones.php` y `apli_roles.php`) se
   insertan dentro de `#contenedor`. Los nombres globales usados por sus botones
   (`consultar`, `actualizar`, `insertar`, etc.) viven en `legacy-bridges.js`.
4. `RansaUI` construye la acción y el payload; `RansaLogic` valida o normaliza;
   `RansaConnection.loadFragment()` envía los parámetros como `POST` (FormData)
   por defecto, admite `GET` explícito o sin parámetros, inserta la respuesta y
   emite `ransa:fragment-loaded`.
5. `response-ui.js` lee las respuestas declarativas `data-ransa-server-response`,
   presenta el mensaje y, cuando se solicita, vuelve a cargar la vista o los menús.
   `RansaUI.bindLoadedView()` conecta controles de la vista recién insertada.

| Acción | Entrada | Lógica/UI | Endpoint PHP |
| --- | --- | --- | --- |
| Crear, modificar o eliminar roles | `roles.php` | `RansaUI.roles` | `roles_l.php` |
| Asignar aplicaciones a un rol | `roles_aplicaciones.php` | `RansaUI.roleApps` | `roles_aplicaciones_l.php` |
| Asignar roles a usuarios | `apli_roles.php` | `RansaUI.userRoles` | `apli_roles_l.php` |
| Crear usuarios | `usuarios.php` | `RansaUI.users` | `usuarios_l.php` |
| Login y validación visual | `login.html` | `auth-ui.js` + `RansaLogic` | `valida.php` |
| Colaboradores y dotación | `colaboradores_dotacion.html` | `RansaUI.colaboradores` + `RansaConnection.dotApi()` | `dotacion_api.php` |

`RansaConnection` también contiene llamadas directas para firmas (`guardar_firma.php`)
y los módulos de dotación (`dotacion_api.php`). Las reglas puras de roles, asociaciones,
autenticación, búsquedas y dotación están en `logic.js`; la manipulación de DOM y la
orquestación de eventos están en `ui.js`.

## Roles y aplicaciones

`rol_usuarios` asigna roles a personas y `rol_aplicaciones` asigna aplicaciones a
roles. Por eso, todos los usuarios que comparten un rol reciben las mismas
aplicaciones de ese rol. `usuario_aplicaciones` permite excepciones por usuario:
`permitido=0` bloquea una aplicación heredada, `permitido=1` concede una aplicación
personal y quitar la excepción restaura la herencia. Estas excepciones no modifican
`rol_aplicaciones`. Las migraciones `migrations/usuario_aplicaciones.sql`,
`migrations/dot_aplicaciones_independientes.sql` y `migrations/session_version.sql`
deben ejecutarse antes de desplegar este código en un entorno nuevo.

El módulo `usuarios.php` crea registros en la tabla existente, permite asignar un
rol inicial y requiere el rol `Administrador`. El acceso está en el menú de cuenta
y en la pantalla de asociación de usuarios a roles. Las contraseñas nuevas se
guardan con hash y el inicio de sesión solo acepta hashes; convierte las claves
heredadas mediante el procedimiento de consola descrito abajo antes del despliegue.

Antes de desplegar los controles de permisos, ejecuta una vez
`migrations/security_roles.sql`. La migración marca el rol Administrador existente
y crea el rol Aprobador de Dotación. Después, un administrador debe asignar este
último únicamente a quienes puedan resolver solicitudes y firmar actas. Los usuarios
que solicitan dotación necesitan además acceso efectivo a la aplicación.

Para habilitar actas firmadas, respalda la base de datos y verifica que el esquema
del módulo de dotación y `migrations/colaboradores_dotacion_firma.sql` ya estén
aplicados. Luego ejecuta una sola vez `migrations/firmas_integridad.sql` con un
cliente compatible con la instrucción `DELIMITER` (por ejemplo, el cliente MySQL).
Esta migración asocia cada firma con el aprobador, colaborador y vigencia, guarda
una instantánea y hash SHA-256 por acta y crea triggers que bloquean cambios o
eliminaciones posteriores. La imagen de firma también queda vinculada por su
propio hash y al contenido exacto aprobado. Las firmas históricas quedan sin
asociación y no se pueden reutilizar para nuevas actas. Las entregas históricas
con campos de firma heredados no se convierten automáticamente; el módulo las
bloquea para evitar re-firmarlas y requieren revisión manual.

Antes de desplegar la validación de contraseñas solo con hash, respalda la tabla
`usuarios`, ejecuta `php migrations/hash_legacy_passwords.php` para conocer cuántas
claves requieren conversión y, tras revisar el respaldo, repite el comando con
`--apply`. El script solo funciona por consola y no muestra las claves.

Ejecuta también una vez `migrations/login_attempts.sql` antes de habilitar el login
con bloqueo y `migrations/auditoria_seguridad.sql` para persistir los eventos de
auditoría. En producción, configura `RANSA_RATE_LIMIT_KEY` con al menos 32
caracteres aleatorios. El segundo factor local muestra el código solo en loopback;
en producción requiere `RANSA_MAIL_FROM` y el transporte de correo de PHP.

Las rutas web autentificadas requieren HTTPS en producción. `sesion.php` rechaza HTTP
(salvo desarrollo local en `localhost`/`127.0.0.1`/`::1` sin proxy ni `RANSA_APP_ENV=production`)
y configura cookies de sesión `HttpOnly`, `SameSite=Lax` y `Secure` bajo HTTPS, además
de un tiempo de inactividad de 30 minutos.

## Configuración de credenciales de base de datos

Fuera del desarrollo local, configura `RANSA_DB_USER` y `RANSA_DB_PASSWORD` en el
entorno del proceso PHP; no los guardes en el repositorio. Opcionalmente, define `RANSA_DB_HOST` y
`RANSA_DB_NAME` (por defecto, `localhost` y `demo`). Para trabajar en XAMPP desde
`localhost` o `127.0.0.1`, sin proxy y fuera de producción, la aplicación conserva
los valores locales históricos: usuario `root`, contraseña vacía y base `demo`.
No se activa desde consola ni desde otros equipos. Si tu base local usa otros valores,
o al desplegar, configura las variables en el entorno de Apache o PHP-FPM. En XAMPP
para Windows puedes agregarlas al `apache/conf/httpd.conf` de tu instalación:

La conexión ahora se configura desde `conexion_sin.php`; `bases_datos/usb_defglobales.inc`
es un archivo local ignorado por Git y ya no es necesario para ejecutar la aplicación.

```apache
SetEnv RANSA_APP_ENV production
SetEnv RANSA_DB_HOST localhost
SetEnv RANSA_DB_USER usuario_de_produccion
SetEnv RANSA_DB_PASSWORD cambiar_por_una_clave_segura
SetEnv RANSA_DB_NAME base_de_produccion
SetEnv RANSA_MAIL_FROM no-reply@tu-dominio
SetEnv RANSA_RATE_LIMIT_KEY "reemplazar-por-una-clave-aleatoria-de-64-caracteres"
```

La clave de limitación de producción debe ser aleatoria y tener al menos 32 caracteres;
puedes generarla con `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. En local,
el límite de intentos sigue activo y el código MFA se muestra en la página de
verificación solo por loopback. Establece siempre `RANSA_APP_ENV=production` en
producción. Para usar HTTP en desarrollo, abre el sistema como
`http://localhost/ransa` o `http://127.0.0.1/ransa`; el acceso por IP de red sigue
requiriendo HTTPS.

En Apache o PHP-FPM, configura estas variables en el entorno del servicio o del pool
y reinicia el servicio para que PHP las reciba. `SetEnv` en Apache solo aplica a las
peticiones web, no a comandos PHP ejecutados en consola. Si una credencial se
versionó alguna vez, trátala como comprometida: rótala en todos los entornos y
coordina una limpieza del historial con quienes usan el repositorio; cambiar la
visibilidad del repositorio no revoca copias o clones previos.
