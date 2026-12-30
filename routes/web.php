<?php

use App\Http\Controllers\Admin\AdminAlertController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\CaptainController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DisputeController;
use App\Http\Controllers\Admin\EarningsController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\LocaleController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PolicyController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\QualityController;
use App\Http\Controllers\Admin\RbacController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RewardPenaltyController;
use App\Http\Controllers\Admin\ServiceAreaController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\WalletController;
use App\Http\Controllers\Admin\WithdrawalController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('admin.login');
});

Route::prefix('admin')->name('admin.')->middleware('admin.locale')->group(function () {
    Route::get('locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

    Route::middleware('guest:admin')->group(function () {
        Route::get('login', [LoginController::class, 'show'])->name('login');
        Route::post('login', [LoginController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('login.submit');
    });

    Route::middleware(['admin.auth', 'admin.active', 'admin.share'])->group(function () {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        // Account / Profile Management (self-service for logged-in admin)
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::post('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

        // Admin Control Panel Alerts / Notifications Center
        Route::get('alerts', [AdminAlertController::class, 'index'])->name('alerts.index');
        Route::get('alerts/{type}/{id}', [AdminAlertController::class, 'show'])
            ->whereNumber('id')
            ->name('alerts.show');

        // 1. Dashboard
        Route::get('/', DashboardController::class)
            ->middleware('admin.permission:dashboard.overview.read')
            ->name('dashboard');

        // 2. Users / Customers Management
        Route::get('customers', [CustomerController::class, 'index'])
            ->middleware('admin.permission:customers.read')
            ->name('customers.index');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])
            ->middleware('admin.permission:customers.read')
            ->name('customers.show');
        Route::post('customers/{customer}/status', [CustomerController::class, 'updateStatus'])
            ->middleware('admin.permission:customers.suspend')
            ->name('customers.status');
        Route::post('customers/{customer}/contact', [CustomerController::class, 'updateContact'])
            ->middleware('admin.permission:customers.update')
            ->name('customers.contact');
        Route::post('customers/{customer}/notes', [CustomerController::class, 'addNote'])
            ->middleware('admin.permission:customers.update')
            ->name('customers.notes');
        Route::post('customers/{customer}/wallet-adjustments', [CustomerController::class, 'adjustWallet'])
            ->middleware('admin.permission:wallets.adjust')
            ->name('customers.wallet.adjust');

        // 3. Drivers Management (Company & Independent)
        Route::get('captains', [CaptainController::class, 'index'])
            ->middleware('admin.permission:captains.read')
            ->name('captains.index');
        Route::post('captains', [CaptainController::class, 'store'])
            ->middleware('admin.permission:captains.create')
            ->name('captains.store');
        Route::get('captains/{captain}', [CaptainController::class, 'show'])
            ->middleware('admin.permission:captains.read')
            ->name('captains.show');
        Route::post('captains/{captain}/update', [CaptainController::class, 'update'])
            ->middleware('admin.permission:captains.update')
            ->name('captains.update');
        Route::post('captains/{captain}/approve', [CaptainController::class, 'approve'])
            ->middleware('admin.permission:captains.approve')
            ->name('captains.approve');
        Route::post('captains/{captain}/reject', [CaptainController::class, 'reject'])
            ->middleware('admin.permission:captains.reject')
            ->name('captains.reject');
        Route::post('captains/{captain}/suspend', [CaptainController::class, 'suspend'])
            ->middleware('admin.permission:captains.suspend')
            ->name('captains.suspend');
        Route::post('captains/{captain}/activate', [CaptainController::class, 'activate'])
            ->middleware('admin.permission:captains.suspend')
            ->name('captains.activate');
        Route::post('captains/{captain}/documents/upload', [CaptainController::class, 'uploadDocument'])
            ->middleware('admin.permission:captains.review')
            ->name('captains.documents.upload');
        Route::post('captains/{captain}/documents/{document}', [CaptainController::class, 'reviewDocument'])
            ->middleware('admin.permission:captains.review')
            ->name('captains.documents.review');
        Route::get('captains/{captain}/documents/{document}', [CaptainController::class, 'downloadDocument'])
            ->middleware('admin.permission:captains.read')
            ->name('captains.documents.download');
        Route::post('captains/{captain}/contracts', [CaptainController::class, 'storeContract'])
            ->middleware('admin.permission:drivers.contracts.manage')
            ->name('captains.contracts.store');
        Route::post('captains/{captain}/shifts', [CaptainController::class, 'storeShift'])
            ->middleware('admin.permission:drivers.shifts.manage')
            ->name('captains.shifts.store');
        Route::post('captains/{captain}/violations', [CaptainController::class, 'storeViolation'])
            ->middleware('admin.permission:drivers.violations.manage')
            ->name('captains.violations.store');
        Route::post('captains/{captain}/vehicles', [CaptainController::class, 'storeVehicle'])
            ->middleware('admin.permission:vehicles.update')
            ->name('captains.vehicles.store');
        Route::post('captains/{captain}/banks/{bankAccount}/verify', [CaptainController::class, 'verifyBank'])
            ->middleware('admin.permission:bank_accounts.verify')
            ->name('captains.banks.verify');
        Route::post('captains/{captain}/notes', [CaptainController::class, 'addNote'])
            ->middleware('admin.permission:captains.notes.write')
            ->name('captains.notes.store');

        // 4. Rewards & Penalties
        Route::get('rewards', [RewardPenaltyController::class, 'index'])
            ->middleware('admin.permission:rewards.read')
            ->name('rewards.index');
        Route::post('rewards', [RewardPenaltyController::class, 'storeReward'])
            ->middleware('admin.permission:rewards.grant')
            ->name('rewards.store');
        Route::post('rewards/target-decide', [RewardPenaltyController::class, 'decideTargetDriver'])
            ->middleware('admin.permission:rewards.grant')
            ->name('rewards.target-decide');
        Route::post('rewards/{reward}/approve', [RewardPenaltyController::class, 'approveReward'])
            ->middleware('admin.permission:rewards.grant')
            ->name('rewards.approve');
        Route::post('rewards/{reward}/reject', [RewardPenaltyController::class, 'rejectReward'])
            ->middleware('admin.permission:rewards.grant')
            ->name('rewards.reject');
        Route::post('rewards/{reward}/reverse', [RewardPenaltyController::class, 'reverseReward'])
            ->middleware('admin.permission:rewards.grant')
            ->name('rewards.reverse');
        Route::post('deductions', [RewardPenaltyController::class, 'storeDeduction'])
            ->middleware('admin.permission:deductions.manage')
            ->name('deductions.store');
        Route::post('deductions/{deduction}/approve', [RewardPenaltyController::class, 'approveDeduction'])
            ->middleware('admin.permission:deductions.manage')
            ->name('deductions.approve');
        Route::post('deductions/{deduction}/reverse', [RewardPenaltyController::class, 'reverseDeduction'])
            ->middleware('admin.permission:deductions.manage')
            ->name('deductions.reverse');
        Route::post('reward-rules', [RewardPenaltyController::class, 'storeRule'])
            ->middleware('admin.permission:rewards.grant')
            ->name('reward-rules.store');
        Route::post('reward-rules/{rule}/run', [RewardPenaltyController::class, 'runRule'])
            ->middleware('admin.permission:rewards.grant')
            ->name('reward-rules.run');

        // 5. Orders Management + Purchase Split + Live Tracking
        Route::get('orders', [OrderController::class, 'index'])
            ->middleware('admin.permission:orders.read')
            ->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])
            ->middleware('admin.permission:orders.read')
            ->name('orders.show');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])
            ->middleware('admin.permission:orders.cancel')
            ->name('orders.cancel');
        Route::post('orders/{order}/cancellation-deduction', [OrderController::class, 'deductCancellation'])
            ->middleware('admin.permission:deductions.manage')
            ->name('orders.cancellation-deduction');
        Route::post('orders/{order}/force-status', [OrderController::class, 'forceStatus'])
            ->middleware('admin.permission:orders.force_status')
            ->name('orders.force-status');
        Route::post('orders/{order}/reassign', [OrderController::class, 'reassign'])
            ->middleware('admin.permission:orders.reassign')
            ->name('orders.reassign');
        Route::post('orders/{order}/reconcile', [OrderController::class, 'reconcile'])
            ->middleware('admin.permission:orders.reconcile')
            ->name('orders.reconcile');
        Route::post('orders/{order}/receipts', [OrderController::class, 'storeReceipt'])
            ->middleware('admin.permission:orders.reconcile')
            ->name('orders.receipts.store');
        Route::post('orders/{order}/locations', [OrderController::class, 'recordLocation'])
            ->middleware('admin.permission:orders.reassign')
            ->name('orders.locations.store');

        // 6. Central Financial Management, Ledger, Settlements, Payouts, Refunds, Expenses
        Route::get('finance', [FinanceController::class, 'index'])
            ->middleware('admin.permission:finance.ledger.read')
            ->name('finance.index');
        Route::post('finance/cash-payment/toggle', [FinanceController::class, 'toggleCashPayment'])
            ->middleware('admin.permission:finance.ledger.read')
            ->name('finance.cash-payment.toggle');
        Route::post('finance/transactions/{transaction}/reverse', [FinanceController::class, 'reverseTransaction'])
            ->middleware('admin.permission:earnings.adjust')
            ->name('finance.transactions.reverse');
        Route::post('finance/settlements', [FinanceController::class, 'createSettlement'])
            ->middleware('admin.permission:settlements.manage')
            ->name('finance.settlements.store');
        Route::get('finance/settlements/{settlement}', [FinanceController::class, 'showSettlement'])
            ->middleware('admin.permission:finance.ledger.read')
            ->name('finance.settlements.show');
        Route::post('finance/settlements/{settlement}/approve', [FinanceController::class, 'approveSettlement'])
            ->middleware('admin.permission:settlements.manage')
            ->name('finance.settlements.approve');
        Route::post('finance/settlements/{settlement}/payout', [FinanceController::class, 'executePayout'])
            ->middleware('admin.permission:payouts.execute')
            ->name('finance.settlements.payout');
        Route::post('finance/refunds', [FinanceController::class, 'requestRefund'])
            ->middleware('admin.permission:payments.refund')
            ->name('finance.refunds.store');
        Route::post('finance/refunds/{refund}/process', [FinanceController::class, 'processRefund'])
            ->middleware('admin.permission:payments.refund')
            ->name('finance.refunds.process');
        Route::post('finance/refunds/{refund}/reject', [FinanceController::class, 'rejectRefund'])
            ->middleware('admin.permission:payments.refund')
            ->name('finance.refunds.reject');
        Route::post('finance/expenses', [FinanceController::class, 'storeExpense'])
            ->middleware('admin.permission:expenses.manage')
            ->name('finance.expenses.store');

        Route::get('earnings', [EarningsController::class, 'index'])
            ->middleware('admin.permission:earnings.read')
            ->name('earnings.index');

        Route::get('withdrawals', [WithdrawalController::class, 'index'])
            ->middleware('admin.permission:withdrawals.read')
            ->name('withdrawals.index');
        Route::post('withdrawals/min-amount', [WithdrawalController::class, 'updateMinAmount'])
            ->middleware('admin.permission:withdrawals.decide')
            ->name('withdrawals.min-amount');
        Route::post('withdrawals/{withdrawal}/decide', [WithdrawalController::class, 'decide'])
            ->middleware('admin.permission:withdrawals.decide')
            ->name('withdrawals.decide');
        Route::post('withdrawals/{withdrawal}/mark-paid', [WithdrawalController::class, 'markPaid'])
            ->middleware('admin.permission:withdrawals.mark_paid')
            ->name('withdrawals.mark-paid');

        // 7. Pricing Management
        Route::get('pricing', [PricingController::class, 'index'])
            ->middleware('admin.permission:pricing.read')
            ->name('pricing.index');
        Route::post('pricing', [PricingController::class, 'store'])
            ->middleware('admin.permission:pricing.write')
            ->name('pricing.store');
        Route::post('pricing/{pricingRule}', [PricingController::class, 'update'])
            ->middleware('admin.permission:pricing.write')
            ->name('pricing.update');

        // 8. Wallet Management
        Route::get('wallets', [WalletController::class, 'index'])
            ->middleware('admin.permission:wallets.read')
            ->name('wallets.index');
        Route::post('wallets/adjust', [WalletController::class, 'adjust'])
            ->middleware('admin.permission:wallets.adjust')
            ->name('wallets.adjust');

        // 9. Coupons & Promotions
        Route::get('coupons', [CouponController::class, 'index'])
            ->middleware('admin.permission:content.coupons.write')
            ->name('coupons.index');
        Route::post('coupons', [CouponController::class, 'store'])
            ->middleware('admin.permission:content.coupons.write')
            ->name('coupons.store');
        Route::post('coupons/{coupon}/toggle', [CouponController::class, 'toggle'])
            ->middleware('admin.permission:content.coupons.write')
            ->name('coupons.toggle');
        Route::delete('coupons/{coupon}', [CouponController::class, 'destroy'])
            ->middleware('admin.permission:content.coupons.write')
            ->name('coupons.destroy');

        Route::get('banners', [BannerController::class, 'index'])
            ->middleware('admin.permission:content.banners.write')
            ->name('banners.index');
        Route::post('banners', [BannerController::class, 'store'])
            ->middleware('admin.permission:content.banners.write')
            ->name('banners.store');

        // 10. Driver Subscriptions
        Route::get('subscriptions', [SubscriptionController::class, 'index'])
            ->middleware('admin.permission:subscriptions.read')
            ->name('subscriptions.index');
        Route::post('subscriptions/plans', [SubscriptionController::class, 'storePlan'])
            ->middleware('admin.permission:subscriptions.manage')
            ->name('subscriptions.plans.store');
        Route::post('subscriptions/subscribe', [SubscriptionController::class, 'subscribe'])
            ->middleware('admin.permission:subscriptions.manage')
            ->name('subscriptions.subscribe');
        Route::post('subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])
            ->middleware('admin.permission:subscriptions.manage')
            ->name('subscriptions.renew');
        Route::post('subscriptions/{subscription}/status', [SubscriptionController::class, 'updateStatus'])
            ->middleware('admin.permission:subscriptions.manage')
            ->name('subscriptions.status');

        // 11. Notifications & Campaigns
        Route::get('notifications', [NotificationController::class, 'index'])
            ->middleware('admin.permission:notifications.read')
            ->name('notifications.index');
        Route::post('notifications/templates', [NotificationController::class, 'storeTemplate'])
            ->middleware('admin.permission:notifications.templates.write')
            ->name('notifications.templates.store');
        Route::post('notifications/campaigns', [NotificationController::class, 'sendCampaign'])
            ->middleware('admin.permission:notifications.broadcast')
            ->name('notifications.campaigns.send');
        Route::post('notifications/campaigns/{campaign}/retry', [NotificationController::class, 'retryCampaign'])
            ->middleware('admin.permission:notifications.broadcast')
            ->name('notifications.campaigns.retry');

        // 12. Support Tickets & Disputes
        Route::get('tickets', [TicketController::class, 'index'])
            ->middleware('admin.permission:tickets.read')
            ->name('tickets.index');
        Route::get('tickets/{ticket}', [TicketController::class, 'show'])
            ->middleware('admin.permission:tickets.read')
            ->name('tickets.show');
        Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])
            ->middleware('admin.permission:tickets.reply')
            ->name('tickets.reply');
        Route::post('tickets/{ticket}/close', [TicketController::class, 'close'])
            ->middleware('admin.permission:tickets.close')
            ->name('tickets.close');

        Route::get('disputes', [DisputeController::class, 'index'])
            ->middleware('admin.permission:disputes.read')
            ->name('disputes.index');
        Route::post('disputes', [DisputeController::class, 'store'])
            ->middleware('admin.permission:disputes.manage')
            ->name('disputes.store');
        Route::get('disputes/{dispute}', [DisputeController::class, 'show'])
            ->middleware('admin.permission:disputes.read')
            ->name('disputes.show');
        Route::post('disputes/{dispute}/escalate', [DisputeController::class, 'escalate'])
            ->middleware('admin.permission:disputes.manage')
            ->name('disputes.escalate');
        Route::post('disputes/{dispute}/close', [DisputeController::class, 'close'])
            ->middleware('admin.permission:disputes.manage')
            ->name('disputes.close');

        // 13. Service Areas
        Route::get('areas', [ServiceAreaController::class, 'index'])
            ->middleware('admin.permission:areas.read')
            ->name('areas.index');
        Route::post('areas', [ServiceAreaController::class, 'store'])
            ->middleware('admin.permission:areas.write')
            ->name('areas.store');
        Route::post('areas/{area}/toggle', [ServiceAreaController::class, 'toggle'])
            ->middleware('admin.permission:areas.write')
            ->name('areas.toggle');

        // 14. Ratings & Quality
        Route::get('quality', [QualityController::class, 'index'])
            ->middleware('admin.permission:ratings.read')
            ->name('quality.index');
        Route::post('quality/{rating}/moderate', [QualityController::class, 'moderate'])
            ->middleware('admin.permission:ratings.hide')
            ->name('quality.moderate');

        // 15. Reports & Analytics
        Route::get('reports', [ReportController::class, 'index'])
            ->middleware('admin.permission:reports.commercial.read')
            ->name('reports.index');
        Route::post('reports/filters', [ReportController::class, 'saveFilter'])
            ->middleware('admin.permission:reports.commercial.read')
            ->name('reports.filters.save');
        Route::get('reports/export', [ReportController::class, 'export'])
            ->middleware('admin.permission:reports.export')
            ->name('reports.export');

        // 16. Platform Policies
        Route::get('policies', [PolicyController::class, 'index'])
            ->middleware('admin.permission:policies.read')
            ->name('policies.index');
        Route::get('policies/{policy}', [PolicyController::class, 'show'])
            ->middleware('admin.permission:policies.read')
            ->name('policies.show');
        Route::post('policies/{policy}/publish', [PolicyController::class, 'publish'])
            ->middleware('admin.permission:content.legal.publish')
            ->name('policies.publish');

        // 17. Dynamic RBAC & Admin Staff
        Route::get('rbac', [RbacController::class, 'index'])
            ->middleware('admin.permission:roles.read')
            ->name('rbac.index');
        Route::post('rbac/staff', [RbacController::class, 'storeStaff'])
            ->middleware('admin.permission:admin_users.invite')
            ->name('rbac.staff.store');
        Route::post('rbac/staff/{staff}/roles', [RbacController::class, 'updateStaffRoles'])
            ->middleware('admin.permission:admin_users.roles.assign')
            ->name('rbac.staff.roles');
        Route::post('rbac/staff/{staff}/toggle', [RbacController::class, 'toggleStaffStatus'])
            ->middleware('admin.permission:admin_users.disable')
            ->name('rbac.staff.toggle');
        Route::post('rbac/staff/{staff}/overrides', [RbacController::class, 'storeOverride'])
            ->middleware('admin.permission:admin_users.roles.assign')
            ->name('rbac.staff.overrides');
        Route::post('rbac/roles', [RbacController::class, 'storeRole'])
            ->middleware('admin.permission:roles.write')
            ->name('rbac.roles.store');
        Route::post('rbac/roles/{role}/permissions', [RbacController::class, 'updateRolePermissions'])
            ->middleware('admin.permission:roles.write')
            ->name('rbac.roles.permissions');

        // 18. Audit Log & Settings
        Route::get('audit', [AuditLogController::class, 'index'])
            ->middleware('admin.permission:audit.read')
            ->name('audit.index');

        Route::get('settings', [SettingsController::class, 'index'])
            ->middleware('admin.permission:settings.read')
            ->name('settings.index');
        Route::post('settings', [SettingsController::class, 'update'])
            ->middleware('admin.permission:settings.write')
            ->name('settings.update');
        Route::post('settings/backup', [SettingsController::class, 'backupDatabase'])
            ->middleware('admin.permission:settings.write')
            ->name('settings.backup');
    });
});
