{{-- Los tres pasos del paquete: listo, pago y despacho --}}
@php
    $pasos = (new \App\Support\FichaPaquete($getRecord()))->pasos();

    $barra = [
        'success' => 'bg-success-500',
        'danger'  => 'bg-danger-500',
        'warning' => 'bg-warning-500',
        'gray'    => 'bg-gray-300 dark:bg-white/20',
    ];

    $titulo = [
        'success' => 'text-gray-950 dark:text-white',
        'danger'  => 'text-danger-700 dark:text-danger-400',
        'warning' => 'text-warning-700 dark:text-warning-400',
        'gray'    => 'text-gray-600 dark:text-gray-300',
    ];
@endphp

<x-filament::section class="paq-avance">
    <ol aria-label="Avance del paquete" class="grid grid-cols-3 gap-3 sm:gap-4">
        @foreach ($pasos as $paso)
            <li class="flex min-w-0 flex-col gap-2.5">
                <span aria-hidden="true" @class(['h-1 rounded-full', $barra[$paso['color']]])></span>
                <span class="flex flex-col gap-0.5">
                    <strong @class(['text-sm font-semibold', $titulo[$paso['color']]])>{{ $paso['titulo'] }}</strong>
                    <span class="text-[0.8125rem] text-gray-600 dark:text-gray-400">
                        {{ $paso['detalle'] }}@if ($paso['hora'])<span class="hidden sm:inline">, {{ $paso['hora'] }}</span>@endif
                    </span>
                </span>
            </li>
        @endforeach
    </ol>
</x-filament::section>
