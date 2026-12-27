import { readFileSync } from 'node:fs';
import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { defineConfig, lazyPlugins } from 'vite-plus';

/*
 * Every built asset carries a content hash in its name, so the web server
 * (LiteSpeed or Apache) lets browsers keep it for a year. The rule is kept in
 * resources/build.htaccess and every build copies it to
 * public/build/.htaccess, so it covers only the build and never the uploaded
 * media (StagingAndWebServerTest and the CI check the copy).
 */
const cacheBuiltAssets = {
    name: 'cache-built-assets',
    apply: 'build',
    generateBundle() {
        this.emitFile({
            type: 'asset',
            fileName: '.htaccess',
            source: readFileSync('resources/build.htaccess', 'utf8'),
        });
    },
};

export default defineConfig({
    plugins: lazyPlugins(() => [
        cacheBuiltAssets,
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/passkeys.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ]),
    server: {
        cors: true,
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/storage/framework/views/**',
                '**/vendor/**',
            ],
        },
    },
});
