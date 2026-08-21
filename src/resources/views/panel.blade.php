<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>abm_mesas — Panel</title>
    {{-- Tema claro/oscuro: se resuelve acá, antes de pintar nada, para no
         mostrar un flash blanco al entrar con el tema oscuro elegido. Es el
         único lugar donde se decide cuál es el tema inicial; el script de
         abajo lo lee de vuelta de este mismo atributo. --}}
    <script>
        const TEMA_STORAGE_KEY = 'tema'; // a propósito fuera de clearSession(): es del dispositivo, no de la sesión
        document.documentElement.dataset.bsTheme =
            localStorage.getItem(TEMA_STORAGE_KEY)
            || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    {{-- Chart.js por CDN, igual que Bootstrap: sin build step ni npm install. --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    {{-- Tempus Dominus (datepicker) + Bootstrap Icons para sus flechas: TD
         viene configurado para Font Awesome y acá no lo usamos. --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@eonasdan/tempus-dominus@6.9.4/dist/css/tempus-dominus.min.css">
    <style>
        /* Variables de Bootstrap, no colores fijos: se dan vuelta solas con
           data-bs-theme. El fondo del body es un tono más que el de las cards
           (--bs-body-bg) en los dos temas, para que las cards se despeguen. */
        body { background-color: var(--bs-tertiary-bg); }
        .tab-pane { padding-top: 1.25rem; }
        #alertas { position: fixed; top: 1rem; right: 1rem; z-index: 1080; width: 360px; }
        .badge-estado-cancelada { text-decoration: line-through; opacity: .6; }
        th[data-sort] { cursor: pointer; user-select: none; white-space: nowrap; }
        th[data-sort]::after { content: ' ⇅'; opacity: .3; font-size: .85em; }
        th[data-sort].orden-asc::after { content: ' ▲'; opacity: 1; }
        th[data-sort].orden-desc::after { content: ' ▼'; opacity: 1; }
        .barra-filtros { background-color: var(--bs-tertiary-bg); }

        /* ---- selector de reserva (personas -> día -> horario) ---- */
        .paso-reserva + .paso-reserva { margin-top: 1.5rem; }

        /* Fila de números: scroll horizontal sin barra a la vista (para eso
           están las flechas de al lado). */
        .fila-personas { display: flex; gap: .5rem; overflow-x: auto; scroll-behavior: smooth;
                         scrollbar-width: none; padding: .15rem; }
        .fila-personas::-webkit-scrollbar { display: none; }
        .btn-persona { flex: 0 0 auto; width: 3rem; height: 3rem; border-radius: 50%;
                       display: flex; align-items: center; justify-content: center; }

        .calendario { max-width: 26rem; }
        .calendario-grilla { display: grid; grid-template-columns: repeat(7, 1fr); gap: .15rem; }
        .calendario-dia { position: relative; padding: .45rem 0 1rem; border: 1px solid transparent;
                          border-radius: .5rem; background: none; color: inherit; font-size: .95rem; }
        .calendario-dia:enabled:hover { background-color: var(--bs-tertiary-bg); }
        .calendario-dia:disabled { color: var(--bs-secondary-color); opacity: .65; }
        .calendario-dia.seleccionado { border-color: var(--bs-primary); font-weight: 600; }

        /* El puntito de disponibilidad, tanto en el día como en el horario. */
        .punto { display: inline-block; width: .4rem; height: .4rem; border-radius: 50%;
                 vertical-align: middle; }
        .punto-disponible { background-color: var(--bs-success); }
        .punto-lleno { background-color: var(--bs-secondary-color); }
        .calendario-dia .punto { position: absolute; left: 50%; bottom: .35rem; transform: translateX(-50%); }

        .chips-horarios { display: flex; flex-wrap: wrap; gap: .5rem; }
        .btn-horario { position: relative; min-width: 5.5rem; }
        .btn-horario .punto { position: absolute; top: .3rem; right: .3rem; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container">
        <span class="navbar-brand mb-0 h1">abm_mesas</span>
        <div class="d-flex align-items-center text-white">
            <span id="usuarioActual" class="me-3 small"></span>
            <button id="btnLogout" class="btn btn-sm btn-outline-light d-none me-2">Salir</button>
            {{-- Último del grupo a propósito: es lo único que está siempre,
                 así no se mueve de lugar cuando aparece/desaparece "Salir". --}}
            <button id="btnTema" class="btn btn-sm btn-outline-light" type="button">
                <i id="btnTemaIcono" class="bi"></i>
            </button>
        </div>
    </div>
</nav>

<div id="alertas"></div>

<div class="container">

    {{-- ================= AUTH ================= --}}
    <div id="authSection" class="row justify-content-center">
        <div class="col-md-5">
            <div class="card mb-4">
                <div class="card-header">Iniciar sesión</div>
                <div class="card-body">
                    <form id="formLogin">
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" id="loginEmail" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Contraseña</label>
                            <input type="password" id="loginPassword" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Ingresar</button>
                    </form>
                    <div class="form-text mt-2">
                        Demo sembrados: <code>admin@abmmesas.test</code> (admin) /
                        <code>demo@abmmesas.test</code> (usuario normal), contraseña <code>password</code>.
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-5">
            <div class="card mb-4">
                <div class="card-header">Registrarse</div>
                <div class="card-body">
                    <form id="formRegistro">
                        <div class="mb-3">
                            <label class="form-label">Nombre</label>
                            <input type="text" id="regName" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" id="regEmail" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Contraseña</label>
                            <input type="password" id="regPassword" class="form-control" minlength="8" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirmar contraseña</label>
                            <input type="password" id="regPasswordConfirm" class="form-control" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Crear cuenta</button>
                    </form>
                    <div class="form-text mt-2">
                        Los usuarios que se registran acá son siempre cuentas normales
                        (pueden reservar, editar y cancelar sus propias reservas). El
                        rol de administrador (ABM de mesas, listado global) se asigna
                        aparte, no se puede elegir desde el registro.
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ================= APP ================= --}}
    <div id="appSection" class="d-none">
        <ul class="nav nav-tabs" id="tabs" role="tablist">
            <li class="nav-item d-none" id="navMesas" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-mesas" type="button">Mesas (ABM)</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-reservar" type="button">Reservar</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-mis-reservas" type="button">Mis reservas</button>
            </li>
            <li class="nav-item d-none" id="navListado" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-listado" type="button">Listado por fecha</button>
            </li>
        </ul>

        <div class="tab-content">

            {{-- ---- MESAS (solo admin) ---- --}}
            <div class="tab-pane fade" id="tab-mesas">
                <div class="row">
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">Nueva mesa</div>
                            <div class="card-body">
                                <form id="formNuevaMesa">
                                    <div class="mb-3">
                                        <label class="form-label">Ubicación</label>
                                        <select id="nuevaMesaUbicacion" class="form-select" required>
                                            <option value="A">A</option>
                                            <option value="B">B</option>
                                            <option value="C">C</option>
                                            <option value="D">D</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Número</label>
                                        <input type="number" id="nuevaMesaNumero" class="form-control" min="1" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Capacidad</label>
                                        <input type="number" id="nuevaMesaCapacidad" class="form-control" min="1" required>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100">Agregar mesa</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                Mesas
                                <button class="btn btn-sm btn-outline-secondary" onclick="cargarMesas()">Refrescar</button>
                            </div>
                            <div class="barra-filtros border-bottom p-2">
                                <div class="row g-2">
                                    <div class="col-sm-5">
                                        <input type="search" id="filtroMesasTexto" class="form-control form-control-sm"
                                               placeholder="Buscar (número, capacidad…)">
                                    </div>
                                    <div class="col-sm-4">
                                        <select id="filtroMesasUbicacion" class="form-select form-select-sm">
                                            <option value="">Todas las ubicaciones</option>
                                            <option value="A">Ubicación A</option>
                                            <option value="B">Ubicación B</option>
                                            <option value="C">Ubicación C</option>
                                            <option value="D">Ubicación D</option>
                                        </select>
                                    </div>
                                    <div class="col-sm-3 d-grid">
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                onclick="limpiarFiltrosMesas()">Limpiar</button>
                                    </div>
                                </div>
                            </div>
                            <table class="table table-striped mb-0">
                                <thead id="cabeceraMesas">
                                    <tr>
                                        <th data-sort="ubicacion">Ubicación</th>
                                        <th data-sort="numero">Número</th>
                                        <th data-sort="capacidad">Capacidad</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="tablaMesas"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ---- RESERVAR ---- --}}
            <div class="tab-pane fade show active" id="tab-reservar">
                <div class="row justify-content-center">
                    <div class="col-md-7">
                        <div class="card">
                            <div class="card-header">Configurá tu reserva</div>
                            <div class="card-body">
                                <form id="formReserva">
                                    @include('partials.selector-reserva', ['prefijo' => 'reserva'])
                                    {{-- Aparece recién cuando hay horario elegido: hasta entonces
                                         no hay nada que mandar. --}}
                                    <button type="submit" class="btn btn-primary w-100 mt-4 d-none"
                                            id="reservaEnviar">Reservar</button>
                                </form>
                                <div class="form-text mt-3">
                                    Recordá las reglas: L-V 10 a 24hs, sábado 22 a 2hs, domingo 12 a 16hs,
                                    con al menos 15 minutos de anticipación. La ubicación y las mesas las
                                    asigna el sistema automáticamente.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ---- MIS RESERVAS ---- --}}
            <div class="tab-pane fade" id="tab-mis-reservas">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        Mis reservas
                        <button class="btn btn-sm btn-outline-secondary" onclick="cargarMisReservas()">Refrescar</button>
                    </div>
                    <div class="barra-filtros border-bottom p-2">
                        <div class="row g-2">
                            <div class="col-sm-4">
                                <input type="search" id="filtroMisReservasTexto" class="form-control form-control-sm"
                                       placeholder="Buscar (fecha, hora, mesa…)">
                            </div>
                            <div class="col-sm-3">
                                <select id="filtroMisReservasUbicacion" class="form-select form-select-sm">
                                    <option value="">Todas las ubicaciones</option>
                                    <option value="A">Ubicación A</option>
                                    <option value="B">Ubicación B</option>
                                    <option value="C">Ubicación C</option>
                                    <option value="D">Ubicación D</option>
                                </select>
                            </div>
                            <div class="col-sm-3">
                                <select id="filtroMisReservasEstado" class="form-select form-select-sm">
                                    <option value="">Todos los estados</option>
                                    <option value="confirmada">Confirmadas</option>
                                    <option value="cancelada">Canceladas</option>
                                </select>
                            </div>
                            <div class="col-sm-2 d-grid">
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        onclick="limpiarFiltrosMisReservas()">Limpiar</button>
                            </div>
                        </div>
                    </div>
                    <table class="table table-striped mb-0">
                        <thead id="cabeceraMisReservas">
                            <tr>
                                <th data-sort="fecha">Fecha</th>
                                <th data-sort="inicio">Inicio</th>
                                <th data-sort="fin">Fin</th>
                                <th data-sort="cantidad_personas">Personas</th>
                                <th data-sort="ubicacion">Ubicación</th>
                                <th data-sort="mesas">N.º de mesa(s)</th>
                                <th data-sort="estado">Estado</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="tablaMisReservas"></tbody>
                    </table>
                </div>
            </div>

            {{-- ---- LISTADO (solo admin) ---- --}}
            <div class="tab-pane fade" id="tab-listado">
                <form id="formListado" class="row g-2 align-items-end mb-3">
                    <div class="col-auto">
                        <label class="form-label">Desde</label>
                        <input type="text" id="listadoDesde" class="form-control" required
                               autocomplete="off" placeholder="dd/mm/aaaa">
                    </div>
                    <div class="col-auto">
                        <label class="form-label">Hasta</label>
                        <input type="text" id="listadoHasta" class="form-control" required
                               autocomplete="off" placeholder="dd/mm/aaaa">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Buscar</button>
                    </div>
                    <div class="col-auto">
                        <label class="form-label">Filtrar</label>
                        <input type="search" id="filtroListadoTexto" class="form-control"
                               placeholder="Usuario, email, mesa…">
                    </div>
                    <div class="col-auto">
                        <label class="form-label">Ubicación</label>
                        <select id="filtroListadoUbicacion" class="form-select">
                            <option value="">Todas</option>
                            <option value="A">A</option>
                            <option value="B">B</option>
                            <option value="C">C</option>
                            <option value="D">D</option>
                        </select>
                    </div>
                </form>
                <div class="card mb-3">
                    <div class="card-header fw-bold">
                        Reservas por día
                        <span class="fw-normal text-muted" id="graficoListadoSubtitulo"></span>
                    </div>
                    <div class="card-body">
                        {{-- Alto fijo en el contenedor: sin esto, un canvas
                             responsive dentro de un tab-pane oculto arranca en
                             0px y después crece en cada resize. --}}
                        <div style="position: relative; height: 260px;">
                            <canvas id="graficoListado"></canvas>
                        </div>
                    </div>
                </div>
                <div id="resultadoListado"></div>
            </div>

        </div>
    </div>

