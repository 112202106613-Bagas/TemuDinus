import { cpSync, mkdirSync } from 'node:fs';

// Only publish static files. Laravel reads the original Vite manifest in public/build.
mkdirSync('dist', { recursive: true });
for (const path of ['build/assets', 'img', 'favicon.svg', 'robots.txt']) {
    cpSync('public/' + path, 'dist/' + path, { recursive: true });
}
