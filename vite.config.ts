import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins, loadEnv } from 'vite-plus';

function resolveLocalTlsHost(): string | null {
    const env: Record<string, string | undefined> = loadEnv(
        'development',
        process.cwd(),
        'APP_URL',
    );

    if (!env.APP_URL?.startsWith('https://')) {
        return null;
    }

    try {
        const { hostname } = new URL(env.APP_URL);
        const certificateDirectories = [
            path.resolve(
                os.homedir(),
                'Library/Application Support/Herd/config/valet/Certificates',
            ),
            path.resolve(
                os.homedir(),
                '.config/herd/config/valet/Certificates',
            ),
            path.resolve(os.homedir(), '.config/valet/Certificates'),
            path.resolve(os.homedir(), '.valet/Certificates'),
        ];

        const hasCertificate = certificateDirectories.some(
            (directory) =>
                fs.existsSync(path.resolve(directory, `${hostname}.crt`)) &&
                fs.existsSync(path.resolve(directory, `${hostname}.key`)),
        );

        return hasCertificate ? hostname : null;
    } catch {
        return null;
    }
}

function resolveDockerServerConfig() {
    const devServerHost = process.env.VITE_DEV_SERVER_HOST;
    const hmrHost = process.env.VITE_HMR_HOST;

    if (!devServerHost && !hmrHost) {
        return {};
    }

    const port = Number(process.env.VITE_PORT || 5173);
    const resolvedHmrHost = hmrHost || 'localhost';

    return {
        host: devServerHost || '0.0.0.0',
        port,
        strictPort: true,
        cors: true,
        origin: `http://${resolvedHmrHost}:${port}`,
        hmr: {
            host: resolvedHmrHost,
            port,
        },
    };
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            detectTls: resolveLocalTlsHost(),
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        react({ compiler: true }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        ...resolveDockerServerConfig(),
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/shared/components/ui/**',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/shared/components/ui/**',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
