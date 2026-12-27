<?php

namespace App\Interfaces\Auth;

use Spatie\Permission\Models\Role;

interface RoleRepositoryInterface
{
    public function all($search, $perPage);

    public function update(array $data, int $id): int;

    public function find(int $id): ?Role;
}
