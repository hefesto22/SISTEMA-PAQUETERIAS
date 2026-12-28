{{-- Mensajes de WhatsApp y cambios de estado en una sola lista --}}
@php
    use App\Support\Formato;

    $ficha = new \App\Support\FichaPaquete($getRecord());
    $actividad = collect($ficha->actividad());
    $pestanas = [
        'todo'     => ['Todo', $actividad->count()],
        'whatsapp' => ['WhatsApp', $actividad->where('tipo', 'whatsapp')->count()],
        'cambio'   => ['Cambios', $actividad->where('tipo', 'cambio')->count()],
    ];

    $circulo = [
        'info'    => 'bg-info-50 text-info-700 dark:bg-info-500/15 dark:text-info-300',
        'success' => 'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-400',
        'warning' => 'bg-warning-50 text-warning-700 dark:bg-warning-500/15 dark:text-warning-400',
        'danger'  => 'bg-danger-50 text-danger-700 dark:bg-danger-500/15 dark:text-danger-400',
        'gray'    => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
    ];
@endphp

<div x-data="{ ver: 'todo' }" @if ($ficha->hayMensajeEnCamino()) wire:poll.4s.visible @endif>
    <x-filament::section heading="Actividad" class="paq-actividad">
        <x-slot name="afterHeader">
            <div role="group" aria-label="Filtrar actividad" class="flex gap-1 rounded-lg bg-gray-100 p-1 dark:bg-gray-950">
                @foreach ($pestanas as $clave => [$texto, $cantidad])
                    <button
                        type="button"
                        x-on:click="ver = '{{ $clave }}'"
                        x-bind:aria-pressed="ver === '{{ $clave }}'"
                        x-bind:class="ver === '{{ $clave }}' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-600 dark:text-gray-400'"
                        class="h-9 rounded-md px-2 whitespace-nowrap sm:px-3 text-[0.8125rem] font-medium outline-none transition focus-visible:ring-2 focus-visible:ring-primary-600 dark:focus-visible:ring-primary-500"
                    >{{ $texto }} ({{ $cantidad }})</button>
                @endforeach
            </div>
        </x-slot>

        <ul class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($actividad as $suceso)
                <li
                    wire:key="suceso-{{ $suceso['tipo'] }}-{{ $loop->remaining }}"
                    x-show="ver === 'todo' || ver === '{{ $suceso['tipo'] }}'"
                    class="flex gap-3.5 py-3.5 first:pt-0 last:pb-0"
                >
                    <span aria-hidden="true" @class(['grid size-9 shrink-0 place-items-center rounded-full', $circulo[$suceso['color']] ?? $circulo['gray']])>
                        <x-filament::icon :icon="$suceso['icono']" class="size-4.5" />
                    </span>

                    <div class="flex min-w-0 flex-1 flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-6">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $suceso['titulo'] }}</p>
                            <p class="text-[0.8125rem] break-words text-gray-600 dark:text-gray-400">{{ $suceso['detalle'] }}</p>

                            @if ($suceso['error'])
                                <p class="text-[0.8125rem] break-words text-danger-700 dark:text-danger-400">{{ $suceso['error'] }}</p>
                            @endif

                            @if ($suceso['reintentar'])
                                <div class="mt-1.5">{{ ($getLivewire()->reintentarEnvioAction)(['envio' => $suceso['reintentar']]) }}</div>
                            @endif
                        </div>

                        <time datetime="{{ $suceso['momento']->toIso8601String() }}" class="shrink-0 text-[0.8125rem] text-gray-600 tabular-nums dark:text-gray-400">
                            {{ Formato::fecha($suceso['momento']) }}, {{ Formato::hora($suceso['momento']) }}
                        </time>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</div>
