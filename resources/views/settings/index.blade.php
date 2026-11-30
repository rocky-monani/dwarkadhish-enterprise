@extends('layouts.app')

@section('title', 'Settings')

@section('content')
<div style="max-width: 900px; margin: 0 auto; display: flex; flex-direction: column; gap: 20px;">

    <!-- System Status & Connection Card -->
    <div class="card" style="margin-bottom: 0;">
        <div class="card-header">
            <h3 class="card-title">Automation service health</h3>

            <button type="button" id="btn_test_conn" class="btn btn-outline" style="height: 32px; padding: 0 12px; font-size: 12px;">
                Test connection
            </button>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
            <div style="padding: 16px; background-color: var(--bg-color); border-radius: 8px; border: 1px solid var(--border-color);">
                <div style="font-size: 12px; color: var(--text-muted);">Microservice endpoint</div>
                <div style="font-family: 'JetBrains Mono', monospace; font-size: 14px; font-weight: 500; color: var(--text-main); margin-top: 4px;">http://127.0.0.1:3000</div>
            </div>

            <div style="padding: 16px; background-color: var(--bg-color); border-radius: 8px; border: 1px solid var(--border-color);">
                <div style="font-size: 12px; color: var(--text-muted);">Connection status</div>
                <div id="conn_status_text" style="font-size: 14px; font-weight: 500; color: var(--primary-dark); margin-top: 4px;">
                    Active (online)
                </div>
            </div>

            <div style="padding: 16px; background-color: var(--bg-color); border-radius: 8px; border: 1px solid var(--border-color);">
                <div style="font-size: 12px; color: var(--text-muted);">Chrome integration</div>
                <div style="font-size: 14px; font-weight: 500; color: var(--text-main); margin-top: 4px;">
                    CDP port 9222 / persistent
                </div>
            </div>
        </div>
    </div>

    <!-- Admin Settings Configuration Form -->
    <div class="card" style="margin-bottom: 0;">
        <div class="card-header">
            <h3 class="card-title">Google Chrome &amp; microservice configuration</h3>
        </div>

        <form action="{{ route('settings.update') }}" method="POST">
            @csrf

            <div class="form-group">
                <label for="brave_executable_path" class="form-label">Google Chrome executable path (Windows)</label>
                <input type="text" id="brave_executable_path" name="brave_executable_path" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('brave_executable_path', $settings['brave_executable_path'] ?? 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe') }}" required>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">Path to installed Google Chrome binary on Windows PC.</div>
            </div>

            <div class="form-group">
                <label for="brave_user_data_dir" class="form-label">Google Chrome user data directory</label>
                <input type="text" id="brave_user_data_dir" name="brave_user_data_dir" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('brave_user_data_dir', $settings['brave_user_data_dir'] ?? '%LOCALAPPDATA%\\Google\\Chrome\\User Data') }}" required>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">Directory containing your authenticated Google Chrome browser profile.</div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="brave_profile_name" class="form-label">Profile name</label>
                    <input type="text" id="brave_profile_name" name="brave_profile_name" class="form-control" value="{{ old('brave_profile_name', $settings['brave_profile_name'] ?? 'Default') }}" required>
                </div>

                <div class="form-group">
                    <label for="automation_service_url" class="form-label">Automation service URL</label>
                    <input type="text" id="automation_service_url" name="automation_service_url" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('automation_service_url', $settings['automation_service_url'] ?? 'http://127.0.0.1:3000') }}" required>
                </div>
            </div>

            <div class="form-group">
                <label for="default_crm_retailer_name" class="form-label">Default CRM retailer name (for Customer walk-in entries)</label>
                <input type="text" id="default_crm_retailer_name" name="default_crm_retailer_name" class="form-control" value="{{ old('default_crm_retailer_name', $settings['default_crm_retailer_name'] ?? 'DWARKADHISH ENTERPRISE') }}" required>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">Used automatically in the Salesforce Retailer dropdown when an entry is marked as Customer.</div>
            </div>

            <hr style="border: 0; border-top: 1px solid var(--border-color); margin: 20px 0;">

            <h4 style="margin: 0 0 12px 0; font-size: 15px; font-weight: 600;">7-Day Case Expiry Reminder (10-Day Validity / Pending Outward)</h4>

            <div class="form-row">
                <div class="form-group">
                    <label for="service_center_tw_mobile" class="form-label">Service center mobile (TW cases)</label>
                    <input type="text" id="service_center_tw_mobile" name="service_center_tw_mobile" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('service_center_tw_mobile', $settings['service_center_tw_mobile'] ?? '7048485777') }}" placeholder="10-digit mobile">
                </div>

                <div class="form-group">
                    <label for="service_center_fw_mobile" class="form-label">Service center mobile (FW cases)</label>
                    <input type="text" id="service_center_fw_mobile" name="service_center_fw_mobile" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('service_center_fw_mobile', $settings['service_center_fw_mobile'] ?? '7048485777') }}" placeholder="10-digit mobile">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="reminder_api_provider" class="form-label">WhatsApp provider</label>
                    @php $selProv = old('reminder_api_provider', $settings['reminder_api_provider'] ?? 'whatsapp_web'); @endphp
                    <select id="reminder_api_provider" name="reminder_api_provider" class="form-control">
                        <option value="whatsapp_web" {{ $selProv === 'whatsapp_web' ? 'selected' : '' }}>Built-in WhatsApp Web (Free - Scan QR once, uses your number)</option>
                        <option value="meta_whatsapp" {{ $selProv === 'meta_whatsapp' ? 'selected' : '' }}>Meta WhatsApp Cloud API (developers.facebook.com)</option>
                        <option value="twilio_whatsapp" {{ $selProv === 'twilio_whatsapp' ? 'selected' : '' }}>Twilio WhatsApp API</option>
                        <option value="custom_webhook" {{ $selProv === 'custom_webhook' ? 'selected' : '' }}>WhatsApp Gateway / Webhook (Ultramsg / WATI / AiSensy / Custom)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="reminder_api_key" class="form-label">API key / token (only if using Cloud/Twilio/Webhook)</label>
                    <input type="password" id="reminder_api_key" name="reminder_api_key" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('reminder_api_key', $settings['reminder_api_key'] ?? '') }}" placeholder="Not needed for Built-in WhatsApp Web">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="reminder_api_sender_id" class="form-label">Phone Number ID (Meta) / From number (Twilio)</label>
                    <input type="text" id="reminder_api_sender_id" name="reminder_api_sender_id" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('reminder_api_sender_id', $settings['reminder_api_sender_id'] ?? '') }}" placeholder="Meta Phone Number ID or whatsapp:+14155238886">
                </div>

                <div class="form-group">
                    <label for="reminder_custom_url" class="form-label">Custom webhook URL (if Custom selected)</label>
                    <input type="text" id="reminder_custom_url" name="reminder_custom_url" class="form-control" style="font-family: 'JetBrains Mono', monospace;" value="{{ old('reminder_custom_url', $settings['reminder_custom_url'] ?? '') }}" placeholder="https://.../send?to={phone91}&msg={message}">
                </div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-top: 16px;">
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" id="btn_whatsapp_login" class="btn btn-outline">WhatsApp Web login (Scan QR)</button>
                    <button type="button" id="btn_test_reminder" class="btn btn-outline">Send test reminder</button>
                    <button type="button" id="btn_run_reminders" class="btn btn-outline">Run 7-day check now</button>
                </div>
                <button type="submit" class="btn btn-primary">
                    Save configuration
                </button>
            </div>
        </form>
    </div>

