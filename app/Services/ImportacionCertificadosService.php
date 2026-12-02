<?php

namespace App\Services;

use App\Models\Certificado;
use App\Models\Curso;
use DateTimeInterface;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;

class ImportacionCertificadosService
{
    /**
     * Lee y valida un archivo Excel (.xlsx) sin modificar la base de datos.
     * Retorna tanto las filas detalladas para vista previa como los registros listos para insertar y los errores detectados.
     *
     * @return array{
     *   filas: array<int, array<string, mixed>>,
     *   validos: array<int, array<string, mixed>>,
     *   errores: array<int, array{fila: int, errores: array<int, string>}>,
     *   total: int,
     *   total_validos: int,
     *   total_errores: int,
     *   error_lectura: ?string
     * }
     */
    public static function analizarArchivo(string $filePath): array
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            return self::respuestaErrorLectura('No se pudo leer el archivo cargado. Intente subirlo nuevamente.');
        }

        $reader = new Reader();

        try {
            $reader->open($filePath);
        } catch (\Throwable $e) {
            return self::respuestaErrorLectura('El archivo no es un Excel (.xlsx) válido o se encuentra dañado.');
        }

        $filasPreview = [];
        $certificadosAInsertar = [];
        $erroresArray = [];

        // Llave de unicidad: Carnet + Código de Curso
        $certificadosExistentes = Certificado::query()
            ->select('carnet_per_cer', 'codigo_curso_cer')
            ->get()
            ->mapWithKeys(fn ($c) => [
                mb_strtoupper(trim((string) $c->carnet_per_cer), 'UTF-8') . '|' . mb_strtoupper(trim((string) $c->codigo_curso_cer), 'UTF-8') => true,
            ])
            ->all();

        $llavesEnEsteExcel = [];
        $docentePorDefecto = 'Lic. MSc. Elsa Quenta Mamani';
        $adminId = auth()->user()?->id_usu ?? 1;
        $ahora = now();

        try {
            $primeraHojaProcesada = false;

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($primeraHojaProcesada) {
                    break;
                }
                $primeraHojaProcesada = true;

                foreach ($sheet->getRowIterator() as $rowIndex => $row) {
                    if ($rowIndex === 1) {
                        continue;
                    }

                    $cells = $row->toArray();

                    $paterno = mb_strtoupper(preg_replace('/\s+/', ' ', self::valorTexto($cells[0] ?? '')), 'UTF-8');
                    $materno = mb_strtoupper(preg_replace('/\s+/', ' ', self::valorTexto($cells[1] ?? '')), 'UTF-8');
                    $nombres = mb_strtoupper(preg_replace('/\s+/', ' ', self::valorTexto($cells[2] ?? '')), 'UTF-8');
                    $carnet = mb_strtoupper(preg_replace('/\s+/', '', self::valorTexto($cells[3] ?? '')), 'UTF-8');
                    $codCurso = mb_strtoupper(preg_replace('/\s+/', ' ', self::valorTexto($cells[4] ?? '')), 'UTF-8');
                    $nombreCurso = mb_strtoupper(preg_replace('/\s+/', ' ', self::valorTexto($cells[5] ?? '')), 'UTF-8');
                    $periodo = self::valorTexto($cells[6] ?? '');
                    $promedioRaw = self::valorTexto($cells[7] ?? '');
                    $promedio = $promedioRaw !== '' ? $promedioRaw : '1';
                    $estadoAcad = mb_strtoupper(self::valorTexto($cells[8] ?? ''), 'UTF-8') ?: 'APROBADO';
                    $tipoDoc = mb_strtoupper(self::valorTexto($cells[9] ?? ''), 'UTF-8') ?: 'DIPLOMA Y CERTIFICADO DE ESTUDIOS';
                    $regDiploma = self::valorTexto($cells[10] ?? '');
                    $regEstudios = self::valorTexto($cells[11] ?? '');
                    $fechaRaw = $cells[12] ?? '';

                    // Omitir filas completamente vacías
                    if ($paterno === '' && $materno === '' && $nombres === '' && $carnet === '' && $nombreCurso === '') {
                        continue;
                    }

                    $erroresFila = [];

                    if ($nombres === '') {
                        $erroresFila[] = 'Nombres requeridos';
                    }
                    if ($carnet === '') {
                        $erroresFila[] = 'Nro. de Carnet requerido';
                    }
                    if ($nombreCurso === '') {
                        $erroresFila[] = 'Nombre del curso requerido';
                    }

                    $llaveUnica = $carnet . '|' . $codCurso;
                    if ($carnet !== '') {
                        if (isset($certificadosExistentes[$llaveUnica])) {
                            $erroresFila[] = "El C.I. {$carnet} ya está registrado en la base de datos para {$codCurso}";
                        } elseif (isset($llavesEnEsteExcel[$llaveUnica])) {
                            $erroresFila[] = "El C.I. {$carnet} está duplicado dentro de este mismo Excel para {$codCurso}";
                        } else {
                            $llavesEnEsteExcel[$llaveUnica] = true;
                        }
                    }

                    $fechaEmision = self::parsearFecha($fechaRaw);

                    // Buscar autoridad/docente por defecto desde catálogo de cursos si existe
                    $cursoDb = Curso::buscarPorNombre($nombreCurso, $codCurso);
                    $docente = ($cursoDb && filled($cursoDb->docente_cur))
                        ? $cursoDb->docente_cur
                        : $docentePorDefecto;

                    $esValida = empty($erroresFila);

                    $filasPreview[] = [
                        'fila' => $rowIndex,
                        'valida' => $esValida,
                        'errores' => $erroresFila,
                        'paterno' => $paterno,
                        'materno' => $materno,
                        'nombres' => $nombres,
                        'nombre_completo' => trim("{$paterno} {$materno} {$nombres}"),
                        'carnet' => $carnet,
                        'codigo_curso' => $codCurso,
                        'curso' => $nombreCurso,
                        'periodo' => $periodo,
                        'promedio' => $promedio,
                        'estado_academico' => $estadoAcad,
                        'tipo_documento' => $tipoDoc,
                        'reg_diploma' => $regDiploma,
                        'reg_estudios' => $regEstudios,
                        'fecha_emision' => $fechaEmision,
                    ];

                    if (!$esValida) {
                        $erroresArray[] = [
                            'fila' => $rowIndex,
                            'errores' => $erroresFila,
                        ];
                    } else {
                        $codigoUnico = 'CERT-' . $ahora->format('Y') . '-' . Str::upper(Str::random(8));

                        $certificadosAInsertar[] = [
                            'nombre_per_cer' => $nombres,
                            'apellido_paterno_cer' => $paterno,
                            'apellido_materno_cer' => $materno,
                            'apellido_per_cer' => trim("{$paterno} {$materno}"),
                            'carnet_per_cer' => $carnet,
                            'codigo_curso_cer' => $codCurso,
                            'curso_cer' => $nombreCurso,
                            'periodo_gestion_cer' => $periodo,
                            'promedio_final_cer' => $promedio,
                            'estado_academico_cer' => $estadoAcad,
                            'tipo_documento_cer' => $tipoDoc,
                            'registro_diploma_cer' => $regDiploma,
                            'registro_estudios_cer' => $regEstudios,
                            'docente_cer' => $docente,
                            'fecha_cer' => $fechaEmision,
                            'estado_cer' => 'activo',
                            'codigo_cer' => $codigoUnico,
                            'id_usu_1' => $adminId,
                            'created_at' => $ahora,
                            'updated_at' => $ahora,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            return self::respuestaErrorLectura('Error al procesar las filas del Excel: ' . $e->getMessage());
        } finally {
            $reader->close();
        }

        return [
            'filas' => $filasPreview,
            'validos' => $certificadosAInsertar,
            'errores' => $erroresArray,
            'total' => count($filasPreview),
            'total_validos' => count($certificadosAInsertar),
            'total_errores' => count($erroresArray),
            'error_lectura' => null,
        ];
    }

    protected static function valorTexto(mixed $valor): string
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('Y-m-d');
        }

        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        return trim((string) ($valor ?? ''));
    }

    protected static function parsearFecha(mixed $fechaRaw): string
    {
        if ($fechaRaw instanceof DateTimeInterface) {
            return $fechaRaw->format('Y-m-d');
        }

        // Número serial de fecha de Microsoft Excel (días desde 1899-12-30)
        if (is_numeric($fechaRaw)) {
            $serial = (int) floor((float) $fechaRaw);
            if ($serial >= 20000 && $serial <= 100000) {
                return (new \DateTimeImmutable('1899-12-30'))
                    ->modify("+{$serial} days")
                    ->format('Y-m-d');
            }
        }

        $texto = trim((string) ($fechaRaw ?? ''));
        if ($texto !== '') {
            // Formato latinoamericano DD/MM/AAAA o DD-MM-AAAA
            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $texto, $m)) {
                return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
            }

            $parsedTime = strtotime($texto);
            if ($parsedTime !== false) {
                return date('Y-m-d', $parsedTime);
            }
        }

        return now()->format('Y-m-d');
    }

    protected static function respuestaErrorLectura(string $mensaje): array
    {
        return [
            'filas' => [],
            'validos' => [],
            'errores' => [],
            'total' => 0,
            'total_validos' => 0,
            'total_errores' => 0,
            'error_lectura' => $mensaje,
        ];
    }
}
