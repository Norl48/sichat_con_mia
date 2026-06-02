# Despliegue de Sichat (beta)

Este paquete trae el código listo para desplegar. No incluye `node_modules`,
`vendor`, `.git` ni `.env` (eso se genera/llena en el servidor).

## Requisitos en el servidor
- PHP 8.1+ (extensiones de Laravel 10: pdo_mysql, mbstring, openssl…)
- MySQL 5.7+ / 8 (crea una base vacía, p. ej. `sichat`)
- Composer
- Node 18+ (solo para compilar el frontend)
- El puente Microsip accesible (URL_MICROSIP)

---

## 1) Backend (`Backend/`)

```bash
cd Backend
./setup.sh          # Linux/Mac
# en Windows/Laragon:  .\setup.ps1
```

La PRIMERA corrida crea el `.env` y se detiene para que lo edites
(DB, `APP_URL`, `JWT_KEY`, `WHATSAPP_*`, `URL_MICROSIP`/`TOKEN_MICROSIP`,
`licencia`/`clave_producto`/`hardware_id`, y `ADMIN_SEED_*`).
Vuelve a correr el script y queda listo: instala dependencias, genera
`APP_KEY`, corre migraciones (esquema + admin ID 1) y siembra los datos
base (`db:seed`, incluye los 7 días de `horarios` cerrados por default).

> No ejecutes `php artisan config:cache` (rompe la lectura de `.env` en runtime).

### Tareas en segundo plano
- Cron del scheduler:
  `* * * * * cd /ruta/Backend && php artisan schedule:run >> /dev/null 2>&1`
- Worker de colas: `php artisan queue:work --tries=3` (con supervisor/systemd)

### Webhooks
- WhatsApp → endpoint del backend (verify token = `WHATSAPP_VERIFY_TOKEN`)
- Mercado Pago → `https://TU-DOMINIO/webhook/mercadopago`

---

## 2) Frontend (`Frontend/`)

El frontend lee la URL del backend desde `.env.production`. **No edites
`src/env.js`** — cualquier cambio ahí se sobreescribe en cada build.

1. Crea `Frontend/.env.production` con la URL pública del backend (debe
   terminar en `/`):
   ```ini
   VITE_BASE_URL=https://api.tu-dominio.com/
   ```
2. Compila:
   ```bash
   cd Frontend
   npm install
   npm run build      # genera dist/
   ```
   Si olvidas el `.env.production` o pones una URL de localhost, el build
   **aborta** con mensaje claro (guardrail en `vite.config.js`).
3. Publica `dist/` en tu servidor web.

---

## 3) Topologías comunes en producción

### A) Backend en subdominio dedicado (recomendada)
```
sichat.tu-dominio.com         → docroot del frontend (dist/)
api.sichat.tu-dominio.com     → docroot del backend (Backend/public/)
```
- `VITE_BASE_URL=https://api.sichat.tu-dominio.com/`
- Backend FUERA del docroot del frontend (no expone `.env`).

### B) Backend en subcarpeta del frontend (vieja escuela)
```
sichat.tu-dominio.com         → docroot del frontend
sichat.tu-dominio.com/Backend/public/  → backend
```
- `VITE_BASE_URL=https://sichat.tu-dominio.com/Backend/public/`
- Asegúrate de bloquear el acceso a `Backend/` (excepto `Backend/public/`)
  vía `.htaccess` o config de Apache, o `.env` se filtra.

---

## 4) Primer ingreso y configuración en la app
1. Entra con el admin: email = `ADMIN_SEED_EMAIL`, password = `ADMIN_SEED_PASSWORD`.
2. **Cambia la contraseña** del admin (no se puede eliminar/desactivar; solo password).
3. **Configuración → Horarios**: edita los 7 días y dale GUARDAR (el seeder los
   dejó como "cerrado" por default).
4. **Configuración → Microsip**: cliente, almacén, sucursal, vendedor y artículo de envío.
5. **Configuración → Mercado Pago**: tokens (se guardan en BD).
6. **Números de WhatsApp**: registra el número Principal con su `phone_number_id`.
7. **FlowBuilder**: crea/activa al menos un flow con su trigger
   (keyword o first_contact). Si las keywords son varias, sepáralas como elementos
   del array, no como una sola cadena con comas.

---

## Checklist
- [ ] `Backend/.env` completo (sin `config:cache`)
- [ ] `setup` corrido (migraciones + seed + admin ID 1)
- [ ] cron de `schedule:run` + `queue:work` activos
- [ ] webhooks de WhatsApp y Mercado Pago apuntando al dominio
- [ ] `Frontend/.env.production` con `VITE_BASE_URL` de producción
- [ ] `npm run build` (no abortó por guardrail) y `dist/` publicado
- [ ] contraseña del admin cambiada
- [ ] horarios configurados desde el admin
- [ ] número de WhatsApp Principal registrado
- [ ] al menos un flow activo con trigger configurado correctamente
