<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Deterministic flat-file quiz importer (CSV, JSON, Aiken) — Zero Generative AI / Zero RAG.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn;

defined('MOODLE_INTERNAL') || die();

class quiz_importer {

    const MAX_FILE_BYTES = 524288; // 512 KB.
    const MAX_QUESTIONS = 100;
    const MAX_TEXT_LENGTH = 1000;
    const MIN_OPTIONS = 2;
    const MAX_OPTIONS = 6;

    /**
     * Normalize raw uploaded file content to clean UTF-8 without BOM.
     *
     * @param string $raw
     * @return string
     */
    public static function normalize_utf8($raw) {
        if ($raw === null || $raw === '') {
            return '';
        }
        // Strip UTF-8 BOM if present.
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
            $raw = substr($raw, 3);
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
            if (function_exists('mb_convert_encoding')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            }
        }
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        return $raw;
    }

    /**
     * Parse raw content according to selected format ('auto', 'csv', 'json', 'aiken').
     *
     * @param string $raw
     * @param string $format
     * @param string $defaulttopic
     * @param string $filename
     * @return array ['questions' => array, 'errors' => array, 'detected_format' => string]
     */
    public static function parse($raw, $format = 'auto', $defaulttopic = 'General', $filename = '') {
        if (strlen((string) $raw) > self::MAX_FILE_BYTES) {
            return [
                'questions' => [],
                'errors' => ['El archivo supera el límite máximo permitido de 512 KB.'],
                'detected_format' => $format,
            ];
        }

        $text = trim(self::normalize_utf8((string) $raw));
        if ($text === '') {
            return [
                'questions' => [],
                'errors' => ['El archivo está vacío.'],
                'detected_format' => $format,
            ];
        }

        $detected = strtolower(trim((string) $format));
        if ($detected === '' || $detected === 'auto') {
            $detected = self::detect_format($text, $filename);
        }

        switch ($detected) {
            case 'json':
                $res = self::parse_json($text, $defaulttopic);
                break;
            case 'aiken':
                $res = self::parse_aiken($text, $defaulttopic);
                break;
            case 'csv':
            default:
                $detected = 'csv';
                $res = self::parse_csv($text, $defaulttopic);
                break;
        }

        if (count($res['questions']) > self::MAX_QUESTIONS) {
            $res['errors'][] = 'Se supera el máximo permitido de ' . self::MAX_QUESTIONS . ' preguntas por importación.';
            $res['questions'] = array_slice($res['questions'], 0, self::MAX_QUESTIONS);
        }

        $res['detected_format'] = $detected;
        return $res;
    }

    /**
     * Auto-detect format from filename extension or content structure.
     *
     * @param string $text
     * @param string $filename
     * @return string
     */
    public static function detect_format($text, $filename = '') {
        $ext = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
        if ($ext === 'json') {
            return 'json';
        }
        if ($ext === 'csv') {
            return 'csv';
        }
        $first = substr(ltrim($text), 0, 1);
        if ($first === '[' || $first === '{') {
            return 'json';
        }
        if (preg_match('/^ANSWER\s*:/im', $text)) {
            return 'aiken';
        }
        return 'csv';
    }

    /**
     * Validate and normalize a single parsed question structure.
     *
     * @param array $rawitem
     * @param string $defaulttopic
     * @param string $loclabel
     * @return array ['question' => array|null, 'error' => string|null]
     */
    public static function validate_question_item(array $rawitem, $defaulttopic = 'General', $loclabel = '') {
        $prefix = $loclabel !== '' ? "{$loclabel}: " : '';

        $question = trim((string) ($rawitem['question_text'] ?? ''));
        if (mb_strlen($question) < 3) {
            return ['question' => null, 'error' => "{$prefix}El enunciado de la pregunta es obligatorio (mínimo 3 caracteres)."];
        }
        if (mb_strlen($question) > self::MAX_TEXT_LENGTH) {
            return ['question' => null, 'error' => "{$prefix}El enunciado supera los " . self::MAX_TEXT_LENGTH . ' caracteres.'];
        }

        $options = [];
        $seen = [];
        foreach ((array) ($rawitem['options'] ?? []) as $opt) {
            $clean = trim((string) $opt);
            if ($clean === '') {
                continue;
            }
            $lower = mb_strtolower($clean);
            if (isset($seen[$lower])) {
                return ['question' => null, 'error' => "{$prefix}Existen opciones duplicadas ('{$clean}')."];
            }
            $seen[$lower] = true;
            $options[] = $clean;
        }

        if (count($options) < self::MIN_OPTIONS) {
            return ['question' => null, 'error' => "{$prefix}Se requieren al menos " . self::MIN_OPTIONS . ' opciones válidas.'];
        }
        if (count($options) > self::MAX_OPTIONS) {
            return ['question' => null, 'error' => "{$prefix}Máximo " . self::MAX_OPTIONS . ' opciones por pregunta.'];
        }

        $correctindex = self::resolve_correct_index($rawitem['correct'] ?? null, $options, !empty($rawitem['correct_is_zero_based']));
        if ($correctindex === null) {
            return ['question' => null, 'error' => "{$prefix}La respuesta correcta no coincide con ninguna opción (use A-F, índice o texto exacto)."];
        }

        $difficulty = self::normalize_difficulty((string) ($rawitem['difficulty'] ?? 'Media'));
        $topic = trim((string) ($rawitem['topic'] ?? ''));
        if ($topic === '') {
            $topic = trim((string) $defaulttopic) ?: 'General';
        }
        $topic = mb_substr($topic, 0, 100);

        $explanation = trim((string) ($rawitem['explanation'] ?? ''));
        if (mb_strlen($explanation) > self::MAX_TEXT_LENGTH) {
            $explanation = mb_substr($explanation, 0, self::MAX_TEXT_LENGTH);
        }

        return [
            'question' => [
                'question_text' => $question,
                'options' => $options,
                'correct_index' => $correctindex,
                'correct_answer' => $options[$correctindex],
                'difficulty' => $difficulty,
                'topic' => $topic,
                'explanation' => $explanation,
                'active' => isset($rawitem['active']) ? (int) ((bool) $rawitem['active']) : 1,
            ],
            'error' => null,
        ];
    }

    /**
     * Resolve correct answer given letter (A..F), index, or exact text.
     *
     * @param mixed $rawcorrect
     * @param array $options
     * @param bool $zerobased
     * @return int|null
     */
    protected static function resolve_correct_index($rawcorrect, array $options, $zerobased = false) {
        if ($rawcorrect === null || $rawcorrect === '') {
            return null;
        }
        $count = count($options);

        if (is_int($rawcorrect) || (is_string($rawcorrect) && preg_match('/^\d+$/', trim($rawcorrect)))) {
            $num = (int) trim((string) $rawcorrect);
            if ($zerobased) {
                return ($num >= 0 && $num < $count) ? $num : null;
            }
            // In CSV/human sheets, 1..N is 1-based; 0 is accepted as index 0.
            if ($num === 0) {
                return 0;
            }
            if ($num >= 1 && $num <= $count) {
                return $num - 1;
            }
            return null;
        }

        $str = trim((string) $rawcorrect);
        if (preg_match('/^[A-Fa-f]$/', $str)) {
            $idx = ord(strtoupper($str)) - ord('A');
            return ($idx >= 0 && $idx < $count) ? $idx : null;
        }

        $needle = mb_strtolower($str);
        foreach ($options as $idx => $opt) {
            if (mb_strtolower($opt) === $needle) {
                return $idx;
            }
        }
        return null;
    }

    /**
     * Normalize difficulty label to Facil | Media | Dificil.
     *
     * @param string $raw
     * @return string
     */
    public static function normalize_difficulty($raw) {
        $lower = mb_strtolower(trim($raw));
        if (in_array($lower, ['facil', 'fácil', 'easy', 'baja'], true)) {
            return 'Facil';
        }
        if (in_array($lower, ['dificil', 'difícil', 'hard', 'alta'], true)) {
            return 'Dificil';
        }
        return 'Media';
    }

    /**
     * Parse CSV flat file (supports ',' and ';' delimiters).
     *
     * @param string $text
     * @param string $defaulttopic
     * @return array
     */
    protected static function parse_csv($text, $defaulttopic) {
        $lines = explode("\n", $text);
        $firstline = $lines[0] ?? '';
        $delimiter = (substr_count($firstline, ';') > substr_count($firstline, ',')) ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);

        $header = fgetcsv($handle, 0, $delimiter);
        if (!$header || count($header) < 4) {
            fclose($handle);
            return [
                'questions' => [],
                'errors' => ['Encabezado CSV inválido. Se esperan columnas: pregunta, opcion_a, opcion_b, correcta...'],
            ];
        }

        $colmap = [];
        foreach ($header as $idx => $name) {
            $key = mb_strtolower(trim((string) $name));
            $colmap[$key] = $idx;
        }

        $questions = [];
        $errors = [];
        $rownum = 1;

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rownum++;
            if ($row === [null] || count(array_filter($row, function($v) {
                return trim((string) $v) !== '';
            })) === 0) {
                continue;
            }

            $get = function(array $aliases) use ($row, $colmap) {
                foreach ($aliases as $alias) {
                    if (isset($colmap[$alias]) && isset($row[$colmap[$alias]])) {
                        return trim((string) $row[$colmap[$alias]]);
                    }
                }
                return '';
            };

            $opts = [];
            foreach (['opcion_a', 'opcion_b', 'opcion_c', 'opcion_d', 'opcion_e', 'opcion_f'] as $optcol) {
                if (isset($colmap[$optcol]) && isset($row[$colmap[$optcol]])) {
                    $val = trim((string) $row[$colmap[$optcol]]);
                    if ($val !== '') {
                        $opts[] = $val;
                    }
                }
            }
            if (empty($opts)) {
                foreach (['option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f'] as $optcol) {
                    if (isset($colmap[$optcol]) && isset($row[$colmap[$optcol]])) {
                        $val = trim((string) $row[$colmap[$optcol]]);
                        if ($val !== '') {
                            $opts[] = $val;
                        }
                    }
                }
            }

            $rawitem = [
                'question_text' => $get(['pregunta', 'question', 'enunciado']),
                'options' => $opts,
                'correct' => $get(['correcta', 'respuesta_correcta', 'answer', 'correct']),
                'correct_is_zero_based' => false,
                'difficulty' => $get(['dificultad', 'difficulty']),
                'topic' => $get(['tema', 'topic']),
                'explanation' => $get(['explicacion', 'feedback', 'explanation']),
            ];

            $validated = self::validate_question_item($rawitem, $defaulttopic, "Fila {$rownum}");
            if ($validated['error'] !== null) {
                $errors[] = $validated['error'];
            } else {
                $questions[] = $validated['question'];
            }
        }

        fclose($handle);
        return ['questions' => $questions, 'errors' => $errors];
    }

    /**
     * Parse JSON flat file (array of questions or object with 'questions' key).
     *
     * @param string $text
     * @param string $defaulttopic
     * @return array
     */
    protected static function parse_json($text, $defaulttopic) {
        $decoded = json_decode($text, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return [
                'questions' => [],
                'errors' => ['JSON inválido: ' . json_last_error_msg()],
            ];
        }

        $items = isset($decoded['questions']) && is_array($decoded['questions']) ? $decoded['questions'] : $decoded;
        if (empty($items) || !array_is_list($items)) {
            return [
                'questions' => [],
                'errors' => ['El JSON debe contener una lista de objetos de preguntas.'],
            ];
        }

        $questions = [];
        $errors = [];
        foreach ($items as $idx => $item) {
            $pos = $idx + 1;
            if (!is_array($item)) {
                $errors[] = "Elemento #{$pos}: debe ser un objeto JSON.";
                continue;
            }
            $haszerobased = array_key_exists('correct_index', $item)
                || (array_key_exists('correcta', $item) && is_int($item['correcta']));
            $rawcorrect = $item['correct_index']
                ?? $item['correcta']
                ?? $item['respuesta_correcta']
                ?? $item['answer']
                ?? null;

            $rawitem = [
                'question_text' => $item['pregunta'] ?? $item['question'] ?? '',
                'options' => $item['opciones'] ?? $item['options'] ?? [],
                'correct' => $rawcorrect,
                'correct_is_zero_based' => $haszerobased,
                'difficulty' => $item['dificultad'] ?? $item['difficulty'] ?? 'Media',
                'topic' => $item['tema'] ?? $item['topic'] ?? '',
                'explanation' => $item['explicacion'] ?? $item['feedback'] ?? $item['explanation'] ?? '',
                'active' => $item['activo'] ?? $item['active'] ?? true,
            ];

            $validated = self::validate_question_item($rawitem, $defaulttopic, "Elemento #{$pos}");
            if ($validated['error'] !== null) {
                $errors[] = $validated['error'];
            } else {
                $questions[] = $validated['question'];
            }
        }

        return ['questions' => $questions, 'errors' => $errors];
    }

    /**
     * Parse plain-text Aiken format (supports optional FEEDBACK:, TOPIC:, DIFFICULTY: lines).
     *
     * @param string $text
     * @param string $defaulttopic
     * @return array
     */
    protected static function parse_aiken($text, $defaulttopic) {
        $blocks = preg_split('/\n\s*\n+/', trim($text));
        $questions = [];
        $errors = [];

        foreach ($blocks as $bidx => $block) {
            $blocknum = $bidx + 1;
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), function($l) {
                return $l !== '';
            }));
            if (empty($lines)) {
                continue;
            }

            $qtext = '';
            $options = [];
            $answer = null;
            $explanation = '';
            $topic = '';
            $difficulty = 'Media';

            foreach ($lines as $line) {
                if (preg_match('/^ANSWER\s*:\s*(.+)$/i', $line, $m)) {
                    $answer = trim($m[1]);
                } else if (preg_match('/^(?:FEEDBACK|EXPLICACION|EXPLICACIÓN)\s*:\s*(.+)$/i', $line, $m)) {
                    $explanation = trim($m[1]);
                } else if (preg_match('/^(?:TOPIC|TEMA)\s*:\s*(.+)$/i', $line, $m)) {
                    $topic = trim($m[1]);
                } else if (preg_match('/^(?:DIFFICULTY|DIFICULTAD)\s*:\s*(.+)$/i', $line, $m)) {
                    $difficulty = trim($m[1]);
                } else if (preg_match('/^([A-Fa-f])[\.\)]\s+(.+)$/', $line, $m)) {
                    $options[] = trim($m[2]);
                } else if ($qtext === '' && empty($options)) {
                    $qtext = $line;
                } else if (empty($options)) {
                    $qtext .= ' ' . $line;
                }
            }

            if ($answer === null) {
                $errors[] = "Bloque #{$blocknum}: falta la línea obligatoria 'ANSWER: <letra>'.";
                continue;
            }

            $rawitem = [
                'question_text' => $qtext,
                'options' => $options,
                'correct' => $answer,
                'correct_is_zero_based' => false,
                'difficulty' => $difficulty,
                'topic' => $topic,
                'explanation' => $explanation,
            ];

            $validated = self::validate_question_item($rawitem, $defaulttopic, "Bloque #{$blocknum}");
            if ($validated['error'] !== null) {
                $errors[] = $validated['error'];
            } else {
                $questions[] = $validated['question'];
            }
        }

        return ['questions' => $questions, 'errors' => $errors];
    }

    /**
     * Generate downloadable sample template content for teachers.
     *
     * @param string $format 'csv' | 'json' | 'aiken'
     * @param string $topic
     * @return array ['filename' => string, 'mimetype' => string, 'content' => string]
     */
    public static function generate_template($format, $topic = 'Tema X') {
        $safelabel = trim((string) $topic) ?: 'Tema X';

        if ($format === 'json') {
            $sample = [
                [
                    'pregunta' => "¿Cuál es el objetivo principal del concepto clave estudiado en {$safelabel}?",
                    'opciones' => [
                        'Aplicar el principio fundamental de forma estructurada',
                        'Reemplazar por completo el análisis teórico',
                        'Omitir la verificación de resultados',
                        'Duplicar procesos sin control',
                    ],
                    'correct_index' => 0,
                    'dificultad' => 'Media',
                    'tema' => $safelabel,
                    'explicacion' => 'Esta alternativa resume el concepto central expuesto en la lectura.',
                ],
                [
                    'pregunta' => "¿Qué elemento permite verificar la correcta comprensión de {$safelabel}?",
                    'opciones' => [
                        'La memorización mecánica sin contexto',
                        'La resolución práctica de ejemplos aplicados',
                        'Ignorar las definiciones previas',
                        'Evitar la retroalimentación docente',
                    ],
                    'correct_index' => 1,
                    'dificultad' => 'Facil',
                    'tema' => $safelabel,
                    'explicacion' => 'Aplicar el concepto en ejercicios concretos consolida el aprendizaje.',
                ],
            ];
            return [
                'filename' => 'plantilla_quizzes_neurolearn.json',
                'mimetype' => 'application/json; charset=utf-8',
                'content' => json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            ];
        }

        if ($format === 'aiken') {
            $content = "¿Cuál es el objetivo principal del concepto clave estudiado en {$safelabel}?\n"
                . "A. Aplicar el principio fundamental de forma estructurada\n"
                . "B. Reemplazar por completo el análisis teórico\n"
                . "C. Omitir la verificación de resultados\n"
                . "D. Duplicar procesos sin control\n"
                . "ANSWER: A\n"
                . "FEEDBACK: Esta alternativa resume el concepto central expuesto en la lectura.\n"
                . "TOPIC: {$safelabel}\n"
                . "DIFFICULTY: Media\n\n"
                . "¿Qué elemento permite verificar la correcta comprensión de {$safelabel}?\n"
                . "A. La memorización mecánica sin contexto\n"
                . "B. La resolución práctica de ejemplos aplicados\n"
                . "C. Ignorar las definiciones previas\n"
                . "D. Evitar la retroalimentación docente\n"
                . "ANSWER: B\n"
                . "FEEDBACK: Aplicar el concepto en ejercicios concretos consolida el aprendizaje.\n";
            return [
                'filename' => 'plantilla_quizzes_neurolearn_aiken.txt',
                'mimetype' => 'text/plain; charset=utf-8',
                'content' => $content,
            ];
        }

        // Default CSV (UTF-8 with BOM for clean Excel opening in Spanish Windows).
        $rows = [
            ['pregunta', 'opcion_a', 'opcion_b', 'opcion_c', 'opcion_d', 'correcta', 'dificultad', 'tema', 'explicacion'],
            [
                "¿Cuál es el objetivo principal del concepto clave estudiado en {$safelabel}?",
                'Aplicar el principio fundamental de forma estructurada',
                'Reemplazar por completo el análisis teórico',
                'Omitir la verificación de resultados',
                'Duplicar procesos sin control',
                'A',
                'Media',
                $safelabel,
                'Esta alternativa resume el concepto central expuesto en la lectura.',
            ],
            [
                "¿Qué elemento permite verificar la correcta comprensión de {$safelabel}?",
                'La memorización mecánica sin contexto',
                'La resolución práctica de ejemplos aplicados',
                'Ignorar las definiciones previas',
                'Evitar la retroalimentación docente',
                'B',
                'Facil',
                $safelabel,
                'Aplicar el concepto en ejercicios concretos consolida el aprendizaje.',
            ],
        ];
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = "\xEF\xBB\xBF" . stream_get_contents($handle);
        fclose($handle);

        return [
            'filename' => 'plantilla_quizzes_neurolearn.csv',
            'mimetype' => 'text/csv; charset=utf-8',
            'content' => $csv,
        ];
    }
}
