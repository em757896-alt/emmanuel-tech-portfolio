import tailwindcss from '@tailwindcss/vite';
import { sveltekit } from '@sveltejs/kit/vite';
import adapter from '@sveltejs/adapter-static';
import { defineConfig } from 'vite';

export default defineConfig({
	base: '/pos/',
	plugins: [tailwindcss(), sveltekit({
		adapter: adapter({ pages: 'build', assets: 'build', fallback: 'index.html', precompress: false, strict: false }),
		paths: { base: '/pos' }
	})],
	server: { proxy: { '/pos/api': 'http://localhost:8080' } }
});
