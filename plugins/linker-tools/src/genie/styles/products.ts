export const products = /* css */ `
.g-ai-card:has(+ .g-grounding) {
	padding-block: 8px;
}
.g-cards {
	display: grid;
	grid-template-columns: minmax(0, 1fr);
	gap: 12px;
}
.g-pcard {
	container: product / inline-size;
	display: flex;
	background: white;
	border: 1px solid #d9e5df;
	border-radius: 16px;
	padding: 14px;
}
.g-pcard:hover, .g-pcard:focus-within {
	border-color: #548579;
}
.g-pcard-body {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 10px;
}
.g-pcard-heading {
	display: flex;
	align-items: center;
	gap: 12px;
}
.g-pcard-heading > div {
	min-width: 0;
	overflow-wrap: anywhere;
}
.g-pcard-pedestal {
	width: 72px;
	height: 88px;
	flex: none;
	border-radius: 12px;
	background: #f5f6f2;
	padding: 6px;
	display: grid;
	place-items: center;
	grid-template: 100% / 100%;
}
.g-pcard-pedestal > * {
	grid-area: 1 / 1;
}
.g-pcard-pedestal span {
	display: grid;
	justify-items: center;
	gap: 6px;
	max-width: 100%;
	color: #31675b;
	font-size: 12px;
	font-weight: 700;
	line-height: 1.35;
	overflow-wrap: anywhere;
	text-align: center;
	text-wrap: balance;
}
.g-pcard-pedestal span + img {
	opacity: 0;
}
.g-pcard-pedestal img {
	max-width: 100%;
	max-height: 100%;
	object-fit: contain;
	mix-blend-mode: multiply;
}
.g-pcard-sku {
	display: block;
	font: 600 11px/1.5 'JetBrains Mono', monospace;
	color: #47645d;
}
.g-pcard-title {
	display: flex;
	align-items: center;
	min-height: 44px;
	font-size: 15px;
	font-weight: 700;
	color: #103b32;
	text-decoration: none;
	line-height: 1.4;
	text-wrap: balance;
}
.g-pcard-title:hover { text-decoration: underline; }
.g-pcard-specs {
	display: grid;
	gap: 5px;
	margin: 0;
	padding-block: 8px;
	border-block: 1px solid #e4ece8;
	color: #465d55;
	font-size: 13px;
	line-height: 1.5;
}
.g-pcard-specs > div {
	display: grid;
	grid-template-columns: minmax(0, 1fr) fit-content(52%);
	gap: 10px;
	align-items: baseline;
}
.g-pcard-specs dd {
	margin: 0;
	text-align: right;
	color: #123b32;
	font-weight: 600;
	font-variant-numeric: tabular-nums;
	text-wrap: balance;
}
.g-pcard-availability {
	display: block;
	padding: 8px 10px;
	border-radius: 8px;
	background: #edf7f4;
	color: #214f45;
	font-size: 13px;
	line-height: 1.5;
	overflow-wrap: anywhere;
}
.g-pcard-acts {
	margin-top: auto;
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
.g-pcard-acts:empty { display: none; }
.g-pcard-cta, .g-pcard-draft, .g-pcard-save {
	flex: 1 1 auto;
	max-width: 100%;
	min-height: 44px;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	text-align: center;
	border-radius: 12px;
	padding: 6px 10px;
	font-size: 13px;
	font-weight: 700;
	line-height: 1.4;
}
.g-pcard-cta {
	background: #0b1d16;
	color: white;
	text-decoration: none;
}
.g-pcard-draft {
	border: 1px solid #99cfbb;
	background: #ecfdf5;
	color: #065f46;
}
.g-pcard-save {
	background: #fff;
	border: 1px solid #b8cbc6;
	color: #153d34;
	text-decoration: none;
	overflow-wrap: anywhere;
}
a.g-pcard-save { color: #065f46; text-decoration: underline; text-underline-offset: 3px; }
.g-pcard-draft--on:disabled {
	background: #065f46;
	color: white;
	border-color: #065f46;
	opacity: 1;
}
@media (min-width: 980px) {
	.g-shell--workspace .g-cards {
		grid-template-columns: repeat(auto-fit, minmax(min(100%, 205px), 1fr));
	}
	.g-shell--workspace .g-pcard-heading {
		flex-direction: column;
		align-items: stretch;
	}
	.g-shell--workspace .g-pcard-pedestal {
		width: 100%;
		height: clamp(116px, calc(100dvh - 784px), 146px);
		padding: 7px;
	}
}
@media (min-width: 980px) and (max-height: 859px) {
	.g-shell--workspace:has(.g-cards) .g-head {
		padding-block: 12px;
	}
	.g-shell--workspace:has(.g-cards) .g-foot {
		padding-block: 10px 6px;
	}
	.g-shell--workspace:has(.g-cards) .g-legal {
		margin-top: 4px;
	}
}
@media (min-width: 360px) and (max-width: 540px) and (min-height: 501px) {
	.g-shell--workspace:has(.g-cards) .g-head {
		padding-block: 10px;
	}
}
@media (max-width: 540px) and (min-height: 501px) {
	.g-shell--workspace:has(.g-cards) .g-head-sub {
		display: none;
	}
}
@media (max-width: 359px) and (max-height: 640px) {
	.g-shell--workspace .g-stream:has(.g-cards) {
		scroll-padding-block-start: 8px;
	}
	.g-shell--workspace .g-ai-card:has(+ .g-grounding) {
		line-height: 1.5;
	}
}
@media (min-width: 360px) and (max-height: 959px) {
	/* Keep the SKU and the supply terms on separate full-width rows. */
	@container product (min-width: 232px) {
		.g-shell--workspace .g-pcard-body:has(.g-pcard-pedestal) {
			display: grid;
			grid-template-columns: 76px minmax(0, 1fr);
			grid-template-rows: auto auto 1fr;
			row-gap: 8px;
			align-items: start;
		}
		.g-shell--workspace .g-pcard-heading:has(.g-pcard-pedestal),
		.g-shell--workspace .g-pcard-pedestal + div {
			display: contents;
		}
		.g-shell--workspace .g-pcard-sku {
			grid-area: 1 / 1 / 2 / -1;
			align-self: center;
			overflow-wrap: anywhere;
		}
		.g-shell--workspace .g-pcard-pedestal {
			grid-area: 2 / 1;
			width: 76px;
			height: clamp(80px, 11dvw, 92px);
			padding: 6px;
			align-self: center;
		}
		.g-shell--workspace .g-pcard-pedestal + div .g-pcard-title {
			grid-area: 2 / 2 / 3 / -1;
			align-self: center;
			font-size: 14px;
			overflow-wrap: anywhere;
		}
		.g-shell--workspace .g-pcard-body:has(.g-pcard-pedestal) .g-pcard-specs {
			padding-block: 7px;
		}
		.g-shell--workspace .g-pcard-body > :is(.g-pcard-specs, .g-pcard-availability, strong, .g-pcard-acts) {
			grid-column: 1 / -1;
		}
	}
}
@container product (max-width: 260px) {
	.g-pcard-cta, .g-pcard-draft {
		padding-inline: 8px;
		font-size: 12px;
	}
}
`;
