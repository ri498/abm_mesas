# Diseño — Puntos 1 a 4

## Alcance

La consigna pedía explícitamente solo los puntos 3 y 4. Se terminaron
agregando también el 1 (ABM de mesas) y el 2 (registro/login) para poder
probar el sistema de punta a punta con usuarios reales (por ejemplo, dos
usuarios distintos compitiendo por la misma mesa) sin depender de datos
sembrados a mano. El foco de diseño — y donde está la mayor parte del
esfuerzo — sigue estando en los puntos 3 y 4; el 1 y el 2 son CRUD/auth
convencionales, sin reglas de negocio propias.

## Modelo de datos

- `mesas`: ubicación (A-D), número, capacidad.
- `reservas`: fecha, inicio/fin (datetime), cantidad de personas, ubicación
  asignada, usuario, estado.
- `reserva_mesa`: pivot N:N — hasta 3 mesas por reserva.

La ubicación se guarda tanto en `reservas.ubicacion` como, implícitamente,
en las mesas asignadas. Es una desnormalización deliberada: el listado del
punto 4 filtra y agrupa por ubicación constantemente, y tenerla en
`reservas` evita un JOIN extra solo para eso.

## Punto 3 — Reglas de negocio y dónde viven

| Regla | Dónde |
|---|---|
| Horario por día (L-V 10-24, Sáb 22-02, Dom 12-16) | `HorarioService` |
| Antelación mínima de 15' | `HorarioService` |
| Duración por defecto 2hs | `HorarioService::DURACION_DEFAULT_MINUTOS` |
| Ubicación "por orden" (A→B→C→D) | `ReservaService::UBICACIONES_EN_ORDEN` |
| Unión de hasta 3 mesas, misma ubicación | `ReservaService::mejorCombinacion` |
| Caché en memoria de disponibilidad por ubicación | `DisponibilidadCacheService` (Redis) |

### Asunciones (no estaban explícitas en el enunciado)

1. **"Se puede reservar hasta 15 minutos antes"** se interpretó como
   antelación *mínima*: no se puede reservar si faltan menos de 15' para el
   inicio. Es la lectura más natural para un sistema de reservas (evita que
   alguien reserve mientras ya está sentado en el salón).
2. **El fin de la reserva (inicio + 2hs) no puede exceder el cierre.** El
   enunciado solo define la ventana de *inicio*. Se decidió validar también
   el fin porque, si no, una reserva de las 23:00 un viernes terminaría
   01:00, mezclándose con la ventana especial del sábado — no tiene sentido
   operativo. Está aislado en `HorarioService::ventanaPara`, así que si el
   criterio real es otro, es un cambio de una función.
