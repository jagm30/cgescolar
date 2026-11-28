@extends('layouts.master')

@section('page_title', 'Portal de padres')
@section('page_subtitle', 'Resumen familiar')

@section('breadcrumb')
    <li class="active">Portal</li>
@endsection

@push('styles')
    @include('portal._styles')
    <style>
        /* ── Bienvenida ── */
        .db-hero {
            background: linear-gradient(135deg, #1f4e78 0%, #3c8dbc 100%);
            border-radius: 14px;
            padding: 22px 18px;
            margin-bottom: 16px;
            color: #fff;
        }
        .db-hero-saludo {
            font-size: 13px;
            font-weight: 600;
            color: rgba(255,255,255,.7);
            text-transform: uppercase;
            letter-spacing: .06em;
            margin-bottom: 4px;
        }
        .db-hero-nombre {
            font-size: 24px;
            font-weight: 800;
            margin: 0 0 6px;
            line-height: 1.2;
        }
        .db-hero-sub {
            font-size: 13px;
            color: rgba(255,255,255,.72);
            margin: 0;
        }

        /* ── Alerta vencidos ── */
        .db-alerta {
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 10px;
            padding: 13px 16px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            font-weight: 600;
            color: #b91c1c;
        }
        .db-alerta i { font-size: 22px; flex-shrink: 0; }

        /* ── Sección titulo ── */
        .db-section-title {
            font-size: 17px;
            font-weight: 800;
            color: #1a2634;
            margin: 0 0 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .db-section-link {
            font-size: 13px;
            font-weight: 600;
            color: #3c8dbc;
            text-decoration: none !important;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .db-section-link:hover { color: #1f4e78; }

        /* ── Tarjeta de hijo (compacta) ── */
        .db-hijo {
            background: #fff;
            border: 1px solid #e4eaf0;
            border-radius: 12px;
            margin-bottom: 12px;
            overflow: hidden;
            box-shadow: 0 1px 4px rgba(0,0,0,.04);
        }
        .db-hijo-header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px 12px;
        }
        .db-hijo-avatar {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            background: #e8f0fb;
            color: #3c8dbc;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }
        .db-hijo-nombre {
            font-size: 16px;
            font-weight: 700;
            color: #1a2634;
            margin: 0 0 3px;
            line-height: 1.2;
        }
        .db-hijo-grupo {
            font-size: 12px;
            color: #7b8794;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .db-hijo-acciones {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            border-top: 1px solid #f0f3f7;
        }
        .db-hijo-accion {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 12px 6px;
            border-right: 1px solid #f0f3f7;
            text-decoration: none !important;
            font-size: 11px;
            font-weight: 700;
            color: #4a5568;
            transition: background .15s;
            text-align: center;
            line-height: 1.3;
        }
        .db-hijo-accion:last-child { border-right: none; }
        .db-hijo-accion:hover { background: #f8fafc; }
        .db-hijo-accion-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
        }
        .db-accion-azul  .db-hijo-accion-icon { background: #dbeafe; color: #1d4ed8; }
        .db-accion-verde .db-hijo-accion-icon { background: #d1fae5; color: #065f46; }
        .db-accion-rojo  .db-hijo-accion-icon { background: #fdecea; color: #b91c1c; }
        .db-accion-azul  { color: #1d4ed8; }
        .db-accion-verde { color: #065f46; }
        .db-accion-rojo  { color: #b91c1c; }

        /* ── Sin hijos ── */
        .db-empty {
            background: #fff;
            border: 1px solid #e4eaf0;
            border-radius: 12px;
            text-align: center;
            padding: 40px 20px;
            color: #9aa5b4;
            margin-bottom: 16px;
        }
        .db-empty i { font-size: 48px; color: #d1d9e0; display: block; margin-bottom: 12px; }
        .db-empty p { font-size: 15px; margin: 0; }

        /* ── Accesos rápidos ── */
        .db-accesos {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        .db-acceso {
            background: #fff;
            border: 1px solid #e4eaf0;
            border-radius: 12px;
            padding: 16px 14px;
            text-decoration: none !important;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            text-align: center;
            transition: box-shadow .15s, background .15s;
            box-shadow: 0 1px 4px rgba(0,0,0,.04);
        }
        .db-acceso:hover { background: #f8fafc; box-shadow: 0 3px 10px rgba(0,0,0,.08); }
        .db-acceso-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }
        .db-acceso-titulo {
            font-size: 14px;
            font-weight: 700;
            color: #1a2634;
        }
        .db-acceso-desc {
            font-size: 12px;
            color: #9aa5b4;
            line-height: 1.3;
        }

        @media (max-width: 420px) {
            .db-hero-nombre { font-size: 20px; }
            .db-stat-value  { font-size: 18px; }
        }
    </style>
@endpush

@section('content')

    {{-- ── Bienvenida ── --}}
    <div class="db-hero">
        <div class="db-hero-saludo">Bienvenido(a)</div>
        <div class="db-hero-nombre">{{ auth()->user()->nombre }}</div>
        <div class="db-hero-sub">
            Aquí puedes consultar la información escolar y financiera de tus hijos.
        </div>
    </div>

    {{-- ── Alerta si hay cargos vencidos ── --}}
    @if ($resumen['cargos_vencidos'] > 0)
        <div class="db-alerta">
            <i class="fa fa-exclamation-circle"></i>
            <div>
                Tienes <strong>{{ $resumen['cargos_vencidos'] }} cargo(s) vencido(s)</strong>.
                Revisa el estado de cuenta de tus hijos para más detalles.
            </div>
        </div>
    @endif


    {{-- ── Mis hijos ── --}}
    <div class="db-section-title">
        <span>Mis hijos</span>
        @if ($alumnos->count() > 0)
            <a href="{{ route('portal.hijos') }}" class="db-section-link">
                Ver todos <i class="fa fa-chevron-right"></i>
            </a>
        @endif
    </div>

    @forelse ($alumnos as $alumno)
        @php
            $inscripcion = $alumno->inscripciones->where('activo', true)->first();
            $grupo       = $inscripcion?->grupo;
        @endphp
        <div class="db-hijo">
            <div class="db-hijo-header">
                <div class="db-hijo-avatar">
                    @if ($alumno->foto_url)
                        <img src="{{ asset('storage/' . $alumno->foto_url) }}"
                             alt="{{ $alumno->nombre_completo }}"
                             style="width:46px;height:46px;border-radius:50%;object-fit:cover;">
                    @else
                        <i class="fa fa-user"></i>
                    @endif
                </div>
                <div style="flex:1;min-width:0;">
                    <div class="db-hijo-nombre">{{ $alumno->nombre_completo }}</div>
                    <div class="db-hijo-grupo">
                        <i class="fa fa-graduation-cap"></i>
                        @if ($grupo)
                            {{ $grupo->grado->nivel->nombre ?? '' }}
                            {{ $grupo->grado->nombre ?? '' }}
                            {{ $grupo->nombre }}
                        @else
                            Sin grupo activo
                        @endif
                    </div>
                </div>
            </div>
            <div class="db-hijo-acciones">
                <a href="{{ route('portal.estado-cuenta', $alumno->id) }}"
                   class="db-hijo-accion db-accion-azul">
                    <div class="db-hijo-accion-icon"><i class="fa fa-file-text-o"></i></div>
                    Estado de cuenta
                </a>
                <a href="{{ route('portal.historial-pagos', $alumno->id) }}"
                   class="db-hijo-accion db-accion-verde">
                    <div class="db-hijo-accion-icon"><i class="fa fa-credit-card"></i></div>
                    Historial de pagos
                </a>
                <a href="{{ route('portal.hijos.expediente', $alumno->id) }}"
                   class="db-hijo-accion db-accion-rojo">
                    <div class="db-hijo-accion-icon"><i class="fa fa-heartbeat"></i></div>
                    Expediente médico
                </a>
            </div>
        </div>
    @empty
        <div class="db-empty">
            <i class="fa fa-users"></i>
            <p>No hay alumnos vinculados a tu cuenta.<br>Contacta a la escuela para vincularlos.</p>
        </div>
    @endforelse

    {{-- ── Accesos rápidos ── --}}
    <div class="db-section-title" style="margin-top:6px;">
        <span>Otros accesos</span>
    </div>

    <div class="db-accesos">
        @if($portalFotosHabilitado)
        <a href="{{ route('portal.fotos') }}" class="db-acceso">
            <div class="db-acceso-icon" style="background:#fef3c7;color:#d97706;">
                <i class="fa fa-camera"></i>
            </div>
            <div>
                <div class="db-acceso-titulo">Fotografías</div>
                <div class="db-acceso-desc">Sube fotos de tus hijos y contactos</div>
            </div>
        </a>
        @endif
        <a href="{{ route('portal.razones-sociales') }}" class="db-acceso">
            <div class="db-acceso-icon" style="background:#ede9fe;color:#7c3aed;">
                <i class="fa fa-building-o"></i>
            </div>
            <div>
                <div class="db-acceso-titulo">Datos fiscales</div>
                <div class="db-acceso-desc">Gestiona tu RFC para facturación</div>
            </div>
        </a>
        <a href="{{ route('portal.familiares') }}" class="db-acceso">
            <div class="db-acceso-icon" style="background:#ccfbf1;color:#0f766e;">
                <i class="fa fa-users"></i>
            </div>
            <div>
                <div class="db-acceso-titulo">Familiares</div>
                <div class="db-acceso-desc">Contactos vinculados a la familia</div>
            </div>
        </a>
        <a href="{{ route('portal.hijos') }}" class="db-acceso">
            <div class="db-acceso-icon" style="background:#dbeafe;color:#1d4ed8;">
                <i class="fa fa-id-card-o"></i>
            </div>
            <div>
                <div class="db-acceso-titulo">Mis hijos</div>
                <div class="db-acceso-desc">Datos y grupo de cada alumno</div>
            </div>
        </a>
        <a href="#" class="db-acceso"
           onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
            <div class="db-acceso-icon" style="background:#fee2e2;color:#b91c1c;">
                <i class="fa fa-sign-out"></i>
            </div>
            <div>
                <div class="db-acceso-titulo">Cerrar sesión</div>
                <div class="db-acceso-desc">Salir del portal de padres</div>
            </div>
        </a>
    </div>

    <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display:none;">
        @csrf
    </form>

    {{-- ── Modal de cargos vencidos ── --}}
    @if ($resumen['cargos_vencidos'] > 0)
    <div id="modal-vencidos"
         style="display:none;position:fixed;inset:0;z-index:9999;
                background:rgba(0,0,0,.55);
                align-items:center;justify-content:center;padding:16px;">
        <div style="background:#fff;border-radius:16px;width:100%;max-width:420px;
                    box-shadow:0 20px 60px rgba(0,0,0,.25);overflow:hidden;
                    animation:slideUp .25s ease;">

            {{-- Cabecera roja --}}
            <div style="background:linear-gradient(135deg,#b91c1c,#ef4444);
                        padding:20px 20px 16px;color:#fff;">
                <div style="display:flex;align-items:center;gap:12px;">
                    <div style="width:44px;height:44px;border-radius:50%;
                                background:rgba(255,255,255,.2);flex-shrink:0;
                                display:flex;align-items:center;justify-content:center;">
                        <i class="fa fa-exclamation-triangle" style="font-size:20px;"></i>
                    </div>
                    <div>
                        <div style="font-size:17px;font-weight:800;line-height:1.2;">
                            Tienes cargos vencidos
                        </div>
                        <div style="font-size:12px;color:rgba(255,255,255,.8);margin-top:2px;">
                            {{ $resumen['cargos_vencidos'] }} cargo(s) · ${{ number_format($resumen['total_vencido'], 2) }} pendiente
                        </div>
                    </div>
                </div>
            </div>

            {{-- Cuerpo: lista de alumnos --}}
            <div style="padding:16px 20px;">
                <p style="font-size:13px;color:#4a5568;margin:0 0 14px;">
                    Los siguientes alumnos tienen pagos vencidos. Te recomendamos regularizar
                    tu situación a la brevedad para evitar recargos adicionales.
                </p>

                @foreach ($resumen['alumnos_con_vencidos'] as $av)
                <a href="{{ route('portal.estado-cuenta', $av['id']) }}#pendiente"
                   style="display:flex;align-items:center;justify-content:space-between;
                          gap:12px;padding:11px 14px;border-radius:10px;
                          border:1px solid #fee2e2;background:#fff5f5;
                          text-decoration:none;margin-bottom:8px;
                          transition:background .15s;"
                   onmouseover="this.style.background='#fee2e2'"
                   onmouseout="this.style.background='#fff5f5'">
                    <div style="display:flex;align-items:center;gap:10px;min-width:0;">
                        <div style="width:36px;height:36px;border-radius:50%;flex-shrink:0;
                                    background:#fecaca;color:#b91c1c;
                                    display:flex;align-items:center;justify-content:center;">
                            <i class="fa fa-user" style="font-size:15px;"></i>
                        </div>
                        <div style="min-width:0;">
                            <div style="font-size:13px;font-weight:700;color:#1a2634;
                                        white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                {{ $av['nombre'] }}
                            </div>
                            <div style="font-size:11px;color:#b91c1c;margin-top:1px;">
                                {{ $av['cargos_vencidos'] }} cargo(s) vencido(s)
                            </div>
                        </div>
                    </div>
                    <div style="text-align:right;flex-shrink:0;">
                        <div style="font-size:14px;font-weight:800;color:#b91c1c;">
                            ${{ number_format($av['total_vencido'], 2) }}
                        </div>
                        <div style="font-size:10px;color:#9aa5b4;margin-top:1px;">
                            Ver detalle <i class="fa fa-chevron-right"></i>
                        </div>
                    </div>
                </a>
                @endforeach
            </div>

            {{-- Pie --}}
            <div style="padding:0 20px 20px;">
                <button onclick="cerrarModalVencidos()"
                        style="width:100%;padding:12px;border-radius:10px;
                               border:1px solid #e4eaf0;background:#f8fafc;
                               font-size:13px;font-weight:700;color:#4a5568;
                               cursor:pointer;">
                    Revisar más tarde
                </button>
            </div>
        </div>
    </div>

    <style>
        @keyframes slideUp {
            from { opacity:0; transform:translateY(20px); }
            to   { opacity:1; transform:translateY(0); }
        }
    </style>
    @endif

@endsection

@push('scripts')
@if ($resumen['cargos_vencidos'] > 0)
<script>
function cerrarModalVencidos() {
    document.getElementById('modal-vencidos').style.display = 'none';
}

(function () {
    var modal = document.getElementById('modal-vencidos');
    if (!modal) return;
    modal.style.display = 'flex';
    // Cerrar al hacer clic en el fondo oscuro
    modal.addEventListener('click', function (e) {
        if (e.target === modal) cerrarModalVencidos();
    });
})();
</script>
@endif
@endpush
