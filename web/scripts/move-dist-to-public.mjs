// Copies the Vite build from web/dist into api/public (no nested dist folder)
// and then removes web/dist. Existing Laravel files in api/public
// (index.php, .htaccess) are left untouched.
import { cp, rm, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const webDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const src = path.join(webDir, 'dist');
const dest = path.resolve(webDir, '..', 'api', 'public');

try {
  await stat(src);
} catch {
  console.error(`Build output not found: ${src}`);
  process.exit(1);
}

// Remove the previous build's hashed assets so stale files do not pile up.
await rm(path.join(dest, 'assets'), { recursive: true, force: true });

await cp(src, dest, { recursive: true, force: true });
await rm(src, { recursive: true, force: true });

console.log(`Moved build files from ${src} to ${dest}`);