3. **"Listado... por ubicación y sección"**: el enunciado no vuelve a
   definir "sección" en ningún otro punto (solo aparece "Ubicación
   [A,B,C,D]" en el punto 1). Se asumió que son sinónimos y el listado
   agrupa por `ubicacion`. Si "sección" es un concepto propio (ej. una
   subdivisión dentro de cada ubicación), sería una columna nueva en
   `mesas` y un nivel extra de `GROUP BY` en la consulta del punto 4 — el
   query ya está escrito para que agregar esa columna sea directo.
4. **Elección de mesas dentro de una ubicación**: se prioriza (a) la menor
   cantidad de mesas posible y, a igualdad, (b) la que menos capacidad
   desperdicia. No estaba especificado, pero es el criterio que más se
   parece a cómo asignaría mesas un restaurante real.
5. **Máximo histórico vs. disponibilidad**: si `cantidad_personas` supera
   lo que entra uniendo 3 mesas en la mejor ubicación posible (sin importar
   disponibilidad), se devuelve un error distinto ("no entra nunca") al de
   "no hay lugar en este momento". Da un mensaje más útil al usuario.

## Concurrencia: caché vs. fuente de verdad

El caché de disponibilidad (Redis) guarda, por ubicación+fecha, los
intervalos ya ocupados por mesa. Se usa como **pre-filtro** para no pegarle
a la base en cada intento de ubicación/combinación. Pero la decisión final
de reservar:

1. Toma un lock pesimista (`lockForUpdate`, en orden estable de `id` para
   evitar deadlocks cruzados) sobre las mesas candidatas, dentro de una
   transacción.
2. Revalida el solapamiento **contra la base**, no contra el caché.
3. Si hubo una carrera (otra transacción reservó esas mesas justo antes),
   invalida el caché de esa ubicación y reintenta la búsqueda (hasta 2
   veces) con datos frescos.

Esto es intencional: si el caché fuera la fuente de verdad para decidir,
dos requests simultáneos podrían leer "libre" al mismo tiempo y pisarse la
reserva. El caché acelera la lectura; la escritura siempre se valida contra
la base.

## Punto 4 — Consulta optimizada

`ListadoReservasService::porRango()` resuelve todo con **una sola consulta
SQL** (`JOIN reservas → reserva_mesa → mesas`, agregando los números de
mesa con `GROUP_CONCAT`), en vez de traer las reservas y después consultar
las mesas de cada una (N+1) o depender del eager-loading de Eloquent (que
serían 2 consultas). El agrupamiento por ubicación se hace en PHP sobre el
resultado ya traído — no vuelve a tocar la base.

Índices agregados para esta consulta: `reservas(fecha, ubicacion)` y
`reserva_mesa(mesa_id)`.

**Cuidado con el SQL crudo**: `fecha` es `DATE` en MySQL (trunca la hora al
guardar) pero sqlite no tiene tipo `DATE` real y guarda el datetime completo,
así que `WHERE r.fecha = ?` funciona en MySQL y no en sqlite (hay que usar
`DATE(r.fecha)`). Del mismo modo, `GROUP_CONCAT(... ORDER BY ... SEPARATOR
',')` es sintaxis de MySQL y sqlite no la soporta; por eso el orden de los
números de mesa se resuelve en PHP después del `GROUP_CONCAT`. Como los tests
corren contra sqlite y dev/prod contra MySQL, un cambio probado solo a mano
contra MySQL puede romper en tests (o al revés) — conviene correr
`artisan test` después de tocar este archivo.

El endpoint recibe un rango (`?desde=&hasta=`, inclusivo en ambos extremos)
en vez de un solo día: en la práctica el admin quiere ver "la semana que
viene" (lo que el panel precarga: hoy y los 7 días siguientes), no ir día
por día. El filtro sigue siendo un rango sobre `fecha`,
así que el índice `reservas(fecha, ubicacion)` se usa igual. `?fecha=` se
mantiene como atajo de un día (`porFecha()` delega en `porRango()`) para no
romper los clientes/curl ya documentados.

## Punto 1 — ABM de Mesas

CRUD REST convencional (`MesaController`): `GET/POST /api/mesas`,
`GET/PUT/DELETE /api/mesas/{id}`. Reglas agregadas por sentido común, no
pedidas explícitamente:

- Número de mesa único *dentro de cada ubicación* (puede repetirse número
  entre ubicaciones distintas, ej. A1 y B1 son mesas diferentes).
- No se puede borrar una mesa con reservas confirmadas asociadas (422),
  para no perder trazabilidad ni romper reservas que unen esa mesa con
  otras.

## Panel de prueba (Bootstrap)

`resources/views/panel.blade.php`, servido en `/` (`routes/web.php`), es
una única vista con Bootstrap 5 (CDN) y JS plano (sin build step) que
consume `/api/*` con `fetch()`: login/registro, ABM de mesas, reservar y
listado por fecha. No es parte de ningún punto de la consigna — se agregó
solo para poder probar todo desde el navegador sin depender de curl o
Postman.

El formulario de reservar va de a pasos (cuántas personas → qué día → qué
horario), con un punto de disponibilidad en cada día y en cada horario. Eso
necesita saber dónde queda lugar *antes* de intentar la reserva, que es lo
que responde `GET /api/disponibilidad` (`DisponibilidadService`).

Dos decisiones de ese endpoint que vale la pena dejar escritas:

- **Es consultivo, no autoritativo.** Mira sin tomar locks; entre el punto
  verde y el POST puede entrar otro usuario y ocupar la mesa. La decisión
  sigue estando en `ReservaService`, con su transacción y su `lockForUpdate`.
  Mostrar disponibilidad no podía costar la garantía de que nadie se pise una
  reserva, así que el endpoint se agregó *al lado* de ese camino, no dentro.
- **No reusa el caché de Redis** (`DisponibilidadCacheService`), que está
  keyeado por ubicación+fecha. Un mes de calendario serían 120 claves (y 120
  consultas en frío), y ese keyeo por `fecha` no ve las reservas que cruzan la
  medianoche: una del sábado 23:00 queda archivada con fecha del sábado pero
  ocupa mesas hasta la 01:00 del domingo. `ReservaService` puede convivir con
  esa imprecisión porque revalida contra la base antes de escribir; un
  calendario que dibuja "libre" donde no lo hay no tiene esa red. Se resuelve
  con una sola consulta por rango, filtrando por solapamiento de
  `inicio`/`fin`, igual que el listado del punto 4.

Para responder "¿hay lugar?" no explora combinaciones de mesas: alcanza con la
suma de las 3 libres más grandes de cada ubicación
(`ReservaService::capacidadCombinable()`, compartida con el cálculo del
máximo). Si no llegan las 3 más grandes no llega ninguna combinación; si
llegan, esa misma ya es válida. Así el cálculo por slot es O(n log n) en vez
de recorrer cientos de combinaciones, y las dos respuestas no se pueden
desincronizar porque salen de la misma función.

## Punto 2 — Registro y login

`AuthController::register` / `login`, con Sanctum para tokens. Sin
verificación de email ni recuperación de contraseña (no estaba pedido).
El registro deja al usuario logueado (devuelve el token en la misma
respuesta), para no forzar un segundo request antes de poder reservar.

## Cosas que quedaron afuera a propósito (por alcance/tiempo)

- Cancelación de reservas (el modelo tiene `estado`, pero no hay endpoint).
- Roles/permisos (cualquier usuario autenticado puede administrar mesas;
  no había información sobre perfiles admin vs. cliente en la consigna).
- Rate limiting / throttling en los endpoints.
- Un job en background para expirar reservas vencidas (no hace falta para
  la consigna, que solo pide crear y listar).
