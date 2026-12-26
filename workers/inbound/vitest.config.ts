import { cloudflareTest } from '@cloudflare/vitest-plugin';
import { defineConfig } from 'vitest/config';

export default defineConfig({
	plugins: [
		cloudflareTest({
			main: './src/index.ts',
			miniflare: {
				compatibilityDate: '2026-12-01',
				r2Buckets: ['INBOUND'],
				bindings: { MAILROUTE_URL: 'https://mailroute.test', INBOUND_SECRET: 'test-secret' },
			},
		}),
	],
});
