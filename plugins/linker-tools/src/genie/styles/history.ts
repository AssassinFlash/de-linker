export const history = /* css */ `
.g-ws {
	scroll-margin-block-start: var(--lk-header-h, 64px);
	--thread-height: calc(
		100dvh - var(--lk-header-h, 120px) - 42px - var(--consent-inset)
	);
	display: grid;
	grid-template-columns: minmax(0, 305px) minmax(0, 1fr);
	gap: 24px;
	align-items: start;
	position: relative;
	max-width: 1350px;
	margin: auto;
	padding: 20px;
}
.g-shell--workspace,
.g-rail {
	height: var(--thread-height);
	box-shadow: 0 20px 55px rgb(11 25 19 / 7%);
}
.g-shell--workspace .g-stream {
	--stream-inset: 24px;
	padding-inline: 28px;
}
.g-ws > .g-shell:only-child {
	grid-column: 1/-1;
	max-width: 560px;
	height: auto;
	max-height: var(--thread-height);
	margin: auto;
}
.g-ws > .g-shell:only-child .g-head-btns {
	display: none;
}
.g-rail {
	display: flex;
	flex-direction: column;
	gap: 16px;
	min-width: 0;
	padding: 16px;
	overflow-y: auto;
	border-radius: 24px;
	border: 1px solid #dce3df;
	background: white;
	scroll-padding-block: 12px;
}
.g-rail-route {
	display: flex;
	align-items: center;
	justify-content: space-between;
	flex-wrap: wrap;
	gap: 8px;
	padding-bottom: 12px;
	border-bottom: 1px solid #dce3df;
}
.g-rail-back,
.g-rail .g-link {
	display: inline-flex;
	align-items: center;
	min-height: 44px;
	color: #065f46;
	font-size: 13px;
	font-weight: 700;
}
.g-route-pill {
	padding: 4px 12px;
	color: #065f46;
	background: #ecfdf5;
	border-radius: 10px;
	font:
		700 12px/1.5 ui-monospace,
		monospace;
}
.g-new-btn {
	flex: none;
	padding: 10px 14px;
	border: 0;
	border-radius: 12px;
	background: #0b1d16;
	color: white;
	font-size: 14px;
	font-weight: 650;
}
.g-new-btn:hover {
	background: #064e3b;
}
.g-rail-sec-lbl {
	color: #52655a;
	font:
		700 12px/1.5 ui-monospace,
		monospace;
	letter-spacing: 0.07em;
	text-transform: uppercase;
}
.g-tlist {
	min-height: 86px;
	overflow-y: auto;
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 4px;
}
.g-titem {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	flex-wrap: wrap;
	padding: 12px;
	background: #f7f6f2;
	border: 1px solid #e2e7e2;
	border-radius: 16px;
}
.g-titem--active {
	background: #ecfdf5;
	border-color: #a9d3c2;
}
.g-titem-title {
	flex: 1;
	min-width: 0;
	padding: 0;
	border: 0;
	background: none;
	color: #0b1913;
	font-size: 13px;
	font-weight: 650;
	line-height: 1.5;
	text-align: left;
	overflow-wrap: anywhere;
}
.g-titem-meta {
	display: block;
	margin-top: 6px;
	color: #506258;
	font-size: 11.5px;
}
.g-tdel {
	padding: 6px;
	border: none;
	border-radius: 10px;
	background: transparent;
	color: #52655a;
	font-size: 13px;
	font-weight: 600;
	line-height: 1.4;
}
.g-tdel[aria-label] {
	font-size: 20px;
}
.g-tdel.g-ws-rail-btn:hover {
	background: #ecfdf5;
	color: #065f46;
}
.g-tdel:not(.g-ws-rail-btn):hover {
	background: #fff1ef;
	color: #b91c1c;
}
.g-draft-box {
	padding: 10px 14px;
	display: flex;
	flex-direction: column;
	gap: 10px;
	border-radius: 16px;
	background: #f6f5f0;
	border: 1px solid #e2e7e2;
}
.g-draft-row {
	display: flex;
	align-items: start;
	justify-content: space-between;
	gap: 10px;
	font-size: 13px;
}
.g-draft-row b {
	white-space: nowrap;
}
@media (min-width: 980px) {
	.g-ws-rail-btn {
		display: none;
	}
}
@media (max-width: 979px) {
	.g-ws {
		--thread-height: calc(
			100dvh - var(--lk-header-h, 64px) - 20px - var(--consent-inset)
		);
		padding: 8px;
		display: block;
	}
	.g-rail--closed {
		display: none;
	}
	.g-rail:not(.g-rail--closed) + .g-shell {
		display: none;
	}
	.g-shell--workspace .g-stream {
		--stream-inset: 14px;
		padding-inline: 14px;
	}
}
@media (max-height: 500px) {
	.g-shell--workspace .g-stream {
		--stream-inset: 10px;
	}
	.g-rail {
		gap: 10px;
		padding: 12px;
	}
	.g-rail-route {
		position: sticky;
		top: -12px;
		background: white;
		z-index: 1;
		padding-block: 6px;
	}
}
`;
