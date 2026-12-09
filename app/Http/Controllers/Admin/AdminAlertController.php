<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Notifications\AdminAlertService;
use App\Services\Rbac\PermissionResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAlertController extends Controller
{
    public function __construct(
        private readonly AdminAlertService $alerts,
        private readonly PermissionResolver $resolver,
    ) {}

    public function index(Request $request): View
    {
        $admin = auth('admin')->user();
        $perms = $admin ? $this->resolver->codesFor($admin) : [];
        $category = $request->string('category')->toString() ?: null;

        $data = $this->alerts->list($perms, null, 200);

        return view('admin.alerts.index', [
            'alerts' => $data['items'],
            'total' => $data['total'],
            'counts' => $data['counts'],
            'activeCategory' => $category,
        ]);
    }

    public function show(string $type, int $id): View
    {
        $admin = auth('admin')->user();
        $perms = $admin ? $this->resolver->codesFor($admin) : [];

        $alert = $this->alerts->find($type, $id, $perms);
        abort_if($alert === null, 404);

        return view('admin.alerts.show', [
            'alert' => $alert,
        ]);
    }
}
