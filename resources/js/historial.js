var tableHistorial;
var filtrosAplicados = false;

function obtenerEstadosSeleccionadosHistorial() {
    const todos = document.getElementById("filtroEstadoTodos");
    if (!todos) return "todos";

    const opciones = Array.from(document.querySelectorAll(".filtro-estado-checkbox"));
    const seleccionados = opciones.filter((opcion) => opcion.checked).map((opcion) => opcion.value);

    if (todos.checked || seleccionados.length === 0 || seleccionados.length === opciones.length) {
        return "todos";
    }

    return seleccionados;
}

function actualizarResumenEstadosHistorial() {
    const resumen = document.getElementById("filtroEstadoResumen");
    if (!resumen) return;

    const estados = obtenerEstadosSeleccionadosHistorial();
    if (estados === "todos") {
        resumen.textContent = "Todos";
        resumen.removeAttribute("title");
        return;
    }

    const opciones = Array.from(document.querySelectorAll(".filtro-estado-checkbox:checked"));
    const nombres = opciones.map((opcion) => opcion.dataset.label || opcion.value);
    resumen.textContent = nombres.length === 1 ? nombres[0] : `${nombres.length} seleccionados`;
    resumen.title = nombres.join(", ");
}

function cerrarDropdownEstadosHistorial() {
    const boton = document.getElementById("filtroEstadoButton");
    const opciones = document.getElementById("filtroEstadoOpciones");
    if (!boton || !opciones) return;

    boton.setAttribute("aria-expanded", "false");
    opciones.classList.add("hidden");
}

document.addEventListener("click", function (event) {
    if (!(event.target instanceof Element)) return;

    const boton = event.target.closest("#filtroEstadoButton");
    const contenedor = document.querySelector(".filtro-estado-dropdown");
    const opciones = document.getElementById("filtroEstadoOpciones");

    if (boton && opciones) {
        const abrir = boton.getAttribute("aria-expanded") !== "true";
        boton.setAttribute("aria-expanded", String(abrir));
        opciones.classList.toggle("hidden", !abrir);
        return;
    }

    if (contenedor && !contenedor.contains(event.target)) {
        cerrarDropdownEstadosHistorial();
    }
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") cerrarDropdownEstadosHistorial();
});

document.addEventListener("change", function (event) {
    if (!(event.target instanceof HTMLInputElement)) return;

    const todos = document.getElementById("filtroEstadoTodos");
    if (!todos) return;

    const opciones = Array.from(document.querySelectorAll(".filtro-estado-checkbox"));
    if (event.target === todos) {
        if (todos.checked) {
            opciones.forEach((opcion) => {
                opcion.checked = false;
            });
        } else if (!opciones.some((opcion) => opcion.checked)) {
            todos.checked = true;
        }
        actualizarResumenEstadosHistorial();
        return;
    }

    if (!event.target.classList.contains("filtro-estado-checkbox")) return;
    const seleccionados = opciones.filter((opcion) => opcion.checked).length;
    if (seleccionados === 0 || seleccionados === opciones.length) {
        todos.checked = true;
        opciones.forEach((opcion) => {
            opcion.checked = false;
        });
    } else {
        todos.checked = false;
    }
    actualizarResumenEstadosHistorial();
});

