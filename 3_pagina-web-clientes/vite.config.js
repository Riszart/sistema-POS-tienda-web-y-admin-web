import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '');
  const publicUrl = (env.VITE_PUBLIC_URL || '').replace(/\/+$/, '');

  return {
    plugins: [
      react({
        babel: {
          plugins: ['transform-react-pug'],
        },
      }),
      {
        name: 'inject-public-og-url',
        transformIndexHtml(html) {
          return html.replace(/__PUBLIC_URL__/g, publicUrl);
        },
      },
    ],
    server: {
      port: 5174,
      host: true,
    },
  };
});
