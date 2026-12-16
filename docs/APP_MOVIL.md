# App móvil

App **nativa** (no WebView) en [`mobile/`](../mobile): React Native + **Expo SDK 57**, Expo Router,
TypeScript, TanStack Query. Consume `/api/v1` ([API.md](API.md)); el backend Laravel es la
única fuente de verdad.

## Decisiones

| Tema | Decisión | Por qué |
|------|----------|---------|
| Framework | Expo (React Native) | JS/TS como el resto del proyecto; builds Android/iOS en la nube (EAS) sin Mac ni Android Studio locales |
| Navegación | Expo Router: pestañas (Inicio, Agenda, Gestión, Avisos, Yo) + pila; rutas autenticadas agrupadas en `(app)` | Rutas por archivo; toda pantalla nueva queda detrás del login |
| Datos | TanStack Query con caché persistida (AsyncStorage, 24 h) | Rápida con red lenta: muestra lo último y actualiza detrás |
| Sesión | Token en SecureStore (Keychain / Keystore); renovación automática < 7 días | No se guardan contraseñas |
| Offline | Solo **asistencia** tiene cola de escritura; el registro de pagos es idempotente (`client_uuid`) | Es lo que se hace en el aula; el resto es consulta (caché) y reintento seguro |
| Menú | Construido con `/me.modulos` | La app no decide permisos: muestra lo que el backend habilita |
| Partituras | Lectura, grilla para escribir, escucha del conjunto y por cuerda, PDF por la API | El pentagrama grabado (VexFlow) sigue en la web. La app escribe en grilla de semicorcheas y suena con los WAV de `/partituras/muestras` |
| Módulos de gestión | **Todos nativos** (ver [PARIDAD_MOBILE.md](PARIDAD_MOBILE.md)) | La app es un cliente administrativo completo |
| Archivos | Subida multipart nativa con progreso/cancelación; descarga a disco y menú de compartir; PDF con `expo-print` | No se cargan archivos enteros en memoria de JS |

## Pantallas

| Pantalla | Para quién | Qué hace |
|----------|-----------|----------|
| Login | todos | usuario/email + contraseña |
| Inicio | todos | tarjetas según funciones: *Mi cursada* (próxima clase, cuota del mes), *Clases de hoy* (tomar asistencia), *Finanzas del mes*, *Inventario* (escanear QR), *Próximos eventos*; selector de contexto; accesos a módulos |
| Asistencia | docentes / coordinación | lista de bloques (hoy primero) → planilla: tocar alterna presente/ausente, mantener apretado para tarde/justificado, **Todos presentes**, guardado parcial y corrección posterior |
| Agenda | todos | clases, eventos y shows de 2 semanas del alcance |
| Avisos | todos | bandeja de notificaciones, marcar leídas |
| Yo | todos | funciones con su origen, contexto, planillas pendientes de envío, cerrar sesión, **eliminar mi cuenta** |
| Mi cuenta | alumnos | saldo, becas, cuotas con estado; *Enviar comprobante* nativo (foto/PDF) y estado de los enviados |
| Gestión | según permisos | personas, profesores, alumnos, bloques, sedes, eventos, shows, cuotas, pagos, comprobantes, becas, gastos, facturación, compras, reportes, usuarios, auditoría, Villa Gesell, diseño, biblioteca |
| Alumnos | docentes / coordinación | búsqueda, ficha, llamar, estado de cuenta si tiene permiso |
| Inventario | encargados | buscar, **escanear QR**/código, ficha con historial, registrar movimiento/estado, alta |
| Partituras | todos | programa por año → lectura, escucha (conjunto, solo y mute por cuerda, tempo, metrónomo, conteo), PDF, videos. Quien administra: alta, grilla, guardar, publicar, PDF y baja |

UX: fondo negro y acento naranja del panel, objetivos táctiles ≥ 48 px, botones grandes en las
acciones principales, textos cortos, lectores de pantalla (roles y etiquetas accesibles).

