# Despliegue (Railway y general)

**Guía completa de ejecución (local, Docker, Railway):** ver **[EJECUCION.md](EJECUCION.md)**.

> **Noviembre 2026:** servidor FrankenPHP, servicios web/scheduler/worker, logs a stderr, Sentry,
> copia cifrada de backups en S3/R2 y heartbeats → **[DEPLOY_RAILWAY.md](DEPLOY_RAILWAY.md)** (checklist del dueño).
> Restaurar y volver atrás → **[ROLLBACK.md](ROLLBACK.md)**. Lo que sigue y lo contradiga quedó desactualizado.

## Plataforma multirrol (septiembre 2026) — checklist de deploy

La infraestructura en Railway **no cambia** (mismo `Dockerfile`, mismo `start.sh`, misma base MySQL).

1. **Backup de la base** antes del deploy (Railway → MySQL → Backups, o `mysqldump --single-transaction`).
2. Deploy normal. `start.sh`:
   - `php artisan migrate --force` → crea personas, asignaciones, auditoría, becas, tokens, etc.
     y ejecuta el backfill (ver [MIGRACIONES.md](MIGRACIONES.md));
   - `php artisan chilinga:permisos:sync` → catálogo de permisos y roles.
3. `start.sh` también corre `chilinga:diagnose` (queda en los logs del deploy; `CHILINGA_DIAGNOSE=0` lo omite).
4. Los usuarios que eran **admin/dirección** quedan como **superadministradores** (mismos privilegios).
   Si no hubiera ninguno: `railway run php artisan chilinga:superadmin <usuario> --force`.
5. Revisar en **Configuración › Usuarios y permisos** que cada persona tenga sus funciones
   (contadores, tesorería, encargados: se asignan ahí con su alcance).

### Variables nuevas

| Variable | Default | |
|----------|---------|-|
| `SANCTUM_TOKEN_MINUTOS` | `43200` (30 días) | vencimiento de los tokens de la app |
| `PROGRAMA_EDICION_PUBLICA` | `false` | `false`: editar toques y partituras exige el permiso `partituras.edit` (profesores, coordinación, dirección) y el autor queda con el nombre de la cuenta; `true`: cualquier cuenta edita (comportamiento histórico) |
| `ACTIVAR_FORMULARIO_PUBLICO_COMPROBANTES` | `true` | formulario sin cuenta `/pagar-cuota/comprobante` (busca por DNI y muestra solo iniciales, con trampa para robots y límite de 5 búsquedas por minuto). Con `false` queda cerrado y manda a entrar con la cuenta (la app y la web ya cubren el flujo) |
| `REGISTRO_REQUIERE_CODIGO` | `false` | valor inicial: el registro de alumnos pide el código de alta que genera la escuela desde la ficha. Se cambia sin redeploy en Configuración > Cuentas de alumnos |
| `CSP_ESTRICTA` | `false` | cabecera Content-Security-Policy. Con `false` se aplica la mínima (`frame-ancestors 'self'; object-src 'none'; base-uri 'self'`) y la completa (scripts, estilos, fuentes, videos de YouTube/Vimeo, mapas) va como `Content-Security-Policy-Report-Only`: el navegador avisa en la consola sin bloquear. Cuando la consola esté limpia en producción, poner `true` para aplicarla |
| `EXPO_PUSH_ENABLED` | `false` | envío de push a la app vía Expo |
| `EXPO_ACCESS_TOKEN` | — | opcional, si el proyecto de Expo exige token para push |
| `SCHEDULER_ENABLED` | `1` | scheduler dentro del contenedor (`0` en réplicas adicionales) |
| `CHILINGA_DIAGNOSE` | `1` | diagnóstico de datos en cada arranque |

### Scheduler (cron)

Además de los resúmenes existentes, el scheduler corre:

| Comando | Cuándo |
|---------|--------|
| `chilinga:avisos cuotas-vencidas` | todos los días 11:00 |
| `chilinga:avisos eventos` | todos los días 18:00 (eventos del día siguiente) |
| `chilinga:avisos ausencias` | todos los días 10:00 (alumnos con 3+ faltas seguidas sin aviso → su docente) |
| `chilinga:respaldo` | todos los días 03:30 (backup de la base, ver abajo) |
| `chilinga:mercadopago:conciliar` | cada 30 minutos (pagos de Mercado Pago cuyo aviso no llegó) |

Mientras no exista el servicio `scheduler`, el web levanta `php artisan schedule:work` en segundo plano
(`SCHEDULER_EN_WEB=1`). Al crear el servicio scheduler, `SCHEDULER_EN_WEB=0` en el web
(ver [DEPLOY_RAILWAY.md](DEPLOY_RAILWAY.md)). Los avisos son idempotentes: correrlos de más no duplica.

### Colas

`QUEUE_CONNECTION=database`. Las notificaciones son síncronas, pero la transcripción de audio
(`TranscribirAudio`) se encola: con `TRANSCRIPTOR_URL` definida el servicio `worker` es obligatorio
(`railway.worker.toml`, ver DEPLOY_RAILWAY.md §7). `chilinga:diagnose` avisa si hay trabajos esperando
más de 10 minutos.

### API y app

- La API vive en el mismo servicio: `https://<dominio>/api/v1` ([API.md](API.md)).
- La app móvil **no** se despliega en Railway: se compila con EAS ([APP_MOVIL.md](APP_MOVIL.md)).
  `mobile/` está excluido de la imagen Docker (`.dockerignore`).
- Configurar en `mobile/eas.json` la `EXPO_PUBLIC_API_URL` de producción (dominio de Railway).

### Diseño (OpenDesign)

