#!/usr/bin/env node

/**
 * Build script for the FastComments Joomla package.
 *
 * Produces, in dist/:
 *   - plg_content_fastcomments-<ver>.zip           (individually installable)
 *   - mod_fastcomments_recent_comments-<ver>.zip
 *   - mod_fastcomments_recent_discussions-<ver>.zip
 *   - mod_fastcomments_top_pages-<ver>.zip
 *   - pkg_fastcomments-<ver>.zip                    (the single installable package)
 *
 * The package zip contains the unversioned sub-zips under packages/ plus the
 * package manifest, so the <file> entries in pkg_fastcomments.xml stay stable
 * across releases. The version is read from pkg_fastcomments.xml (single source
 * of truth).
 *
 * Uses the system `zip` binary so there are no npm dependencies.
 */

import { readFileSync, rmSync, mkdirSync, cpSync, existsSync, readdirSync, statSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..');
const extDir = join(root, 'extensions');
const distDir = join(root, 'dist');
const stagingDir = join(distDir, '.staging');
const packagesStaging = join(stagingDir, 'packages');

const pkgManifest = join(here, 'pkg_fastcomments.xml');
const pkgScript = join(here, 'pkg_script.php');

function fail(msg) {
    console.error('build: ' + msg);
    process.exit(1);
}

function ensureZip() {
    try {
        execFileSync('zip', ['-v'], { stdio: 'ignore' });
    } catch (e) {
        fail('the `zip` command is required but was not found on PATH.');
    }
}

/** Zip the CONTENTS of srcDir into destZip (manifest ends up at the zip root). */
function zipContents(srcDir, destZip) {
    if (existsSync(destZip)) {
        rmSync(destZip);
    }
    execFileSync(
        'zip',
        ['-r', '-X', '-q', destZip, '.', '-x', '.DS_Store', '-x', '*/.DS_Store', '-x', '.git/*'],
        { cwd: srcDir, stdio: 'inherit' }
    );
}

function readVersion() {
    const xml = readFileSync(pkgManifest, 'utf8');
    const m = xml.match(/<version>\s*([^<]+?)\s*<\/version>/);
    if (!m) {
        fail('could not find <version> in pkg_fastcomments.xml');
    }
    return m[1].trim();
}

function main() {
    ensureZip();

    if (!existsSync(pkgManifest)) {
        fail('missing packaging/pkg_fastcomments.xml');
    }

    const version = readVersion();
    console.log(`build: FastComments Joomla package v${version}`);

    // Fresh dist + staging. Clear the directory's CONTENTS rather than removing
    // the directory itself, so a live bind mount (e.g. the Docker test env) into
    // dist/ stays valid across rebuilds.
    mkdirSync(distDir, { recursive: true });
    for (const entry of readdirSync(distDir)) {
        rmSync(join(distDir, entry), { recursive: true, force: true });
    }
    mkdirSync(packagesStaging, { recursive: true });

    // Each extension folder -> one sub-zip (manifest at root).
    const extensions = readdirSync(extDir).filter((name) => statSync(join(extDir, name)).isDirectory());
    if (extensions.length === 0) {
        fail('no extensions found under extensions/');
    }

    for (const name of extensions) {
        const nestedZip = join(packagesStaging, `${name}.zip`);
        zipContents(join(extDir, name), nestedZip);
        // Versioned, individually installable copy.
        cpSync(nestedZip, join(distDir, `${name}-${version}.zip`));
        console.log(`  + ${name}`);
    }

    // Package wrapper: manifest + install script + packages/*.zip.
    cpSync(pkgManifest, join(stagingDir, 'pkg_fastcomments.xml'));
    if (existsSync(pkgScript)) {
        cpSync(pkgScript, join(stagingDir, 'pkg_script.php'));
    }

    const pkgZip = join(distDir, `pkg_fastcomments-${version}.zip`);
    zipContents(stagingDir, pkgZip);
    console.log(`  = pkg_fastcomments-${version}.zip`);

    // Stable-named copy so the Docker test compose file need not track the version.
    cpSync(pkgZip, join(distDir, 'pkg_fastcomments.zip'));

    // Clean up the staging tree; leave only the final artifacts.
    rmSync(stagingDir, { recursive: true, force: true });

    console.log(`build: done -> ${distDir}`);
}

main();
