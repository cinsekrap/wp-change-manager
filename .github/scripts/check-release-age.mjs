// Refuses dependency versions published less than 7 days ago.
//
// Hijacked packages are usually spotted and pulled within days, so waiting avoids most of
// them. Compares the lock files with the commit being merged into and checks each version
// that changed:
//   - it was published at least 7 days ago, going by the registry rather than the lock file
//   - the download address is the one the registry gives
//
// A version may be newer if the one it replaces has a published security advisory. Anything
// else needs a person to add "name@version" to .github/early-updates.json.
//
// Usage: node .github/scripts/check-release-age.mjs [base-ref]   (default HEAD^1)
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const MIN_DAYS = 7;
const base = process.argv[2] ?? 'HEAD^1';
const atBase = (path) => execFileSync('git', ['show', base + ':' + path], { encoding: 'utf8', maxBuffer: 1e8 });
const early = new Set(JSON.parse(readFileSync('.github/early-updates.json', 'utf8')));

const composerPackages = (text) => {
    const lock = JSON.parse(text);
    return [...lock.packages, ...lock['packages-dev']]
        .map((p) => ({ name: p.name, version: p.version, url: p.dist?.url, ref: p.dist?.reference }));
};
const npmPackages = (text) => Object.entries(JSON.parse(text).packages)
    .filter(([path, p]) => path && !p.link)
    .map(([path, p]) => ({
        name: p.name ?? path.slice(path.lastIndexOf('node_modules/') + 13),
        version: p.version, url: p.resolved, ref: p.integrity, bundled: p.inBundle,
    }));
const key = (p) => [p.name, p.version, p.url, p.ref].join(' ');
const changed = (before, after) => {
    const had = new Set(before.map(key));
    return after.filter((p) => !had.has(key(p)));
};

// Packages whose version at the base has a known advisory.
function vulnerableAtBase(files, command, args, names) {
    const dir = mkdtempSync(join(tmpdir(), 'audit-'));
    try {
        for (const f of files) writeFileSync(join(dir, f), atBase(f));
        const { stdout } = spawnSync(command, args, { cwd: dir, encoding: 'utf8', maxBuffer: 1e8 });
        return new Set(names(JSON.parse(stdout)));
    } finally {
        rmSync(dir, { recursive: true, force: true });
    }
}

async function getJson(url) {
    const response = await fetch(url);
    if (!response.ok) throw new Error(url + ' returned ' + response.status);
    return response.json();
}

const registries = {
    composer: async (p) => {
        const data = await getJson('https://repo.packagist.org/p2/' + p.name + '.json');
        const release = data.packages[p.name].find((r) => r.version === p.version);
        return release && {
            published: release['published-time'] ?? release.time,
            genuine: release.dist?.url === p.url && release.dist?.reference === p.ref,
        };
    },
    npm: async (p) => {
        const data = await getJson('https://registry.npmjs.org/' + encodeURIComponent(p.name));
        const release = data.versions[p.version];
        return release && {
            published: data.time[p.version],
            // Files bundled inside another package have no address of their own.
            genuine: p.bundled || (release.dist.tarball === p.url && release.dist.integrity === p.ref),
        };
    },
};

const ecosystems = [
    {
        type: 'composer',
        packages: changed(composerPackages(atBase('composer.lock')), composerPackages(readFileSync('composer.lock', 'utf8'))),
        vulnerable: () => vulnerableAtBase(['composer.json', 'composer.lock'], 'composer',
            ['audit', '--locked', '--format=json', '--abandoned=ignore', '--no-plugins'],
            (r) => Object.keys(r.advisories ?? {})),
    },
    {
        type: 'npm',
        packages: changed(npmPackages(atBase('package-lock.json')), npmPackages(readFileSync('package-lock.json', 'utf8'))),
        vulnerable: () => vulnerableAtBase(['package.json', 'package-lock.json'], 'npm',
            ['audit', '--package-lock-only', '--json'],
            (r) => Object.keys(r.vulnerabilities ?? {})),
    },
];

let failures = 0;
for (const { type, packages, vulnerable } of ecosystems) {
    let fixes;
    for (const p of packages) {
        const label = type + ' ' + p.name + '@' + p.version;
        const release = await registries[type](p);
        if (!release || !release.genuine) {
            console.log('::error::' + label + ' does not match what the registry publishes');
            failures++;
            continue;
        }
        const days = (Date.now() - Date.parse(release.published)) / 864e5;
        if (days >= MIN_DAYS) {
            console.log('ok    ' + label + ' (' + Math.floor(days) + ' days old)');
        } else if (early.has(p.name + '@' + p.version)) {
            console.log('early ' + label + ' is allowed by .github/early-updates.json');
        } else if ((fixes ??= vulnerable()).has(p.name)) {
            console.log('early ' + label + ' replaces a version with a security advisory');
        } else {
            console.log('::error::' + label + ' was published ' + days.toFixed(1) + ' days ago; the minimum is ' + MIN_DAYS);
            failures++;
        }
    }
    if (!packages.length) console.log('No ' + type + ' versions changed');
}
process.exit(failures ? 1 : 0);
