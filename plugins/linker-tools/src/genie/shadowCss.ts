export const shadowCss = /* css */ `
:host { all: initial; display: block; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; color: #0b1913; -webkit-font-smoothing: antialiased; }
*, *::before, *::after { box-sizing: border-box; }
button, input { font-family: inherit; }
.g-ws { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; align-items: start; }
@media (min-width: 980px) { .g-ws { grid-template-columns: 305px minmax(0, 1fr); gap: 24px; } }
.g-rail { background: #ffffff; border-radius: 26px; border: 1px solid rgba(11, 29, 22, 0.12); padding: 18px; display: flex; flex-direction: column; gap: 16px; box-shadow: 0 18px 46px rgba(11, 25, 19, 0.05); }
@media (max-width: 979px) { .g-rail--closed { display: none; } }
.g-rail-back { display: inline-flex; align-items: center; gap: 6px; border: none; background: transparent; color: #065f46; font-size: 12px; font-weight: 700; padding: 0; cursor: pointer; align-self: flex-start; }
.g-rail-back:hover { text-decoration: underline; }
.g-rail-route { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-bottom: 12px; border-bottom: 1px solid rgba(11, 25, 19, 0.08); }
.g-route-pill { font-family: 'JetBrains Mono', monospace; font-size: 11px; font-weight: 700; color: #065f46; background: #ecfdf5; border: 1px solid rgba(6, 95, 70, 0.2); border-radius: 9999px; padding: 3px 10px; }
.g-new-btn { width: 100%; height: 40px; border-radius: 9999px; border: 1px solid #0b1d16; background: #0b1d16; color: #ffffff; font-size: 12.5px; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 6px; }
.g-new-btn:hover { background: #064e3b; }
.g-rail-sec-lbl { font-family: 'JetBrains Mono', monospace; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #78716c; margin-bottom: 6px; }
.g-tlist { display: flex; flex-direction: column; gap: 6px; }
.g-titem { border-radius: 16px; border: 1px solid rgba(11, 25, 19, 0.08); background: #f7f6f2; padding: 10px 12px; display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; cursor: pointer; text-align: left; }
.g-titem--active { background: #ecfdf5; border-color: rgba(6, 95, 70, 0.35); }
.g-titem-title { font-size: 12px; font-weight: 700; color: #0b1913; line-height: 1.35; }
.g-titem-meta { font-size: 10.5px; color: #57534e; margin-top: 2px; }
.g-tdel { border: none; background: transparent; color: #78716c; font-size: 13px; font-weight: 700; cursor: pointer; padding: 0 4px; line-height: 1; }
.g-tdel:hover { color: #b91c1c; }
.g-draft-box { border-radius: 18px; background: #f5f4ef; border: 1px solid rgba(11, 25, 19, 0.1); padding: 13px; display: flex; flex-direction: column; gap: 8px; }
.g-draft-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 11.5px; font-weight: 600; color: #1c1917; }
.g-shell { width: 100%; border-radius: 26px; background: #ffffff; border: 1px solid rgba(11, 29, 22, 0.14); box-shadow: 0 32px 90px rgba(4, 15, 10, 0.28); overflow: hidden; display: flex; flex-direction: column; }
.g-shell--workspace { box-shadow: 0 20px 55px rgba(11, 25, 19, 0.07); min-height: calc(100vh - 140px); }
.g-head { background: #0b1d16; color: #ffffff; padding: 14px 18px; display: flex; align-items: center; justify-content: space-between; gap: 10px; border-bottom: 1px solid rgba(52, 211, 153, 0.18); }
@media (max-width: 680px) { .g-head { flex-wrap: wrap; padding: 12px 14px; } .g-head-id { flex: 1 1 100%; } .g-head-btns { flex-wrap: wrap; flex-shrink: 1; min-width: 0; } }
.g-head-id { display: flex; align-items: center; gap: 11px; min-width: 0; }
.g-head-dot { width: 9px; height: 9px; border-radius: 9999px; background: #34d399; box-shadow: 0 0 0 4px rgba(52, 211, 153, 0.2); flex-shrink: 0; }
.g-head-title { font-size: 13.5px; font-weight: 700; color: #ffffff; line-height:1.25; }
.g-head-sub { font-family: 'JetBrains Mono', monospace; font-size: 10px; color: rgba(255, 255, 255, 0.72); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px; }
.g-head-btns { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
.g-hbtn { border-radius: 9999px; border: 1px solid rgba(255, 255, 255, 0.18); background: rgba(255, 255, 255, 0.08); color: #ffffff; padding: 5px 10px; font-size: 11px; font-weight: 600; cursor: pointer; white-space: nowrap; }
.g-hbtn:hover { background: rgba(52, 211, 153, 0.22); border-color: rgba(52, 211, 153, 0.45); }
.g-ws-rail-btn { display: none; }
@media (max-width: 979px) { .g-ws-rail-btn { display: inline-flex; } }
.g-ctx-bar { background: #eff6f2; border-bottom: 1px solid rgba(6, 95, 70, 0.12); padding: 7px 18px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; font-size: 11px; color: #064e3b; font-weight: 600; }
.g-stream { background: #f6f5f0; padding: 16px; overflow-y: auto; display: flex; flex-direction: column; gap: 14px; max-height: 465px; }
.g-shell--workspace .g-stream { flex: 1 1 auto; max-height: none; padding: 24px 28px; }
.g-shell--dock .g-stream { flex: 1 1 auto; max-height: none; }
.g-stream-inner { width: 100%; max-width: 960px; margin: 0 auto; display: flex; flex-direction: column; gap: 15px; }
.g-turn-user { align-self: flex-end; max-width: 84%; border-radius: 18px 18px 4px 18px; background: #0b1d16; color: #ffffff; padding: 10px 15px; font-size: 13px; font-weight: 600; line-height: 1.45; }
.g-turn-ai { align-self: stretch; display: flex; flex-direction: column; gap: 10px; }
.g-grounding { align-self: flex-start; display: inline-flex; align-items: center; gap: 6px; border-radius: 9999px; background: #ecfdf5; border: 1px solid rgba(6, 95, 70, 0.18); color: #065f46; padding: 4px 11px; font-size: 10.5px; font-weight: 700; }
.g-ai-card { background: #ffffff; border: 1px solid rgba(11, 25, 19, 0.09); border-radius: 6px 20px 20px 20px; padding: 14px 16px; font-size: 13px; line-height: 1.58; color: #1c1917; }
.g-link { color: #065f46; font-weight: 700; text-decoration: underline; text-decoration-color: rgba(16, 185, 129, 0.55); text-underline-offset: 3px; }
.g-cards { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; }
@media (min-width: 980px) { .g-shell--workspace .g-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; } }
.g-pcard { background: #ffffff; border: 1px solid rgba(11, 25, 19, 0.11); border-radius: 18px; padding: 12px; display: flex; gap: 12px; align-items: center; }
.g-pcard:hover { border-color: #065f46; }
@media (min-width: 980px) { .g-shell--workspace .g-pcard { flex-direction: column; align-items: stretch; padding: 14px; } }
.g-pcard-pedestal { width: 72px; height: 72px; border-radius: 14px; background: #f5f4ef; padding: 7px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; border: 1px solid rgba(11, 25, 19, 0.06); }
@media (min-width: 980px) { .g-shell--workspace .g-pcard-pedestal { width: 100%; height: 118px; padding: 10px; } }
.g-pcard-pedestal img { max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; display: block; }
.g-pcard-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.g-pcard-sku { font-family: 'JetBrains Mono', monospace; font-size: 9.5px; font-weight: 700; color: #065f46; letter-spacing: 0.04em; }
.g-pcard-title { font-size: 12.5px; font-weight: 700; color: #0b1913; text-decoration: none; line-height: 1.3; }
.g-pcard-specs { font-size: 11px; color: #57534e; line-height: 1.4; }
.g-pcard-acts { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.g-pcard-cta { display: inline-flex; align-items: center; border-radius: 9999px; background: #0b1d16; color: #ffffff; text-decoration: none; padding: 5px 11px; font-size: 11px; font-weight: 700; }
.g-pcard-draft { display: inline-flex; align-items: center; border-radius: 9999px; border: 1px solid rgba(6, 95, 70, 0.28); background: #ecfdf5; color: #065f46; padding: 4px 10px; font-size: 11px; font-weight: 700; cursor: pointer; }
.g-pcard-draft--on { background: #065f46; color: #ffffff; border-color: #065f46; }
.g-cmp-wrap { background: #ffffff; border: 1px solid rgba(11, 25, 19, 0.11); border-radius: 18px; overflow: hidden; }
.g-cmp-cap { background: #f0fdf4; border-bottom: 1px solid rgba(6, 95, 70, 0.14); padding: 8px 14px; font-family: 'JetBrains Mono', monospace; font-size: 10px; font-weight: 700; color: #065f46; letter-spacing: 0.05em; }
.g-cmp-scroll { overflow-x: auto; }
.g-cmp-tbl { width: 100%; border-collapse: collapse; font-size: 11.5px; text-align: left; }
.g-cmp-tbl th { background: #fafaf7; padding: 9px 12px; font-weight: 700; color: #0b1913; border-bottom: 1px solid rgba(11, 25, 19, 0.09); white-space: nowrap; }
.g-cmp-tbl td { padding: 8px 12px; border-bottom: 1px solid rgba(11, 25, 19, 0.06); color: #292524; }
.g-cmp-tbl tr:last-child td { border-bottom: none; }
.g-cmp-tbl td:first-child { font-weight: 700; color: #44403c; white-space: nowrap; }
.g-docs { display: flex; flex-direction: column; gap: 7px; }
.g-doc { display: flex; align-items: center; justify-content: space-between; gap: 10px; border-radius: 15px; background: #f0fdf4; border: 1px solid rgba(6, 95, 70, 0.2); padding: 9px 12px; text-decoration: none; color: #0b1913; }
.g-doc:hover { background: #dcfce7; }
.g-doc-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
.g-doc-badge { border-radius: 8px; background: #065f46; color: #ffffff; font-family: 'JetBrains Mono', monospace; font-size: 10px; font-weight: 700; padding: 4px 8px; white-space: nowrap; flex-shrink: 0; }
.g-doc-title { font-size: 12px; font-weight: 700; color: #064e3b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.g-parts { background: #ffffff; border: 1px solid rgba(6, 95, 70, 0.26); border-radius: 18px; padding: 13px 15px; display: flex; flex-direction: column; gap: 9px; }
.g-parts-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-family: 'JetBrains Mono', monospace; font-size: 10px; font-weight: 700; color: #065f46; }
.g-parts-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 7px 10px; border-radius: 12px; background: #f6f5f0; font-size: 12px; }
.g-opts-grid { display: flex; flex-wrap: wrap; gap: 7px; }
.g-opt-btn { border-radius: 9999px; border: 1px solid rgba(11, 29, 22, 0.16); background: #f7f6f2; color: #0b1913; padding: 7px 13px; font-size: 11.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-align: left; }
.g-opt-btn:hover { background: #ecfdf5; border-color: #065f46; color: #065f46; }
.g-fault { border-radius: 16px; background: #fffbeb; border: 1px solid #f59e0b; padding: 11px 14px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; font-size: 12px; color: #78350f; }
.g-fault-btn { border-radius: 9999px; border: none; background: #0b1d16; color: #ffffff; padding: 6px 13px; font-size: 11px; font-weight: 700; cursor: pointer; }
.g-handoff { border-radius: 20px; background: #0b1d16; color: #ffffff; border: 1px solid rgba(52, 211, 153, 0.3); padding: 15px 16px; display: flex; flex-direction: column; gap: 11px; }
.g-handoff-kicker { font-family: 'JetBrains Mono', monospace; font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #6ee7b7; }
.g-handoff-h { font-family: 'DM Serif Display', Georgia, serif; font-size: 18px; font-weight: 400; line-height: 1.15; margin-top: 2px; color: #ffffff; }
.g-handoff-form { display: flex; flex-wrap: wrap; gap: 8px; }
.g-handoff-in { flex: 1 1 190px; height: 38px; border-radius: 9999px; border: 1px solid rgba(255, 255, 255, 0.22); background: #ffffff; color: #0b1913; padding: 0 14px; font-size: 12.5px; font-weight: 600; outline: none; }
.g-handoff-sub { height: 38px; border-radius: 9999px; border: none; background: #10b981; color: #06150f; padding: 0 16px; font-size: 12px; font-weight: 700; cursor: pointer; white-space: nowrap; }
.g-handoff-wa { align-self: flex-start; color: #a7f3d0; font-size: 11.5px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
.g-handoff-ok { border-radius: 14px; background: rgba(16, 185, 129, 0.16); border: 1px solid rgba(52, 211, 153, 0.4); padding: 10px 12px; font-size: 11.5px; line-height: 1.45; color: #d1fae5; }
.g-handoff-err { font-size: 11px; color: #fca5a5; }
.g-foot { background: #ffffff; border-top: 1px solid rgba(11, 25, 19, 0.08); padding: 11px 14px; }
.g-comp { display: flex; align-items: center; gap: 8px; border-radius: 9999px; background: #f5f4ef; border: 1px solid rgba(11, 25, 19, 0.14); padding: 4px 5px 4px 8px; max-width: 960px; margin: 0 auto; }
.g-attach-btn { height: 32px; border-radius: 9999px; border: 1px solid rgba(11, 25, 19, 0.14); background: #ffffff; color: #0b1913; padding: 0 10px; font-size: 11.5px; font-weight: 700; cursor: pointer; flex-shrink: 0; }
.g-attach-btn:hover { border-color: #065f46; color: #065f46; background: #ecfdf5; }
.g-comp-in { flex: 1; min-width: 0; border: none; background: transparent; font-size: 12.5px; font-weight: 600; color: #0b1913; outline: none; }
.g-comp-btn { height: 34px; border-radius: 9999px; border: none; background: #0b1d16; color: #ffffff; padding: 0 16px; font-size: 12px; font-weight: 700; cursor: pointer; flex-shrink: 0; }
.g-comp-btn:hover { background: #064e3b; }
.g-legal { max-width: 960px; margin: 6px auto 0; padding: 0 6px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; font-size: 10.5px; color: #78716c; }
:host { font-size: 13px; line-height: 1.5; overflow-wrap: anywhere; color-scheme: light; }
button, input, textarea { font-family: inherit; }
button, a { touch-action: manipulation; }
button:disabled, [aria-disabled="true"] { opacity: .55; cursor: default; }
:focus-visible, .g-comp:focus-within { outline: 2px solid #059669; outline-offset: 2px; }
.g-dialog { position: fixed; inset: auto 22px max(58px,calc(var(--consent-inset) + 10px)) auto; width: 440px; height: min(675px, 100dvh - max(88px,calc(var(--consent-inset) + 30px))); max-width: none; max-height: none; margin: 0; padding: 0; background: transparent; border: none; overflow: visible; color: inherit; }
.g-ws > .g-shell:only-child { grid-column:1/-1; }
.g-dialog::backdrop { background: #0b1d16; }
.g-dialog .g-shell { height: 100%; }
.g-head-id>div { min-width: 0; }
.g-hbtn { text-decoration:none; min-height: 32px; display: inline-flex; align-items:center; justify-content:center; }
.g-head-btns { flex-wrap: nowrap; }
.g-comp-in:focus-visible { outline:none; }
.g-pcard-draft--on:disabled { opacity:1; }
@media (min-width:980px) { .g-head .g-ws-rail-btn { display:none; } }
.g-head-btns button:last-child { min-width:32px; }
.g-stream, .g-rail, .g-tlist, .g-cmp-scroll { overscroll-behavior: contain; }
.g-stream { min-height: 0; }
.g-stream-inner { min-width:0; }
.g-turn-user { white-space: pre-wrap; }
.g-turn-user small { display: block; }
.g-ai-card > :first-child { margin-top:0; }
.g-ai-card > :last-child { margin-bottom:0; }
.g-ai-card pre, .g-ai-card table { overflow: auto; max-width: 100%; display:block; }
.g-shell--workspace, .g-rail { height: calc(100dvh - var(--lk-header-h,92px) - 42px - var(--consent-inset));min-height:0; }
.g-ws { position:relative; max-width:1350px; margin:auto; padding:20px; }
.g-rail { overflow:auto; }
.g-tlist { min-height:80px; overflow:auto; }
.g-titem-title { text-align:left; border:none; background:none; padding:0; cursor:pointer; flex:1; overflow-wrap:anywhere; }
.g-titem-meta { display:block; }
.g-tdel { min-height:28px; min-width:28px; }
.g-rail-sec-lbl { margin-bottom:-8px; }
.g-new-btn { flex-shrink:0; }
.g-rail a, .g-pcard-draft, .g-pcard-cta { font-size:12px; }
.g-draft-row b { white-space: nowrap; }
.g-pcard-draft, .g-pcard-cta { min-height:32px; }
.g-handoff-form label { width:100%; font-size:12px; }
.g-pcard-acts { margin-top:auto; padding-top:6px; }
.g-comp-in { resize:none; line-height: 20px; padding: 5px 0; field-sizing:content; max-height:105px; }
.g-handoff-in { min-width:0; }
.g-foot, .g-head, .g-ctx-bar { flex-shrink:0; }
.g-legal { justify-content:center; text-align:center; gap:3px 14px; align-items:center; position:relative; }
.g-help { color:#065f46; font-weight:700; }
.g-help summary { cursor:pointer; padding:3px 8px; font-size:11.5px; }
.g-help nav { position:absolute; right:2px; bottom:100%; z-index:2; display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); align-items:center; width:min(390px,100%); max-height:45dvh; overflow:auto; border-radius:18px; box-shadow:0 10px 36px #0b1d1630; background:white; border:1px solid #d7e3dc; padding:8px; }
.g-help a { color:inherit; text-align:start; display:flex; align-items:center; font-size:12px; min-height:44px; padding:4px 8px; border-radius:12px; }
.g-help a:hover { background:#ecfdf5; }
.g-foot .g-fault { margin:8px auto; max-width:960px; }
.g-grounding { line-height:1.45; }
fieldset { min-width:0; border:0; padding:0; margin:0; }
.linker-genie-inquiry { padding:16px; background:#fff; border-radius:18px; border:1px solid #0b19131c; }
.linker-genie-inquiry p { margin:0 0 8px; }
.linker-genie-inquiry__title { font-weight:700; font-size:16px; }
.linker-genie-inquiry :is(input:not([type="checkbox"]),textarea), .linker-genie-app__email-input { width:100%; display:block; border:1px solid #b8c9bf; padding:8px 10px; font-size:14px; margin:4px 0 8px; color:inherit; border-radius:10px; }
.linker-genie-inquiry textarea { min-height:90px; }
.linker-genie-inquiry__trap { display:none; }
.linker-genie-inquiry__lines { padding:0; list-style:none; }
.linker-genie-inquiry__line { display:flex; justify-content:space-between; gap:10px; }
.linker-genie-inquiry__sku { display:block; }
.linker-genie-inquiry a { color:#065f46; font-weight:600; }
.linker-genie-inquiry__actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:10px 0; }
.linker-genie-inquiry button, .linker-genie-app__email button { display:inline-flex; justify-content:center; align-items:center; gap:6px; cursor:pointer; border-radius:9999px; border:none; padding:10px 14px; background:#0b1d16; color:#fff; font-size:12px; font-weight:700; }
.linker-genie-inquiry__error { color:#982811; }
@media (max-width:979px) {
 .g-ws { padding:8px; display:block; }
 .g-shell--workspace,.g-rail { height: calc(100dvh - var(--lk-header-h,80px) - 20px - var(--consent-inset)); }
 .g-rail { position:absolute; left:8px; right:8px; z-index:2; top:8px; max-height: calc(100% - 16px); box-shadow:0 10px 38px #0b19134d; }
 .g-shell--workspace .g-stream { padding:14px; }
}
@media (max-width:859px) {
 .g-dialog { inset:0; width:100%; height:calc(100dvh - var(--consent-inset));bottom:auto; }
 .g-dialog .g-shell { border-radius:0; border:none; padding-block: env(safe-area-inset-top) env(safe-area-inset-bottom); }
 .g-head-id { flex:1 1 160px; }
 .g-head { gap:8px; }
 .g-ctx-bar { padding:5px 14px; max-height:46px; overflow:auto; }
 .g-comp-in { font-size:16px; }
 .g-attach-btn,.g-comp-btn { padding-inline:10px; }
 .g-foot { padding-inline:9px; }
 .g-pcard { gap:8px; padding:10px; }
 .g-pcard-pedestal { width:62px; height:68px; }
}
`;
