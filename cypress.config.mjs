import { defineConfig } from 'cypress';
import fs from 'node:fs';
import path from 'node:path';

const screenshotsDir = path.resolve('docs/qa/screenshots');
const resultsPath = path.join(screenshotsDir, 'blackbox_results.json');
let recordedResults = [];

function retryFsOp(fn, attempts = 10, waitMs = 35) {
    const sab = new SharedArrayBuffer(4);
    const view = new Int32Array(sab);
    for (let i = 0; i < attempts; i++) {
        try {
            return fn();
        } catch (err) {
            const transient = ['UNKNOWN', 'EBUSY', 'EPERM', 'EACCES'].includes(err?.code);
            if (!transient || i === attempts - 1) {
                throw err;
            }
            Atomics.wait(view, 0, 0, waitMs);
        }
    }
}

function persistResults() {
    fs.mkdirSync(screenshotsDir, { recursive: true });
    const payload = JSON.stringify(recordedResults, null, 2);
    const tmpPath = `${resultsPath}.${process.pid}.tmp`;
    retryFsOp(() => {
        fs.writeFileSync(tmpPath, payload, 'utf-8');
        fs.renameSync(tmpPath, resultsPath);
    });
}

export default defineConfig({
    e2e: {
        baseUrl: 'http://127.0.0.1:8000',
        specPattern: 'cypress/e2e/**/*.cy.{js,mjs,ts}',
        supportFile: false,
        viewportWidth: 1366,
        viewportHeight: 900,
        video: process.env.CYPRESS_QA_VIDEO === 'true' || process.env.CYPRESS_video === 'true',
        trashAssetsBeforeRuns: false,
        screenshotsFolder: 'docs/qa/screenshots',
        screenshotOnRunFailure: true,
        defaultCommandTimeout: 12000,
        requestTimeout: 15000,
        responseTimeout: 15000,
        setupNodeEvents(on) {
            on('before:browser:launch', (browser, launchOptions) => {
                if (browser.name === 'electron' && browser.isHeadless) {
                    launchOptions.preferences.width = 1366;
                    launchOptions.preferences.height = 900;
                    launchOptions.preferences.useContentSize = true;
                } else if (
                    ['chrome', 'chromium', 'edge'].includes(browser.family) &&
                    browser.isHeadless
                ) {
                    launchOptions.args.push('--window-size=1366,900');
                    launchOptions.args.push('--force-device-scale-factor=1');
                }
                return launchOptions;
            });

            on('after:screenshot', (details) => {
                fs.mkdirSync(screenshotsDir, { recursive: true });
                const baseName = details.name
                    ? `${details.name}.png`
                    : path.basename(details.path);
                const targetPath = path.join(screenshotsDir, baseName);

                if (path.resolve(details.path) !== path.resolve(targetPath)) {
                    retryFsOp(() => fs.renameSync(details.path, targetPath));
                    const oldDir = path.dirname(details.path);
                    if (
                        path.resolve(oldDir) !== path.resolve(screenshotsDir) &&
                        fs.existsSync(oldDir) &&
                        fs.readdirSync(oldDir).length === 0
                    ) {
                        fs.rmdirSync(oldDir);
                    }
                }

                return { path: targetPath };
            });

            on('task', {
                resetResults() {
                    recordedResults = [];
                    fs.mkdirSync(screenshotsDir, { recursive: true });
                    return null;
                },
                recordResult(entry) {
                    const idx = recordedResults.findIndex((r) => r.id === entry.id);
                    if (idx >= 0) {
                        recordedResults[idx] = entry;
                    } else {
                        recordedResults.push(entry);
                    }
                    persistResults();
                    return recordedResults.length;
                },
                writeResults() {
                    persistResults();
                    return resultsPath;
                },
            });
        },
    },
});
