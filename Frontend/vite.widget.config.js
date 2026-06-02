import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))

export default defineConfig({
    plugins: [vue()],
    define: {
        // Build en modo librería (IIFE) cargado directo en el navegador:
        // Vite no reemplaza esto automáticamente, y Vue lo usa en runtime.
        // Sin esto: ReferenceError: process is not defined -> widget en blanco.
        'process.env.NODE_ENV': JSON.stringify('production'),
    },
    build: {
        outDir: 'dist-widget',
        emptyOutDir: true,
        lib: {
            entry: path.resolve(__dirname, 'widget/main.js'),
            name: 'SichatWidget',
            formats: ['iife'],
            fileName: () => 'widget.js',
        },
        rollupOptions: {
            output: {
                inlineDynamicImports: true,
            },
        },
        cssCodeSplit: false,
        minify: 'esbuild',
    },
    resolve: {
        alias: {
            '@widget': path.resolve(__dirname, 'widget'),
        },
    },
})
