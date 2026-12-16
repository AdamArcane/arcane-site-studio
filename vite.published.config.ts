import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite-plus';

// The server copy of published pages: one Node script with its dependencies
// inside, run by App\Publishing\PageRenderer. Run after the main build.
export default defineConfig({
    plugins: [react({ compiler: true })],
    resolve: {
        alias: { '@': new URL('./resources/js', import.meta.url).pathname },
    },
    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
    publicDir: false,
    ssr: { noExternal: true },
    build: {
        ssr: 'resources/js/published-server.tsx',
        outDir: 'bootstrap/published',
    },
});
