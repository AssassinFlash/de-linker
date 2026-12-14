import { useIsPresent } from "framer-motion";
import { verificationSlot } from "../landing";

export function InquiryVerification() {
	// AnimatePresence keeps closing dialogs mounted. Detach the verification
	// ref when exit starts so a late token cannot submit a dismissed form.
	const visible = useIsPresent();
	return (
		<div data-lp-verification ref={visible ? verificationSlot : undefined} />
	);
}
