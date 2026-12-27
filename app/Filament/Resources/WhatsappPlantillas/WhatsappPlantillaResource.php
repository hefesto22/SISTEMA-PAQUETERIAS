<?php

declare(strict_types=1);

namespace App\Filament\Resources\WhatsappPlantillas;

use App\Enums\EstadoPlantillaMeta;
use App\Filament\Resources\WhatsappPlantillas\Pages\ManageWhatsappPlantillas;
use App\Models\WhatsappPlantilla;
use App\Services\AvisosWhatsApp;
use App\Support\Formato;
use App\WhatsApp\Meta\TextoMeta;
use App\WhatsApp\VariablesDePlantilla;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * Textos de los mensajes de WhatsApp.
 */
class WhatsappPlantillaResource extends Resource
{
    protected static ?string $model = WhatsappPlantilla::class;

    protected static ?string $slug = 'plantillas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'plantilla';

    protected static ?string $pluralModelLabel = 'plantillas';

    protected static ?string $navigationLabel = 'Plantillas';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): string
    {
        return 'WhatsApp';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('nombre')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(100),
                TextInput::make('clave')
                    ->label('Clave')
                    ->helperText('Minúsculas, números y guion bajo. No se puede cambiar después.')
                    ->placeholder('paquete_despachado')
                    ->required()
                    ->maxLength(60)
                    ->regex('/^[a-z0-9_]+$/')
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit'),
                Textarea::make('cuerpo')
                    ->label('Mensaje')
                    ->rows(8)
                    ->required()
                    ->maxLength(1024)
                    ->live(onBlur: true)
                    ->helperText('Variables: '.implode(', ', array_map(
                        fn (string $variable): string => '{{'.$variable.'}}',
                        array_keys(VariablesDePlantilla::DISPONIBLES),
                    )))
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $desconocidas = VariablesDePlantilla::desconocidas((string) $value);

                        if ($desconocidas !== []) {
                            $fail('Esta variable no existe: {{'.implode('}}, {{', $desconocidas).'}}');
                        } elseif (($problema = TextoMeta::problema((string) $value)) !== null) {
                            $fail($problema);
                        }
                    }),
                TextEntry::make('vista_previa')
                    ->label('Así se verá')
                    ->state(fn (Get $get): ?HtmlString => filled($get('cuerpo'))
                        ? Formato::parrafos(VariablesDePlantilla::ejemplo((string) $get('cuerpo')))
                        : null)
                    ->placeholder('Escribe el mensaje para ver un ejemplo.')
                    ->extraAttributes(['class' => 'rounded-lg bg-gray-50 p-3 dark:bg-white/5']),
                Toggle::make('activa')
                    ->label('Activa')
                    ->helperText('Una plantilla inactiva no se envía, aunque un recordatorio la use.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nombre')
                    ->label('Plantilla')
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (WhatsappPlantilla $record): string => $record->clave),
                TextColumn::make('cuerpo')
                    ->label('Mensaje')
                    ->limit(60)
                    ->color('gray')
                    ->visibleFrom('md'),
                TextColumn::make('meta_estado')
                    ->label('En Meta')
                    ->badge()
                    ->state(fn (WhatsappPlantilla $record): EstadoPlantillaMeta|string => $record->cambioDesdeLaRevision()
                        ? 'Cambió: falta enviarla'
                        : $record->meta_estado ?? 'Sin enviar')
                    ->color(fn (EstadoPlantillaMeta|string $state): string => $state instanceof EstadoPlantillaMeta ? $state->getColor() : 'gray')
                    ->tooltip(fn (WhatsappPlantilla $record): ?string => $record->meta_motivo)
                    ->visible(fn (): bool => ! app(AvisosWhatsApp::class)->esSimulado()),
                IconColumn::make('activa')
                    ->label('Activa')
                    ->boolean(),
            ])
            ->defaultSort('id')
            ->paginated(false)
            ->recordActions([
                EditAction::make()
                    ->modalWidth('xl'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageWhatsappPlantillas::route('/'),
        ];
    }
}
