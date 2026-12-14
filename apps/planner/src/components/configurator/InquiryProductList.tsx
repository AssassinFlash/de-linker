import type { readInquiryForm } from "../../data/draftTransfer.ts";
import { __ } from "../../i18n.ts";
import { InquiryBomLine } from "./InquiryBomLine.tsx";

type Review = ReturnType<typeof readInquiryForm>;
export interface QuantityEditor {
	blocked: boolean;
	plan: (productId: number, displayed: number) => number | null;
	change: (productId: number, planned: number, next: number) => Promise<void>;
	refresh: () => Promise<void>;
}

export function InquiryProductList({
	review,
	reportProjectId,
	quantities,
	pending,
	onBusy,
	onUpdated,
	editConfiguration,
	save,
}: {
	review: Review;
	reportProjectId: string | undefined;
	quantities: QuantityEditor | undefined;
	pending: boolean;
	onBusy: (busy: boolean) => void;
	onUpdated: () => void;
	editConfiguration: (() => void) | undefined;
	save: () => void;
}) {
	if (!review.lines.length) return null;
	return (
		<>
			{!reportProjectId && <h4>{__("Solution draft", "linker-tools")}</h4>}
			{quantities && (
				<p className="sc-muted">
					{__(
						"Adjust the quantities you want to request. The system design stays the same.",
						"linker-tools",
					)}
				</p>
			)}
			<ul className="sc-inquiry-products">
				{review.lines.map((line, index) => {
					const own = line.projectId === reportProjectId && !line.cartKey;
					const editor = own ? quantities : undefined;
					const planned = editor?.plan(line.productId, line.quantity);
					return (
						<li
							key={
								line.cartKey ??
								`${line.projectId ?? "cart"}-${line.productId}-${index}`
							}
						>
							<InquiryBomLine
								showProject={!own}
								line={line}
								edit={review.draftEdit}
								pending={pending || Boolean(editor?.blocked)}
								onBusy={onBusy}
								onUpdated={onUpdated}
								onProjectQuantity={
									editor && typeof planned === "number"
										? async (next) => {
												save();
												await editor.change(line.productId, planned, next);
											}
										: undefined
								}
								onRefreshReport={
									editor && planned === null
										? async () => {
												save();
												await editor.refresh();
											}
										: undefined
								}
								onEditConfiguration={own ? editConfiguration : undefined}
							/>
						</li>
					);
				})}
			</ul>
		</>
	);
}
