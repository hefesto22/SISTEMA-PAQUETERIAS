{{-- Un paquete en pantallas chicas: lo mismo que la fila, en una tarjeta --}}
@php
    $paquete = $getRecord();
    $plazo = (new \App\Support\FichaPaquete($paquete))->plazoEnLaLista();
    $vencido = $paquete->estaVencido();

    $color = [
        'danger'  => 'text-danger-700 dark:text-danger-400',
        'warning' => 'text-warning-700 dark:text-warning-400',
        'gray'    => 'text-gray-600 dark:text-gray-400',
    ][$plazo['color']] ?? 'text-gray-950 dark:text-white';
@endphp

<div class="paq-tarjeta flex w-full flex-col gap-2 whitespace-normal">
    <div class="flex items-center justify-between gap-3">
        <span class="text-[0.8125rem] font-medium text-gray-600 dark:text-gray-400">{{ $paquete->codigo }}</span>
        <x-filament::badge
            :color="$vencido ? 'danger' : $paquete->estado->getColor()"
            :icon="$vencido ? \Filament\Support\Icons\Heroicon::OutlinedExclamationTriangle : $paquete->estado->getIcon()"
        >{{ $vencido ? 'Vencido' : $paquete->estado->getLabel() }}</x-filament::badge>
    </div>

    <div class="flex items-baseline justify-between gap-3 text-base text-gray-950 dark:text-white">
        <span class="min-w-0 font-semibold break-words">{{ $deUnCliente ? \App\Support\Formato::cantidad($paquete->cantidad_prendas, 'prenda', 'prendas') : ($paquete->cliente?->nombre ?? 'Sin cliente') }}</span>
        <span class="shrink-0 font-bold tabular-nums">{{ \App\Support\Formato::lempiras($paquete->precio) }}</span>
    </div>

    <div class="flex justify-between gap-3 text-[0.8125rem]">
        <span class="text-gray-600 dark:text-gray-400">{{ $deUnCliente ? ucfirst((string) $paquete->created_at?->diffForHumans()) : \App\Support\Formato::cantidad($paquete->cantidad_prendas, 'prenda', 'prendas') }}</span>
        <span @class(['font-medium', $color])>{{ $plazo['texto'] }}</span>
    </div>
</div>
