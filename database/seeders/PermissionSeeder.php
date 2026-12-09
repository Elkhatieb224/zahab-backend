<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Dashboard & Reports
            'dashboard.overview.read' => 'A01 KPIs, charts, exceptions',
            'reports.commercial.read' => 'Commercial & operational reports',
            'reports.finance.read' => 'Commission, payouts, wallets, financial reports',
            'reports.drivers.read' => 'Driver performance & comparison reports',
            'reports.export' => 'CSV/Excel/PDF download & print',

            // Orders & Live Tracking
            'orders.read' => 'Order lists, details, timeline, tracking',
            'orders.cancel' => 'Cancel order with documented reason',
            'orders.force_status' => 'Override order status with audit',
            'orders.reassign' => 'Move assignment to another approved driver',
            'orders.reconcile' => 'Verify & reconcile purchases and receipts',
            'offers.read' => 'Bid list',
            'offers.void' => 'Void a bid',
            'invoices.read' => 'Purchase invoice lines',
            'invoices.adjust' => 'Edit invoice line before approval with reason',
            'chat.read' => 'Order chat thread',

            // Ratings & Quality
            'ratings.read' => 'Ratings in both directions & quality KPIs',
            'ratings.hide' => 'Hide/unhide abusive text & resolve appeals',

            // Drivers (Company & Independent)
            'captains.read' => 'Driver list and full profile',
            'captains.create' => 'Add new company or independent driver',
            'captains.update' => 'Edit driver details, area, commission override',
            'captains.review' => 'Move to in_review, accept or reject KYC documents',
            'captains.approve' => 'Final driver approval',
            'captains.reject' => 'Final driver rejection',
            'captains.suspend' => 'Suspend or unsuspend driver',
            'captains.force_offline' => 'Presence override',
            'captains.notes.write' => 'Internal driver notes',
            'drivers.contracts.manage' => 'Manage company driver contracts & compensation plans',
            'drivers.shifts.manage' => 'Manage company driver shifts & working hours',
            'drivers.violations.manage' => 'Record driver violations',
            'vehicles.read' => 'Plates and vehicle class',
            'vehicles.update' => 'Add or update driver vehicles',

            // Customers
            'customers.read' => 'Customer list and full profile',
            'customers.update' => 'Update customer contact details & notes',
            'customers.suspend' => 'Activate, suspend or ban customer with reason',
            'customers.phone.change' => 'Start phone-change workflow',
            'customers.deletion.review' => 'See and mark deletion requests',
            'addresses.read' => 'Saved customer addresses',

            // Finance, Ledger, Refunds, Settlements, Payouts, Expenses
            'finance.ledger.read' => 'View central financial ledger',
            'payments.read' => 'Payment attempts, captures, refunds',
            'payments.refund' => 'Create, approve and process refunds',
            'wallets.read' => 'Customer balances and wallet transactions',
            'wallets.adjust' => 'Post signed wallet adjustment with reason',
            'earnings.read' => 'Driver earning lines',
            'earnings.adjust' => 'Manual financial adjustment / bonus',
            'settlements.read' => 'View company & independent driver settlements',
            'settlements.manage' => 'Create and approve driver settlements',
            'payouts.read' => 'View driver payouts',
            'payouts.execute' => 'Approve & execute driver payouts with transfer ref',
            'withdrawals.read' => 'Withdrawal queue',
            'withdrawals.decide' => 'Approve or reject a withdrawal',
            'withdrawals.mark_paid' => 'Set bank reference after bank transfer',
            'bank_accounts.read' => 'Driver bank accounts / IBAN',
            'bank_accounts.verify' => 'Verify or reject IBAN',
            'commissions.read' => 'Commission ledger & statement',
            'expenses.manage' => 'Manage operational expenses',

            // Rewards & Deductions
            'rewards.read' => 'View rewards, deductions and reward rules',
            'rewards.grant' => 'Create/approve/reverse driver rewards',
            'deductions.manage' => 'Create/approve/reverse driver deductions',

            // Pricing & Service Areas
            'pricing.read' => 'View pricing rules and price history',
            'pricing.write' => 'Create and update pricing rules',
            'areas.read' => 'View geographic service areas & demand density',
            'areas.write' => 'Create and update service areas & polygons',

            // Subscriptions
            'subscriptions.read' => 'View driver subscription plans & subscriptions',
            'subscriptions.manage' => 'Manage subscription plans & driver subscriptions',

            // Support & Disputes
            'tickets.read' => 'Support tickets queue',
            'tickets.reply' => 'Public ticket reply',
            'tickets.assign' => 'Assign ticket',
            'tickets.close' => 'Resolve or close ticket',
            'disputes.read' => 'View complaints & financial disputes',
            'disputes.manage' => 'Create, escalate, decide & close disputes',

            // Notifications
            'notifications.read' => 'View notification templates, campaigns & deliveries',
            'notifications.templates.write' => 'Create & edit notification templates',
            'notifications.broadcast' => 'Send & retry notification campaigns',

            // Content, Coupons, Policies
            'content.banners.write' => 'Manage home promo banners',
            'content.coupons.write' => 'Manage coupons & promotion campaigns',
            'content.legal.write' => 'Draft & edit platform policies & rules',
            'content.legal.publish' => 'Publish new policy versions',
            'policies.read' => 'View platform policies & versions',

            // Settings, RBAC & Audit
            'settings.read' => 'View platform settings',
            'settings.write' => 'Edit platform settings & encrypted keys',
            'settings.publish' => 'Apply live operational settings',
            'admin_users.read' => 'Admin staff list & login logs',
            'admin_users.invite' => 'Create or invite admin staff',
            'admin_users.disable' => 'Activate or disable admin staff account',
            'admin_users.roles.assign' => 'Attach roles & permission overrides to staff',
            'roles.read' => 'Role & permission matrix',
            'roles.write' => 'Create, edit and delete custom roles',
            'audit.read' => 'Central audit log',
            'system.super' => 'Break-glass super admin, fully audited',
        ];

        foreach ($permissions as $code => $description) {
            [$module, $action] = array_pad(explode('.', $code, 2), 2, 'manage');
            Permission::query()->updateOrCreate(
                ['code' => $code],
                [
                    'module' => $module,
                    'action' => $action,
                    'description' => $description,
                ]
            );
        }
    }
}
