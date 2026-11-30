<?php

namespace App\Console\Commands;

use App\Services\CaseReminderService;
use Illuminate\Console\Command;

class SendPendingCaseReminders extends Command
{
    protected $signature = 'cases:send-reminders {--dry-run : List due complaints without sending} {--test-phone= : Override recipient phone number for testing}';

    protected $description = 'Send 7-day WhatsApp/SMS reminders to TW/FW service center numbers for open complaints with pending outward.';

    public function handle(CaseReminderService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $overridePhone = $this->option('test-phone') ?: null;

        $result = $service->sendPendingReminders($dryRun, $overridePhone);

        $this->info("Due complaints: {$result['total_due']} | Sent: {$result['sent']} | Failed: {$result['failed']}");

        foreach ($result['details'] as $row) {
            $this->line(sprintf(
                ' - [%s] %d case(s) -> %s [%s] %s',
                $row['battery_type'] ?? '-',
                $row['count'] ?? 0,
                $row['phone'] ?? '-',
                $row['status'] ?? '-',
                $row['error'] ?? ($row['reason'] ?? '')
            ));
        }

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
