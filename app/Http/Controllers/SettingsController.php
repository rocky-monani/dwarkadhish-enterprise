<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\BatteryConnectService;
use App\Services\CaseReminderService;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    protected BatteryConnectService $batteryConnectService;

    public function __construct(BatteryConnectService $batteryConnectService)
    {
        $this->batteryConnectService = $batteryConnectService;
    }

    public function index()
    {
        $settings = Setting::pluck('value', 'key')->all();
        $automationHealth = $this->batteryConnectService->checkHealth();

        return view('settings.index', compact('settings', 'automationHealth'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'brave_executable_path' => 'nullable|string|max:255',
            'brave_user_data_dir' => 'nullable|string|max:255',
            'brave_profile_name' => 'nullable|string|max:100',
            'automation_service_url' => 'required|url',
            'default_crm_retailer_name' => 'nullable|string|max:150',
            'service_center_tw_mobile' => 'nullable|string|max:20',
            'service_center_fw_mobile' => 'nullable|string|max:20',
            'reminder_api_provider' => 'nullable|string|in:whatsapp_web,fast2sms,twilio_whatsapp,meta_whatsapp,custom_webhook',
            'reminder_api_key' => 'nullable|string|max:255',
            'reminder_api_sender_id' => 'nullable|string|max:100',
            'reminder_custom_url' => 'nullable|string|max:500',
        ]);

        foreach ([
            'brave_executable_path',
            'brave_user_data_dir',
            'brave_profile_name',
            'automation_service_url',
            'default_crm_retailer_name',
            'service_center_tw_mobile',
            'service_center_fw_mobile',
            'reminder_api_provider',
            'reminder_api_key',
            'reminder_api_sender_id',
            'reminder_custom_url',
        ] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null && trim((string) $data[$key]) !== '') {
                Setting::set($key, trim((string) $data[$key]));
            }
        }

        return redirect()->route('settings.index')->with('success', 'Settings updated successfully.');
    }

    public function testConnection()
    {
        $health = $this->batteryConnectService->checkHealth();

        return response()->json($health);
    }

    public function testReminder(Request $request, CaseReminderService $reminderService)
    {
        $twPhone = $request->input('tw_phone') ?: Setting::get('service_center_tw_mobile', '7048485777');
        $fwPhone = $request->input('fw_phone') ?: Setting::get('service_center_fw_mobile', '7048485777');

        $twRes = $reminderService->sendTestMessage((string) $twPhone, 'TW');
        $fwRes = $reminderService->sendTestMessage((string) $fwPhone, 'FW');

        $allOk = ($twRes['success'] ?? false) && ($fwRes['success'] ?? false);

        return response()->json([
            'success' => $allOk,
            'message' => sprintf(
                'TW (%s): %s | FW (%s): %s',
                $twPhone,
                $twRes['message'] ?? ($twRes['success'] ? 'Sent' : 'Failed'),
                $fwPhone,
                $fwRes['message'] ?? ($fwRes['success'] ? 'Sent' : 'Failed')
            ),
            'tw' => $twRes,
            'fw' => $fwRes,
        ]);
    }

    public function runReminders(CaseReminderService $reminderService)
    {
        $res = $reminderService->sendPendingReminders(false);

        return response()->json($res);
    }

    public function openWhatsAppLogin(CaseReminderService $reminderService)
    {
        return response()->json($reminderService->openWhatsAppLogin());
    }
}
