{{-- Periodo y vendedor a la vista, junto al buscador. Usan el mismo estado que "Más filtros" --}}
@php
    use App\Enums\Periodo;
    use App\Filament\Resources\Paquetes\Tables\PaquetesTable;
@endphp

<div class="paq-barra hidden flex-wrap items-center gap-2.5 xl:flex">
    <x-filament::input.wrapper>
        <x-filament::input.select wire:model.live="tableFilters.periodo.periodo" aria-label="Periodo">
            @foreach (PaquetesTable::opcionesDePeriodo() as $valor => $texto)
                <option value="{{ $valor }}">{{ $texto }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>

    @if (data_get($this->tableFilters, 'periodo.periodo') === Periodo::Personalizado->value)
        @foreach (['desde' => 'Creado desde', 'hasta' => 'Creado hasta'] as $campo => $texto)
            <x-filament::input.wrapper wire:key="periodo-{{ $campo }}">
                <x-filament::input type="date" wire:model.live.debounce.500ms="tableFilters.periodo.{{ $campo }}" :aria-label="$texto" :title="$texto" />
            </x-filament::input.wrapper>
        @endforeach
    @endif

    @if (! auth()->user()->veSoloLoSuyo())
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="tableFilters.vendedor_id.value" aria-label="Vendedor">
                <option value="">Todos los vendedores</option>
                @foreach (PaquetesTable::vendedores() as $id => $nombre)
                    <option value="{{ $id }}">{{ $nombre }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    @endif
</div>
