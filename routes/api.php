<?php

use App\Http\Controllers\Api\V1\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\CaptainController as AdminCaptainController;
use App\Http\Controllers\Api\V1\Admin\FinanceApiController as AdminFinanceApiController;
use App\Http\Controllers\Api\V1\Admin\MeController as AdminMeController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminApiOrderController;
use App\Http\Controllers\Api\V1\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Api\V1\Admin\TicketController as AdminTicketController;
use App\Http\Controllers\Api\V1\Admin\WalletController as AdminWalletController;
use App\Http\Controllers\Api\V1\Admin\WithdrawalController as AdminWithdrawalController;
use App\Http\Controllers\Api\V1\Auth\MobileAuthController;
use App\Http\Controllers\Api\V1\Captain\CaptainBankAccountController;
use App\Http\Controllers\Api\V1\Captain\CaptainEarningsController;
use App\Http\Controllers\Api\V1\Captain\CaptainInvoiceController;
use App\Http\Controllers\Api\V1\Captain\CaptainRewardsController;
use App\Http\Controllers\Api\V1\Captain\CaptainKycController;
use App\Http\Controllers\Api\V1\Captain\CaptainLocationController;
use App\Http\Controllers\Api\V1\Captain\CaptainOrderController;
use App\Http\Controllers\Api\V1\Captain\CaptainStatusController;
use App\Http\Controllers\Api\V1\Captain\CaptainWithdrawalController;
use App\Http\Controllers\Api\V1\Customer\CustomerAddressController;
use App\Http\Controllers\Api\V1\Customer\CustomerBannerController;
use App\Http\Controllers\Api\V1\Customer\CustomerInvoiceController;
use App\Http\Controllers\Api\V1\Customer\CustomerOrderController;
use App\Http\Controllers\Api\V1\Customer\CustomerPaymentController;
use App\Http\Controllers\Api\V1\Customer\CustomerNotificationController;
use App\Http\Controllers\Api\V1\Customer\CustomerRentalLeadController;
use App\Http\Controllers\Api\V1\Customer\CustomerCouponController;
use App\Http\Controllers\Api\V1\Customer\CustomerWalletController;
use App\Http\Controllers\Api\V1\Shared\FirebaseController;
use App\Http\Controllers\Api\V1\Shared\NotificationSettingController;
use App\Http\Controllers\Api\V1\Shared\OrderMessageController;
use App\Http\Controllers\Api\V1\Shared\PaymentMethodController;
use App\Http\Controllers\Api\V1\Shared\RatingController;
use App\Http\Controllers\Api\V1\Support\TicketController as SupportTicketController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('payment-methods', [PaymentMethodController::class, 'index']);

    Route::prefix('auth')->middleware('throttle:10,1')->group(function () {
        Route::post('otp/request', [MobileAuthController::class, 'requestOtp']);
        Route::post('otp/verify', [MobileAuthController::class, 'verifyOtp']);
        Route::post('login', [MobileAuthController::class, 'login']);
        Route::post('register', [MobileAuthController::class, 'register']);
        Route::post('password/forgot', [MobileAuthController::class, 'forgotPassword']);
        Route::post('password/reset', [MobileAuthController::class, 'resetPassword']);
        Route::post('token/refresh', [MobileAuthController::class, 'refresh']);
        Route::middleware(['auth:sanctum', 'mobile.user'])->post('logout', [MobileAuthController::class, 'logout']);
    });

    Route::middleware(['auth:sanctum', 'mobile.user'])->group(function () {
        Route::get('me', [MobileAuthController::class, 'me']);
        Route::patch('me', [MobileAuthController::class, 'updateMe']);
        Route::post('me/password', [MobileAuthController::class, 'changePassword']);
        Route::post('me/delete', [MobileAuthController::class, 'deleteAccount']);
        Route::post('firebase/token', [FirebaseController::class, 'token'])->middleware('throttle:30,1');
        Route::post('devices', [FirebaseController::class, 'registerDevice'])->middleware('throttle:30,1');
        Route::post('devices/unregister', [FirebaseController::class, 'unregisterDevice']);
        Route::get('me/notification-settings', [NotificationSettingController::class, 'show']);
        Route::patch('me/notification-settings', [NotificationSettingController::class, 'update']);
        Route::get('support/tickets', [SupportTicketController::class, 'index']);
        Route::post('support/tickets', [SupportTicketController::class, 'store']);
        Route::get('support/tickets/{ticket}', [SupportTicketController::class, 'show']);
        Route::post('support/tickets/{ticket}/messages', [SupportTicketController::class, 'reply']);

        Route::prefix('customer')->middleware('mobile.user:customer')->group(function () {
            Route::get('banners', [CustomerBannerController::class, 'index']);
            Route::get('addresses', [CustomerAddressController::class, 'index']);
            Route::post('addresses', [CustomerAddressController::class, 'store']);
            Route::patch('addresses/{address}', [CustomerAddressController::class, 'update']);
            Route::delete('addresses/{address}', [CustomerAddressController::class, 'destroy']);
            Route::post('rental-leads', [CustomerRentalLeadController::class, 'store']);
            Route::get('orders', [CustomerOrderController::class, 'index']);
            Route::post('orders', [CustomerOrderController::class, 'store']);
            Route::post('orders/quote', [CustomerOrderController::class, 'quote']);
            Route::get('orders/{order}', [CustomerOrderController::class, 'show']);
            Route::post('orders/{order}/cancel', [CustomerOrderController::class, 'cancel']);
            Route::post('orders/{order}/resend', [CustomerOrderController::class, 'resend'])->middleware('throttle:10,1');
            Route::get('orders/{order}/offers', [CustomerOrderController::class, 'offers']);
            Route::post('orders/{order}/offers/{offer}/accept', [CustomerOrderController::class, 'acceptOffer']);
            Route::get('orders/{order}/delivery-code', [CustomerOrderController::class, 'deliveryCode']);
            Route::get('orders/{order}/invoice', [CustomerInvoiceController::class, 'show']);
            Route::post('orders/{order}/invoice/decision', [CustomerInvoiceController::class, 'decide']);
            Route::post('orders/{order}/payments', [CustomerPaymentController::class, 'store']);
            Route::get('orders/{order}/messages', [OrderMessageController::class, 'index']);
            Route::post('orders/{order}/messages', [OrderMessageController::class, 'store']);
            Route::get('orders/{order}/messages/{message}/image', [OrderMessageController::class, 'image']);
            Route::get('orders/{order}/messages/{message}/audio', [OrderMessageController::class, 'audio']);
            Route::post('orders/{order}/rating', [RatingController::class, 'store']);
            Route::get('wallet', [CustomerWalletController::class, 'show']);
            Route::post('wallet/top-up', [CustomerWalletController::class, 'topUp']);
            Route::get('coupons', [CustomerCouponController::class, 'index']);
            Route::get('notifications', [CustomerNotificationController::class, 'index']);
            Route::post('notifications/read-all', [CustomerNotificationController::class, 'markAllRead']);
            Route::post('notifications/{notification}/read', [CustomerNotificationController::class, 'markRead']);
        });

        Route::prefix('captain')->middleware('mobile.user:captain')->group(function () {
            Route::get('kyc', [CaptainKycController::class, 'show']);
            Route::post('kyc', [CaptainKycController::class, 'store']);
            Route::post('kyc/resubmit', [CaptainKycController::class, 'resubmit']);
            Route::get('state', [CaptainOrderController::class, 'state']);
            Route::post('location', [CaptainLocationController::class, 'update']);
            Route::get('orders/demand', [CaptainOrderController::class, 'demand']);
            Route::get('orders/current', [CaptainOrderController::class, 'current']);
            Route::get('orders', [CaptainOrderController::class, 'index']);
            Route::get('orders/{order}', [CaptainOrderController::class, 'show']);
            Route::post('orders/{order}/offers', [CaptainOrderController::class, 'submitOffer']);
            Route::post('orders/{order}/cancel-queued', [CaptainOrderController::class, 'cancelQueued']);
            Route::post('orders/{order}/cancel', [CaptainOrderController::class, 'cancelAssigned']);
            Route::post('orders/{order}/location', [CaptainLocationController::class, 'store']);
            Route::get('offers', [CaptainOrderController::class, 'myOffers']);
            Route::get('offers/{offer}', [CaptainOrderController::class, 'showOffer']);
            Route::post('offers/{offer}/withdraw', [CaptainOrderController::class, 'withdrawOffer']);
            Route::post('presence', [CaptainOrderController::class, 'presence']);
            Route::get('orders/{order}/invoice', [CaptainInvoiceController::class, 'show']);
            Route::post('orders/{order}/invoice', [CaptainInvoiceController::class, 'store']);
            Route::post('orders/{order}/status', [CaptainStatusController::class, 'update']);
            Route::post('orders/{order}/collect-place', [CaptainOrderController::class, 'collectPlace']);
            Route::post('orders/{order}/picked-up', [CaptainStatusController::class, 'pickedUp']);
            Route::post('orders/{order}/on-the-way', [CaptainStatusController::class, 'onTheWay']);
            Route::post('orders/{order}/delivered', [CaptainStatusController::class, 'delivered']);
            Route::get('orders/{order}/messages', [OrderMessageController::class, 'index']);
            Route::post('orders/{order}/messages', [OrderMessageController::class, 'store']);
            Route::get('orders/{order}/messages/{message}/image', [OrderMessageController::class, 'image']);
            Route::get('orders/{order}/messages/{message}/audio', [OrderMessageController::class, 'audio']);
            Route::post('orders/{order}/rating', [RatingController::class, 'store']);
            Route::get('earnings', [CaptainEarningsController::class, 'index']);
            Route::get('rewards', [CaptainRewardsController::class, 'index']);
            Route::get('bank-account', [CaptainBankAccountController::class, 'show']);
            Route::patch('bank-account', [CaptainBankAccountController::class, 'update']);
            Route::get('notifications', [CustomerNotificationController::class, 'index']);
            Route::post('notifications/{notification}/read', [CustomerNotificationController::class, 'markRead']);
            Route::get('withdrawals', [CaptainWithdrawalController::class, 'index']);
            Route::post('withdrawals', [CaptainWithdrawalController::class, 'store']);
        });
    });

    Route::prefix('admin')->group(function () {
        Route::post('auth/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');

        Route::middleware(['auth:sanctum', 'admin.api'])->group(function () {
            Route::post('auth/logout', [AdminAuthController::class, 'logout']);
            Route::get('me', AdminMeController::class);

            Route::get('orders', [AdminApiOrderController::class, 'index'])
                ->middleware('admin.permission:orders.read');
            Route::get('orders/{order}', [AdminApiOrderController::class, 'show'])
                ->middleware('admin.permission:orders.read');

            Route::put('staff/{staff}/roles', [AdminStaffController::class, 'updateRoles'])
                ->middleware('admin.permission:admin_users.roles.assign');
            Route::post('staff/{staff}/disable', [AdminStaffController::class, 'disable'])
                ->middleware('admin.permission:admin_users.disable');

            Route::get('customers/{customer}/wallet', [AdminWalletController::class, 'show'])
                ->middleware('admin.permission:wallets.read');
            Route::post('customers/{customer}/wallet-adjustments', [AdminWalletController::class, 'adjust'])
                ->middleware('admin.permission:wallets.adjust');

            Route::post('captains/{captain}/approve', [AdminCaptainController::class, 'approve'])
                ->middleware('admin.permission:captains.approve');
            Route::post('captains/{captain}/reject', [AdminCaptainController::class, 'reject'])
                ->middleware('admin.permission:captains.reject');
            Route::post('captains/{captain}/documents/{document}', [AdminCaptainController::class, 'reviewDocument'])
                ->middleware('admin.permission:captains.review');

            Route::get('withdrawals', [AdminWithdrawalController::class, 'index'])
                ->middleware('admin.permission:withdrawals.read');
            Route::post('withdrawals/{withdrawal}/decision', [AdminWithdrawalController::class, 'decide'])
                ->middleware('admin.permission:withdrawals.decide');
            Route::post('withdrawals/{withdrawal}/mark-paid', [AdminWithdrawalController::class, 'markPaid'])
                ->middleware('admin.permission:withdrawals.mark_paid');

            Route::get('tickets', [AdminTicketController::class, 'index'])
                ->middleware('admin.permission:tickets.read');
            Route::post('tickets/{ticket}/messages', [AdminTicketController::class, 'reply'])
                ->middleware('admin.permission:tickets.reply');

            // Financial, Rewards, Settlements, Refunds, Pricing, Policies, Areas, Disputes, Reports API
            Route::get('finance/ledger', [AdminFinanceApiController::class, 'ledger'])
                ->middleware('admin.permission:finance.ledger.read');
            Route::post('rewards', [AdminFinanceApiController::class, 'grantReward'])
                ->middleware('admin.permission:rewards.grant');
            Route::post('rewards/{reward}/reverse', [AdminFinanceApiController::class, 'reverseReward'])
                ->middleware('admin.permission:rewards.grant');
            Route::post('deductions', [AdminFinanceApiController::class, 'applyDeduction'])
                ->middleware('admin.permission:deductions.manage');
            Route::post('deductions/{deduction}/reverse', [AdminFinanceApiController::class, 'reverseDeduction'])
                ->middleware('admin.permission:deductions.manage');
            Route::post('settlements', [AdminFinanceApiController::class, 'createSettlement'])
                ->middleware('admin.permission:settlements.manage');
            Route::post('settlements/{settlement}/approve', [AdminFinanceApiController::class, 'approveSettlement'])
                ->middleware('admin.permission:settlements.manage');
            Route::post('settlements/{settlement}/payout', [AdminFinanceApiController::class, 'executePayout'])
                ->middleware('admin.permission:payouts.execute');
            Route::post('refunds', [AdminFinanceApiController::class, 'requestRefund'])
                ->middleware('admin.permission:payments.refund');
            Route::post('refunds/{refund}/process', [AdminFinanceApiController::class, 'processRefund'])
                ->middleware('admin.permission:payments.refund');
            Route::get('pricing', [AdminFinanceApiController::class, 'pricing'])
                ->middleware('admin.permission:pricing.read');
            Route::get('policies', [AdminFinanceApiController::class, 'policies'])
                ->middleware('admin.permission:policies.read');
            Route::get('areas', [AdminFinanceApiController::class, 'areas'])
                ->middleware('admin.permission:areas.read');
            Route::get('disputes', [AdminFinanceApiController::class, 'disputes'])
                ->middleware('admin.permission:disputes.read');
            Route::post('disputes/{dispute}/resolve', [AdminFinanceApiController::class, 'resolveDispute'])
                ->middleware('admin.permission:disputes.manage');
            Route::get('reports/financial', [AdminFinanceApiController::class, 'financialReport'])
                ->middleware('admin.permission:reports.finance.read');
        });
    });
});