## Offline

- **Consulta**: todas las pantallas muestran la última información guardada si no hay red.
- **Asistencia**: al guardar se encola (AsyncStorage) con `client_uuid` y `capturado_en`; se
  envía al instante o cuando vuelve la conexión (NetInfo). El servidor es idempotente por UUID
  y no pisa correcciones posteriores de otra persona (las informa como conflicto).
- Con señal, el inicio **precarga las planillas de las clases de hoy**: se puede tomar
  asistencia aunque en el aula no haya internet.
- Una planilla nueva del mismo bloque y fecha reemplaza a la pendiente anterior.
- Errores definitivos (permiso, validación) no se reintentan: se muestran en *Yo* para descartar.

## Notificaciones push

`expo-notifications` registra el token en `POST /dispositivos` tras el login. Requiere:

1. `projectId` de EAS (`npx eas-cli init` → `EAS_PROJECT_ID`).
2. Development build o build de tienda (Expo Go no recibe push remotos en Android).
3. En el backend: `EXPO_PUSH_ENABLED=true` (y opcional `EXPO_ACCESS_TOKEN`).

Sin eso, los avisos igual llegan a la bandeja interna.

## Configuración y variantes

| Variante | `APP_VARIANT` | Nombre | Paquete / bundle id |
|----------|---------------|--------|---------------------|
| development | `development` | Chilinga (dev) | `org.lachilinga.ito.dev` |
| staging | `staging` | Chilinga (staging) | `org.lachilinga.ito.staging` |
| production | `production` | Chilinga | `org.lachilinga.ito` |

- `app.config.ts`: nombre, ícono, splash, permisos (cámara; sin micrófono), plugins.
- `eas.json`: perfiles `development`, `staging` (APK interno), `preview` (APK instalable contra producción)
  y `production` (AAB para Play Store). Producción: `https://admin-chilingo.up.railway.app/api/v1`.
- Proyecto EAS: `@smansilla/chilinga` (`projectId` en `app.config.ts`). El keystore de Android lo guarda EAS.
- El identificador `org.lachilinga.ito` puede cambiarse **antes** de la primera publicación
  (después las tiendas no lo permiten).
- No hay credenciales en el repo: firmas y claves las guarda EAS.

## Desarrollo

```bash
cd mobile
cp .env.example .env.local        # EXPO_PUBLIC_API_URL
npm install
npm start                          # Expo Go (sin push) o development build
npm run typecheck && npm run lint && npm test
npm run doctor                     # expo-doctor
npm run export                     # bundle Android + iOS (valida que compile)
```

Backend local accesible desde el emulador Android: `php artisan serve --host=0.0.0.0` y
`EXPO_PUBLIC_API_URL=http://10.0.2.2:8000/api/v1`.

## Builds (requieren cuenta de Expo)

```bash
npx eas-cli login
npx eas-cli init                   # crea el proyecto y el projectId
npm run build:dev                  # development build
npm run build:staging              # APK para probar
npm run build:apk                  # APK contra producción (instalable directo)
npm run build:prod                 # AAB (Play Store) / IPA (App Store)
npx eas-cli submit --profile production
```

La cuenta de Apple Developer (USD 99/año) y la de Google Play (USD 25 una vez) son necesarias
para publicar; ninguna de estas acciones se ejecuta automáticamente.

## Eliminación de cuenta (Google Play)

Play exige que una app que permite crear cuentas deje eliminarlas desde la app y desde una URL
pública. Yo → **Eliminar mi cuenta** explica qué se borra y qué se conserva, pide la contraseña,
confirma con un diálogo destructivo y llama a `DELETE /api/v1/auth/cuenta`; después cierra la
sesión. En la web, la misma acción está en *Mi contraseña*. URL pública para la ficha de Play
Console (*Política de la app → Eliminación de datos*): `https://<dominio>/eliminar-cuenta`
(producción: `https://admin-chilingo.up.railway.app/eliminar-cuenta`). Detalle de qué se borra y
qué se conserva en `docs/API.md`.