window.inicializarHistorialDataTable = function () {
    if ($.fn.DataTable.isDataTable("#tablaHistorial")) {
        $("#tablaHistorial").DataTable().destroy();
    }
    $.fn.dataTable.ext.pager.numbers_length = 1;
    tableHistorial = $("#tablaHistorial").DataTable({
        language: {
            processing: "Procesando...",
            lengthMenu: "Mostrar _MENU_ registros",
            zeroRecords: `
                    <div class="flex flex-col items-center justify-center py-10">
                        <span class="material-symbols-outlined text-4xl text-slate-300 mb-2">search_off</span>
                        <p class="text-slate-400 font-bold uppercase text-[10px] tracking-widest">No se encontraron resultados</p>
                    </div>`,
            emptyTable: `
                    <div class="flex flex-col items-center justify-center py-10">
                        <span class="material-symbols-outlined text-4xl text-slate-300 mb-2">pageview</span>
                        <p class="text-slate-400 font-bold uppercase text-[10px] tracking-widest">Por favor seleccione los filtros y presione "Filtrar" para cargar el historial</p>
                    </div>`,
            info: "Mostrando del _START_ al _END_ de _TOTAL_ registros",
            infoFiltered: "(filtrado de un total de _MAX_ registros)",
            infoEmpty: "Mostrando 0 registros",
            search: "Buscar:",
            paginate: {
                first: "Primero",
                last: "Último",
                next: '<span class="material-symbols-outlined text-[20px] leading-none">chevron_right</span>',
                previous:
                    '<span class="material-symbols-outlined text-[20px] leading-none">chevron_left</span>',
            },
        },
        responsive: false,
        autoWidth: false,
        pageLength: 5,
        order: [[0, "desc"]],
        dom: 'rt<"flex flex-col md:flex-row justify-between items-center mt-6 gap-4"ip>',
    });

    //---------------------MANEJO DE EVENTOS E INICIALIZACION------------------>
    $("#tablaHistorial")
        .off("click", ".btn-ver-detalle")
        .on("click", ".btn-ver-detalle", function () {
            const $btn = $(this);
            window.verDetalle({
                idTicket: $btn.data("id"),
                asunto: $btn.data("asunto"),
                descripcion: $btn.data("descripcion"),
                tipoNombre: $btn.data("tipo"),
                drive: $btn.data("drive"),
                estadoNombre: $btn.data("estado"),
                datosSLA: {
                    estadoNombre: $btn.data("estado"),
                    fechaLimite: $btn.data("fecha-limite"),
                    tiempoRespuesta: $btn.data("tiempo-respuesta"),
                }
            });
        });

    //----------------PERFIL USUARIO----------------->
    $("#tablaHistorial")
        .off("click", ".btn-ver-usuario")
        .on("click", ".btn-ver-usuario", function () {
            const $btn = $(this);
            window.verUsuario(
                $btn.data("nombre"),
                $btn.data("email"),
                $btn.data("unidad"),
                $btn.data("cargo"),
                $btn.data("telefono")
            );
        });

    tableHistorial.draw();
};

//----------FILTROS PARA HISTORIAL------------------------------------------>
window.aplicarFiltrosHistorial = function () {
    if (!tableHistorial) return;
    const textoBuscar = document.getElementById("filtroBuscar").value.trim();
    const fechaInicio = document.getElementById("filtroFechaInicio").value;
    const fechaFin = document.getElementById("filtroFechaFin").value;
    const estados = obtenerEstadosSeleccionadosHistorial();
    const categoria = document.getElementById("filtroCategoria")
        ? document.getElementById("filtroCategoria").value
        : "todos";

    //--------------------------------VALIDACIONES------------------------------>
    if (!textoBuscar && !fechaInicio && !fechaFin && estados === "todos" && categoria === "todos") {
        Swal.fire({
            title: "¡Búsqueda muy amplia!",
            text: "Para proteger el rendimiento del sistema, debe seleccionar al menos un filtro específico.",
            icon: "warning",
            iconColor: "#84cc16",
            confirmButtonText: "Entendido",
            confirmButtonColor: "#04003B",
            customClass: {
                popup: "rounded-3xl p-6",
                confirmButton: "rounded-xl px-5 py-2.5 font-bold",
                cancelButton: "rounded-xl px-5 py-2.5 font-bold",
            },
        });
        return;
    }

    if ((fechaInicio && !fechaFin) || (!fechaInicio && fechaFin)) {
        Swal.fire({
            title: "Rango de fechas incompleto",
            text: "Por favor, especifique tanto la 'Fecha Inicio' como la 'Fecha Fin' para procesar el filtro de tiempo correctamente.",
            icon: "warning",
            iconColor: "#84cc16",
            confirmButtonText: "Completar rango",
            confirmButtonColor: "#04003B",
            customClass: {
                popup: "rounded-3xl p-6",
                confirmButton: "rounded-xl px-5 py-2.5 font-bold",
                cancelButton: "rounded-xl px-5 py-2.5 font-bold",
            },
        });
        return;
    }

    if (fechaInicio > fechaFin) {
        Swal.fire({
            title: "Rango de fechas incorrecto",
            text: "La 'Fecha Inicio' no puede ser posterior a la 'Fecha Fin'. Por favor, corrija las fechas para procesar el filtro de tiempo correctamente.",
            icon: "warning",
            iconColor: "#84cc16",
            confirmButtonText: "Completar rango",
            confirmButtonColor: "#04003B",
            customClass: {
                popup: "rounded-3xl p-6",
                confirmButton: "rounded-xl px-5 py-2.5 font-bold",
                cancelButton: "rounded-xl px-5 py-2.5 font-bold",
            },
        });
        return;
    }

    filtrosAplicados = true;
    tableHistorial.search(textoBuscar);
    tableHistorial.draw();
};

