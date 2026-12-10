import { defineConfig } from 'vite-plus';

export default defineConfig({
    test: {
        include: ['resources/js/**/*.test.{ts,tsx}'],
    },
});
