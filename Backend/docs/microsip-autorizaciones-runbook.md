# Runbook — Módulo Autorizaciones Microsip

Fecha de creación: 2026-06-01  
Propósito: guía operativa para despliegue, mantenimiento y recuperación del módulo.

---

## Índice

1. [Variables de entorno](#1-variables-de-entorno)
2. [CRÍTICO — APP_KEY y contraseñas cifradas](#2-crítico--app_key-y-contraseñas-cifradas)
3. [Storage link y verificación de screenshots](#3-storage-link-y-verificación-de-screenshots)
4. [Scheduler — expiración automática](#4-scheduler--expiración-automática)
5. [Cola de trabajos (Jobs)](#5-cola-de-trabajos-jobs)
6. [HTTPS en producción](#6-https-en-producción)
7. [Primer despliegue — checklist](#7-primer-despliegue--checklist)
8. [Procedimientos de recuperación](#8-procedimientos-de-recuperación)

---

## 1. Variables de entorno

| Variable | Default | Descripción |
|---|---|---|
| `SICHAT_MICROSIP_API_KEY` | *(sin default — obligatoria)* | Clave que la app C# envía en `X-SICHAT-API-KEY`. Generar con `openssl rand -base64 32`. |
| `SICHAT_MICROSIP_EXPIRAN_MINUTOS` | `15` | Minutos antes de que una solicitud PENDIENTE sea marcada EXPIRADO. |
| `SICHAT_MICROSIP_MAX_SCREENSHOT_MB` | `5` | Tamaño máximo del screenshot en MB. |
| `APP_URL` | *(obligatoria)* | URL pública del servidor. Los screenshots se envían a WhatsApp usando esta URL. Si apunta a localhost, WhatsApp rechaza la imagen silenciosamente. |
| `APP_KEY` | *(generada por Laravel)* | **Ver sección 2.** Nunca regenerar sin seguir el procedimiento de respaldo. |

---

## 2. CRÍTICO — APP_KEY y contraseñas cifradas

### Por qué es crítico

El campo `microsip_authorizers.password_microsip_encrypted` se cifra con `Crypt::encryptString()`, que usa internamente la `APP_KEY` del archivo `.env`.

**Si `APP_KEY` cambia, todas las contraseñas almacenadas se vuelven irrecuperables.** No hay forma de descifrarlas con una clave distinta a la original. La consecuencia operativa es que ninguna autorización aprobada podrá devolver credenciales a la app C#.

### Cuándo ocurre esto inadvertidamente

- Ejecutar `php artisan key:generate` sin seguir este runbook.
- Copiar un `.env` de otro ambiente (staging → producción) que tenga diferente `APP_KEY`.
- Rotar credenciales del servidor por incidente de seguridad sin plan previo.

### Checklist de respaldo de APP_KEY

Ejecutar ANTES de cualquier rotación o tarea que modifique `.env`:

- [ ] 1. Exportar el valor actual: `grep APP_KEY .env` → guardar en gestor de secretos (Vault, LastPass, 1Password, etc.)
- [ ] 2. Verificar que el respaldo es legible: copiar el valor exportado y confirmar que empieza con `base64:`.
- [ ] 3. Guardar también una copia cifrada fuera del servidor (no en el mismo disco).
- [ ] 4. Documentar la fecha del respaldo.
- [ ] 5. Si se va a cambiar la clave, ejecutar primero el procedimiento de re-cifrado (sección 8.1) y confirmar que funciona en staging antes de producción.

### Regla de oro

> **Nunca ejecutar `php artisan key:generate` en producción** salvo que sea absolutamente necesario y se haya completado el procedimiento de re-cifrado.

---

## 3. Storage link y verificación de screenshots

### ¿Qué es el storage link?

Laravel guarda los screenshots en `storage/app/public/microsip_authorizations/`. Para que sean accesibles vía HTTP, necesita un symlink en `public/storage` → `storage/app/public`.

### Crear el storage link

```bash
php artisan storage:link
```

Solo se necesita ejecutar una vez por instalación. En re-despliegues no es necesario salvo que se recree el servidor.

### Verificar que el symlink existe

```bash
ls -la public/storage
# Debe mostrar: public/storage -> /ruta/absoluta/al/storage/app/public
```

En Windows (servidor IIS):
```powershell
Get-Item public\storage | Select-Object -ExpandProperty Target
```

### Verificar que un screenshot es accesible públicamente

Después de crear una solicitud con screenshot desde Postman:

1. Consultar en BD el `screenshot_path` de la solicitud:
   ```sql
   SELECT screenshot_path FROM microsip_authorization_requests ORDER BY id DESC LIMIT 1;
   ```
2. Construir la URL: `{APP_URL}/storage/{screenshot_path}`
3. Verificar con curl:
   ```bash
   curl -I "https://tu-dominio.com/storage/microsip_authorizations/YYYYMMDD_HHmmss_XXXXXXXX.png"
   # Debe devolver HTTP 200
   ```
4. Si devuelve 404: el symlink no existe o `APP_URL` es incorrecto.
5. Si devuelve 403: problema de permisos en `storage/app/public`.

### Permisos correctos

```bash
chmod -R 775 storage/
chmod -R 775 bootstrap/cache/
chown -R www-data:www-data storage/
```

### ¿Por qué es importante para WhatsApp?

Cuando SiChat envía un screenshot a WhatsApp via `sendImage($url)`, Meta descarga la imagen desde la URL pública. Si la URL retorna 404 o 403, Meta registra un error silencioso y el supervisor recibe el mensaje de botones sin imagen. El flujo de autorización sigue funcionando, pero el supervisor no puede ver la evidencia.

---

## 4. Scheduler — expiración automática

### Comando

```
microsip:expire-authorizations
```

Marca como EXPIRADO las solicitudes PENDIENTE con más de `SICHAT_MICROSIP_EXPIRAN_MINUTOS` minutos de antigüedad.

### Verificar que el scheduler está activo

```bash
crontab -l
```

Debe existir una línea similar a:
```
* * * * * cd /var/www/api.sichat.aplicacionesng.com.mx && php artisan schedule:run >> /dev/null 2>&1
```

Si no existe, agregarla con `crontab -e`.

### Ver próximas ejecuciones programadas

```bash
php artisan schedule:list
```

Buscar la línea `microsip:expire-authorizations` — debe aparecer con frecuencia `Every minute`.

### Prueba manual del comando

```bash
# Solo ver cuántas expirarían (sin cambiar nada)
php artisan microsip:expire-authorizations --dry-run

# Ejecutar de verdad
php artisan microsip:expire-authorizations
```

### Ver log de ejecuciones

```bash
tail -100 storage/logs/microsip-expire.log
```

### Ajustar el tiempo de expiración

En `.env`:
```
SICHAT_MICROSIP_EXPIRAN_MINUTOS=20
```
Luego `php artisan config:clear`.

**Nota:** cambiar este valor afecta solicitudes PENDIENTE futuras, no las ya expiradas.

---

## 5. Cola de trabajos (Jobs)

### Configuración actual

```
QUEUE_CONNECTION=sync
```

Con esta configuración, el Job `NotificarAutorizadoresMicrosipJob` se ejecuta **después de enviar la respuesta HTTP** gracias a `->afterResponse()`. El POST responde 201 inmediatamente; los envíos WhatsApp ocurren en el mismo proceso PHP pero después de que el cliente recibió la respuesta.

### Limitaciones del modo sync + afterResponse

- Si el proceso PHP es terminado externamente antes de que el Job ejecute, las notificaciones no se envían.
- No hay reintentos automáticos en modo sync.
- Los logs del Job aparecen en `storage/logs/laravel.log` igual que cualquier log de la aplicación.

### Verificar que el Job se ejecutó

```bash
grep "NotificarAutorizadoresMicrosipJob" storage/logs/laravel.log | tail -20
```

Líneas esperadas tras un POST exitoso:
```
[INFO] NotificarAutorizadoresMicrosipJob: iniciando envio WA {"solicitud_id":1}
[INFO] microsip_auth: notificacion WA enviada {"authorizer_id":1,"solicitud_id":1,"telefono":"526251234567"}
[INFO] NotificarAutorizadoresMicrosipJob: envio WA completado {"solicitud_id":1}
```

### Migrar a colas reales (cuando sea necesario)

Para habilitar reintentos automáticos y ejecución en worker independiente, cambiar en `.env`:

```
QUEUE_CONNECTION=database
```

Luego ejecutar:
```bash
php artisan queue:table
php artisan migrate
php artisan queue:work --tries=3 --backoff=30,60,120
```

El Job ya tiene configurados `$tries = 3` y `$backoff = [30, 60, 120]`. No requiere cambios de código.

---

## 6. HTTPS en producción

### Cómo funciona

El middleware `ForceHttpsMicrosip` verifica `app()->environment('production') && !$request->secure()`.

- Rutas web (`/microsip/*`): redirige a HTTPS con 301.
- Rutas API (`/api/microsip/autorizaciones/*`): devuelve JSON 403 con mensaje claro.
- En `local` y `staging`: transparente (no aplica).

### Verificar que APP_ENV está configurado correctamente

```bash
grep APP_ENV .env
# Producción: APP_ENV=production
# Staging: APP_ENV=staging
# Local: APP_ENV=local
```

### Verificar que el certificado TLS está vigente

```bash
echo | openssl s_client -connect tu-dominio.com:443 2>/dev/null | openssl x509 -noout -dates
```

Renovar con Certbot si expira en menos de 30 días:
```bash
certbot renew --dry-run
```

---

## 7. Primer despliegue — checklist

Ejecutar en orden después de cada despliegue inicial en un servidor nuevo:

```bash
# 1. Migraciones
php artisan migrate

# 2. Storage link
php artisan storage:link

# 3. Limpiar cachés
php artisan config:clear
php artisan cache:clear
php artisan route:clear

# 4. Verificar rutas del módulo
php artisan route:list --path=microsip

# 5. Verificar comando de expiración
php artisan microsip:expire-authorizations --dry-run

# 6. Verificar cron (ver sección 4)
crontab -l

# 7. Crear autorizador de prueba desde el panel
#    https://tu-dominio.com/microsip/authorizers/create

# 8. Prueba de API (ver colección Postman en plan de pruebas)
```

Después del despliegue, confirmar en `.env`:

- [ ] `APP_ENV=production`
- [ ] `APP_URL=https://tu-dominio.com` (con HTTPS, sin barra final)
- [ ] `SICHAT_MICROSIP_API_KEY` configurado con clave segura
- [ ] `APP_KEY` respaldado (ver sección 2)

---

## 8. Procedimientos de recuperación

### 8.1 APP_KEY cambió accidentalmente — re-cifrado de contraseñas

**Síntoma:** `GET /api/microsip/autorizaciones/{id}` devuelve HTTP 500 con "Error al recuperar las credenciales" para solicitudes autorizadas.

**Causa:** la `APP_KEY` en `.env` no coincide con la usada cuando se cifraron las contraseñas.

**Procedimiento:**

1. Verificar si tienes el valor original de `APP_KEY` en el gestor de secretos.
2. Si tienes el valor original:
   ```bash
   # Restaurar la APP_KEY original en .env
   # Verificar que el descifrado funciona
   php artisan tinker
   >>> Crypt::decryptString(\App\Models\Microsip\MicrosipAuthorizer::first()->password_microsip_encrypted)
   ```
3. Si el descifrado funciona → restaurar APP_KEY original y mantenerla.
4. Si NO tienes el valor original: las contraseñas son irrecuperables. Debes:
   - Identificar las contraseñas reales de los usuarios Microsip afectados (consultando directamente en Microsip).
   - Actualizar cada autorizador desde el panel web con la contraseña correcta.
   - El panel de edición permite escribir la nueva contraseña, que se re-cifrará con la APP_KEY actual.

### 8.2 Screenshots no visibles en WhatsApp

**Síntoma:** el supervisor recibe el mensaje de botones pero sin imagen previa.

**Diagnóstico:**
```bash
# Verificar symlink
ls -la public/storage

# Verificar acceso a un screenshot reciente
php artisan tinker
>>> \App\Models\Microsip\MicrosipAuthorizationRequest::latest()->first()->screenshot_path

# Luego probar la URL en el navegador:
# https://tu-dominio.com/storage/{screenshot_path}
```

**Solución:** ejecutar `php artisan storage:link` y verificar permisos (sección 3).

### 8.3 Solicitudes que nunca expiran

**Síntoma:** solicitudes PENDIENTE acumuladas en la bitácora sin expirar.

**Diagnóstico:**
```bash
# Verificar que el scheduler está corriendo
crontab -l | grep artisan

# Revisar el log de expiración
tail -50 storage/logs/microsip-expire.log

# Ejecutar manualmente para confirmar que funciona
php artisan microsip:expire-authorizations --dry-run
```

**Solución:** agregar o corregir la entrada de cron (sección 4).

### 8.4 WhatsApp no llega a ningún autorizador

**Diagnóstico:**
```bash
grep "microsip_auth" storage/logs/laravel.log | tail -30
```

Posibles causas y soluciones:

| Log encontrado | Causa | Solución |
|---|---|---|
| `no hay autorizadores activos` | No hay autorizadores activos en BD | Crear/activar al menos un autorizador |
| `fallo al enviar WA a autorizador` con `WhatsApp API error` | Token expirado o incorrecto | Actualizar token WhatsApp en BD/env |
| `fallo al enviar WA a autorizador` con `curl error` | Servidor sin acceso a internet | Verificar conectividad hacia graph.facebook.com |
| `screenshot base64 invalido` | Error de codificación en app C# | Revisar el encoding del screenshot en C# |

### 8.5 App C# recibe 403 en producción

**Causa probable:** la app C# hace la solicitud sin HTTPS (HTTP plano).

**Solución:** verificar que la URL configurada en la app C# comienza con `https://`, no `http://`.

**Verificación desde línea de comandos:**
```bash
curl -v -X POST http://tu-dominio.com/api/microsip/autorizaciones \
  -H "X-SICHAT-API-KEY: tu_clave"
# Debe devolver: {"success":false,"message":"Este endpoint requiere HTTPS..."}

curl -v -X POST https://tu-dominio.com/api/microsip/autorizaciones \
  -H "X-SICHAT-API-KEY: tu_clave"
# Debe devolver: 422 (validación de campos requeridos)
```
