<?php

namespace App\Services;

use App\Enums\ClassroomBuilding;
use App\Enums\ClassroomFloor;
use App\Enums\ClassroomType;
use App\Enums\TeacherContract;
use App\Enums\TeacherJob;
use App\Enums\Track;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CsvImportService
{
    private const DEFINITIONS = [
        'categories' => [
            'model' => Category::class,
            'headers' => ['id_cat_corso', 'descrizione'],
        ],
        'classrooms' => [
            'model' => Classroom::class,
            'headers' => ['id_aula', 'descrizione', 'capienza', 'piano', 'edificio', 'tipo_aula'],
        ],
        'departments' => [
            'model' => Department::class,
            'headers' => ['id_dipartimento', 'descrizione'],
        ],
        'subjects' => [
            'model' => Subject::class,
            'headers' => ['id_materia', 'descrizione', 'id_dipartimento'],
        ],
        'school-classes' => [
            'model' => SchoolClass::class,
            'headers' => ['id_classe', 'indirizzo'],
        ],
        'teachers' => [
            'model' => TeacherProfile::class,
            'headers' => ['id_docente', 'email', 'cognome', 'nome', 'cf', 'data_nascita', 'id_dipartimento', 'ruolo', 'indeterminato', 'id_classe_coord', 'id_resp_dip', 'no_prima ora', 'ore_servizio'],
        ],
        'department-coordinators' => [
            'model' => Department::class,
            'headers' => ['id_dipartimento', 'id_doc_coord'],
        ],
    ];

    public function headers(string $type): array
    {
        return $this->definition($type)['headers'];
    }

    /**
     * @return array{total: int, valid: int, inserted: int, updated: int, errors: array<int, string>, preview: array<int, array{record: int, id: string, description: string}>}
     */
    public function process(string $type, string $path, bool $import = false): array
    {
        $definition = $this->definition($type);
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'Impossibile leggere il file CSV.']);
        }

        try {
            $header = fgetcsv($handle, null, ';', '"', '');
            $headers = is_array($header)
                ? array_map(fn ($value) => mb_strtolower(trim((string) $value)), $header)
                : [];
            if (isset($headers[0])) {
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
            }

            if ($headers !== $definition['headers']) {
                throw ValidationException::withMessages([
                    'file' => 'Intestazione non valida. Colonne richieste, nell’ordine: '.implode(';', $definition['headers']),
                ]);
            }

            $run = function () use ($handle, $type, $definition, $import): array {
                $result = ['total' => 0, 'valid' => 0, 'inserted' => 0, 'updated' => 0, 'errors' => [], 'preview' => []];
                $seen = [];
                $seenEmails = [];
                $seenCoordinators = [];
                $record = 1;
                $batch = [];
                $departmentIds = in_array($type, ['subjects', 'teachers', 'department-coordinators'], true) ? Department::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all() : [];
                $schoolClassIds = $type === 'teachers' ? SchoolClass::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all() : [];
                $teacherIds = $type === 'department-coordinators' ? TeacherProfile::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all() : [];

                while (($values = fgetcsv($handle, null, ';', '"', '')) !== false) {
                    $record++;
                    if ($values === [null]) {
                        continue;
                    }

                    $result['total']++;
                    if ($result['total'] > 5000) {
                        throw ValidationException::withMessages(['file' => 'Il file supera il limite di 5.000 record.']);
                    }
                    if (count($values) !== count($definition['headers'])) {
                        $result['errors'][$record] = 'Numero di colonne non valido.';

                        continue;
                    }
                    if (! mb_check_encoding(implode('', $values), 'UTF-8')) {
                        $result['errors'][$record] = 'Il record non è codificato in UTF-8.';

                        continue;
                    }

                    $row = array_combine($definition['headers'], array_map(fn ($value) => trim((string) $value), $values));
                    if ($type === 'school-classes') {
                        $row['id_classe'] = strtoupper($row['id_classe']);
                        $row['indirizzo'] = strtoupper($row['indirizzo']);
                    }
                    $id = $row[$definition['headers'][0]];
                    if ($id !== '' && isset($seen[$id])) {
                        $result['errors'][$record] = 'Codice duplicato nel file: '.$id;

                        continue;
                    }
                    $seen[$id] = true;
                    if ($type === 'teachers') {
                        $email = mb_strtolower($row['email']);
                        if ($email !== '' && isset($seenEmails[$email])) {
                            $result['errors'][$record] = 'Email duplicata nel file: '.$row['email'];

                            continue;
                        }
                        $seenEmails[$email] = true;
                    }
                    [$data, $messages] = $this->validateRow($type, $row, $departmentIds, $schoolClassIds, $teacherIds);
                    if ($messages !== []) {
                        $result['errors'][$record] = implode(' ', $messages);

                        continue;
                    }

                    if ($type === 'department-coordinators' && $row['id_doc_coord'] !== '') {
                        if (isset($seenCoordinators[$row['id_doc_coord']])) {
                            $result['errors'][$record] = 'Docente coordinatore duplicato nel file: '.$row['id_doc_coord'];

                            continue;
                        }
                        $seenCoordinators[$row['id_doc_coord']] = true;
                    }

                    $schoolClass = null;
                    $teacher = null;
                    $teacherUser = null;
                    if ($type === 'school-classes') {
                        [$schoolClass, $conflict] = $this->findSchoolClass($id, $data['year'], $data['section']);
                        if ($conflict) {
                            $result['errors'][$record] = 'La classe è in conflitto con dati già presenti.';

                            continue;
                        }
                    } elseif ($type === 'teachers') {
                        [$teacher, $teacherUser, $conflict] = $this->findTeacher($id, $data['user']['email']);
                        if ($conflict !== null) {
                            $result['errors'][$record] = $conflict;

                            continue;
                        }
                    }

                    $result['valid']++;
                    if (count($result['preview']) < 10) {
                        $result['preview'][] = ['record' => $record, 'id' => $id, 'description' => $data['description']];
                    }

                    if ($import) {
                        if ($type === 'teachers') {
                            $isNew = $teacher === null;
                            $teacherUser ??= new User;
                            if ($teacherUser->exists && mb_strtolower($teacherUser->email) !== mb_strtolower($data['user']['email'])) {
                                $teacherUser->forceFill(['email_verified_at' => null]);
                            }
                            $teacherUser->fill($data['user'])->save();
                            if (! $teacherUser->hasRole('teacher')) {
                                $teacherUser->assignRole('teacher');
                            }
                            $teacher ??= new TeacherProfile;
                            $profileData = $data['profile'];
                            if ($profileData['no_first_hour'] === null) {
                                unset($profileData['no_first_hour']);
                            }
                            $teacher->fill(['internal_id' => $id] + $profileData);
                            $teacherUser->teacherProfile()->save($teacher);
                            $result[$isNew ? 'inserted' : 'updated']++;
                        } elseif ($type === 'school-classes') {
                            $model = $schoolClass ?? new SchoolClass;
                            $isNew = ! $model->exists;
                            $model->fill(['internal_id' => $id] + $data)->save();
                            $result[$isNew ? 'inserted' : 'updated']++;
                        } elseif ($type === 'department-coordinators') {
                            $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
                            $coordinator = $data['teacher_profile_id'] === null
                                ? null
                                : TeacherProfile::query()->whereKey($data['teacher_profile_id'])->lockForUpdate()->firstOrFail();
                            $department->coordinators()
                                ->when($coordinator, fn ($query) => $query->where('id', '!=', $coordinator->id))
                                ->update(['responsible_department_id' => null]);
                            $coordinator?->update(['responsible_department_id' => $department->id]);
                            $result['updated']++;
                        } elseif ($type === 'departments') {
                            $model = Department::query()->updateOrCreate(['internal_id' => $id], $data);
                            $result[$model->wasRecentlyCreated ? 'inserted' : 'updated']++;
                        } else {
                            $batch[] = ['internal_id' => $id] + $data;
                            if (count($batch) === 200) {
                                $this->saveBatch($definition['model'], $batch, $result);
                                $batch = [];
                            }
                        }
                    }
                }

                if ($batch !== []) {
                    $this->saveBatch($definition['model'], $batch, $result);
                }

                return $result;
            };

            return $import ? DB::transaction($run) : $run();
        } finally {
            fclose($handle);
        }
    }

    private function saveBatch(string $model, array $batch, array &$result): void
    {
        $existing = $model::query()->whereIn('internal_id', array_column($batch, 'internal_id'))->count();
        $result['updated'] += $existing;
        $result['inserted'] += count($batch) - $existing;
        $model::query()->upsert($batch, ['internal_id'], array_keys($batch[0]));
    }

    private function definition(string $type): array
    {
        if (! isset(self::DEFINITIONS[$type])) {
            throw ValidationException::withMessages(['file' => 'Tipo di importazione non disponibile.']);
        }

        return self::DEFINITIONS[$type];
    }

    /**
     * @return array{?SchoolClass, bool}
     */
    private function findSchoolClass(string $id, int $year, string $section): array
    {
        $matches = SchoolClass::query()
            ->whereRaw('UPPER(internal_id) = ?', [$id])
            ->orWhereRaw('UPPER(description) = ?', [$id])
            ->orWhere(function ($query) use ($year, $section) {
                $query->where('year', $year)->whereRaw('UPPER(section) = ?', [$section]);
            })
            ->get();

        if ($matches->count() > 1) {
            return [null, true];
        }

        $schoolClass = $matches->first();
        if ($schoolClass && (
            ($schoolClass->internal_id !== null && strtoupper($schoolClass->internal_id) !== $id)
            || (int) $schoolClass->year !== $year
            || strtoupper($schoolClass->section) !== $section
        )) {
            return [null, true];
        }

        return [$schoolClass, false];
    }

    /**
     * @return array{?TeacherProfile, ?User, ?string}
     */
    private function findTeacher(string $id, string $email): array
    {
        $teacher = TeacherProfile::query()->with('user')->where('internal_id', $id)->first();
        $users = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->get();

        if ($users->count() > 1 || ($teacher && $users->isNotEmpty() && (int) $teacher->user_id !== (int) $users->first()->id)) {
            return [null, null, 'L’email è associata a un altro utente.'];
        }

        $user = $teacher ? $teacher->user : $users->first();
        if ($user) {
            $user->loadMissing(['teacherProfile', 'studentProfile']);
            if ($user->studentProfile) {
                return [null, null, 'L’utente ha già un profilo studente.'];
            }

            $teacher ??= $user->teacherProfile;
            if ($teacher && $teacher->internal_id !== null && $teacher->internal_id !== $id) {
                return [null, null, 'L’utente è già associato a un altro codice docente.'];
            }
        }

        return [$teacher, $user, null];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<int|string, int>  $departmentIds
     * @param  array<int|string, int>  $schoolClassIds
     * @param  array<int|string, int>  $teacherIds
     * @return array{array<string, mixed>, array<int, string>}
     */
    private function validateRow(string $type, array $row, array $departmentIds, array $schoolClassIds, array $teacherIds): array
    {
        if ($type === 'teachers') {
            return $this->validateTeacherRow($row, $departmentIds, $schoolClassIds);
        }

        if ($type === 'department-coordinators') {
            $validator = Validator::make($row, [
                'id_dipartimento' => ['required', 'string', 'max:10'],
                'id_doc_coord' => ['nullable', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                return [[], $validator->errors()->all()];
            }
            if (! isset($departmentIds[$row['id_dipartimento']])) {
                return [[], ['Il dipartimento indicato non esiste.']];
            }
            if ($row['id_doc_coord'] !== '' && ! isset($teacherIds[$row['id_doc_coord']])) {
                return [[], ['Il docente coordinatore indicato non esiste.']];
            }

            return [[
                'description' => $row['id_doc_coord'] === '' ? 'Nessun coordinatore' : 'Docente '.$row['id_doc_coord'],
                'department_id' => $departmentIds[$row['id_dipartimento']],
                'teacher_profile_id' => $row['id_doc_coord'] === '' ? null : $teacherIds[$row['id_doc_coord']],
            ], []];
        }

        if ($type === 'school-classes') {
            $tracks = [];
            foreach (Track::cases() as $track) {
                $tracks[strtoupper(substr($track->value, 0, 3))] = $track->value;
            }

            $validator = Validator::make($row, [
                'id_classe' => ['required', 'regex:/^[1-5][A-Z]$/'],
                'indirizzo' => ['required', Rule::in(array_keys($tracks))],
            ]);
            if ($validator->fails()) {
                return [[], $validator->errors()->all()];
            }

            return [[
                'description' => $row['id_classe'],
                'year' => (int) $row['id_classe'][0],
                'section' => $row['id_classe'][1],
                'track' => $tracks[$row['indirizzo']],
            ], []];
        }

        $idColumn = self::DEFINITIONS[$type]['headers'][0];
        $rules = [
            $idColumn => ['required', 'string', 'max:10'],
            'descrizione' => ['required', 'string', 'max:255'],
        ];

        if ($type === 'classrooms') {
            if (mb_strtolower($row['piano']) === 'officina informatica') {
                $row['piano'] = ClassroomFloor::OFFICINA->value;
            }
            foreach (ClassroomFloor::cases() as $floor) {
                if (mb_strtolower($row['piano']) === mb_strtolower($floor->label())) {
                    $row['piano'] = $floor->value;
                    break;
                }
            }
            $row['edificio'] = $row['edificio'] === 'base' ? ClassroomBuilding::SEDE_CENTRALE->value : $row['edificio'];
            $row['tipo_aula'] = match ($row['tipo_aula']) {
                'N' => ClassroomType::AULA->value,
                'A' => ClassroomType::ALTRO->value,
                'l1', 'L1' => ClassroomType::LAB_INFORMATICA->value,
                'l2', 'L2' => ClassroomType::LAB_SCIENZE->value,
                'M' => ClassroomType::AULA_MAGNA->value,
                'p1', 'P1' => ClassroomType::PALESTRA_NUOVA->value,
                'p2', 'P2', 'palestra' => ClassroomType::PALESTRA_VECCHIA->value,
                'p3', 'P3' => ClassroomType::PALESTRINA->value,
                default => $row['tipo_aula'],
            };
            $rules += [
                'capienza' => ['required', 'integer', 'min:1', 'max:2147483647'],
                'piano' => ['required', Rule::enum(ClassroomFloor::class)],
                'edificio' => ['required', Rule::enum(ClassroomBuilding::class)],
                'tipo_aula' => ['required', Rule::enum(ClassroomType::class)],
            ];
        }
        if ($type === 'subjects') {
            $rules['id_dipartimento'] = ['required', 'string', 'max:10'];
        }
        $validator = Validator::make($row, $rules);
        if ($validator->fails()) {
            return [[], $validator->errors()->all()];
        }

        $data = ['description' => $row['descrizione']];
        if ($type === 'classrooms') {
            $data += [
                'capacity' => (int) $row['capienza'],
                'floor' => $row['piano'],
                'building' => $row['edificio'],
                'type' => $row['tipo_aula'],
            ];
        } elseif ($type === 'subjects') {
            if (! isset($departmentIds[$row['id_dipartimento']])) {
                return [[], ['Il dipartimento indicato non esiste.']];
            }
            $data['department_id'] = $departmentIds[$row['id_dipartimento']];
        }

        return [$data, []];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<int|string, int>  $departmentIds
     * @param  array<int|string, int>  $schoolClassIds
     * @return array{array<string, mixed>, array<int, string>}
     */
    private function validateTeacherRow(array $row, array $departmentIds, array $schoolClassIds): array
    {
        $row['ruolo'] = mb_strtolower($row['ruolo']);
        $row['indeterminato'] = mb_strtolower($row['indeterminato']);
        $row['no_prima ora'] = mb_strtolower($row['no_prima ora']);

        $validator = Validator::make($row, [
            'id_docente' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'nome' => ['required', 'string', 'max:255'],
            'cognome' => ['required', 'string', 'max:255'],
            'id_dipartimento' => ['required', 'string', 'max:10'],
            'ruolo' => ['nullable', Rule::enum(TeacherJob::class)],
            'indeterminato' => ['nullable', Rule::in(['true', 'false', '1', '0'])],
            'id_classe_coord' => ['nullable', 'string', 'max:255'],
            'id_resp_dip' => ['nullable', 'string', 'max:10'],
            'no_prima ora' => ['nullable', Rule::in(['true', 'false', '1', '0'])],
            'ore_servizio' => ['nullable', 'integer', 'min:-2147483648', 'max:2147483647'],
        ]);
        if ($validator->fails()) {
            return [[], $validator->errors()->all()];
        }

        if (! isset($departmentIds[$row['id_dipartimento']])) {
            return [[], ['Il dipartimento indicato non esiste.']];
        }
        if ($row['id_classe_coord'] !== '' && ! isset($schoolClassIds[$row['id_classe_coord']])) {
            return [[], ['La classe coordinata indicata non esiste.']];
        }
        if ($row['id_resp_dip'] !== '' && ! isset($departmentIds[$row['id_resp_dip']])) {
            return [[], ['Il dipartimento di responsabilità indicato non esiste.']];
        }

        return [[
            'description' => $row['nome'].' '.$row['cognome'],
            'user' => ['name' => $row['nome'], 'surname' => $row['cognome'], 'email' => $row['email']],
            'profile' => [
                'department_id' => $departmentIds[$row['id_dipartimento']],
                'job' => $row['ruolo'] !== '' ? $row['ruolo'] : null,
                'contract' => $row['indeterminato'] === '' ? null : (in_array($row['indeterminato'], ['true', '1'], true) ? TeacherContract::PERMANENT->value : TeacherContract::FIXED_TERM->value),
                'coordinator_class_id' => $row['id_classe_coord'] !== '' ? $schoolClassIds[$row['id_classe_coord']] : null,
                'responsible_department_id' => $row['id_resp_dip'] !== '' ? $departmentIds[$row['id_resp_dip']] : null,
                'no_first_hour' => $row['no_prima ora'] === '' ? null : in_array($row['no_prima ora'], ['true', '1'], true),
                'hours' => $row['ore_servizio'] !== '' ? (int) $row['ore_servizio'] : null,
            ],
        ], []];
    }
}
