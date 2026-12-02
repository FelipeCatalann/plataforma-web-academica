<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnioEscolar extends Model
{
    protected $table = 'anios_escolares';

    protected $primaryKey = 'anio';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'anio',
        'estado',
        'es_actual',
        'cerrado_en',
        'cerrado_por',
    ];

    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'es_actual' => 'boolean',
            'cerrado_en' => 'datetime',
        ];
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }

    public function esCerrado(): bool
    {
        return $this->estado === 'cerrado';
    }
}
