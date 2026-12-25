<x-filament-widgets::widget>
    <x-filament::section
        heading="Top vendedores"
        description="Vendido y cobrado por vendedor en el período."
    >
        @if ($vendedores === [])
            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Sin ventas en este periodo.</p>
        @else
            <div class="grid gap-3">
                @foreach ($vendedores as $vendedor)
                    <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-md bg-gray-100 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                    {{ $vendedor['posicion'] }}
                                </span>
                                <span class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $vendedor['nombre'] }}</span>
                            </div>
                            <span class="shrink-0 text-sm font-semibold text-gray-950 dark:text-white">{{ $vendedor['vendido'] }}</span>
                        </div>

                        <div class="mt-2 h-1.5 w-full rounded-full bg-gray-100 dark:bg-white/10">
                            <div
                                @class([
                                    'h-1.5 rounded-full',
                                    'bg-success-500' => $vendedor['primero'],
                                    'bg-gray-900 dark:bg-gray-300' => ! $vendedor['primero'],
                                ])
                                style="width: {{ $vendedor['ancho'] }}%"
                            ></div>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span>{{ $vendedor['paquetes'] }}</span>
                            <span>Cobrado {{ $vendedor['cobrado'] }}</span>
                            @if ($vendedor['abandonados'])
                                <span class="text-danger-600 dark:text-danger-400">{{ $vendedor['abandonados'] }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
