<?php
declare(strict_types=1);

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MicrosipEquipment extends Model
{
    protected $table = 'microsip_equipment';

    protected $fillable = ['nombre', 'hostname', 'group_id', 'activo', 'assigned', 'notas'];

    protected $casts = [
        'activo'   => 'boolean',
        'assigned' => 'boolean',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(MicrosipEquipmentGroup::class, 'group_id');
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    /** Busca un equipo activo por el hostname exacto que manda la app C#. */
    public static function findByHostname(string $hostname): ?self
    {
        return self::where('hostname', $hostname)->where('activo', true)->first();
    }
}
