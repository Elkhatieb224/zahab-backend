<?php

namespace App\Jobs;

use App\Models\NotificationCampaign;
use App\Services\Notifications\CampaignService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchNotificationCampaignJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $campaignId) {}

    public function handle(CampaignService $service): void
    {
        $campaign = NotificationCampaign::query()->find($this->campaignId);
        if (! $campaign) {
            return;
        }

        $service->executeCampaign($campaign);
    }
}
