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

## Clientes

La tabla `customers` relaciona las compras con los perfiles de los clientes. El
teléfono identifica al cliente y se guarda normalizado (solo dígitos, con `+`
opcional); el nombre es obligatorio para saber quién es.

| Método | Ruta | Descripción |
| --- | --- | --- |
| `GET` | `/api/customers` | Lista clientes. Acepta `phone`, `search` y `per_page`. |
| `GET` | `/api/customers/search` | Búsqueda para punto de venta. Requiere `phone` o `search`. |
| `POST` | `/api/customers` | Registra un cliente (`name` y `phone` obligatorios). |
| `GET` | `/api/customers/{id}` | Muestra un cliente. |
| `PUT/PATCH` | `/api/customers/{id}` | Actualiza un cliente. |
| `DELETE` | `/api/customers/{id}` | Elimina un cliente sin órdenes (con órdenes responde `409`). |
| `GET` | `/api/customers/{id}/benefits` | Saldo, totales e historial de beneficios del cliente. |

La búsqueda por teléfono ignora espacios y guiones, por lo que `55 1234 5678` y
`5512345678` se consideran el mismo cliente. Registrar un teléfono duplicado
responde `409`.

```bash
curl "http://localhost:8000/api/customers/search?phone=5512345678" \
  -H 'Accept: application/json'
```

## Órdenes

Las tablas `orders` y `order_items` guardan las ventas y su listado de
productos. Una orden puede relacionarse o no con un cliente: hay clientes que no
quieren dar su número.

Métodos de pago permitidos: `efectivo`, `tarjeta` y `transferencia`.

| Método | Ruta | Descripción |
| --- | --- | --- |
| `GET` | `/api/orders` | Lista órdenes. Filtros: `from`, `to`, `payment_method`, `customer_id`, `without_customer`, `per_page`. |
| `POST` | `/api/orders` | Registra una orden con su listado de productos. |
| `GET` | `/api/orders/{id}` | Muestra la orden con cliente, productos y cashback. |
| `DELETE` | `/api/orders/{id}` | Elimina la orden y el cashback que generó. |

```bash
curl -X POST http://localhost:8000/api/orders \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{
    "payment_method": "efectivo",
    "customer_phone": "55 1234 5678",
    "customer_name": "María López",
    "products": [
      {"product_id": 1, "quantity": 2},
      {"product_id": 2, "quantity": 1}
    ]
  }'
```

El cliente de la orden se resuelve en este orden:

1. `customer_id`: cliente existente.
2. `customer_phone`: si el teléfono ya está registrado se usa ese cliente.
3. `customer_phone` + `customer_name`: si el teléfono es nuevo se crea el cliente.
4. Sin `customer_id` ni `customer_phone`: la orden se guarda sin cliente.

Un teléfono nuevo sin `customer_name` responde `422` porque todo cliente necesita
nombre. Las órdenes sin cliente no generan cashback. El campo `folio` se genera
automáticamente con el formato `VTA-AAAAMMDD-000001`; el precio unitario se toma
del catálogo salvo que se envíe `unit_price`.

## Beneficios y cashback

Cada orden con cliente genera un movimiento de cashback equivalente al
porcentaje configurado en `CASHBACK_RATE` (5% por omisión) sobre el total de la
orden. El saldo del cliente es la suma de `cashback` y `ajuste` menos `canje`.

| Método | Ruta | Descripción |
| --- | --- | --- |
| `GET` | `/api/benefits` | Lista movimientos. Filtros: `customer_id`, `phone`, `type`, `from`, `to`, `per_page`. |
| `POST` | `/api/benefits` | Registra un movimiento (`cashback`, `canje` o `ajuste`). Requiere `customer_id` o `phone`. |
| `DELETE` | `/api/benefits/{id}` | Elimina un movimiento. |

Un `canje` mayor al saldo disponible responde `422` con el saldo actual.

## Reportes

Los reportes requieren sesión (`auth:api`) con rol `administrador` o `caja`; sin
token responden `401`.

| Método | Ruta | Descripción |
| --- | --- | --- |
| `GET` | `/api/reports/sales` | Reporte de ventas. Filtros: `from`, `to`, `payment_method`. |
| `GET` | `/api/reports/benefits` | Reporte de beneficios. Filtros: `from`, `to`, `customer_id`. |

`/api/reports/sales` devuelve:

- `summary`: `orders_count`, `revenue`, `average_ticket`, `orders_with_customer`,
  `orders_without_customer`, `revenue_with_customer`, `revenue_without_customer`.
- `by_payment_method`: órdenes e ingresos por `efectivo`, `tarjeta` y `transferencia`.
- `by_day`: órdenes e ingresos por día.
- `top_products`: 10 productos con más ingresos (`product_id`, `product_name`, `quantity`, `revenue`).
- `cashback`: movimientos y total de cashback generado en el rango.

`/api/reports/benefits` devuelve:

- `summary`: `movements_count`, `cashback_granted`, `adjustments`, `redeemed`,
  `net_benefits`, `customers_with_benefits`, `outstanding_balance`.
- `by_type`: movimientos y total por tipo (`cashback`, `canje`, `ajuste`).
- `customers`: por cliente con beneficios, `orders_count`, `orders_total`,
  `cashback_earned`, `adjustments_total`, `redeemed_total`, `benefit_balance` y
  `movements_count`. El saldo disponible considera todos los movimientos del
  cliente, no solo los del rango consultado.

```bash
curl "http://localhost:8000/api/reports/sales?from=2027-01-01&to=2027-01-31" \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer TU_ACCESS_TOKEN'
```

## Pruebas

```bash
php artisan test
```

La suite cubre login de ambos roles, credenciales inválidas, respuestas JSON sin encabezado `Accept`, roles, revocación al cerrar sesión, preflight CORS, CRUD del catálogo, clientes buscados por teléfono, órdenes con y sin cliente, cashback/canjes y los reportes de ventas y beneficios.
