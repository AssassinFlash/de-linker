export const composer = /* css */ `
.g-foot {
	flex: 0 1 auto;
	min-height: 0;
	overflow-y: auto;
	overscroll-behavior: contain;
	scroll-padding: 8px;
	background: white;
	border-top: 1px solid #dfe4df;
	padding: 14px 16px 10px;
}
.g-comp {
	display: grid;
	grid-template-columns: minmax(0, 1fr) auto auto;
	gap: 8px;
	align-items: center;
	max-width: 960px;
	margin: 0 auto;
	border: 1px solid #b8c9bf;
	border-radius: 18px;
	background: #fafbf9;
	padding: 8px;
}
.g-comp:focus-within {
	border-color: #08795d;
	box-shadow: 0 0 0 2px #cee8dd;
}
.g-comp-in {
	field-sizing: content;
	resize: none;
	overflow-y: auto;
	min-width: 0;
	width: 100%;
	min-height: 44px;
	max-height: calc(6lh + 20px);
	padding: 10px 8px;
	color: #0b1913;
	background: transparent;
	border: none;
	border-radius: 10px;
	font: inherit;
	font-size: 16px;
	line-height: 24px;
}
.g-comp-in:focus-visible {
	outline: none;
}
.g-comp-in::placeholder {
	color: #62756b;
}
.g-attach-btn,
.g-comp-btn {
	display: flex;
	justify-content: center;
	align-items: center;
	padding: 10px 14px;
	border-radius: 12px;
	font: inherit;
	font-size: 13px;
	line-height: 1.35;
	font-weight: 700;
}
.g-attach-btn {
	background: white;
	color: #0b1913;
	border: 1px solid #c8d3cc;
}
.g-attach-btn:hover {
	border-color: #065f46;
	background: #ecfdf5;
}
.g-comp-btn {
	border: none;
	background: #0b1d16;
	color: white;
}
.g-comp-btn:enabled:hover {
	background: #065f46;
}
.g-comp-btn:disabled {
	opacity: 1;
	background: #e0e8e4;
	color: #51675c;
}
.g-legal {
	display: grid;
	grid-template-columns: minmax(0, 1fr) auto;
	align-items: center;
	gap: 12px;
	max-width: 960px;
	margin: 8px auto 0;
	color: #56685f;
	font-size: 12px;
	line-height: 1.45;
}
.g-help {
	color: #075c47;
	font-size: 13px;
	font-weight: 650;
}
.g-help summary {
	padding: 12px 6px;
	border-radius: 8px;
}
.g-help summary:hover {
	background: #eff6f2;
}
.g-help[open] {
	grid-column: 1/-1;
}
.g-legal:has(.g-help[open]) {
	grid-template-columns: 1fr;
	gap: 0;
}
.g-help:not([open]) nav {
	display: none;
}
.g-help nav {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 4px 8px;
	max-height: min(19dvh, 196px);
	padding: 6px;
	border-radius: 14px;
	border: 1px solid #d7e3dc;
	background: #f6f8f6;
	overflow-y: auto;
	scroll-padding-block: 6px;
}
.g-help a {
	display: flex;
	align-items: center;
	min-height: 44px;
	padding: 6px 10px;
	color: inherit;
	text-align: left;
	border-radius: 8px;
}
.g-help a:hover {
	background: #e0f1e8;
}
.g-foot .g-fault {
	margin: 0 auto 12px;
	max-width: 960px;
}
.g-picks {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 0 auto 8px;
	max-width: 960px;
	max-height: clamp(52px, 14dvh, 112px);
	overflow-y: auto;
	overscroll-behavior: contain;
	padding: 4px;
}
.g-picks .g-opt-btn {
	display: inline-flex;
	align-items: center;
	gap: 12px;
	min-width: 0;
	min-height: 44px;
	max-width: 100%;
	padding: 7px 9px 7px 13px;
	border-radius: 12px;
	border-color: #acd4c5;
	background: #effaf5;
}
.g-pick-name {
	overflow-wrap: anywhere;
	line-height: 1.45;
}
.g-pick-remove {
	flex: none;
	display: grid;
	place-items: center;
	width: 24px;
	height: 24px;
	border-radius: 50%;
	background: #d9efe5;
	color: #143e31;
	font-size: 18px;
}
.g-pick-status {
	padding: 4px 8px 12px;
	font-size: 14px;
	color: #265644;
}
.g-foot:has(.g-help[open]) .g-comp-in {
	max-height: 68px;
}
.g-foot > .g-opt-btn {
	margin-bottom: 8px;
}
@media (max-width: 540px) {
	.g-foot {
		padding: 10px 12px 8px;
	}
	.g-comp {
		grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
	}
	.g-comp-in {
		grid-column: 1/-1;
	}
	.g-attach-btn,
	.g-comp-btn {
		padding-inline: 8px;
	}
	.g-legal {
		font-size: 11.5px;
		gap: 8px;
	}
	.g-help {
		font-size: 12px;
	}
	.g-help summary {
		padding-inline: 2px;
	}
	.g-help nav {
		grid-template-columns: minmax(0, 1fr);
	}
}
@media (max-height: 500px) {
	.g-foot {
		padding: 8px 12px 4px;
	}
	.g-comp {
		padding: 5px;
	}
	.g-comp-in {
		max-height: 68px;
	}
	.g-legal {
		margin-top: 4px;
	}
	/* Reserve the short viewport for help and editing. Keep the conversation
	   mounted at its current scroll position until the visitor returns. */
	.g-shell:has(.g-help[open]) .g-head {
		padding-block: 6px;
	}
	.g-shell:has(.g-help[open]) > :is(.g-stream, .g-ctx-bar) {
		display: none;
	}
	.g-foot:has(.g-help[open]) {
		flex: 1 1 0;
		padding-block: 6px 4px;
	}
	.g-foot:has(.g-help[open]) .g-comp-in {
		max-height: 44px;
	}
}
@media (min-width: 541px) and (max-height: 500px) {
	.g-shell--dock .g-legal:has(.g-help[open]) {
		min-height: 150px;
	}
	.g-legal:has(.g-help[open]) {
		position: relative;
		min-height: 102px;
		margin-top: 6px;
		padding-right: 62%;
	}
	.g-help[open] nav {
		position: absolute;
		inset: 0 0 0 auto;
		grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
		width: 60%;
		max-height: none;
		padding: 4px;
		scroll-padding-block: 4px;
		scroll-snap-type: y proximity;
	}
	.g-help nav a {
		padding-inline: 6px;
		scroll-snap-align: start;
	}
}
`;
