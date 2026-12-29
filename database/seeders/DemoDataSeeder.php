<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Assignment;
use App\Models\BankAccount;
use App\Models\Captain;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Dispute;
use App\Models\DriverContract;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\DriverShift;
use App\Models\DriverSubscription;
use App\Models\FinancialTransaction;
use App\Models\KycDocument;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderLocation;
use App\Models\Rating;
use App\Models\Refund;
use App\Models\ServiceArea;
use App\Models\SubscriptionPlan;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WalletAccount;
use App\Models\Withdrawal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Comprehensive staging/demo seeder for visual & functional verification
 * of every module in the Zahab Admin Dashboard.
 *
 * Run manually via: php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $admin = AdminUser::query()->first();

            // 1. Service Areas
            $riyadhNorth = ServiceArea::query()->firstOrCreate(
                ['code' => 'RUH-NORTH'],
                [
                    'name_ar' => 'شمال الرياض',
                    'name_en' => 'North Riyadh',
                    'center_lat' => 24.7742650,
                    'center_lng' => 46.7385860,
                    'enabled_services_json' => ['restaurant', 'grocery', 'pharmacy', 'parcel', 'errand'],
                    'operational_rules_json' => ['max_radius_km' => 25, 'surge_enabled' => true],
                    'is_active' => true,
                ]
            );

            $jeddahCentral = ServiceArea::query()->firstOrCreate(
                ['code' => 'JED-CENTRAL'],
                [
                    'name_ar' => 'وسط جدة',
                    'name_en' => 'Central Jeddah',
                    'center_lat' => 21.5433330,
                    'center_lng' => 39.1727780,
                    'enabled_services_json' => ['restaurant', 'grocery', 'parcel', 'errand'],
                    'operational_rules_json' => ['max_radius_km' => 20, 'surge_enabled' => false],
                    'is_active' => true,
                ]
            );

            // 2. Customers (Users + Customers + WalletAccounts)
            $customersData = [
                ['phone' => '+966501110001', 'email' => 'sara.alotaibi@zahab.test', 'name' => 'سارة العتيبي', 'balance' => 145.50],
                ['phone' => '+966501110002', 'email' => 'faisal.alharbi@zahab.test', 'name' => 'فيصل الحربي', 'balance' => 320.00],
                ['phone' => '+966501110003', 'email' => 'noura.alqahtani@zahab.test', 'name' => 'نورة القحطاني', 'balance' => 60.00],
                ['phone' => '+966501110004', 'email' => 'khalid.alshehri@zahab.test', 'name' => 'خالد الشهري', 'balance' => 0.00],
                ['phone' => '+966501110005', 'email' => 'reem.aldosari@zahab.test', 'name' => 'ريم الدوسري', 'balance' => 210.75],
            ];

            $customers = [];
            foreach ($customersData as $c) {
                $user = User::query()->firstOrCreate(
                    ['phone' => $c['phone']],
                    [
                        'public_id' => (string) Str::ulid(),
                        'actor_type' => 'customer',
                        'email' => $c['email'],
                        'password' => '12345678',
                        'status' => 'active',
                        'last_login_at' => now()->subHours(rand(1, 24)),
                    ]
                );

                Customer::query()->firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'full_name' => $c['name'],
                        'avatar_initials' => mb_substr($c['name'], 0, 1),
                        'service_area_id' => $riyadhNorth->id,
                    ]
                );

                WalletAccount::query()->firstOrCreate(
                    ['customer_user_id' => $user->id],
                    ['balance_sar' => $c['balance']]
                );

                $customers[] = $user;
            }

            // 3. Zahab Company Drivers (driver_type = 'company') — Approved + Active Contracts, Shifts & Vehicles
            $companyDriversData = [
                [
                    'phone' => '+966552220001',
                    'email' => 'ahmed.company@zahab.test',
                    'name' => 'أحمد الزهراني (سائق زهاب)',
                    'national_id' => '1088112201',
                    'license' => 'LIC-CMP-1001',
                    'area_id' => $riyadhNorth->id,
                    'presence' => 'online',
                    'trips' => 42,
                    'rating' => 4.92,
                    'plate' => 'أ ب ج 4521',
                    'model' => 'هيونداي أكسنت 2024 - أبيض',
                ],
                [
                    'phone' => '+966552220002',
                    'email' => 'omar.company@zahab.test',
                    'name' => 'عمر الغامدي (سائق زهاب)',
                    'national_id' => '1088112202',
                    'license' => 'LIC-CMP-1002',
                    'area_id' => $jeddahCentral->id,
                    'presence' => 'online',
                    'trips' => 31,
                    'rating' => 4.80,
                    'plate' => 'د هـ و 7812',
                    'model' => 'تويوتا يارس 2024 - أبيض',
                ],
            ];

            $companyDrivers = [];
            foreach ($companyDriversData as $idx => $d) {
                $user = User::query()->firstOrCreate(
                    ['phone' => $d['phone']],
                    [
                        'public_id' => (string) Str::ulid(),
                        'actor_type' => 'captain',
                        'email' => $d['email'],
                        'password' => '12345678',
                        'status' => 'active',
                        'last_login_at' => now()->subMinutes(15),
                    ]
                );

                Captain::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'full_name' => $d['name'],
                        'driver_type' => Captain::TYPE_COMPANY,
                        'service_area_id' => $d['area_id'],
                        'vehicle_class' => 'car',
                        'kyc_status' => 'approved',
                        'national_id' => $d['national_id'],
                        'license_number' => $d['license'],
                        'license_expiry' => now()->addYear(),
                        'presence' => $d['presence'],
                        'rating_avg' => $d['rating'],
                        'trips_count' => $d['trips'],
                        'approved_at' => now()->subMonths(2),
                    ]
                );

                Vehicle::query()->firstOrCreate(
                    ['captain_user_id' => $user->id, 'plate' => $d['plate']],
                    [
                        'vehicle_class' => 'car',
                        'details' => $d['model'],
                        'status' => 'active',
                        'is_current' => true,
                    ]
                );

                DriverContract::query()->firstOrCreate(
                    ['captain_user_id' => $user->id, 'contract_number' => 'CNT-ZHB-00' . ($idx + 1)],
                    [
                        'driver_type' => Captain::TYPE_COMPANY,
                        'start_date' => now()->subMonths(3)->toDateString(),
                        'end_date' => now()->addMonths(9)->toDateString(),
                        'status' => 'active',
                        'terms_json' => [
                            'compensation_type' => 'fixed_salary',
                            'monthly_salary_sar' => 4500.00,
                            'fixed_allowance_sar' => 500.00,
                        ],
                        'notes' => 'عقد تشغيل مباشر مع أسطول زهاب (بدون عمولة تلقائية لكل طلب)',
                        'approved_by_admin_id' => $admin?->id,
                        'approved_at' => now()->subMonths(3),
                    ]
                );

                DriverShift::query()->firstOrCreate(
                    ['captain_user_id' => $user->id, 'shift_date' => now()->toDateString()],
                    [
                        'service_area_id' => $d['area_id'],
                        'started_at' => now()->subHours(2),
                        'hours_worked' => 2.00,
                        'status' => 'active',
                        'created_by_admin_id' => $admin?->id,
                    ]
                );

                $companyDrivers[] = $user;
            }

            // 4. Independent Drivers (driver_type = 'independent') — Approved + Bank Account + Vehicles
            $independentDriversData = [
                [
                    'phone' => '+966553330001',
                    'email' => 'majed.indep@zahab.test',
                    'name' => 'ماجد السبيعي (سائق مستقل)',
                    'national_id' => '1099223301',
                    'license' => 'LIC-IND-2001',
                    'area_id' => $riyadhNorth->id,
                    'presence' => 'online',
                    'trips' => 64,
                    'rating' => 4.88,
                    'bank' => 'مصرف الراجحي',
                    'iban' => 'SA4480000123456789012345',
                    'plate' => 'س ش ص 9011',
                    'model' => 'كيا بيغاس 2023 - رمادي',
                ],
                [
                    'phone' => '+966553330002',
                    'email' => 'yasser.indep@zahab.test',
                    'name' => 'ياسر العنزي (سائق مستقل)',
                    'national_id' => '1099223302',
                    'license' => 'LIC-IND-2002',
                    'area_id' => $riyadhNorth->id,
                    'presence' => 'online',
                    'trips' => 29,
                    'rating' => 4.71,
                    'bank' => 'البنك الأهلي السعودي',
                    'iban' => 'SA6510000098765432109876',
                    'plate' => 'ع غ ف 3344',
                    'model' => 'دراجة هوندا 2024 - أسود',
                ],
            ];

            $independentDrivers = [];
            $indepBankAccounts = [];
            foreach ($independentDriversData as $d) {
                $user = User::query()->firstOrCreate(
                    ['phone' => $d['phone']],
                    [
                        'public_id' => (string) Str::ulid(),
                        'actor_type' => 'captain',
                        'email' => $d['email'],
                        'password' => '12345678',
                        'status' => 'active',
                        'last_login_at' => now()->subMinutes(10),
                    ]
                );

                Captain::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'full_name' => $d['name'],
                        'driver_type' => Captain::TYPE_INDEPENDENT,
                        'service_area_id' => $d['area_id'],
                        'vehicle_class' => 'car',
                        'kyc_status' => 'approved',
                        'national_id' => $d['national_id'],
                        'license_number' => $d['license'],
                        'license_expiry' => now()->addMonths(10),
                        'presence' => $d['presence'],
                        'rating_avg' => $d['rating'],
                        'trips_count' => $d['trips'],
                        'approved_at' => now()->subMonth(),
                    ]
                );

                $bank = BankAccount::query()->firstOrCreate(
                    ['captain_user_id' => $user->id, 'iban' => $d['iban']],
                    [
                        'bank_name' => $d['bank'],
                        'status' => 'verified',
                        'verified_by' => $admin?->id,
                        'verified_at' => now()->subWeeks(2),
                    ]
                );

                Vehicle::query()->firstOrCreate(
                    ['captain_user_id' => $user->id, 'plate' => $d['plate']],
                    [
                        'vehicle_class' => 'car',
                        'details' => $d['model'],
                        'status' => 'active',
                        'is_current' => true,
                    ]
                );

                $independentDrivers[] = $user;
                $indepBankAccounts[] = $bank;
            }

            // 5. Pending KYC Drivers (تحت المراجعة) — تظهر في التنبيهات وفي صفحة السائقين
            $pendingDriversData = [
                [
                    'phone' => '+966554440001',
                    'email' => 'tariq.pending@zahab.test',
                    'name' => 'طارق المالكي (طلب انضمام جديد)',
                    'kyc_status' => 'submitted',
                    'driver_type' => Captain::TYPE_INDEPENDENT,
                    'national_id' => '1077334401',
                    'license' => 'LIC-NEW-3001',
                ],
                [
                    'phone' => '+966554440002',
                    'email' => 'saud.review@zahab.test',
                    'name' => 'سعود المطيري (طلب مستقل تحت المراجعة)',
                    'kyc_status' => 'in_review',
                    'driver_type' => Captain::TYPE_INDEPENDENT,
                    'national_id' => '1077334402',
                    'license' => 'LIC-NEW-3002',
                ],
            ];

            foreach ($pendingDriversData as $pd) {
                $user = User::query()->firstOrCreate(
                    ['phone' => $pd['phone']],
                    [
                        'public_id' => (string) Str::ulid(),
                        'actor_type' => 'captain',
                        'email' => $pd['email'],
                        'password' => '12345678',
                        'status' => 'active',
                    ]
                );

                Captain::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'full_name' => $pd['name'],
                        'driver_type' => $pd['driver_type'],
                        'service_area_id' => $riyadhNorth->id,
                        'vehicle_class' => 'car',
                        'kyc_status' => $pd['kyc_status'],
                        'national_id' => $pd['national_id'],
                        'license_number' => $pd['license'],
                        'license_expiry' => now()->addYears(2),
                        'presence' => 'offline',
                    ]
                );

                KycDocument::query()->firstOrCreate(
                    ['captain_user_id' => $user->id, 'doc_type' => 'national_id'],
                    [
                        'storage_key' => 'kyc/demo-national-id.pdf',
                        'original_name' => 'national_id.pdf',
                        'mime_type' => 'application/pdf',
                        'size_bytes' => 145200,
                        'status' => 'pending',
                    ]
                );

                KycDocument::query()->firstOrCreate(
                    ['captain_user_id' => $user->id, 'doc_type' => 'driving_license'],
                    [
                        'storage_key' => 'kyc/demo-license.pdf',
                        'original_name' => 'driving_license.pdf',
                        'mime_type' => 'application/pdf',
                        'size_bytes' => 182400,
                        'status' => 'pending',
                    ]
                );
            }

            // 6. Orders (Zahab Company Drivers, Independent Drivers, Live Tracking, Completed, Cancelled & Purchase Discrepancy)
            $ordersSpec = [
                [
                    'title' => 'توصيل وجبة غداء — مطعم البيك (سائق زهاب)',
                    'customer' => $customers[0],
                    'driver' => $companyDrivers[0],
                    'area_id' => $riyadhNorth->id,
                    'service_type' => 'storeOrder',
                    'status' => 'delivered',
                    'purchases' => 85.00,
                    'delivery' => 18.00,
                    'commission' => 0.00,
                    'reconciliation' => 'matched',
                    'diff' => 0.00,
                    'hours_ago' => 3,
                ],
                [
                    'title' => 'توصيل مقاضي سوبرماركت التميمي (سائق زهاب — قيد التنفيذ)',
                    'customer' => $customers[1],
                    'driver' => $companyDrivers[1],
                    'area_id' => $jeddahCentral->id,
                    'service_type' => 'storeOrder',
                    'status' => 'onTheWay',
                    'purchases' => 240.00,
                    'delivery' => 25.00,
                    'commission' => 0.00,
                    'reconciliation' => 'pending',
                    'diff' => 0.00,
                    'hours_ago' => 1,
                    'live_gps' => [21.5481200, 39.1764500],
                ],
                [
                    'title' => 'توصيل طرد سريع — حي النرجس (سائق مستقل)',
                    'customer' => $customers[2],
                    'driver' => $independentDrivers[0],
                    'area_id' => $riyadhNorth->id,
                    'service_type' => 'deliverItem',
                    'status' => 'delivered',
                    'purchases' => 0.00,
                    'delivery' => 32.00,
                    'commission' => 6.40,
                    'reconciliation' => 'matched',
                    'diff' => 0.00,
                    'hours_ago' => 5,
                ],
                [
                    'title' => 'توصيل أدوية — صيدلية النهدي (فرق مطابقة مشتريات)',
                    'customer' => $customers[3],
                    'driver' => $independentDrivers[1],
                    'area_id' => $riyadhNorth->id,
                    'service_type' => 'storeOrder',
                    'status' => 'delivered',
                    'purchases' => 160.00,
                    'delivery' => 22.00,
                    'commission' => 4.40,
                    'reconciliation' => 'discrepancy',
                    'diff' => 15.00,
                    'hours_ago' => 2,
                ],
                [
                    'title' => 'مشوار خاص واستلام مستندات (قيد التنفيذ — تتبع حي)',
                    'customer' => $customers[4],
                    'driver' => $independentDrivers[1],
                    'area_id' => $riyadhNorth->id,
                    'service_type' => 'deliverItem',
                    'status' => 'onTheWay',
                    'purchases' => 0.00,
                    'delivery' => 45.00,
                    'commission' => 9.00,
                    'reconciliation' => 'pending',
                    'diff' => 0.00,
                    'hours_ago' => 0,
                    'live_gps' => [24.7791500, 46.7329100],
                ],
                [
                    'title' => 'طلب مطعم بانتظار عروض السائقين',
                    'customer' => $customers[0],
                    'driver' => null,
                    'area_id' => $riyadhNorth->id,
                    'service_type' => 'storeOrder',
                    'status' => 'waitingOffers',
                    'purchases' => 55.00,
                    'delivery' => 15.00,
                    'commission' => 0.00,
                    'reconciliation' => 'pending',
                    'diff' => 0.00,
                    'hours_ago' => 0,
                ],
                [
                    'title' => 'طلب ملغى من العميل قبل الاستلام',
                    'customer' => $customers[2],
                    'driver' => $companyDrivers[0],
                    'area_id' => $riyadhNorth->id,
                    'service_type' => 'storeOrder',
                    'status' => 'cancelled',
                    'purchases' => 0.00,
                    'delivery' => 20.00,
                    'commission' => 0.00,
                    'reconciliation' => 'matched',
                    'diff' => 0.00,
                    'hours_ago' => 6,
                ],
            ];

            $createdOrders = [];
            foreach ($ordersSpec as $spec) {
                $existing = Order::query()->where('title', $spec['title'])->first();
                if ($existing) {
                    $createdOrders[] = $existing;
                    continue;
                }

                $createdAt = now()->subHours($spec['hours_ago']);
                $isCancelled = $spec['status'] === 'cancelled';
                $totalPaid = $isCancelled ? 0.00 : ($spec['purchases'] + $spec['delivery']);

                $order = Order::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'customer_user_id' => $spec['customer']->id,
                    'service_type' => $spec['service_type'],
                    'service_area_id' => $spec['area_id'],
                    'status' => $spec['status'],
                    'title' => $spec['title'],
                    'price_sar' => $spec['delivery'],
                    'purchases_amount_sar' => $spec['purchases'],
                    'delivery_fee_sar' => $spec['delivery'],
                    'discount_sar' => 0.00,
                    'tax_sar' => $isCancelled ? 0.00 : round($spec['delivery'] * 0.15, 2),
                    'platform_commission_sar' => $spec['commission'],
                    'total_paid_sar' => $totalPaid,
                    'payment_status' => $isCancelled ? 'unpaid' : 'paid',
                    'payment_method' => 'mada',
                    'is_disputed' => $spec['reconciliation'] === 'discrepancy',
                    'reconciliation_status' => $spec['reconciliation'],
                    'reconciliation_diff_sar' => $spec['diff'],
                    'pickup_address' => 'طريق الملك فهد، الرياض',
                    'pickup_lat' => 24.7136000,
                    'pickup_lng' => 46.6753000,
                    'delivery_address' => 'حي الياسمين، الرياض',
                    'delivery_lat' => 24.8211000,
                    'delivery_lng' => 46.6418000,
                    'status_changed_at' => $createdAt,
                    'completed_at' => $spec['status'] === 'delivered' ? $createdAt->copy()->addMinutes(35) : null,
                    'cancelled_at' => $spec['status'] === 'cancelled' ? $createdAt->copy()->addMinutes(5) : null,
                    'cancel_reason' => $spec['status'] === 'cancelled' ? 'تغيير خطة العميل' : null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                if ($spec['driver'] !== null) {
                    $captainProfile = Captain::query()->find($spec['driver']->id);
                    $offer = Offer::query()->create([
                        'order_id' => $order->id,
                        'captain_user_id' => $spec['driver']->id,
                        'price_sar' => $spec['delivery'],
                        'eta_minutes' => 15,
                        'distance_km' => 4.2,
                        'rating_snapshot' => $captainProfile?->rating_avg ?? 4.85,
                        'trips_count_snapshot' => $captainProfile?->trips_count ?? 10,
                        'courier_name_snapshot' => $captainProfile?->full_name ?? 'سائق زهاب',
                        'is_lowest_price' => true,
                        'status' => 'accepted',
                    ]);

                    $assignmentStatus = match ($spec['status']) {
                        'delivered' => 'completed',
                        'cancelled' => 'cancelled',
                        default => 'active',
                    };
                    Assignment::query()->create([
                        'order_id' => $order->id,
                        'offer_id' => $offer->id,
                        'captain_user_id' => $spec['driver']->id,
                        'status' => $assignmentStatus,
                        'slot_key' => $assignmentStatus === 'active' ? "active:{$spec['driver']->id}" : null,
                        'assigned_at' => $createdAt->copy()->addMinutes(2),
                        'completed_at' => $spec['status'] === 'delivered' ? $createdAt->copy()->addMinutes(35) : null,
                    ]);

                    if (! empty($spec['live_gps'])) {
                        OrderLocation::query()->create([
                            'order_id' => $order->id,
                            'captain_user_id' => $spec['driver']->id,
                            'lat' => $spec['live_gps'][0],
                            'lng' => $spec['live_gps'][1],
                            'is_current' => true,
                            'recorded_at' => now()->subMinutes(2),
                            'created_at' => now()->subMinutes(2),
                        ]);
                    }
                }

                $createdOrders[] = $order;
            }

            // 7. Financial Ledger Transactions (Immutable)
            if (FinancialTransaction::query()->count() === 0 && count($createdOrders) >= 3) {
                FinancialTransaction::query()->create([
                    'reference_code' => 'TXN-DEMO-DELIVERY-01',
                    'idempotency_key' => 'demo-txn-delivery-01',
                    'category' => 'delivery_fee',
                    'account_scope' => 'platform',
                    'direction' => 'credit',
                    'amount_sar' => 32.00,
                    'currency' => 'SAR',
                    'order_id' => $createdOrders[2]->id,
                    'user_id' => $customers[2]->id,
                    'captain_user_id' => $independentDrivers[0]->id,
                    'description' => 'رسوم توصيل طلب طرد سريع',
                    'created_by_admin_id' => $admin?->id,
                    'posted_at' => now()->subHours(5),
                    'created_at' => now()->subHours(5),
                ]);

                FinancialTransaction::query()->create([
                    'reference_code' => 'TXN-DEMO-COMM-01',
                    'idempotency_key' => 'demo-txn-comm-01',
                    'category' => 'platform_commission',
                    'account_scope' => 'platform',
                    'direction' => 'credit',
                    'amount_sar' => 6.40,
                    'currency' => 'SAR',
                    'order_id' => $createdOrders[2]->id,
                    'captain_user_id' => $independentDrivers[0]->id,
                    'description' => 'عمولة منصة زهاب من سائق مستقل',
                    'created_by_admin_id' => $admin?->id,
                    'posted_at' => now()->subHours(5),
                    'created_at' => now()->subHours(5),
                ]);

                FinancialTransaction::query()->create([
                    'reference_code' => 'TXN-DEMO-PURCH-01',
                    'idempotency_key' => 'demo-txn-purch-01',
                    'category' => 'purchases_escrow',
                    'account_scope' => 'escrow',
                    'direction' => 'credit',
                    'amount_sar' => 85.00,
                    'currency' => 'SAR',
                    'order_id' => $createdOrders[0]->id,
                    'user_id' => $customers[0]->id,
                    'description' => 'عهدة مشتريات (منفصلة عن إيرادات المنصة)',
                    'created_by_admin_id' => $admin?->id,
                    'posted_at' => now()->subHours(3),
                    'created_at' => now()->subHours(3),
                ]);
            }

            // 8. Withdrawal Request (Pending — triggers Admin Alert!)
            Withdrawal::query()->firstOrCreate(
                ['captain_user_id' => $independentDrivers[0]->id, 'status' => 'requested'],
                [
                    'bank_account_id' => $indepBankAccounts[0]->id,
                    'amount_sar' => 350.00,
                ]
            );

            // 9. Pending Refund Request (triggers Admin Alert!)
            if (isset($createdOrders[3])) {
                Refund::query()->firstOrCreate(
                    ['order_id' => $createdOrders[3]->id, 'status' => 'pending'],
                    [
                        'customer_user_id' => $customers[3]->id,
                        'amount_sar' => 15.00,
                        'reason' => 'تعويض فرق قيمة فاتورة الصيدلية عن المبلغ المسجل',
                        'destination' => 'wallet',
                        'requested_by_admin_id' => $admin?->id,
                    ]
                );
            }

            // 10. Rewards & Deductions (Pending Reward triggers Admin Alert!)
            DriverReward::query()->firstOrCreate(
                ['idempotency_key' => 'DEMO-RWD-001'],
                [
                    'captain_user_id' => $companyDrivers[0]->id,
                    'driver_type_snapshot' => Captain::TYPE_COMPANY,
                    'category' => 'performance_bonus',
                    'calc_type' => 'fixed',
                    'amount_sar' => 150.00,
                    'reason' => 'مكافأة التزام كامل بالمواعيد وتقييم 4.92 خلال الأسبوع',
                    'due_date' => now()->addDays(3)->toDateString(),
                    'approval_status' => 'pending',
                    'posting_status' => 'unposted',
                    'created_by_admin_id' => $admin?->id,
                ]
            );

            DriverDeduction::query()->firstOrCreate(
                ['idempotency_key' => 'DEMO-DED-001'],
                [
                    'captain_user_id' => $independentDrivers[1]->id,
                    'driver_type_snapshot' => Captain::TYPE_INDEPENDENT,
                    'category' => 'late_delivery',
                    'amount_sar' => 20.00,
                    'reason' => 'تأخر غير مبرر عن موعد التسليم المحدد',
                    'approval_status' => 'approved',
                    'posting_status' => 'posted',
                    'created_by_admin_id' => $admin?->id,
                    'approved_by_admin_id' => $admin?->id,
                    'approved_at' => now()->subHours(4),
                ]
            );

            // 11. Support Ticket & Escalated Dispute (triggers Admin Alerts!)
            $ticket = SupportTicket::query()->firstOrCreate(
                ['subject' => 'استفسار حول فرق فاتورة مشتريات الصيدلية'],
                [
                    'source' => 'customer_app',
                    'issue_type' => 'billing',
                    'opener_user_id' => $customers[3]->id,
                    'order_id' => $createdOrders[3]->id ?? null,
                    'status' => 'open',
                    'priority' => 'urgent',
                    'disputed_amount_sar' => 15.00,
                ]
            );

            if ($ticket->messages()->count() === 0) {
                SupportMessage::query()->create([
                    'ticket_id' => $ticket->id,
                    'author_actor' => 'customer',
                    'author_id' => $customers[3]->id,
                    'body' => 'مرحباً، الفاتورة المرفقة من الصيدلية بقيمة 145 ر.س بينما تم خصم 160 ر.س، أرجو المراجعة.',
                    'created_at' => now()->subHour(),
                ]);
            }

            Dispute::query()->firstOrCreate(
                ['ticket_id' => $ticket->id],
                [
                    'order_id' => $createdOrders[3]->id ?? null,
                    'complainant_type' => 'customer',
                    'complainant_user_id' => $customers[3]->id,
                    'issue_type' => 'purchase_discrepancy',
                    'priority' => 'urgent',
                    'status' => 'escalated',
                    'disputed_amount_sar' => 15.00,
                    'description' => 'شكوى عميل بوجود فرق 15 ر.س بين قيمة الفاتورة الفعلية والمبلغ المخصوم.',
                    'escalated_at' => now()->subMinutes(45),
                ]
            );

            // 12. Coupons & Driver Subscription Plan
            Coupon::query()->firstOrCreate(
                ['code' => 'ZAHAB20'],
                [
                    'name_ar' => 'خصم ترحيبي 20% على التوصيل',
                    'discount_type' => 'percent',
                    'discount_value' => 20.00,
                    'max_discount_sar' => 25.00,
                    'min_order_sar' => 30.00,
                    'max_uses' => 500,
                    'max_uses_per_customer' => 3,
                    'used_count' => 14,
                    'service_area_id' => $riyadhNorth->id,
                    'active' => true,
                    'starts_at' => now()->subWeek(),
                    'ends_at' => now()->addMonths(2),
                ]
            );

            $plan = SubscriptionPlan::query()->firstOrCreate(
                ['code' => 'IND-PRO-MONTHLY'],
                [
                    'name_ar' => 'باقة الكابتن المستقل الشهرية',
                    'name_en' => 'Independent Captain Monthly Pro',
                    'driver_type' => Captain::TYPE_INDEPENDENT,
                    'price_sar' => 199.00,
                    'duration_days' => 30,
                    'features_json' => ['عمولة مخفضة بنسبة 5%', 'أولوية استلام الطلبات'],
                    'is_active' => true,
                ]
            );

            DriverSubscription::query()->firstOrCreate(
                ['captain_user_id' => $independentDrivers[0]->id, 'plan_id' => $plan->id],
                [
                    'status' => 'active',
                    'price_paid_sar' => 199.00,
                    'starts_at' => now()->subDays(10),
                    'ends_at' => now()->addDays(20),
                    'auto_renew' => true,
                    'created_by_admin_id' => $admin?->id,
                ]
            );

            // 13. Rating
            if (isset($createdOrders[0])) {
                Rating::query()->firstOrCreate(
                    ['order_id' => $createdOrders[0]->id, 'direction' => 'customer_to_captain'],
                    [
                        'stars' => 5,
                        'comment' => 'توصيل سريع جداً وتعامل راقي من سائق زهاب.',
                    ]
                );
            }
        });
    }
}
