<?php

namespace App\Models;

use App\Enums\TipoInscripcion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Alumno extends Model
{
    protected $table = 'alumno';

    public $timestamps = false;

    protected $fillable = [
        'familia_id',
        'matricula',
        'nombre',
        'ap_paterno',
        'ap_materno',
        'fecha_nacimiento',
        'curp',
        'genero',
        'estado',
        'foto_url',
        'observaciones',
        'fecha_inscripcion',
        'fecha_baja',
        // Domicilio
        'calle',
        'colonia',
        'codigo_postal',
        'ciudad',
        'estado_residencia',
        'religion',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'fecha_inscripcion' => 'date',
        'fecha_baja' => 'date',
        'creado_at' => 'datetime',
    ];

    // ── Scopes ──────────────────────────────────────────

    public function scopeActivo($query)
    {
        return $query->where('estado', 'activo');
    }

    /**
     * Búsqueda por nombre sin importar el orden de las palabras.
     * Cada palabra del término debe aparecer en alguno de los campos
     * nombre, ap_paterno o ap_materno, o bien en matricula/curp.
     */
    public function scopeBusqueda($query, string $termino)
    {
        $palabras = array_filter(explode(' ', trim($termino)));

        foreach ($palabras as $palabra) {
            $like = "%{$palabra}%";
            $query->where(fn ($q) => $q
                ->where('nombre',     'like', $like)
                ->orWhere('ap_paterno', 'like', $like)
                ->orWhere('ap_materno', 'like', $like)
                ->orWhere('matricula',  'like', $like)
                ->orWhere('curp',       'like', $like)
            );
        }

        return $query;
    }

    // ── Helpers ──────────────────────────────────────────

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->ap_paterno} {$this->ap_materno}");
    }

    public function getEdadAttribute(): int
    {
        return $this->fecha_nacimiento->age;
    }

    /** Hermanos del alumno (misma familia, diferente id) */
    public function hermanos()
    {
        if (! $this->familia_id) {
            return collect();
        }

        return static::where('familia_id', $this->familia_id)
            ->where('id', '!=', $this->id)
            ->get();
    }

    /**
     * Inscripción regular activa (en el ciclo vigente).
     * Prioriza el ciclo con estado='activo'; si no hay, devuelve la más reciente regular activa.
     */
    public function inscripcionActiva(): ?Inscripcion
    {
        return $this->inscripciones()
            ->where('activo', true)
            ->where('tipo', TipoInscripcion::Regular)
            ->whereHas('ciclo', fn ($q) => $q->where('estado', 'activo'))
            ->latest('id')
            ->first()
            ?? $this->inscripciones()
                ->where('activo', true)
                ->where('tipo', TipoInscripcion::Regular)
                ->latest('id')
                ->first();
    }

    /**
     * Inscripción anticipada activa (ciclo próximo, aún en configuración).
     */
    public function inscripcionAnticipada(): ?Inscripcion
    {
        return $this->inscripciones()
            ->where('activo', true)
            ->where('tipo', TipoInscripcion::Anticipada)
            ->latest('id')
            ->first();
    }

    // ── Relaciones ───────────────────────────────────────

    public function familia(): BelongsTo
    {
        return $this->belongsTo(Familia::class, 'familia_id');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(Inscripcion::class, 'alumno_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoAlumno::class, 'alumno_id');
    }

    public function becas(): HasMany
    {
        return $this->hasMany(BecaAlumno::class, 'alumno_id');
    }

    public function asignacionesPlanes(): HasMany
    {
        return $this->hasMany(AsignacionPlan::class, 'alumno_id');
    }

    public function historialBajas(): HasMany
    {
        return $this->hasMany(HistorialBaja::class, 'alumno_id')->orderByDesc('fecha_baja');
    }

    /** Contactos vinculados al alumno (vía alumno_contacto) */
    public function contactos(): BelongsToMany
    {
        return $this->belongsToMany(
            ContactoFamiliar::class,
            'alumno_contacto',
            'alumno_id',
            'contacto_id'
        )->withPivot([
            'parentesco',
            'tipo',
            'orden',
            'autorizado_recoger',
            'es_responsable_pago',
            'tiene_acceso_portal',
            'activo',
        ])->orderByPivot('orden');
    }

    /** Solo contactos autorizados para recoger */
    public function contactosAutorizados(): BelongsToMany
    {
        return $this->contactos()->wherePivot('autorizado_recoger', true);
    }

    /** Contacto responsable de pagos */
    public function responsablePago(): BelongsToMany
    {
        return $this->contactos()->wherePivot('es_responsable_pago', true);
    }

    // ── Expediente médico ────────────────────────────────

    public function fichaMedica(): HasOne
    {
        return $this->hasOne(FichaMedica::class, 'alumno_id');
    }

    public function condicionesMedicas(): HasMany
    {
        return $this->hasMany(CondicionMedica::class, 'alumno_id')->where('activo', true);
    }

    public function medicamentosAutorizados(): HasMany
    {
        return $this->hasMany(MedicamentoAutorizado::class, 'alumno_id')->where('activo', true);
    }
}
