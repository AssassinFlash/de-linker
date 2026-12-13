<?php
/**
 * Single-response reader. Inline the controls so the cited page can appear
 * without additional requests for the viewer, fonts, scripts or styles.
 *
 * @package Linker\Commerce
 */

if ( ! isset( $webp ) ) {
	exit;
}
$de       = 'de' === $language;
$label    = $de ? 'Seite' : 'Page';
$filename = rawurldecode( basename( $url ) );
$original = $url . '#page=' . $page;
$previous = $page - 1;
$next     = $page + 1;
$reader   = $url . '?linker_preview=' . $language . '-';
$image    = base64_encode( $webp ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Inline WebP image.
?>
<!doctype html>
<html lang="<?php echo esc_attr( $language ); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="data:,">
<title><?php echo esc_html( "$label $page / $total · $filename" ); ?></title>
<style>
* { box-sizing: border-box; }
body {
	margin: 0;
	background: #e7edeb;
	color: #15352f;
	font: 500 14px/1.4 system-ui, sans-serif;
	display: flex;
	flex-direction: column;
	height: 100vh;
	height: 100dvh;
}
header, nav, form, aside, label { display: flex; align-items: center; gap: 8px; }
header { padding: 12px 24px; gap: 24px; background: #fff; border-bottom: 1px solid #cdd9d6; }
h1 { flex: 1; min-width: 0; margin: 0; font-size: 15px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
nav { order: 3; }
a, button, input, .spacer {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	border: 1px solid #d7e0dd;
	border-radius: 8px;
	color: inherit;
	background: #fff;
	height: 44px;
	min-width: 44px;
	font: inherit;
	text-decoration: none;
}
a, button { cursor: pointer; }
a:hover, button:hover { background: #edf6f4; }
a:focus-visible, button:focus-visible, input:focus-visible { outline: 3px solid #0c7f73; outline-offset: 2px; }
nav a { padding: 0 14px; font-weight: 600; }
nav [download] { background: #076c61; border-color: #076c61; color: white; }
nav [download]:hover { background: #05544b; }
form a, button, .spacer { font-size: 22px; line-height: 1; }
.spacer, button:disabled { color: #82938e; background: #f2f5f4; }
input { width: 52px; text-align: center; appearance: textfield; font-size: 16px; }
input::-webkit-inner-spin-button, input::-webkit-outer-spin-button { appearance: none; }
[data-zoom=reset] { width: 56px; font-size: 13px; }
main { flex: 1; overflow: auto; padding: 20px; }
main img {
	display: block;
	margin: 0 auto;
	max-width: 100%;
	max-height: 100%;
	cursor: zoom-in;
	background: white;
	box-shadow: 0 4px 20px #15352f1c;
}
main img + img { display: none; }
@media screen and (max-width: 680px) {
	main.spread img { display: block; width: 100%; aspect-ratio: 1; max-height: none; object-fit: cover; object-position: left; }
	main.spread img + img { object-position: right; margin-top: 10px; }
}
main.enlarged img { max-height: none; max-width: none; width: var(--paper-width); cursor: zoom-out; }
@media (max-width: 960px) {
	header { flex-wrap: wrap; justify-content: space-between; padding: 10px 16px; gap: 8px; }
	h1 { flex-basis: 100%; font-size: 14px; }
	nav a { padding-inline: 10px; font-size: 13px; }
}
@media (max-width: 780px) {
	header { padding: 10px; gap: 8px 4px; }
	nav { width: 100%; order: 0; }
	nav a { flex: 1 1 auto; padding-inline: 6px; }
	main { padding: 10px; }
	form, aside, label { gap: 4px; }
	input { width: 46px; }
}
@media (max-width: 375px) {
	header { justify-content: center; }
	nav { flex-wrap: wrap; }
}
@media print {
	header { display: none; }
	body, main { display: block; background: white; height: auto; padding: 0; }
	main img, main.enlarged img { width: auto !important; max-width: 100%; max-height: 100vh; box-shadow: none; }
}
</style>
</head>
<body>
<header>
	<h1 title="<?php echo esc_attr( $filename ); ?>"><?php echo esc_html( str_replace( '_', ' ', $filename ) ); ?></h1>
	<nav>
		<a href="<?php echo esc_url( $original ); ?>"><?php echo esc_html( $de ? 'PDF öffnen oder drucken' : 'Open or print PDF' ); ?></a>
		<a href="<?php echo esc_url( $url ); ?>" download><?php echo esc_html( $de ? 'PDF herunterladen' : 'Download PDF' ); ?></a>
	</nav>
	<form>
		<?php if ( $page > 1 ) : ?>
			<a rel="prev" href="<?php echo esc_url( $reader . $previous . '#page=' . $previous ); ?>" aria-label="<?php echo esc_attr( $de ? 'Vorherige Seite' : 'Previous page' ); ?>">‹</a>
		<?php else : ?>
			<span class="spacer" aria-hidden="true">‹</span>
		<?php endif; ?>
		<label><?php echo esc_html( $label ); ?> <input type="number" inputmode="numeric" min="1" max="<?php echo (int) $total; ?>" value="<?php echo (int) $page; ?>" required></label>
		<span>/ <?php echo (int) $total; ?></span>
		<?php if ( $page < $total ) : ?>
			<a rel="next" href="<?php echo esc_url( $reader . $next . '#page=' . $next ); ?>" aria-label="<?php echo esc_attr( $de ? 'Nächste Seite' : 'Next page' ); ?>">›</a>
		<?php else : ?>
			<span class="spacer" aria-hidden="true">›</span>
		<?php endif; ?>
	</form>
	<aside aria-label="Zoom">
		<button data-zoom="out" aria-label="<?php echo esc_attr( $de ? 'Verkleinern' : 'Zoom out' ); ?>" disabled>−</button>
		<button data-zoom="reset" aria-label="<?php echo esc_attr( $de ? 'Ganze Seite' : 'Fit page' ); ?>">100%</button>
		<button data-zoom="in" aria-label="<?php echo esc_attr( $de ? 'Vergrößern' : 'Zoom in' ); ?>">+</button>
	</aside>
</header>
<main>
	<img data-page="<?php echo (int) $page; ?>" alt="<?php echo esc_attr( "$filename · $label $page / $total" ); ?>" src="data:image/webp;base64,<?php echo esc_attr( $image ); ?>">
</main>
<script>
const sheet = document.querySelector('main img');
const viewport = document.querySelector('main');
const field = document.querySelector('input');
const original = document.querySelector('a[download]').href;
const current = Number(sheet.dataset.page);
// The two square leaves of a 2:1 spread share a single download and PDF number.
// On small screens show them top-to-bottom. Printing always uses the full original spread.
function showSpread() {
	if (current > 1 && Math.abs(sheet.naturalWidth / sheet.naturalHeight - 2) < 0.002) {
		const right = sheet.cloneNode();
		right.removeAttribute('data-page');
		right.alt = '';
		viewport.append(right);
		viewport.classList.add('spread');
	}
}
if (sheet.complete) showSpread();
else sheet.addEventListener('load', showSpread, {once: true});
const lang = document.documentElement.lang;
function go(page, replace = false) {
	if (Number.isInteger(page) && page > 0 && page <= Number(field.max) && page !== current) {
		const url = original + '?linker_preview=' + lang + '-' + page + '#page=' + page;
		if (replace) location.replace(url);
		else location.assign(url);
	}
}
function readHash() {
	const target = /^#page=([1-9]\d{0,2})$/.exec(location.hash);
	if (target && Number(target[1]) <= Number(field.max)) {
		go(Number(target[1]), true);
	} else {
		history.replaceState(null, '', '#page=' + current);
	}
}
readHash();
window.addEventListener('hashchange', readHash);
window.addEventListener('pageshow', () => { field.value = current; });
document.querySelector('form').addEventListener('submit', event => {
	event.preventDefault();
	go(field.valueAsNumber);
});
field.addEventListener('focus', () => field.select());
document.addEventListener('keydown', event => {
	if (event.target === field || event.altKey || event.metaKey || event.ctrlKey) return;
	if (event.key === 'ArrowRight') go(current + 1);
	if (event.key === 'ArrowLeft') go(current - 1);
});
const minus = document.querySelector('[data-zoom=out]');
const plus = document.querySelector('[data-zoom=in]');
const reset = document.querySelector('[data-zoom=reset]');
let zoom = 1;
function setZoom(next, x = 0, y = 0) {
	const width = sheet.getBoundingClientRect().width / zoom;
	zoom = next;
	viewport.classList.toggle('enlarged', zoom > 1);
	viewport.style.setProperty('--paper-width', Math.round(width * zoom) + 'px');
	minus.disabled = zoom === 1;
	plus.disabled = zoom === 4;
	reset.textContent = zoom * 100 + '%';
	viewport.scrollLeft = x * sheet.width - viewport.clientWidth / 2;
	viewport.scrollTop = y * sheet.height - viewport.clientHeight / 2;
}
minus.onclick = () => setZoom(zoom - 1);
plus.onclick = () => setZoom(zoom + 1);
reset.onclick = () => setZoom(1);
viewport.onclick = event => {
	const target = event.target;
	if (target.tagName !== 'IMG') return;
	const x = event.offsetX / target.width;
	const y = event.offsetY / target.height + (target === sheet ? 0 : 1);
	setZoom(zoom > 1 ? 1 : 3, x, y);
};
</script>
</body>
</html>
