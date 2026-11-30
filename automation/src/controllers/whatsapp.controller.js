const whatsappService = require('../services/whatsapp.service');
const logger = require('../utils/logger');

class WhatsAppController {
    async send(req, res) {
        try {
            const result = await whatsappService.sendWhatsAppMessage(req.body || {});
            const status = result.success ? 200 : (result.code === 'WHATSAPP_AUTH_REQUIRED' ? 401 : 422);
            return res.status(status).json(result);
        } catch (err) {
            logger.error('Unhandled error in WhatsAppController.send', { error: err.message });
            return res.status(500).json({
                success: false,
                code: 'AUTOMATION_ERROR',
                message: err.message,
            });
        }
    }

    async openLogin(req, res) {
        try {
            whatsappService.openWhatsAppLogin().catch(err => {
                logger.error('Error opening WhatsApp Web login browser', { error: err.message });
            });
            return res.status(200).json({
                success: true,
                code: 'BROWSER_OPENED',
                message: 'WhatsApp Web opened in browser. Scan QR code once and close the window.',
            });
        } catch (err) {
            return res.status(500).json({
                success: false,
                code: 'AUTOMATION_ERROR',
                message: err.message,
            });
        }
    }
}

module.exports = new WhatsAppController();
