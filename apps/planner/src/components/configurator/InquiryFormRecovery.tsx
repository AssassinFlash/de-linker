import type { Configuration } from "../../data/config.ts";
import { ApiError } from "../../data/protocol.ts";
import { __ } from "../../i18n.ts";

export function incompleteHandoff(error: unknown) {
	return (
		error instanceof ApiError &&
		error.status === 422 &&
		error.code === "handoff_incomplete"
	);
}

export function InquiryFormRecovery({
	contact,
	reload,
	refresh,
	blocked,
}: {
	contact: Configuration;
	reload: () => void;
	refresh: (() => void) | undefined;
	blocked: boolean;
}) {
	return (
		<div role="alert">
			<p>
				{refresh
					? __(
							"Update the project report before reviewing your inquiry.",
							"linker-tools",
						)
					: __("The inquiry form could not be loaded.", "linker-tools")}
			</p>
			<button
				className="sc-button"
				type="button"
				disabled={Boolean(refresh) && blocked}
				onClick={refresh ?? reload}
			>
				{refresh
					? __("Update project report", "linker-tools")
					: __("Load inquiry form again", "linker-tools")}
			</button>
			<div className="sc-actions sc-inquiry-contacts">
				{contact?.inquiryUrl && (
					<a href={contact.inquiryUrl}>
						{__("Open inquiry page", "linker-tools")}
					</a>
				)}
				{contact?.contactMailbox && (
					<a href={`mailto:${contact.contactMailbox}`}>
						{contact.contactMailbox}
					</a>
				)}
				{contact?.whatsappUrl && <a href={contact.whatsappUrl}>WhatsApp</a>}
			</div>
		</div>
	);
}
