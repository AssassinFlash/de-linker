( function () {
	const root = document.getElementById( 'home-a' );
	if ( ! root ) {
		return;
	}

	// 1. Mobile .hero-ops disclosure close on outside click / Escape
	const disclosure = root.querySelector( '.hero-ops-info' );
	if ( disclosure ) {
		document.addEventListener( 'click', ( event ) => {
			if ( disclosure.open && ! disclosure.contains( event.target ) ) {
				disclosure.open = false;
			}
		} );
		disclosure.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' && disclosure.open ) {
				disclosure.open = false;
				disclosure.querySelector( 'summary' )?.focus();
			}
		} );
	}

	// 2. Lazy video hydration via IntersectionObserver (0 initial video requests at page load)
	function hydrateAndPlay( video ) {
		if ( ! video || ! video.getClientRects().length ) {
			return;
		}
		const sources = video.querySelectorAll( 'source[data-src]' );
		if ( sources.length && ! sources[ 0 ].hasAttribute( 'src' ) ) {
			sources.forEach( ( source ) => {
				source.src = source.dataset.src;
			} );
			video.load();
		}
		video.muted = true;
		video.play().catch( () => {} );
	}

	if ( 'IntersectionObserver' in window ) {
		const videoObserver = new IntersectionObserver(
			( entries ) => {
				entries.forEach( ( entry ) => {
					const video = entry.target;
					if (
						entry.isIntersecting &&
						video.getClientRects().length
					) {
						hydrateAndPlay( video );
					} else {
						video.pause();
					}
				} );
			},
			{ rootMargin: '80px 0px' }
		);
		root.querySelectorAll(
			'video.lk-lazy-video:not(.lk-hover-video)'
		).forEach( ( video ) => {
			videoObserver.observe( video );
		} );
	}

	root.querySelectorAll( 'video.lk-hover-video' ).forEach( ( video ) => {
		const card = video.closest( '.lk-hero-card' ) || video;
		card.addEventListener( 'pointerenter', () => hydrateAndPlay( video ) );
		card.addEventListener( 'focusin', () => hydrateAndPlay( video ) );
		card.addEventListener( 'pointerleave', () => video.pause() );
		card.addEventListener( 'focusout', () => video.pause() );
	} );

	// 3. Helper to update [data-linker-direct-inquiry] context title in memory
	function bindInquiryTitle( link, title ) {
		if ( ! link || ! link.dataset.linkerDirectInquiry ) {
			return;
		}
		try {
			const payload = JSON.parse( link.dataset.linkerDirectInquiry );
			payload.title = title;
			link.dataset.linkerDirectInquiry = JSON.stringify( payload );
		} catch {}
	}

	// 4. Hero Quick Launch Bar -> binds Application / Size / Country to Direct Inquiry Modal
	const launchbar = root.querySelector( '[data-lk-launchbar]' );
	if ( launchbar ) {
		const app = launchbar.querySelector( '[data-lk-launch-app]' );
		const size = launchbar.querySelector( '[data-lk-launch-size]' );
		const country = launchbar.querySelector( '[data-lk-launch-country]' );
		const submit = launchbar.querySelector( '.lk-launch-submit' );
		const syncLaunch = () => {
			if ( app && size && country && submit ) {
				bindInquiryTitle(
					submit,
					`${ app.value } · ${ size.value } · ${ country.value }`
				);
			}
		};
		[ app, size, country ].forEach( ( el ) =>
			el?.addEventListener( 'change', syncLaunch )
		);
		syncLaunch();
	}

	// 5. Ch. 01 Why Linker — 4-Pillar Facility Switcher
	const pillars = root.querySelector( '[data-lk-pillars]' );
	if ( pillars ) {
		const tabs = pillars.querySelectorAll( '[data-lk-pillar-tab]' );
		const panels = pillars.querySelectorAll( '[data-lk-pillar-panel]' );
		const selectPillar = ( idx ) => {
			tabs.forEach( ( btn, i ) =>
				btn.setAttribute( 'aria-pressed', String( i === idx ) )
			);
			panels.forEach( ( panel, i ) => {
				panel.hidden = i !== idx;
			} );
		};
		tabs.forEach( ( btn, idx ) => {
			btn.addEventListener( 'click', () => selectPillar( idx ) );
			btn.addEventListener( 'mouseenter', () => selectPillar( idx ) );
		} );
	}

	// 6. Ch. 02 Solutions — 4-Application Tabs + SVG Ring Auto-Cycle + 01/02/03 Hotspots
	const scenarios = root.querySelector( '[data-lk-scenarios]' );
	if ( scenarios ) {
		const tabs = Array.from(
			scenarios.querySelectorAll( '[data-lk-scene-tab]' )
		);
		const panels = Array.from(
			scenarios.querySelectorAll( '[data-lk-scene-panel]' )
		);
		const cycleBtn = scenarios.querySelector( '[data-lk-cycle-toggle]' );
		const CIRC = 59.69;
		let activeIdx = 0;
		let progress = 0;
		let hoverPaused = false;
		let manualPaused = false;
		let inView = false;

		const updateRings = () => {
			tabs.forEach( ( tab, i ) => {
				const ring = tab.querySelector( '[data-lk-ring]' );
				if ( ring ) {
					ring.style.strokeDashoffset = String(
						i === activeIdx ? CIRC * ( 1 - progress ) : CIRC
					);
				}
			} );
		};

		const selectScene = ( idx ) => {
			activeIdx = idx;
			progress = 0;
			tabs.forEach( ( tab, i ) =>
				tab.setAttribute( 'aria-selected', String( i === idx ) )
			);
			panels.forEach( ( panel, i ) => {
				panel.hidden = i !== idx;
				if ( i === idx ) {
					hydrateAndPlay(
						panel.querySelector( 'video.lk-lazy-video' )
					);
				} else {
					panel.querySelector( 'video.lk-lazy-video' )?.pause();
				}
			} );
			updateRings();
		};

		tabs.forEach( ( tab, idx ) =>
			tab.addEventListener( 'click', () => selectScene( idx ) )
		);

		panels.forEach( ( panel ) => {
			const dots = panel.querySelectorAll( '[data-lk-hotspot]' );
			const cards = panel.querySelectorAll( '[data-lk-hw]' );
			const callout = panel.querySelector( '[data-lk-callout]' );
			const selectHotspot = ( hIdx ) => {
				dots.forEach( ( dot, i ) => {
					const on = i === hIdx;
					dot.setAttribute( 'aria-pressed', String( on ) );
					if ( on && callout ) {
						callout.textContent = dot.dataset.lkNote || '';
					}
				} );
				cards.forEach( ( card, i ) =>
					card.classList.toggle( 'is-active', i === hIdx )
				);
			};
			dots.forEach( ( dot, hIdx ) => {
				dot.addEventListener( 'click', () => selectHotspot( hIdx ) );
				dot.addEventListener( 'mouseenter', () =>
					selectHotspot( hIdx )
				);
			} );
			cards.forEach( ( card, hIdx ) => {
				card.addEventListener( 'mouseenter', () =>
					selectHotspot( hIdx )
				);
			} );
		} );

		scenarios.addEventListener( 'mouseenter', () => {
			hoverPaused = true;
		} );
		scenarios.addEventListener( 'mouseleave', () => {
			hoverPaused = false;
		} );
		cycleBtn?.addEventListener( 'click', () => {
			manualPaused = ! manualPaused;
			cycleBtn.setAttribute( 'aria-pressed', String( manualPaused ) );
		} );

		if ( 'IntersectionObserver' in window ) {
			new IntersectionObserver( ( entries ) => {
				inView = Boolean( entries[ 0 ]?.isIntersecting );
			} ).observe( scenarios );
		}

		const reduced = window.matchMedia?.(
			'(prefers-reduced-motion: reduce)'
		).matches;
		if ( ! reduced ) {
			window.setInterval( () => {
				if (
					! inView ||
					hoverPaused ||
					manualPaused ||
					document.hidden
				) {
					return;
				}
				progress += 0.025;
				if ( progress >= 1 ) {
					selectScene( ( activeIdx + 1 ) % tabs.length );
				} else {
					updateRings();
				}
			}, 200 );
		}
	}

	// 7. Ch. 05 System Portfolio — Brand x Category Filter + Expand + Field PiP Preview
	const portfolio = root.querySelector( '[data-lk-portfolio]' );
	if ( portfolio ) {
		const brandBtns = portfolio.querySelectorAll( '[data-lk-brand]' );
		const catBtns = portfolio.querySelectorAll( '[data-lk-cat]' );
		const items = portfolio.querySelectorAll( '[data-lk-item]' );
		const expandBtn = portfolio.querySelector( '[data-lk-expand]' );
		let activeBrand = 'ALL';
		let activeCat = 'all';
		let expanded = false;

		const applyFilter = () => {
			const unfiltered = activeBrand === 'ALL' && activeCat === 'all';
			items.forEach( ( item ) => {
				const b = item.dataset.brand;
				const brandOk =
					activeBrand === 'ALL' ||
					( activeBrand === 'PYL_CHINT'
						? b === 'Pylontech' ||
							b === 'Chint' ||
							item.dataset.cat === 'transfer' ||
							item.dataset.cat === 'ems-ev'
						: b === activeBrand );
				const catOk =
					activeCat === 'all' || item.dataset.cat === activeCat;
				const featOk =
					! unfiltered || expanded || item.dataset.featured === '1';
				item.hidden = ! ( brandOk && catOk && featOk );
			} );
			if ( expandBtn ) {
				expandBtn.hidden = ! unfiltered;
				expandBtn.setAttribute( 'aria-expanded', String( expanded ) );
				const label = expandBtn.querySelector( 'span' );
				if ( label ) {
					label.textContent = expanded
						? expandBtn.dataset.less
						: expandBtn.dataset.more;
				}
			}
		};

		brandBtns.forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				activeBrand = btn.dataset.lkBrand || 'ALL';
				brandBtns.forEach( ( b ) =>
					b.setAttribute( 'aria-pressed', String( b === btn ) )
				);
				applyFilter();
			} )
		);
		catBtns.forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				activeCat = btn.dataset.lkCat || 'all';
				catBtns.forEach( ( b ) =>
					b.setAttribute( 'aria-pressed', String( b === btn ) )
				);
				applyFilter();
			} )
		);
		expandBtn?.addEventListener( 'click', () => {
			expanded = ! expanded;
			applyFilter();
		} );

		items.forEach( ( item ) => {
			const pip = item.querySelector( '[data-lk-pip-toggle]' );
			const overlay = item.querySelector( '[data-lk-field-overlay]' );
			if ( ! pip || ! overlay ) {
				return;
			}
			const toggle = ( show ) => {
				overlay.hidden = ! show;
				item.classList.toggle( 'is-field', show );
				pip.setAttribute( 'aria-pressed', String( show ) );
			};
			pip.addEventListener( 'mouseenter', () => toggle( true ) );
			pip.addEventListener( 'mouseleave', () => toggle( false ) );
			pip.addEventListener( 'click', () => toggle( overlay.hidden ) );
		} );
	}

	// 8. Ch. 06 Praxis — 5-Chapter Installation Video Switcher + Grid Bands + 3 Benefit Toggles
	const praxis = root.querySelector( '[data-lk-praxis]' );
	if ( praxis ) {
		const vidTabs = praxis.querySelectorAll( '[data-lk-vid-tab]' );
		const vidSlides = praxis.querySelectorAll( '[data-lk-vid-slide]' );
		vidTabs.forEach( ( tab, idx ) =>
			tab.addEventListener( 'click', () => {
				vidTabs.forEach( ( t, i ) =>
					t.setAttribute( 'aria-pressed', String( i === idx ) )
				);
				vidSlides.forEach( ( slide, i ) => {
					slide.hidden = i !== idx;
					const v = slide.querySelector( 'video' );
					if ( i === idx ) {
						hydrateAndPlay( v );
					} else {
						v?.pause();
					}
				} );
			} )
		);

		const vdeTabs = praxis.querySelectorAll( '[data-lk-vde-tab]' );
		const vdePanels = praxis.querySelectorAll( '[data-lk-vde-panel]' );
		vdeTabs.forEach( ( tab, idx ) =>
			tab.addEventListener( 'click', () => {
				vdeTabs.forEach( ( t, i ) =>
					t.setAttribute( 'aria-pressed', String( i === idx ) )
				);
				vdePanels.forEach( ( p, i ) => {
					p.hidden = i !== idx;
				} );
			} )
		);

		const sim14a = praxis.querySelector( '[data-lk-sim-14a]' );
		sim14a?.querySelectorAll( '[data-sim-mode]' ).forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				const dim = btn.dataset.simMode === 'dim';
				sim14a
					.querySelectorAll( '[data-sim-mode]' )
					.forEach( ( b ) =>
						b.setAttribute( 'aria-pressed', String( b === btn ) )
					);
				const readout = sim14a.querySelector( '[data-sim-readout]' );
				const bar = sim14a.querySelector( '[data-sim-bar]' );
				if ( readout ) {
					readout.textContent = dim ? '4,2 kW Limit' : '22,0 kW';
				}
				if ( bar ) {
					bar.style.width = dim ? '19%' : '82%';
				}
			} )
		);

		const simSts = praxis.querySelector( '[data-lk-sim-sts]' );
		simSts?.querySelectorAll( '[data-sts-mode]' ).forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				const key =
					btn.dataset.stsMode === 'backup' ? 'backup' : 'grid';
				simSts
					.querySelectorAll( '[data-sts-mode]' )
					.forEach( ( b ) =>
						b.setAttribute( 'aria-pressed', String( b === btn ) )
					);
				[
					'[data-sts-state]',
					'[data-sts-time]',
					'[data-sts-supply]',
				].forEach( ( sel ) => {
					const el = simSts.querySelector( sel );
					if ( el ) {
						el.textContent = el.dataset[ key ] || '';
					}
				} );
			} )
		);

		const simCap = praxis.querySelector( '[data-lk-sim-cap]' );
		simCap?.querySelectorAll( '[data-cap-mode]' ).forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				const key =
					btn.dataset.capMode === 'nominal' ? 'nominal' : 'usable';
				simCap
					.querySelectorAll( '[data-cap-mode]' )
					.forEach( ( b ) =>
						b.setAttribute( 'aria-pressed', String( b === btn ) )
					);
				[
					'[data-cap-lbl]',
					'[data-cap-val]',
					'[data-cap-note]',
				].forEach( ( sel ) => {
					const el = simCap.querySelector( sel );
					if ( el ) {
						el.textContent = el.dataset[ key ] || '';
					}
				} );
				const bar = simCap.querySelector( '[data-cap-bar]' );
				if ( bar ) {
					bar.style.width = key === 'usable' ? '91.1%' : '100%';
				}
			} )
		);
	}

	// 9. Ch. 08 Contact Desk — Country x Capacity Selector + 1-Click Copy Toast
	const contact = root.querySelector( '[data-lk-contact]' );
	if ( contact ) {
		const countryBtns = contact.querySelectorAll( '[data-lk-country]' );
		const tierBtns = contact.querySelectorAll( '[data-lk-tier]' );
		const openBtn = contact.querySelector( '.lk-contact-open' );
		let selectedCountry = 'DE';
		let selectedTier = '100 - 500 kWh';

		const syncContact = () =>
			bindInquiryTitle(
				openBtn,
				`Solar & Storage Project · ${ selectedTier } · ${ selectedCountry }`
			);
		countryBtns.forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				selectedCountry = btn.dataset.lkCountry || 'DE';
				countryBtns.forEach( ( b ) =>
					b.setAttribute( 'aria-pressed', String( b === btn ) )
				);
				syncContact();
			} )
		);
		tierBtns.forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				selectedTier = btn.dataset.lkTier || '100 - 500 kWh';
				tierBtns.forEach( ( b ) =>
					b.setAttribute( 'aria-pressed', String( b === btn ) )
				);
				syncContact();
			} )
		);
		syncContact();
	}

	const toast = root.querySelector( '[data-lk-toast]' );
	let toastTimer = 0;
	root.querySelectorAll( '[data-lk-copy]' ).forEach( ( btn ) =>
		btn.addEventListener( 'click', () => {
			const val = btn.dataset.lkCopy || '';
			if ( ! val ) {
				return;
			}
			navigator.clipboard?.writeText( val ).catch( () => {} );
			if ( toast ) {
				toast.textContent =
					( toast.dataset.prefix || 'Copied: ' ) + val;
				toast.hidden = false;
				window.clearTimeout( toastTimer );
				toastTimer = window.setTimeout( () => {
					toast.hidden = true;
				}, 2400 );
			}
		} )
	);
} )();
