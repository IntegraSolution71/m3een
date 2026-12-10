<?php

namespace App\Modules\Identity\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RolePermission;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('staff.manage');

        return response()->json(['data' => Role::query()->with('permissions')->orderBy('created_at')->get()->map(fn (Role $role) => [
            'id' => $role->id,
            'key' => $role->key,
            'name' => $role->name,
            'is_system' => $role->is_system,
            'permissions' => $role->permissions->mapWithKeys(fn (RolePermission $p) => [$p->permission_key => $p->scope]),
        ])]);
    }
}
