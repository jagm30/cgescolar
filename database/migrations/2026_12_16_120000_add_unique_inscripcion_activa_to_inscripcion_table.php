<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Garantiza a nivel BD que un alumno tenga como máximo UNA inscripción activa por ciclo.
 *
 * El índice único (alumno_id, ciclo_id) se eliminó para conservar el historial de
 * inscripciones inactivas. Esta columna generada vale 1 cuando la inscripción está
 * activa y NULL cuando no; como los NULL no chocan en un índice único, el historial
 * inactivo sigue permitido pero una segunda inscripción activa en el mismo ciclo
 * es rechazada por la base de datos (doble clic, dos usuarios a la vez, etc.).
 *
 * Si ya existieran duplicados activos, la migración falla al crear el índice y no
 * modifica ningún registro: deben revisarse y corregirse manualmente antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inscripcion', function (Blueprint $table) {
            $table->unsignedTinyInteger('activa_unica')
                ->nullable()
                ->virtualAs('CASE WHEN activo = 1 THEN 1 ELSE NULL END');

            $table->unique(['alumno_id', 'ciclo_id', 'activa_unica'], 'inscripcion_alumno_ciclo_activa_unique');
        });
    }

    public function down(): void
    {
        Schema::table('inscripcion', function (Blueprint $table) {
            $table->dropUnique('inscripcion_alumno_ciclo_activa_unique');
            $table->dropColumn('activa_unica');
        });
    }
};
