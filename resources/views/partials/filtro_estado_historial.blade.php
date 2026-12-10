<div class="space-y-1.5 relative filtro-estado-dropdown">
    <label for="filtroEstadoButton" class="text-[10px] font-black uppercase text-slate-500 tracking-wider">
        Estado Operacional
    </label>
    <button id="filtroEstadoButton" type="button" aria-expanded="false" aria-controls="filtroEstadoOpciones"
        class="w-full h-[34px] flex items-center justify-between gap-2 px-3 bg-white border border-slate-200 rounded-xl text-xs outline-none focus:border-primary transition-all font-black uppercase tracking-wider text-slate-600 cursor-pointer">
        <span id="filtroEstadoResumen">Todos</span>
        <span class="material-symbols-outlined text-base leading-none">expand_more</span>
    </button>
    <div id="filtroEstadoOpciones"
        class="hidden absolute left-0 top-full z-30 mt-1 w-64 max-w-[calc(100vw-2rem)] max-h-60 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[11px] font-bold uppercase text-slate-600 hover:bg-slate-50 cursor-pointer">
            <input id="filtroEstadoTodos" type="checkbox" checked
                class="h-3.5 w-3.5 rounded border-slate-300 text-primary focus:ring-primary">
            Todos
        </label>
        @foreach ($estados as $est)
            @php
                $colorEstado = match ((int) $est->id) {
                    1 => 'text-orange-600',
                    2 => 'text-blue-600',
                    3 => 'text-green-600',
                    4 => 'text-red-600',
                    5 => 'text-yellow-600',
                    default => 'text-slate-600',
                };
            @endphp
            <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[11px] font-bold uppercase {{ $colorEstado }} hover:bg-slate-50 cursor-pointer">
                <input type="checkbox" value="{{ $est->id }}" data-label="{{ $est->nombre_estado }}"
                    class="filtro-estado-checkbox h-3.5 w-3.5 rounded border-slate-300 text-primary focus:ring-primary">
                {{ $est->nombre_estado }}
            </label>
        @endforeach
    </div>
</div>
