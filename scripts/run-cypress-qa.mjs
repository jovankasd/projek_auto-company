import { spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import http from 'node:http';
import net from 'node:net';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT_DIR = path.resolve(__dirname, '..');
const TEMP_DB = path.join(ROOT_DIR, 'storage', 'app', 'qa_e2e_test.sqlite');
const SCREENSHOT_DIR = path.join(ROOT_DIR, 'docs', 'qa', 'screenshots');

function pickFreePort() {
    return new Promise((resolve, reject) => {
        const server = net.createServer();
        server.listen(0, '127.0.0.1', () => {
            const addr = server.address();
            const port = typeof addr === 'object' && addr ? addr.port : 8099;
            server.close(() => resolve(port));
        });
        server.on('error', reject);
    });
}

function buildIsolatedEnv(baseUrl) {
    return {
        ...process.env,
        APP_ENV: 'local',
        APP_DEBUG: 'false',
        APP_URL: baseUrl,
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: TEMP_DB,
        QUEUE_CONNECTION: 'sync',
        MAIL_MAILER: 'log',
        SESSION_DRIVER: 'file',
        CACHE_STORE: 'array',
    };
}

function runCommandSync(cmd, args, env) {
    const res = spawnSync(cmd, args, {
        cwd: ROOT_DIR,
        env,
        stdio: 'inherit',
        shell: false,
    });
    if (res.status !== 0) {
        throw new Error(`Command failed (${res.status}): ${cmd} ${args.join(' ')}`);
    }
}

function waitForServer(url, timeoutMs = 25000) {
    const deadline = Date.now() + timeoutMs;

    return new Promise((resolve, reject) => {
        const probe = () => {
            const req = http.get(url, (res) => {
                res.resume();
                if (res.statusCode && res.statusCode < 500) {
                    resolve();
                    return;
                }
                retry();
            });
            req.on('error', retry);
            req.setTimeout(2000, () => {
                req.destroy();
                retry();
            });
        };

        const retry = () => {
            if (Date.now() > deadline) {
                reject(new Error(`Laravel test server did not respond within ${timeoutMs}ms at ${url}`));
                return;
            }
            setTimeout(probe, 350);
        };

        probe();
    });
}

function killProcessTree(proc) {
    if (!proc || !proc.pid) return;
    if (process.platform === 'win32') {
        spawnSync('taskkill', ['/F', '/T', '/PID', String(proc.pid)], {
            stdio: 'ignore',
        });
    } else {
        try {
            proc.kill('SIGTERM');
        } catch {
            // ignore
        }
    }
}

function cleanupTempDb() {
    for (const suffix of ['', '-wal', '-shm']) {
        const file = `${TEMP_DB}${suffix}`;
        if (fs.existsSync(file)) {
            try {
                fs.unlinkSync(file);
            } catch {
                // ignore
            }
        }
    }
}

async function main() {
    const cliFlags = new Set(process.argv.slice(2));
    const isOpenMode = cliFlags.has('--open');
    const isVideoMode = cliFlags.has('--video');

    fs.mkdirSync(SCREENSHOT_DIR, { recursive: true });
    cleanupTempDb();
    fs.writeFileSync(TEMP_DB, '');

    const port = await pickFreePort();
    const baseUrl = `http://127.0.0.1:${port}`;
    const env = buildIsolatedEnv(baseUrl);

    console.log(`[QA Cypress] Preparing isolated SQLite database & DemoSeeder on ${baseUrl}...`);
    runCommandSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], env);
    runCommandSync('php', ['artisan', 'db:seed', '--class=DemoSeeder', '--force'], env);

    const serverProc = spawn(
        'php',
        ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`, '--no-reload'],
        {
            cwd: ROOT_DIR,
            env,
            stdio: 'ignore',
        },
    );

    const handleTermination = () => {
        killProcessTree(serverProc);
        cleanupTempDb();
        process.exit(130);
    };
    process.once('SIGINT', handleTermination);
    process.once('SIGTERM', handleTermination);

    let exitCode = 1;

    try {
        await waitForServer(baseUrl);

        const cypressCli = path.join(ROOT_DIR, 'node_modules', 'cypress', 'bin', 'cypress');
        if (isVideoMode) {
            env.CYPRESS_QA_VIDEO = 'true';
            const videosDir = path.join(ROOT_DIR, 'cypress', 'videos');
            if (fs.existsSync(videosDir)) {
                for (const entry of fs.readdirSync(videosDir)) {
                    if (entry.endsWith('.mp4')) {
                        try {
                            fs.unlinkSync(path.join(videosDir, entry));
                        } catch {
                            // ignore
                        }
                    }
                }
            }
        }
        const configPairs = [`baseUrl=${baseUrl}`];

        const cypressArgs = isOpenMode
            ? [cypressCli, 'open', '--e2e', '--config', configPairs.join(',')]
            : [cypressCli, 'run', '--spec', 'cypress/e2e/qa_blackbox.cy.js', '--config', configPairs.join(',')];

        console.log(
            isOpenMode
                ? `[QA Cypress] Opening interactive Cypress GUI against ${baseUrl} (close Cypress window to stop & clean up)...`
                : `[QA Cypress] Local Laravel server is ready. Running Cypress headless${isVideoMode ? ' (with video)' : ''}...`,
        );

        const cypressRes = spawnSync(process.execPath, cypressArgs, {
            cwd: ROOT_DIR,
            env,
            stdio: 'inherit',
            shell: false,
        });

        exitCode = cypressRes.status ?? 1;
    } finally {
        process.removeListener('SIGINT', handleTermination);
        process.removeListener('SIGTERM', handleTermination);
        killProcessTree(serverProc);
        await new Promise((r) => setTimeout(r, 400));
        cleanupTempDb();

        const nestedSpecDir = path.join(SCREENSHOT_DIR, 'qa_blackbox.cy.js');
        if (fs.existsSync(nestedSpecDir) && fs.readdirSync(nestedSpecDir).length === 0) {
            fs.rmdirSync(nestedSpecDir);
        }
    }

    process.exit(exitCode);
}

main().catch((err) => {
    console.error('[QA Cypress] Fatal error:', err);
    cleanupTempDb();
    process.exit(1);
});
