<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Rbac\RbacLockException;
use App\Services\Rbac\RbacLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    use ApiResponses;

    public function __construct(private readonly RbacLockService $locks) {}

    public function updateRoles(Request $request, AdminUser $staff): JsonResponse
    {
        $data = $request->validate([
            'role_ids' => ['present', 'array'],
            'role_ids.*' => ['integer'],
        ]);

        /** @var AdminUser $actor */
        $actor = $request->user();

        try {
            $this->locks->assignRoles($actor, $staff, $data['role_ids']);
        } catch (RbacLockException $exception) {
            return $this->error($exception->errorCode, $exception->getMessage(), $exception->httpStatus);
        }

        return $this->ok(['updated' => true]);
    }

    public function disable(Request $request, AdminUser $staff): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var AdminUser $actor */
        $actor = $request->user();

        try {
            $this->locks->disable($actor, $staff, $data['reason'] ?? null);
        } catch (RbacLockException $exception) {
            return $this->error($exception->errorCode, $exception->getMessage(), $exception->httpStatus);
        }

        return $this->ok(['disabled' => true]);
    }
}
