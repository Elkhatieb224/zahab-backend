<?php

namespace App\Services\Dispatch;

use App\Models\Setting;

/**
 * Search and tracking settings, edited by the admin and stored in the settings table.
 *
 * The defaults below only fill the table on install, or stand in for a missing row.
 */
class DispatchSettings
{
    /** key => [group, Arabic label, English label, default, min, max] */
    public const DEFINITIONS = [
        'dispatch.initial_radius_km' => ['dispatch', 'مسافة البحث الابتدائية (كم)', 'Initial Search Radius (km)', 10, 1, 500],
        'dispatch.max_radius_km' => ['dispatch', 'أقصى مسافة للبحث (كم)', 'Max Search Radius (km)', 30, 1, 500],
        'dispatch.radius_step_km' => ['dispatch', 'مقدار زيادة نطاق البحث (كم)', 'Radius Step (km)', 5, 1, 500],
        'dispatch.stage_seconds' => ['dispatch', 'مدة الانتظار بين مراحل التوسع (ثانية)', 'Stage Wait (Seconds)', 60, 15, 3600],
        'offer_window_minutes' => ['dispatch', 'إجمالي مدة البحث عن العروض (دقائق)', 'Total Search Time (Minutes)', 15, 1, 1440],
        'dispatch.expansion_enabled' => ['dispatch', 'تشغيل التوسع الجغرافي', 'Enable Radius Expansion', true, null, null],
        'dispatch.location_ttl_available_minutes' => ['dispatch', 'صلاحية موقع السائق أثناء التوفر (دقائق)', 'Location Validity While Available (Min)', 30, 1, 1440],
        'dispatch.location_ttl_trip_minutes' => ['dispatch', 'صلاحية موقع السائق أثناء الرحلة (دقائق)', 'Location Validity On Trip (Min)', 5, 1, 1440],
        'tracking.min_interval_seconds' => ['tracking', 'أقل فاصل بين تحديثات الموقع (ثانية)', 'Min Location Interval (Seconds)', 15, 5, 600],
        'tracking.max_interval_seconds' => ['tracking', 'أقصى فاصل بين تحديثات الموقع أثناء الرحلة (ثانية)', 'Max Trip Location Interval (Seconds)', 120, 15, 3600],
        'tracking.min_distance_m' => ['tracking', 'أقل مسافة تستدعي تحديث الموقع (متر)', 'Min Distance For Update (m)', 100, 10, 5000],
        'tracking.fast_speed_kmh' => ['tracking', 'السرعة التي تعتبر حركة سريعة (كم/س)', 'Fast Movement Speed (km/h)', 50, 5, 200],
        'tracking.idle_interval_minutes' => ['tracking', 'فاصل تحديث الموقع أثناء التوفر (دقائق)', 'Available Location Interval (Minutes)', 5, 1, 720],
    ];

    /**
     * @return array<string, int|bool>
     */
    public function all(): array
    {
        $rows = Setting::query()->whereIn('key', array_keys(self::DEFINITIONS))->get()->keyBy('key');
        $values = [];

        foreach (self::DEFINITIONS as $key => $definition) {
            $json = $rows->get($key)?->value_json;
            $raw = is_array($json) && array_key_exists('value', $json) ? $json['value'] : $json;
            $values[$key] = $this->clean($raw, $definition);
        }

        // Rows can be edited outside the form, so the relations are enforced here as well.
        $values['dispatch.max_radius_km'] = max($values['dispatch.max_radius_km'], $values['dispatch.initial_radius_km']);
        $values['tracking.max_interval_seconds'] = max($values['tracking.max_interval_seconds'], $values['tracking.min_interval_seconds']);

        return $values;
    }

    /**
     * When the driver app sends its location.
     *
     * @return array<string, int>
     */
    public function trackingPolicy(): array
    {
        $values = $this->all();

        return [
            'min_interval_seconds' => $values['tracking.min_interval_seconds'],
            'max_interval_seconds' => $values['tracking.max_interval_seconds'],
            'min_distance_m' => $values['tracking.min_distance_m'],
            'fast_speed_kmh' => $values['tracking.fast_speed_kmh'],
            'idle_interval_seconds' => $values['tracking.idle_interval_minutes'] * 60,
        ];
    }

    /**
     * Checks submitted values together with the saved ones, because some limits depend on each other.
     *
     * @param  array<string, mixed>  $submitted
     * @return array<string, string>
     */
    public function errors(array $submitted): array
    {
        $submitted = array_intersect_key($submitted, self::DEFINITIONS);
        if ($submitted === []) {
            return [];
        }

        $errors = [];
        $values = $this->all();

        foreach ($submitted as $key => $value) {
            [, $label, , $default, $min, $max] = self::DEFINITIONS[$key];
            if (is_bool($default)) {
                continue;
            }
            $number = filter_var($value, FILTER_VALIDATE_INT);
            if ($number === false || $number < $min || $number > $max) {
                $errors[$key] = "{$label}: القيمة يجب أن تكون رقمًا صحيحًا بين {$min} و{$max}.";

                continue;
            }
            $values[$key] = $number;
        }

        if ($errors !== []) {
            return $errors;
        }

        if ($values['dispatch.max_radius_km'] < $values['dispatch.initial_radius_km']) {
            $errors['dispatch.max_radius_km'] = 'أقصى مسافة للبحث يجب ألا تقل عن المسافة الابتدائية.';
        }
        if ($values['dispatch.stage_seconds'] > $values['offer_window_minutes'] * 60) {
            $errors['dispatch.stage_seconds'] = 'مدة الانتظار بين المراحل يجب ألا تزيد عن إجمالي مدة البحث.';
        }
        if ($values['tracking.max_interval_seconds'] < $values['tracking.min_interval_seconds']) {
            $errors['tracking.max_interval_seconds'] = 'أقصى فاصل لتحديث الموقع يجب ألا يقل عن أقل فاصل.';
        }
        // A driver who sends on time must never look out of date.
        if ($values['dispatch.location_ttl_trip_minutes'] * 60 <= $values['tracking.max_interval_seconds']) {
            $errors['dispatch.location_ttl_trip_minutes'] = 'صلاحية الموقع أثناء الرحلة يجب أن تزيد عن أقصى فاصل لتحديث الموقع.';
        }
        if ($values['dispatch.location_ttl_available_minutes'] <= $values['tracking.idle_interval_minutes']) {
            $errors['dispatch.location_ttl_available_minutes'] = 'صلاحية الموقع أثناء التوفر يجب أن تزيد عن فاصل التحديث أثناء التوفر.';
        }

        return $errors;
    }

    /**
     * Adds the missing rows and keeps every value the admin already saved.
     */
    public static function install(): void
    {
        foreach (self::DEFINITIONS as $key => [$group, $labelAr, $labelEn, $default]) {
            $setting = Setting::query()->firstOrNew(['key' => $key]);
            $setting->fill(['group' => $group, 'label_ar' => $labelAr, 'label_en' => $labelEn]);
            if (! $setting->exists) {
                $setting->fill(['value_json' => ['value' => $default], 'is_secret' => false, 'updated_at' => now()]);
            }
            $setting->save();
        }
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: int|bool, 4: ?int, 5: ?int}  $definition
     */
    private function clean(mixed $value, array $definition): int|bool
    {
        [, , , $default, $min, $max] = $definition;

        if (is_bool($default)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
        }

        return is_numeric($value) ? min($max, max($min, (int) $value)) : $default;
    }
}
