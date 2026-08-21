# abm_mesas

Sistema de reservas de mesas para un restaurante. Laravel + MySQL + Redis,
todo corriendo vía Docker: ABM de mesas, registro/login, motor de reservas
con reglas de horario/ubicación/concurrencia, y un listado optimizado de
reservas por fecha.

## Requisitos

- Docker y Docker Compose.
- Nada más — no hace falta PHP, Composer ni MySQL instalados localmente, el
  contenedor `web` ya trae todo (ver `Dockerfile`/`entrypoint.sh`).

## Descargar y correr en una máquina local

```bash
git clone <url-del-repo> abm_mesas
cd abm_mesas

# Credenciales de la base: copiar el ejemplo y poner valores propios
cp .env.example .env

docker compose up -d --build
```

Ese `.env` de la raíz es el único lugar donde viven las credenciales de
MySQL. No se commitea (está en `.gitignore`); `docker-compose.yml` lo lee
para levantar la base y `entrypoint.sh` propaga los mismos valores al
`.env` de Laravel (`src/.env`) la primera vez que arranca `web`. Si falta
alguna variable, `docker compose up` falla con el nombre de la que falta en
vez de arrancar una base a medio configurar.

MySQL solo aplica esas credenciales cuando **inicializa** el volumen
`mysql_data`. Si cambiás los valores con la base ya creada, hay que rehacer
el volumen (`docker compose down -v`, que borra los datos).

Esto levanta tres contenedores (definidos en `docker-compose.yml`):

| Servicio | Imagen/base | Puerto host | Rol |
|---|---|---|---|
| `web` | build local (PHP/Laravel) | `5555` → 80 | Sirve la app y la API |
| `db` | `mysql:8.0` | `3306` | Base de datos |
| `redis` | `redis:7-alpine` | `6379` | Caché de disponibilidad |

`entrypoint.sh` corre automáticamente `composer install`, genera la
`APP_KEY` si falta, y espera a que MySQL esté listo antes de arrancar
`php-fpm`. La carpeta `./src` está montada como volumen en
`/var/www/html`, así que los cambios de código se reflejan sin rebuildear
la imagen.

Una vez que los contenedores están arriba, correr las migraciones y cargar
los datos de prueba:

```bash
docker compose exec web php artisan migrate
docker compose exec web php artisan db:seed
```

El seed crea:
- Mesas de ejemplo en las 4 ubicaciones (`A`, `B`, `C`, `D`) — ver
  `MesaSeeder`.
- Dos usuarios: un admin y un usuario común (ver sección **Login** abajo).

La app queda disponible en **http://localhost:5555**.

Para correr los tests (usan sqlite en memoria, no tocan la base de MySQL):

```bash
docker compose exec web php artisan test
```

## Estructura del proyecto

```
abm_mesas/
├── Dockerfile              # imagen PHP/Laravel (web)
├── docker-compose.yml      # servicios web + db (MySQL) + redis
├── entrypoint.sh           # composer install, APP_KEY, espera a MySQL
├── DESIGN.md               # decisiones de diseño y asunciones
└── src/                    # proyecto Laravel estándar
    ├── app/
    │   ├── Http/
    │   │   ├── Controllers/Api/   # AuthController, MesaController, ReservaController
    │   │   ├── Middleware/        # EnsureUserIsAdmin
    │   │   └── Requests/          # validación de cada endpoint
    │   ├── Models/                # User, Mesa, Reserva
    │   ├── Policies/              # ReservaPolicy (dueño vs. ajena)
    │   ├── Services/
    │   │   ├── HorarioService.php            # ventana horaria + antelación mínima
    │   │   ├── ReservaService.php            # ubicación "por orden" + unión de mesas + locking
    │   │   ├── DisponibilidadCacheService.php # caché Redis de intervalos ocupados
    │   │   ├── DisponibilidadService.php     # "¿hay lugar?" por día/horario (para el panel)
    │   │   └── ListadoReservasService.php    # listado por rango de fechas en 1 query SQL
    │   └── Exceptions/            # ReservaInvalidaException -> 422
    ├── database/
    │   ├── migrations/            # mesas, reservas, reserva_mesa (pivot N:N)
    │   └── seeders/               # UserSeeder, MesaSeeder
    ├── resources/views/
    │   ├── panel.blade.php         # panel de prueba (Bootstrap + fetch)
    │   └── partials/selector-reserva.blade.php  # personas -> día -> horario
    ├── routes/
    │   ├── api.php                 # endpoints /api/*
    │   └── web.php                 # "/" sirve el panel
    └── tests/Feature/               # incluye los tests de concurrencia
```

## Cómo hacer login

Hay dos formas de probar la app: el **panel web** o **curl** directo contra
la API. En ambos casos el login (o registro) devuelve un token de Sanctum
que hay que mandar en cada request protegido.

### Usuarios de prueba (creados por el seed)

| Email | Password | Rol | Puede |
|---|---|---|---|
| `admin@abmmesas.test` | `password` | `admin` | ABM de mesas (punto 1) + listado global de reservas (punto 4), además de reservar |
| `demo@abmmesas.test` | `password` | `user` | Reservar y gestionar **sus propias** reservas |

También se puede crear un usuario nuevo por `/api/register` — queda con rol
`user` (no se puede auto-asignar `admin` desde el request).

### Desde el panel (http://localhost:5555)

1. Abrir http://localhost:5555.
2. Usar el formulario de **Login** con `demo@abmmesas.test` / `password`
   (o **Registro** para crear un usuario nuevo).
