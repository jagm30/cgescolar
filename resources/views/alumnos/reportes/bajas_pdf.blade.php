<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Bajas</title>

    <style>
        @page { margin: 10mm 12mm 14mm 12mm; }

        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 10px;
            color: #222;
            margin: 0;
            padding: 0;
        }

        /* ── Encabezado ── */
        .header {
            width: 100%;
            border-bottom: 3px solid #1e4d7b;
            padding-bottom: 6px;
            margin-bottom: 10px;
            border-collapse: collapse;
        }
        .header td { vertical-align: middle; }
        .school-logo { width: 80px; height: auto; display: block; }
        .school-name {
            color: #1e4d7b;
            font-size: 15px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: .5px;
        }
        .school-sub { color: #777; font-size: 10px; margin-top: 2px; }
        .report-title { color: #1e4d7b; font-size: 13px; font-weight: bold; text-align: right; }
        .report-meta { color: #555; font-size: 10px; text-align: right; }

        /* ── Filtros y resumen ── */
        .resumen { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .resumen td { vertical-align: top; }
        .filtros { color: #555; font-size: 10px; }
        .filtros strong { color: #1e4d7b; }
        .pill {
            display: inline-block;
            padding: 3px 10px;
            margin-left: 4px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: bold;
        }
        .pill-total      { background: #1e4d7b; color: #fff; }
        .pill-temporal   { background: #fff8e6; color: #b45309; border: 1px solid #fcd97d; }
        .pill-definitiva { background: #fdecea; color: #b91c1c; border: 1px solid #fca5a5; }

        /* ── Tabla ── */
        .tabla { width: 100%; border-collapse: collapse; }
        .tabla thead { display: table-header-group; }
        .tabla tr { page-break-inside: avoid; }
        .tabla th {
            background: #1e4d7b;
            color: #fff;
            font-size: 9px;
            font-weight: bold;
            padding: 5px 6px;
            border: 1px solid #1e4d7b;
            text-align: left;
        }
        .tabla td {
            padding: 4px 6px;
            border: 1px solid #e0e7ef;
            vertical-align: top;
        }
        .tabla tr:nth-child(even) td { background: #f7fafd; }
        .c-num   { width: 22px; text-align: center; color: #888; }
        .c-fecha { width: 62px; text-align: center; white-space: nowrap; }
        .c-tipo  { width: 62px; text-align: center; }
        .nombre  { font-weight: bold; }
        .detalle { color: #666; font-size: 9px; font-style: italic; margin-top: 2px; }
        .tipo-temporal   { color: #b45309; font-weight: bold; }
        .tipo-definitiva { color: #b91c1c; font-weight: bold; }

        .vacio { text-align: center; color: #888; padding: 30px; font-size: 12px; }
    </style>
</head>
<body>

    {{-- ── Encabezado institucional ── --}}
    <table class="header">
        <tr>
            @if ($base64)
                <td style="width:90px;">
                    <img src="{{ $base64 }}" class="school-logo" alt="Logo">
                </td>
            @endif
            <td style="padding-left:10px;">
                <div class="school-name">{{ $setting->nombre_escuela ?? 'Escuela' }}</div>
                <div class="school-sub">Sistema de Gestión Escolar</div>
            </td>
            <td style="text-align:right;">
                <div class="report-title">Reporte de Alumnos Dados de Baja</div>
                <div class="report-meta">Fecha: {{ now()->translatedFormat('d \d\e F \d\e Y') }}</div>
            </td>
        </tr>
    </table>

    {{-- ── Filtros aplicados y totales ── --}}
    <table class="resumen">
        <tr>
            <td class="filtros">
                @foreach ($filtros as $etiqueta => $valor)
                    <strong>{{ $etiqueta }}:</strong> {{ $valor }}@if (! $loop->last) &nbsp;·&nbsp; @endif
                @endforeach
                @if ($bajas->isNotEmpty())
                    <div style="margin-top:4px;">
                        <strong>Por motivo:</strong>
                        @foreach ($bajas->groupBy(fn ($b) => $b->motivo_categoria->etiqueta())->sortByDesc(fn ($g) => $g->count()) as $motivo => $grupo)
                            {{ $motivo }} ({{ $grupo->count() }})@if (! $loop->last) &nbsp;·&nbsp; @endif
                        @endforeach
                    </div>
                @endif
            </td>
            <td style="text-align:right;white-space:nowrap;">
                <span class="pill pill-total">Total: {{ $bajas->count() }}</span>
                <span class="pill pill-temporal">Temporales: {{ $bajas->where('tipo', 'baja_temporal')->count() }}</span>
                <span class="pill pill-definitiva">Definitivas: {{ $bajas->where('tipo', 'baja_definitiva')->count() }}</span>
            </td>
        </tr>
    </table>

    @if ($bajas->isEmpty())
        <div class="vacio">No se encontraron bajas con los filtros aplicados.</div>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th class="c-num">#</th>
                    <th style="width:80px;">Matrícula</th>
                    <th>Alumno</th>
                    <th style="width:130px;">Grupo</th>
                    <th style="width:60px;">Ciclo</th>
                    <th class="c-tipo">Tipo</th>
                    <th>Motivo</th>
                    <th class="c-fecha">Fecha baja</th>
                    <th style="width:95px;">Registró</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bajas as $baja)
                    <tr>
                        <td class="c-num">{{ $loop->iteration }}</td>
                        <td>{{ $baja->alumno->matricula }}</td>
                        <td class="nombre">
                            {{ trim("{$baja->alumno->ap_paterno} {$baja->alumno->ap_materno} {$baja->alumno->nombre}") }}
                        </td>
                        <td>{{ $baja->grupoEnCiclo()?->nombre_completo ?? '—' }}</td>
                        <td>{{ $baja->ciclo?->nombre ?? '—' }}</td>
                        <td class="c-tipo {{ $baja->tipo === 'baja_temporal' ? 'tipo-temporal' : 'tipo-definitiva' }}">
                            {{ $baja->tipoEtiqueta() }}
                        </td>
                        <td>
                            {{ $baja->motivo_categoria->etiqueta() }}
                            @if ($baja->motivo_detalle)
                                <div class="detalle">{{ $baja->motivo_detalle }}</div>
                            @endif
                        </td>
                        <td class="c-fecha">{{ $baja->fecha_baja->format('d/m/Y') }}</td>
                        <td>{{ $baja->registradoPor?->nombre ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- ── Pie de página con número de página ── --}}
    <script type="text/php">
        if (isset($pdf)) {
            $texto = "Generado el {{ now()->format('d/m/Y H:i') }}  |  {{ $setting->nombre_escuela ?? '' }}  |  Página {PAGE_NUM} de {PAGE_COUNT}";
            $fuente = $fontMetrics->getFont('Helvetica', 'normal');
            $ancho = $fontMetrics->getTextWidth($texto, $fuente, 8);
            $pdf->page_text(($pdf->get_width() - $ancho) / 2 + 40, $pdf->get_height() - 24, $texto, $fuente, 8, [0.6, 0.6, 0.6]);
        }
    </script>

</body>
</html>
