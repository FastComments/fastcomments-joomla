#!/usr/bin/env node

/**
 * Boots a fresh Joomla test stack, installs dist/pkg_fastcomments.zip, seeds it
 * and runs test/integration/. Build first with `npm run build`.
 *
 *   JOOMLA_IMAGE=joomla:6.2-php8.3-apache node test/run-integration.mjs
 *
 * Flags:
 *   --reuse   keep a running stack and only reinstall + reseed
 *   --down    remove the stack afterwards
 */

import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { SITE, compose, fixture, sleep } from './integration/helpers.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const args = new Set(process.argv.slice(2));

function step(msg) {
    console.log(`\n== ${msg}`);
}

function exec(...command) {
    return compose(['exec', '-T', '-u', 'www-data', 'joomla', ...command]);
}

async function waitForSite(timeoutMs = 300_000) {
    const deadline = Date.now() + timeoutMs;
    while (Date.now() < deadline) {
        try {
            const res = await fetch(SITE + '/', { redirect: 'manual' });
            if (res.status === 200 && (await res.text()).includes('FastComments Test')) {
                return;
            }
        } catch (e) {
            // Not up yet.
        }
        await sleep(3000);
    }
    throw new Error(`Joomla did not come up at ${SITE}`);
}

async function main() {
    if (!existsSync(join(root, 'dist', 'pkg_fastcomments.zip'))) {
        throw new Error('dist/pkg_fastcomments.zip is missing: run `npm run build` first');
    }

    // Images Docker Hub does not have, such as fastcomments-joomla-test:4.4-php7.4,
    // are built from test/images/joomla-<tag>.
    const image = process.env.JOOMLA_IMAGE || 'joomla:5.4-php8.3-apache';
    const local = image.match(/^fastcomments-joomla-test:(.+)$/);
    if (local && !args.has('--reuse')) {
        step(`building ${image}`);
        execFileSync('docker', ['build', '-q', '-t', image, join(root, 'test', 'images', `joomla-${local[1]}`)], { stdio: 'inherit' });
    }

    if (!args.has('--reuse')) {
        step(`starting a fresh stack (${image})`);
        compose(['down', '-v', '--remove-orphans'], { stdio: 'inherit' });
        compose(['up', '-d', '--quiet-pull'], { stdio: 'inherit' });
    }

    step('waiting for the unattended Joomla install');
    await waitForSite();
    console.log('Joomla ' + exec('php', '-r', 'define("_JEXEC", 1); define("JPATH_PLATFORM", 1); require "/var/www/html/libraries/src/Version.php"; echo (new Joomla\\CMS\\Version())->getShortVersion();').trim()
        + ' on PHP ' + exec('php', '-r', 'echo PHP_VERSION;').trim());

    step('installing the package');
    exec('cp', '/opt/extensions/pkg_fastcomments.zip', '/var/www/html/tmp/pkg_fastcomments.zip');
    console.log(exec('php', '/var/www/html/cli/joomla.php', 'extension:install', '--path=/var/www/html/tmp/pkg_fastcomments.zip', '--no-interaction'));

    step('configuring mail and seeding');
    for (const setting of ['mailer=smtp', 'smtphost=mailpit', 'smtpport=1025', 'smtpauth=0', 'smtpsecure=none', 'mailonline=1', 'error_reporting=maximum']) {
        exec('php', '/var/www/html/cli/joomla.php', 'config:set', setting, '--no-interaction');
    }
    console.log(fixture('seed.php'));

    step('running the integration tests');
    const result = spawnSync(process.execPath, ['--test', '--test-concurrency=1', 'test/integration/*.test.mjs'], {
        cwd: root,
        stdio: 'inherit',
        env: process.env,
    });

    const logs = exec('sh', '-c', 'cat /var/www/html/administrator/logs/*.php 2>/dev/null | tail -n 40 || true');
    if (logs.trim()) {
        step('Joomla logs (tail)');
        console.log(logs);
    }

    if (args.has('--down')) {
        compose(['down', '-v'], { stdio: 'inherit' });
    }
    process.exit(result.status ?? 1);
}

main().catch((e) => {
    console.error(e.stack || e.message);
    try {
        console.error(execFileSync('docker', ['compose', '-f', join(root, 'test', 'docker-compose.yml'), 'logs', '--tail', '60', 'joomla'], { encoding: 'utf8' }));
    } catch (ignored) {
        // No stack to read.
    }
    process.exit(1);
});
