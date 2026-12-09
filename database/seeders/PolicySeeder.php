<?php

namespace Database\Seeders;

use App\Models\Policy;
use App\Models\PolicyVersion;
use Illuminate\Database\Seeder;

class PolicySeeder extends Seeder
{
    public function run(): void
    {
        $policies = [
            [
                'code' => 'customer_terms',
                'title_ar' => 'شروط استخدام العميل',
                'title_en' => 'Customer Terms of Use',
                'audience' => 'customer',
                'requires_acceptance' => true,
                'rules' => ['require_phone_verification' => true],
                'content_ar' => 'تنظم هذه الوثيقة استخدام العميل لمنصة زهاب وطلب خدمات التوصيل والشراء.',
                'content_en' => 'This document governs customer use of Zahab delivery and purchasing services.',
            ],
            [
                'code' => 'independent_driver_agreement',
                'title_ar' => 'اتفاقية السائق المستقل',
                'title_en' => 'Independent Driver Agreement',
                'audience' => 'independent_driver',
                'requires_acceptance' => true,
                'rules' => ['auto_accrue_per_order' => true, 'require_verified_iban_for_withdrawal' => true],
                'content_ar' => 'تحدد هذه الاتفاقية علاقة السائق المستقل بالمنصة وآلية احتساب العمولات والمستحقات والسحب.',
                'content_en' => 'Governs independent drivers, commission calculations, dues, and payouts.',
            ],
            [
                'code' => 'company_driver_policy',
                'title_ar' => 'سياسة السائقين التابعين للشركة',
                'title_en' => 'Company Drivers Policy',
                'audience' => 'company_driver',
                'requires_acceptance' => true,
                'rules' => ['auto_accrue_per_order' => false, 'require_approved_compensation_plan' => true],
                'content_ar' => 'لا يُحتسب أجر تلقائي لكل طلب لسائقي زهاب التابعين للشركة؛ تُصرف مستحقاتهم وفق العقد المعتمد (راتب شهري، ورديات، ساعات، أو تسوية معتمدة).',
                'content_en' => 'Company drivers do NOT receive automatic per-order earnings; compensation follows approved contracts/plans.',
            ],
            [
                'code' => 'privacy_policy',
                'title_ar' => 'سياسة الخصوصية',
                'title_en' => 'Privacy Policy',
                'audience' => 'all',
                'requires_acceptance' => true,
                'rules' => ['mask_phone_in_lists' => true, 'retain_financial_records_years' => 5],
                'content_ar' => 'توضح سياسة الخصوصية كيفية جمع البيانات وحمايتها وتشفير البيانات الحساسة.',
                'content_en' => 'Describes data collection, protection, masking, and encryption practices.',
            ],
            [
                'code' => 'cancellation_policy',
                'title_ar' => 'سياسة إلغاء الطلب',
                'title_en' => 'Order Cancellation Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['customer_allowed_statuses' => ['waitingOffers', 'offerSelected'], 'admin_override_requires_reason' => true],
                'content_ar' => 'يُسمح للعميل بإلغاء الطلب قبل الاستلام فقط. بعد الاستلام يتم الإلغاء بتدخل إداري موثق.',
                'content_en' => 'Customers may cancel before pickup only; post-pickup cancellation requires audited admin action.',
            ],
            [
                'code' => 'refund_policy',
                'title_ar' => 'سياسة الاسترداد',
                'title_en' => 'Refund Policy',
                'audience' => 'customer',
                'requires_acceptance' => false,
                'rules' => ['require_approval' => true, 'allow_wallet_destination' => true],
                'content_ar' => 'تتم مراجعة واعتماد جميع عمليات الاسترداد الكلي والجزئي وتوثيقها في الدفتر المالي.',
                'content_en' => 'All full and partial refunds require review, approval, and immutable ledger recording.',
            ],
            [
                'code' => 'payment_policy',
                'title_ar' => 'سياسة الدفع الإلكتروني',
                'title_en' => 'Electronic Payment Policy',
                'audience' => 'customer',
                'requires_acceptance' => false,
                'rules' => ['allowed_methods' => ['applePay', 'mada', 'card'], 'wallet_order_debit_enabled' => false],
                'content_ar' => 'تحدد وسائل الدفع الإلكتروني المعتمدة وحماية المعاملات ومنع تكرار التحصيل.',
                'content_en' => 'Defines approved electronic payment methods and idempotent capture rules.',
            ],
            [
                'code' => 'delivery_pricing_policy',
                'title_ar' => 'سياسة احتساب رسوم التوصيل',
                'title_en' => 'Delivery Pricing Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['freeze_pricing_snapshot_on_order' => true, 'never_alter_historical_orders' => true],
                'content_ar' => 'تُحسب رسوم التوصيل حسب قواعد التسعير الفعّالة وقت إنشاء الطلب ولا تؤثر التعديلات اللاحقة على الطلبات السابقة.',
                'content_en' => 'Delivery fees follow active pricing rules at order creation; future price changes never alter historical orders.',
            ],
            [
                'code' => 'purchases_invoices_policy',
                'title_ar' => 'سياسة المشتريات والفواتير',
                'title_en' => 'Purchases & Invoices Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['separate_purchases_from_revenue' => true, 'max_discrepancy_sar' => 5.00],
                'content_ar' => 'تُفصل قيمة المشتريات تماماً عن رسوم التوصيل وإيرادات المنصة وتُطابق مع الإيصالات والدفع الإلكتروني.',
                'content_en' => 'Customer purchase amounts are strictly separated from delivery fees and platform revenue and reconciled against receipts.',
            ],
            [
                'code' => 'rewards_deductions_policy',
                'title_ar' => 'سياسة المكافآت والخصومات',
                'title_en' => 'Rewards & Deductions Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['require_approval_before_posting' => true, 'cancel_via_reversal_only' => true],
                'content_ar' => 'تُطبّق المكافآت والخصومات على جميع السائقين بحركات مالية مستقلة ويتم الإلغاء عبر قيد عكسي موثق فقط.',
                'content_en' => 'Rewards and deductions apply to all drivers as immutable ledger entries; cancellation is strictly via reversal.',
            ],
            [
                'code' => 'driver_rating_policy',
                'title_ar' => 'سياسة تقييم السائقين',
                'title_en' => 'Driver Rating Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['scale_min' => 1, 'scale_max' => 5, 'allow_moderation' => true],
                'content_ar' => 'توضح آلية التقييم ومعالجة التقييمات المسيئة والاعتراضات ومؤشرات الجودة.',
                'content_en' => 'Defines rating scale, abusive review moderation, appeals, and quality metrics.',
            ],
            [
                'code' => 'disputes_policy',
                'title_ar' => 'سياسة الشكاوى والنزاعات',
                'title_en' => 'Complaints & Disputes Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['require_decision_reason_on_close' => true, 'allow_escalation' => true],
                'content_ar' => 'تحدد مسار معالجة الشكاوى والنزاعات المالية والتصعيد وتوثيق القرار النهائي.',
                'content_en' => 'Governs complaint handling, financial disputes, escalation, and documented resolution.',
            ],
            [
                'code' => 'subscriptions_policy',
                'title_ar' => 'سياسة الاشتراكات',
                'title_en' => 'Driver Subscriptions Policy',
                'audience' => 'independent_driver',
                'requires_acceptance' => false,
                'rules' => ['enabled_for_independent' => true, 'enabled_for_company' => false, 'mandatory' => false],
                'content_ar' => 'الاشتراكات اختيارية ولا تُفرض على أي فئة من السائقين إلا وفق السياسة المعتمدة.',
                'content_en' => 'Subscriptions are optional and never forced on any driver type unless explicitly mandated by approved policy.',
            ],
            [
                'code' => 'coupons_policy',
                'title_ar' => 'سياسة الكوبونات',
                'title_en' => 'Coupons Policy',
                'audience' => 'customer',
                'requires_acceptance' => false,
                'rules' => ['allow_stacking' => false, 'max_discount_enforced' => true],
                'content_ar' => 'تنظم شروط استخدام كوبونات الخصم وحدودها ومناطق تغطيتها.',
                'content_en' => 'Regulates coupon eligibility, caps, usage limits, and area targeting.',
            ],
            [
                'code' => 'misuse_policy',
                'title_ar' => 'سياسة الاستخدام المخالف',
                'title_en' => 'Misuse & Abuse Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['record_violations' => true],
                'content_ar' => 'تحدد المخالفات التشغيلية وسوء الاستخدام والإجراءات التصحيحية المترتبة عليها.',
                'content_en' => 'Defines operational misuse, fraud indicators, and corrective enforcement.',
            ],
            [
                'code' => 'account_suspension_policy',
                'title_ar' => 'سياسة تعليق الحسابات وحظرها',
                'title_en' => 'Account Suspension & Ban Policy',
                'audience' => 'all',
                'requires_acceptance' => false,
                'rules' => ['require_reason' => true, 'revoke_active_tokens' => true],
                'content_ar' => 'يشترط توثيق سبب الحظر أو التعليق وإبطال الجلسات والرموز النشطة فور التنفيذ.',
                'content_en' => 'Requires documented reason for suspension/ban and immediate token revocation.',
            ],
        ];

        foreach ($policies as $item) {
            $policy = Policy::query()->firstOrCreate(
                ['code' => $item['code']],
                [
                    'title_ar' => $item['title_ar'],
                    'title_en' => $item['title_en'],
                    'audience' => $item['audience'],
                    'is_active' => true,
                    'requires_acceptance' => $item['requires_acceptance'],
                    'rules_json' => $item['rules'],
                ]
            );

            if (! $policy->current_version_id) {
                $version = PolicyVersion::query()->firstOrCreate(
                    ['policy_id' => $policy->id, 'version_number' => 1],
                    [
                        'content_ar' => $item['content_ar'],
                        'content_en' => $item['content_en'],
                        'rules_json' => $item['rules'],
                        'effective_from' => now(),
                        'changelog' => 'الإصدار الأولي المعتمد للنظام',
                        'status' => 'published',
                        'published_at' => now(),
                    ]
                );

                $policy->update(['current_version_id' => $version->id]);
            }
        }
    }
}
