@php
    $filas = $analisis['filas'] ?? [];
    $total = $analisis['total'] ?? 0;
    $totalValidos = $analisis['total_validos'] ?? 0;
    $totalErrores = $analisis['total_errores'] ?? 0;
    $errorLectura = $analisis['error_lectura'] ?? null;
@endphp

<div style="display: flex; flex-direction: column; gap: 12px; margin-top: 4px;">
    @if($errorLectura)
        <div style="background: rgba(220, 38, 38, 0.1); border: 1px solid rgba(220, 38, 38, 0.35); border-radius: 10px; padding: 14px 16px; color: #dc2626; font-size: 13px; font-weight: 600;">
            {{ $errorLectura }}
        </div>
    @elseif($total === 0)
        <div style="background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 10px; padding: 14px 16px; color: #b45309; font-size: 13px; font-weight: 600;">
            El archivo Excel cargado no contiene registros para importar (verifique que los datos comiencen en la fila 2).
        </div>
    @else
        <!-- Resumen de Validación -->
        <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px;">
            <div style="background: rgba(25, 73, 156, 0.08); border: 1px solid rgba(25, 73, 156, 0.25); border-radius: 10px; padding: 10px 14px;">
                <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; font-weight: 600;">Total Detectados</div>
                <div style="font-size: 20px; font-weight: 800; color: #19499C; margin-top: 2px;">{{ $total }}</div>
            </div>
            <div style="background: rgba(22, 163, 74, 0.08); border: 1px solid rgba(22, 163, 74, 0.28); border-radius: 10px; padding: 10px 14px;">
                <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; font-weight: 600;">Registros Válidos</div>
                <div style="font-size: 20px; font-weight: 800; color: #16a34a; margin-top: 2px;">{{ $totalValidos }}</div>
            </div>
            <div style="background: {{ $totalErrores > 0 ? 'rgba(220, 38, 38, 0.08)' : 'rgba(148, 163, 184, 0.08)' }}; border: 1px solid {{ $totalErrores > 0 ? 'rgba(220, 38, 38, 0.3)' : 'rgba(148, 163, 184, 0.25)' }}; border-radius: 10px; padding: 10px 14px;">
                <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; font-weight: 600;">Con Observaciones</div>
                <div style="font-size: 20px; font-weight: 800; color: {{ $totalErrores > 0 ? '#dc2626' : '#64748b' }}; margin-top: 2px;">{{ $totalErrores }}</div>
            </div>
        </div>

        @if($totalErrores > 0)
            <div style="background: rgba(220, 38, 38, 0.08); border: 1px solid rgba(220, 38, 38, 0.3); border-radius: 8px; padding: 10px 14px; font-size: 12.5px; color: #b91c1c;">
                Se detectaron <strong>{{ $totalErrores }}</strong> fila(s) con errores (marcadas en rojo). Corrija el archivo Excel y vuelva a subirlo antes de confirmar la importación.
            </div>
        @else
            <div style="background: rgba(22, 163, 74, 0.08); border: 1px solid rgba(22, 163, 74, 0.3); border-radius: 8px; padding: 10px 14px; font-size: 12.5px; color: #15803d;">
                Vista previa validada correctamente. Revise los <strong>{{ $totalValidos }}</strong> registro(s) en la tabla inferior y presione <strong>"Confirmar e Importar Alumnos"</strong> para guardarlos.
            </div>
        @endif

        <!-- Tabla de Vista Previa de Datos a Cargar -->
        <div style="border: 1px solid rgba(148, 163, 184, 0.3); border-radius: 10px; overflow: hidden;">
            <div style="max-height: 360px; overflow: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px; min-width: 960px;">
                    <thead>
                        <tr style="background: #19499C; color: #ffffff; position: sticky; top: 0; z-index: 2; text-align: left;">
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Fila</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Estado</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Estudiante</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">C.I.</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Curso / Código</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Periodo</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap; text-align: center;">Prom.</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Condición</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Reg. Diploma / Estudios</th>
                            <th style="padding: 9px 10px; font-weight: 700; white-space: nowrap;">Emisión</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($filas as $fila)
                            <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.2); background: {{ $fila['valida'] ? 'transparent' : 'rgba(220, 38, 38, 0.08)' }};">
                                <td style="padding: 8px 10px; font-family: monospace; color: #64748b; white-space: nowrap;">
                                    #{{ $fila['fila'] }}
                                </td>
                                <td style="padding: 8px 10px; white-space: nowrap;">
                                    @if($fila['valida'])
                                        <span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: rgba(22, 163, 74, 0.14); color: #15803d;">
                                            Válido
                                        </span>
                                    @else
                                        <span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: rgba(220, 38, 38, 0.16); color: #dc2626;">
                                            Error
                                        </span>
                                    @endif
                                </td>
                                <td style="padding: 8px 10px;">
                                    <div style="font-weight: 700;">{{ $fila['nombre_completo'] ?: '—' }}</div>
                                    @if(!$fila['valida'])
                                        <div style="margin-top: 3px; font-size: 11px; color: #dc2626; line-height: 1.35;">
                                            @foreach($fila['errores'] as $err)
                                                <div>• {{ $err }}</div>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td style="padding: 8px 10px; font-family: monospace; font-weight: 600; white-space: nowrap;">
                                    {{ $fila['carnet'] ?: '—' }}
                                </td>
                                <td style="padding: 8px 10px;">
                                    <div style="font-weight: 600;">{{ $fila['curso'] ?: '—' }}</div>
                                    @if($fila['codigo_curso'])
                                        <div style="font-size: 11px; color: #64748b;">{{ $fila['codigo_curso'] }}</div>
                                    @endif
                                </td>
                                <td style="padding: 8px 10px; font-size: 11.5px;">
                                    {{ $fila['periodo'] ?: '—' }}
                                </td>
                                <td style="padding: 8px 10px; text-align: center; font-weight: 700; font-family: monospace;">
                                    {{ $fila['promedio'] }}
                                </td>
                                <td style="padding: 8px 10px; white-space: nowrap;">
                                    <span style="display: inline-block; padding: 2px 7px; border-radius: 6px; font-size: 11px; font-weight: 600; background: rgba(25, 73, 156, 0.1); color: #19499C;">
                                        {{ $fila['estado_academico'] }}
                                    </span>
                                </td>
                                <td style="padding: 8px 10px; font-size: 11px; font-family: monospace;">
                                    <div>{{ $fila['reg_diploma'] ?: '—' }}</div>
                                    @if($fila['reg_estudios'])
                                        <div style="color: #64748b;">{{ $fila['reg_estudios'] }}</div>
                                    @endif
                                </td>
                                <td style="padding: 8px 10px; font-family: monospace; font-size: 11.5px; white-space: nowrap;">
                                    {{ $fila['fecha_emision'] }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
