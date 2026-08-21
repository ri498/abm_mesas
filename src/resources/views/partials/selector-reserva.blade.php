{{--
    Selector de reserva: personas -> día -> horario.

    Se incluye dos veces (el formulario de reservar y el modal de editar), así
    que todos los ids se arman con un prefijo. Lo único que cambia entre las
    dos copias es que en el formulario los pasos aparecen de a uno, a medida
    que se completa el anterior, y en el modal están todos visibles desde el
    principio (la reserva ya tiene valores: no hay nada que ir revelando).

    El contenido de las tres zonas lo dibuja `crearSelectorReserva()` en JS
    —incluido el calendario, que es propio y no un <input type="date">— así
    que acá sólo están los contenedores.
--}}
<div class="selector-reserva" id="{{ $prefijo }}Selector">

    <div class="paso-reserva">
        <label class="form-label fw-semibold" id="{{ $prefijo }}PersonasEtiqueta">¿Cuántas personas?</label>
        <div class="d-flex align-items-center">
            {{-- Las flechas sólo aparecen si la fila no entra entera: con
                 pocas mesas cargadas el tope es chico y no hace falta. --}}
            <button type="button" class="btn btn-sm btn-link link-secondary px-1 d-none"
                    id="{{ $prefijo }}PersonasPrev" aria-label="Ver menos personas" tabindex="-1">
                <i class="bi bi-chevron-left"></i>
            </button>
            <div class="fila-personas" id="{{ $prefijo }}Personas"
                 role="group" aria-labelledby="{{ $prefijo }}PersonasEtiqueta"></div>
            <button type="button" class="btn btn-sm btn-link link-secondary px-1 d-none"
                    id="{{ $prefijo }}PersonasNext" aria-label="Ver más personas" tabindex="-1">
                <i class="bi bi-chevron-right"></i>
            </button>
        </div>
    </div>

    <div class="paso-reserva" id="{{ $prefijo }}PasoDia">
        <label class="form-label fw-semibold">¿Qué día?</label>
        <div class="calendario" id="{{ $prefijo }}Calendario"></div>
        <div class="d-flex flex-wrap gap-3 form-text mt-2">
            <span><span class="punto punto-disponible me-1"></span>Hay lugar</span>
            <span><span class="punto punto-lleno me-1"></span>Sin lugar</span>
            <span class="text-body-secondary">Los días en gris no admiten reservas.</span>
        </div>
    </div>

    <div class="paso-reserva" id="{{ $prefijo }}PasoHora">
        <label class="form-label fw-semibold">¿Qué horario?</label>
        <div class="chips-horarios" id="{{ $prefijo }}Horarios"></div>
        <div class="form-text" id="{{ $prefijo }}HoraAyuda"></div>
    </div>

</div>
