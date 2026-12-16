-- ============================================================================
-- Corrección de la inscripción 626 — alumna 93 (LUISA FERNANDA SANCHEZ GARCIA, 23ADE702)
-- Fecha: 2026-12-16
--
-- Problema:
--   La inscripción 626 se creó automáticamente como "anticipada" en el ciclo CERRADO
--   2025-2026 (sin grupo) al asignar un plan individual para cobrar colegiaturas
--   atrasadas. Después, Cobros (antes del commit c79d0e3) le cargó desayunos y
--   alimentos del ciclo actual 2026-2027.
--
-- Corrección (NO borra registros, NO cambia montos, estados ni pagos):
--   1. Cargos 5551, 5552, 5553 (colegiatura may-jul 2026, ciclo 2025-2026) -> inscripción 93
--   2. Cargos 5641, 5763, 5942 (desayunos/alimentos sep-oct 2026, ciclo 2026-2027) -> inscripción 395
--   3. Inscripción 626 -> activo = 0 (se conserva como historial)
--   4. Cada cambio queda registrado en la tabla auditoria
--
-- Seguridad:
--   Todos los UPDATE/INSERT llevan la condición @ok = 3, que solo se cumple si las tres
--   inscripciones existen con el alumno, ciclo y tipo esperados. Si la base de datos
--   no coincide, el script no modifica nada (0 filas afectadas).
--   Es idempotente: ejecutarlo dos veces no hace cambios la segunda vez.
--
-- Cómo ejecutarlo (phpMyAdmin o cliente mysql):
--   1. Respaldar antes las tablas inscripcion, cargo y auditoria.
--   2. Ejecutar el script completo.
--   3. Revisar el resultado de "VERIFICACIÓN FINAL" (al final).
-- ============================================================================

-- ── VERIFICACIÓN PREVIA ─────────────────────────────────────────────────────
-- Esperado: 93 = ciclo 2 regular activo 0 | 395 = ciclo 3 regular activo 1 | 626 = ciclo 2 anticipada activo 1
SELECT id, alumno_id, ciclo_id, grupo_id, tipo, activo
FROM inscripcion
WHERE id IN (93, 395, 626);

-- Esperado: los 6 cargos con inscripcion_id = 626 y estado = pagado
SELECT id, inscripcion_id, concepto_id, periodo, monto_original, estado
FROM cargo
WHERE id IN (5551, 5552, 5553, 5641, 5763, 5942);

START TRANSACTION;

SET @ok := (
    SELECT COUNT(*)
    FROM inscripcion
    WHERE (id = 93  AND alumno_id = 93 AND ciclo_id = 2)
       OR (id = 395 AND alumno_id = 93 AND ciclo_id = 3 AND activo = 1)
       OR (id = 626 AND alumno_id = 93 AND ciclo_id = 2 AND tipo = 'anticipada')
);

-- ── 1. Colegiaturas may-jul 2026 -> inscripción 93 (ciclo 2025-2026) ────────
INSERT INTO auditoria (usuario_id, tabla_afectada, registro_id, accion, datos_anteriores, datos_nuevos, ip)
SELECT NULL, 'cargo', id, 'update',
       JSON_OBJECT('inscripcion_id', 626),
       JSON_OBJECT('inscripcion_id', 93, 'motivo', 'Corrección inscripción 626: cargo del ciclo 2025-2026'),
       'script-sql'
FROM cargo
WHERE id IN (5551, 5552, 5553) AND inscripcion_id = 626 AND @ok = 3;

UPDATE cargo
SET inscripcion_id = 93
WHERE id IN (5551, 5552, 5553) AND inscripcion_id = 626 AND @ok = 3;

-- ── 2. Desayunos/alimentos sep-oct 2026 -> inscripción 395 (ciclo 2026-2027) ─
INSERT INTO auditoria (usuario_id, tabla_afectada, registro_id, accion, datos_anteriores, datos_nuevos, ip)
SELECT NULL, 'cargo', id, 'update',
       JSON_OBJECT('inscripcion_id', 626),
       JSON_OBJECT('inscripcion_id', 395, 'motivo', 'Corrección inscripción 626: cargo del ciclo 2026-2027'),
       'script-sql'
FROM cargo
WHERE id IN (5641, 5763, 5942) AND inscripcion_id = 626 AND @ok = 3;

UPDATE cargo
SET inscripcion_id = 395
WHERE id IN (5641, 5763, 5942) AND inscripcion_id = 626 AND @ok = 3;

-- ── 3. Inactivar la inscripción 626 (solo si ya no le quedan cargos) ────────
INSERT INTO auditoria (usuario_id, tabla_afectada, registro_id, accion, datos_anteriores, datos_nuevos, ip)
SELECT NULL, 'inscripcion', 626, 'update',
       JSON_OBJECT('activo', 1),
       JSON_OBJECT('activo', 0, 'motivo', 'Inscripción anticipada creada por error en ciclo cerrado 2025-2026'),
       'script-sql'
FROM inscripcion
WHERE id = 626 AND activo = 1 AND @ok = 3
  AND NOT EXISTS (SELECT 1 FROM cargo WHERE inscripcion_id = 626);

UPDATE inscripcion
SET activo = 0
WHERE id = 626 AND activo = 1 AND @ok = 3
  AND NOT EXISTS (SELECT 1 FROM cargo WHERE inscripcion_id = 626);

COMMIT;

-- ── VERIFICACIÓN FINAL ──────────────────────────────────────────────────────
-- Esperado: 5551-5553 -> 93 | 5641, 5763, 5942 -> 395 | estados sin cambio (pagado)
SELECT id, inscripcion_id, concepto_id, periodo, monto_original, estado
FROM cargo
WHERE id IN (5551, 5552, 5553, 5641, 5763, 5942);

-- Esperado: 626 con activo = 0 y 0 cargos
SELECT i.id, i.ciclo_id, i.tipo, i.activo, COUNT(c.id) AS cargos
FROM inscripcion i
LEFT JOIN cargo c ON c.inscripcion_id = i.id
WHERE i.id IN (93, 395, 626)
GROUP BY i.id, i.ciclo_id, i.tipo, i.activo;

-- Esperado: 7 registros de auditoría con ip = 'script-sql'
SELECT id, tabla_afectada, registro_id, accion, datos_nuevos, fecha
FROM auditoria
WHERE ip = 'script-sql' AND registro_id IN (626, 5551, 5552, 5553, 5641, 5763, 5942)
ORDER BY id;
