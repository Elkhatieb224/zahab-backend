<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationSettingController extends Controller
{
    use ApiResponses;

    public function show(Request $request): JsonResponse
    {
        return $this->ok(NotificationPreference::valuesFor((int) $request->user()->id));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', Rule::in(array_keys(NotificationPreference::DEFAULTS))],
            'enabled' => ['required', 'boolean'],
        ]);

        NotificationPreference::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'pref_key' => $data['key']],
            ['enabled' => $data['enabled']],
        );

        return $this->show($request);
    }
}
