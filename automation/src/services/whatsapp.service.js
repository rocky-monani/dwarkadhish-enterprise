const { getBrowserContext, launchHeadedLogin } = require('../browser/browser-manager');
const automationMutex = require('../utils/mutex');
const logger = require('../utils/logger');

const WHATSAPP_WEB_URL = 'https://web.whatsapp.com';

async function openWhatsAppLogin() {
    await launchHeadedLogin(WHATSAPP_WEB_URL);
    return {
        success: true,
        code: 'BROWSER_OPENED',
        message: 'WhatsApp Web opened. Please scan the QR code once with your shop WhatsApp and close the window.',
    };
}

async function sendWhatsAppMessage({ phone, message }) {
    const digits = String(phone || '').replace(/\D/g, '');
    if (digits.length < 10) {
        return { success: false, code: 'INVALID_PHONE', message: 'Valid 10-digit mobile number is required.' };
    }
    const phone91 = digits.length === 10 ? `91${digits}` : digits;

    const releaseMutex = await automationMutex.acquire();
    let page = null;

    try {
        const context = await getBrowserContext(true);
        page = await context.newPage();

        const sendUrl = `${WHATSAPP_WEB_URL}/send?phone=${phone91}`;
        logger.info('Opening WhatsApp Web chat URL', { phone: phone91 });
        await page.goto(sendUrl, { waitUntil: 'domcontentloaded', timeout: 45000 });

        const composeSelector = 'footer div[contenteditable="true"], div[aria-label*="Type a message" i], button[aria-label="Send"], span[data-icon="send"]';
        const qrSelector = 'canvas[aria-label*="Scan" i], [data-testid="qrcode"], text=Link with phone number';
        const invalidSelector = 'text=/Phone number shared via url is invalid/i';

        const deadline = Date.now() + 40000;
        let state = 'waiting';

        while (Date.now() < deadline) {
            if (await page.locator(composeSelector).first().isVisible().catch(() => false)) {
                state = 'ready';
                break;
            }
            if (await page.locator(invalidSelector).first().isVisible().catch(() => false)) {
                state = 'invalid_phone';
                break;
            }
            if (await page.locator(qrSelector).first().isVisible().catch(() => false)) {
                state = 'auth_required';
                break;
            }
            await page.waitForTimeout(1000);
        }

        if (state === 'auth_required') {
            return {
                success: false,
                code: 'WHATSAPP_AUTH_REQUIRED',
                message: 'WhatsApp Web is not logged in. Click "WhatsApp Web Login (Scan QR)" in Settings and scan once.',
            };
        }

        if (state === 'invalid_phone') {
            return {
                success: false,
                code: 'INVALID_PHONE',
                message: `Phone +${phone91} is not registered on WhatsApp.`,
            };
        }

        if (state !== 'ready') {
            return {
                success: false,
                code: 'WHATSAPP_TIMEOUT',
                message: 'Timed out waiting for WhatsApp Web chat to load.',
            };
        }

        await page.waitForTimeout(1200);

        const box = page.locator('footer div[contenteditable="true"], div[aria-label*="Type a message" i]').first();
        await box.click();
        await page.waitForTimeout(300);

        const lines = String(message || '').split(/\r?\n/);
        for (let i = 0; i < lines.length; i++) {
            if (lines[i].length > 0) {
                await page.keyboard.insertText(lines[i]);
            }
            if (i < lines.length - 1) {
                await page.keyboard.press('Shift+Enter');
            }
        }
        await page.waitForTimeout(500);

        const sendBtn = page.locator('button[aria-label="Send"], span[data-icon="send"]').first();
        if (await sendBtn.isVisible().catch(() => false)) {
            await sendBtn.click();
        } else {
            await box.press('Enter');
        }

        await page.waitForTimeout(3000);
        logger.info('WhatsApp Web message sent successfully', { phone: phone91 });

        return {
            success: true,
            code: 'WHATSAPP_SENT',
            message: `WhatsApp message sent to +${phone91}.`,
        };
    } catch (err) {
        logger.error('WhatsApp Web send failed', { error: err.message });
        return {
            success: false,
            code: 'AUTOMATION_ERROR',
            message: err.message,
        };
    } finally {
        if (page) {
            try { await page.close(); } catch (e) {}
        }
        releaseMutex();
    }
}

module.exports = {
    openWhatsAppLogin,
    sendWhatsAppMessage,
};
