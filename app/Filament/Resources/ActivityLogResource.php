<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Enums\EstadoPaquete;
use App\Filament\Resources\ActivityLogResource\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogResource\Pages\ViewActivityLog;
use App\Models\User;
use App\Support\Formato;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'Registro de actividad';

    protected static ?string $pluralModelLabel = 'Registros de actividad';

    protected static ?string $navigationLabel = 'Registros de actividad';

    protected static ?int $navigationSort = 99;

    /** Nombre en pantalla de los campos que registra cada modelo. */
    private const CAMPOS = [
        'precio'           => 'Precio',
        'cantidad_prendas' => 'Prendas',
        'dias_gracia'      => 'Días de gracia',
        'estado'           => 'Estado',
        'vendedor_id'      => 'Vendedor',
        'nombre'           => 'Nombre',
        'name'             => 'Nombre',
        'email'            => 'Correo',
        'phone'            => 'Teléfono',
        'telefono'         => 'Teléfono',
        'is_active'        => 'Usuario activo',
        'activa'           => 'Activa',
        'cuerpo'           => 'Texto',
        'conectado_at'     => 'Conectado',
        'desconectado_at'  => 'Desconectado',
    ];

    public static function getNavigationGroup(): ?string
    {
        return 'Sistema';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('log_name')
                    ->label('Tipo')
                    ->badge()
                    ->color('primary')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Descripción')
                    ->searchable()
                    ->limit(50),
                TextColumn::make('subject_type')
                    ->label('Modelo')
                    ->formatStateUsing(fn (?string $state): string => $state ? class_basename($state) : '—')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('causer.name')
                    ->label('Realizado por')
                    ->placeholder('Sistema')
                    ->searchable()
                    ->icon('heroicon-o-user'),
                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('log_name')
                    ->label('Tipo de log')
                    ->options(fn () => Activity::distinct()->pluck('log_name', 'log_name')->toArray()),
                SelectFilter::make('subject_type')
                    ->label('Modelo')
                    ->options(fn () => Activity::distinct()
                        ->whereNotNull('subject_type')
                        ->pluck('subject_type')
                        ->mapWithKeys(fn ($type) => [$type => class_basename($type)])
                        ->toArray()),
                Filter::make('created_at')
                    ->indicateUsing(function (array $data): ?string {
                        if ($data['from'] ?? null) {
                            return 'Desde: '.$data['from'];
                        }

                        return null;
                    })
                    ->schema([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('until')->label('Hasta'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detalle de Actividad')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('log_name')
                                ->label('Tipo de log')
                                ->badge()
                                ->color('primary'),
                            TextEntry::make('description')
                                ->label('Descripción'),
                            TextEntry::make('subject_type')
                                ->label('Modelo afectado')
                                ->formatStateUsing(fn (?string $state): string => $state ? class_basename($state) : '—'),
                            TextEntry::make('subject_id')
                                ->label('ID del registro'),
                            TextEntry::make('causer.name')
                                ->label('Realizado por')
                                ->placeholder('Sistema'),
                            TextEntry::make('created_at')
                                ->label('Fecha y hora')
                                ->dateTime('d/m/Y H:i:s'),
                        ]),
                    ]),

                Section::make('Cambios Realizados')
                    ->icon('heroicon-o-document-magnifying-glass')
                    ->collapsible()
                    ->schema([
                        Grid::make(2)->schema([
                            self::valores('old', 'Antes'),
                            self::valores('attributes', 'Después'),
                        ]),
                    ]),
            ]);
    }

    private static function valores(string $clave, string $etiqueta): KeyValueEntry
    {
        return KeyValueEntry::make($clave)
            ->label($etiqueta)
            ->keyLabel('Campo')
            ->valueLabel('Valor')
            ->state(function (Activity $record) use ($clave): array {
                $valores = [];

                foreach ((array) $record->getExtraProperty($clave, []) as $campo => $valor) {
                    $valores[self::CAMPOS[$campo] ?? (string) $campo] = self::legible((string) $campo, $valor);
                }

                return $valores;
            })
            ->placeholder('Sin datos');
    }

    private static function legible(string $campo, mixed $valor): string
    {
        return match (true) {
            $valor === null, $valor === '' => '—',
            is_bool($valor)                => $valor ? 'Sí' : 'No',
            ! is_scalar($valor)            => (string) json_encode($valor, JSON_UNESCAPED_UNICODE),
            $campo === 'estado'            => EstadoPaquete::tryFrom((string) $valor)?->getLabel() ?? (string) $valor,
            $campo === 'precio'            => Formato::lempiras((float) $valor),
            $campo === 'vendedor_id'       => User::query()->whereKey($valor)->value('name') ?? "Usuario {$valor}",
            default                        => (string) $valor,
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
            'view'  => ViewActivityLog::route('/{record}'),
        ];
    }
}
