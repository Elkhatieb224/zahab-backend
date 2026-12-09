<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $map = [
            'super_admin' => [
                'name_ar' => 'مدير النظام',
                'permissions' => ['system.super'],
            ],
            'operations_manager' => [
                'name_ar' => 'مدير التشغيل',
                'permissions' => [
                    'dashboard.overview.read', 'reports.commercial.read', 'reports.drivers.read', 'reports.export',
                    'orders.read', 'orders.cancel', 'orders.force_status', 'orders.reassign', 'orders.reconcile',
                    'offers.read', 'offers.void', 'invoices.read', 'invoices.adjust', 'chat.read',
                    'ratings.read', 'ratings.hide',
                    'captains.read', 'captains.update', 'captains.suspend', 'captains.force_offline', 'captains.notes.write',
                    'drivers.shifts.manage', 'drivers.violations.manage',
                    'customers.read', 'customers.suspend', 'customers.update',
                    'areas.read', 'areas.write', 'pricing.read',
                    'tickets.read', 'tickets.reply', 'tickets.assign', 'tickets.close',
                    'disputes.read', 'disputes.manage', 'policies.read',
                ],
            ],
            'drivers_manager' => [
                'name_ar' => 'مدير السائقين',
                'permissions' => [
                    'dashboard.overview.read', 'reports.drivers.read',
                    'captains.read', 'captains.create', 'captains.update', 'captains.review',
                    'captains.approve', 'captains.reject', 'captains.suspend', 'captains.force_offline', 'captains.notes.write',
                    'drivers.contracts.manage', 'drivers.shifts.manage', 'drivers.violations.manage',
                    'vehicles.read', 'vehicles.update', 'bank_accounts.read',
                    'rewards.read', 'rewards.grant', 'deductions.manage',
                    'subscriptions.read', 'subscriptions.manage', 'ratings.read', 'areas.read',
                ],
            ],
            'kyc_reviewer' => [
                'name_ar' => 'مراجع الحسابات',
                'permissions' => [
                    'captains.read', 'captains.review', 'captains.approve', 'captains.reject',
                    'vehicles.read', 'vehicles.update', 'bank_accounts.read', 'audit.read',
                ],
            ],
            'support_agent' => [
                'name_ar' => 'خدمة العملاء',
                'permissions' => [
                    'tickets.read', 'tickets.reply', 'tickets.assign', 'tickets.close',
                    'disputes.read', 'disputes.manage',
                    'orders.read', 'chat.read', 'customers.read', 'customers.update',
                    'captains.read', 'ratings.read', 'ratings.hide', 'policies.read',
                ],
            ],
            'finance_officer' => [
                'name_ar' => 'المحاسب',
                'permissions' => [
                    'dashboard.overview.read', 'finance.ledger.read',
                    'payments.read', 'payments.refund', 'wallets.read', 'wallets.adjust',
                    'earnings.read', 'earnings.adjust',
                    'settlements.read', 'settlements.manage', 'payouts.read', 'payouts.execute',
                    'withdrawals.read', 'withdrawals.decide', 'withdrawals.mark_paid',
                    'bank_accounts.read', 'bank_accounts.verify', 'commissions.read',
                    'rewards.read', 'rewards.grant', 'deductions.manage',
                    'expenses.manage', 'pricing.read', 'orders.read', 'orders.reconcile',
                    'reports.finance.read', 'reports.drivers.read', 'reports.export',
                ],
            ],
            'marketing_manager' => [
                'name_ar' => 'مدير التسويق',
                'permissions' => [
                    'dashboard.overview.read', 'reports.commercial.read',
                    'content.banners.write', 'content.coupons.write',
                    'notifications.read', 'notifications.templates.write', 'notifications.broadcast',
                    'customers.read', 'areas.read',
                ],
            ],
            'notifications_officer' => [
                'name_ar' => 'مسؤول الإشعارات',
                'permissions' => [
                    'notifications.read', 'notifications.templates.write', 'notifications.broadcast',
                    'customers.read', 'captains.read',
                ],
            ],
            'content_editor' => [
                'name_ar' => 'المحتوى',
                'permissions' => [
                    'content.banners.write', 'content.coupons.write',
                    'content.legal.write', 'policies.read',
                    'notifications.read', 'notifications.templates.write', 'settings.read',
                ],
            ],
            'analyst' => [
                'name_ar' => 'مسؤول التقارير',
                'permissions' => [
                    'dashboard.overview.read', 'reports.commercial.read', 'reports.finance.read',
                    'reports.drivers.read', 'reports.export', 'finance.ledger.read', 'areas.read',
                ],
            ],
        ];

        foreach ($map as $code => $meta) {
            $role = Role::query()->updateOrCreate(
                ['code' => $code],
                ['name_ar' => $meta['name_ar'], 'status' => 'active']
            );

            $valid = Permission::query()->whereIn('code', $meta['permissions'])->pluck('code')->all();
            $role->permissions()->sync($valid);
        }
    }
}
