<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\Support\SupportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $query = SupportTicket::query()
            ->with(['opener.customerProfile', 'opener.captain'])
            ->latest('id');
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return view('admin.tickets.index', [
            'tickets' => $query->paginate(25)->withQueryString(),
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load([
            'messages' => fn ($q) => $q->orderBy('id'),
            'opener.customerProfile',
            'opener.captain',
            'order',
        ]);

        return view('admin.tickets.show', compact('ticket'));
    }

    public function reply(Request $request, SupportTicket $ticket, SupportService $support): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $support->reply($ticket, (int) auth('admin')->id(), $data['body']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم إرسال الرد.');
    }

    public function close(SupportTicket $ticket, SupportService $support): RedirectResponse
    {
        $support->close($ticket, (int) auth('admin')->id());

        return back()->with('status', 'تم إغلاق التذكرة.');
    }
}
