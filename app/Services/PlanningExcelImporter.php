<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PlanningExcelImporter
{
    private const MONTHS = [
        'ENERO' => 1,
        'FEBRERO' => 2,
        'MARZO' => 3,
        'ABRIL' => 4,
        'MAYO' => 5,
        'JUNIO' => 6,
        'JULIO' => 7,
        'AGOSTO' => 8,
        'SEPTIEMBRE' => 9,
        'OCTUBRE' => 10,
        'NOVIEMBRE' => 11,
        'DICIEMBRE' => 12,
    ];

    private const MONTH_NAMES = [
        1 => 'ENERO',
        2 => 'FEBRERO',
        3 => 'MARZO',
        4 => 'ABRIL',
        5 => 'MAYO',
        6 => 'JUNIO',
        7 => 'JULIO',
        8 => 'AGOSTO',
        9 => 'SEPTIEMBRE',
        10 => 'OCTUBRE',
        11 => 'NOVIEMBRE',
        12 => 'DICIEMBRE',
    ];

    private const DAY_NAMES = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    private const LEVEL_ORDER = [
        'PRIMER NIVEL' => 1,
        'SEGUNDO NIVEL' => 2,
        'TERCER NIVEL' => 3,
        'CUARTO NIVEL' => 4,
    ];

    private const SKIPPED_SHEETS = ['CRONOGRAMA', 'GENERAL', 'SGA', 'TOTAL'];

    private const CAREER_ALIASES = [
        'TECNOLOGIA SUPERIOR UNIVERSITARIA ADMINISTRACION DEL TALENTO HUMANO' => 'ADMINISTRACIÓN DEL TALENTO HUMANO',
        'GESTION DEL TALENTO HUMANO' => 'ADMINISTRACIÓN DEL TALENTO HUMANO',
        'TECNOLOGIA SUPERIOR UNIVERSITARIA EN CONTABILIDAD Y TRIBUTACION' => 'CONTABILIDAD Y TRIBUTACIÓN',
        'CONTABILIDAD' => 'CONTABILIDAD Y TRIBUTACIÓN',
        'TECNOLOGIA SUPERIOR UNIVERSITARIA ADMINISTRACION DE EMPRESAS E INTELIGENCIA DE NEGOCIOS' => 'INTELIGENCIA DE NEGOCIOS',
        'TECNOLOGIA SUPERIOR UNIVERSITARIA EN SISTEMAS DE INFORMACION Y CIBERSEGURIDAD' => 'CIBERSEGURIDAD',
        'TECNOLOGICO SUPERIOR UNIVERSITARIO DESARROLLO E INNOVACION EMPRESARIAL' => 'DESARROLLO E INNOVACIÓN EMPRESARIAL',
        'TODAS LAS CARRERAS EN MODALIDAD EN LINEA' => 'COMPETENCIAS DIGITALES EN LÍNEA',
        'EDUCACION INICIAL' => 'EDUCACIÓN INICIAL',
        'ADMINISTRACION' => 'ADMINISTRACIÓN',
    ];

    public function import(string $path, array $allowedCareerKeys = []): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $years = $this->detectPeriodYears($spreadsheet);
        $calendar = $this->buildWeekMap($spreadsheet, $years);
        $weekMap = $calendar['weeks'];
        $specialMap = $calendar['special'];

        if ($weekMap === []) {
            throw new \RuntimeException('No se encontró la hoja CRONOGRAMA con el calendario académico.');
        }

        $allowed = array_values(array_filter(array_map(
            fn (string $key): string => $this->careerKey($key),
            $allowedCareerKeys,
        )));

        $careers = [];
        $skipped = [];
        $seen = [];
        $total = 0;

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            if (in_array($this->careerKey($sheet->getTitle()), $this->skippedSheetKeys(), true)) {
                continue;
            }

            foreach ($this->parseSheet($sheet, $weekMap, $specialMap, $years) as $module) {
                $careerName = $module['career_name'];
                unset($module['career_name']);

                $key = $this->careerKey($careerName);

                if ($allowed !== [] && ! in_array($key, $allowed, true)) {
                    $skipped[$key] ??= ['career' => $careerName, 'modules' => 0];
                    $skipped[$key]['modules']++;

                    continue;
                }

                $dedupeKey = implode('|', [
                    $key,
                    $module['nivel'],
                    $module['asignatura'],
                ]);

                if (isset($seen[$dedupeKey])) {
                    continue;
                }

                $seen[$dedupeKey] = true;
                $careers[$key] ??= ['name' => $careerName, 'modules' => []];
                $careers[$key]['modules'][] = $module;
                $total++;
            }
        }

        foreach ($careers as $key => $career) {
            usort($career['modules'], function (array $a, array $b): int {
                return [$a['inicio_lunes_iso'], self::LEVEL_ORDER[$a['nivel']] ?? 99, $a['asignatura']]
                    <=> [$b['inicio_lunes_iso'], self::LEVEL_ORDER[$b['nivel']] ?? 99, $b['asignatura']];
            });

            foreach ($career['modules'] as $order => $module) {
                $careers[$key]['modules'][$order]['sort_order'] = $order;
            }
        }

        return [
            'careers' => $careers,
            'skipped' => array_values($skipped),
            'total' => $total,
            'years' => $years,
        ];
    }

    private function parseSheet(Worksheet $sheet, array $weekMap, array $specialMap, array $years): array
    {
        $rows = $sheet->toArray(null, false, false, false);
        $layout = $this->detectLayout($rows);

        if ($layout === null) {
            return [];
        }

        $modules = [];
        $current = null;
        $level = null;
        $remedials = [];

        foreach ($rows as $index => $row) {
            if ($this->isModuleRow($row, $layout)) {
                $nivelValue = $layout['nivel'] !== null ? (string) ($row[$layout['nivel']] ?? '') : '';
                $level = $this->normalizeLevel($nivelValue) ?? $level ?? 'PRIMER NIVEL';
                $career = $this->canonicalCareerName((string) ($row[$layout['career']] ?? ''));
                $titulo = $layout['titulo'] !== null ? (string) ($row[$layout['titulo']] ?? '') : '';

                $current = count($modules);
                $modules[] = [
                    'career_name' => $career,
                    'nivel' => $level,
                    'modulo' => $this->normalizeModuleNumber($layout['modulo'] !== null ? (string) ($row[$layout['modulo']] ?? '') : ''),
                    'asignatura' => $this->upper((string) ($row[$layout['asignatura']] ?? '')),
                    'docente' => $this->formatTeacher($titulo, $layout['docente'] !== null ? (string) ($row[$layout['docente']] ?? '') : ''),
                    'weeks' => [],
                    'classes' => [],
                    'events' => [],
                    'finals' => [],
                    'horario' => null,
                ];

                if ($this->isWeekBlock($row, $layout['week'])) {
                    $this->addWeek($modules[$current], $row, $rows[$index + 1] ?? null, $weekMap, $remedials, $layout);
                } elseif ($index > 0 && $this->isWeekBlock($rows[$index - 1], $layout['week'])) {
                    $this->addWeek($modules[$current], $rows[$index - 1], $row, $weekMap, $remedials, $layout);
                }

                continue;
            }

            $detectedLevel = $this->normalizeLevel((string) ($row[0] ?? ''));

            if ($detectedLevel !== null) {
                $level = $detectedLevel;
            }

            if ($current === null) {
                continue;
            }

            $next = $rows[$index + 1] ?? null;
            $specialKey = $this->careerKey((string) ($row[$layout['week']] ?? ''));

            if ($specialKey !== '' && isset($specialMap[$specialKey])) {
                if ($next !== null) {
                    $this->addWeek($modules[$current], $row, $next, $weekMap, $remedials, $layout, $specialMap[$specialKey]);
                }

                continue;
            }

            if (! $this->isWeekBlock($row, $layout['week'])) {
                continue;
            }

            if ($next !== null && $this->isModuleRow($next, $layout)) {
                continue;
            }

            $this->addWeek($modules[$current], $row, $next, $weekMap, $remedials, $layout);
        }

        foreach ($modules as $index => $module) {
            $modules[$index] = $this->finalizeModule($module, $remedials);
        }

        return array_values(array_filter($modules));
    }

    private function detectLayout(array $rows): ?array
    {
        $header = null;

        foreach ($rows as $row) {
            $normalized = [];

            foreach ($row as $column => $value) {
                $normalized[$column] = $this->careerKey((string) ($value ?? ''));
            }

            if (in_array('MODALIDAD', $normalized, true) && in_array('ASIGNATURA', $normalized, true)) {
                $header = $normalized;
                break;
            }
        }

        if ($header === null) {
            return null;
        }

        $find = function (string $name) use ($header): ?int {
            $column = array_search($name, $header, true);

            return $column === false ? null : $column;
        };

        $findLike = function (string $needle) use ($header): ?int {
            foreach ($header as $column => $value) {
                if (str_contains($value, $needle)) {
                    return $column;
                }
            }

            return null;
        };

        $layout = [
            'modality' => $find('MODALIDAD'),
            'career' => $find('CARRERA'),
            'nivel' => $find('NIVEL'),
            'asignatura' => $find('ASIGNATURA'),
            'modulo' => $find('MODULO'),
            'docente' => $find('DOCENTE') ?? $findLike('PROFESOR'),
            'titulo' => $find('TITULO') ?? $findLike('TITULO'),
            'week' => null,
            'days' => [],
        ];

        if ($layout['modality'] === null || $layout['career'] === null || $layout['asignatura'] === null) {
            return null;
        }

        $dayTokens = array_flip(['L', 'M', 'J', 'V', 'S', 'D', 'LUN', 'MAR', 'MIE', 'JUE', 'VIE', 'SAB', 'DOM']);

        foreach ($rows as $row) {
            $normalized = [];

            foreach ($row as $column => $value) {
                $normalized[$column] = $this->careerKey((string) ($value ?? ''));
            }

            $weekColumn = array_search('SEMANAS', $normalized, true);

            if ($weekColumn === false) {
                $weekColumn = array_search('SEMANA', $normalized, true);
            }

            if ($weekColumn === false) {
                continue;
            }

            $days = [];
            $column = $weekColumn + 1;

            while (isset($normalized[$column]) && isset($dayTokens[$normalized[$column]])) {
                $days[] = $column;
                $column++;
            }

            if (count($days) < 5) {
                $days = range($weekColumn + 1, $weekColumn + 7);
            }

            $layout['week'] = $weekColumn;
            $layout['days'] = array_slice($days, 0, 7);

            break;
        }

        if ($layout['week'] === null) {
            return null;
        }

        return $layout;
    }

    private function addWeek(array &$module, array $weekRow, ?array $activityRow, array $weekMap, array &$remedials, array $layout, ?array $dates = null): void
    {
        if ($dates === null) {
            $week = $this->parseDayNumber($weekRow[$layout['week']] ?? null);

            if ($week === null) {
                return;
            }

            $monday = isset($weekMap[$week]) ? CarbonImmutable::parse($weekMap[$week]) : null;

            if ($monday === null) {
                return;
            }

            if ($module['weeks'] === []) {
                $module['inicio_lunes_iso'] = $monday->toDateString();
            }

            $module['weeks'][] = $week;

            $dates = [];

            foreach (array_keys($layout['days']) as $offset) {
                $dates[] = $monday->addDays($offset)->toDateString();
            }
        }

        if ($activityRow === null) {
            return;
        }

        foreach ($layout['days'] as $offset => $column) {
            $activity = $this->normalizeSpaces((string) ($activityRow[$column] ?? ''));

            if ($activity === '' || is_numeric($activity)) {
                continue;
            }

            $date = $dates[$offset] ?? null;

            if ($date === null) {
                continue;
            }

            $key = $this->careerKey($activity);

            if ($key === 'PAO' || $key === 'SGA' || str_contains($key, 'REVISION DE NOTAS')) {
                continue;
            }

            if (str_contains($key, 'SINCRON')) {
                $module['classes'][] = $date;

                if ($module['horario'] === null) {
                    $module['horario'] = $this->extractSchedule($activity);
                }

                continue;
            }

            if (str_contains($key, 'EXAMEN FINAL')) {
                $module['finals'][] = $date;

                continue;
            }

            if (str_contains($key, 'REMEDIAL')) {
                $event = $this->buildEvent($date, $activity, 'azul');
                $targets = $this->remedialTargets($activity);

                if ($targets !== []) {
                    foreach ($targets as $target) {
                        $remedials[$module['nivel'].'#'.$target][] = $event;
                    }
                } else {
                    $module['events'][] = $event;
                }

                continue;
            }

            $color = str_contains($key, 'FERIADO') || str_contains($key, 'DIA LIBRE') ? 'dorado' : 'morado';
            $module['events'][] = $this->buildEvent($date, $activity, $color);
        }
    }

    private function finalizeModule(array $module, array $remedials): ?array
    {
        $inicio = $module['inicio_lunes_iso'] ?? null;

        if ($inicio === null) {
            return null;
        }

        $target = $module['nivel'].'#'.$this->careerKey((string) $module['modulo']);

        if (isset($remedials[$target])) {
            $module['events'] = array_merge($module['events'], $remedials[$target]);
        }

        $classes = array_values(array_unique($module['classes']));
        sort($classes);

        $finals = array_values(array_unique($module['finals']));
        sort($finals);

        $events = [];

        foreach ($module['events'] as $event) {
            $labelKey = preg_replace('/[^A-Z0-9]/', '', $this->careerKey($event['label'])) ?? $event['label'];
            $events[$event['date'].'|'.$labelKey] = $event;
        }

        $events = array_values($events);
        usort($events, fn (array $a, array $b): int => [$a['date'], $a['label']] <=> [$b['date'], $b['label']]);

        $finISO = $finals === [] ? null : $finals[array_key_last($finals)];
        $start = CarbonImmutable::parse($inicio);

        return [
            'career_name' => $module['career_name'],
            'mes' => self::MONTH_NAMES[(int) $start->month],
            'nivel' => $module['nivel'],
            'modulo' => $module['modulo'],
            'asignatura' => $module['asignatura'],
            'docente' => $module['docente'],
            'inicio_lunes_iso' => $inicio,
            'fin_iso' => $finISO,
            'fin_texto' => $finISO !== null ? $this->formatLongDate($finISO) : 'Consultar Aula Virtual',
            'clases' => $classes,
            'cronograma_eventos' => $events,
            'horario' => $module['horario'] ?? '20:00 a 22:00 horas',
            'habilitado' => true,
        ];
    }

    private function buildWeekMap(Spreadsheet $spreadsheet, array $years): array
    {
        $sheet = null;

        foreach ($spreadsheet->getWorksheetIterator() as $candidate) {
            if ($this->careerKey($candidate->getTitle()) === 'CRONOGRAMA') {
                $sheet = $candidate;
                break;
            }
        }

        if ($sheet === null) {
            return ['weeks' => [], 'special' => []];
        }

        $headerRow = null;
        $weekColumn = null;
        $mondayColumn = null;
        $monthColumn = null;
        $highestRow = $sheet->getHighestDataRow();
        $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($row = 1; $row <= min($highestRow, 30); $row++) {
            $values = [];

            for ($column = 1; $column <= $highestColumn; $column++) {
                $values[$column] = $this->upper((string) ($this->cellValue($sheet, $column, $row) ?? ''));
            }

            if (in_array('SEMANA', $values, true) && in_array('LUNES', $values, true)) {
                $headerRow = $row;
                $weekColumn = array_search('SEMANA', $values, true);
                $mondayColumn = array_search('LUNES', $values, true);
                $monthColumn = array_search('MES', $values, true);
                break;
            }
        }

        if ($headerRow === null || $weekColumn === null || $mondayColumn === null) {
            return ['weeks' => [], 'special' => []];
        }

        $weekMap = [];
        $special = [];
        $baseMonday = null;
        $firstWeek = null;
        $recesses = 0;

        for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
            $weekLabel = $this->upper((string) ($this->cellValue($sheet, $weekColumn, $row) ?? ''));
            $week = $this->parseDayNumber($weekLabel);
            $mondayDay = $this->parseDayNumber($this->cellValue($sheet, $mondayColumn, $row));
            $monthText = $monthColumn !== null ? (string) $this->cellValue($sheet, $monthColumn, $row) : '';

            if ($baseMonday === null) {
                $month = $this->firstMonthInText($monthText);

                if ($week === null || $mondayDay === null || $month === null) {
                    continue;
                }

                $baseMonday = CarbonImmutable::create(
                    $this->yearForMonth($month, $years),
                    $month,
                    min($mondayDay, 28),
                    12,
                );
                $firstWeek = $week;
                $weekMap[$week] = $baseMonday->toDateString();

                continue;
            }

            if ($week === null) {
                if ($mondayDay === null) {
                    continue;
                }

                if ($weekLabel === '') {
                    $recesses++;

                    continue;
                }

                $month = $this->firstMonthInText($monthText);

                if ($month === null) {
                    continue;
                }

                $labelMonday = CarbonImmutable::create(
                    $this->yearForMonth($month, $years),
                    $month,
                    $mondayDay,
                    12,
                );

                $dates = [];

                foreach (range(0, 6) as $offset) {
                    $dates[] = $labelMonday->addDays($offset)->toDateString();
                }

                $special[$this->careerKey($weekLabel)] = $dates;

                continue;
            }

            $monday = $baseMonday->addDays(7 * ($week - $firstWeek) + 7 * $recesses);
            $weekMap[$week] = $monday->toDateString();
        }

        return ['weeks' => $weekMap, 'special' => $special];
    }

    private function detectPeriodYears(Spreadsheet $spreadsheet): array
    {
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $rows = $sheet->rangeToArray('A1:AZ15', null, false, false, false);

            foreach ($rows as $row) {
                foreach ($row as $value) {
                    $text = $this->normalizeSpaces((string) ($value ?? ''));

                    if (! str_contains($this->upper($text), 'PERIODO')) {
                        continue;
                    }

                    if (preg_match('/(\d{2,4})\s*[-\x{2013}]\s*(\d{2,4})/u', $text, $matches) === 1) {
                        $start = (int) $matches[1];
                        $end = (int) $matches[2];

                        if ($start < 100) {
                            $start += 2000;
                        }

                        if ($end < 100) {
                            $end += 2000;
                        }

                        return [$start, $end];
                    }
                }
            }
        }

        $now = CarbonImmutable::now();
        $start = $now->month >= 8 ? $now->year : $now->year - 1;

        return [$start, $start + 1];
    }

    private function isModuleRow(array $row, array $layout): bool
    {
        $modality = $this->careerKey((string) ($row[$layout['modality']] ?? ''));

        if ($modality === '' || $modality === 'MODALIDAD') {
            return false;
        }

        if (
            ! str_contains($modality, 'LINEA')
            && ! str_contains($modality, 'PRESENCIAL')
            && ! str_contains($modality, 'HIBRID')
        ) {
            return false;
        }

        $career = $this->normalizeSpaces((string) ($row[$layout['career']] ?? ''));
        $subject = $this->normalizeSpaces((string) ($row[$layout['asignatura']] ?? ''));

        return $career !== '' && $subject !== '';
    }

    private function isWeekBlock(array $row, int $weekColumn): bool
    {
        return $this->parseDayNumber($row[$weekColumn] ?? null) !== null;
    }

    private function normalizeModuleNumber(string $value): string
    {
        $value = $this->upper($value);

        if (preg_match('/^(\d+)\s*\(/u', $value, $matches) === 1) {
            return $matches[1];
        }

        return $value;
    }

    private function normalizeLevel(string $value): ?string
    {
        $key = $this->careerKey($value);

        if ($key === '') {
            return null;
        }

        $key = str_replace(['1ER', '1RO', '1°', '1º'], 'PRIMER', $key);
        $key = str_replace(['2DO', '2°', '2º'], 'SEGUNDO', $key);
        $key = str_replace(['3ER', '3RO', '3°', '3º'], 'TERCER', $key);
        $key = str_replace(['4TO', '4°', '4º'], 'CUARTO', $key);

        return match (true) {
            str_contains($key, 'PRIMER') => 'PRIMER NIVEL',
            str_contains($key, 'SEGUNDO') => 'SEGUNDO NIVEL',
            str_contains($key, 'TERCER') => 'TERCER NIVEL',
            str_contains($key, 'CUARTO') => 'CUARTO NIVEL',
            default => null,
        };
    }

    private function formatTeacher(string $title, string $name): string
    {
        $name = $this->normalizeSpaces($name);

        if ($name === '') {
            return 'Docente Asignado';
        }

        if (preg_match('/^(PhD\.|PHD\.|Mag\.|MAG\.|MSc\.|MSC\.|Ing\.|Lcdo\.|Lcda\.|Dr\.|Dra\.)/u', $name) === 1) {
            return $name;
        }

        $titleKey = $this->careerKey($title);
        $prefix = str_contains($titleKey, 'DOCTOR') || str_contains($titleKey, 'PHD') ? 'PhD.' : 'Mag.';

        return $prefix.' '.mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    private function extractSchedule(string $activity): string
    {
        if (preg_match('/(\d{1,2})H(\d{2})\s*(?:A|A LAS?|-)\s*(\d{1,2})H(\d{2})/u', $activity, $matches) === 1) {
            return sprintf(
                '%02d:%s a %02d:%s horas',
                (int) $matches[1],
                $matches[2],
                (int) $matches[3],
                $matches[4],
            );
        }

        return '20:00 a 22:00 horas';
    }

    private function buildEvent(string $date, string $activity, string $color): array
    {
        return [
            'date' => $date,
            'label' => $this->cleanActivityLabel($activity),
            'color' => $color,
        ];
    }

    private function remedialTargets(string $activity): array
    {
        $key = $this->careerKey($activity);

        if (preg_match('/REMEDIAL.*?MODULO[\s_]*(\d+(?:_\d+)*)/u', $key, $matches) === 1) {
            return array_map(
                fn (string $number): string => (string) (int) $number,
                explode('_', $matches[1])
            );
        }

        if (str_contains($key, 'TRANSVERSAL')) {
            return ['TRANSVERSAL'];
        }

        return [];
    }

    private function cleanActivityLabel(string $activity): string
    {
        $activity = str_replace('**', '', $activity);
        $activity = preg_replace('/\s+PAO\b/i', '', $activity) ?? $activity;

        return $this->normalizeSpaces($activity);
    }

    private function canonicalCareerName(string $career): string
    {
        $normalized = $this->careerKey($career);

        if (isset(self::CAREER_ALIASES[$normalized])) {
            return self::CAREER_ALIASES[$normalized];
        }

        return $this->upper($career);
    }

    private function formatLongDate(string $iso): string
    {
        $date = CarbonImmutable::parse($iso);

        return self::DAY_NAMES[(int) $date->dayOfWeekIso].' '.$date->day.' de '
            .mb_strtolower(self::MONTH_NAMES[(int) $date->month], 'UTF-8').' '.$date->year;
    }

    private function firstMonthInText(string $text): ?int
    {
        $key = $this->careerKey($text);

        foreach (self::MONTHS as $name => $number) {
            if (str_contains($key, $name)) {
                return $number;
            }
        }

        return null;
    }

    private function yearForMonth(int $month, array $years): int
    {
        return $month >= 8 ? $years[0] : $years[1];
    }

    private function cellValue(Worksheet $sheet, int $column, int $row): mixed
    {
        $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column).$row);
        $value = $cell->getValue();

        if (is_string($value) && str_starts_with($value, '=')) {
            $cached = $cell->getOldCalculatedValue();

            return $cached ?? $value;
        }

        return $value;
    }

    private function parseDayNumber(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $number = (int) $value;

            return $number >= 0 && $number <= 31 ? $number : null;
        }

        $text = $this->normalizeSpaces((string) $value);

        if (preg_match('/^\d{1,2}$/', $text) === 1) {
            return (int) $text;
        }

        return null;
    }

    private function normalizeSpaces(string $value): string
    {
        $value = str_replace(["\u{00A0}", "\r", "\n", "\t"], ' ', $value);

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    private function upper(string $value): string
    {
        return Str::upper($this->normalizeSpaces($value));
    }

    private function careerKey(string $value): string
    {
        return Str::upper(Str::ascii($this->normalizeSpaces($value)));
    }

    private function skippedSheetKeys(): array
    {
        return array_map(fn (string $name): string => $this->careerKey($name), self::SKIPPED_SHEETS);
    }
}
