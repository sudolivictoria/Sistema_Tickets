@extends('layouts.admin')
@section('content')
    @push('css')
        @vite(['resources/css/tickets.css'])
    @endpush

    <div class="p-1">
        <div class="mb-10 border-b border-slate-200 pb-6">
            <h2 class="text-3xl font-black text-secondary mb-2 flex items-center gap-3">
                <span class="material-symbols-outlined text-4xl text-primary">confirmation_number</span>
                Asignar Tickets
            </h2>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            {{-- Tabla --}}
            <div class="p-5">
                {{-- Cabecera con Filtros y Buscador --}}
                <div class="p-5 flex flex-wrap gap-4 justify-between items-center bg-white">
                    <div class="relative w-full md:w-72">
                        <span
                            class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[20px]">search</span>
                        <input type="text" id="inputBusqueda"
                            class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-secondary/20 focus:border-secondary outline-none transition-all"
                            placeholder="Buscar...">
                    </div>
                    {{-- pestañas: sin asignar (asignar nuevos) / en proceso (reasignar sin depender del técnico) --}}
                    <div id="filtrosEstado" class="flex gap-2">
                        <button type="button" onclick="cambiarVistaAsignar(this)" data-estado="sin_asignar"
                            class="filtro-btn px-4 py-1.5 bg-secondary text-white rounded-xl text-[12px] font-black uppercase shadow-md transition-all">
                            Sin asignar
                        </button>
                        <button type="button" onclick="cambiarVistaAsignar(this)" data-estado="proceso"
                            class="filtro-btn px-4 py-1.5 bg-slate-100 text-slate-500 rounded-xl text-[12px] font-black uppercase hover:bg-blue-100 hover:text-blue-600 transition-all">
                            En proceso
                        </button>
                    </div>
                </div>
                {{-- Datos --}}
                <div class="overflow-x-auto tabla-scroll">
                <table id="tablaAsignarTickets" class="w-full text-left border-separate border-spacing-0">
                    <thead>
                        <tr class="bg-slate-50 text-[13px] uppercase text-[#008F7E] font-black tracking-widest">
                            <th class="px-4 py-4 border-b border-slate-200 font-black">ID</th>
                            <th class="px-4 py-4 border-b border-slate-200 font-black">Usuario</th>
                            <th class="px-4 py-4 border-b border-slate-200 font-black">Estado</th>
                            <th class="px-4 py-4 border-b border-slate-200 font-black">Prioridad</th>
                            <th class="px-4 py-4 border-b border-slate-200 font-black">Técnico</th>
                            <th class="px-4 py-4 border-b border-slate-200 font-black text-center">Detalle</th>
                        </tr>
                    </thead>
                    <tbody id="tablaBody" data-tipo="asignar" class="divide-y divide-slate-100 text-[12px]">
                        @include('partials.filas_asignar', ['tickets' => $tickets])
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>

    {{-- detalle ticket --}}
    @include('partials.detalle_ticket_completo')

    {{-- detalle usuario --}}
    @include('partials.detalle_usuario')
@endsection
{{-- Logica asignar tickets --}}
@push('page-scripts')
    @vite(['resources/js/asignar-tickets.js'])
@endpush
{{-- refresco automatico --}}
@push('sse-scripts')
    @vite(['resources/js/api.js'])
@endpush
