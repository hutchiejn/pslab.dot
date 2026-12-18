import fs from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import path from 'path';

function normalizeMinEntryNames() {
    return {
        name: 'normalize-min-entry-names',
        closeBundle() {
            const outputDirectory = path.resolve(__dirname, '../assets/build');
            const manifestPath = path.join(outputDirectory, '.vite', 'manifest.json');

            if (!fs.existsSync(manifestPath)) {
                return;
            }

            const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
            let manifestUpdated = false;

            for (const entry of Object.values(manifest)) {
                if (!entry?.isEntry || typeof entry.file !== 'string' || !entry.file.endsWith('.min2.js')) {
                    continue;
                }

                const normalizedFileName = entry.file.replace(/\.min2\.js$/, '.min.js');
                const currentFilePath = path.join(outputDirectory, entry.file);
                const normalizedFilePath = path.join(outputDirectory, normalizedFileName);

                if (!fs.existsSync(currentFilePath) || fs.existsSync(normalizedFilePath)) {
                    continue;
                }

                fs.renameSync(currentFilePath, normalizedFilePath);
                entry.file = normalizedFileName;
                manifestUpdated = true;
            }

            if (manifestUpdated) {
                fs.writeFileSync(manifestPath, JSON.stringify(manifest, null, 2));
            }
        }
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // JavaScript entry points
                'resources/js/app.js',
                'resources/js/bot-create.js',
                'resources/js/bot-show.js',
                'resources/js/checkout.js',
                'resources/js/user.js',
                'resources/js/admin.js',
                'resources/js/auth.js',
                'resources/js/main.js',
                'resources/js/legal.js',
                // CSS entry points
                'resources/css/app.css',
                'resources/css/main.css',
                'resources/css/auth.css',
                'resources/css/admin.css'
            ],
            refresh: true
        }),
        normalizeMinEntryNames()
    ],
    resolve: {
        alias: {
            '~bootstrap': path.resolve(__dirname, 'node_modules/bootstrap'),
            'jquery': path.resolve(__dirname, 'node_modules/jquery'),
            'datatables.net': path.resolve(__dirname, 'node_modules/datatables.net/js/dataTables.mjs')
        }
    },
    build: {
        outDir: '../assets/build',
        assetsDir: '',
        emptyOutDir: true,
        manifest: true,
        rollupOptions: {
            output: {
                entryFileNames: '[name].min.js',
                chunkFileNames: '[name]-[hash].min.js',
                assetFileNames: (assetInfo) => {
                    const assetName = assetInfo.name ?? 'asset';
                    const extension = path.extname(assetName);
                    const baseName = path.basename(assetName, extension);

                    if (extension === '.css') {
                        return `${baseName}.min${extension}`;
                    }

                    return `${baseName}-[hash]${extension}`;
                },
                manualChunks: (id) => {
                    // Preserve the existing bundle grouping while keeping
                    // public entry file names free for *.min.js output.
                    if (
                        id.includes('assets/landing/js/') ||
                        id.includes('assets/extra/js/extra.js') ||
                        id.includes('tool-usage-handler') ||
                        id.includes('fingerprint-tracker')
                    ) {
                        return 'app-shared';
                    }
                    if (id.includes('performance-calculator') || id.includes('performance-tables') || id.includes('tradingview-analyzer-integration') || id.includes('access-management') || id.includes('trading-analysis') || id.includes('extensions') || id.includes('home') || id.includes('script-view') || id.includes('access-status-manager') || id.includes('access-status-badge') || id.includes('access-status-panel')) {
                        return 'user-shared';
                    }
                    if (id.includes('admin-script-metrics')) {
                        return 'admin-shared';
                    }
                    if (id.includes('assets/auth/js/')) {
                        return 'auth-shared';
                    }
                    if (id.includes('assets/main/js/')) {
                        return 'main-shared';
                    }
                    if (id.includes('legal-pages')) {
                        return 'legal-shared';
                    }
                    return undefined;
                }
            }
        }
    },
    server: {
        host: 'localhost',
        port: 5173,
        strictPort: true,
        hmr: {
            host: 'localhost'
        }
    }
});
