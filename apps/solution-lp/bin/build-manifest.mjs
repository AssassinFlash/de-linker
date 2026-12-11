import { createHash } from "node:crypto";
import { readdirSync, readFileSync, writeFileSync } from "node:fs";
import { join, relative } from "node:path";
import { fileURLToPath } from "node:url";

const root = fileURLToPath(new URL("..", import.meta.url));
const output = join(root, "../../plugins/linker-commerce/assets/solution-lp");
const manifest = "build-manifest.json";

function files(base, dir) {
	return readdirSync(join(base, dir), { withFileTypes: true })
		.filter((entry) => !entry.name.startsWith("."))
		.flatMap((entry) => {
			const path = join(dir, entry.name);
			return entry.isDirectory() ? files(base, path) : [path];
		});
}

function hashes(base, paths) {
	return Object.fromEntries(
		paths.sort().map((path) => [
			path,
			createHash("sha256")
				.update(readFileSync(join(base, path)))
				.digest("hex"),
		]),
	);
}

const inputs = [
	"package.json",
	"package-lock.json",
	"tsconfig.json",
	"vite.config.ts",
	...files(root, "src"),
	...files(root, "assets"),
	...files(root, "bin"),
];
const outputs = files(output, "").filter((path) => path !== manifest);
const snapshot =
	JSON.stringify(
		{ sources: hashes(root, inputs), build: hashes(output, outputs) },
		null,
		2,
	) + "\n";
const path = join(output, manifest);
if (process.argv[2] === "write") {
	writeFileSync(path, snapshot);
} else if (
	process.argv[2] !== "check" ||
	readFileSync(path, "utf8") !== snapshot
) {
	throw new Error(
		"Rebuild the solution landing page to synchronize " + relative(root, path),
	);
}
