const express = require('express');
const router = express.Router();
const batteryConnectController = require('../controllers/battery-connect.controller');
const crmCaseController = require('../controllers/crm-case.controller');
const whatsappController = require('../controllers/whatsapp.controller');

// Health Check
router.get('/health', (req, res) => batteryConnectController.health(req, res));

// Primary Check Status Automation (Input: serial_number, complaint_number)
router.post('/battery-connect/check-status', (req, res) => batteryConnectController.checkStatus(req, res));
router.post('/battery/lookup', (req, res) => batteryConnectController.checkStatus(req, res)); // Legacy route alias for compatibility

// Manual Browser Mode (Open persistent browser window)
router.post('/battery-connect/open-login', (req, res) => batteryConnectController.openLogin(req, res));
router.post('/battery/open-login', (req, res) => batteryConnectController.openLogin(req, res)); // Legacy route alias

// Automated Salesforce CRM Service Request + Inspection Details
router.post('/crm/create-case', (req, res) => crmCaseController.createCase(req, res));
router.post('/crm/start-case', (req, res) => crmCaseController.startCase(req, res));
router.get('/crm/job/:jobId', (req, res) => crmCaseController.getJobStatus(req, res));
router.post('/crm/open-login', (req, res) => crmCaseController.openLogin(req, res));

// Automated WhatsApp Web Reminder Sender
router.post('/whatsapp/send', (req, res) => whatsappController.send(req, res));
router.post('/whatsapp/open-login', (req, res) => whatsappController.openLogin(req, res));

module.exports = router;
