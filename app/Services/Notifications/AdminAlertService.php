<?php

namespace App\Services\Notifications;

use App\Models\Captain;
use App\Models\Dispute;
use App\Models\DriverReward;
use App\Models\Order;
use App\Models\Refund;
use App\Models\SupportTicket;
use App\Models\Withdrawal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AdminAlertService
{
    /**
     * @param  list<string>  $permissions
     * @return array{items: list<array<string, mixed>>, total: int, counts: array<string, int>}
     */
    public function list(array $permissions, ?string $category = null, int $limit = 50): array
    {
        $can = fn (string $code) => in_array('system.super', $permissions, true) || in_array($code, $permissions, true);

        $items = [];
        $counts = [
            'dispute' => 0,
            'kyc' => 0,
            'withdrawal' => 0,
            'ticket' => 0,
            'refund' => 0,
            'reward' => 0,
            'purchase' => 0,
        ];

        if ($can('disputes.read')) {
            $query = Dispute::query()
                ->with(['order', 'complainant'])
                ->whereIn('status', ['open', 'in_progress', 'escalated'])
                ->latest('created_at');
            $counts['dispute'] = (clone $query)->count();
            if ($category === null || $category === 'dispute') {
                foreach ($query->limit($limit)->get() as $d) {
                    $items[] = [
                        'type' => 'dispute',
                        'id' => $d->id,
                        'category_label' => 'نزاع / شكوى',
                        'severity' => $d->status === 'escalated' || $d->priority === 'urgent' ? 'critical' : 'high',
                        'title' => 'نزاع ' . $d->reference_number,
                        'summary' => Str::limit((string) ($d->description ?: $d->issue_type), 95)
                            . ($d->disputed_amount_sar > 0 ? ' — ' . number_format((float) $d->disputed_amount_sar, 2) . ' ر.س' : ''),
                        'created_at' => $d->created_at ?? Carbon::now(),
                        'alert_url' => route('admin.alerts.show', ['type' => 'dispute', 'id' => $d->id]),
                        'target_url' => route('admin.disputes.show', $d),
                        'target_label' => 'فتح صفحة النزاع',
                    ];
                }
            }
        }

        if ($can('captains.read')) {
            $query = Captain::query()
                ->with('user')
                ->where('driver_type', Captain::TYPE_INDEPENDENT)
                ->whereIn('kyc_status', ['submitted', 'in_review'])
                ->latest('created_at');
            $counts['kyc'] = (clone $query)->count();
            if ($category === null || $category === 'kyc') {
                foreach ($query->limit($limit)->get() as $c) {
                    $captainKey = $c->getKey();
                    $items[] = [
                        'type' => 'kyc',
                        'id' => $captainKey,
                        'category_label' => 'توثيق سائق',
                        'severity' => 'medium',
                        'title' => 'طلب توثيق سائق: ' . ($c->full_name ?: ('#' . $captainKey)),
                        'summary' => ($c->isCompanyDriver() ? 'سائق شركة' : 'سائق مستقل')
                            . ' · الحالة: ' . ($c->kyc_status === 'submitted' ? 'مُقدّم للمراجعة' : 'قيد المراجعة'),
                        'created_at' => $c->created_at ?? Carbon::now(),
                        'alert_url' => route('admin.alerts.show', ['type' => 'kyc', 'id' => $captainKey]),
                        'target_url' => route('admin.captains.show', $c),
                        'target_label' => 'مراجعة ملف السائق',
                    ];
                }
            }
        }

        if ($can('withdrawals.read')) {
            $query = Withdrawal::query()
                ->with(['captain.captain', 'bankAccount'])
                ->where('status', 'requested')
                ->latest('created_at');
            $counts['withdrawal'] = (clone $query)->count();
            if ($category === null || $category === 'withdrawal') {
                foreach ($query->limit($limit)->get() as $w) {
                    $driverName = $w->captain?->captain?->full_name ?? $w->captain?->phone ?? ('#' . $w->captain_user_id);
                    $items[] = [
                        'type' => 'withdrawal',
                        'id' => $w->id,
                        'category_label' => 'طلب سحب رصيد',
                        'severity' => 'high',
                        'title' => 'طلب سحب بمبلغ ' . number_format((float) $w->amount_sar, 2) . ' ر.س',
                        'summary' => 'السائق: ' . $driverName . ' · بانتظار قرار الاعتماد والصرف',
                        'created_at' => $w->created_at ?? Carbon::now(),
                        'alert_url' => route('admin.alerts.show', ['type' => 'withdrawal', 'id' => $w->id]),
                        'target_url' => route('admin.withdrawals.index', ['status' => 'requested']),
                        'target_label' => 'إدارة طلبات السحب',
                    ];
                }
            }
        }

        if ($can('tickets.read')) {
            $query = SupportTicket::query()
                ->with('opener')
                ->whereIn('status', ['open', 'in_progress', 'pending'])
                ->latest('created_at');
            $counts['ticket'] = (clone $query)->count();
            if ($category === null || $category === 'ticket') {
                foreach ($query->limit($limit)->get() as $t) {
                    $items[] = [
                        'type' => 'ticket',
                        'id' => $t->id,
                        'category_label' => 'تذكرة دعم فني',
                        'severity' => $t->priority === 'urgent' ? 'critical' : 'medium',
                        'title' => $t->subject ?: ('تذكرة دعم #' . Str::substr($t->public_id, -6)),
                        'summary' => 'الأولوية: ' . $this->priorityAr($t->priority) . ' · الحالة: ' . $this->statusAr($t->status),
                        'created_at' => $t->created_at ?? Carbon::now(),
                        'alert_url' => route('admin.alerts.show', ['type' => 'ticket', 'id' => $t->id]),
                        'target_url' => route('admin.tickets.show', $t),
                        'target_label' => 'فتح تذكرة الدعم',
                    ];
                }
            }
        }

        if ($can('finance.ledger.read')) {
            $query = Refund::query()
                ->with(['order', 'customer'])
                ->where('status', 'pending')
                ->latest('created_at');
            $counts['refund'] = (clone $query)->count();
            if ($category === null || $category === 'refund') {
                foreach ($query->limit($limit)->get() as $r) {
                    $items[] = [
                        'type' => 'refund',
                        'id' => $r->id,
                        'category_label' => 'طلب استرداد مالي',
                        'severity' => 'high',
                        'title' => 'طلب استرداد بمبلغ ' . number_format((float) $r->amount_sar, 2) . ' ر.س',
                        'summary' => Str::limit((string) ($r->reason ?: 'بانتظار المعالجة المالية'), 90),
                        'created_at' => $r->created_at ?? Carbon::now(),
                        'alert_url' => route('admin.alerts.show', ['type' => 'refund', 'id' => $r->id]),
                        'target_url' => route('admin.finance.index', ['tab' => 'refunds']),
                        'target_label' => 'معالجة الاسترداد',
                    ];
                }
            }
        }

        if ($can('rewards.read')) {
            $query = DriverReward::query()
                ->with('captain')
                ->where('approval_status', 'pending')
                ->latest('created_at');
            $counts['reward'] = (clone $query)->count();
            if ($category === null || $category === 'reward') {
                foreach ($query->limit($limit)->get() as $rw) {
                    $items[] = [
                        'type' => 'reward',
                        'id' => $rw->id,
                        'category_label' => 'مكافأة بانتظار الاعتماد',
                        'severity' => 'info',
                        'title' => 'مكافأة ' . $rw->reference_code . ' (' . number_format((float) $rw->amount_sar, 2) . ' ر.س)',
                        'summary' => 'السائق: ' . ($rw->captain?->full_name ?? ('#' . $rw->captain_user_id)) . ' · ' . Str::limit((string) $rw->reason, 70),
                        'created_at' => $rw->created_at ?? Carbon::now(),
                        'alert_url' => route('admin.alerts.show', ['type' => 'reward', 'id' => $rw->id]),
                        'target_url' => route('admin.rewards.index'),
                        'target_label' => 'مراجعة المكافأة',
                    ];
                }
            }
        }

        if ($can('orders.read')) {
            $query = Order::query()
                ->with('customerProfile')
                ->where('reconciliation_status', 'discrepancy')
                ->latest('updated_at');
            $counts['purchase'] = (clone $query)->count();
            if ($category === null || $category === 'purchase') {
                foreach ($query->limit($limit)->get() as $o) {
                    $items[] = [
                        'type' => 'purchase',
                        'id' => $o->id,
                        'category_label' => 'فرق مطابقة مشتريات',
                        'severity' => 'critical',
                        'title' => 'فرق مطابقة في الطلب #' . Str::substr($o->public_id, -6),
                        'summary' => 'المشتريات: ' . number_format((float) $o->purchases_amount_sar, 2)
                            . ' ر.س · الفرق: ' . number_format((float) $o->reconciliation_diff_sar, 2) . ' ر.س',
                        'created_at' => $o->updated_at ?? $o->created_at ?? Carbon::now(),
                        'alert_url' => route('admin.alerts.show', ['type' => 'purchase', 'id' => $o->id]),
                        'target_url' => route('admin.orders.show', $o),
                        'target_label' => 'مراجعة الطلب والمطابقة',
                    ];
                }
            }
        }

        usort($items, fn (array $a, array $b) => $b['created_at']->getTimestamp() <=> $a['created_at']->getTimestamp());

        return [
            'items' => array_slice($items, 0, $limit),
            'total' => array_sum($counts),
            'counts' => $counts,
        ];
    }

    /**
     * Load full structured details for a single alert item.
     *
     * @param  list<string>  $permissions
     * @return array<string, mixed>|null
     */
    public function find(string $type, int $id, array $permissions): ?array
    {
        $can = fn (string $code) => in_array('system.super', $permissions, true) || in_array($code, $permissions, true);

        return match ($type) {
            'dispute' => $this->loadDispute($id, $can('disputes.read')),
            'kyc' => $this->loadKyc($id, $can('captains.read')),
            'withdrawal' => $this->loadWithdrawal($id, $can('withdrawals.read')),
            'ticket' => $this->loadTicket($id, $can('tickets.read')),
            'refund' => $this->loadRefund($id, $can('finance.ledger.read')),
            'reward' => $this->loadReward($id, $can('rewards.read')),
            'purchase' => $this->loadPurchase($id, $can('orders.read')),
            default => null,
        };
    }

    private function loadDispute(int $id, bool $allowed): ?array
    {
        if (! $allowed) {
            return null;
        }
        $d = Dispute::query()->with(['order', 'complainant', 'assignee'])->find($id);
        if (! $d) {
            return null;
        }

        return [
            'type' => 'dispute',
            'id' => $d->id,
            'category_label' => 'نزاع / شكوى',
            'severity' => $d->status === 'escalated' || $d->priority === 'urgent' ? 'critical' : 'high',
            'title' => 'نزاع رقم ' . $d->reference_number,
            'status_label' => $d->status,
            'created_at' => $d->created_at,
            'description' => $d->description ?: 'لا يوجد وصف إضافي.',
            'target_url' => route('admin.disputes.show', $d),
            'target_label' => 'الانتقال إلى صفحة إدارة النزاع',
            'details' => [
                'الرقم المرجعي' => $d->reference_number,
                'نوع المشكلة' => $this->issueTypeAr($d->issue_type),
                'الأولوية' => $this->priorityAr($d->priority),
                'الحالة الحالية' => $this->statusAr($d->status),
                'المبلغ المتنازع عليه' => number_format((float) $d->disputed_amount_sar, 2) . ' ر.س',
                'مقدم الشكوى' => $d->complainant?->phone ?? $this->actorTypeAr($d->complainant_type),
                'رقم الطلب المرتبط' => $d->order ? ('#' . Str::substr($d->order->public_id, -6)) : '—',
                'المشرف المسؤول' => $d->assignee?->display_name ?? 'غير معيّن بعد',
            ],
        ];
    }

    private function loadKyc(int $id, bool $allowed): ?array
    {
        if (! $allowed) {
            return null;
        }
        $c = Captain::query()->with(['user', 'documents'])->find($id);
        if (! $c) {
            return null;
        }

        return [
            'type' => 'kyc',
            'id' => $c->getKey(),
            'category_label' => 'توثيق سائق',
            'severity' => 'medium',
            'title' => 'طلب توثيق السائق: ' . ($c->full_name ?: ('#' . $c->getKey())),
            'status_label' => $c->kyc_status,
            'created_at' => $c->created_at,
            'description' => 'سائق جديد بانتظار مراجعة الوثائق والبيانات لاعتماد الحساب أو رفضه.',
            'target_url' => route('admin.captains.show', $c),
            'target_label' => 'الانتقال إلى ملف السائق ومراجعة الوثائق',
            'details' => [
                'اسم السائق' => $c->full_name ?: '—',
                'نوع السائق' => $c->isCompanyDriver() ? 'تابع لشركة زهاب' : 'سائق مستقل',
                'رقم الجوال' => $c->user?->phone ?? '—',
                'حالة التوثيق' => $this->statusAr($c->kyc_status),
                'عدد الوثائق المرفوعة' => (string) $c->documents->count(),
                'تاريخ التسجيل' => $c->created_at?->format('Y-m-d H:i') ?? '—',
            ],
        ];
    }

    private function loadWithdrawal(int $id, bool $allowed): ?array
    {
        if (! $allowed) {
            return null;
        }
        $w = Withdrawal::query()->with(['captain.captain', 'bankAccount'])->find($id);
        if (! $w) {
            return null;
        }

        return [
            'type' => 'withdrawal',
            'id' => $w->id,
            'category_label' => 'طلب سحب رصيد',
            'severity' => 'high',
            'title' => 'طلب سحب رصيد #' . $w->id . ' بمبلغ ' . number_format((float) $w->amount_sar, 2) . ' ر.س',
            'status_label' => $w->status,
            'created_at' => $w->created_at,
            'description' => 'طلب سحب رصيد من محفظة السائق بانتظار المراجعة والاعتماد وتنفيذ التحويل البنكي.',
            'target_url' => route('admin.withdrawals.index', ['status' => $w->status]),
            'target_label' => 'الانتقال إلى صفحة طلبات السحب',
            'details' => [
                'رقم الطلب' => '#' . $w->id,
                'السائق' => $w->captain?->captain?->full_name ?? $w->captain?->phone ?? ('#' . $w->captain_user_id),
                'المبلغ المطلوب' => number_format((float) $w->amount_sar, 2) . ' ر.س',
                'الحالة' => $this->statusAr($w->status),
                'البنك' => $w->bankAccount?->bank_name ?? '—',
                'رقم الآيبان' => $w->bankAccount?->iban ?? '—',
                'تاريخ الطلب' => $w->created_at?->format('Y-m-d H:i') ?? '—',
            ],
        ];
    }

    private function loadTicket(int $id, bool $allowed): ?array
    {
        if (! $allowed) {
            return null;
        }
        $t = SupportTicket::query()->with(['opener', 'order', 'messages'])->find($id);
        if (! $t) {
            return null;
        }

        $latestMessage = $t->messages->last();

        return [
            'type' => 'ticket',
            'id' => $t->id,
            'category_label' => 'تذكرة دعم فني',
            'severity' => $t->priority === 'urgent' ? 'critical' : 'medium',
            'title' => $t->subject ?: ('تذكرة دعم #' . Str::substr($t->public_id, -6)),
            'status_label' => $t->status,
            'created_at' => $t->created_at,
            'description' => $latestMessage?->body ?? 'تذكرة دعم مفتوحة بانتظار الرد والمتابعة من فريق الدعم.',
            'target_url' => route('admin.tickets.show', $t),
            'target_label' => 'الانتقال إلى التذكرة والرد',
            'details' => [
                'معرف التذكرة' => '#' . Str::substr($t->public_id, -6),
                'المصدر' => $this->sourceAr($t->source),
                'نوع المشكلة' => $this->issueTypeAr($t->issue_type),
                'الأولوية' => $this->priorityAr($t->priority),
                'الحالة' => $this->statusAr($t->status),
                'صاحب التذكرة' => $t->opener?->phone ?? '—',
                'عدد الرسائل' => (string) $t->messages->count(),
                'تاريخ الفتح' => $t->created_at?->format('Y-m-d H:i') ?? '—',
            ],
        ];
    }

    private function loadRefund(int $id, bool $allowed): ?array
    {
        if (! $allowed) {
            return null;
        }
        $r = Refund::query()->with(['order', 'customer', 'requestedBy'])->find($id);
        if (! $r) {
            return null;
        }

        return [
            'type' => 'refund',
            'id' => $r->id,
            'category_label' => 'طلب استرداد مالي',
            'severity' => 'high',
            'title' => 'طلب استرداد مالي بمبلغ ' . number_format((float) $r->amount_sar, 2) . ' ر.س',
            'status_label' => $r->status,
            'created_at' => $r->created_at,
            'description' => $r->reason ?: 'طلب استرداد مالي بانتظار الاعتماد والمعالجة في الإدارة المالية.',
            'target_url' => route('admin.finance.index', ['tab' => 'refunds']),
            'target_label' => 'الانتقال إلى تبويب الاستردادات',
            'details' => [
                'المبلغ' => number_format((float) $r->amount_sar, 2) . ' ر.س',
                'وجهة الاسترداد' => $this->destinationAr($r->destination),
                'الحالة' => $this->statusAr($r->status),
                'الطلب المرتبط' => $r->order ? ('#' . Str::substr($r->order->public_id, -6)) : '—',
                'العميل' => $r->customer?->phone ?? '—',
                'أنشئ بواسطة' => $r->requestedBy?->display_name ?? '—',
                'تاريخ الطلب' => $r->created_at?->format('Y-m-d H:i') ?? '—',
            ],
        ];
    }

    private function loadReward(int $id, bool $allowed): ?array
    {
        if (! $allowed) {
            return null;
        }
        $rw = DriverReward::query()->with(['captain', 'creator'])->find($id);
        if (! $rw) {
            return null;
        }

        return [
            'type' => 'reward',
            'id' => $rw->id,
            'category_label' => 'مكافأة بانتظار الاعتماد',
            'severity' => 'info',
            'title' => 'مكافأة ' . $rw->reference_code . ' بمبلغ ' . number_format((float) $rw->amount_sar, 2) . ' ر.س',
            'status_label' => $rw->approval_status,
            'created_at' => $rw->created_at,
            'description' => $rw->reason ?: 'مكافأة مسجلة بانتظار الاعتماد المالي للترحيل.',
            'target_url' => route('admin.rewards.index'),
            'target_label' => 'الانتقال إلى إدارة المكافآت والخصومات',
            'details' => [
                'الرمز المرجعي' => $rw->reference_code,
                'السائق' => $rw->captain?->full_name ?? ('#' . $rw->captain_user_id),
                'نوع السائق' => $rw->driver_type_snapshot === 'company' ? 'شركة' : 'مستقل',
                'المبلغ' => number_format((float) $rw->amount_sar, 2) . ' ر.س',
                'حالة الاعتماد' => $this->statusAr($rw->approval_status),
                'حالة الترحيل' => $this->statusAr($rw->posting_status),
                'أنشئت بواسطة' => $rw->creator?->display_name ?? '—',
            ],
        ];
    }

    private function loadPurchase(int $id, bool $allowed): ?array
    {
        if (! $allowed) {
            return null;
        }
        $o = Order::query()->with(['customerProfile', 'assignment.captain.captain'])->find($id);
        if (! $o) {
            return null;
        }

        return [
            'type' => 'purchase',
            'id' => $o->id,
            'category_label' => 'فرق مطابقة مشتريات',
            'severity' => 'critical',
            'title' => 'فرق مطابقة مشتريات في الطلب #' . Str::substr($o->public_id, -6),
            'status_label' => $o->reconciliation_status ?? 'discrepancy',
            'created_at' => $o->updated_at ?? $o->created_at,
            'description' => 'يوجد فرق بين قيمة المشتريات المسجلة على الطلب وقيمة الفاتورة الفعلية المرفوعة ويحتاج إلى مراجعة ومطابقة مالية.',
            'target_url' => route('admin.orders.show', $o),
            'target_label' => 'الانتقال إلى تفاصيل الطلب والمطابقة',
            'details' => [
                'رقم الطلب' => '#' . Str::substr($o->public_id, -6),
                'العميل' => $o->customerProfile?->full_name ?? '—',
                'السائق' => $o->assignment?->captain?->captain?->full_name ?? '—',
                'قيمة المشتريات' => number_format((float) $o->purchases_amount_sar, 2) . ' ر.س',
                'فرق المطابقة' => number_format((float) $o->reconciliation_diff_sar, 2) . ' ر.س',
                'رسوم التوصيل' => number_format((float) $o->delivery_fee_sar, 2) . ' ر.س',
                'حالة المطابقة' => $this->statusAr($o->reconciliation_status),
            ],
        ];
    }

    private function statusAr(?string $status): string
    {
        return match ($status) {
            'open' => 'مفتوح',
            'in_progress' => 'قيد المعالجة',
            'escalated' => 'مصعّد للإدارة',
            'closed' => 'مغلق',
            'resolved' => 'تم الحل',
            'pending' => 'بانتظار المراجعة',
            'requested' => 'مطلوب — بانتظار الاعتماد',
            'submitted' => 'مُقدّم للمراجعة',
            'in_review' => 'قيد المراجعة',
            'approved' => 'معتمد',
            'rejected' => 'مرفوض',
            'unposted' => 'غير مرحّل',
            'posted' => 'مرحّل للدفتر',
            'reversed' => 'معكوس محاسبياً',
            'discrepancy' => 'يوجد فرق مطابقة',
            'matched' => 'متطابق',
            default => $status ?: '—',
        };
    }

    private function priorityAr(?string $priority): string
    {
        return match ($priority) {
            'urgent' => 'عاجلة',
            'high' => 'مرتفعة',
            'medium', 'normal' => 'متوسطة',
            'low' => 'منخفضة',
            default => $priority ?: 'متوسطة',
        };
    }

    private function issueTypeAr(?string $type): string
    {
        return match ($type) {
            'purchase_discrepancy' => 'فرق مطابقة فاتورة المشتريات',
            'billing' => 'مشكلة مالية / فواتير',
            'delivery_delay' => 'تأخر في التوصيل',
            'missing_item' => 'نقص في الطلب',
            'driver_behavior' => 'سلوك السائق',
            'payment' => 'مشكلة في الدفع',
            'refund' => 'طلب استرداد',
            'other' => 'أخرى',
            default => $type ?: '—',
        };
    }

    private function sourceAr(?string $source): string
    {
        return match ($source) {
            'customer_app' => 'تطبيق العملاء',
            'captain_app' => 'تطبيق السائقين',
            'admin' => 'لوحة الإدارة',
            'web' => 'الموقع الإلكتروني',
            default => $source ?: '—',
        };
    }

    private function destinationAr(?string $dest): string
    {
        return match ($dest) {
            'wallet' => 'محفظة العميل',
            'bank' => 'تحويل بنكي',
            'original_method' => 'نفس وسيلة الدفع الأصلية',
            default => $dest ?: '—',
        };
    }

    private function actorTypeAr(?string $actor): string
    {
        return match ($actor) {
            'customer' => 'عميل',
            'captain', 'driver' => 'سائق',
            'admin' => 'إدارة',
            default => $actor ?: '—',
        };
    }
}
