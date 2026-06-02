import { fileURLToPath, URL } from "node:url";
import { defineConfig, loadEnv } from "vite";
import vue from "@vitejs/plugin-vue";

// Aborta el build si VITE_BASE_URL no está definido o apunta a localhost.
// Evita publicar bundles de producción que hablan con 127.0.0.1.
function assertProductionBaseUrl(mode) {
  if (mode !== 'production') return;

  const env = loadEnv(mode, process.cwd(), 'VITE_');
  const baseUrl = (env.VITE_BASE_URL || '').trim();

  const fail = (msg) => {
    console.error('\n\x1b[31m[vite] %s\x1b[0m\n', msg);
    process.exit(1);
  };

  if (!baseUrl) {
    fail(
      'VITE_BASE_URL no está definido para producción.\n' +
      'Crea Frontend/.env.production con la URL pública del backend, p. ej.:\n' +
      '  VITE_BASE_URL=https://api.tu-dominio.com/'
    );
  }

  if (/127\.0\.0\.1|localhost/i.test(baseUrl)) {
    fail(
      `VITE_BASE_URL apunta a localhost ("${baseUrl}").\n` +
      'Edita Frontend/.env.production con la URL pública del backend antes de hacer build.'
    );
  }

  if (!/^https?:\/\//i.test(baseUrl)) {
    fail(`VITE_BASE_URL debe iniciar con http:// o https:// (actual: "${baseUrl}").`);
  }

  if (!baseUrl.endsWith('/')) {
    fail(`VITE_BASE_URL debe terminar con "/" (actual: "${baseUrl}").`);
  }
}

// https://vitejs.dev/config/
export default defineConfig(({ mode }) => {
  assertProductionBaseUrl(mode);

  return {
    plugins: [
      vue(),
    ],
    resolve: {
      alias: {
        "@": fileURLToPath(new URL("./src", import.meta.url)),
      },
    },
    server: {
      allowedHosts: ['job-front.sidev.online'],
      host: true, // permite conexiones externas
    },
  };
});
