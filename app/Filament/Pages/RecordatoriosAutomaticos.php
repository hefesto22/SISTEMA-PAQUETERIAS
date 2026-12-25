<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\EstadoPaquete;
use App\Models\User;
use App\Models\WhatsappAjuste;
use App\Models\WhatsappPlantilla;
use App\Models\WhatsappReglaEstado;
use App\Services\AvisosWhatsApp;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Qué mensajes salen solos: el recordatorio alrededor del vencimiento y el
 * aviso cuando un paquete llega a cada estado.
 *
 * @property Schema $form
 */
class RecordatoriosAutomaticos extends Page
{
    protected string $view = 'filament.pages.recordatorios-automaticos';

    protected static ?string $slug = 'recordatorios-automaticos';

    protected static ?string $title = 'Recordatorios automáticos';

    protected static ?string $navigationLabel = 'Recordatorios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?int $navigationSort = 1;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationGroup(): string
    {
        return 'WhatsApp';
    }

    public static function canAccess(): bool
    {
        $usuario = auth()->user();

        return $usuario instanceof User && $usuario->esAdministrador();
    }

    public function getSubheading(): string
    {
        return app(AvisosWhatsApp::class)->esSimulado()
            ? 'Modo de prueba: WhatsApp no está conectado y ningún mensaje le llega a los clientes.'
            : 'Mensajes que salen sin que nadie los mande.';
    }

    public function mount(): void
    {
        $ajuste = WhatsappAjuste::actual();
        $reglas = WhatsappReglaEstado::query()->get()->keyBy(fn (WhatsappReglaEstado $regla): string => $regla->estado->value);

        $estados = [];

        foreach (EstadoPaquete::cases() as $estado) {
            $estados[$estado->value] = [
                'activa'       => $reglas->get($estado->value)->activa ?? false,
                'plantilla_id' => $reglas->get($estado->value)?->plantilla_id,
            ];
        }

        $this->form->fill([
            'vencimiento_activo'       => $ajuste->vencimiento_activo,
            'vencimiento_plantilla_id' => $ajuste->vencimiento_plantilla_id,
            'vencimiento_hora'         => $ajuste->vencimiento_hora,
            'vencimiento_dias'         => array_map(strval(...), $ajuste->vencimiento_dias),
            'estados'                  => $estados,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Aviso de vencimiento')
                    ->description('Se manda una vez al día a los paquetes pendientes que estén por vencer o recién vencidos.')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->schema([
                        Toggle::make('vencimiento_activo')
                            ->label('Enviar recordatorios de vencimiento')
                            ->live()
                            ->columnSpanFull(),
                        self::plantilla('vencimiento_plantilla_id', 'vencimiento_activo'),
                        TimePicker::make('vencimiento_hora')
                            ->label('Hora de envío')
                            ->helperText('Hora de Honduras.')
                            ->seconds(false)
                            ->format('H:i')
                            ->required(),
                        CheckboxList::make('vencimiento_dias')
                            ->label('Días')
                            ->options(WhatsappAjuste::DIAS)
                            ->columns(['default' => 2, 'lg' => 5])
                            ->required(fn (Get $get): bool => (bool) $get('vencimiento_activo'))
                            ->columnSpanFull(),
                    ])
                    ->columns(['md' => 2]),

                Section::make('Por cambio de estado')
                    ->description('Se manda en el momento en que el paquete llega a ese estado.')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->schema(array_map(self::filaDeEstado(...), EstadoPaquete::cases())),
            ]);
    }

    public function save(): void
    {
        /** @var array<string, mixed> $datos */
        $datos = $this->form->getState();

        /** @var array<string, array{activa?: bool, plantilla_id?: int|string|null}> $estados */
        $estados = (array) $datos['estados'];

        DB::transaction(function () use ($datos, $estados): void {
            $dias = array_map(intval(...), array_values((array) $datos['vencimiento_dias']));
            sort($dias);

            WhatsappAjuste::actual()->fill([
                'vencimiento_activo'       => (bool) $datos['vencimiento_activo'],
                'vencimiento_plantilla_id' => $datos['vencimiento_plantilla_id'] ?? null,
                'vencimiento_hora'         => substr((string) $datos['vencimiento_hora'], 0, 5),
                'vencimiento_dias'         => $dias,
            ])->save();

            foreach ($estados as $estado => $regla) {
                WhatsappReglaEstado::query()->updateOrCreate(
                    ['estado' => $estado],
                    [
                        'activa'       => (bool) ($regla['activa'] ?? false),
                        'plantilla_id' => $regla['plantilla_id'] ?? null,
                    ],
                );
            }
        });

        Notification::make()
            ->success()
            ->title('Recordatorios guardados')
            ->send();
    }

    private static function filaDeEstado(EstadoPaquete $estado): Grid
    {
        return Grid::make(['md' => 2])
            ->schema([
                Toggle::make("estados.{$estado->value}.activa")
                    ->label($estado->getLabel())
                    ->helperText($estado === EstadoPaquete::Pendiente ? 'Al crear el paquete.' : null)
                    ->live(),
                self::plantilla("estados.{$estado->value}.plantilla_id", "estados.{$estado->value}.activa")
                    ->hiddenLabel()
                    ->placeholder('Elige una plantilla'),
            ]);
    }

    private static function plantilla(string $campo, string $interruptor): Select
    {
        return Select::make($campo)
            ->label('Plantilla')
            ->options(fn (): array => WhatsappPlantilla::query()->activas()->orderBy('nombre')->pluck('nombre', 'id')->all())
            ->native(false)
            ->required(fn (Get $get): bool => (bool) $get($interruptor));
    }
}