3. El panel guarda el token en `localStorage` y lo manda automáticamente en
   los siguientes `fetch()` contra `/api/*`.
4. Para reservar, la pestaña **Reservar** va de a pasos: primero cuántas
   personas, después el día (el calendario marca con un punto verde los que
   tienen lugar para esa cantidad, y deshabilita los llenos y los cerrados) y
   por último el horario. Los puntos salen de `GET /api/disponibilidad`.
5. Para probar el ABM de mesas o el listado global, loguearse con
   `admin@abmmesas.test` / `password`.
6. Para probar la condición de carrera entre dos usuarios reservando la
   misma mesa: abrir el panel en dos pestañas (una normal + una de
   incógnito, para no compartir `localStorage`), loguear un usuario
   distinto en cada una, e intentar la misma reserva desde ambas casi al
   mismo tiempo.

### Con curl

```bash
# Login (o /api/register con name/email/password para crear usuario)
curl -X POST http://localhost:5555/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"demo@abmmesas.test","password":"password"}'
# -> { "data": {...}, "token": "1|xxxxxxxx..." }

# Usar el token en cada request protegido
curl -X POST http://localhost:5555/api/reservas \
  -H "Authorization: Bearer 1|xxxxxxxx..." \
  -H "Content-Type: application/json" \
  -d '{"fecha":"2026-08-21","hora":"20:00","cantidad_personas":4}'
```

## Reglas de negocio y edge cases de las reservas

La reserva por defecto dura 2 horas y se asigna automáticamente a la
primera ubicación disponible en orden `A → B → C → D`, uniendo hasta 3
mesas de esa misma ubicación (ver `ReservaService` y `HorarioService`).

| Caso | Comportamiento | Respuesta |
|---|---|---|
| Horario fuera de atención (fuera de L-V 10-24, Sáb 22-02, Dom 12-16) | Rechazada | `422` — "Horario fuera de atención" |
| Reserva cuya hora de fin (inicio + 2hs) excede el cierre del día | Rechazada, aunque el inicio esté dentro de la ventana (ej. viernes 23:00) | `422` — "excede el horario de cierre" |
| Antelación menor a 15 minutos antes del inicio | Rechazada | `422` — "deben hacerse con al menos 15 minutos de anticipación" |
| Cantidad de personas mayor a lo que entra uniendo 3 mesas en la mejor ubicación posible | Rechazada de una ("nunca entra", sin intentar buscar disponibilidad) | `422` — "no puede cubrirse uniendo como máximo 3 mesas" |
| Cantidad de personas que sí entraría en teoría, pero no hay mesas libres en ese horario en ninguna ubicación | Rechazada ("no hay lugar ahora") | `422` — "No hay mesas disponibles... en ninguna ubicación" |
| Ubicación A llena mismo horario, pero B/C/D libres | Se reserva automáticamente en la primera ubicación con lugar (orden A→B→C→D) | `201` |
| Dos requests simultáneos compiten por la(s) misma(s) mesa(s) | Locking pesimista (`lockForUpdate`, orden estable por `id`) + revalidación contra la base dentro de una transacción; el perdedor invalida el caché de esa ubicación y reintenta la búsqueda (hasta 2 veces) con datos frescos | Uno gana (`201`); el otro obtiene otra ubicación/mesas o, si no queda nada, `422` |
| Editar una reserva propia con datos nuevos que fallan (horario/disponibilidad) | La reserva original queda intacta (todo corre en una transacción: cancela + reintenta reservar; si falla, se revierte) | `422`, sin tocar la reserva vieja |
| Editar o cancelar una reserva de **otro** usuario | Rechazada por `ReservaPolicy` | `403` |
| Borrar una mesa con reservas confirmadas asociadas | Rechazada, para no perder trazabilidad ni romper reservas que la incluyen | `422` |
| Número de mesa repetido dentro de la misma ubicación (ej. dos "A1") | Rechazado por validación | `422` |
| Mismo número de mesa en ubicaciones distintas (ej. A1 y B1) | Permitido — son mesas distintas | `201`/`200` |

### Consultar disponibilidad antes de reservar

`GET /api/disponibilidad` responde, para un rango de fechas y una cantidad de
personas, qué días y qué horarios tienen lugar. Es lo que usa el panel para
pintar el calendario; no estaba en la consigna.

```bash
curl -H "Authorization: Bearer 1|xxxxxxxx..." \
  "http://localhost:5555/api/disponibilidad?fecha=2026-08-21&cantidad_personas=4"
# -> { "data": { "2026-08-21": { "estado": "disponible",
#                                "horarios": [ {"hora":"12:30","disponible":true}, ... ] } } }
```

`estado` es `disponible`, `lleno` (abre, pero no queda lugar para esa
cantidad) o `cerrado` (no hay ningún horario válido ese día). Acepta
`?desde=&hasta=` para un rango (máx. 62 días) y `?excepto_reserva=<id>` para
ignorar una reserva propia como ocupante, que es lo que necesita el modal de
edición para que su horario actual no se vea siempre lleno.

Es **consultivo**: mira sin tomar locks, así que entre la respuesta y el POST
puede entrar otro usuario. La decisión final la sigue tomando
`POST /api/reservas` con su transacción.

Ver [DESIGN.md](DESIGN.md) para el detalle de las asunciones detrás de cada
regla y dónde vive cada pieza en el código.
