import { cpSync } from "node:fs";
import { resolve } from "node:path";
import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";

const output = resolve("../../plugins/linker-commerce/assets/solution-lp");

export default defineConfig({
	base: "./",
	publicDir: false,
	plugins: [
		react(),
		tailwindcss(),
		{
			name: "landing-page-media",
			writeBundle() {
				cpSync("assets", resolve(output, "media"), {
					recursive: true,
					filter: (path) =>
						!path.endsWith("/fonts") && !path.endsWith(".DS_Store"),
				});
			},
		},
	],
	build: {
		outDir: output,
		emptyOutDir: true,
		cssCodeSplit: false,
		rollupOptions: {
			input: "src/main.tsx",
			output: {
				entryFileNames: "app.js",
				inlineDynamicImports: true,
				assetFileNames: (asset) =>
					asset.name?.endsWith(".css")
						? "app.css"
						: "media/fonts/[name][extname]",
			},
		},
	},
});
