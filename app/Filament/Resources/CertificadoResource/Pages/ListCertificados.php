<?php

namespace App\Filament\Resources\CertificadoResource\Pages;

use App\Filament\Resources\CertificadoResource;
use App\Models\AuditoriaLog;
use App\Models\Certificado;
use App\Models\Curso;
use App\Services\ImportacionCertificadosService;
use Filament\Actions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListCertificados extends ListRecords
{
    protected static string $resource = CertificadoResource::class;

    /**
     * Pestañas superiores dinámicas:
     * - Gestión actual (Todos)
     * - Una pestaña automática por cada curso activo creado en "Cursos CIAC"
     * - Histórico Completo
     */
    public function getTabs(): array
    {
        $currentYear = (int) date('Y');

        $tabs = [
            "gestion_{$currentYear}" => Tab::make("Gestión {$currentYear} (Todos)")
                ->icon('heroicon-o-calendar')
                ->badge(Certificado::whereYear('fecha_cer', $currentYear)->count())
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereYear('fecha_cer', $currentYear)),
        ];

        try {
            if (Schema::hasTable('cursos')) {
                $cursos = Curso::query()
                    ->where('activo_cur', true)
                    ->orderBy('nombre_cur')
                    ->orderBy('codigo_cur')
                    ->get();

                $conteoNombres = $cursos->countBy('nombre_cur');

                foreach ($cursos as $curso) {
                    $tieneHomonimos = ($conteoNombres[$curso->nombre_cur] ?? 0) > 1;
                    $nombreBonito = Str::title(mb_strtolower($curso->nombre_cur, 'UTF-8'));
                    $etiqueta = $tieneHomonimos && filled($curso->codigo_cur)
                        ? "{$nombreBonito} ({$curso->codigo_cur})"
                        : $nombreBonito;

                    $tabs["curso_{$curso->id_cur}"] = Tab::make($etiqueta)
                        ->icon('heroicon-o-book-open')
                        ->badge($curso->cantidadCertificados($tieneHomonimos))
                        ->badgeColor('warning')
                        ->modifyQueryUsing(fn (Builder $query) => $curso->aplicarFiltroCertificados($query, $tieneHomonimos));
                }
            }
        } catch (\Throwable) {
            // Fallback silencioso si no existe la tabla
        }

        $tabs['historico'] = Tab::make('Histórico Completo')
            ->icon('heroicon-o-archive-box')
            ->badge(Certificado::count())
            ->badgeColor('gray');

        return $tabs;
    }

    public function getDefaultActiveTab(): string | int | null
    {
        $cursoId = request()->query('curso');
        if (filled($cursoId)) {
            $tabKey = "curso_{$cursoId}";
            if (array_key_exists($tabKey, $this->getCachedTabs())) {
                return $tabKey;
            }
        }

        $currentYear = (int) date('Y');
        if (Certificado::whereYear('fecha_cer', $currentYear)->exists()) {
            return "gestion_{$currentYear}";
        }

        return array_key_first($this->getCachedTabs());
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        if (str_starts_with((string) ($this->activeTab ?? ''), 'curso_')) {
            unset($this->tableFilters['curso_cer']);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\CreateAction::make()
                    ->label('Nuevo Certificado Individual')
                    ->icon('heroicon-o-user-plus'),

                Actions\Action::make('registroMultiple')
                    ->label('Registro Múltiple (Carga Excel)')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('primary')
                    ->modalHeading('Registro Múltiple de Alumnos - CIAC TAMEP')
                    ->modalDescription('Suba la planilla Excel oficial para previsualizar y validar todos los datos antes de guardarlos en el sistema.')
                    ->modalWidth('7xl')
                    ->modalSubmitActionLabel('Confirmar e Importar Alumnos')
                    ->form([
                        Placeholder::make('guia_registro_multiple')
                            ->hiddenLabel()
                            ->content(new HtmlString('
                                <div style="background-color: rgba(25, 73, 156, 0.05); border: 1px solid rgba(25, 73, 156, 0.25); border-radius: 10px; padding: 14px 16px; margin-bottom: 4px;">
                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px; color: #19499C; font-weight: 700; font-size: 13.5px;">
                                        <svg style="width: 18px; height: 18px; flex-shrink: 0;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        <span>Indicaciones para el Registro Masivo:</span>
                                    </div>
                                    <ol style="margin-left: 20px; line-height: 1.6; font-size: 12.5px; color: #374151;">
                                        <li><strong>Paso 1:</strong> Descargue la <a href="' . route('certificados.plantilla') . '" style="color: #19499C; font-weight: 700; text-decoration: underline;" target="_blank">Plantilla Oficial Excel (.xlsx)</a> y complete los datos de cada estudiante.</li>
                                        <li><strong>Paso 2:</strong> Suba el archivo en el selector inferior: aparecerá automáticamente la <strong>vista previa completa</strong> con validación fila por fila.</li>
                                        <li><strong>Paso 3:</strong> Verifique que todos los registros estén correctos y presione <em>"Confirmar e Importar Alumnos"</em>.</li>
                                    </ol>
                                </div>
                            ')),

                        FileUpload::make('archivo')
                            ->label('Archivo Excel (.xlsx)')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                            ->maxSize(10240)
                            ->disk('public')
                            ->live()
                            ->required(),

                        Placeholder::make('vista_previa_excel')
                            ->label('Vista Previa de Datos a Cargar')
                            ->visible(fn (Get $get): bool => filled($get('archivo')))
                            ->content(function (Get $get): HtmlString {
                                $ruta = self::resolverRutaArchivoSubido($get('archivo'));
                                if (!$ruta) {
                                    return new HtmlString('');
                                }

                                $analisis = ImportacionCertificadosService::analizarArchivo($ruta);

                                return new HtmlString(
                                    view('filament.certificados.preview-importacion', [
                                        'analisis' => $analisis,
                                    ])->render()
                                );
                            }),
                    ])
                    ->action(function (array $data, ListRecords $livewire) {
                        $filePath = Storage::disk('public')->path($data['archivo']);
                        $analisis = ImportacionCertificadosService::analizarArchivo($filePath);

                        Storage::disk('public')->delete($data['archivo']);

                        if ($analisis['error_lectura']) {
                            $livewire->dispatch('swal',
                                title: 'Error al leer el archivo',
                                html: e($analisis['error_lectura']),
                                icon: 'error'
                            );
                            return;
                        }

                        if ($analisis['total'] === 0) {
                            $livewire->dispatch('swal',
                                title: 'Archivo sin registros',
                                html: 'El archivo Excel no contiene filas de estudiantes para importar.',
                                icon: 'warning'
                            );
                            return;
                        }

                        if ($analisis['total_errores'] > 0) {
                            $html = '<div style="font-size: 14px; text-align: left; color: #374151;">';
                            $html .= '<p style="margin-bottom: 12px; text-align: center;">Por seguridad, la importación ha sido abortada.</p>';
                            $html .= '<div style="max-height: 220px; overflow-y: auto; background-color: #fef2f2; border: 1px solid #fca5a5; border-radius: 8px; padding: 12px;">';

                            foreach ($analisis['errores'] as $err) {
                                $listaErrores = array_map(fn ($msg) => '• ' . e($msg), $err['errores']);
                                $html .= '<div style="margin-bottom: 8px; border-bottom: 1px solid #fecaca; padding-bottom: 8px;">';
                                $html .= '<strong style="color: #dc2626; font-size: 15px;">Fila Excel: ' . $err['fila'] . '</strong><br>';
                                $html .= '<span style="color: #991b1b; font-size: 13px;">' . implode('<br>', $listaErrores) . '</span>';
                                $html .= '</div>';
                            }

                            $html .= '</div></div>';

                            $livewire->dispatch('swal',
                                title: 'Se encontraron ' . $analisis['total_errores'] . ' errores',
                                html: $html,
                                icon: 'error'
                            );

                            return;
                        }

                        $certificadosAInsertar = $analisis['validos'];
                        if (!empty($certificadosAInsertar)) {
                            Certificado::insert($certificadosAInsertar);

                            $total = count($certificadosAInsertar);
                            $codigos = array_column($certificadosAInsertar, 'codigo_cer');
                            AuditoriaLog::registrar(
                                evento: 'CREACION',
                                modulo: 'CERTIFICADOS',
                                descripcion: "Carga masiva Excel: se registraron {$total} certificados nuevos",
                                codigoReferencia: "EXCEL ({$total} registros)",
                                valoresNuevos: [
                                    'cantidad' => $total,
                                    'codigos' => implode(', ', array_slice($codigos, 0, 25)) . ($total > 25 ? ' ...' : ''),
                                ],
                            );

                            $livewire->dispatch('swal',
                                title: 'Importación Exitosa',
                                html: 'Se han registrado <b>' . $total . '</b> estudiantes y certificados CIAC limpiamente en el sistema.',
                                icon: 'success'
                            );
                        }
                    }),

                Actions\Action::make('descargarPlantilla')
                    ->label('Descargar Plantilla Oficial (.xlsx)')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(route('certificados.plantilla'))
                    ->openUrlInNewTab(),
            ])
            ->label('Nuevo Registro')
            ->icon('heroicon-o-plus-circle')
            ->color('primary')
            ->button(),

            Actions\ActionGroup::make([
                Actions\Action::make('exportarExcelQr')
                    ->label('Exportar Todo con Códigos QR (Excel)')
                    ->icon('heroicon-o-document-arrow-down')
                    ->url(route('certificados.excel'))
                    ->openUrlInNewTab(),

                Actions\Action::make('irReportes')
                    ->label('Filtrar y Exportar por Curso (Reportes)')
                    ->icon('heroicon-o-funnel')
                    ->url('/admin/reportes'),
            ])
            ->label('Exportaciones')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->button(),
        ];
    }

    /**
     * Resuelve la ruta física en disco de un archivo cargado temporalmente en Filament FileUpload.
     */
    protected static function resolverRutaArchivoSubido(mixed $estado): ?string
    {
        if (blank($estado)) {
            return null;
        }

        $archivo = is_array($estado) ? reset($estado) : $estado;

        if ($archivo instanceof TemporaryUploadedFile) {
            $realPath = $archivo->getRealPath();
            if ($realPath && file_exists($realPath)) {
                return $realPath;
            }
        }

        if (is_string($archivo) && filled($archivo)) {
            $path = Storage::disk('public')->path($archivo);
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }
}
