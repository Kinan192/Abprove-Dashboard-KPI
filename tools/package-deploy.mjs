// Builds dist/abprove-deploy.zip for shared hosting (cPanel): front-end assets built, PHP dependencies without
// dev packages, no secrets or local data. Usage: npm run deploy:package
// Composer: `composer` on PATH, or set COMPOSER_PHAR to a composer.phar (for example Laragon's).
import { spawnSync } from 'node:child_process';
import {
    cpSync,
    existsSync,
    mkdirSync,
    readdirSync,
    rmSync,
    statSync,
    writeFileSync,
} from 'node:fs';
import path from 'node:path';
import { projectRoot } from './project-identity.mjs';

const dist = path.join(projectRoot, 'dist');
const stage = path.join(dist, 'deploy', 'abprove');
const zip = path.join(dist, 'abprove-deploy.zip');

/** Paths (relative, forward slashes) never shipped: secrets, local data, dependencies installed on the server. */
const EXCLUDE = [
    /^\.git(\/|$)/,
    /^\.claude(\/|$)/,
    /^\.vscode(\/|$)/,
    /^\.idea(\/|$)/,
    /^dist(\/|$)/,
    /^audit-data(\/|$)/,
    /^node_modules(\/|$)/,
    /(^|\/)node_modules(\/|$)/,
    /^vendor(\/|$)/,
    /^tests(\/|$)/,
    /^\.env$/,
    /^\.env\.(?!example$|production\.example$)/,
    /^public\/hot$/,
    /^public\/storage(\/|$)/,
    /^bootstrap\/cache\/(?!\.gitkeep$)/,
    /^storage\/app\/private\/(?!\.gitkeep$)/,
    /^storage\/logs\/(?!\.gitkeep$)/,
    /^storage\/framework\/(cache|sessions|views|testing)\/(?!\.gitkeep$)/,
];

function run(command, args, cwd = projectRoot) {
    console.log(`> ${[command, ...args].join(' ')}`);
    const result = spawnSync(command, args, {
        cwd,
        stdio: 'inherit',
        shell: process.platform === 'win32',
    });
    if (result.status !== 0)
        throw new Error(`${command} gagal (kode ${result.status}).`);
}

function composer(args) {
    const phar =
        process.env.COMPOSER_PHAR ||
        (existsSync('C:/laragon/bin/composer/composer.phar')
            ? 'C:/laragon/bin/composer/composer.phar'
            : null);
    if (phar) return run('php', [phar, ...args], stage);
    return run('composer', args, stage);
}

console.log('1/4 Build aset front-end');
run('npm', ['run', 'build']);

console.log('2/4 Salin file project');
rmSync(path.join(dist, 'deploy'), { recursive: true, force: true });
rmSync(zip, { force: true });
mkdirSync(stage, { recursive: true });
const shipped = (source) =>
    !EXCLUDE.some((pattern) =>
        pattern.test(path.relative(projectRoot, source).replaceAll('\\', '/')),
    );
// Copied entry by entry: dist/ (the destination) lives inside the project.
for (const entry of readdirSync(projectRoot)) {
    const source = path.join(projectRoot, entry);
    if (shipped(source))
        cpSync(source, path.join(stage, entry), {
            recursive: true,
            filter: shipped,
        });
}
// Empty runtime folders Laravel writes to.
for (const dir of [
    'bootstrap/cache',
    'storage/app/private',
    'storage/logs',
    'storage/framework/cache',
    'storage/framework/sessions',
    'storage/framework/views',
]) {
    mkdirSync(path.join(stage, dir), { recursive: true });
    if (!existsSync(path.join(stage, dir, '.gitkeep')))
        writeFileSync(path.join(stage, dir, '.gitkeep'), '');
}

console.log('3/4 Dependensi PHP produksi (tanpa paket pengembangan)');
composer([
    'install',
    '--no-dev',
    '--optimize-autoloader',
    '--no-interaction',
    '--no-progress',
    '--no-scripts',
]);

console.log('4/4 Buat zip');
// The archive holds one folder: abprove/. Windows' own tar (bsdtar) writes zip with -a; elsewhere `zip` is used.
const archive =
    process.platform === 'win32'
        ? spawnSync(
              path.join(
                  process.env.SystemRoot || 'C:/Windows',
                  'System32',
                  'tar.exe',
              ),
              ['-a', '-c', '-f', '../abprove-deploy.zip', 'abprove'],
              { cwd: path.join(dist, 'deploy'), stdio: 'inherit' },
          )
        : spawnSync('zip', ['-qr', '../abprove-deploy.zip', 'abprove'], {
              cwd: path.join(dist, 'deploy'),
              stdio: 'inherit',
          });
if (archive.status !== 0)
    throw new Error(`Gagal membuat zip (kode ${archive.status}).`);
const size = (statSync(zip).size / 1024 / 1024).toFixed(1);
console.log(
    `\nSelesai: ${path.relative(projectRoot, zip)} (${size} MB). Ikuti docs/deploy/DEPLOY-CPANEL.md.`,
);
