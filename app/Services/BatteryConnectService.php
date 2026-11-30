<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BatteryConnectService
{
    protected string $baseUrl;

    protected string $secretKey;

    public function __construct()
    {
        $this->baseUrl = rtrim(Setting::get('automation_service_url', 'http://127.0.0.1:3000'), '/');
        $this->secretKey = env('AUTOMATION_SECRET', 'amaron_local_secret_key_2026');
    }

    /**
     * Check Playwright local service health
     */
    public function checkHealth(): array
    {
        try {
            $response = Http::connectTimeout(1)->timeout(1)
                ->withHeaders(['X-Automation-Secret' => $this->secretKey])
                ->get("{$this->baseUrl}/health");

            if ($response->successful()) {
                return [
                    'online' => true,
                    'data' => $response->json(),
                ];
            }
        } catch (\Exception $e) {
            Log::warning('Playwright service health check failed: '.$e->getMessage());
        }

        return [
            'online' => false,
            'message' => 'Playwright Automation microservice is offline or unreachable.',
        ];
    }

    /**
     * Perform automated lookup for battery serial number
     */
    public function lookup(string $serialNumber, ?string $complaintNumber = null): array
    {
        try {
            $response = Http::timeout(150)
                ->withHeaders(['X-Automation-Secret' => $this->secretKey])
                ->post("{$this->baseUrl}/battery-connect/check-status", [
                    'serial_number' => $serialNumber,
                    'complaint_number' => $complaintNumber,
                ]);

            $data = $response->json() ?? [];

            $isSuccess = ($data['success'] ?? false) || ($data['code'] ?? '') === 'CAPTURE_SUCCESS';
            $code = $data['code'] ?? ($isSuccess ? 'CAPTURE_SUCCESS' : 'AUTOMATION_ERROR');
            $imagePath = $data['screenshot_path'] ?? $data['image_path'] ?? null;

            $message = $data['message'] ?? ($isSuccess ? 'Battery details fetched successfully' : 'Lookup failed');
            if ($code === 'BATTERY_NOT_FOUND') {
                $message = "No registered battery warranty record found on Battery Connect for serial {$serialNumber}. Please verify the serial number or attach a screenshot manually.";
            }

            return [
                'status' => $isSuccess ? 'SUCCESS' : $code,
                'code' => $code,
                'success' => $isSuccess,
                'image_path' => $imagePath,
                'screenshot_path' => $imagePath,
                'message' => $message,
                'battery_connect_data' => $data['metadata'] ?? $data['battery_connect_data'] ?? null,
            ];
        } catch (\Exception $e) {
            Log::error('BatteryConnect lookup failed: '.$e->getMessage());

            return [
                'status' => 'SERVICE_ERROR',
                'code' => 'BATTERY_CONNECT_UNAVAILABLE',
                'success' => false,
                'message' => 'Automation service unreachable. Please ensure node server.js is running.',
            ];
        }
    }

    /**
     * Trigger headed browser opening for manual session login
     */
    public function openLoginBrowser(): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders(['X-Automation-Secret' => $this->secretKey])
                ->post("{$this->baseUrl}/battery/open-login");

            if ($response->successful()) {
                $data = $response->json() ?? [];
                $data['status'] = $data['status'] ?? ($data['success'] ?? false ? 'SUCCESS' : 'ERROR');

                return $data;
            }

            return [
                'status' => 'ERROR',
                'message' => 'Could not launch login browser.',
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'ERROR',
                'message' => 'Failed to reach automation service: '.$e->getMessage(),
            ];
        }
    }

    private function buildCrmCasePayload(\App\Models\BatteryComplaint $complaint): array
    {
        $defaultRetailer = Setting::get('default_crm_retailer_name', 'DWARKADHISH ENTERPRISE');
        $partyType = strtolower($complaint->party_type ?? 'customer');
        $retailerName = ($partyType === 'retailer' && !empty($complaint->retailer_name))
            ? trim($complaint->retailer_name)
            : trim($defaultRetailer);

        $customerName = $partyType === 'retailer'
            ? 'ABC'
            : strtoupper(trim($complaint->customer_name ?: 'ABC'));

        return [
            'serial_number' => trim($complaint->battery_serial_number),
            'battery_type' => strtoupper($complaint->battery_type ?? 'TW') === 'FW' ? 'FW' : 'TW',
            'party_type' => $partyType,
            'retailer_name' => $retailerName,
            'customer_name' => $customerName,
            'complaint_number' => $complaint->complaint_number,
        ];
    }

    /**
     * Start async CRM Service Request job on Node automation server (returns immediately with job_id).
     */
    public function startCrmCase(\App\Models\BatteryComplaint $complaint): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders(['X-Automation-Secret' => $this->secretKey])
                ->post("{$this->baseUrl}/crm/start-case", $this->buildCrmCasePayload($complaint));

            $data = $response->json() ?? [];
            return [
                'success' => (bool) ($data['success'] ?? false),
                'status' => $data['status'] ?? 'running',
                'job_id' => $data['job_id'] ?? null,
                'message' => $data['message'] ?? 'CRM automation started.',
            ];
        } catch (\Exception $e) {
            Log::error('CRM start-case automation failed: '.$e->getMessage());

            return [
                'status' => 'SERVICE_ERROR',
                'code' => 'AUTOMATION_UNAVAILABLE',
                'success' => false,
                'message' => 'Automation service unreachable. Please ensure node server.js is running.',
            ];
        }
    }

    /**
     * Poll async CRM job status from Node automation server.
     */
    public function getCrmJobStatus(string $jobId): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders(['X-Automation-Secret' => $this->secretKey])
                ->get("{$this->baseUrl}/crm/job/".urlencode($jobId));

            $data = $response->json() ?? [];
            $status = $data['status'] ?? ($response->successful() ? 'running' : 'failed');

            if ($status === 'running') {
                return [
                    'success' => true,
                    'status' => 'running',
                    'job_id' => $jobId,
                ];
            }

            $isSuccess = (bool) ($data['success'] ?? false);
            return [
                'status' => $status,
                'code' => $data['code'] ?? ($isSuccess ? 'CRM_CASE_CREATED' : 'AUTOMATION_ERROR'),
                'success' => $isSuccess,
                'case_number' => $data['case_number'] ?? null,
                'customer_mobile' => $data['customer_mobile'] ?? null,
                'ocv_value' => $data['ocv_value'] ?? null,
                'message' => $data['message'] ?? ($isSuccess ? 'CRM Case created successfully.' : 'Failed to create CRM Case.'),
            ];
        } catch (\Exception $e) {
            Log::error('CRM job status poll failed: '.$e->getMessage());

            return [
                'status' => 'failed',
                'code' => 'AUTOMATION_UNAVAILABLE',
                'success' => false,
                'message' => 'Automation service unreachable while checking job status.',
            ];
        }
    }

    /**
     * Automate CRM Service Request creation on Amara Raja Salesforce portal
     */
    public function createCrmCase(\App\Models\BatteryComplaint $complaint): array
    {
        try {
            $response = Http::timeout(180)
                ->withHeaders(['X-Automation-Secret' => $this->secretKey])
                ->post("{$this->baseUrl}/crm/create-case", $this->buildCrmCasePayload($complaint));

            $data = $response->json() ?? [];
            $isSuccess = (bool) ($data['success'] ?? false);

            return [
                'status' => $isSuccess ? 'SUCCESS' : ($data['code'] ?? 'AUTOMATION_ERROR'),
                'code' => $data['code'] ?? ($isSuccess ? 'CRM_CASE_CREATED' : 'AUTOMATION_ERROR'),
                'success' => $isSuccess,
                'case_number' => $data['case_number'] ?? null,
                'customer_mobile' => $data['customer_mobile'] ?? null,
                'ocv_value' => $data['ocv_value'] ?? null,
                'message' => $data['message'] ?? ($isSuccess ? 'CRM Case created successfully.' : 'Failed to create CRM Case.'),
            ];
        } catch (\Exception $e) {
            Log::error('CRM create-case automation failed: '.$e->getMessage());

            return [
                'status' => 'SERVICE_ERROR',
                'code' => 'AUTOMATION_UNAVAILABLE',
                'success' => false,
                'message' => 'Automation service unreachable. Please ensure node server.js is running.',
            ];
        }
    }

    /**
     * Open headed browser for manual Salesforce CRM portal login
     */
    public function openCrmLoginBrowser(): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders(['X-Automation-Secret' => $this->secretKey])
                ->post("{$this->baseUrl}/crm/open-login");

            if ($response->successful()) {
                $data = $response->json() ?? [];
                $data['status'] = $data['status'] ?? ($data['success'] ?? false ? 'SUCCESS' : 'ERROR');

                return $data;
            }

            $status = $response->status();
            $hint = $status === 404
                ? 'Automation server needs restart (run_automation.bat) to load the new CRM routes.'
                : ($response->json('message') ?? "HTTP {$status}");

            return [
                'status' => 'ERROR',
                'message' => "Could not launch CRM login browser: {$hint}",
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'ERROR',
                'message' => 'Failed to reach automation service: '.$e->getMessage(),
            ];
        }
    }
}
