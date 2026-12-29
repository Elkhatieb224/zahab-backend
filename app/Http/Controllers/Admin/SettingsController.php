<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Dispatch\DispatchSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $settings = Setting::query()->orderBy('group')->orderBy('key')->get()->groupBy('group');

        return view('admin.settings.index', compact('settings'));
    }

    public function update(Request $request, AuditLogger $audit, DispatchSettings $dispatch): RedirectResponse
    {
        $adminId = (int) auth('admin')->id();
        $values = $request->input('settings', []);
        $secrets = $request->input('secrets', []);

        // Nothing is saved when one value is wrong, because these limits depend on each other.
        if ($errors = $dispatch->errors($values)) {
            return back()->withErrors($errors)->withInput();
        }

        $updatedKeys = [];

        foreach ($values as $key => $val) {
            $setting = Setting::query()->find($key);
            if (! $setting || $setting->is_secret) {
                continue;
            }

            $before = ['value_json' => $setting->value_json];
            $parsed = is_array($setting->value_json) && array_key_exists('value', $setting->value_json)
                ? ['value' => $this->castValue($val, $setting->value_json['value'])]
                : $this->castRaw($val);

            $setting->update([
                'value_json' => $parsed,
                'updated_by' => $adminId,
                'updated_at' => now(),
            ]);

            $audit->log(
                action: 'settings.update',
                entityType: 'setting',
                entityId: $key,
                before: $before,
                after: ['value_json' => $parsed],
                actorAdminId: $adminId,
            );
            $updatedKeys[] = $key;
        }

        foreach ($secrets as $key => $plain) {
            if (! is_string($plain) || trim($plain) === '') {
                continue;
            }

            $setting = Setting::query()->find($key);
            if (! $setting || ! $setting->is_secret) {
                continue;
            }

            $setting->setSecretValue(trim($plain));
            $setting->updated_by = $adminId;
            $setting->updated_at = now();
            $setting->save();

            // NEVER log the plaintext secret!
            $audit->log(
                action: 'settings.secret.rotate',
                entityType: 'setting',
                entityId: $key,
                after: ['configured' => true, 'secret' => '[redacted]'],
                actorAdminId: $adminId,
            );
            $updatedKeys[] = $key;
        }

        return back()->with('status', 'تم حفظ الإعدادات بنجاح ('.count($updatedKeys).' إعداد).');
    }

    public function backupDatabase(AuditLogger $audit): RedirectResponse
    {
        $connection = config('database.default');
        $timestamp = now()->format('Ymd_His');

        if ($connection === 'sqlite') {
            $dbPath = config('database.connections.sqlite.database');
            if (is_string($dbPath) && file_exists($dbPath)) {
                $target = "backups/zahab_sqlite_{$timestamp}.sqlite";
                Storage::disk('local')->put($target, file_get_contents($dbPath));
                $audit->log('system.backup', 'database', $target, actorAdminId: (int) auth('admin')->id());

                return back()->with('status', "تم إنشاء نسخة احتياطية آمنة: {$target}");
            }
        }

        $audit->log('system.backup.requested', 'database', $connection, actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم توثيق طلب النسخ الاحتياطي (لـ MySQL استخدم mysqldump عبر مهمة الجدولة).');
    }

    private function castValue(mixed $val, mixed $existing): mixed
    {
        if (is_bool($existing)) {
            return filter_var($val, FILTER_VALIDATE_BOOLEAN);
        }
        if (is_int($existing)) {
            return (int) $val;
        }
        if (is_float($existing)) {
            return (float) $val;
        }

        return $val;
    }

    private function castRaw(mixed $val): mixed
    {
        if ($val === 'true' || $val === 'false') {
            return $val === 'true';
        }
        if (is_numeric($val)) {
            return str_contains((string) $val, '.') ? (float) $val : (int) $val;
        }
        if (is_string($val)) {
            $decoded = json_decode($val, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $val;
    }
}
