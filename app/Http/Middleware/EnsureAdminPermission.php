<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use App\Services\Rbac\PermissionResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    public function __construct(
        private readonly PermissionResolver $resolver,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $admin = auth('admin')->user();

        if (! $admin || ! $this->resolver->has($admin, $permission)) {
            $this->audit->log(
                action: 'authz.deny',
                entityType: 'route',
                entityId: $request->path(),
                reason: $permission,
                actorAdminId: $admin?->id,
                result: 'deny',
            );

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => [
                        'code' => 'forbidden',
                        'message' => 'Missing permission',
                        'required_permission' => $permission,
                    ],
                ], 403);
            }

            abort(403, 'ليس لديك صلاحية للوصول.');
        }

        return $next($request);
    }
}
