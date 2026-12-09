<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;
use App\Services\Disputes\DisputeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim($request->string('q')->toString());

        $disputes = Dispute::query()
            ->with(['order', 'complainant', 'assignee'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('reference_number', 'like', "%{$q}%")
                        ->orWhere('description', 'like', "%{$q}%")
                        ->orWhereHas('order', fn ($oq) => $oq->where('public_id', 'like', "%{$q}%"))
                        ->orWhereHas('complainant', fn ($cq) => $cq->where('phone', 'like', "%{$q}%"));
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->string('priority')->toString()))
            ->when($request->filled('issue_type'), fn ($q) => $q->where('issue_type', $request->string('issue_type')->toString()))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $admins = AdminUser::query()->where('status', 'active')->orderBy('display_name')->get();
        $recentOrders = Order::query()->latest('id')->limit(50)->get();
        $users = User::query()->latest('id')->limit(100)->get();

        return view('admin.disputes.index', compact('disputes', 'admins', 'recentOrders', 'users'));
    }

    public function store(Request $request, DisputeService $service): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['nullable', 'exists:orders,id'],
            'complainant_type' => ['required', 'in:customer,captain'],
            'complainant_user_id' => ['required', 'exists:users,id'],
            'issue_type' => ['required', 'string', 'max:48'],
            'priority' => ['required', 'in:low,medium,high,urgent'],
            'disputed_amount_sar' => ['nullable', 'numeric', 'min:0'],
            'assignee_admin_id' => ['nullable', 'exists:admin_users,id'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $service->open($data, (int) auth('admin')->id());

        return back()->with('status', 'تم فتح النزاع/الشكوى بنجاح وتعيين رقم مرجعي.');
    }

    public function show(Dispute $dispute): View
    {
        $dispute->load([
            'order.customerProfile',
            'order.customer',
            'order.serviceArea',
            'order.assignment.captain.captain',
            'complainant',
            'assignee',
            'closedBy',
            'ticket.messages',
        ]);
        $admins = AdminUser::query()->where('status', 'active')->orderBy('display_name')->get();

        return view('admin.disputes.show', compact('dispute', 'admins'));
    }

    public function escalate(Request $request, Dispute $dispute, DisputeService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $service->escalate($dispute, $data['reason'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تصعيد النزاع إلى أولوية عاجلة.');
    }

    public function close(Request $request, Dispute $dispute, DisputeService $service): RedirectResponse
    {
        $data = $request->validate([
            'final_decision' => ['required', 'string', 'max:1000'],
            'decision_reason' => ['required', 'string', 'max:1000'],
            'status' => ['required', 'in:resolved,closed'],
        ]);

        try {
            $service->resolveAndClose($dispute, $data['final_decision'], $data['decision_reason'], (int) auth('admin')->id(), $data['status']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم إغلاق النزاع وتوثيق القرار النهائي.');
    }
}
