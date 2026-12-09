<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvExportService
{
    /**
     * Ogni query seleziona esattamente le colonne di `headers`, nello stesso ordine,
     * ed esclude le righe con un internal_id nullo perché non sarebbero ripristinabili.
     *
     * @return array<string, array{label: string, description: string, filename: string, headers: array<int, string>, total: callable(): Builder, query: callable(): Builder}>
     */
    private function definitions(): array
    {
        return [
            'likes' => [
                'label' => 'Like alle attività',
                'description' => 'Like degli studenti alle attività.',
                'filename' => 'like-attivita.csv',
                'headers' => ['id_corso', 'id_alunno'],
                'total' => fn (): Builder => DB::table('activity_likes'),
                'query' => fn (): Builder => DB::table('activity_likes as al')
                    ->join('activities as a', 'a.id', '=', 'al.activity_id')
                    ->join('student_profiles as sp', 'sp.user_id', '=', 'al.user_id')
                    ->whereNotNull('a.internal_id')
                    ->whereNotNull('sp.internal_id')
                    ->orderBy('al.id')
                    ->select(['a.internal_id as id_corso', 'sp.internal_id as id_alunno']),
            ],
            'recovery-recommendations' => [
                'label' => 'Segnalazione rinforzi',
                'description' => 'Studenti segnalati dai docenti per un rinforzo.',
                'filename' => 'segnalazioni-rinforzi.csv',
                'headers' => ['id_docente', 'id_classe', 'id_materia', 'id_alunno'],
                'total' => fn (): Builder => DB::table('recovery_recommendations'),
                'query' => fn (): Builder => DB::table('recovery_recommendations as rr')
                    ->join('teaching_assignments as ta', 'ta.id', '=', 'rr.teaching_assignment_id')
                    ->join('teacher_profiles as tp', 'tp.id', '=', 'ta.teacher_profile_id')
                    ->join('school_classes as sc', 'sc.id', '=', 'ta.school_class_id')
                    ->join('subjects as s', 's.id', '=', 'ta.subject_id')
                    ->join('student_profiles as sp', 'sp.id', '=', 'rr.student_profile_id')
                    ->whereNotNull('tp.internal_id')
                    ->whereNotNull('sc.internal_id')
                    ->whereNotNull('s.internal_id')
                    ->whereNotNull('sp.internal_id')
                    ->orderBy('rr.id')
                    ->select(['tp.internal_id as id_docente', 'sc.internal_id as id_classe', 's.internal_id as id_materia', 'sp.internal_id as id_alunno']),
            ],
        ];
    }

    /** @return array<int, string> */
    public function types(): array
    {
        return array_keys($this->definitions());
    }

    /** @return array{label: string, description: string, filename: string, headers: array<int, string>} */
    public function info(string $type): array
    {
        $definition = $this->definition($type);

        return [
            'label' => $definition['label'],
            'description' => $definition['description'],
            'filename' => $definition['filename'],
            'headers' => $definition['headers'],
        ];
    }

    /** @return array{exportable: int, skipped: int} */
    public function counts(string $type): array
    {
        $definition = $this->definition($type);
        $total = $definition['total']()->count();
        $exportable = $definition['query']()->reorder()->count();

        return ['exportable' => $exportable, 'skipped' => $total - $exportable];
    }

    public function stream(string $type): StreamedResponse
    {
        $definition = $this->definition($type);

        return response()->streamDownload(function () use ($definition): void {
            $handle = fopen('php://output', 'wb') ?: throw new RuntimeException('Impossibile aprire lo stream di output.');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $definition['headers'], ';', '"', '');

            foreach ($definition['query']()->cursor() as $row) {
                fputcsv($handle, array_values((array) $row), ';', '"', '');
            }

            fclose($handle);
        }, $definition['filename'], ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{label: string, description: string, filename: string, headers: array<int, string>, total: callable(): Builder, query: callable(): Builder} */
    private function definition(string $type): array
    {
        return $this->definitions()[$type] ?? throw new InvalidArgumentException("Tipo di export non valido: {$type}");
    }
}
