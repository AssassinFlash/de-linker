// Keep the welcome and suggested questions together on short screens.
// Once writing starts the conversation and composer regain their own scroll areas.
export const welcome = /* css */ `
@media (max-width: 359px) and (max-height: 640px), (max-height: 500px) {
	/* The product dock has a context strip and three choices. Reuse the
	   compact header and footer without shrinking the buttons or input. */
	.g-shell--dock:has(.g-stream-inner > .g-opts-grid) .g-ctx-bar {
		padding-block: 5px;
	}
	.g-shell--dock:has(.g-stream-inner > .g-opts-grid) .g-head,
	.g-shell--workspace .g-head {
		padding-block: 8px;
	}
	.g-shell--workspace .g-legal {
		margin-top: 4px;
	}
	.g-shell--dock:has(.g-stream-inner > .g-opts-grid) .g-foot,
	.g-shell--workspace .g-foot {
		padding-block: 8px 4px;
	}
	.g-shell .g-stream:has(.g-stream-inner > .g-opts-grid) {
		--stream-inset: 8px;
		padding-inline: 12px;
	}
	.g-stream-inner:has(> .g-opts-grid),
	.g-stream-inner > .g-opts-grid {
		gap: 8px;
	}
	.g-stream-inner:has(> .g-opts-grid) > .g-ai-card {
		padding: 8px 12px;
		line-height: 1.4;
	}
	.g-stream-inner > .g-opts-grid .g-opt-btn {
		padding: 5px 12px;
	}
}

@media (min-width: 860px) and (max-height: 500px) {
	.g-dialog {
		width: min(680px, 100vw - 44px);
		height: calc(100dvh - var(--consent-inset) - 24px);
		inset-block-end: calc(var(--consent-inset) + 12px);
	}
}

@media (min-width: 541px) and (max-height: 500px) {
	.g-stream-inner > .g-opts-grid {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}
}

@media (min-width: 541px) and (max-height: 380px) {
	/* Keep help alongside the opening input, with the notice on its own line. */
	.g-shell--workspace .g-foot:has(.g-comp-in:placeholder-shown):not(:has(.g-help[open], .g-picks, .g-fault, .g-opt-btn)) {
		display: grid;
		grid-template-columns: minmax(0, 1fr) auto;
		align-items: center;
		gap: 6px 10px;
	}
	.g-shell--workspace .g-foot:has(.g-comp-in:placeholder-shown):not(:has(.g-help[open], .g-picks, .g-fault, .g-opt-btn)) .g-legal {
		display: contents;
	}
	.g-shell--workspace .g-legal:not(:has(.g-help[open])) .g-notice {
		grid-column: 1 / -1;
		grid-row: 2;
	}
	.g-shell--workspace .g-comp {
		width: 100%;
	}
	.g-shell--workspace :is(.g-attach-btn, .g-comp-btn) {
		padding-inline: 8px;
	}
	.g-shell--workspace .g-help summary {
		padding-inline: 2px;
	}
	/* Let the disclosure sit on the panel itself, clear of the action group. */
	.g-stream-inner:has(> .g-opts-grid) > .g-ai-card {
		background: transparent;
		border: 0;
		padding: 0 6px;
	}
}

/* The consent notice can leave less room than the header and composer alone.
   Let the workspace scroll above it, including the full disclosure. */
@media (max-height: 760px), (max-width: 600px) {
	.g-ws[data-notice] .g-shell--workspace {
		overflow-y: auto;
	}
	.g-ws[data-notice] .g-head {
		padding-block: 8px;
	}
	.g-ws[data-notice] .g-head-sub {
		display: none;
	}
	.g-ws[data-notice] .g-stream {
		min-height: 144px;
	}
	.g-ws[data-notice] .g-stream:has(.g-stream-inner > .g-opts-grid) {
		flex: 1 0 auto;
		overflow: visible;
		--stream-inset: 8px;
	}
	.g-ws[data-notice] .g-stream-inner:has(> .g-opts-grid),
	.g-ws[data-notice] .g-stream-inner > .g-opts-grid {
		gap: 8px;
	}
	.g-ws[data-notice] .g-foot {
		flex-shrink: 0;
	}
	.g-ws[data-notice] .g-stream-inner:has(> .g-opts-grid) > .g-ai-card {
		background: transparent;
		border: 0;
		padding: 0 6px;
	}
}
@media (max-height: 610px) {
	.g-ws[data-notice] .g-stream:has(.g-stream-inner > .g-opts-grid) {
		/* Keep the 44px controls and both 8px header insets on the first screen. */
		min-height: calc(100% - 60px);
	}
}

@media (max-height: 500px) {
	.g-shell:has(.g-comp-in:placeholder-shown):not(:has(.g-help[open], .g-picks))
		.g-stream:has(.g-stream-inner > .g-opts-grid) {
		flex: 1 0 auto;
		overflow: visible;
	}
	.g-shell--workspace:has(.g-stream-inner > .g-opts-grid):has(.g-comp-in:placeholder-shown):not(:has(.g-help[open], .g-picks)) {
		min-height: var(--thread-height);
		height: auto;
	}
	.g-shell--dock:has(.g-stream-inner > .g-opts-grid) {
		overflow-y: auto;
		overscroll-behavior: contain;
	}
	.g-shell--dock:has(.g-stream-inner > .g-opts-grid):has(.g-comp-in:placeholder-shown):not(:has(.g-help[open], .g-picks)) > .g-foot {
		flex-shrink: 0;
	}
}
`;
