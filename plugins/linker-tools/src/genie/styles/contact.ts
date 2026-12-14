export const contact = /* css */ `
.g-handoff {
	border-radius: 20px;
	background: #0b1d16;
	color: #ffffff;
	border: 1px solid rgba(52, 211, 153, 0.3);
	padding: 15px 16px;
	display: flex;
	flex-direction: column;
	gap: 11px;
}
.g-handoff-kicker {
	font-family: 'JetBrains Mono', monospace;
	font-size: 9.5px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.08em;
	color: #6ee7b7;
}
.g-handoff-h {
	font-family: 'DM Serif Display', Georgia, serif;
	font-size: 18px;
	font-weight: 400;
	line-height: 1.15;
	margin-top: 2px;
	color: #ffffff;
}
.g-handoff-form {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
.g-handoff-in {
	flex: 1 1 190px;
	min-width: 0;
	min-height: 44px;
	border-radius: 9999px;
	border: 1px solid rgba(255, 255, 255, 0.22);
	background: #ffffff;
	color: #0b1913;
	padding: 0 14px;
	font-size: 16px;
	font-weight: 600;
}
.g-handoff-sub {
	min-height: 44px;
	border-radius: 9999px;
	border: none;
	background: #10b981;
	color: #06150f;
	padding: 0 16px;
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
	white-space: nowrap;
}
.g-handoff-wa {
	display: inline-flex;
	align-items: center;
	min-height: 44px;
	align-self: flex-start;
	color: #a7f3d0;
	font-size: 11.5px;
	font-weight: 600;
	text-decoration: underline;
	text-underline-offset: 3px;
}
.g-handoff-ok {
	border-radius: 14px;
	background: rgba(16, 185, 129, 0.16);
	border: 1px solid rgba(52, 211, 153, 0.4);
	padding: 10px 12px;
	font-size: 11.5px;
	line-height: 1.45;
	color: #d1fae5;
}
.g-handoff-err {
	font-size: 11px;
	color: #fca5a5;
}
.g-handoff-form label {
	display: flex;
	align-items: center;
	gap: 8px;
	width: 100%;
	min-height: 44px;
	font-size: 13px;
}
.g-handoff-in:focus-visible {
	outline-color: #6ee7b7;
}
.linker-genie-inquiry {
	padding: 16px;
	background: #fff;
	border-radius: 18px;
	border: 1px solid #0b19131c;
}
.linker-genie-inquiry p {
	margin: 0 0 8px;
}
.linker-genie-inquiry__title {
	font-weight: 700;
	font-size: 16px;
}
.linker-genie-inquiry :is(input:not([type='checkbox']), textarea),
.linker-genie-app__email-input {
	width: 100%;
	display: block;
	min-height: 44px;
	border: 1px solid #b8c9bf;
	padding: 8px 10px;
	font-size: 16px;
	margin: 4px 0 8px;
	color: inherit;
	border-radius: 10px;
}
.linker-genie-inquiry textarea {
	min-height: 90px;
}
.linker-genie-inquiry__trap {
	display: none;
}
.linker-genie-inquiry__lines {
	padding: 0;
	list-style: none;
}
.linker-genie-inquiry__line {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	gap: 10px;
}
.linker-genie-inquiry__sku {
	display: block;
}
.linker-genie-inquiry a {
	color: #065f46;
	font-weight: 600;
}
.linker-genie-inquiry__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	align-items: center;
	margin: 10px 0;
}
.linker-genie-inquiry button,
.linker-genie-app__email button {
	display: inline-flex;
	justify-content: center;
	align-items: center;
	gap: 6px;
	cursor: pointer;
	border-radius: 9999px;
	border: none;
	padding: 10px 14px;
	background: #0b1d16;
	color: #fff;
	font-size: 12px;
	font-weight: 700;
}
.linker-genie-inquiry__error {
	color: #982811;
}
.linker-genie-inquiry :is(label:has(input[type='checkbox']), a) {
	display: flex;
	align-items: center;
	gap: 8px;
	min-height: 44px;
}

.linker-genie-app__email-row {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
`;
