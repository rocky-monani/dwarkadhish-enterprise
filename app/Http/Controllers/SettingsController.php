<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\BatteryConnectService;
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
        ]);

        foreach (['brave_executable_path', 'brave_user_data_dir', 'brave_profile_name', 'automation_service_url', 'default_crm_retailer_name'] as $key) {
            if (!empty($data[$key])) {
                Setting::set($key, trim($data[$key]));
            }
        }

        return redirect()->route('settings.index')->with('success', 'Settings updated successfully.');
    }

    public function testConnection()
    {
        $health = $this->batteryConnectService->checkHealth();

        return response()->json($health);
    }
}
