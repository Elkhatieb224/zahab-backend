<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // General
            'platform.name_ar' => ['group' => 'general', 'label_ar' => 'اسم المنصة (عربي)', 'label_en' => 'Platform Name (AR)', 'value' => ['value' => 'زهاب'], 'secret' => false],
            'platform.name_en' => ['group' => 'general', 'label_ar' => 'اسم المنصة (إنجليزي)', 'label_en' => 'Platform Name (EN)', 'value' => ['value' => 'Zahab'], 'secret' => false],
            'platform.logo_url' => ['group' => 'general', 'label_ar' => 'رابط الشعار', 'label_en' => 'Logo URL', 'value' => ['value' => '/images/admin/logo-full.svg'], 'secret' => false],
            'platform.currency' => ['group' => 'general', 'label_ar' => 'العملة الافتراضية', 'label_en' => 'Default Currency', 'value' => ['value' => 'SAR'], 'secret' => false],
            'platform.default_locale' => ['group' => 'general', 'label_ar' => 'اللغة الافتراضية', 'label_en' => 'Default Locale', 'value' => ['value' => 'ar'], 'secret' => false],
            'platform.timezone' => ['group' => 'general', 'label_ar' => 'المنطقة الزمنية', 'label_en' => 'Timezone', 'value' => ['value' => 'Asia/Riyadh'], 'secret' => false],
            'platform.maintenance_mode' => ['group' => 'general', 'label_ar' => 'وضع الصيانة', 'label_en' => 'Maintenance Mode', 'value' => ['value' => false], 'secret' => false],

            // Contact & Support
            'contact.support_email' => ['group' => 'contact', 'label_ar' => 'بريد الدعم الفني', 'label_en' => 'Support Email', 'value' => ['value' => 'support@zahab.sa'], 'secret' => false],
            'contact.support_phone' => ['group' => 'contact', 'label_ar' => 'رقم الدعم الفني', 'label_en' => 'Support Phone', 'value' => ['value' => ''], 'secret' => false],
            'contact.working_hours' => ['group' => 'contact', 'label_ar' => 'أوقات العمل', 'label_en' => 'Working Hours', 'value' => ['value' => '08:00 - 23:59'], 'secret' => false],

            // Orders & Delivery
            'offer_window_minutes' => ['group' => 'orders', 'label_ar' => 'مدة نافذة العروض (دقائق)', 'label_en' => 'Offer Window (Minutes)', 'value' => 15, 'secret' => false],
            'orders.stale_location_minutes' => ['group' => 'orders', 'label_ar' => 'تنبيه توقف الموقع بعد (دقائق)', 'label_en' => 'Stale Location Alert (Min)', 'value' => ['value' => 10], 'secret' => false],
            'orders.min_value_sar' => ['group' => 'orders', 'label_ar' => 'الحد الأدنى لقيمة الطلب (ر.س)', 'label_en' => 'Min Order Value (SAR)', 'value' => ['value' => 0], 'secret' => false],
            'orders.max_value_sar' => ['group' => 'orders', 'label_ar' => 'الحد الأقصى لقيمة الطلب (ر.س)', 'label_en' => 'Max Order Value (SAR)', 'value' => ['value' => 5000], 'secret' => false],
            'services.storeOrder.enabled' => ['group' => 'orders', 'label_ar' => 'تفعيل: اطلب من محل', 'label_en' => 'Enable: Store Order', 'value' => true, 'secret' => false],
            'services.deliverItem.enabled' => ['group' => 'orders', 'label_ar' => 'تفعيل: وصّل غرض', 'label_en' => 'Enable: Deliver Item', 'value' => true, 'secret' => false],
            'services.gasWater.enabled' => ['group' => 'orders', 'label_ar' => 'تفعيل: الغاز والمياه', 'label_en' => 'Enable: Gas & Water', 'value' => true, 'secret' => false],
            'services.carPeople.enabled' => ['group' => 'orders', 'label_ar' => 'تفعيل: نقل أفراد', 'label_en' => 'Enable: Car People', 'value' => true, 'secret' => false],
            'services.carGoods.enabled' => ['group' => 'orders', 'label_ar' => 'تفعيل: نقل أغراض', 'label_en' => 'Enable: Car Goods', 'value' => true, 'secret' => false],
            'services.carRental.enabled' => ['group' => 'orders', 'label_ar' => 'تفعيل: تأجير سيارة', 'label_en' => 'Enable: Car Rental', 'value' => false, 'secret' => false],

            // Finance, Pricing & Tax
            'commission.rule' => ['group' => 'finance', 'label_ar' => 'قاعدة عمولة المنصة', 'label_en' => 'Platform Commission Rule', 'value' => null, 'secret' => false],
            'tax.enabled' => ['group' => 'finance', 'label_ar' => 'تفعيل الضريبة (VAT)', 'label_en' => 'Enable VAT', 'value' => ['value' => false], 'secret' => false],
            'tax.rate_percent' => ['group' => 'finance', 'label_ar' => 'نسبة الضريبة (%)', 'label_en' => 'VAT Rate (%)', 'value' => ['value' => 15], 'secret' => false],
            'wallet.max_single_adjustment_sar' => ['group' => 'finance', 'label_ar' => 'الحد الأقصى لتعديل المحفظة (ر.س)', 'label_en' => 'Max Wallet Adjustment (SAR)', 'value' => ['value' => 2000], 'secret' => false],
            'min_withdrawal_sar' => ['group' => 'finance', 'label_ar' => 'الحد الأدنى للسحب (ر.س)', 'label_en' => 'Min Withdrawal (SAR)', 'value' => ['value' => 0], 'secret' => false],
            'payment.stub_only' => ['group' => 'payments', 'label_ar' => 'وضع الدفع التجريبي (Stub)', 'label_en' => 'Payment Stub Mode', 'value' => true, 'secret' => false],
            'payment.gateway_provider' => ['group' => 'payments', 'label_ar' => 'مزود بوابة الدفع', 'label_en' => 'Payment Gateway Provider', 'value' => ['value' => 'none'], 'secret' => false],
            'payment.gateway_secret_key' => ['group' => 'payments', 'label_ar' => 'مفتاح بوابة الدفع السري', 'label_en' => 'Payment Gateway Secret Key', 'value' => ['configured' => false], 'secret' => true],
            'gas.large_sar' => ['group' => 'finance', 'label_ar' => 'سعر أسطوانة الغاز الكبيرة', 'label_en' => 'Large Gas Cylinder Price', 'value' => null, 'secret' => false],

            // Maps & Firebase (secrets encrypted!)
            'maps.google_api_key' => ['group' => 'integrations', 'label_ar' => 'مفتاح Google Maps API', 'label_en' => 'Google Maps API Key', 'value' => ['configured' => false], 'secret' => true],
            'firebase.project_id' => ['group' => 'integrations', 'label_ar' => 'معرّف مشروع Firebase', 'label_en' => 'Firebase Project ID', 'value' => ['value' => ''], 'secret' => false],
            'firebase.database_url' => ['group' => 'integrations', 'label_ar' => 'رابط Firebase Realtime DB', 'label_en' => 'Firebase Realtime DB URL', 'value' => ['value' => ''], 'secret' => false],
            'firebase.server_key' => ['group' => 'integrations', 'label_ar' => 'مفتاح Firebase السري', 'label_en' => 'Firebase Server Key', 'value' => ['configured' => false], 'secret' => true],

            // Security & Quality
            'otp.ttl_seconds' => ['group' => 'security', 'label_ar' => 'صلاحية رمز التحقق (ثانية)', 'label_en' => 'OTP TTL (Seconds)', 'value' => 300, 'secret' => false],
            'otp.max_attempts' => ['group' => 'security', 'label_ar' => 'أقصى محاولات للتحقق', 'label_en' => 'OTP Max Attempts', 'value' => 5, 'secret' => false],
            'security.max_login_attempts' => ['group' => 'security', 'label_ar' => 'أقصى محاولات دخول قبل القفل', 'label_en' => 'Max Login Attempts', 'value' => ['value' => 5], 'secret' => false],
            'quality.low_rating_threshold' => ['group' => 'quality', 'label_ar' => 'عتبة التقييم المنخفض (نجوم)', 'label_en' => 'Low Rating Threshold (Stars)', 'value' => ['value' => 3], 'secret' => false],
        ];

        foreach ($settings as $key => $meta) {
            Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'group' => $meta['group'],
                    'label_ar' => $meta['label_ar'],
                    'label_en' => $meta['label_en'],
                    'value_json' => $meta['value'],
                    'is_secret' => $meta['secret'],
                    'updated_at' => now(),
                ]
            );
        }
    }
}
