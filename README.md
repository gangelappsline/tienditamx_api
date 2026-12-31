# TiendaDitamx API

API de Laravel 13 con autenticación mediante **Laravel Passport**, roles de usuario y configuración CORS para consumidores de la API.

## Requisitos

- PHP `^8.3`
- Composer
- SQLite o la base de datos que uses en tu entorno

## Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate

# Para SQLite:
touch database/database.sqlite

# Genera las claves OAuth (no se guardan en Git).
php artisan passport:keys

# Ejecuta las migraciones y crea los datos iniciales.
php artisan migrate --seed
```

El seeder crea un cliente de acceso personal de Passport si todavía no existe. Las claves `storage/oauth-private.key` y `storage/oauth-public.key` deben conservarse de forma privada y hacerse backup; no se deben subir al repositorio.

> Los usuarios de demostración tienen credenciales públicas. Cámbialas o elimina `UserSeeder` antes de usar la aplicación en producción.

## Usuarios de demostración

| Rol | Correo | Contraseña |
| --- | --- | --- |
| `administrador` | `admin@tienditamx.mx` | `admin123` |
| `caja` | `caja@tienditamx.mx` | `caja123` |

La columna `users.role` permite únicamente `administrador` y `caja`; el valor predeterminado para usuarios existentes es `caja`.

## Autenticación

### Iniciar sesión

```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@tienditamx.mx","password":"admin123"}'
```

La respuesta incluye `access_token`, `token_type`, `expires_in` y el usuario autenticado. El token personal caduca a las 8 horas.

### Consultar el usuario autenticado

```bash
curl http://localhost:8000/api/user \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer TU_ACCESS_TOKEN'
```

### Cerrar sesión

```bash
curl -X POST http://localhost:8000/api/auth/logout \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer TU_ACCESS_TOKEN'
```

El endpoint revoca el token usado en la petición. Las rutas protegidas deben usar `auth:api`.

## Roles

El middleware `role` recibe uno o varios roles permitidos:

```php
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:api', 'role:administrador'])->group(function () {
    // Rutas exclusivas para administradores.
});

Route::middleware(['auth:api', 'role:caja'])->group(function () {
    // Rutas disponibles para caja.
});
```

Un usuario autenticado con un rol no permitido recibe una respuesta `403`.

## CORS

`config/cors.php` aplica CORS a `api/*` y `oauth/*`:

- Permite cualquier origen de forma predeterminada (`CORS_ALLOWED_ORIGINS=*`).
- No permite credenciales ni cookies cross-origin (`supports_credentials=false`).
- La protección de las rutas depende de los tokens Bearer y de los middleware de autorización.

En producción conviene sustituir `*` por los dominios exactos de los sistemas que consumirán la API, por ejemplo:

```dotenv
CORS_ALLOWED_ORIGINS=https://app.ejemplo.com,https://panel.ejemplo.com
```

## Pruebas

```bash
php artisan test
```

La suite cubre login de ambos roles, credenciales inválidas, respuestas JSON sin encabezado `Accept`, roles, revocación al cerrar sesión y preflight CORS.
