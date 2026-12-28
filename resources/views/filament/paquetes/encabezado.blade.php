{{-- Encabezado de la ficha: código, estado y lo que se puede hacer ahora --}}
@php
    use Filament\Support\Icons\Heroicon;
@endphp

<header class="paq-encabezado flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="flex items-start justify-between gap-3">
        <div class="flex min-w-0 flex-col gap-2">
            <x-filament::link :href="$this->volverA" :icon="Heroicon::OutlinedChevronLeft" color="gray" size="sm" class="self-start">
                Volver a Paquetes
            </x-filament::link>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1 class="text-2xl font-bold tracking-tight text-gray-950 sm:text-3xl dark:text-white">{{ $paquete->codigo }}</h1>

                <x-filament::icon-button
                    color="gray"
                    :icon="Heroicon::OutlinedDocumentDuplicate"
                    label="Copiar código"
                    x-data="{
                        async copiar(texto) {
                            try {
                                return await navigator.clipboard.writeText(texto)
                            } catch {
                                {{-- Sin https el navegador no da acceso al portapapeles: va a la antigua --}}
                            }

                            const campo = Object.assign(document.createElement('textarea'), { value: texto })
                            document.body.append(campo)
                            campo.select()
                            document.execCommand('copy')
                            campo.remove()
                        },
                    }"
                    x-on:click="copiar({{ Js::from($paquete->codigo) }}).then(() => $tooltip('Copiado', { theme: $store.theme, timeout: 1500 }))"
                />

                @if ($paquete->estaVencido())
                    <x-filament::badge color="danger" size="lg" :icon="Heroicon::OutlinedExclamationTriangle">
                        Vencido hace {{ \App\Support\Formato::cantidad($paquete->diasVencido(), 'día', 'días') }}
                    </x-filament::badge>
                @else
                    <x-filament::badge :color="$paquete->estado->getColor()" size="lg" :icon="$paquete->estado->getIcon()">
                        {{ $paquete->estado->getLabel() }}
                    </x-filament::badge>
                @endif

                @if ($paquete->trashed())
                    <x-filament::badge color="gray" size="lg" :icon="Heroicon::OutlinedArchiveBox">Archivado</x-filament::badge>
                @endif
            </div>
        </div>

        @if ($menu)
            <div class="shrink-0 sm:hidden">{{ $menu }}</div>
        @endif
    </div>

    @if ($botones->isNotEmpty() || $menu)
        {{-- En el teléfono los botones van a todo lo ancho, con el principal primero --}}
        <div class="paq-acciones flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:gap-3">
            @foreach ($botones as $boton)
                {{ $boton }}
            @endforeach

            @if ($menu)
                <div class="hidden sm:block">{{ $menu }}</div>
            @endif
        </div>
    @endif
</header>
