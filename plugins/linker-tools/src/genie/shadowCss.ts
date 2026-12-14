import { panel } from './styles/panel';
import { history } from './styles/history';
import { messages } from './styles/messages';
import { products } from './styles/products';
import { comparison } from './styles/comparison';
import { contact } from './styles/contact';
import { composer } from './styles/composer';
import { welcome } from './styles/welcome';

// The page controls the host position. These rules stay inside the shadow root.
export const shadowCss = /* css */ `
:host {
	all: initial;
	display: block;
	color-scheme: light;
	font: 400 14px/1.5 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
	color: #0b1913;
	-webkit-font-smoothing: antialiased;
	overflow-wrap: anywhere;
}
*, *::before, *::after { box-sizing: border-box; }
button, input, textarea { font-family: inherit; }
button, a, summary { touch-action: manipulation; }
button, summary { min-width: 44px; min-height: 44px; cursor: pointer; }
button:disabled, [aria-disabled="true"] { opacity: .55; cursor: default; }
fieldset { min-width: 0; border: 0; padding: 0; margin: 0; }
:focus-visible { outline: 2px solid #047857; outline-offset: 2px; }
.g-link {
	display: inline-flex;
	align-items: center;
	vertical-align: middle;
	min-height: 44px;
	min-width: 44px;
	max-width: 100%;
	color: #065f46;
	font-weight: 700;
	text-decoration: underline;
	text-underline-offset: 3px;
}
.g-stream, .g-rail, .g-tlist, .g-help nav { overscroll-behavior: contain; }
${ panel }
${ history }
${ messages }
${ products }
${ comparison }
${ contact }
${ composer }
${ welcome }
`;
