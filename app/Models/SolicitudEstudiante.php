<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['nombre_completo', 'carrera', 'ci_numero', 'ci_complemento', 'ru', 'celular', 'correo_institucional', 'unidad_destino', 'asunto', 'archivo_path', 'estado', 'ip_origen', 'received_at'])]
class SolicitudEstudiante extends Model
{
    use HasUuids;

    protected $table = 'solicitudes_estudiantes';

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    public function uniqueIds(): array { return ['public_id']; }

    public function getRouteKeyName(): string { return 'public_id'; }

    public function careerUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'carrera', 'acronym');
    }

    public function destinationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'unidad_destino');
    }

    public function document(): HasOne
    {
        return $this->hasOne(Document::class, 'solicitud_estudiante_id');
    }
}
