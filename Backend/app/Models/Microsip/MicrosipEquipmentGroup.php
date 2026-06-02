<?php
declare(strict_types=1);

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MicrosipEquipmentGroup extends Model
{
    protected $table = 'microsip_equipment_groups';

    protected $fillable = ['nombre', 'descripcion', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function equipment(): HasMany
    {
        return $this->hasMany(MicrosipEquipment::class, 'group_id');
    }

    public function authorizers(): BelongsToMany
    {
        return $this->belongsToMany(
            MicrosipAuthorizer::class,
            'microsip_authorizer_groups',
            'group_id',
            'authorizer_id'
        );
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function tieneEquipos(): bool
    {
        return $this->equipment()->exists();
    }

    /** Un grupo siempre debe tener al menos un autorizador activo asignado. */
    public function tieneAutorizadoresActivos(): bool
    {
        return $this->authorizers()->where('activo', true)->exists();
    }
}