//--------limpiar filtros historial-------->
window.limpiarFiltrosHistorial = function () {
    if (!tableHistorial) return;
    filtrosAplicados = false;
    
    const elBuscar = document.getElementById("filtroBuscar");
    if (elBuscar) elBuscar.value = "";

    const elFechaInicio = document.getElementById("filtroFechaInicio");
    if (elFechaInicio) elFechaInicio.value = "";

    const elFechaFin = document.getElementById("filtroFechaFin");
    if (elFechaFin) elFechaFin.value = "";

    const todos = document.getElementById("filtroEstadoTodos");
    if (todos) todos.checked = true;
    document.querySelectorAll(".filtro-estado-checkbox").forEach((opcion) => {
        opcion.checked = false;
    });

    const elCategoria = document.getElementById("filtroCategoria");
    if (elCategoria) elCategoria.value = "todos";

    tableHistorial.search("").draw();
};

//--------exportar historial-------->
window.exportarHistorial = function (formato) {
    if (!filtrosAplicados) {
        Swal.fire({
            title: "¡Filtros requeridos!",
            text: "Por favor, aplique los filtros primero antes de exportar un reporte.",
            icon: "warning",
            iconColor: "#84cc16",
            confirmButtonText: "Entendido",
            confirmButtonColor: "#04003B",
            customClass: {
                popup: "rounded-3xl p-6",
                confirmButton: "rounded-xl px-5 py-2.5 font-bold",
                cancelButton: "rounded-xl px-5 py-2.5 font-bold",
            },
        });
        return;
    }

    if (tableHistorial && tableHistorial.rows({ filter: "applied" }).count() === 0) {
        Swal.fire({
            title: "Sin resultados",
            text: "No se encontraron registros para exportar con los filtros seleccionados.",
            icon: "info",
            iconColor: "#04003B",
            confirmButtonText: "Entendido",
            confirmButtonColor: "#04003B",
            customClass: {
                popup: "rounded-3xl p-6",
                confirmButton: "rounded-xl px-5 py-2.5 font-bold",
            },
        });
        return;
    }

    const buscar = document.getElementById("filtroBuscar").value;
    const fechaInicio = document.getElementById("filtroFechaInicio").value;
    const fechaFin = document.getElementById("filtroFechaFin").value;
    const estados = obtenerEstadosSeleccionadosHistorial();
    const categoria = document.getElementById("filtroCategoria")
        ? document.getElementById("filtroCategoria").value
        : "todos";

    const params = new URLSearchParams({
        tipo: formato,
        buscar: buscar,
        fecha_inicio: fechaInicio,
        fecha_fin: fechaFin,
        categoria: categoria,
    });
    if (Array.isArray(estados)) {
        estados.forEach((estado) => params.append("estado[]", estado));
    } else {
        params.set("estado", estados);
    }

    const esGestor = window.location.pathname.startsWith('/gestor');
    const baseUrl = esGestor ? '/gestor/reportes/exportar' : '/admin/reportes/exportar';
    const urlFinal = `${baseUrl}?${params.toString()}`;

    if (formato === "pdf") {
        window.open(urlFinal, "_blank");
    } else {
        window.location.href = urlFinal;
    }
};

//--------filtros personalizados para historial-------->
document.addEventListener("DOMContentLoaded", function () {
    if (document.querySelector("#tablaHistorial")) {
        //---Hallazgo B6: evita registrar el mismo filtro dos veces si este script
        //---se llegara a cargar/ejecutar más de una vez (ext.search es un array global)
        if (window.__filtroHistorialRegistrado) {
            window.inicializarHistorialDataTable();
            return;
        }
        window.__filtroHistorialRegistrado = true;

        $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
            if (settings.nTable.id !== "tablaHistorial") return true;
            if (!filtrosAplicados) return false;
            
            const filaTr = settings.aoData[dataIndex].nTr;
            const fechaFilaRaw = filaTr.getAttribute("data-fecha");
            const estadoFilaId = filaTr.getAttribute("data-estado-id");
            const categoriaFilaId = filaTr.getAttribute("data-categoria-id");
            const estados = obtenerEstadosSeleccionadosHistorial();
            
            if (Array.isArray(estados) && !estados.includes(estadoFilaId)) return false;
            
            const elCategoria = document.getElementById("filtroCategoria");
            if (elCategoria) {
                const categoriaSel = elCategoria.value;
                if (categoriaSel !== "todos" && categoriaFilaId !== categoriaSel) return false;
            }
            
            const fInicioRaw = document.getElementById("filtroFechaInicio").value;
            const fFinRaw = document.getElementById("filtroFechaFin").value;
            
            if (fechaFilaRaw) {
                const fechaFila = new Date(fechaFilaRaw + "T00:00:00");
                if (fInicioRaw) {
                    const fechaInicio = new Date(fInicioRaw + "T00:00:00");
                    if (fechaFila < fechaInicio) return false;
                }
                if (fFinRaw) {
                    const fechaFin = new Date(fFinRaw + "T00:00:00");
                    if (fechaFila > fechaFin) return false;
                }
            }
            return true;
        });
        window.inicializarHistorialDataTable();
    }
});