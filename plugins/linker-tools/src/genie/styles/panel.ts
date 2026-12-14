export const panel = /* css */ `
.g-dialog {
	position: fixed;
	inset: auto 22px max(36px, calc(var(--consent-inset) + 12px)) auto;
	width: min(440px, 100vw - 44px);
	height: min(700px, 100dvh - max(64px, var(--consent-inset) + 32px));
	max-width: none;
	max-height: none;
	margin: 0;
	padding: 0;
	border: none;
	background: transparent;
	color: inherit;
	font: inherit;
	overflow: visible;
}
.g-dialog::backdrop {
	background: rgb(11 29 22 / 62%);
}
.g-shell {
	display: flex;
	flex-direction: column;
	width: 100%;
	min-width: 0;
	height: 100%;
	overflow: hidden;
	border-radius: 24px;
	border: 1px solid rgb(11 29 22 / 14%);
	background: #f6f5f0;
	box-shadow: 0 24px 72px rgb(4 15 10 / 23%);
}
.g-head {
	display: flex;
	flex: none;
	align-items: center;
	justify-content: space-between;
	gap: 14px;
	padding: 16px 18px;
	background: #0b1d16;
	color: white;
}
.g-head-id {
	display: flex;
	align-items: center;
	gap: 12px;
	min-width: 0;
}
.g-head-dot {
	flex: none;
	width: 9px;
	height: 9px;
	border-radius: 50%;
	background: #34d399;
	box-shadow: 0 0 0 4px rgb(52 211 153 / 20%);
}
.g-head-title {
	font-size: 15px;
	font-weight: 700;
	line-height: 1.35;
	text-wrap: balance;
}
.g-head-sub {
	margin-top: 4px;
	font:
		11px/1.4 ui-monospace,
		monospace;
	color: #c5dbd1;
}
.g-head-btns {
	display: flex;
	align-items: center;
	gap: 8px;
	flex: none;
}
.g-hbtn {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 44px;
	min-width: 44px;
	padding: 8px 12px;
	border-radius: 12px;
	border: 1px solid rgb(255 255 255 / 22%);
	background: rgb(255 255 255 / 8%);
	color: white;
	font-size: 12px;
	font-weight: 600;
	text-decoration: none;
}
button.g-hbtn[aria-label] {
	padding: 0;
	font-size: 22px;
	line-height: 1;
}
.g-hbtn:hover {
	background: rgb(52 211 153 / 20%);
}
.g-hbtn:focus-visible {
	outline-color: #6ee7b7;
}
.g-ctx-bar {
	flex: none;
	max-height: min(64px, 12dvh);
	overflow: auto;
	padding: 9px 18px;
	border-bottom: 1px solid #dce8e1;
	color: #085e45;
	background: #eff6f2;
	font-size: 12px;
	font-weight: 600;
}
.g-stream {
	flex: 1 1 0;
	min-height: 0;
	--stream-inset: 20px;
	padding-inline: 20px;
	overflow-y: auto;
	scroll-padding-block: 12px;
}
.g-stream-inner {
	/* Keep vertical whitespace inside the content so a pinned comparison
	   header touches the viewport edge throughout the scroll. */
	padding-block: var(--stream-inset);
	width: 100%;
	min-width: 0;
	max-width: 960px;
	margin: auto;
	display: flex;
	flex-direction: column;
	gap: 16px;
}
.g-fault {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 14px;
	padding: 18px;
	border-radius: 16px;
	border: 1px solid #efd198;
	background: #fff9eb;
	color: #793f0d;
	font-size: 14px;
	line-height: 1.55;
}
.g-fault-btn {
	padding: 10px 20px;
	border: none;
	border-radius: 12px;
	background: #0b1d16;
	color: white;
	font-size: 13px;
	font-weight: 700;
}
.g-fault-btn:hover {
	background: #065f46;
}

/* Failed requests can leave an empty assistant turn between the question
   and its retry actions. It must not open a second row of whitespace. */
.g-stream-inner:has(> .g-fault) > .g-turn-ai:empty {
	display: none;
}

/* Keep the explanation and both recovery actions in the visible thread. */
@media (max-height: 640px) {
	.g-stream-inner:has(> .g-fault) {
		gap: 8px;
	}
	.g-stream-inner:has(> .g-fault) > .g-turn-user {
		padding-block: 5px;
	}
	.g-shell:has(.g-stream-inner > .g-fault) .g-head {
		padding-block: 6px;
	}
	.g-shell .g-stream:has(.g-stream-inner > .g-fault) {
		--stream-inset: 6px;
		padding-inline: 10px;
	}
	.g-stream-inner > .g-fault {
		gap: 8px;
		padding: 6px 10px;
		line-height: 1.3;
	}
	.g-stream-inner > .g-fault .g-fault-btn {
		padding-inline: 8px;
	}
	.g-stream-inner > .g-fault .g-link {
		max-width: 126px;
	}
}
@media (min-width: 500px) and (max-height: 640px) {
	.g-stream-inner > .g-fault {
		display: grid;
		grid-template-columns: minmax(0, 1fr) auto auto;
	}
}
@media (max-width: 540px) and (max-height: 640px) {
	/* Keep the notice in the page flow on the narrowest screens. */
	.g-shell--workspace:has(.g-stream-inner > .g-fault):not(:has(.g-help[open])) {
		height: auto;
		min-height: var(--thread-height);
	}
	.g-shell .g-stream:has(.g-stream-inner > .g-fault) {
		flex-basis: 104px;
		min-height: 104px;
	}
}
@media (max-width: 499px) and (max-height: 640px) {
	.g-stream-inner > .g-fault > span {
		flex-basis: 100%;
	}
	.g-shell .g-stream:has(.g-stream-inner > .g-fault) {
		min-height: 152px;
	}
}
@media (min-width: 500px) and (max-width: 540px) and (max-height: 640px) {
	.g-shell:has(.g-stream-inner > .g-fault) .g-comp {
		grid-template-columns: minmax(0, 1fr) auto auto;
	}
	.g-shell:has(.g-stream-inner > .g-fault) .g-comp-in {
		grid-column: auto;
	}
}

@media (min-width: 500px) and (max-height: 420px) {
	.g-shell--workspace:has(.g-stream-inner > .g-fault):not(:has(.g-help[open])) {
		height: auto;
		min-height: var(--thread-height);
	}
	.g-shell--workspace .g-stream:has(.g-stream-inner > .g-fault) {
		flex-basis: 118px;
		min-height: 118px;
	}
	.g-shell--workspace .g-stream-inner > .g-fault .g-fault-btn {
		max-width: 106px;
		padding-block: 4px;
	}
}

/* Failure and startup have no transcript. Size the panel to its contents. */
.g-dialog:has(.g-shell > :is(.g-fault, .g-ai-card)) {
	height: fit-content;
	max-height: calc(100dvh - var(--consent-inset) - 44px);
}
.g-shell > :is(.g-fault, .g-ai-card) {
	margin: 20px;
	overflow: auto;
}
.g-shell > .g-fault {
	align-items: flex-start;
	flex-direction: column;
	flex-wrap: nowrap;
}
.g-shell > .g-fault .g-fault-btn {
	flex: none;
}
.g-dialog > .g-shell:has(> .g-fault, > .g-ai-card) {
	max-height: inherit;
	height: auto;
}
@media (max-width: 859px) {
	.g-dialog {
		inset: 0 0 auto;
		width: 100%;
		height: calc(100dvh - var(--consent-inset));
	}
	.g-dialog > .g-shell {
		border-radius: 0;
		border: none;
		padding-block: env(safe-area-inset-top) env(safe-area-inset-bottom);
	}
	.g-dialog:has(.g-shell > :is(.g-fault, .g-ai-card)) {
		inset: 0 0 var(--consent-inset);
		width: min(440px, 100% - 24px);
		margin: auto;
	}
	.g-dialog > .g-shell:has(> .g-fault, > .g-ai-card) {
		border-radius: 20px;
		padding: 0;
	}
}
@media (max-width: 480px) {
	.g-head {
		padding: 14px;
		gap: 10px;
	}
	.g-head-id {
		gap: 9px;
	}
	.g-head-title {
		font-size: 14px;
	}
	.g-head-sub {
		font-size: 10.5px;
	}
	.g-stream {
		--stream-inset: 14px;
		padding-inline: 14px;
	}
	.g-shell > :is(.g-fault, .g-ai-card) {
		margin: 14px;
	}
}
@media (max-width: 359px) {
	.g-head-dot {
		display: none;
	}
	.g-hbtn {
		padding-inline: 9px;
	}
}
@media (max-height: 500px) {
	.g-head {
		padding-block: 8px;
	}
	.g-ctx-bar {
		padding-block: 5px;
	}
	.g-stream {
		--stream-inset: 12px;
	}
}
`;
