<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Rbac\PermissionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    use ApiResponses;

    public function __construct(private readonly PermissionResolver $resolver) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $admin->load('roles', 'scopes');

        $scopes = $admin->scopes->map(fn ($scope) => [
            'scope_type' => $scope->scope_type,
            'city_id' => $scope->city_id,
        ])->values();

        if ($scopes->isEmpty()) {
            $scopes = collect([['scope_type' => 'global', 'city_id' => null]]);
        }

        return $this->ok([
            'admin' => [
                'id' => $admin->id,
                'email' => $admin->email,
                'display_name' => $admin->display_name,
                'status' => $admin->status,
            ],
            'roles' => $admin->roles->map(fn ($role) => [
                'id' => $role->id,
                'code' => $role->code,
                'name_ar' => $role->name_ar,
                'status' => $role->status,
            ])->values(),
            'permissions' => $this->resolver->codesFor($admin),
            'scopes' => $scopes,
        ]);
    }
}
