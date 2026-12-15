import { existsSync } from 'node:fs';
import { defineConfig } from 'astro/config';

if (existsSync('.env')) {
    process.loadEnvFile();
}

export default defineConfig({
    site: process.env.MARKETING_URL || 'https://arcanesites.com',
    output: 'static',
    build: { format: 'directory' },
});
