{{-- Marca por defecto mientras no se suba un logo en Configuración: ícono de Filament (Heroicon) + nombre del panel --}}
<div class="flex items-center gap-2.5">
    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gray-950 text-white shadow-sm dark:bg-white dark:text-gray-950">
        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedCube" class="size-5" />
    </span>
    <span class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
        {{ filament()->getBrandName() }}
    </span>
</div>
