<?php

namespace App\Services;

use App\Models\BatteryComplaint;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CaseReminderService
{
    public function formatIndianPhone(?string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $raw);
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }
        return null;
    }

    public function getRecipientForType(string $batteryType): ?string
    {
        $type = strtoupper(trim($batteryType)) === 'FW' ? 'FW' : 'TW';
        $key = $type === 'FW' ? 'service_center_fw_mobile' : 'service_center_tw_mobile';
        $raw = Setting::get($key, '7048485777');

        return $this->formatIndianPhone($raw);
    }

    public function buildListMessage($complaints, string $batteryType): string
    {
        $typeLabel = strtoupper($batteryType) === 'FW' ? 'FW (4W)' : 'TW (2W)';
        $count = $complaints->count();
        $today = now('Asia/Kolkata')->startOfDay();

        $lines = [
            "🙏 નમસ્તે, *દ્વારકાધીશ એન્ટરપ્રાઇઝ* તરફથી *{$typeLabel}* કેસ રિમાઇન્ડર:",
            "",
            "⚠️ નીચે જણાવેલ *{$count}* કેસને *7+ દિવસ* પૂર્ણ થઈ ગયા છે (કેસની માન્યતા માત્ર *10 દિવસ* ની હોય છે) અને *આઉટવર્ડ હજુ બાકી (Pending)* છે:",
            "",
        ];

        $idx = 1;
        foreach ($complaints as $c) {
            $caseDate = $c->case_date ? $c->case_date->format('d-m-Y') : '-';
            $expiryDate = $c->case_date ? $c->case_date->copy()->addDays(10)->format('d-m-Y') : '-';
            $daysPassed = $c->case_date
                ? (int) \Carbon\Carbon::createFromFormat('Y-m-d', $c->case_date->format('Y-m-d'), 'Asia/Kolkata')->startOfDay()->diffInDays($today, false)
                : 0;

            $lines[] = "{$idx}. *કેસ #{$c->case_number}* | {$c->complaint_number} | Sl: `{$c->battery_serial_number}`";
            $lines[] = "   • તારીખ: {$caseDate} (*{$daysPassed} દિવસ થયા*) | Expiry: {$expiryDate}";
            $idx++;
        }

        $lines[] = "";
        $lines[] = "ℹ️ _જો CRM માં આ કેસ પહેલેથી જ Close થઈ ગયા હોય તો ચિંતા કરશો નહીં, આ માત્ર એક રિમાઇન્ડર છે._";

        return implode("\n", $lines);
    }

    /**
     * Find all Open complaints whose numeric Case Number was entered 7 to 10 days ago and no reminder was sent yet.
     */
    public function getDueComplaints()
    {
        $maxDate = now('Asia/Kolkata')->subDays(7)->toDateString();
        $minDate = now('Asia/Kolkata')->subDays(10)->toDateString();

        return BatteryComplaint::active()
            ->where('complaint_status', 'Open')
            ->whereNotNull('case_number')
            ->whereRaw("TRIM(case_number) REGEXP '^[0-9]+$'")
            ->whereNotNull('case_date')
            ->whereDate('case_date', '<=', $maxDate)
            ->whereDate('case_date', '>=', $minDate)
            ->whereNull('case_reminder_sent_at')
            ->orderBy('case_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    public function sendPendingReminders(bool $dryRun = false, ?string $overridePhone = null): array
    {
        $due = $this->getDueComplaints();
        if ($due->isEmpty()) {
            return [
                'success' => true,
                'total_due' => 0,
                'sent' => 0,
                'failed' => 0,
                'details' => [],
            ];
        }

        $grouped = $due->groupBy(fn ($c) => strtoupper($c->battery_type ?? 'TW') === 'FW' ? 'FW' : 'TW');
        $sent = 0;
        $failed = 0;
        $details = [];

        foreach ($grouped as $type => $items) {
            $phone = $overridePhone
                ? $this->formatIndianPhone($overridePhone)
                : $this->getRecipientForType($type);

            $message = $this->buildListMessage($items, $type);

            if (!$phone) {
                $failed += $items->count();
                $details[] = [
                    'battery_type' => $type,
                    'count' => $items->count(),
                    'status' => 'skipped',
                    'reason' => 'No valid 10-digit service center mobile configured.',
                ];
                continue;
            }

            if ($dryRun) {
                $details[] = [
                    'battery_type' => $type,
                    'count' => $items->count(),
                    'phone' => $phone,
                    'status' => 'dry_run',
                    'message' => $message,
                ];
                continue;
            }

            $res = $this->dispatchMessage($phone, $message);
            if ($res['success']) {
                $now = now();
                foreach ($items as $c) {
                    $c->update([
                        'case_reminder_sent_at' => $now,
                        'case_reminder_channel' => $res['channel'],
                    ]);
                }
                $sent += $items->count();
                $details[] = [
                    'battery_type' => $type,
                    'count' => $items->count(),
                    'phone' => $phone,
                    'status' => 'sent',
                    'channel' => $res['channel'],
                ];
            } else {
                $failed += $items->count();
                $details[] = [
                    'battery_type' => $type,
                    'count' => $items->count(),
                    'phone' => $phone,
                    'status' => 'failed',
                    'error' => $res['message'],
                ];
            }
        }

        return [
            'success' => $failed === 0,
            'total_due' => $due->count(),
            'sent' => $sent,
            'failed' => $failed,
            'details' => $details,
        ];
    }

    public function sendTestMessage(string $phone, string $batteryType = 'TW'): array
    {
        $cleanPhone = $this->formatIndianPhone($phone);
        if (!$cleanPhone) {
            return ['success' => false, 'channel' => 'none', 'message' => 'Invalid 10-digit mobile number.'];
        }

        $today = now()->format('d-m-Y');
        $expiry = now()->addDays(3)->format('d-m-Y');
        $msg = "🙏 નમસ્તે, *દ્વારકાધીશ એન્ટરપ્રાઇઝ* તરફથી ટેસ્ટ રિમાઇન્ડર:\n\n"
            . "⚠️ બેટરી કેસની માન્યતા માત્ર *10 દિવસ* ની હોય છે (7 દિવસ પૂર્ણ, *આઉટવર્ડ બાકી*):\n"
            . "• *કેસ નંબર:* #15580001\n"
            . "• *બેટરી પ્રકાર:* {$batteryType}\n"
            . "• *તારીખ:* {$today} | *છેલ્લી તારીખ:* {$expiry}\n\n"
            . "આ WhatsApp રિમાઇન્ડર ટેસ્ટ સફળતાપૂર્વક ચાલે છે.";

        return $this->dispatchMessage($cleanPhone, $msg);
    }

    public function openWhatsAppLogin(): array
    {
        $baseUrl = rtrim(Setting::get('automation_service_url', 'http://127.0.0.1:3000'), '/');
        $secretKey = env('AUTOMATION_SECRET', 'amaron_local_secret_key_2026');

        try {
            $response = Http::timeout(10)
                ->withHeaders(['X-Automation-Secret' => $secretKey])
                ->post("{$baseUrl}/whatsapp/open-login");

            if ($response->status() === 404) {
                return ['success' => false, 'message' => 'Automation server needs a restart (run stop.bat then start.bat) to load WhatsApp Web routes.'];
            }

            return $response->json() ?? ['success' => false, 'message' => 'Unexpected response from automation service (HTTP ' . $response->status() . ').'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Automation service unreachable. Please ensure node server.js is running.'];
        }
    }

    public function dispatchMessage(string $tenDigitPhone, string $message): array
    {
        $provider = Setting::get('reminder_api_provider', 'whatsapp_web');
        $apiKey = trim((string) Setting::get('reminder_api_key', ''));
        $senderId = trim((string) Setting::get('reminder_api_sender_id', ''));
        $customUrl = trim((string) Setting::get('reminder_custom_url', ''));

        if ($provider === 'whatsapp_web') {
            $baseUrl = rtrim(Setting::get('automation_service_url', 'http://127.0.0.1:3000'), '/');
            $secretKey = env('AUTOMATION_SECRET', 'amaron_local_secret_key_2026');

            try {
                $response = Http::timeout(60)
                    ->withHeaders(['X-Automation-Secret' => $secretKey])
                    ->post("{$baseUrl}/whatsapp/send", [
                        'phone' => $tenDigitPhone,
                        'message' => $message,
                    ]);

                $data = $response->json() ?? [];
                $ok = (bool) ($data['success'] ?? false);

                return [
                    'success' => $ok,
                    'channel' => 'whatsapp_web',
                    'message' => $data['message'] ?? ($ok ? 'WhatsApp sent.' : 'WhatsApp Web send failed.'),
                ];
            } catch (\Throwable $e) {
                Log::error('WhatsApp Web reminder dispatch error: ' . $e->getMessage());
                return [
                    'success' => false,
                    'channel' => 'whatsapp_web',
                    'message' => 'Automation service unreachable. Please ensure run_automation.bat / start.bat is running.',
                ];
            }
        }

        if (!in_array($provider, ['custom_webhook', 'whatsapp_web'], true) && $apiKey === '') {
            return [
                'success' => false,
                'channel' => $provider,
                'message' => 'Reminder API Key is not configured in Settings.',
            ];
        }

        try {
            if ($provider === 'fast2sms') {
                $response = Http::timeout(20)
                    ->withHeaders([
                        'authorization' => $apiKey,
                        'accept' => 'application/json',
                    ])
                    ->post('https://www.fast2sms.com/dev/bulkV2', [
                        'route' => 'q',
                        'message' => $message,
                        'language' => 'english',
                        'flash' => 0,
                        'numbers' => $tenDigitPhone,
                    ]);

                $data = $response->json() ?? [];
                $ok = $response->successful() && ($data['return'] ?? false) === true;
                return [
                    'success' => $ok,
                    'channel' => 'fast2sms',
                    'message' => $ok ? 'SMS sent via Fast2SMS.' : ($data['message'][0] ?? $data['message'] ?? $response->body()),
                ];
            }

            if ($provider === 'meta_whatsapp') {
                if ($senderId === '' || $apiKey === '') {
                    return [
                        'success' => false,
                        'channel' => 'meta_whatsapp',
                        'message' => 'Meta WhatsApp requires Phone Number ID (in Sender ID field) and Access Token (in API Key field).',
                    ];
                }

                $response = Http::timeout(20)
                    ->withToken($apiKey)
                    ->post("https://graph.facebook.com/v21.0/{$senderId}/messages", [
                        'messaging_product' => 'whatsapp',
                        'recipient_type' => 'individual',
                        'to' => '91' . $tenDigitPhone,
                        'type' => 'text',
                        'text' => [
                            'preview_url' => false,
                            'body' => $message,
                        ],
                    ]);

                $data = $response->json() ?? [];
                $ok = $response->successful() && !empty($data['messages'][0]['id']);
                return [
                    'success' => $ok,
                    'channel' => 'meta_whatsapp',
                    'message' => $ok
                        ? 'WhatsApp message sent via Meta Cloud API.'
                        : ($data['error']['message'] ?? $response->body()),
                ];
            }

            if ($provider === 'twilio_whatsapp') {
                $parts = explode(':', $apiKey, 2);
                if (count($parts) !== 2 || $senderId === '') {
                    return [
                        'success' => false,
                        'channel' => 'twilio_whatsapp',
                        'message' => 'Twilio requires API Key as "AccountSID:AuthToken" and Sender ID (e.g. whatsapp:+14155238886).',
                    ];
                }
                [$sid, $token] = $parts;
                $from = str_starts_with($senderId, 'whatsapp:') || str_starts_with($senderId, '+')
                    ? $senderId
                    : 'whatsapp:+' . preg_replace('/\D/', '', $senderId);
                $to = str_starts_with($from, 'whatsapp:') ? "whatsapp:+91{$tenDigitPhone}" : "+91{$tenDigitPhone}";

                $response = Http::timeout(20)
                    ->withBasicAuth(trim($sid), trim($token))
                    ->asForm()
                    ->post("https://api.twilio.com/2010-04-01/Accounts/" . trim($sid) . "/Messages.json", [
                        'From' => $from,
                        'To' => $to,
                        'Body' => $message,
                    ]);

                $data = $response->json() ?? [];
                $ok = $response->successful() && !empty($data['sid']);
                return [
                    'success' => $ok,
                    'channel' => 'twilio_whatsapp',
                    'message' => $ok ? 'WhatsApp/SMS sent via Twilio.' : ($data['message'] ?? $response->body()),
                ];
            }

            if ($provider === 'custom_webhook') {
                if ($customUrl === '') {
                    return [
                        'success' => false,
                        'channel' => 'custom_webhook',
                        'message' => 'Custom Webhook URL is empty in Settings.',
                    ];
                }

                $url = str_replace(
                    ['{phone}', '{phone91}', '{message}'],
                    [urlencode($tenDigitPhone), urlencode('91' . $tenDigitPhone), urlencode($message)],
                    $customUrl
                );

                $req = Http::timeout(20);
                if ($apiKey !== '') {
                    $req = $req->withHeaders(['Authorization' => 'Bearer ' . $apiKey]);
                }

                // If placeholders were used in URL, send GET; otherwise POST JSON payload
                $response = str_contains($customUrl, '{phone}')
                    ? $req->get($url)
                    : $req->post($url, [
                        'phone' => '91' . $tenDigitPhone,
                        'mobile' => $tenDigitPhone,
                        'message' => $message,
                    ]);

                return [
                    'success' => $response->successful(),
                    'channel' => 'custom_webhook',
                    'message' => $response->successful() ? 'Sent via Custom Webhook.' : ('HTTP ' . $response->status() . ': ' . $response->body()),
                ];
            }

            return ['success' => false, 'channel' => $provider, 'message' => "Unsupported provider: {$provider}"];
        } catch (\Throwable $e) {
            Log::error('Case reminder dispatch error: ' . $e->getMessage());
            return ['success' => false, 'channel' => $provider, 'message' => $e->getMessage()];
        }
    }
}
