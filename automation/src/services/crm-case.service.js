const { getBrowserContext, launchHeadedLogin } = require('../browser/browser-manager');
const automationMutex = require('../utils/mutex');
const logger = require('../utils/logger');

const CRM_HOME_URL = 'https://amararajaenergyandmobilitylimited.my.site.com/s/';
const CRM_CASE_CREATE_URL = 'https://amararajaenergyandmobilitylimited.my.site.com/s/abdservicecasecreation1?c__recordTypeId=0125g000000fTv8AAE&c__recordTypeName=ABD%20Service';

function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function normalizeOpt(str) {
    return String(str || '').replace(/[\s\-_/]+/g, '').toLowerCase();
}

/**
 * Select an option from a Salesforce LWC combobox or native <select> using Playwright locators (pierces Shadow DOM).
 * Uses mouse click on visible option items (arrow keys do not work in Salesforce LWC dropdowns).
 */
async function selectByLabel(page, labelText, targetOptionText) {
    const labelRe = new RegExp(labelText, 'i');
    const targetNorm = normalizeOpt(targetOptionText);

    // 1. Try exact button[role="combobox"][name="..."] or [aria-label="..."] (verified in Amaron LWC DOM)
    let trigger = page.locator(`button[role="combobox"][name="${labelText}"], button[role="combobox"][aria-label="${labelText}"]`).first();
    let visible = await trigger.waitFor({ state: 'visible', timeout: 2500 }).then(() => true).catch(() => false);

    // 2. Try accessible combobox role by name
    if (!visible) {
        trigger = page.getByRole('combobox', { name: labelRe }).first();
        visible = await trigger.waitFor({ state: 'visible', timeout: 2000 }).then(() => true).catch(() => false);
    }

    // 3. Fallback: find container with label text and locate combobox or <select> inside
    if (!visible) {
        const container = page.locator('lightning-combobox, .slds-form-element, div.slds-grid').filter({ hasText: labelRe }).first();
        trigger = container.locator('select, button[role="combobox"], input[role="combobox"], [role="combobox"]').first();
        visible = await trigger.waitFor({ state: 'visible', timeout: 2500 }).then(() => true).catch(() => false);
    }

    if (!visible) {
        throw new Error(`Could not locate dropdown for "${labelText}"`);
    }

    await trigger.scrollIntoViewIfNeeded();
    const tagName = await trigger.evaluate(el => el.tagName.toLowerCase());

    if (tagName === 'select') {
        const options = await trigger.locator('option').allTextContents();
        const match = options.find(o => normalizeOpt(o) === targetNorm) || options.find(o => normalizeOpt(o).includes(targetNorm));
        if (!match) {
            throw new Error(`Option "${targetOptionText}" not found in <select> "${labelText}". Available: ${options.map(o => o.trim()).join(', ')}`);
        }
        await trigger.selectOption({ label: match.trim() });
        await page.waitForTimeout(250);
        return;
    }

    // Lightning combobox: click to open options list
    await trigger.click();

    const visibleOpts = page.locator('[role="option"]:visible, lightning-base-combobox-item:visible');
    await visibleOpts.first().waitFor({ state: 'visible', timeout: 4000 }).catch(() => {});
    await page.waitForTimeout(250);

    const count = await visibleOpts.count();
    let pickedIdx = -1;
    let partialIdx = -1;
    const seenTexts = [];

    for (let i = 0; i < count; i++) {
        const item = visibleOpts.nth(i);
        const txt = ((await item.innerText().catch(() => '')) || (await item.textContent().catch(() => ''))).trim();
        if (!txt) continue;
        seenTexts.push(txt);
        const norm = normalizeOpt(txt);
        if (norm === targetNorm) {
            pickedIdx = i;
            break;
        }
        if (partialIdx === -1 && norm.includes(targetNorm)) {
            partialIdx = i;
        }
    }

    const finalIdx = pickedIdx !== -1 ? pickedIdx : partialIdx;
    if (finalIdx === -1) {
        await page.keyboard.press('Escape').catch(() => {});
        throw new Error(`Option "${targetOptionText}" not found in dropdown "${labelText}". Available: ${seenTexts.join(', ')}`);
    }

    const opt = visibleOpts.nth(finalIdx);
    await opt.scrollIntoViewIfNeeded();
    await opt.click();
    await page.waitForTimeout(400);
}