El editor del módulo Diseño es [OpenDesign](https://github.com/clawnify/OpenDesign) (MIT),
integrado en `resources/opendesign` con backend Laravel. `npm run build` compila el panel y
luego el editor (`public/opendesign`). Ver `resources/opendesign/NOTICE.md`.

El editor se instala con `npm ci`, que exige que `resources/opendesign/package-lock.json` coincida con
el npm de la imagen (Node 20 → npm 10). Si se cambia una dependencia, regenerá el lock con esa versión,
no con el npm local:

```bash
docker run --rm -v "$PWD/resources/opendesign:/w" -w /w node:20 npm install --package-lock-only
```

### Storage

Sin cambios: comprobantes y archivos en `storage/app` (usar volumen persistente o S3 como hasta ahora).

### Backups de la base

`chilinga:respaldo` vuelca la base completa (estructura + datos) en SQL comprimido, sin
`mysqldump`, en el disco persistente: `respaldos/chilinga-AAAAMMDD-HHMMSS.sql.gz`. Guarda los
últimos 14 (`--conservar=N` para cambiarlo). **Estado del sistema** avisa si no hay backup o si
el último tiene más de 36 h, y el administrador puede descargar el último desde ahí.

Con `RESPALDO_DISCO_EXTERNO` + `RESPALDO_CLAVE` cada backup sube además una copia cifrada a S3/R2
(últimas 30). `php artisan chilinga:respaldo:probar [--externo]` lo restaura en una base temporal para
comprobar que sirve. Detalle y restauración: [ROLLBACK.md](ROLLBACK.md).

Restaurar (en una base vacía o sobre la actual, reemplaza las tablas):

```bash
gunzip -c chilinga-AAAAMMDD-HHMMSS.sql.gz | mysql -h HOST -P PUERTO -u USUARIO -p NOMBRE_BASE
```

## Salud

- Laravel: `GET /up`
- App + DB: `GET /salud` (JSON; 503 si no hay conexión a la base)

## Migraciones (automáticas en Railway)

`start.sh web` ejecuta `php artisan migrate --force`. **Si falla, el contenedor no arranca** y Railway
mantiene el deploy anterior (antes arrancaba igual con el esquema a medias).

## Configuración general ya aplicada

- **TrustProxies**: la app confía en proxies (Railway/HTTPS).
- **Sesión segura**: en `APP_ENV=production` la cookie de sesión solo se envía por HTTPS.
- **Timezone**: `America/Argentina/Buenos_Aires` (configurable con `APP_TIMEZONE`).
- **MySQL**: soporte para variables `DB_*` o `MYSQLHOST`, `MYSQLDATABASE`, etc. del plugin MySQL.

## Variables de entorno en Railway

Usar las de `env.railway.example`: `APP_ENV`, `APP_DEBUG=false`, `APP_URL`, `APP_KEY`, `DB_*`, `SESSION_SECURE_COOKIE=true`, etc.

## Comandos de despliegue

En el build o en el primer deploy (Railway puede ejecutar comandos de release):

```bash
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
```

(Opcional) Usuarios de ejemplo:

```bash
php artisan db:seed --class=UsersSeeder
```

## Archivos subidos (comprobantes PDF)

Los PDF de pagos se guardan en `storage/app/public/pagos`. Es necesario:

1. Ejecutar `php artisan storage:link` para que `public/storage` apunte a `storage/app/public`.
2. En Railway el disco es efímero: los archivos se pierden al redeploy. Para conservarlos hace falta un disco persistente o un servicio como S3 (configurar disco `s3` en `config/filesystems.php` y variable `FILESYSTEM_DISK=s3`).

## Docker

Build y ejecución local (con MySQL en otro contenedor o en host):

```bash
docker build -t chilinga-admin .
docker run --rm -p 8080:8080 -e APP_KEY=base64:xxx -e DB_HOST=host.docker.internal -e DB_DATABASE=chilinga_admin -e DB_USERNAME=root -e DB_PASSWORD=xxx chilinga-admin
```

El `start.sh` espera a MySQL, migra (si falla, sale con error), cachea config/rutas/vistas y arranca
FrankenPHP en el puerto `PORT` (por defecto 8080). Ver [DEPLOY_RAILWAY.md](DEPLOY_RAILWAY.md).

## Error "Table 'railway.sessions' doesn't exist"

Si la app devuelve 500 y en los logs aparece que la tabla `sessions` no existe, es porque **las migraciones no se ejecutaron** en la base de Railway (la tabla `sessions` se crea en la primera migración).

**Solución 1 (recomendada):** Ejecutar las migraciones en Railway:
```bash
railway run php artisan migrate --force
```
Con eso se crean `users`, `sessions`, y el resto de tablas.

**Solución 2 (mientras tanto):** La app usa por defecto el driver de sesión **file** (no base de datos). Así la app puede arrancar aunque la tabla `sessions` no exista. Si en tu `.env` tenés `SESSION_DRIVER=database`, quitá esa variable o cambiá a `SESSION_DRIVER=file` hasta haber ejecutado las migraciones. Con sesiones en archivo el login y el resto funcionan; las sesiones se guardan en `storage/framework/sessions` (en Railway ese disco puede ser efímero).

## Checklist antes de producción

- [ ] `APP_DEBUG=false`
- [ ] `APP_ENV=production`
- [ ] `APP_URL` con la URL real (HTTPS)
- [ ] `APP_KEY` generada y fija
- [ ] `DB_*` o variables MySQL del plugin correctas
- [ ] `SESSION_SECURE_COOKIE=true` (o dejar que lo ponga la app en producción)
- [ ] Migraciones ejecutadas
- [ ] `storage:link` ejecutado si se usan comprobantes en disco local
