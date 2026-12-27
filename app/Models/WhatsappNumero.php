<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * El número de WhatsApp de un usuario. Los avisos de sus paquetes salen
 * desde aquí mientras esté conectado.
 *
 * @property int $user_id
 * @property string $telefono
 * @property string|null $meta_id
 * @property bool $simulado
 * @property CarbonInterface $conectado_at
 * @property CarbonInterface|null $desconectado_at
 */
class WhatsappNumero extends Model
{
    use LogsActivity;

    protected $table = 'whatsapp_numeros';

    /** @var list<string> */
    protected $fillable = ['user_id', 'telefono', 'meta_id', 'simulado', 'conectado_at', 'desconectado_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'simulado'        => 'boolean',
            'conectado_at'    => 'datetime',
            'desconectado_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function estaConectado(): bool
    {
        return $this->desconectado_at === null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['telefono', 'conectado_at', 'desconectado_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName): string => "Número de WhatsApp {$eventName}");
    }

    /**
     * @param Builder<WhatsappNumero> $query
     *
     * @return Builder<WhatsappNumero>
     */
    public function scopeConectados(Builder $query): Builder
    {
        return $query->whereNull('desconectado_at');
    }
}
