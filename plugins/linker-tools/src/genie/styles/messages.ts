export const messages = /* css */ `
.g-turn-user {
	white-space: pre-wrap;
	align-self: flex-end;
	max-width: 84%;
	border-radius: 18px 18px 4px 18px;
	background: #0b1d16;
	color: #ffffff;
	padding: 10px 15px;
	font-size: 13px;
	font-weight: 600;
	line-height: 1.45;
}
.g-turn-ai {
	align-self: stretch;
	display: flex;
	flex-direction: column;
	gap: 10px;
}
.g-grounding {
	line-height: 1.45;
	align-self: flex-start;
	display: inline-flex;
	align-items: center;
	gap: 6px;
	border-radius: 9999px;
	background: #ecfdf5;
	border: 1px solid rgba(6, 95, 70, 0.18);
	color: #065f46;
	padding: 4px 11px;
	font-size: 10.5px;
	font-weight: 700;
}
.g-ai-card {
	background: #ffffff;
	border: 1px solid rgba(11, 25, 19, 0.09);
	border-radius: 6px 20px 20px 20px;
	padding: 14px 16px;
	font-size: 14px;
	line-height: 1.6;
	color: #1c1917;
}
.g-cards {
	display: grid;
	grid-template-columns: minmax(0, 1fr);
	gap: 10px;
}
@media (min-width: 980px) {
	.g-shell--workspace .g-cards {
		grid-template-columns: repeat(3, minmax(0, 1fr));
		gap: 12px;
	}
}
.g-pcard {
	background: #ffffff;
	border: 1px solid rgba(11, 25, 19, 0.11);
	border-radius: 18px;
	padding: 12px;
	display: flex;
	gap: 12px;
	align-items: center;
}
.g-pcard:hover {
	border-color: #065f46;
}
@media (min-width: 980px) {
	.g-shell--workspace .g-pcard {
		flex-direction: column;
		align-items: stretch;
		padding: 14px;
	}
}
.g-pcard-pedestal {
	width: 72px;
	height: 72px;
	border-radius: 14px;
	background: #f5f4ef;
	padding: 7px;
	display: flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;
	border: 1px solid rgba(11, 25, 19, 0.06);
}
@media (min-width: 980px) {
	.g-shell--workspace .g-pcard-pedestal {
		width: 100%;
		height: 118px;
		padding: 10px;
	}
}
.g-pcard-pedestal img {
	max-width: 100%;
	max-height: 100%;
	width: auto;
	height: auto;
	object-fit: contain;
	display: block;
}
.g-pcard-body {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 4px;
}
.g-pcard-sku {
	font-family: 'JetBrains Mono', monospace;
	font-size: 9.5px;
	font-weight: 700;
	color: #065f46;
	letter-spacing: 0.04em;
}
.g-pcard-title {
	display: flex;
	align-items: center;
	min-height: 44px;
	font-size: 14px;
	font-weight: 700;
	color: #0b1913;
	text-decoration: none;
	line-height: 1.3;
}
.g-pcard-specs {
	font-size: 11px;
	color: #57534e;
	line-height: 1.4;
}
.g-pcard-acts {
	margin-top: auto;
	padding-top: 6px;
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: center;
}
.g-pcard-cta {
	min-height: 44px;
	display: inline-flex;
	align-items: center;
	border-radius: 9999px;
	background: #0b1d16;
	color: #ffffff;
	text-decoration: none;
	padding: 5px 11px;
	font-size: 11px;
	font-weight: 700;
}
.g-pcard-draft {
	display: inline-flex;
	align-items: center;
	border-radius: 9999px;
	border: 1px solid rgba(6, 95, 70, 0.28);
	background: #ecfdf5;
	color: #065f46;
	padding: 4px 10px;
	font-size: 11px;
	font-weight: 700;
	cursor: pointer;
}
.g-pcard-draft--on {
	background: #065f46;
	color: #ffffff;
	border-color: #065f46;
}
.g-cmp-wrap {
	background: #ffffff;
	border: 1px solid rgba(11, 25, 19, 0.11);
	border-radius: 18px;
	overflow: hidden;
}
.g-cmp-cap {
	background: #f0fdf4;
	border-bottom: 1px solid rgba(6, 95, 70, 0.14);
	padding: 8px 14px;
	font-family: 'JetBrains Mono', monospace;
	font-size: 10px;
	font-weight: 700;
	color: #065f46;
	letter-spacing: 0.05em;
}
.g-cmp-scroll {
	overflow-x: auto;
}
.g-cmp-tbl {
	width: 100%;
	border-collapse: collapse;
	font-size: 11.5px;
	text-align: left;
}
.g-cmp-tbl th {
	background: #fafaf7;
	padding: 9px 12px;
	font-weight: 700;
	color: #0b1913;
	border-bottom: 1px solid rgba(11, 25, 19, 0.09);
	white-space: nowrap;
}
.g-cmp-tbl td {
	padding: 8px 12px;
	border-bottom: 1px solid rgba(11, 25, 19, 0.06);
	color: #292524;
}
.g-cmp-tbl tr:last-child td {
	border-bottom: none;
}
.g-cmp-tbl td:first-child {
	font-weight: 700;
	color: #44403c;
	white-space: nowrap;
}
.g-docs {
	display: flex;
	flex-direction: column;
	gap: 7px;
}
.g-doc {
	min-height: 44px;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	border-radius: 15px;
	background: #f0fdf4;
	border: 1px solid rgba(6, 95, 70, 0.2);
	padding: 9px 12px;
	text-decoration: none;
	color: #0b1913;
}
.g-doc:hover {
	background: #dcfce7;
}
.g-doc-left {
	display: flex;
	align-items: center;
	gap: 10px;
	min-width: 0;
}
.g-doc-badge {
	border-radius: 8px;
	background: #065f46;
	color: #ffffff;
	font-family: 'JetBrains Mono', monospace;
	font-size: 10px;
	font-weight: 700;
	padding: 4px 8px;
	white-space: nowrap;
	flex-shrink: 0;
}
.g-doc-title {
	font-size: 12px;
	font-weight: 700;
	color: #064e3b;
	overflow-wrap: anywhere;
}
.g-parts {
	background: #ffffff;
	border: 1px solid rgba(6, 95, 70, 0.26);
	border-radius: 18px;
	padding: 13px 15px;
	display: flex;
	flex-direction: column;
	gap: 9px;
}
.g-parts-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	font-family: 'JetBrains Mono', monospace;
	font-size: 10px;
	font-weight: 700;
	color: #065f46;
}
.g-parts-row {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	padding: 10px;
	border-radius: 12px;
	background: #f6f5f0;
	font-size: 12px;
}
.g-opts-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 265px), 1fr));
	gap: 10px;
}
.g-opt-btn {
	border-radius: 9999px;
	border: 1px solid rgba(11, 29, 22, 0.16);
	background: white;
	color: #0b1913;
	padding: 7px 18px;
	font-size: 13px;
	line-height: 1.4;
	font-weight: 600;
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	gap: 6px;
	text-align: left;
}
.g-opt-btn:hover {
	background: #ecfdf5;
	border-color: #065f46;
	color: #065f46;
}
.g-pcard-draft--on:disabled {
	opacity: 1;
}

.g-turn-user small {
	display: block;
}
.g-ai-card > :first-child {
	margin-top: 0;
}
.g-ai-card > :last-child {
	margin-bottom: 0;
}
.g-ai-card pre,
.g-ai-card table {
	overflow: auto;
	max-width: 100%;
	display: block;
}

.g-turn-ai,
.g-pcard,
.g-docs,
.g-ai-card {
	min-width: 0;
}
.g-pcard-draft,
.g-pcard-cta {
	text-align: center;
	justify-content: center;
}
@media (max-width: 359px) {
	.g-shell--dock .g-stream-inner > .g-ai-card:first-child {
		padding: 10px 14px;
		line-height: 1.5;
	}
}
@media (max-width: 859px) {
	.g-pcard {
		gap: 10px;
		padding: 12px;
	}
	.g-pcard-pedestal {
		width: 62px;
		height: 68px;
	}
}
`;
