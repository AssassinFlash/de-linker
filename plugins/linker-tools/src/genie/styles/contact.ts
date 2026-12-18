export const contact = /* css */ `
.g-handoff {
	border-radius: 18px;
	background: #0b1d16;
	color: #ffffff;
	border: 1px solid rgba(52, 211, 153, 0.3);
	padding: clamp(15px, 4vw, 22px);
	display: flex;
	flex-direction: column;
	gap: 14px;
	align-self: flex-start;
	width: min(100%, 544px);
	overflow-wrap: anywhere;
}
.g-handoff-kicker {
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.08em;
	color: #6ee7b7;
}
.g-handoff-h {
	font-size: 18px;
	font-weight: 700;
	line-height: 1.3;
	margin-top: 5px;
	text-wrap: balance;
}
.g-handoff-form {
	display: grid;
	grid-template-columns: minmax(0, 1fr);
}
.g-handoff-form > :is(.g-handoff-consent, button, .g-handoff-err, div:not(:empty)) {
	margin-top: 14px;
}
.g-handoff-in {
	width: 100%;
	min-height: 46px;
	border-radius: 12px;
	border: 1px solid #b8c9bf;
	background: #ffffff;
	color: #0b1913;
	padding: 8px 12px;
	font-size: 16px;
}
.g-handoff-email {
	font-size: 14px;
	font-weight: 600;
	line-height: 1.4;
	margin-bottom: 6px;
}
.g-handoff-sub {
	min-height: 46px;
	border-radius: 12px;
	border: none;
	background: #6ee7b7;
	color: #06150f;
	padding: 8px 16px;
	font-size: 14px;
	font-weight: 700;
	cursor: pointer;
}
.g-handoff-sub:disabled {
	background: #29443a;
	color: #c9dcd4;
	opacity: 1;
}
.g-handoff-wa {
	display: inline-flex;
	align-items: center;
	min-height: 44px;
	align-self: center;
	color: #a7f3d0;
	font-size: 14px;
	font-weight: 600;
	text-decoration: underline;
	text-underline-offset: 3px;
}
.g-handoff-ok {
	border-radius: 12px;
	background: rgba(16, 185, 129, 0.16);
	border: 1px solid rgba(52, 211, 153, 0.4);
	padding: 12px;
	font-size: 14px;
	line-height: 1.5;
	color: #d1fae5;
}
.g-handoff-err {
	font-size: 14px;
	color: #fecaca;
}
.g-handoff-consent {
	display: flex;
	align-items: flex-start;
	gap: 10px;
	min-height: 44px;
	font-size: 14px;
	line-height: 1.5;
}
.g-handoff-form input[type='checkbox'] {
	flex: none;
	width: 20px;
	height: 20px;
	margin: 1px 0 0;
	accent-color: #6ee7b7;
}
.g-handoff :focus-visible {
	outline: 2px solid #6ee7b7;
	outline-offset: 3px;
}
.linker-genie-inquiry {
	padding: 16px;
	background: #fff;
	border-radius: 18px;
	border: 1px solid #0b19131c;
}
.linker-genie-inquiry--sent {
	overflow-wrap: anywhere;
	line-height: 1.5;
}
.linker-genie-inquiry__link {
	display: flex;
	align-items: center;
	justify-content: center;
	min-height: 44px;
	margin-top: 14px;
	padding: 9px 14px;
	border-radius: 12px;
	background: #0b1d16;
	color: #fff;
	font-weight: 700;
	text-decoration: none;
}
.g-handoff-ok .linker-genie-inquiry__link {
	color: #06150f;
	background: #6ee7b7;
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
.linker-genie-inquiry a:not(.linker-genie-inquiry__link) {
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
.linker-genie-inquiry__summary {
	display: grid;
	gap: 8px;
	margin: 8px 0 14px;
}
.linker-genie-inquiry__details summary {
	display: list-item;
	min-height: 44px;
	padding-block: 10px;
	cursor: pointer;
	color: #065f46;
}
.linker-genie-inquiry :is(.linker-genie-inquiry__switch, .linker-genie-inquiry__consent) {
	display: flex;
	align-items: center;
	gap: 10px;
}
.linker-genie-inquiry input[type='checkbox'] {
	flex: none;
	width: 20px;
	height: 20px;
	margin: 0;
}
.linker-genie-inquiry :is(.linker-genie-inquiry__switch, .linker-genie-inquiry__consent) > label,
.linker-genie-inquiry a {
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