</div>

{{-- ================= MODAL EDITAR MESA ================= --}}
<div class="modal fade" id="modalEditarMesa" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formEditarMesa">
                <div class="modal-header">
                    <h5 class="modal-title">Editar mesa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Ubicación</label>
                        <select id="editMesaUbicacion" class="form-select" required>
                            <option value="A">A</option>
                            <option value="B">B</option>
                            <option value="C">C</option>
                            <option value="D">D</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Número</label>
                        <input type="number" id="editMesaNumero" class="form-control" min="1" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Capacidad</label>
                        <input type="number" id="editMesaCapacidad" class="form-control" min="1" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ================= MODAL EDITAR RESERVA ================= --}}
<div class="modal fade" id="modalEditarReserva" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formEditarReserva">
                <div class="modal-header">
                    <h5 class="modal-title">Editar reserva</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    @include('partials.selector-reserva', ['prefijo' => 'editReserva'])
                    <div class="form-text mt-3">
                        La disponibilidad que se ve acá ignora esta misma reserva, así que
                        su horario actual sigue estando libre. Se revalidan todas las reglas
                        con los datos nuevos; la ubicación y las mesas pueden cambiar.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ================= MODAL DE CONFIRMACIÓN (genérico) ================= --}}
{{-- Reemplaza al confirm() nativo del navegador: uno solo para todas las
     acciones destructivas, configurado desde confirmar() en JS. --}}
<div class="modal fade" id="modalConfirmar" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmarTitulo">Confirmar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="confirmarTexto"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"
                        id="confirmarCancelar">Cancelar</button>
                <button type="button" class="btn btn-danger" id="confirmarAceptar">Aceptar</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
{{-- Popper suelto: el bundle de Bootstrap lo trae adentro pero no lo expone
     como global, y Tempus Dominus lo necesita. Tiene que ir ANTES que TD. --}}
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@eonasdan/tempus-dominus@6.9.4/dist/js/tempus-dominus.min.js"></script>
<script>
const API = '/api';

// ---------- sesión ----------

function getToken() { return localStorage.getItem('token'); }
function setToken(t) { localStorage.setItem('token', t); }
// Cerrar sesión borra las tres claves, no sólo el token: si quedara
// `userRole`, `esAdmin()` seguiría diciendo "admin" con la sesión ya cerrada.
function clearSession() {
    ['token', 'userEmail', 'userRole'].forEach(k => localStorage.removeItem(k));
}
function getUserEmail() { return localStorage.getItem('userEmail') || ''; }
function setUserEmail(e) { localStorage.setItem('userEmail', e); }
function getUserRole() { return localStorage.getItem('userRole') || 'user'; }
function setUserRole(r) { localStorage.setItem('userRole', r); }
function esAdmin() { return getUserRole() === 'admin'; }

// ---------- helper de fetch ----------

async function api(path, options = {}) {
    const headers = Object.assign({
        'Content-Type': 'application/json',
        'Accept': 'application/json',
    }, options.headers || {});

    const token = getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;

    const res = await fetch(API + path, { ...options, headers });
    const contentType = res.headers.get('content-type') || '';
    const data = contentType.includes('application/json') ? await res.json() : null;

    if (!res.ok) {
        if (res.status === 401) {
            clearSession();
            actualizarEstadoAuth();
        }
        const err = new Error(data && data.message ? data.message : `Error ${res.status}`);
        err.data = data;
        err.status = res.status;
        throw err;
    }

    return data;
}

function mensajeError(err) {
    if (err.data && err.data.errors) {
        return Object.values(err.data.errors).flat().join(' ');
    }
    return err.message || 'Ocurrió un error inesperado.';
}

