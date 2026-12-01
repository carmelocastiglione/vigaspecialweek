<?php

namespace App\Services;

use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;

class TablePurgeService
{
    /**
     * @param  array<string, string>  $conditions
     * @return array{deleted: int, blocked: int, deleted_users?: int}
     */
    public function purge(Model $model, bool $deleteAssociatedUsers = false, ?int $protectedUserId = null, array $conditions = []): array
    {
        if ($deleteAssociatedUsers && ! $model instanceof TeacherProfile) {
            throw new InvalidArgumentException('Gli account associati possono essere eliminati solo insieme ai profili docenti.');
        }

        $connection = $model->getConnection();
        $references = $this->referencesTo($model);
        $userReferences = $deleteAssociatedUsers
            ? array_values(array_filter(
                $this->referencesTo(new User),
                fn (array $reference): bool => $reference[2] !== $connection->getTablePrefix().$model->getTable() || $reference[1] !== 'user_id'
            ))
            : [];

        return $connection->transaction(function () use ($model, $connection, $references, $userReferences, $deleteAssociatedUsers, $protectedUserId, $conditions): array {
            $deleted = 0;
            $blocked = 0;
            $deletedUsers = 0;
            $lastId = 0;

            do {
                $ids = $model->newQuery()
                    ->where($conditions)
                    ->where($model->getKeyName(), '>', $lastId)
                    ->orderBy($model->getKeyName())
                    ->limit(200)
                    ->lockForUpdate()
                    ->pluck($model->getKeyName())
                    ->all();

                if ($ids === []) {
                    break;
                }

                $lastId = end($ids);
                $referencedIds = $this->referencedIds($model, $references, $ids);
                $deletableIds = array_values(array_diff($ids, $referencedIds));
                $usersToDelete = collect();

                if ($deleteAssociatedUsers && $deletableIds !== []) {
                    $userIdsByProfile = $model->newQuery()->whereKey($deletableIds)->pluck('user_id', $model->getKeyName());
                    $users = User::whereKey($userIdsByProfile->values()->all())->with(['roles', 'permissions'])->lockForUpdate()->get()->keyBy('id');
                    $userIds = $users->modelKeys();
                    $referencedUserIds = $this->referencedIds(new User, $userReferences, $userIds);
                    $referencedUserIds = array_merge(
                        $referencedUserIds,
                        $connection->table('sessions')->whereIn('user_id', $userIds)->pluck('user_id')->all()
                    );
                    $resetEmails = $connection->table('password_reset_tokens')->whereIn('email', $users->pluck('email')->all())->pluck('email')->all();
                    $deletableIds = array_values(array_filter($deletableIds, function ($profileId) use ($userIdsByProfile, $users, $referencedUserIds, $resetEmails, $protectedUserId, &$usersToDelete): bool {
                        $user = $users->get($userIdsByProfile[$profileId]);
                        if (! $user) {
                            throw new RuntimeException('Impossibile trovare l’account associato al profilo docente.');
                        }

                        if ($user->id === $protectedUserId
                            || in_array($user->id, $referencedUserIds)
                            || in_array($user->email, $resetEmails, true)
                            || $user->permissions->isNotEmpty()
                            || $user->roles->pluck('name')->contains(fn ($roleName): bool => $roleName !== 'teacher')) {
                            return false;
                        }

                        $usersToDelete->push($user);

                        return true;
                    }));
                }

                $blocked += count($ids) - count($deletableIds);

                if ($deletableIds !== []) {
                    $deleted += $model->newQuery()->whereKey($deletableIds)->delete();
                    foreach ($usersToDelete as $user) {
                        if (! $user->delete()) {
                            throw new RuntimeException('Impossibile eliminare l’account associato al profilo docente.');
                        }
                        $deletedUsers++;
                    }
                }
            } while (count($ids) === 200);

            $result = ['deleted' => $deleted, 'blocked' => $blocked];
            if ($deleteAssociatedUsers) {
                $result['deleted_users'] = $deletedUsers;
            }

            return $result;
        });
    }

    /** @return list<array{string, string, string}> */
    private function referencesTo(Model $model): array
    {
        $connection = $model->getConnection();
        $schema = $connection->getSchemaBuilder();
        $targetTable = $connection->getTablePrefix().$model->getTable();
        $targetSchema = $connection->getDriverName() === 'sqlite' ? 'main' : $schema->getCurrentSchemaName();
        $references = [];

        foreach ($schema->getTables() as $table) {
            foreach ($schema->getForeignKeys($table['schema_qualified_name']) as $foreignKey) {
                if ($foreignKey['foreign_table'] !== $targetTable || $foreignKey['foreign_schema'] !== $targetSchema) {
                    continue;
                }

                if ($foreignKey['foreign_columns'] !== [$model->getKeyName()] || count($foreignKey['columns']) !== 1) {
                    throw new RuntimeException('Impossibile svuotare la tabella: è presente una chiave esterna non supportata.');
                }

                $references[] = [$table['schema_qualified_name'], $foreignKey['columns'][0], $table['name']];
            }
        }

        return $references;
    }

    /** @param list<array{string, string, string}> $references
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function referencedIds(Model $model, array $references, array $ids): array
    {
        $referencedIds = [];
        foreach ($references as [$table, $column]) {
            $referencedIds = array_merge(
                $referencedIds,
                $model->getConnection()->table($table)->whereIn($column, $ids)->distinct()->pluck($column)->all()
            );
        }

        return $referencedIds;
    }
}