/**
 * Fill a text/number input near a label using Playwright locators (pierces Shadow DOM).
 */
async function fillInputByLabel(page, labelText, value) {
    const labelRe = new RegExp(labelText, 'i');
    let inp = page.getByLabel(labelRe).first();
    let visible = await inp.isVisible().catch(() => false);

    if (!visible) {
        const container = page.locator('lightning-input, .slds-form-element').filter({ hasText: labelRe }).first();
        inp = container.locator('input:not([type="hidden"]):not([disabled]), textarea:not([disabled])').first();
        visible = await inp.isVisible().catch(() => false);
    }

    if (!visible) {
        throw new Error(`Could not locate input for "${labelText}"`);
    }

    await inp.scrollIntoViewIfNeeded();
    await inp.click();
    await inp.fill(String(value));
    await inp.press('Tab');
    await page.waitForTimeout(200);
}

/**
 * Expand a Salesforce LWC accordion section (`button.section-control`) if collapsed.
 */
async function ensureSectionOpen(page, sectionTitle, childSelector) {
    const sectionRe = new RegExp(escapeRegex(sectionTitle), 'i');
    const sectionBtn = page.locator('button.section-control, button.slds-accordion__summary-action').filter({ hasText: sectionRe }).first();

    if (await sectionBtn.waitFor({ state: 'visible', timeout: 5000 }).then(() => true).catch(() => false)) {
        const expanded = await sectionBtn.getAttribute('aria-expanded');
        if (expanded === 'false') {
            await sectionBtn.scrollIntoViewIfNeeded();
            await sectionBtn.click();
            await page.waitForTimeout(700);
        }
        if (childSelector) {
            await page.locator(childSelector).first().waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
        }
        return;
    }

    if (childSelector && (await page.locator(childSelector).first().isVisible().catch(() => false))) {
        return;
    }

    const spanHeader = page.getByText(sectionRe).first();
    if (await spanHeader.isVisible().catch(() => false)) {
        await spanHeader.scrollIntoViewIfNeeded();
        await spanHeader.click();
        await page.waitForTimeout(800);
    }
}

/**
 * Automate full CRM Service Request + Inspection Details creation on Amara Raja Salesforce portal.
 */
