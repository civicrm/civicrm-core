import { build } from 'esbuild';
import { copyFileSync, existsSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';

const out = new URL('../lib/', import.meta.url).pathname;

const result = await build({
  entryPoints: ['entry.js'],
  bundle: true,
  format: 'esm',
  minify: true,
  target: 'es2020',
  legalComments: 'none',
  define: { 'process.env.NODE_ENV': '"production"' },
  outfile: join(out, 'vendor.js'),
  metafile: true,
});

copyFileSync('node_modules/@xyflow/react/dist/style.css', join(out, 'xyflow.css'));
copyFileSync('node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2', join(out, 'inter.woff2'));

// Bundled code is minified without license headers, so collect each package's licence file.
const packages = new Set(['@fontsource-variable/inter']);
for (const input of Object.keys(result.metafile.inputs)) {
  const m = input.match(/node_modules\/((?:@[^/]+\/)?[^/]+)/);
  if (m) {
    packages.add(m[1]);
  }
}
let licenses = '';
for (const name of [...packages].sort()) {
  const dir = join('node_modules', name);
  const pkg = JSON.parse(readFileSync(join(dir, 'package.json'), 'utf8'));
  const file = readdirSync(dir).find((f) => /^licen[sc]e/i.test(f));
  licenses += `${name}@${pkg.version} (${pkg.license})\n${'='.repeat(60)}\n`;
  licenses += file && existsSync(join(dir, file)) ? readFileSync(join(dir, file), 'utf8').trim() : '';
  licenses += '\n\n';
}
writeFileSync(join(out, 'LICENSES.txt'), licenses);
console.log(`Bundled ${packages.size} packages into ${dirname(join(out, 'vendor.js'))}`);