function mostrarAlerta(tipo, texto) {
    const cont = document.getElementById('alertas');
    const div = document.createElement('div');
    div.className = `alert alert-${tipo} alert-dismissible fade show shadow-sm`;
    div.setAttribute('role', 'alert');
    div.innerHTML = `${texto}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;
    cont.appendChild(div);
    setTimeout(() => div.remove(), 6000);
}

// ---------- confirmación (modal de Bootstrap, no confirm() nativo) ----------
//
// Devuelve una Promise<boolean> para poder usarla igual que el confirm() que
// reemplaza: `if (!await confirmar({...})) return;`. Se resuelve en `false`
// si el modal se cierra por cualquier vía que no sea el botón de aceptar
// (Cancelar, la X, Escape o el click afuera), así que el `hidden.bs.modal`
// es el único punto donde se resuelve: el click en aceptar sólo marca la
// respuesta y esconde el modal.
function confirmar({ titulo = 'Confirmar', texto, aceptar = 'Aceptar', cancelar = 'Cancelar', tipo = 'danger' }) {
    const el = document.getElementById('modalConfirmar');
    const btn = document.getElementById('confirmarAceptar');
    document.getElementById('confirmarTitulo').textContent = titulo;
    document.getElementById('confirmarTexto').textContent = texto;
    document.getElementById('confirmarCancelar').textContent = cancelar;
    btn.textContent = aceptar;
    btn.className = `btn btn-${tipo}`;

    const modal = bootstrap.Modal.getOrCreateInstance(el);
    return new Promise((resolve) => {
        let aceptado = false;
        const alAceptar = () => { aceptado = true; modal.hide(); };
        btn.addEventListener('click', alAceptar);
        el.addEventListener('hidden.bs.modal', () => {
            btn.removeEventListener('click', alAceptar);
            resolve(aceptado);
        }, { once: true });
        modal.show();
    });
}

// ---------- orden y filtrado de tablas (solo UI, en memoria) ----------
//
// Las tres tablas del panel siguen el mismo patrón: la respuesta de la API se
// guarda tal cual en una variable y el render aplica filtro + orden sobre esa
// copia. Así ordenar o filtrar no vuelve a pegarle a la API.

function compararValores(a, b) {
    if (typeof a === 'number' && typeof b === 'number') return a - b;
    return String(a ?? '').localeCompare(String(b ?? ''), 'es', { numeric: true, sensitivity: 'base' });
}

// `campos` mapea nombre de columna -> función que extrae el valor ordenable.
function ordenarItems(items, orden, campos) {
    if (!orden.campo || !campos[orden.campo]) return items;
    const valor = campos[orden.campo];
    const signo = orden.dir === 'desc' ? -1 : 1;
    return [...items].sort((a, b) => compararValores(valor(a), valor(b)) * signo);
}

function coincideTexto(item, texto, camposTexto) {
    const q = texto.trim().toLowerCase();
    if (!q) return true;
    return camposTexto(item).toLowerCase().includes(q);
}

// Marca la flechita en el <th> activo y limpia el resto.
function pintarCabecera(thead, orden) {
    thead.querySelectorAll('th[data-sort]').forEach(th => {
        th.classList.toggle('orden-asc', th.dataset.sort === orden.campo && orden.dir === 'asc');
        th.classList.toggle('orden-desc', th.dataset.sort === orden.campo && orden.dir === 'desc');
    });
}

// Click en un <th data-sort>: primer click asc, segundo desc, tercero sin orden.
function alternarOrden(orden, campo) {
    if (orden.campo !== campo) {
        orden.campo = campo;
        orden.dir = 'asc';
    } else if (orden.dir === 'asc') {
        orden.dir = 'desc';
    } else {
        orden.campo = null;
        orden.dir = 'asc';
    }
}

// Delegación: sirve tanto para las cabeceras fijas como para las que el
// listado genera dinámicamente por ubicación.
function conectarOrden(contenedor, orden, render) {
    contenedor.addEventListener('click', (e) => {
        const th = e.target.closest('th[data-sort]');
        if (!th || !contenedor.contains(th)) return;
        alternarOrden(orden, th.dataset.sort);
        render();
    });
}

function conectarFiltros(ids, render) {
    ids.forEach(id => {
        const el = document.getElementById(id);
        el.addEventListener('input', render);
        el.addEventListener('change', render);
    });
}

function filaVacia(colspan, texto) {
    return `<tr><td colspan="${colspan}" class="text-muted">${texto}</td></tr>`;
}

// ==== inicio formato de fechas ====
// Capa de presentación nada más: formato argentino (dd/mm/yyyy) para mostrar.
// Adentro (API, orden, `<input type="date">`) todo sigue siendo ISO, que
// además ordena bien alfabéticamente — por eso CAMPOS_RESERVA no se toca.
//
// A propósito NO pasa por `new Date()`: son strings que ya vienen en la hora
// de pared del restaurante, y parsearlas las reinterpretaría en la zona del
// navegador, corriendo el día (el mismo bug que motivó ahoraEnElRestaurante).
// Manipular el string es exacto y no depende de la zona.
//
// Si no matchea el formato esperado se devuelve el valor tal cual, para que
// un cambio en la API se note en pantalla en vez de mostrar una celda vacía.

function formatearFecha(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso ?? ''));
    return m ? `${m[3]}/${m[2]}/${m[1]}` : String(iso ?? '');
}

function formatearFechaHora(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(iso ?? ''));
    return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : formatearFecha(iso);
}
// ==== fin formato de fechas ====

// ==== inicio conversión ISO <-> Date ====
// Puente entre el panel (que habla ISO en todos lados: API, hoyISO(), límites
// del rango) y Tempus Dominus (que trabaja con objetos DateTime).
//
// Las dos funciones usan getters/constructor LOCALES a propósito. Nada de
// `toISOString()` ni `new Date('YYYY-MM-DD')`: los dos pasan por UTC y corren
// el día en cualquier navegador que no esté en Greenwich. Es el mismo motivo
// por el que existe ahoraEnElRestaurante().

function fechaAISO(fecha) {
    if (!fecha || Number.isNaN(fecha.getTime())) return '';
    return `${fecha.getFullYear()}-${String(fecha.getMonth() + 1).padStart(2, '0')}-${String(fecha.getDate()).padStart(2, '0')}`;
}

function isoAFecha(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso ?? ''));
    return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
}
// ==== fin conversión ISO <-> Date ====

// ---------- pickers de fecha (Tempus Dominus) ----------
//
// TD muestra dd/mm/yyyy, pero su input guarda ESE texto, no ISO: setValue()
// escribe vía formatInput(). Como el resto del panel habla ISO, los pickers
// se usan siempre a través de estos helpers y **nadie lee `.value` directo**
// de estos cuatro campos.

const pickersFecha = new Map();

function crearPickerFecha(id) {
    const picker = new tempusDominus.TempusDominus(document.getElementById(id), {
        localization: {
            locale: 'es',
            format: 'dd/MM/yyyy',
            startOfTheWeek: 1, // en Argentina la semana arranca el lunes
        },
        display: {
            components: { clock: false }, // sólo fecha: la hora es el <select>
            theme: temaActual(), // el calendario es un popup propio de TD, no lo alcanza data-bs-theme
            buttons: { today: true, clear: true, close: true },
            // TD viene apuntando a Font Awesome; acá se usan Bootstrap Icons.
            icons: {
                type: 'icons',
                time: 'bi bi-clock', date: 'bi bi-calendar',
                up: 'bi bi-arrow-up', down: 'bi bi-arrow-down',
                previous: 'bi bi-chevron-left', next: 'bi bi-chevron-right',
                today: 'bi bi-calendar-check', clear: 'bi bi-trash', close: 'bi bi-x',
            },
        },
        useCurrent: false,      // no prellenar con hoy al abrir
        allowInputToggle: true, // click en el input abre el calendario
    });

    pickersFecha.set(id, picker);
    return picker;
}

function fechaISO(id) {
    const picker = pickersFecha.get(id);
    return picker ? fechaAISO(picker.dates.lastPicked) : '';
}

function setFechaISO(id, iso) {
    const picker = pickersFecha.get(id);
    if (!picker) return;

    const fecha = isoAFecha(iso);
    if (fecha === null) {
        picker.clear();
        return;
    }
    picker.dates.setValue(tempusDominus.DateTime.convert(fecha));
}

// Equivalente a los `min`/`max` que tenía el <input type="date">. Se pasan
// siempre los dos: `undefined` limpia el límite que no aplique.
function setLimitesFecha(id, { min, max } = {}) {
    const picker = pickersFecha.get(id);
    if (!picker) return;

    const aDateTime = (iso) => {
        const fecha = isoAFecha(iso);
        return fecha === null ? undefined : tempusDominus.DateTime.convert(fecha);
    };

    picker.updateOptions({ restrictions: { minDate: aDateTime(min), maxDate: aDateTime(max) } });
}

// TD emite `change.td` como CustomEvent nativo (no dispara el `change` común).
function alCambiarFecha(id, cb) {
    document.getElementById(id).addEventListener('change.td', () => cb(fechaISO(id)));
}

// ---------- estado general ----------

// Ocultar el <li> de un tab no lo desactiva: su `.tab-pane` sigue con
// `.active .show` y a la vista. Si el admin estaba parado en "Listado" y se
// desloguea, el usuario que entra después sigue viendo ese pane (con las
// reservas y el gráfico del admin) hasta que recarga con F5. Por eso, al
// cambiar de sesión, hay que devolver el foco a un tab que este usuario sí
// tenga permitido ver.
function asegurarTabVisible() {
    const activo = document.querySelector('#tabs .nav-link.active');
    if (activo && !activo.closest('.nav-item').classList.contains('d-none')) return;

    const primeroVisible = document.querySelector('#tabs .nav-item:not(.d-none) .nav-link');
    if (primeroVisible) bootstrap.Tab.getOrCreateInstance(primeroVisible).show();
}

// Los datos viven en memoria (mesasData/listadoData/...) y lo ya renderizado
// vive en el DOM: ninguna de las dos cosas se va sola al desloguearse. Se
// vacían explícitamente para no filtrarle a la sesión siguiente los datos de
// la anterior.
function limpiarDatosDeAdmin() {
    mesasData = [];
    listadoData = null;
    listadoRango = null;
    document.getElementById('tablaMesas').innerHTML = '';
    document.getElementById('resultadoListado').innerHTML = '';
    document.getElementById('graficoListadoSubtitulo').textContent = '';
    graficoListado?.destroy(); // sin esto Chart.js deja el canvas dibujado
    graficoListado = null;
}

function limpiarDatosDeUsuario() {
    misReservasData = [];
    document.getElementById('tablaMisReservas').innerHTML = '';
    // El selector guarda en memoria la selección a medio hacer y la
    // disponibilidad ya consultada: sin esto, el usuario que entra después
    // encuentra el recorrido del anterior a mitad de camino.
    selectorReserva.reiniciar();
}

function actualizarEstadoAuth() {
    const logueado = !!getToken();
    document.getElementById('authSection').classList.toggle('d-none', logueado);
    document.getElementById('appSection').classList.toggle('d-none', !logueado);
    document.getElementById('btnLogout').classList.toggle('d-none', !logueado);

    const admin = esAdmin();
    document.getElementById('navMesas').classList.toggle('d-none', !logueado || !admin);
    document.getElementById('navListado').classList.toggle('d-none', !logueado || !admin);
    document.getElementById('usuarioActual').textContent = logueado
        ? `${getUserEmail()}${admin ? ' (admin)' : ''}`
        : '';

    // Se purga antes de cargar: si el que entra es admin, lo que sigue vuelve
    // a llenar todo con sus propios datos.
    if (!logueado || !admin) limpiarDatosDeAdmin();
    if (!logueado) limpiarDatosDeUsuario();
    asegurarTabVisible();

    if (logueado) {
        if (admin) {
            cargarMesas();
            // El listado arranca cargado con el rango por defecto (los
            // próximos 7 días) en vez de esperar a que el admin toque "Buscar".
            cargarListado();
        }
        cargarMisReservas();
    }
}

document.getElementById('formLogin').addEventListener('submit', async (e) => {
    e.preventDefault();
    const email = document.getElementById('loginEmail').value;
    const password = document.getElementById('loginPassword').value;
    try {
        const data = await api('/login', { method: 'POST', body: JSON.stringify({ email, password }) });
        setToken(data.token);
        setUserEmail(data.data.email);
        setUserRole(data.data.role);
        mostrarAlerta('success', 'Sesión iniciada.');
        actualizarEstadoAuth();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
});

document.getElementById('formRegistro').addEventListener('submit', async (e) => {
    e.preventDefault();
    const name = document.getElementById('regName').value;
    const email = document.getElementById('regEmail').value;
    const password = document.getElementById('regPassword').value;
    const password_confirmation = document.getElementById('regPasswordConfirm').value;
    try {
        const data = await api('/register', {
            method: 'POST',
            body: JSON.stringify({ name, email, password, password_confirmation }),
        });
        setToken(data.token);
        setUserEmail(data.data.email);
        setUserRole(data.data.role);
        mostrarAlerta('success', 'Usuario registrado.');
        actualizarEstadoAuth();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
});

document.getElementById('btnLogout').addEventListener('click', () => {
    clearSession();
    actualizarEstadoAuth();
});

// ---------- mesas (punto 1, solo admin) ----------

let mesasData = [];
const ordenMesas = { campo: 'ubicacion', dir: 'asc' };

const CAMPOS_MESAS = {
    ubicacion: m => m.ubicacion,
    numero: m => m.numero,
    capacidad: m => m.capacidad,
};

async function cargarMesas() {
    try {
        const { data } = await api('/mesas');
        mesasData = data;
        renderMesas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
}

function renderMesas() {
    const texto = document.getElementById('filtroMesasTexto').value;
    const ubicacion = document.getElementById('filtroMesasUbicacion').value;

    const visibles = ordenarItems(
        mesasData.filter(m =>
            (!ubicacion || m.ubicacion === ubicacion) &&
            coincideTexto(m, texto, m2 => `${m2.ubicacion} ${m2.numero} ${m2.capacidad}`)
        ),
        ordenMesas,
        CAMPOS_MESAS
    );

    pintarCabecera(document.getElementById('cabeceraMesas'), ordenMesas);

    const tbody = document.getElementById('tablaMesas');
    if (visibles.length === 0) {
        tbody.innerHTML = filaVacia(4, mesasData.length === 0
            ? 'Todavía no hay mesas cargadas.'
            : 'Ninguna mesa coincide con el filtro.');
        return;
    }

    tbody.innerHTML = visibles.map(mesa => `
        <tr>
            <td>${mesa.ubicacion}</td>
            <td>${mesa.numero}</td>
            <td>${mesa.capacidad}</td>
            <td class="text-end">
                <button class="btn btn-sm btn-outline-secondary me-1"
                    onclick='abrirEdicionMesa(${JSON.stringify(mesa)})'>Editar</button>
                <button class="btn btn-sm btn-outline-danger" onclick="borrarMesa(${mesa.id})">Borrar</button>
            </td>
        </tr>`).join('');
}

function limpiarFiltrosMesas() {
    document.getElementById('filtroMesasTexto').value = '';
    document.getElementById('filtroMesasUbicacion').value = '';
    renderMesas();
}

conectarOrden(document.getElementById('cabeceraMesas'), ordenMesas, renderMesas);
conectarFiltros(['filtroMesasTexto', 'filtroMesasUbicacion'], renderMesas);

document.getElementById('formNuevaMesa').addEventListener('submit', async (e) => {
    e.preventDefault();
    const ubicacion = document.getElementById('nuevaMesaUbicacion').value;
    const numero = parseInt(document.getElementById('nuevaMesaNumero').value, 10);
    const capacidad = parseInt(document.getElementById('nuevaMesaCapacidad').value, 10);
    try {
        await api('/mesas', { method: 'POST', body: JSON.stringify({ ubicacion, numero, capacidad }) });
        mostrarAlerta('success', 'Mesa creada.');
        e.target.reset();
        cargarMesas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
});

let mesaEditandoId = null;

function abrirEdicionMesa(mesa) {
    mesaEditandoId = mesa.id;
    document.getElementById('editMesaUbicacion').value = mesa.ubicacion;
    document.getElementById('editMesaNumero').value = mesa.numero;
    document.getElementById('editMesaCapacidad').value = mesa.capacidad;
    new bootstrap.Modal(document.getElementById('modalEditarMesa')).show();
}

document.getElementById('formEditarMesa').addEventListener('submit', async (e) => {
    e.preventDefault();
    const ubicacion = document.getElementById('editMesaUbicacion').value;
    const numero = parseInt(document.getElementById('editMesaNumero').value, 10);
    const capacidad = parseInt(document.getElementById('editMesaCapacidad').value, 10);
    try {
        await api(`/mesas/${mesaEditandoId}`, {
            method: 'PUT',
            body: JSON.stringify({ ubicacion, numero, capacidad }),
        });
        mostrarAlerta('success', 'Mesa actualizada.');
        bootstrap.Modal.getInstance(document.getElementById('modalEditarMesa')).hide();
        cargarMesas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
});

async function borrarMesa(id) {
    const ok = await confirmar({
        titulo: 'Borrar mesa',
        texto: '¿Borrar esta mesa? La acción no se puede deshacer.',
        aceptar: 'Borrar',
    });
    if (!ok) return;
    try {
        await api(`/mesas/${id}`, { method: 'DELETE' });
        mostrarAlerta('success', 'Mesa borrada.');
        cargarMesas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
}

// ==== inicio lógica de horarios ====
// (los marcadores los usa tests/js/horarios.test.mjs para extraer este
//  bloque y testearlo de verdad en vez de copiarlo — no los borres)
//
// ---------- horarios permitidos (espejo de HorarioService) ----------
//
// El backend sigue siendo la fuente de verdad: esto solo evita ofrecer horas
// que la API va a rechazar igual. Si cambian las reglas en HorarioService hay
// que tocar `ventanaPara()` acá también.
//
// Ojo con la cola del sábado (22:00-02:00): las 00:00-02:00 caen en la
// *fecha del domingo*, así que el domingo tiene dos tramos posibles (la cola
// del sábado y su propia ventana de 12 a 16).

const DURACION_MINUTOS = 120;              // HorarioService::DURACION_DEFAULT_MINUTOS
const ANTELACION_MINIMA_MINUTOS = 15;      // HorarioService::ANTELACION_MINIMA_MINUTOS
const PASO_SLOT_MINUTOS = 30;              // granularidad de la lista (decisión de UI)

const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

// La zona sale de config('app.timezone') para que no se pueda desincronizar
// del backend: el server interpreta `fecha` + `hora` como hora de pared del
// restaurante, así que el panel tiene que medir la antelación contra ESE
// reloj y no contra el del navegador. Si no, un usuario con el navegador en
// otra zona (o en UTC) ve horarios corridos: con el navegador en UTC, a las
// 19:35 de Argentina "ahora" daba 22:35 y se filtraban todos los slots del
// día ("No hay horarios disponibles"); con el navegador en Madrid pasaba al
// revés y ofrecía horas ya pasadas.
const ZONA_RESTAURANTE = @json(config('app.timezone'));

const RELOJ_RESTAURANTE = new Intl.DateTimeFormat('en-CA', {
    timeZone: ZONA_RESTAURANTE,
    year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit',
    hourCycle: 'h23',
});

/**
 * "Ahora" como hora de pared del restaurante, devuelto como Date naíf
 * construido con esos componentes. Todas las comparaciones de acá usan
 * fechas armadas igual (`fechaLocal`), así que la zona del navegador se
 * cancela: solo importa el reloj del restaurante.
 */
function ahoraEnElRestaurante() {
    const partes = {};
    for (const parte of RELOJ_RESTAURANTE.formatToParts(new Date())) {
        partes[parte.type] = parte.value;
    }
    return new Date(
        Number(partes.year), Number(partes.month) - 1, Number(partes.day),
        Number(partes.hour), Number(partes.minute), Number(partes.second)
    );
}

function fechaLocal(fechaStr, minutosDelDia = 0) {
    const [anio, mes, dia] = fechaStr.split('-').map(Number);
    return new Date(anio, mes - 1, dia, 0, minutosDelDia); // JS normaliza el desborde
}

function hhmm(fecha) {
    return String(fecha.getHours()).padStart(2, '0') + ':' + String(fecha.getMinutes()).padStart(2, '0');
}

// Espejo de HorarioService::ventanaPara(): [apertura, cierre] que contiene a $inicio.
function ventanaPara(inicio) {
    const diaSemana = inicio.getDay() === 0 ? 7 : inicio.getDay(); // 1 = lunes ... 7 = domingo
    const en = (offsetDias, h, m) =>
        new Date(inicio.getFullYear(), inicio.getMonth(), inicio.getDate() + offsetDias, h, m);

    if (diaSemana >= 1 && diaSemana <= 5) return [en(0, 10, 0), en(1, 0, 0)];   // L-V 10 a 24
    if (diaSemana === 6) return [en(0, 22, 0), en(1, 2, 0)];                    // Sáb 22 a 02
    if (inicio.getHours() < 2) return [en(-1, 22, 0), en(0, 2, 0)];             // Dom madrugada = cola del sábado
    return [en(0, 12, 0), en(0, 16, 0)];                                        // Dom 12 a 16
}

function esInicioValido(inicio, ahora) {
    if ((inicio.getTime() - ahora.getTime()) / 60000 < ANTELACION_MINIMA_MINUTOS) return false;

    const [apertura, cierre] = ventanaPara(inicio);
    if (inicio < apertura || inicio >= cierre) return false;

    // Asunción documentada: el fin (inicio + 2hs) tampoco puede pasar el cierre.
    return new Date(inicio.getTime() + DURACION_MINUTOS * 60000) <= cierre;
}

function slotsPara(fechaStr, ahora = ahoraEnElRestaurante()) {
    const slots = [];
    for (let min = 0; min < 24 * 60; min += PASO_SLOT_MINUTOS) {
        const inicio = fechaLocal(fechaStr, min);
        if (esInicioValido(inicio, ahora)) slots.push(hhmm(inicio));
    }
    return slots;
}

// "00:00, 12:00 a 14:00" — agrupa los tramos contiguos (el domingo puede tener dos).
function describirSlots(slots) {
    const tramos = [];
    slots.forEach(slot => {
        const ultimo = tramos[tramos.length - 1];
        const minutos = Number(slot.slice(0, 2)) * 60 + Number(slot.slice(3));
        if (ultimo && minutos - ultimo.finMin === PASO_SLOT_MINUTOS) {
            ultimo.fin = slot;
            ultimo.finMin = minutos;
        } else {
            tramos.push({ inicio: slot, fin: slot, finMin: minutos });
        }
    });
    return tramos.map(t => (t.inicio === t.fin ? t.inicio : `${t.inicio} a ${t.fin}`)).join(', ');
}

/**
 * Inicios a ofrecer para una fecha: los de la grilla de 30' más, si hace
 * falta, `horaActual`.
 *
 * Ese agregado es para editar: si la reserva se hizo con una hora que no cae
 * en la grilla (la API acepta cualquier HH:MM), no ofrecerla sería cambiarle
 * el horario al usuario sin que lo haya pedido. Se agrega sólo si sigue
 * siendo válida.
 */
function slotsConHoraActual(fechaStr, horaActual = null) {
    const slots = slotsPara(fechaStr);

    if (!horaActual || slots.includes(horaActual)) return slots;

    const [h, m] = horaActual.split(':').map(Number);
    if (!esInicioValido(fechaLocal(fechaStr, h * 60 + m), ahoraEnElRestaurante())) return slots;

    return [...slots, horaActual].sort();
}

function nombreDelDia(fechaStr) {
    return DIAS[fechaLocal(fechaStr).getDay()];
}

// "Hoy" también es el del restaurante: si no, un navegador adelantado
// bloquearía el día en curso con el `min` del input date.
function hoyISO() {
    const hoy = ahoraEnElRestaurante();
    return `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`;
}

// ==== fin lógica de horarios ====

// ==== inicio grilla del calendario ====
// (los marcadores los usa tests/js/calendario.test.mjs — no los borres)
//
// El calendario del selector de reserva es propio, no un <input type="date">
// ni el popup de Tempus Dominus: necesita pintar un punto de disponibilidad
// en cada día, y para eso hace falta control sobre cada celda.
//
// Este bloque es sólo la grilla (qué días caen en qué casillero); el pintado
// y el estado viven en crearSelectorReserva().
//
// Todas las fechas se arman naífs (`new Date(a, m-1, d)`), igual que en el
// resto del panel: `new Date('YYYY-MM-DD')` se parsea como UTC y corre un día
// para atrás en cualquier navegador al oeste de Greenwich.

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
    'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

// La semana arranca el lunes, como el resto del panel (los pickers del
// listado usan startOfTheWeek: 1).
const DIAS_INICIALES = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];

/**
 * Filas de 7 celdas para un mes (`mes` es 1-12). Las celdas de relleno del
 * principio y del final son `null`: se muestran vacías en vez de con los días
 * del mes vecino, que serían clickeables por accidente.
 *
 * @returns {Array<Array<{dia: number, iso: string}|null>>}
 */
function semanasDelMes(anio, mes) {
    const primero = new Date(anio, mes - 1, 1);
    const diasDelMes = new Date(anio, mes, 0).getDate(); // día 0 del mes siguiente = último de este
    const relleno = (primero.getDay() + 6) % 7;          // getDay(): 0 = domingo; acá lunes = 0

    const celdas = Array.from({ length: relleno }, () => null);

    for (let dia = 1; dia <= diasDelMes; dia++) {
        celdas.push({ dia, iso: fechaAISO(new Date(anio, mes - 1, dia)) });
    }

    while (celdas.length % 7 !== 0) celdas.push(null);

    return Array.from({ length: celdas.length / 7 }, (_, i) => celdas.slice(i * 7, i * 7 + 7));
}

// Corrimiento de mes con el año incluido, para no repetir el manejo del
// borde diciembre/enero en cada botón de la flecha.
function mesCorrido(anio, mes, deltaMeses) {
    const d = new Date(anio, mes - 1 + deltaMeses, 1);
    return { anio: d.getFullYear(), mes: d.getMonth() + 1 };
}

// Primer y último día del mes, en ISO: el rango que se le pide a
// /api/disponibilidad para pintar los puntos de la vista actual.
function limitesDelMes(anio, mes) {
    return {
        desde: fechaAISO(new Date(anio, mes - 1, 1)),
        hasta: fechaAISO(new Date(anio, mes, 0)),
    };
}
// ==== fin grilla del calendario ====

// ---------- selector de reserva (punto 3) ----------
//
// Reemplaza al trío fecha + <select> de hora + slider de personas por el
// recorrido "¿cuántas personas? -> ¿qué día? -> ¿qué horario?", con el punto
// de disponibilidad que devuelve /api/disponibilidad en cada día y en cada
// horario. La idea es que lo que no tiene lugar no se pueda elegir, en vez de
// dejar que el usuario complete todo y se entere recién al confirmar.
//
// El backend sigue siendo la fuente de verdad: entre que se pinta el punto y
// se aprieta "Reservar" puede entrar otro usuario, así que POST /api/reservas
// revalida todo con lock (ver DESIGN.md). Los puntos son una ayuda, no una
// garantía — y si la consulta falla, el selector sigue funcionando sin ellos.

// Tope de la fila de números. Sale de
// ReservaService::capacidadMaximaPosiblePorUbicacion(), el mismo cálculo con
// el que la API rechaza por "no entra nunca", así que el último número de la
// fila es el último que puede llegar a aceptarse.
const CAPACIDAD_MAXIMA = {{ $capacidadMaxima }};

/**
 * Arma un selector sobre los contenedores `<prefijo>Personas/Calendario/...`
 * que dibuja `partials/selector-reserva.blade.php`.
 *
 * @param {string} prefijo        'reserva' (formulario) o 'editReserva' (modal)
 * @param {object} opciones
 * @param {boolean} opciones.porPasos      revelar cada paso al completar el anterior
 * @param {string=} opciones.botonEnviar   id del submit a mostrar cuando está completo
 */
function crearSelectorReserva(prefijo, { porPasos = false, botonEnviar = null } = {}) {
    const el = (sufijo) => document.getElementById(prefijo + sufijo);

    const estado = {
        cantidad: null,
        fecha: null,
        hora: null,
        // Al editar: la fecha/hora que ya tenía la reserva. La hora se ofrece
        // aunque no caiga en la grilla de 30', pero sólo en su propia fecha.
        fechaFijada: null,
        horaFijada: null,
        // Al editar: la reserva ocupa sus propias mesas, así que se le pide a
        // la API que la ignore o su horario actual se vería siempre lleno.
        exceptoReserva: null,
        mes: null,      // { anio, mes } que se está mostrando
        dispo: null,    // fecha -> { estado, horarios }, o null si no se pudo consultar
        cargando: false,
        pedido: 0,      // para descartar respuestas que llegan tarde
        tope: CAPACIDAD_MAXIMA,
    };

    // ---- personas ----

    function renderPersonas() {
        const fila = el('Personas');
        fila.innerHTML = '';

        for (let n = 1; n <= estado.tope; n++) {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn btn-persona '
                + (n === estado.cantidad ? 'btn-primary' : 'btn-outline-secondary');
            boton.textContent = n;
            boton.dataset.clave = `persona-${n}`;
            boton.setAttribute('aria-pressed', String(n === estado.cantidad));
            boton.addEventListener('click', () => elegirCantidad(n));
            fila.appendChild(boton);
        }

        actualizarFlechasPersonas();
    }

    // La fila scrollea en horizontal; las flechas sólo tienen sentido si
    // efectivamente no entra entera.
    function actualizarFlechasPersonas() {
        const fila = el('Personas');
        const prev = el('PersonasPrev');
        const next = el('PersonasNext');
        // clientWidth es 0 mientras el contenedor está oculto (modal cerrado,
        // tab inactivo): ahí no se puede saber, y se recalcula al mostrarse.
        const hayScroll = fila.clientWidth > 0 && fila.scrollWidth > fila.clientWidth + 1;

        [prev, next].forEach(boton => boton.classList.toggle('d-none', !hayScroll));
        if (!hayScroll) return;

        prev.disabled = fila.scrollLeft <= 0;
        next.disabled = fila.scrollLeft + fila.clientWidth >= fila.scrollWidth - 1;
    }

    // ---- calendario ----

    function renderCalendario() {
        const cont = el('Calendario');
        const { anio, mes } = estado.mes;
        const hoy = hoyISO();
        // No se puede reservar en el pasado, así que tampoco tiene sentido
        // navegar hacia atrás más allá del mes en curso.
        const sinMesAnterior = limitesDelMes(anio, mes).hasta < hoy;

        cont.innerHTML = `
            <div class="d-flex align-items-center justify-content-between mb-2">
                <button type="button" class="btn btn-sm btn-link link-secondary" data-mes="-1" data-clave="mes-anterior"
                        aria-label="Mes anterior"${sinMesAnterior ? ' disabled' : ''}>
                    <i class="bi bi-chevron-left"></i>
                </button>
                <span class="fw-semibold text-capitalize">
                    ${MESES[mes - 1]} ${anio}
                    ${estado.cargando ? '<span class="spinner-border spinner-border-sm ms-1" role="status" aria-label="Consultando disponibilidad"></span>' : ''}
                </span>
                <button type="button" class="btn btn-sm btn-link link-secondary" data-mes="1" data-clave="mes-siguiente"
                        aria-label="Mes siguiente">
                    <i class="bi bi-chevron-right"></i>
                </button>
            </div>
            <div class="calendario-grilla text-center form-text mb-1">
                ${DIAS_INICIALES.map(dia => `<span>${dia}</span>`).join('')}
            </div>`;

        cont.querySelectorAll('[data-mes]').forEach(boton => {
            boton.addEventListener('click', () => cambiarMes(Number(boton.dataset.mes)));
        });

        const grilla = document.createElement('div');
        grilla.className = 'calendario-grilla';

        semanasDelMes(anio, mes).flat().forEach(celda => {
            grilla.appendChild(celda === null
                ? document.createElement('span')
                : celdaDeDia(celda, hoy));
        });

        cont.appendChild(grilla);
    }

    function celdaDeDia({ dia, iso }, hoy) {
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'calendario-dia' + (iso === estado.fecha ? ' seleccionado' : '');
        boton.textContent = dia;
        boton.dataset.clave = `dia-${iso}`;

        const info = estado.dispo === null ? null : estado.dispo[iso];
        const pasado = iso < hoy;

        // Sin datos (no se consultó o falló la consulta) el día queda
        // clickeable y sin punto: se degrada al comportamiento de antes, en
        // el que uno elegía a ciegas y validaba el backend.
        boton.disabled = pasado || (info !== null && info !== undefined && info.estado !== 'disponible');

        if (pasado) {
            boton.title = 'Ya pasó';
        } else if (info) {
            const puntos = { disponible: 'punto-disponible', lleno: 'punto-lleno' };

            if (puntos[info.estado]) {
                const punto = document.createElement('span');
                punto.className = `punto ${puntos[info.estado]}`;
                boton.appendChild(punto);
            }

            boton.title = {
                disponible: 'Hay lugar',
                lleno: `Sin lugar para ${estado.cantidad} persona(s)`,
                cerrado: 'El local no abre (o ya cerró) ese día',
            }[info.estado] ?? '';
        }

        if (!boton.disabled) boton.addEventListener('click', () => elegirFecha(iso));

        return boton;
    }

    // ---- horarios ----

    /**
     * Los inicios a mostrar, con su disponibilidad.
     *
     * Cuando hay respuesta de la API la lista es la suya: es la fuente de
     * verdad, y si alguna vez se desincronizara de las reglas duplicadas en
     * este JS, ofrecer lo que el backend acepta es mejor que ofrecer lo que
     * el panel cree. Sin respuesta se cae a los inicios que calcula el panel,
     * sin puntos, como antes de que existiera el endpoint.
     */
    function horariosDelDia() {
        const horaFijada = estado.fecha === estado.fechaFijada ? estado.horaFijada : null;
        // Incluye la hora fijada sólo si además sigue siendo válida.
        const locales = slotsConHoraActual(estado.fecha, horaFijada);
        const info = estado.dispo === null ? null : estado.dispo[estado.fecha];

        if (!info) return locales.map(hora => ({ hora, disponible: true, sinDato: true }));

        const horarios = info.horarios.map(h => ({ hora: h.hora, disponible: h.disponible, sinDato: false }));

        // La hora que ya tenía la reserva puede no caer en la grilla de 30'
        // que enumera la API (que acepta cualquier HH:MM): se agrega para no
        // cambiársela al usuario sin que la haya tocado.
        if (horaFijada && locales.includes(horaFijada) && !horarios.some(h => h.hora === horaFijada)) {
            horarios.push({ hora: horaFijada, disponible: true, sinDato: true });
            horarios.sort((a, b) => a.hora.localeCompare(b.hora));
        }

        return horarios;
    }

    function renderHorarios() {
        const cont = el('Horarios');
        const ayuda = el('HoraAyuda');
        cont.innerHTML = '';

        if (estado.fecha === null) {
            ayuda.textContent = 'Elegí primero un día.';
            return;
        }

        const horarios = horariosDelDia();
        const nombreDia = nombreDelDia(estado.fecha);

        if (horarios.length === 0) {
            ayuda.textContent = `Ese ${nombreDia} ya no admite reservas (fuera del horario de `
                + `atención o con menos de ${ANTELACION_MINIMA_MINUTOS} minutos de anticipación).`;
            return;
        }

        horarios.forEach(({ hora, disponible, sinDato }) => cont.appendChild(chipDeHora(hora, disponible, sinDato)));

        const libres = horarios.filter(h => h.disponible).map(h => h.hora);
        ayuda.textContent = libres.length === 0
            ? `No queda lugar para ${estado.cantidad} persona(s) en ningún horario de ese ${nombreDia}.`
            : `Horarios con lugar el ${nombreDia}: ${describirSlots(libres)} `
                + `(cada reserva dura ${DURACION_MINUTOS / 60} horas).`;
    }

    function chipDeHora(hora, disponible, sinDato) {
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'btn btn-sm btn-horario '
            + (hora === estado.hora ? 'btn-primary' : 'btn-outline-secondary');
        boton.textContent = `${hora}hs`;
        boton.dataset.clave = `hora-${hora}`;
        boton.disabled = !disponible;
        boton.setAttribute('aria-pressed', String(hora === estado.hora));

        if (!sinDato) {
            const punto = document.createElement('span');
            punto.className = `punto ${disponible ? 'punto-disponible' : 'punto-lleno'}`;
            boton.appendChild(punto);
        }

        if (disponible) boton.addEventListener('click', () => elegirHora(hora));

        return boton;
    }

    // ---- pasos ----

    // En el modal de edición no se oculta nada: la reserva ya tiene los tres
    // valores, no hay ningún recorrido que guiar.
    function actualizarPasos() {
        if (!porPasos) return;

        el('PasoDia').classList.toggle('d-none', estado.cantidad === null);
        el('PasoHora').classList.toggle('d-none', estado.fecha === null);

        if (botonEnviar) {
            document.getElementById(botonEnviar).classList.toggle('d-none', !completo());
        }
    }

    /**
     * Cada elección re-dibuja el selector entero (es lo más simple, y lo mismo
     * que hacen las tablas del panel), pero eso descarta el botón que estaba
     * enfocado y el foco se va al <body>: quien navega con el teclado pierde
     * el lugar justo cuando aparece el paso siguiente. Por eso cada botón
     * lleva una `data-clave` estable y acá se devuelve el foco a su reemplazo.
     */
    function render() {
        const clave = document.activeElement && document.activeElement.dataset
            ? document.activeElement.dataset.clave
            : null;

        renderPersonas();
        renderCalendario();
        renderHorarios();
        actualizarPasos();

        if (!clave) return;

        const reemplazo = el('Selector').querySelector(`[data-clave="${clave}"]`);
        if (reemplazo && !reemplazo.disabled) reemplazo.focus();
    }

    // ---- selección ----

    function elegirCantidad(cantidad) {
        if (estado.cantidad === cantidad) return;

        estado.cantidad = cantidad;
        // La disponibilidad depende de cuánta gente sea, así que hay que
        // volver a preguntar; la fecha/hora ya elegidas se revalidan cuando
        // llega la respuesta (pueden haber dejado de tener lugar).
        render();
        cargarDisponibilidad();
    }

    function elegirFecha(fecha) {
        estado.fecha = fecha;
        estado.hora = null;
        render();
    }

    function elegirHora(hora) {
        estado.hora = hora;
        render();
    }

    function cambiarMes(delta) {
        estado.mes = mesCorrido(estado.mes.anio, estado.mes.mes, delta);
        render();
        cargarDisponibilidad();
    }

    /**
     * Después de cada consulta: lo que estaba elegido puede haber quedado sin
     * lugar (cambió la cantidad de personas, o alguien más reservó). Se
     * limpia en vez de dejar seleccionado algo que la API va a rechazar.
     */
    function revalidarSeleccion() {
        if (estado.dispo === null || estado.fecha === null) return;

        const info = estado.dispo[estado.fecha];
        if (info === undefined) return; // fuera del mes consultado: no se sabe

        if (info.estado !== 'disponible') {
            estado.fecha = null;
            estado.hora = null;
            mostrarAlerta('warning', 'El día que tenías elegido ya no tiene lugar para esa cantidad de personas.');
            return;
        }

        if (estado.hora !== null && !horariosDelDia().some(h => h.hora === estado.hora && h.disponible)) {
            estado.hora = null;
            mostrarAlerta('warning', 'El horario que tenías elegido ya no tiene lugar para esa cantidad de personas.');
        }
    }

    // ---- disponibilidad ----

    async function cargarDisponibilidad() {
        if (estado.cantidad === null) return;

        const { desde, hasta } = limitesDelMes(estado.mes.anio, estado.mes.mes);
        const hoy = hoyISO();
        const desdeUtil = desde < hoy ? hoy : desde; // preguntar por días que ya pasaron no aporta nada

        if (desdeUtil > hasta) { // mes enteramente pasado (puede pasar al editar)
            estado.dispo = {};
            render();
            return;
        }

        // Cada consulta se queda con un número: si el usuario cambia de mes o
        // de cantidad mientras una está en vuelo, la respuesta vieja se
        // descarta en vez de pisar los datos nuevos.
        const pedido = ++estado.pedido;
        estado.cargando = true;
        renderCalendario();

        const params = new URLSearchParams({
            desde: desdeUtil,
            hasta,
            cantidad_personas: estado.cantidad,
        });
        if (estado.exceptoReserva !== null) params.set('excepto_reserva', estado.exceptoReserva);

        try {
            const { data } = await api(`/disponibilidad?${params}`);
            if (pedido !== estado.pedido) return;

            estado.dispo = data;
            revalidarSeleccion();
        } catch (err) {
            if (pedido !== estado.pedido) return;

            // Sin datos se sigue pudiendo reservar: los días quedan sin punto
            // y el backend valida al confirmar, como antes de que existiera
            // este endpoint.
            estado.dispo = null;
            mostrarAlerta('warning',
                `No se pudo consultar la disponibilidad (${mensajeError(err)}). Podés elegir igual: se valida al confirmar.`);
        } finally {
            if (pedido === estado.pedido) {
                estado.cargando = false;
                render();
            }
        }
    }

    // ---- API del componente ----

    function completo() {
        return estado.cantidad !== null && estado.fecha !== null && estado.hora !== null;
    }

    function reiniciar() {
        const [anio, mes] = hoyISO().split('-').map(Number);

        Object.assign(estado, {
            cantidad: null, fecha: null, hora: null,
            fechaFijada: null, horaFijada: null, exceptoReserva: null,
            mes: { anio, mes },
            dispo: null,
            cargando: false,
            pedido: estado.pedido + 1, // invalida cualquier consulta en vuelo
            tope: CAPACIDAD_MAXIMA,
        });

        render();
    }

    /** Deja el selector mostrando una reserva ya hecha (modal de edición). */
    function precargar(reserva) {
        const [anio, mes] = reserva.fecha.split('-').map(Number);
        const hora = reserva.inicio.split(' ')[1].slice(0, 5); // "YYYY-MM-DD HH:MM[:SS]"

        Object.assign(estado, {
            cantidad: reserva.cantidad_personas,
            fecha: reserva.fecha,
            hora,
            fechaFijada: reserva.fecha,
            horaFijada: hora,
            exceptoReserva: reserva.id,
            mes: { anio, mes },
            dispo: null,
            cargando: false,
            pedido: estado.pedido + 1,
            // Si la reserva es de más gente de la que hoy entra (se borraron
            // mesas desde entonces), se estira la fila en vez de dejar la
            // cantidad guardada fuera de rango y cambiarle el dato al usuario
            // sin que lo pida. Parte siempre del tope original, para que el
            // estirón no quede pegado en la reserva que se abra después.
            tope: Math.max(CAPACIDAD_MAXIMA, reserva.cantidad_personas),
        });

        render();
        centrarPersonaElegida();
        cargarDisponibilidad();
    }

    // Con topes grandes el número elegido puede quedar fuera de la parte
    // visible de la fila.
    function centrarPersonaElegida() {
        const elegido = el('Personas').querySelector('[aria-pressed="true"]');
        if (elegido) elegido.scrollIntoView({ block: 'nearest', inline: 'center' });
    }

    // ---- cableado de una sola vez ----

    const fila = el('Personas');
    fila.addEventListener('scroll', actualizarFlechasPersonas);
    el('PersonasPrev').addEventListener('click', () => fila.scrollBy({ left: -fila.clientWidth * 0.8 }));
    el('PersonasNext').addEventListener('click', () => fila.scrollBy({ left: fila.clientWidth * 0.8 }));
    window.addEventListener('resize', actualizarFlechasPersonas);

    reiniciar();

    return { valores, completo, reiniciar, precargar, recargar: cargarDisponibilidad, actualizarFlechasPersonas };

    function valores() {
        return { fecha: estado.fecha, hora: estado.hora, cantidad_personas: estado.cantidad };
    }
}

const selectorReserva = crearSelectorReserva('reserva', { porPasos: true, botonEnviar: 'reservaEnviar' });
const selectorEdicion = crearSelectorReserva('editReserva');

document.getElementById('formReserva').addEventListener('submit', async (e) => {
    e.preventDefault();

    if (!selectorReserva.completo()) {
        mostrarAlerta('warning', 'Elegí cantidad de personas, día y horario.');
        return;
    }

    try {
        const { data } = await api('/reservas', {
            method: 'POST',
            body: JSON.stringify(selectorReserva.valores()),
        });
        mostrarAlerta('success', `Reserva creada — ubicación ${data.ubicacion}, mesa(s): ${data.mesas.join(', ')}.`);
        selectorReserva.reiniciar();
        cargarMisReservas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
        // La reserva pudo fallar justamente porque alguien ganó de mano ese
        // horario: los puntos que se están viendo ya no valen.
        selectorReserva.recargar();
    }
});

// ---------- mis reservas (editar/cancelar las propias) ----------

let misReservasData = [];
const ordenMisReservas = { campo: 'inicio', dir: 'asc' };

const CAMPOS_RESERVA = {
    fecha: r => r.fecha,
    inicio: r => r.inicio,
    fin: r => r.fin,
    cantidad_personas: r => r.cantidad_personas,
    ubicacion: r => r.ubicacion,
    mesas: r => r.mesas.join(','),
    estado: r => r.estado,
    usuario: r => r.usuario ? r.usuario.nombre : '',
};

async function cargarMisReservas() {
    try {
        const { data } = await api('/mis-reservas');
        misReservasData = data;
        renderMisReservas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
}

function renderMisReservas() {
    const texto = document.getElementById('filtroMisReservasTexto').value;
    const ubicacion = document.getElementById('filtroMisReservasUbicacion').value;
    const estado = document.getElementById('filtroMisReservasEstado').value;

    const visibles = ordenarItems(
        misReservasData.filter(r =>
            (!ubicacion || r.ubicacion === ubicacion) &&
            (!estado || r.estado === estado) &&
            // Se buscan las dos formas: la ISO que devuelve la API y la
            // dd/mm/yyyy que se ve en pantalla, así "2026-08" y "20/08"
            // encuentran lo mismo.
            coincideTexto(r, texto, r2 =>
                `${r2.fecha} ${formatearFecha(r2.fecha)} ${r2.inicio} ${formatearFechaHora(r2.inicio)} `
                + `${r2.fin} ${formatearFechaHora(r2.fin)} ${r2.cantidad_personas} ${r2.ubicacion} `
                + `${r2.mesas.join(' ')} ${r2.estado}`)
        ),
        ordenMisReservas,
        CAMPOS_RESERVA
    );

    pintarCabecera(document.getElementById('cabeceraMisReservas'), ordenMisReservas);

    const tbody = document.getElementById('tablaMisReservas');
    if (visibles.length === 0) {
        tbody.innerHTML = filaVacia(8, misReservasData.length === 0
            ? 'Todavía no hiciste ninguna reserva.'
            : 'Ninguna reserva coincide con el filtro.');
        return;
    }

    tbody.innerHTML = visibles.map(r => {
        const cancelada = r.estado === 'cancelada';
        return `
            <tr class="${cancelada ? 'table-secondary' : ''}">
                <td class="${cancelada ? 'badge-estado-cancelada' : ''}">${formatearFecha(r.fecha)}</td>
                <td>${formatearFechaHora(r.inicio)}</td>
                <td>${formatearFechaHora(r.fin)}</td>
                <td>${r.cantidad_personas}</td>
                <td>${r.ubicacion}</td>
                <td>${r.mesas.map(n => `#${n}`).join(', ')}</td>
                <td><span class="badge ${cancelada ? 'bg-secondary' : 'bg-success'}">${r.estado}</span></td>
                <td class="text-end">
                    ${cancelada ? '' : `
                        <button class="btn btn-sm btn-outline-secondary me-1"
                            onclick='abrirEdicionReserva(${JSON.stringify(r)})'>Editar</button>
                        <button class="btn btn-sm btn-outline-danger" onclick="cancelarReserva(${r.id})">Cancelar</button>
                    `}
                </td>
            </tr>`;
    }).join('');
}

function limpiarFiltrosMisReservas() {
    document.getElementById('filtroMisReservasTexto').value = '';
    document.getElementById('filtroMisReservasUbicacion').value = '';
    document.getElementById('filtroMisReservasEstado').value = '';
    renderMisReservas();
}

conectarOrden(document.getElementById('cabeceraMisReservas'), ordenMisReservas, renderMisReservas);
conectarFiltros(
    ['filtroMisReservasTexto', 'filtroMisReservasUbicacion', 'filtroMisReservasEstado'],
    renderMisReservas
);

let reservaEditandoId = null;

function abrirEdicionReserva(reserva) {
    reservaEditandoId = reserva.id;
    selectorEdicion.precargar(reserva);
    new bootstrap.Modal(document.getElementById('modalEditarReserva')).show();
}

// La fila de personas se mide en píxeles para decidir si muestra las flechas,
// y con el modal cerrado mide 0: hay que recalcular cuando ya está a la vista.
document.getElementById('modalEditarReserva')
    .addEventListener('shown.bs.modal', () => selectorEdicion.actualizarFlechasPersonas());

document.getElementById('formEditarReserva').addEventListener('submit', async (e) => {
    e.preventDefault();

    if (!selectorEdicion.completo()) {
        mostrarAlerta('warning', 'Elegí cantidad de personas, día y horario.');
        return;
    }

    try {
        const { data } = await api(`/reservas/${reservaEditandoId}`, {
            method: 'PUT',
            body: JSON.stringify(selectorEdicion.valores()),
        });
        mostrarAlerta('success', `Reserva actualizada — ubicación ${data.ubicacion}, mesa(s): ${data.mesas.join(', ')}.`);
        bootstrap.Modal.getInstance(document.getElementById('modalEditarReserva')).hide();
        cargarMisReservas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
});

async function cancelarReserva(id) {
    const ok = await confirmar({
        titulo: 'Cancelar reserva',
        texto: '¿Cancelar esta reserva? La acción no se puede deshacer.',
        aceptar: 'Sí, cancelar',
        // "Cancelar" a secas sería ambiguo acá: la acción también se llama así.
        cancelar: 'Volver',
    });
    if (!ok) return;
    try {
        await api(`/reservas/${id}`, { method: 'DELETE' });
        mostrarAlerta('success', 'Reserva cancelada.');
        cargarMisReservas();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
}

// ---------- listado (punto 4, solo admin) ----------

// El listado viene agrupado por ubicación desde la API; el orden se aplica
// dentro de cada grupo (no entre grupos) y es el mismo para todas las tablas.
let listadoData = null;
// El rango que corresponde a `listadoData`, no el que hay tipeado en los
// inputs: si el admin cambia las fechas y todavía no tocó "Buscar", el
// gráfico tiene que seguir describiendo los datos que están en pantalla.
let listadoRango = null;
const ordenListado = { campo: 'inicio', dir: 'asc' };

document.getElementById('formListado').addEventListener('submit', (e) => {
    e.preventDefault();
    cargarListado();
});

async function cargarListado() {
    const desde = fechaISO('listadoDesde');
    const hasta = fechaISO('listadoHasta');
    if (!desde || !hasta) return;
    try {
        const { data } = await api(
            `/reservas?desde=${encodeURIComponent(desde)}&hasta=${encodeURIComponent(hasta)}`);
        listadoData = data;
        listadoRango = { desde, hasta };
        renderListado();
    } catch (err) {
        mostrarAlerta('danger', mensajeError(err));
    }
}

function renderListado() {
    const cont = document.getElementById('resultadoListado');
    if (listadoData === null) return;

    const texto = document.getElementById('filtroListadoTexto').value;
    const ubicacionFiltro = document.getElementById('filtroListadoUbicacion').value;

    const grupos = Object.keys(listadoData).sort()
        .filter(ubicacion => !ubicacionFiltro || ubicacion === ubicacionFiltro)
        .map(ubicacion => [
            ubicacion,
            ordenarItems(
                listadoData[ubicacion].filter(r => coincideTexto(r, texto, r2 =>
                    `${r2.inicio} ${formatearFechaHora(r2.inicio)} ${r2.fin} ${formatearFechaHora(r2.fin)} `
                    + `${r2.cantidad_personas} ${r2.usuario.nombre} ${r2.usuario.email} ${r2.mesas.join(' ')}`)),
                ordenListado,
                CAMPOS_RESERVA
            ),
        ])
        .filter(([, reservas]) => reservas.length > 0);

    // El gráfico mira lo mismo que las tablas (filtros de texto/ubicación
    // incluidos) y se dibuja aun cuando no queda ninguna reserva: un rango
    // entero en cero también es información para el admin.
    renderGraficoListado(grupos.flatMap(([, reservas]) => reservas));

    if (Object.keys(listadoData).length === 0) {
        cont.innerHTML = '<p class="text-muted">No hay reservas en ese rango de fechas.</p>';
        return;
    }

    if (grupos.length === 0) {
        cont.innerHTML = '<p class="text-muted">Ninguna reserva coincide con el filtro.</p>';
        return;
    }

    cont.innerHTML = grupos.map(([ubicacion, reservas]) => `
        <div class="card mb-3">
            <div class="card-header fw-bold">Ubicación ${ubicacion} <span class="fw-normal text-muted">(${reservas.length})</span></div>
            <table class="table table-sm table-striped mb-0">
                <thead>
                    <tr>
                        <th data-sort="inicio">Inicio</th>
                        <th data-sort="fin">Fin</th>
                        <th data-sort="cantidad_personas">Personas</th>
                        <th data-sort="usuario">Usuario</th>
                        <th data-sort="mesas">N.º de mesa(s)</th>
                    </tr>
                </thead>
                <tbody>
                    ${reservas.map(r => `
                        <tr>
                            <td>${formatearFechaHora(r.inicio)}</td>
                            <td>${formatearFechaHora(r.fin)}</td>
                            <td>${r.cantidad_personas}</td>
                            <td>${r.usuario.nombre} (${r.usuario.email})</td>
                            <td>${r.mesas.map(n => `#${n}`).join(', ')}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>`).join('');

    cont.querySelectorAll('thead').forEach(thead => pintarCabecera(thead, ordenListado));
}

conectarOrden(document.getElementById('resultadoListado'), ordenListado, renderListado);
conectarFiltros(['filtroListadoTexto', 'filtroListadoUbicacion'], renderListado);

// ---------- gráfico de reservas por día (solo UI, sobre los datos ya traídos) ----------
//
// Una barra por día del rango Desde/Hasta, incluidos los días sin reservas:
// se recorre el rango completo en vez de agrupar sólo las fechas presentes,
// porque un hueco en el medio de la semana es justamente lo que el admin
// quiere ver. Como el resto del panel, no le pega de nuevo a la API: cuenta
// sobre la misma copia en memoria que alimenta las tablas.

// ==== inicio conteo por día ====
// Bloque puro (sin DOM ni Chart.js): tests/js/reservas-por-dia.test.mjs lo
// extrae y lo corre tal cual, igual que con la lógica de horarios.

const DIAS_SEMANA = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];

// Fechas naífs (`new Date(a, m-1, d)`), igual que hoyMasDiasISO: nada de
// `new Date('YYYY-MM-DD')`, que se parsea como UTC y corre un día para atrás
// en cualquier navegador al oeste de Greenwich.
function diasDelRango(desde, hasta) {
    const [aD, mD, dD] = desde.split('-').map(Number);
    const [aH, mH, dH] = hasta.split('-').map(Number);
    const fin = new Date(aH, mH - 1, dH);
    const dias = [];

    for (let d = new Date(aD, mD - 1, dD); d <= fin; d.setDate(d.getDate() + 1)) {
        const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        dias.push({ iso, etiqueta: `${DIAS_SEMANA[d.getDay()]} ${iso.slice(8)}/${iso.slice(5, 7)}` });
    }

    return dias;
}

// Devuelve un punto por cada día del rango, con las reservas de ese día.
// Las que caigan fuera del rango se ignoran (no debería pasar: la API ya
// filtra por el mismo rango, pero el gráfico no depende de eso).
function reservasPorDia(reservas, desde, hasta) {
    const dias = diasDelRango(desde, hasta);
    const porDia = new Map(dias.map(d => [d.iso, 0]));

    reservas.forEach(r => {
        const fecha = String(r.fecha).slice(0, 10); // por si la API devolviera datetime
        if (porDia.has(fecha)) porDia.set(fecha, porDia.get(fecha) + 1);
    });

    return dias.map(d => ({ ...d, cantidad: porDia.get(d.iso) }));
}
// ==== fin conteo por día ====

let graficoListado = null;

function renderGraficoListado(reservas) {
    const subtitulo = document.getElementById('graficoListadoSubtitulo');

    if (typeof Chart === 'undefined') { // CDN caído o sin internet
        subtitulo.textContent = '— no se pudo cargar Chart.js';
        return;
    }
    if (listadoRango === null) return;

    const dias = reservasPorDia(reservas, listadoRango.desde, listadoRango.hasta);
    const datos = dias.map(d => d.cantidad);
    subtitulo.textContent = `— ${reservas.length} en ${dias.length} día(s)`;

    if (graficoListado === null) {
        graficoListado = new Chart(document.getElementById('graficoListado'), {
            type: 'bar',
            data: {
                labels: dias.map(d => d.etiqueta),
                datasets: [{
                    label: 'Reservas',
                    data: datos,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: {},
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                },
            },
        });
        // El canvas lo dibuja Chart.js, así que no hereda nada de
        // data-bs-theme: los colores se le pasan a mano acá y en cada cambio
        // de tema.
        aplicarColoresGrafico();
        return;
    }

    graficoListado.data.labels = dias.map(d => d.etiqueta);
    graficoListado.data.datasets[0].data = datos;
    graficoListado.update();
}

// Los colores salen de las variables que Bootstrap ya resolvió para el tema
// activo, para no mantener una segunda paleta a mano.
function aplicarColoresGrafico() {
    if (graficoListado === null) return;

    const estilos = getComputedStyle(document.body);
    const color = (variable) => estilos.getPropertyValue(variable).trim();

    graficoListado.data.datasets[0].backgroundColor = color('--bs-primary');
    for (const eje of Object.values(graficoListado.options.scales)) {
        eje.ticks = { ...eje.ticks, color: color('--bs-secondary-color') };
        eje.grid = { ...eje.grid, color: color('--bs-border-color') };
    }
    graficoListado.update();
}

// El tab del listado arranca oculto (display:none), así que el canvas nace
// con 0px de ancho. Al mostrarlo hay que re-medirlo o queda achatado.
document.querySelector('#navListado button')
    .addEventListener('shown.bs.tab', () => graficoListado?.resize());

// ---------- tema claro/oscuro ----------
//
// El tema inicial ya lo dejó puesto el script del <head> (antes del primer
// pintado, para que no haya flash blanco); acá se lee de ese mismo atributo
// en vez de volver a resolverlo.

function temaActual() {
    return document.documentElement.dataset.bsTheme;
}

// Todo Bootstrap se da vuelta solo con data-bs-theme. Lo que hay que avisar a
// mano es lo que no es CSS de Bootstrap: el canvas de Chart.js y los popups
// de Tempus Dominus, que se pintan por su cuenta.
function aplicarTema(tema) {
    document.documentElement.dataset.bsTheme = tema;
    localStorage.setItem(TEMA_STORAGE_KEY, tema);
    pickersFecha.forEach(picker => picker.updateOptions({ display: { theme: tema } }));
    aplicarColoresGrafico();
    pintarBotonTema();
}

function pintarBotonTema() {
    const oscuro = temaActual() === 'dark';
    // El botón anuncia a dónde lleva, no dónde está: en claro muestra la luna.
    const texto = oscuro ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro';
    const boton = document.getElementById('btnTema');

    document.getElementById('btnTemaIcono').className = `bi bi-${oscuro ? 'sun' : 'moon-stars'}`;
    boton.title = texto;
    boton.setAttribute('aria-label', texto);
}

document.getElementById('btnTema').addEventListener('click', () => {
    aplicarTema(temaActual() === 'dark' ? 'light' : 'dark');
});

pintarBotonTema();

// ---------- init de los campos de fecha del listado ----------

// Los dos campos de fecha del listado son Tempus Dominus. (Los de reservar y
// editar dejaron de serlo: ahora son el calendario propio del selector, que
// necesita pintar un punto de disponibilidad en cada día.) Se crean antes que
// nada porque todo lo de abajo ya va contra ellos.
['listadoDesde', 'listadoHasta'].forEach(crearPickerFecha);

// Rango por defecto del listado: una semana contando desde hoy (hoy incluido
// + los 6 siguientes = 7 días). Lo que le sirve al admin es lo que está por
// llegar, no lo que ya pasó. "Hoy" sale del reloj del restaurante, igual que
// el resto del panel, para que un navegador en otra zona no arranque corrido
// un día.
const DIAS_RANGO_DEFAULT = 7;

function hoyMasDiasISO(dias) {
    const [anio, mes, dia] = hoyISO().split('-').map(Number);
    const d = new Date(anio, mes - 1, dia + dias);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

setFechaISO('listadoDesde', hoyISO());
setFechaISO('listadoHasta', hoyMasDiasISO(DIAS_RANGO_DEFAULT - 1)); // hoy ya cuenta como el día 1

// El backend rechaza hasta < desde (422); esto evita llegar a pedirlo.
function sincronizarLimitesListado() {
    setLimitesFecha('listadoHasta', { min: fechaISO('listadoDesde') });
    setLimitesFecha('listadoDesde', { max: fechaISO('listadoHasta') });
}
alCambiarFecha('listadoDesde', sincronizarLimitesListado);
alCambiarFecha('listadoHasta', sincronizarLimitesListado);
sincronizarLimitesListado();

actualizarEstadoAuth();
</script>
</body>
</html>
