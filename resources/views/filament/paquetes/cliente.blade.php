{{-- Iniciales y nombre del cliente --}}
@php
    $nombre = (new \App\Support\FichaPaquete($getRecord()))->cliente()?->nombre ?? 'Sin cliente';
    $iniciales = str($nombre)->squish()->explode(' ')->take(2)->map(fn (string $palabra): string => mb_strtoupper(mb_substr($palabra, 0, 1)))->implode('');
@endphp

<div class="flex items-center gap-3.5">
    <span aria-hidden="true" class="grid size-11 shrink-0 place-items-center rounded-full bg-gray-100 text-sm font-semibold text-gray-950 dark:bg-gray-800 dark:text-white">{{ $iniciales }}</span>
    <div class="min-w-0">
        <p class="text-[0.8125rem] text-gray-600 dark:text-gray-400">Cliente</p>
        <h2 class="text-base font-semibold break-words text-gray-950 dark:text-white">{{ $nombre }}</h2>
    </div>
</div>
