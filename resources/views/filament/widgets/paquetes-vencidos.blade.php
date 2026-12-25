<x-filament-widgets::widget>
    <a
        href="{{ $url }}"
        class="flex items-center gap-4 rounded-xl border border-danger-200 bg-danger-50 p-4 transition hover:bg-danger-100 dark:border-danger-500/30 dark:bg-danger-500/10 dark:hover:bg-danger-500/20"
    >
        <div class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-danger-100 text-danger-600 dark:bg-danger-500/20 dark:text-danger-400">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-6" />
        </div>

        <div class="min-w-0 flex-1">
            <p class="text-2xl font-semibold text-danger-700 dark:text-danger-400">{{ $cantidad }}</p>
            <p class="text-sm font-medium text-danger-700 dark:text-danger-400">Paquetes vencidos</p>
            <p class="text-xs text-danger-600/80 dark:text-danger-400/80">Requieren atención · {{ $monto }}</p>
        </div>

        <span class="text-sm font-medium text-danger-700 dark:text-danger-400">Ver →</span>
    </a>
</x-filament-widgets::widget>
