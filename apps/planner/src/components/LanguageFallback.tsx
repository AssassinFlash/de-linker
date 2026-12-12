import { __ } from "../i18n.ts";

export function LanguageFallback({ href }: { href: string }) {
	return href ? (
		<>
			{__("Your entries will stay on this page.", "linker-tools")}{" "}
			<a href={href} target="_blank" rel="noopener noreferrer">
				{__("Open the other language in a new tab", "linker-tools")}
			</a>
		</>
	) : (
		__(
			"Your browser could not save your entries. Stay on this page to avoid losing them.",
			"linker-tools",
		)
	);
}