async function createCrmServiceRequest(payload) {
    const {
        serial_number,
        battery_type = 'TW',
        party_type = 'customer',
        retailer_name = 'DWARKADHISH ENTERPRISE',
        customer_name = 'ABC',
        complaint_number = '',
    } = payload || {};

    if (!serial_number) {
        return { success: false, code: 'INVALID_INPUT', message: 'Battery serial number is required.' };
    }

    const releaseMutex = await automationMutex.acquire();
    let page = null;

    try {
        const context = await getBrowserContext(true);
        page = await context.newPage();

        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'webdriver', { get: () => undefined });
        });

        logger.info(`CRM Auto-Case started for serial=${serial_number}`, { complaint_number, party_type, retailer_name });

        await page.goto(CRM_CASE_CREATE_URL, { waitUntil: 'domcontentloaded', timeout: 45000 });
        await page.waitForTimeout(3000);

        // Check if login is required
        const currentUrl = page.url();
        const slInput = page.locator('input[placeholder*="Serial Number"], input[placeholder*="serial"]').first();
        const formReady = await slInput.waitFor({ state: 'visible', timeout: 15000 }).then(() => true).catch(() => false);

        if (/login/i.test(currentUrl) || !formReady) {
            return {
                success: false,
                code: 'AUTH_REQUIRED',
                message: 'Salesforce CRM portal session expired. Please log in once in the browser window.',
            };
        }

        // 2. Enter Product Sl No., commit with Tab, & click Fetch Details
        await slInput.click();
        await slInput.fill(String(serial_number).trim().toUpperCase());
        await slInput.press('Tab');
        await page.waitForTimeout(300);
        await page.getByRole('button', { name: /Fetch Details/i }).first().click();

        // Wait for Fetch Details response
        await page.waitForTimeout(4500);

        // Check if Salesforce showed an integration error toast
        const errorToast = await page.locator('.slds-theme--error, .slds-theme_error, [role="alert"]').filter({ hasText: /error|something went wrong/i }).first().textContent().catch(() => null);
        if (errorToast) {
            return {
                success: false,
                code: 'PORTAL_ERROR',
                message: 'Amaron portal Fetch Details error: ' + errorToast.trim().slice(0, 160),
            };
        }

        // Safety check on Lead Time & Warranty Status from the portal (Shadow-DOM safe)
        const leadDays = await page.evaluate(() => {
            const bodyText = document.body.innerText || '';
            const leadMatch = bodyText.match(/Lead Time\s*\(in Days\)\s*[:\n]?\s*(\d+)/i);
            return leadMatch ? parseInt(leadMatch[1], 10) : null;
        });

        const warrantyBtn = page.locator('button[role="combobox"][name="Warranty Status"]').first();
        const warrantyVal = (await warrantyBtn.getAttribute('data-value').catch(() => '')) || (await warrantyBtn.innerText().catch(() => '')).trim();
        if (/out of warranty|pro-?rata|expired/i.test(warrantyVal)) {
            return {
                success: false,
                code: 'INELIGIBLE',
                message: `Portal Warranty Status is "${warrantyVal}". CRM case skipped.`,
            };
        }

        if (leadDays !== null && leadDays > 90) {
            return {
                success: false,
                code: 'INELIGIBLE',
                message: `Portal Lead Time is ${leadDays} days (> 90 days). CRM case skipped.`,
            };
        }

        // 3. Service Request Details (must click options with mouse; arrow keys do not work)
        await ensureSectionOpen(page, 'Service Request Details', 'button[role="combobox"][name="Nature Of Complaint"]');
        await selectByLabel(page, 'Nature Of Complaint', 'Vehicle Not Cranking');
        await selectByLabel(page, 'Service Type', 'Walk In');
        await selectByLabel(page, 'Source', 'Retailer');
        await page.waitForTimeout(800);

        // 4. Retailer Details (appears after Source = Retailer) -> type name & CLICK option with mouse
        await ensureSectionOpen(page, 'Retailer Details', 'input[placeholder="Select Retailer"]');
        const retailerInput = page.locator('input[placeholder="Select Retailer"]').first();
        await retailerInput.waitFor({ state: 'visible', timeout: 10000 });
        await retailerInput.scrollIntoViewIfNeeded();
        await retailerInput.click();
        await retailerInput.fill(String(retailer_name).trim());

        const retOptSelector = 'div[role="option"][data-recid]:visible, [role="option"].slds-listbox__option_entity:visible';
        await page.locator(retOptSelector).first().waitFor({ state: 'visible', timeout: 6000 }).catch(() => {});
        // Allow Salesforce debounced lookup re-render to settle before picking option
        await page.waitForTimeout(800);

        const targetRetLower = String(retailer_name).trim().toLowerCase();
        let retClicked = false;
        for (let retAttempt = 0; retAttempt < 2 && !retClicked; retAttempt++) {
            const retOpts = page.locator(retOptSelector);
            const retCount = await retOpts.count();
            let exactPrefixIdx = -1;
            let containsIdx = -1;

            for (let i = 0; i < retCount; i++) {
                const rawTxt = (await retOpts.nth(i).innerText().catch(() => '')).replace(/^icon\s*/i, '').trim();
                const lowerTxt = rawTxt.toLowerCase();
                if (lowerTxt.startsWith(targetRetLower)) {
                    exactPrefixIdx = i;
                    break;
                }
                if (containsIdx === -1 && lowerTxt.includes(targetRetLower)) {
                    containsIdx = i;
                }
            }

            const pickedRetIdx = exactPrefixIdx !== -1 ? exactPrefixIdx : (containsIdx !== -1 ? containsIdx : (retCount > 0 ? 0 : -1));
            if (pickedRetIdx === -1) {
                throw new Error(`Retailer "${retailer_name}" not found in dropdown list.`);
            }

            const chosen = retOpts.nth(pickedRetIdx);
            const recId = await chosen.getAttribute('data-recid').catch(() => null);
            const targetOpt = recId
                ? page.locator(`div[role="option"][data-recid="${recId}"]:visible`).first()
                : chosen;

            try {
                await targetOpt.click({ timeout: 5000 });
                retClicked = true;
            } catch (clickErr) {
                if (retAttempt === 1) throw clickErr;
                await retailerInput.click().catch(() => {});
                await page.waitForTimeout(1000);
            }
        }
        await page.waitForTimeout(600);

        // 5. Customer Details -> read Mobile No. (disabled) & fill Customer Name
        await ensureSectionOpen(page, 'Customer Details', 'input[placeholder="Please Enter Customer Name"]');
        const custMobileInp = page.locator('input[placeholder="Enter 10 Digit mobile number"]').first();
        const rawMobile = await custMobileInp.inputValue().catch(() => '');
        const mobileDigits = rawMobile.replace(/\D/g, '');
        const extractedMobile = mobileDigits.length >= 10 ? mobileDigits.slice(-10) : null;

        const finalCustName = party_type === 'retailer' ? 'ABC' : String(customer_name || 'ABC').trim().toUpperCase();
        const custNameInp = page.locator('input[placeholder="Please Enter Customer Name"]').first();
        await custNameInp.scrollIntoViewIfNeeded();
        await custNameInp.click();
        await custNameInp.fill(finalCustName);
        await custNameInp.press('Tab');
        await page.waitForTimeout(300);

        // 5b. Application Details -> if Model is blank, click Select Model & pick "Others"
        await ensureSectionOpen(page, 'Application Details', 'input[placeholder="Select Model"], input[name="Make"]');
        const modelInput = page.locator('input[placeholder="Select Model"]').first();
        if (await modelInput.isVisible().catch(() => false)) {
            const currentModel = (await modelInput.inputValue().catch(() => '')).trim();
            if (!currentModel) {
                await modelInput.scrollIntoViewIfNeeded();
                await modelInput.click();
                const modelOptSel = 'div[role="option"][data-recid]:visible, [role="option"].slds-listbox__option_entity:visible';
                await page.locator(modelOptSel).first().waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
                const otherOpt = page.locator(modelOptSel).filter({ hasText: /Others?/i }).first();
                if (await otherOpt.isVisible().catch(() => false)) {
                    await otherOpt.scrollIntoViewIfNeeded();
                    await otherOpt.click();
                    await page.waitForTimeout(400);
                } else {
                    // Fallback: type "Others" if list didn't include it on top
                    await modelInput.fill('Others');
                    await page.waitForTimeout(1500);
                    const typedOther = page.locator(modelOptSel).filter({ hasText: /Others?/i }).first();
                    if (await typedOther.isVisible().catch(() => false)) {
                        await typedOther.click();
                        await page.waitForTimeout(400);
                    }
                }
            }
        }

        // 6. Click bottom Save button & wait 3-5s for reload to Service Request page
        await page.getByRole('button', { name: /^Save$/i }).last().click();

        let generatedCaseNo = null;
        let saveErrorMsg = null;
        for (let attempt = 0; attempt < 25; attempt++) {
            await page.waitForTimeout(1000);
            const onCasePage = /\/case\/[a-zA-Z0-9]+/i.test(page.url());
            if (onCasePage) {
                generatedCaseNo = await page.evaluate(() => {
                    const text = document.body.innerText || '';
                    const m = text.match(/Service Request\s+(\d{6,12})/i);
                    return m ? m[1] : null;
                });
                if (generatedCaseNo) break;
                continue;
            }

            // Check if Salesforce displayed a validation warning/error toast instead of saving
            const toastTxt = await page.locator('.slds-notify[role="alert"], .slds-theme--warning, .slds-theme_warning, .slds-theme--error, .slds-theme_error')
                .filter({ hasText: /required|error|warning|invalid|duplicate|failed/i })
                .first()
                .innerText()
                .catch(() => null);
            if (toastTxt && toastTxt.trim()) {
                saveErrorMsg = toastTxt.replace(/Press Control \+ F6[\s\S]*/i, '').replace(/\s+/g, ' ').trim();
                break;
            }
        }

        if (saveErrorMsg) {
            throw new Error(`Salesforce Save blocked: ${saveErrorMsg}`);
        }

        if (!generatedCaseNo) {
            throw new Error('Service Request saved, but could not read generated Case Number after reload.');
        }

        // Let Salesforce Lightning record page finish hydrating before switching tabs
        await page.waitForLoadState('domcontentloaded').catch(() => {});
        await page.waitForTimeout(2000);

        logger.info(`CRM Case generated: ${generatedCaseNo}, now filling Inspection Details...`);

        // 7. Click Inspection Details tab & fill Visual Inspection
        const inspTab = page.locator('[role="tab"]').filter({ hasText: /Inspection Details/i }).first();
        await inspTab.waitFor({ state: 'visible', timeout: 15000 });
        await inspTab.click();

        const powTrigger = page.locator('button[role="combobox"][name="ARBL_Proof_Of_warranty__c"], button[role="combobox"][aria-label="Proof of Warranty"]').first();
        const powLoaded = await powTrigger.waitFor({ state: 'visible', timeout: 6000 }).then(() => true).catch(() => false);
        if (!powLoaded) {
            await inspTab.click();
            await powTrigger.waitFor({ state: 'visible', timeout: 12000 });
        }

        await selectByLabel(page, 'Proof of Warranty', 'Warranty Card');
        await selectByLabel(page, 'Physical Condition', 'OK');

        const electrolyteVal = String(battery_type).toUpperCase() === 'TW' ? 'NA' : 'OK';
        await selectByLabel(page, 'Electrolyte Level', electrolyteVal);

        const ocvValue = (9 + Math.random() * 3.8).toFixed(2);
        const ocvInput = page.locator('input[name="ARBL_On_receipt_OCV__c"]').first();
        if (await ocvInput.isVisible().catch(() => false)) {
            await ocvInput.scrollIntoViewIfNeeded();
            await ocvInput.click();
            await ocvInput.fill(ocvValue);
            await ocvInput.press('Tab');
        } else {
            await fillInputByLabel(page, 'On Reciept OCV|On Receipt OCV', ocvValue);
        }

        // Save Inspection Details
        await page.getByRole('button', { name: /^Save$/i }).last().click();
        await page.waitForTimeout(3000);

        logger.info(`CRM Case ${generatedCaseNo} + Inspection Details completed`, { ocvValue, extractedMobile });

        return {
            success: true,
            code: 'CRM_CASE_CREATED',
            case_number: generatedCaseNo,
            customer_mobile: extractedMobile,
            ocv_value: ocvValue,
            message: `CRM Case #${generatedCaseNo} created and Inspection Details saved (OCV: ${ocvValue}).`,
        };
    } catch (err) {
        logger.error('CRM Auto-Case failed', { error: err.message });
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

/**
 * Open Salesforce CRM portal in headed Chrome/Brave so operator can log in once.
 */
async function openCrmLogin() {
    await launchHeadedLogin(CRM_HOME_URL);
    return {
        success: true,
        code: 'BROWSER_OPENED',
        message: 'Salesforce CRM portal opened in Brave/Chrome. Please log in and then retry Auto create.',
    };
}

module.exports = {
    createCrmServiceRequest,
    openCrmLogin,
};
