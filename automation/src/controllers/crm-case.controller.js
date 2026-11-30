const crmCaseService = require('../services/crm-case.service');
const logger = require('../utils/logger');

const crmJobs = new Map();

function pruneOldJobs() {
    const cutoff = Date.now() - 30 * 60 * 1000;
    for (const [id, job] of crmJobs.entries()) {
        if (job.createdAt < cutoff) crmJobs.delete(id);
    }
}

class CrmCaseController {
    async createCase(req, res) {
        try {
            const result = await crmCaseService.createCrmServiceRequest(req.body || {});
            const httpStatus = result.success ? 200 : (result.code === 'AUTH_REQUIRED' ? 401 : 422);
            return res.status(httpStatus).json(result);
        } catch (err) {
            logger.error('Unhandled error in CrmCaseController.createCase', { error: err.message });
            return res.status(500).json({
                success: false,
                code: 'AUTOMATION_ERROR',
                message: err.message,
            });
        }
    }

    async startCase(req, res) {
        pruneOldJobs();
        const jobId = `crm_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
        crmJobs.set(jobId, { status: 'running', result: null, createdAt: Date.now() });

        crmCaseService.createCrmServiceRequest(req.body || {})
            .then((result) => {
                crmJobs.set(jobId, {
                    status: result && result.success ? 'completed' : 'failed',
                    result: result || { success: false, code: 'AUTOMATION_ERROR', message: 'Empty automation response.' },
                    createdAt: Date.now(),
                });
            })
            .catch((err) => {
                logger.error('Unhandled error in async CRM job', { jobId, error: err.message });
                crmJobs.set(jobId, {
                    status: 'failed',
                    result: { success: false, code: 'AUTOMATION_ERROR', message: err.message },
                    createdAt: Date.now(),
                });
            });

        return res.status(202).json({
            success: true,
            status: 'running',
            job_id: jobId,
        });
    }

    async getJobStatus(req, res) {
        const { jobId } = req.params;
        const job = crmJobs.get(jobId);
        if (!job) {
            return res.status(404).json({
                success: false,
                status: 'not_found',
                code: 'JOB_NOT_FOUND',
                message: 'CRM automation job not found or expired.',
            });
        }
        if (job.status === 'running') {
            return res.status(200).json({
                success: true,
                status: 'running',
                job_id: jobId,
            });
        }
        return res.status(200).json({
            ...job.result,
            status: job.status,
            job_id: jobId,
        });
    }

    async openLogin(req, res) {
        try {
            crmCaseService.openCrmLogin().catch(err => {
                logger.error('Error opening CRM login browser', { error: err.message });
            });
            return res.status(200).json({
                success: true,
                status: 'SUCCESS',
                code: 'BROWSER_OPENED',
                message: 'Salesforce CRM portal opened in Chrome.',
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

module.exports = new CrmCaseController();
