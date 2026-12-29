<?php

namespace App\Console\Commands;

use App\Jobs\DispatchNotificationCampaignJob;
use App\Models\NotificationCampaign;
use Illuminate\Console\Command;

class SendScheduledCampaignsCommand extends Command
{
    protected $signature = 'zahab:send-scheduled-campaigns';

    protected $description = 'Send notification campaigns whose scheduled time has passed';

    public function handle(): int
    {
        $count = 0;
        $due = NotificationCampaign::query()
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->pluck('id');

        foreach ($due as $id) {
            // Claimed in one statement, so overlapping runs cannot send it twice.
            $claimed = NotificationCampaign::query()
                ->whereKey($id)
                ->where('status', 'scheduled')
                ->update(['status' => 'sending']);

            if ($claimed) {
                DispatchNotificationCampaignJob::dispatch($id);
                $count++;
            }
        }

        $this->info("Started {$count} campaign(s).");

        return self::SUCCESS;
    }
}