## Sentry: subir los source maps (stack traces legibles)

Los perfiles de `eas.json` tienen `SENTRY_DISABLE_AUTO_UPLOAD=true`: el build no sube los
source maps ni los símbolos nativos, así que los errores de producción llegan con el stack
minificado. Para activarlo:

1. En Sentry, crear un *Organization Auth Token* (Settings → Auth Tokens) con permiso
   `project:releases` (y `org:read`).
2. Cargarlo como secreto en EAS (no en el repo ni en `eas.json`):
   ```bash
   npx eas-cli env:create --environment production --name SENTRY_AUTH_TOKEN --value <token> --visibility secret
   npx eas-cli env:create --environment production --name SENTRY_ORG --value <org-slug> --visibility plaintext
   npx eas-cli env:create --environment production --name SENTRY_PROJECT --value <project-slug> --visibility plaintext
   ```
   (repetir en `preview` si se quiere también en los APK de prueba). `SENTRY_ORG`/`SENTRY_PROJECT`
   los lee el plugin `@sentry/react-native/expo` cuando `app.config.ts` no los define.
3. Quitar `"SENTRY_DISABLE_AUTO_UPLOAD": "true"` del `env` del perfil `production` en
   `mobile/eas.json` (y de los demás perfiles donde se quiera subir).
4. Hacer un build nuevo y verificar en el log de EAS el paso de Sentry (*Uploading source maps*).
   Para las OTA, después de `eas update` subir los mapas con
   `npx sentry-expo-upload-sourcemaps dist` (ver la guía de Sentry para Expo/EAS Update).

Sin el token, dejar el flag: si se quita sin token, el build falla en el paso de subida.

## Actualizaciones OTA (`eas update`)

`eas update` **no** usa el `env` de los perfiles de `eas.json`: arma el bundle con las variables
de la PC (incluido `.env.local`) salvo que se le pase un entorno de EAS. Correlo siempre con
`--environment`:

```bash
npx eas-cli update --channel production --environment production --message "..."
npx eas-cli update --channel preview --environment production --message "..."
npx eas-cli update --channel staging --environment preview --message "..."   # el entorno donde esté la URL de staging
```

Para eso el entorno de EAS tiene que tener cargadas `EXPO_PUBLIC_API_URL` (https) y
`APP_VARIANT` (una sola vez; verificar con `npx eas-cli env:list --environment production`):

```bash
npx eas-cli env:create --environment production --name EXPO_PUBLIC_API_URL --value https://admin-chilingo.up.railway.app/api/v1 --visibility plaintext
npx eas-cli env:create --environment production --name APP_VARIANT --value production --visibility plaintext
```

Protección: en todo bundle de producción (`expo export`, que es lo que corre `eas update`, o el
bundle embebido de un build release) `app.config.ts` corta si `EXPO_PUBLIC_API_URL` no es
`https://…` o si `APP_VARIANT` es `development`. Así una OTA lanzada sin `--environment` desde
una PC con la IP local (`192.168.x`, `10.0.2.2`) falla en vez de dejar a todos los teléfonos
sin servidor. El desarrollo (`npm start`) no pasa por ese control; `npm run export` (solo para
validar que compila, no publica) y un release local contra la PC usan `ITO_PERMITIR_HTTP=1`.

## Verificado en este repositorio

- `tsc --noEmit` y `expo lint` sin errores.
- `expo-doctor`: 21/21 checks.
- `expo export` genera los bundles Hermes de Android e iOS.
- `expo prebuild --platform android` genera el proyecto nativo con el paquete y permisos correctos.
- No se compiló el binario nativo (no hay Android SDK / Xcode en el entorno): se hace con EAS.
