import { cpSync, readdirSync } from "node:fs";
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
			name: "landing-page-components",
			generateBundle(_, bundle) {
				// This app has one shipping entry. A file in its build manifest or
				// in a standalone test does not prove that buyers can load it.
				const modules = new Set<string>();
				for (const file of Object.values(bundle)) {
					if (file.type !== "chunk") continue;
					for (const [id, info] of Object.entries(file.modules)) {
						if (info.renderedLength > 0) modules.add(id);
					}
				}
				const directory = resolve("src/components");
				const missing = readdirSync(directory, { recursive: true })
					.filter(
						(p) => p.endsWith(".tsx") && !modules.has(resolve(directory, p)),
					)
					.sort();
				if (missing.length) {
					this.error(
						"No shipped landing component code: " + missing.join(", "),
					);
				}
			},
		},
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
