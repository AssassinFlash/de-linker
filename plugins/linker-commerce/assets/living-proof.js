(function () {
	const observer = new IntersectionObserver( ( entries ) => {
		for ( const { target: video, isIntersecting } of entries ) {
			if ( ! isIntersecting || ! video.getClientRects().length ) {
				video.pause();
				continue;
			}
			if ( video.dataset.poster && ! video.getAttribute( 'poster' ) ) {
				video.poster = video.dataset.poster;
			}
			const sources = video.querySelectorAll( 'source[data-src]' );
			if ( ! sources[ 0 ].hasAttribute( 'src' ) ) {
				for ( const source of sources ) {
					source.src = source.dataset.src;
				}
				video.load();
			}
			video.muted = true;
			video.play().catch( ( error ) => {
				// A new selection or the browser's autoplay setting can leave the poster on screen.
				if ( error.name !== 'AbortError' && error.name !== 'NotAllowedError' ) {
					console.error( error );
				}
			} );
		}
	}, { rootMargin: '120px 0px' } );

	document.querySelectorAll( '.lp-surface video' ).forEach( ( video ) => observer.observe( video ) );

	function selectMedia( video, base ) {
		observer.unobserve( video );
		video.pause();
		const wasLoaded = video.querySelector( 'source[src]' );
		for ( const source of video.querySelectorAll( 'source' ) ) {
			source.removeAttribute( 'src' );
			if ( base ) {
				const extension = source.type.split( '/' )[ 1 ];
				source.dataset.src = base + '.' + extension;
			}
		}
		if ( wasLoaded ) {
			video.load();
		}
		video.hidden = ! base;
		video.removeAttribute( 'poster' );
		if ( base ) {
			video.dataset.poster = base + '.webp';
			observer.observe( video );
		} else {
			delete video.dataset.poster;
		}
	}

	function showCopy( container, entry ) {
		for ( const field of container.querySelectorAll( '[data-lp-copy]' ) ) {
			field.textContent = entry[ field.dataset.lpCopy ];
		}
	}

	const shorts = document.getElementById( 'living-proof-shorts' );
	if ( shorts ) {
		const stage = shorts.querySelector( '.m1-app-stage' );
		const buttons = stage.querySelectorAll( '[data-lp-short]' );
		const dialog = shorts.querySelector( '.lp-oem-dialog' );
		for ( const button of buttons ) {
			button.addEventListener( 'click', () => {
				if ( button.getAttribute( 'aria-pressed' ) === 'true' ) {
					return;
				}
				const item = JSON.parse( button.dataset.lpItem );
				buttons.forEach( ( el ) => el.setAttribute( 'aria-pressed', String( el === button ) ) );
				showCopy( stage, item );
				selectMedia( stage.querySelector( 'video' ), item.film ? '' : item.media );
				const poster = stage.querySelector( '[data-lp-poster]' );
				poster.hidden = ! item.film;
				if ( item.film ) {
					poster.src = item.media + '.webp';
					poster.alt = item.alt;
				}
				const link = stage.querySelector( '[data-lp-short-link]' );
				link.hidden = Boolean( item.film );
				if ( item.url ) {
					link.href = item.url;
				}
				stage.querySelector( '.lp-oem-trigger' ).hidden = ! item.film;
			} );
		}

		shorts.querySelectorAll( '.lp-oem-trigger' ).forEach( ( trigger ) => {
			trigger.addEventListener( 'click', () => {
				const frame = document.createElement( 'iframe' );
				frame.title = trigger.dataset.ytTitle;
				frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
				frame.allowFullscreen = true;
				frame.src = 'https://www.youtube-nocookie.com/embed/' + trigger.dataset.ytId + '?autoplay=1&rel=0';
				dialog.querySelector( '#lp-oem-title' ).textContent = frame.title;
				dialog.querySelector( '.lp-dialog-player' ).append( frame );
				dialog.showModal();
			} );
		} );
		dialog.querySelector( '[data-lp-close]' ).addEventListener( 'click', () => dialog.close() );
		dialog.addEventListener( 'click', ( event ) => {
			if ( event.target === dialog ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', () => {
			const frame = dialog.querySelector( 'iframe' );
			if ( frame ) {
				frame.src = 'about:blank';
				frame.remove();
			}
		} );
	}

	const tools = document.getElementById( 'living-proof-tools' );
	if ( tools ) {
		const steps = JSON.parse( tools.dataset.lpSteps );
		const buttons = tools.querySelectorAll( '[data-lp-step]' );
		const progress = tools.querySelectorAll( '.m3-progress-line' );
		for ( const button of buttons ) {
			button.addEventListener( 'click', () => {
				if ( button.getAttribute( 'aria-pressed' ) === 'true' ) {
					return;
				}
				const index = button.dataset.lpStep;
				const step = steps[ index ];
				for ( const el of buttons ) {
					el.setAttribute( 'aria-pressed', String( el.dataset.lpStep === index ) );
				}
				progress.forEach( ( bar ) => { bar.style.width = '0%'; } );
				showCopy( tools, step );
				tools.querySelectorAll( '[data-lp-tool-url]' ).forEach( ( a ) => { a.href = step.url; } );
				tools.querySelectorAll( '.m3-tick' ).forEach( ( tick, i ) => tick.classList.toggle( 'on', i < step.ticks ) );
				tools.querySelectorAll( 'video' ).forEach( ( video ) => selectMedia( video, step.media ) );
			} );
		}
		const desktopVideo = tools.querySelector( '.lp-desktop-only video' );
		desktopVideo.addEventListener( 'timeupdate', () => {
			if ( desktopVideo.duration > 0 ) {
				const bar = tools.querySelector( '.m3-step-btn[aria-pressed="true"] .m3-progress-line' );
				bar.style.width = ( 100 * desktopVideo.currentTime / desktopVideo.duration ) + '%';
			}
		} );
	}
})();
