<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\ClassroomBuilding;
use App\Enums\ClassroomFloor;
use App\Enums\ClassroomType;
use App\Enums\TeacherContract;
use App\Enums\TeacherJob;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Guard;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * @phpstan-type ImportResult array{total: int, valid: int, inserted: int, updated: int, errors: array<int, string>, preview: list<array{record: int, id: string, description: string}>}
 */
class CsvImportService
{
    private const ACTIVITY_HEADERS = ['id_corso', 'tipo_corso', 'id_cat_corso', 'titolo', 'descrizione', 'destinatari', 'esterno', 'id_materia', 'anno', 'indirizzo', 'prog_rip', 'id_docente', 'id_docente2', 'max_iscritti', 'tipo_aula', 'durata_totale', 'note_pub'];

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
        'students' => [
            'model' => StudentProfile::class,
            'headers' => ['id alunno', 'email', 'cognome', 'nome', 'codice fiscale', 'data nascita', 'id_classe', 'anno corso', 'sezione'],
        ],
        'department-coordinators' => [
            'model' => Department::class,
            'headers' => ['id_dipartimento', 'id_doc_coord'],
        ],
        'assignments' => [
            'model' => TeachingAssignment::class,
            'headers' => ['id_docente', 'id_classe', 'id_materia'],
        ],
        'enrichment-activities' => [
            'model' => Activity::class,
            'headers' => self::ACTIVITY_HEADERS,
            'activity_type' => ActivityType::ENRICHMENT,
        ],
        'remedial-activities' => [
            'model' => Activity::class,
            'headers' => self::ACTIVITY_HEADERS,
            'activity_type' => ActivityType::REMEDIAL,
        ],
    ];

    /** @return non-empty-list<string> */
    public function headers(string $type): array
    {
        return $this->definition($type)['headers'];
    }

    /**
     * @return ImportResult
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
                $studentBatch = [];
                $releasedStudentEmails = [];
                $departmentIds = in_array($type, ['subjects', 'teachers', 'department-coordinators'], true) ? Department::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all() : [];
                $schoolClassIds = in_array($type, ['teachers', 'students', 'assignments'], true) ? SchoolClass::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all() : [];
                $teacherIds = in_array($type, ['department-coordinators', 'assignments'], true) ? TeacherProfile::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all() : [];
                $subjectIds = $type === 'assignments' ? Subject::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all() : [];
                $activityLookups = isset($definition['activity_type']) ? [
                    'categories' => Category::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all(),
                    'subjects' => Subject::query()->whereNotNull('internal_id')->pluck('id', 'internal_id')->all(),
                    'teachers' => TeacherProfile::query()->whereNotNull('internal_id')->pluck('user_id', 'internal_id')->all(),
                ] : [];
                $assignmentBatch = [];
                $studentLookups = $type === 'students'
                    ? $this->loadStudentLookups($handle, count($definition['headers']))
                    : null;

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
                    $id = $type === 'assignments' ? implode(' / ', $row) : $row[$definition['headers'][0]];
                    if ($id !== '' && isset($seen[$id])) {
                        $result['errors'][$record] = 'Codice duplicato nel file: '.$id;

                        continue;
                    }
                    $seen[$id] = true;
                    if (in_array($type, ['teachers', 'students'], true)) {
                        $email = mb_strtolower($row['email']);
                        if ($email !== '' && isset($seenEmails[$email])) {
                            $result['errors'][$record] = 'Email duplicata nel file: '.$row['email'];

                            continue;
                        }
                        $seenEmails[$email] = true;
                    }
                    [$data, $messages] = isset($definition['activity_type'])
                        ? $this->validateActivityRow($row, $activityLookups, $definition['activity_type'])
                        : $this->validateRow($type, $row, $departmentIds, $schoolClassIds, $teacherIds, $subjectIds);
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

                    if ($type === 'students' && $import && isset($releasedStudentEmails[mb_strtolower($row['email'])])) {
                        $this->saveStudentBatch($studentBatch);
                        $studentBatch = [];
                        $releasedStudentEmails = [];
                    }

                    $schoolClass = null;
                    $profile = null;
                    $profileUser = null;
                    if ($type === 'school-classes') {
                        [$schoolClass, $conflict] = $this->findSchoolClass($id, $data['year'], $data['section']);
                        if ($conflict) {
                            $result['errors'][$record] = 'La classe è in conflitto con dati già presenti.';

                            continue;
                        }
                    } elseif (in_array($type, ['teachers', 'students'], true)) {
                        [$profile, $profileUser, $conflict] = $this->findProfile($type, $id, $data['user']['email'], $studentLookups);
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
                        if ($type === 'students') {
                            if ($studentLookups === null || ($profile !== null && ! $profile instanceof StudentProfile)) {
                                throw new LogicException('Dati del profilo studente non validi.');
                            }
                            $studentBatch[] = ['id' => $id, 'data' => $data, 'user' => $profileUser, 'profile' => $profile];
                            $result[$profile === null ? 'inserted' : 'updated']++;

                            if ($profileUser !== null && mb_strtolower($profileUser->email) !== mb_strtolower($data['user']['email'])) {
                                $emailKey = $studentLookups['email_keys'][$profileUser->id] ?? null;
                                if ($emailKey !== null) {
                                    $studentLookups['users'][$emailKey] = array_values(array_filter(
                                        $studentLookups['users'][$emailKey],
                                        fn (User $user) => $user->id !== $profileUser->id,
                                    ));
                                    $releasedStudentEmails[$emailKey] = true;
                                }
                            }

                            if (count($studentBatch) === 100) {
                                $this->saveStudentBatch($studentBatch);
                                $studentBatch = [];
                                $releasedStudentEmails = [];
                            }
                        } elseif ($type === 'teachers') {
                            if ($profile !== null && ! $profile instanceof TeacherProfile) {
                                throw new LogicException('Dati del profilo docente non validi.');
                            }
                            $isNew = $profile === null;
                            $profileUser ??= new User;
                            if ($profileUser->exists && mb_strtolower($profileUser->email) !== mb_strtolower($data['user']['email'])) {
                                $profileUser->forceFill(['email_verified_at' => null]);
                            }
                            $profileUser->fill($data['user'])->save();
                            if (! $profileUser->hasRole('teacher')) {
                                $profileUser->assignRole('teacher');
                            }
                            $profileData = $data['profile'];
                            if ($profileData['no_first_hour'] === null) {
                                unset($profileData['no_first_hour']);
                            }
                            $profile ??= new TeacherProfile;
                            $profile->fill(['internal_id' => $id] + $profileData);
                            $profileUser->teacherProfile()->save($profile);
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
                        } elseif ($type === 'assignments') {
                            $assignmentBatch[] = $data['assignment'];
                            if (count($assignmentBatch) === 200) {
                                $this->saveAssignmentBatch($assignmentBatch, $result);
                                $assignmentBatch = [];
                            }
                        } elseif (isset($definition['activity_type'])) {
                            $activity = Activity::query()->updateOrCreate(['internal_id' => $id], $data['activity']);
                            if ($activity->activity_type === ActivityType::ENRICHMENT) {
                                $activity->remedialActivity()->delete();
                                $activity->enrichmentActivity()->updateOrCreate([], $data['details']);
                            } else {
                                $activity->enrichmentActivity()->delete();
                                $activity->remedialActivity()->updateOrCreate([], $data['details']);
                            }
                            $result[$activity->wasRecentlyCreated ? 'inserted' : 'updated']++;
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
                if ($studentBatch !== []) {
                    $this->saveStudentBatch($studentBatch);
                }
                if ($assignmentBatch !== []) {
                    $this->saveAssignmentBatch($assignmentBatch, $result);
                }

                return $result;
            };

            return $import ? DB::transaction($run) : $run();
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  array<int, array{teacher_profile_id: int, school_class_id: int, subject_id: int}>  $batch
     * @param  ImportResult  $result
     */
    private function saveAssignmentBatch(array $batch, array &$result): void
    {
        $existing = TeachingAssignment::query()
            ->whereIn('teacher_profile_id', array_unique(array_column($batch, 'teacher_profile_id')))
            ->get(['teacher_profile_id', 'school_class_id', 'subject_id'])
            ->map(fn (TeachingAssignment $assignment) => $assignment->teacher_profile_id.'-'.$assignment->school_class_id.'-'.$assignment->subject_id)
            ->flip();

        $updated = count(array_filter($batch, fn (array $row) => $existing->has($row['teacher_profile_id'].'-'.$row['school_class_id'].'-'.$row['subject_id'])));
        $result['updated'] += $updated;
        $result['inserted'] += count($batch) - $updated;

        $now = now();
        TeachingAssignment::query()->upsert(
            array_map(fn (array $row) => $row + ['created_at' => $now, 'updated_at' => $now], $batch),
            ['teacher_profile_id', 'school_class_id', 'subject_id'],
            ['updated_at'],
        );
    }

    /**
     * @param  class-string<Model>  $model
     * @param  non-empty-list<array<string, mixed>>  $batch
     * @param  ImportResult  $result
     */
    private function saveBatch(string $model, array $batch, array &$result): void
    {
        $existing = $model::query()->whereIn('internal_id', array_column($batch, 'internal_id'))->count();
        $result['updated'] += $existing;
        $result['inserted'] += count($batch) - $existing;
        $model::query()->upsert($batch, ['internal_id'], array_keys($batch[0]));
    }

    /**
     * @param  array<int, array{id: string, data: array<string, mixed>, user: ?User, profile: ?StudentProfile}>  $batch
     */
    private function saveStudentBatch(array $batch): void
    {
        $role = Role::findByName('student', Guard::getDefaultName(User::class));
        $timestamp = now();
        $newUsers = [];
        $updatedUsers = [];
        $existingUserIds = [];

        foreach ($batch as $item) {
            $user = $item['user'];
            $attributes = $item['data']['user'];
            if ($user === null) {
                $newUsers[] = $attributes + ['created_at' => $timestamp, 'updated_at' => $timestamp];

                continue;
            }

            $existingUserIds[] = $user->id;
            if (mb_strtolower($user->email) !== mb_strtolower($attributes['email'])) {
                $user->forceFill(['email_verified_at' => null]);
            }
            $user->fill($attributes);
            if ($user->isDirty()) {
                $updatedUsers[] = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'surname' => $user->surname,
                    'email' => $user->email,
                    'email_verified_at' => $user->getRawOriginal('email_verified_at') === null || $user->isDirty('email_verified_at')
                        ? null
                        : $user->getRawOriginal('email_verified_at'),
                ];
            }
        }

        $this->updateStudentImportBatch(new User, $updatedUsers);
        if ($newUsers !== []) {
            User::query()->insert($newUsers);
        }

        $newUserIds = $newUsers === []
            ? []
            : User::query()->whereIn('email', array_column($newUsers, 'email'))->pluck('id', 'email')->all();
        $newProfiles = [];
        $updatedProfiles = [];
        $userIds = [];
        foreach ($batch as $item) {
            $userId = $item['user'] === null
                ? ($newUserIds[$item['data']['user']['email']] ?? throw new LogicException('Account studente non trovato dopo la creazione.'))
                : $item['user']->id;
            $userIds[] = $userId;
            $profile = $item['profile'];
            if ($profile !== null) {
                $profile->fill(['internal_id' => $item['id']] + $item['data']['profile']);
                if ($profile->isDirty()) {
                    $updatedProfiles[] = [
                        'id' => $profile->id,
                        'internal_id' => $item['id'],
                        'school_class_id' => $item['data']['profile']['school_class_id'],
                    ];
                }

                continue;
            }
            $newProfiles[] = [
                'user_id' => $userId,
                'internal_id' => $item['id'],
                'school_class_id' => $item['data']['profile']['school_class_id'],
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        $registrar = app(PermissionRegistrar::class);
        $roleUsers = $role->users();
        $teamPivot = [];
        if ($registrar->teams) {
            $teamPivot[$registrar->teamsKey] = getPermissionsTeamId();
            $roleUsers->wherePivot($registrar->teamsKey, getPermissionsTeamId());
        }
        $existingRoleIds = $existingUserIds === []
            ? []
            : $roleUsers->whereIn('users.id', $existingUserIds)->pluck('users.id')->all();
        $userIdsWithoutRole = array_values(array_diff($userIds, $existingRoleIds));
        if ($userIdsWithoutRole !== []) {
            $role->users()->attach($userIdsWithoutRole, $teamPivot);
            foreach ($batch as $item) {
                if ($item['user'] !== null && in_array($item['user']->id, $userIdsWithoutRole, true)) {
                    $item['user']->unsetRelation('roles');
                    $item['user']->forgetWildcardPermissionIndex();
                }
            }
            if (config('permission.events_enabled')) {
                foreach (User::query()->whereIn('id', $userIdsWithoutRole)->get() as $user) {
                    event(new RoleAttachedEvent($user, [$role->getKey()]));
                }
            }
        }

        $this->updateStudentImportBatch(new StudentProfile, $updatedProfiles);
        if ($newProfiles !== []) {
            StudentProfile::query()->insert($newProfiles);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function updateStudentImportBatch(Model $model, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $connection = $model->getConnection();
        $grammar = $connection->getQueryGrammar();
        $key = $grammar->wrap($model->getKeyName());
        $sets = [];
        $bindings = [];
        foreach (array_diff(array_keys($rows[0]), [$model->getKeyName()]) as $column) {
            $wrappedColumn = $grammar->wrap($column);
            $cases = [];
            foreach ($rows as $row) {
                $cases[] = 'WHEN ? THEN ?';
                $bindings[] = $row[$model->getKeyName()];
                $bindings[] = $row[$column];
            }
            $sets[] = $wrappedColumn.' = CASE '.$key.' '.implode(' ', $cases).' ELSE '.$wrappedColumn.' END';
        }
        $sets[] = $grammar->wrap('updated_at').' = ?';
        $bindings[] = now();
        $keys = array_column($rows, $model->getKeyName());
        $bindings = array_merge($bindings, $keys);

        $connection->update(
            'UPDATE '.$grammar->wrapTable($model->getTable()).' SET '.implode(', ', $sets)
            .' WHERE '.$key.' IN ('.implode(', ', array_fill(0, count($keys), '?')).')',
            $bindings,
        );
    }

    /** @return array{model: class-string<Model>, headers: non-empty-list<string>, activity_type?: ActivityType} */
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
     * @param  resource  $handle
     * @return array{profiles: array<string, StudentProfile>, users: array<string, array<int, User>>, email_keys: array<int, string>}
     */
    private function loadStudentLookups($handle, int $columnCount): array
    {
        $position = ftell($handle);
        if ($position === false) {
            throw ValidationException::withMessages(['file' => 'Impossibile leggere il file CSV.']);
        }

        $ids = [];
        $emails = [];
        $records = 0;
        while (($values = fgetcsv($handle, null, ';', '"', '')) !== false) {
            if ($values === [null]) {
                continue;
            }
            if (++$records > 5000) {
                break;
            }
            if (count($values) !== $columnCount || ! mb_check_encoding(implode('', $values), 'UTF-8')) {
                continue;
            }

            $id = trim((string) $values[0]);
            $email = mb_strtolower(trim((string) $values[1]));
            if ($id !== '' && mb_strlen($id) <= 255) {
                $ids[$id] = $id;
            }
            if ($email !== '' && mb_strlen($email) <= 255) {
                $emails[$email] = $email;
            }
        }

        if (fseek($handle, $position) !== 0) {
            throw ValidationException::withMessages(['file' => 'Impossibile leggere il file CSV.']);
        }

        $profiles = [];
        foreach (array_chunk(array_values($ids), 400) as $chunk) {
            $matches = StudentProfile::query()
                ->with(['user.teacherProfile', 'user.studentProfile'])
                ->whereIn('internal_id', $chunk)
                ->get();
            foreach ($matches as $profile) {
                $profiles[$profile->internal_id] = $profile;
            }
        }

        $users = [];
        $emailKeys = [];
        foreach (array_chunk(array_values($emails), 400) as $chunk) {
            $matches = User::query()
                ->select('users.*')
                ->selectRaw('LOWER(email) as normalized_import_email')
                ->with(['teacherProfile', 'studentProfile'])
                ->whereIn(DB::raw('LOWER(email)'), $chunk)
                ->get();
            foreach ($matches as $user) {
                $emailKey = $user->getAttribute('normalized_import_email');
                $users[$emailKey][] = $user;
                $emailKeys[$user->id] = $emailKey;
            }
        }

        return ['profiles' => $profiles, 'users' => $users, 'email_keys' => $emailKeys];
    }

    /**
     * @param  array{profiles: array<string, StudentProfile>, users: array<string, array<int, User>>, email_keys: array<int, string>}|null  $studentLookups
     * @return array{TeacherProfile|StudentProfile|null, ?User, ?string}
     */
    private function findProfile(string $type, string $id, string $email, ?array $studentLookups = null): array
    {
        if ($studentLookups !== null) {
            $profile = $studentLookups['profiles'][$id] ?? null;
            $users = collect($studentLookups['users'][mb_strtolower($email)] ?? []);
        } else {
            $profile = $type === 'teachers'
                ? TeacherProfile::query()->with('user')->where('internal_id', $id)->first()
                : StudentProfile::query()->with('user')->where('internal_id', $id)->first();
            $users = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->get();
        }

        if ($users->count() > 1 || ($profile && $users->isNotEmpty() && (int) $profile->user_id !== (int) $users->first()->id)) {
            return [null, null, 'L’email è associata a un altro utente.'];
        }

        $user = $profile ? $profile->user : $users->first();
        if ($user) {
            $user->loadMissing(['teacherProfile', 'studentProfile']);
            if ($type === 'teachers' && $user->studentProfile) {
                return [null, null, 'L’utente ha già un profilo studente.'];
            }
            if ($type === 'students' && $user->teacherProfile) {
                return [null, null, 'L’utente ha già un profilo docente.'];
            }

            $profile ??= $type === 'teachers' ? $user->teacherProfile : $user->studentProfile;
            if ($profile && $profile->internal_id !== null && $profile->internal_id !== $id) {
                $profileType = $type === 'teachers' ? 'docente' : 'alunno';

                return [null, null, 'L’utente è già associato a un altro codice '.$profileType.'.'];
            }
        }

        return [$profile, $user, null];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<int|string, int>  $departmentIds
     * @param  array<int|string, int>  $schoolClassIds
     * @param  array<int|string, int>  $teacherIds
     * @param  array<int|string, int>  $subjectIds
     * @return array{array<string, mixed>, array<int, string>}
     */
    private function validateRow(string $type, array $row, array $departmentIds, array $schoolClassIds, array $teacherIds, array $subjectIds = []): array
    {
        if ($type === 'assignments') {
            $validator = Validator::make($row, [
                'id_docente' => ['required', 'string', 'max:255'],
                'id_classe' => ['required', 'string', 'max:255'],
                'id_materia' => ['required', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                return [[], $validator->errors()->all()];
            }
            if (! isset($teacherIds[$row['id_docente']])) {
                return [[], ['Il docente indicato non esiste.']];
            }
            if (! isset($schoolClassIds[$row['id_classe']])) {
                return [[], ['La classe indicata non esiste.']];
            }
            if (! isset($subjectIds[$row['id_materia']])) {
                return [[], ['La materia indicata non esiste.']];
            }

            return [[
                'description' => 'Docente '.$row['id_docente'].', classe '.$row['id_classe'].', materia '.$row['id_materia'],
                'assignment' => [
                    'teacher_profile_id' => $teacherIds[$row['id_docente']],
                    'school_class_id' => $schoolClassIds[$row['id_classe']],
                    'subject_id' => $subjectIds[$row['id_materia']],
                ],
            ], []];
        }

        if ($type === 'teachers') {
            return $this->validateTeacherRow($row, $departmentIds, $schoolClassIds);
        }

        if ($type === 'students') {
            $validator = Validator::make($row, [
                'id alunno' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'nome' => ['required', 'string', 'max:255'],
                'cognome' => ['required', 'string', 'max:255'],
                'id_classe' => ['required', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                return [[], $validator->errors()->all()];
            }
            if (! isset($schoolClassIds[$row['id_classe']])) {
                return [[], ['La classe indicata non esiste.']];
            }

            return [[
                'description' => $row['nome'].' '.$row['cognome'],
                'user' => ['name' => $row['nome'], 'surname' => $row['cognome'], 'email' => $row['email']],
                'profile' => ['school_class_id' => $schoolClassIds[$row['id_classe']]],
            ], []];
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
            $tracks = $this->trackCodes();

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
            $row['tipo_aula'] = $this->classroomType($row['tipo_aula']);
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
     * @param  array<string, array<int|string, int>>  $lookups
     * @return array{array<string, mixed>, array<int, string>}
     */
    private function validateActivityRow(array $row, array $lookups, ActivityType $expectedType): array
    {
        $row['tipo_corso'] = strtoupper($row['tipo_corso']);
        $row['destinatari'] = mb_strtolower($row['destinatari']);
        $row['indirizzo'] = mb_strtolower($row['indirizzo']);
        $row['indirizzo'] = match ($row['indirizzo']) {
            'itc' => Track::ECONOMICO->value,
            'itt' => Track::TECNOLOGICO->value,
            default => $this->trackCodes()[strtoupper($row['indirizzo'])] ?? $row['indirizzo'],
        };
        $row['esterno'] = mb_strtolower($row['esterno']);
        $row['tipo_aula'] = $this->classroomType($row['tipo_aula']);

        $validator = Validator::make($row, [
            'id_corso' => ['required', 'string', 'max:255'],
            'tipo_corso' => ['required', Rule::in(['P', 'R'])],
            'titolo' => ['required', 'string', 'max:255'],
            'descrizione' => ['nullable', 'string'],
            'destinatari' => ['nullable', Rule::enum(TrackGroup::class)],
            'esterno' => ['nullable', Rule::in(['si', 'no', 'true', 'false', '1', '0'])],
            'anno' => ['nullable', 'integer', 'min:0', 'max:255'],
            'indirizzo' => ['nullable', Rule::enum(Track::class)],
            'prog_rip' => ['nullable', 'integer', 'min:0', 'max:255'],
            'max_iscritti' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'tipo_aula' => ['nullable', Rule::enum(ClassroomType::class)],
            'durata_totale' => ['nullable', 'integer', 'min:0', 'max:255'],
            'note_pub' => ['nullable', 'string'],
        ]);
        if ($validator->fails()) {
            return [[], $validator->errors()->all()];
        }

        $type = $row['tipo_corso'] === 'P' ? ActivityType::ENRICHMENT : ActivityType::REMEDIAL;
        if ($type !== $expectedType) {
            return [[], ['Il tipo di corso non corrisponde all’importazione selezionata.']];
        }

        $references = [
            'id_docente' => ['teachers', 'Il docente indicato non esiste.'],
            'id_docente2' => ['teachers', 'Il secondo docente indicato non esiste.'],
        ];
        if ($row['tipo_corso'] === 'P') {
            $references['id_cat_corso'] = ['categories', 'La categoria indicata non esiste.'];
        } else {
            $references['id_materia'] = ['subjects', 'La materia indicata non esiste.'];
        }
        foreach ($references as $column => [$lookup, $message]) {
            if ($row[$column] !== '' && ! isset($lookups[$lookup][$row[$column]])) {
                return [[], [$message]];
            }
        }

        return [[
            'description' => $row['titolo'],
            'activity' => [
                'title' => $row['titolo'],
                'description' => $row['descrizione'] !== '' ? $row['descrizione'] : null,
                'user_id' => $row['id_docente'] !== '' ? $lookups['teachers'][$row['id_docente']] : null,
                'secondary_user_id' => $row['id_docente2'] !== '' ? $lookups['teachers'][$row['id_docente2']] : null,
                'activity_type' => $type,
                'classroom_type' => $row['tipo_aula'] !== '' ? $row['tipo_aula'] : ClassroomType::AULA->value,
                'max_students' => $row['max_iscritti'] !== '' ? (int) $row['max_iscritti'] : 20,
                'duration' => $row['durata_totale'] !== '' ? (int) $row['durata_totale'] : 2,
                'repetitions' => $row['prog_rip'] !== '' ? (int) $row['prog_rip'] : null,
                'track' => $row['indirizzo'] !== '' ? $row['indirizzo'] : null,
                'track_group' => $row['destinatari'] !== '' ? $row['destinatari'] : null,
                'note' => $row['note_pub'] !== '' ? $row['note_pub'] : null,
            ],
            'details' => $type === ActivityType::ENRICHMENT ? [
                'category_id' => $row['id_cat_corso'] !== '' ? $lookups['categories'][$row['id_cat_corso']] : null,
                'external' => $row['esterno'] === '' ? null : in_array($row['esterno'], ['si', 'true', '1'], true),
            ] : [
                'subject_id' => $row['id_materia'] !== '' ? $lookups['subjects'][$row['id_materia']] : null,
                'year' => $row['anno'] !== '' ? (int) $row['anno'] : null,
            ],
        ], []];
    }

    /** @return array<string, string> */
    private function trackCodes(): array
    {
        $tracks = [];
        foreach (Track::cases() as $track) {
            $tracks[strtoupper(substr($track->value, 0, 3))] = $track->value;
        }

        return $tracks;
    }

    private function classroomType(string $value): string
    {
        return match ($value) {
            'N' => ClassroomType::AULA->value,
            'A' => ClassroomType::ALTRO->value,
            'E', 'e' => ClassroomType::ESTERNO->value,
            'B', 'b' => ClassroomType::BIBLIOTECA->value,
            'l1', 'L1' => ClassroomType::LAB_INFORMATICA->value,
            'l2', 'L2' => ClassroomType::LAB_SCIENZE->value,
            'M' => ClassroomType::AULA_MAGNA->value,
            'p1', 'P1' => ClassroomType::PALESTRA_NUOVA->value,
            'p2', 'P2', 'palestra' => ClassroomType::PALESTRA_VECCHIA->value,
            'p3', 'P3' => ClassroomType::PALESTRINA->value,
            default => $value,
        };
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