</div>
@endsection

@push('scripts')
<script>
document.getElementById('btn_test_conn').addEventListener('click', async function() {
    const statusText = document.getElementById('conn_status_text');
    statusText.innerText = 'Testing...';
    statusText.style.color = 'var(--text-muted)';

    try {
        const data = await safeFetchJson("{{ route('settings.test_connection') }}");
        if (data.online) {
            statusText.innerText = 'Active (online)';
            statusText.style.color = 'var(--primary-dark)';
            showToast('Playwright automation microservice is active.', 'success');
        } else {
            statusText.innerText = 'Offline';
            statusText.style.color = 'var(--accent-red)';
            showToast('Could not connect to automation microservice on port 3000.', 'error');
        }
    } catch (err) {
        statusText.innerText = 'Offline';
        statusText.style.color = 'var(--accent-red)';
        showToast('Error: ' + err.message, 'error');
    }
});

document.getElementById('btn_whatsapp_login').addEventListener('click', async function() {
    showToast('Opening WhatsApp Web in browser. Scan QR code once...', 'info', 6000);
    try {
        const res = await safeFetchJson("{{ route('settings.whatsapp_login') }}", {
            method: 'POST',
            body: JSON.stringify({})
        });
        showToast(res.message || 'WhatsApp Web opened.', res.success ? 'success' : 'error', 6000);
    } catch (err) {
        showToast('Error: ' + err.message, 'error');
    }
});

document.getElementById('btn_test_reminder').addEventListener('click', async function() {
    const twPhone = document.getElementById('service_center_tw_mobile').value || '7048485777';
    const fwPhone = document.getElementById('service_center_fw_mobile').value || '7048485777';
    showToast(`Sending TW test to ${twPhone} and FW test to ${fwPhone}...`, 'info', 6000);
    try {
        const res = await safeFetchJson("{{ route('settings.test_reminder') }}", {
            method: 'POST',
            body: JSON.stringify({ tw_phone: twPhone, fw_phone: fwPhone })
        });
        showToast(res.message || (res.success ? 'Both tests sent!' : 'Failed'), res.success ? 'success' : 'error', 8000);
    } catch (err) {
        showToast('Error: ' + err.message, 'error');
    }
});

document.getElementById('btn_run_reminders').addEventListener('click', async function() {
    showToast('Checking open cases >= 7 days old...', 'info');
    try {
        const res = await safeFetchJson("{{ route('settings.run_reminders') }}", {
            method: 'POST',
            body: JSON.stringify({})
        });
        showToast(`Due: ${res.total_due || 0} | Sent: ${res.sent || 0} | Failed: ${res.failed || 0}`, res.failed > 0 ? 'warning' : 'success', 6000);
    } catch (err) {
        showToast('Error: ' + err.message, 'error');
    }
});
</script>
@endpush
