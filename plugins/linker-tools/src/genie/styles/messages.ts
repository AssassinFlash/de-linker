export const messages = /* css */ `
.g-turn-user {
	overflow-wrap: anywhere;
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
	font-size: 12px;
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
	overflow-wrap: anywhere;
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
	font-size: 12px;
	font-weight: 700;
	color: #065f46;
}
.g-parts-row {
	display: grid;
	grid-template-columns: minmax(0, 1fr) auto;
	align-items: center;
	gap: 12px;
	padding: 10px 12px;
	border-radius: 12px;
	background: #f6f5f0;
	font-size: 14px;
	line-height: 1.45;
}
.g-parts-row > span {
	white-space: nowrap;
	font-weight: 700;
	font-variant-numeric: tabular-nums;
}
.g-parts-pending {
	background: #fffbeb;
	color: #78350f;
}
.g-parts-missing {
	padding: 4px 2px;
	line-height: 1.5;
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
.g-turn-user small {
	display: block;
	font-size: 13px;
}
.g-turn-user > :not(:empty) + small {
	margin-top: 5px;
}
.g-ai-card > :first-child {
	margin-top: 0;
}
.g-ai-card > :last-child {
	margin-bottom: 0;
}
/* Move a short, emphasized measurement to the next line as a unit.
   Longer emphasis can still wrap within the reply. */
.g-ai-card strong {
	display: inline-block;
	max-width: 100%;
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
@media (max-width: 359px) {
	.g-shell--dock .g-stream-inner > .g-ai-card:first-child {
		padding: 10px 14px;
		line-height: 1.5;
	}
}
`;
