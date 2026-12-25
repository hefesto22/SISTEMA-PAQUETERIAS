<?php

declare(strict_types=1);

namespace App\Filament\Resources\Clientes\Schemas;

use App\Filament\Schemas\Components\TelefonoHondurasField;
use App\Models\ClienteTelefono;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class ClienteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos básicos')
                    ->schema([
                        TextInput::make('nombre')
                            ->label('Nombre')
                            ->placeholder('Nombre completo del cliente')
                            ->helperText('Si viene de WhatsApp con emojis o símbolos, aquí se puede corregir.')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('email')
                            ->label('Correo')
                            ->placeholder('correo@ejemplo.com')
                            ->email()
                            ->maxLength(255),
                    ])
                    ->columns(2),

                Section::make('Teléfonos')
                    ->schema([
                        Repeater::make('telefonos')
                            ->hiddenLabel()
                            ->relationship()
                            ->schema([
                                TelefonoHondurasField::make('numero', 'Teléfono', required: true)
                                    ->unique(ClienteTelefono::class, 'numero', ignoreRecord: true)
                                    ->validationMessages([
                                        'unique' => 'Este teléfono ya pertenece a otro cliente.',
                                    ]),
                                Toggle::make('es_principal')
                                    ->label('Principal')
                                    ->inline(false),
                            ])
                            ->columns(2)
                            ->defaultItems(1)
                            ->minItems(1)
                            ->reorderable(false)
                            ->addActionLabel('Agregar teléfono'),
                    ]),

                Section::make('Direcciones')
                    ->schema([
                        Repeater::make('direcciones')
                            ->hiddenLabel()
                            ->relationship()
                            ->schema([
                                Select::make('departamento')
                                    ->label('Departamento')
                                    ->options(fn (): array => config()->array('honduras.localizacion.departamentos'))
                                    ->searchable()
                                    ->required(),
                                TextInput::make('ciudad')
                                    ->label('Ciudad / municipio')
                                    ->required()
                                    ->maxLength(100),
                                Textarea::make('direccion')
                                    ->label('Dirección')
                                    ->placeholder('Colonia, calle, casa…')
                                    ->rows(2)
                                    ->required()
                                    ->columnSpanFull(),
                                Toggle::make('es_principal')
                                    ->label('Principal'),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->addActionLabel('Agregar dirección'),
                    ]),

                Section::make('Administración')
                    ->schema([
                        Select::make('vendedor_id')
                            ->label('Vendedor asignado')
                            ->relationship(
                                'vendedor',
                                'name',
                                fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->where('name', User::ROL_VENDEDOR)),
                            )
                            ->searchable()
                            ->preload()
                            ->placeholder('Sin asignar')
                            // Un vendedor no elige: el cliente queda a su nombre (se fuerza al guardar)
                            ->hidden(fn (): bool => self::usuario()->veSoloLoSuyo()),
                        Textarea::make('notas')
                            ->label('Notas internas')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }

    private static function usuario(): User
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        return $usuario;
    }
}
