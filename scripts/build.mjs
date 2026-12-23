// Arma build/envio-por-zonas.zip y build/update.json. Uso: node scripts/build.mjs [v1.2.3]
import { execFileSync } from 'node:child_process';
import { cpSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';

const root = fileURLToPath(new URL('..', import.meta.url));
const main = readFileSync(join(root, 'plugin/envio-por-zonas.php'), 'utf8');
const header = (name) => (main.match(new RegExp(`\\* ${name}:\\s+(.+)`)) || [])[1]?.trim();
const version = header('Version');
const tag = process.argv[2];

if (header('Update URI').includes('/OWNER/')) throw new Error('Falta el usuario de GitHub en «Update URI» (plugin/envio-por-zonas.php).');
if (tag && tag !== `v${version}`) throw new Error(`La etiqueta ${tag} no coincide con la versión ${version} del plugin.`);

const build = join(root, 'build');
rmSync(build, { recursive: true, force: true });
mkdirSync(build);
cpSync(join(root, 'plugin'), join(build, 'envio-por-zonas'), { recursive: true });
// En Windows, el tar del sistema crea ZIP; el de Git Bash no
if (process.platform === 'win32') execFileSync('C:/Windows/System32/tar.exe', ['-a', '-cf', 'envio-por-zonas.zip', 'envio-por-zonas'], { cwd: build });
else execFileSync('zip', ['-rq', 'envio-por-zonas.zip', 'envio-por-zonas'], { cwd: build });
writeFileSync(join(build, 'update.json'), JSON.stringify({ version, requires: header('Requires at least'), requires_php: header('Requires PHP') }));
console.log(`envio-por-zonas ${version}`);
