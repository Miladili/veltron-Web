( function( $, window, document ) {
	'use strict';

	var CHECK_SVG = '<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>';

	function parseJsonAttr( $el, attrName ) {
		var raw = $el.attr( attrName );
		if ( ! raw ) {
			return null;
		}
		try {
			return JSON.parse( raw );
		} catch ( e ) {
			return null;
		}
	}

	function escapeHtml( str ) {
		return String( str || '' )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	function buildVideoEmbedHtml( url ) {
		if ( ! url ) {
			return '';
		}
		var trimmed = url.trim();

		// YouTube
		var ytMatch = trimmed.match( /(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/i );
		if ( ytMatch && ytMatch[1] ) {
			return '<iframe src="https://www.youtube.com/embed/' + encodeURIComponent( ytMatch[1] ) + '?autoplay=1&rel=0" allow="autoplay; fullscreen" allowfullscreen></iframe>';
		}

		// Vimeo
		var vmMatch = trimmed.match( /vimeo\.com\/(?:video\/)?(\d+)/i );
		if ( vmMatch && vmMatch[1] ) {
			return '<iframe src="https://player.vimeo.com/video/' + encodeURIComponent( vmMatch[1] ) + '?autoplay=1" allow="autoplay; fullscreen" allowfullscreen></iframe>';
		}

		// Aparat
		var apMatch = trimmed.match( /aparat\.com\/v\/([A-Za-z0-9]+)/i );
		if ( apMatch && apMatch[1] ) {
			return '<iframe src="https://www.aparat.com/video/video/embed/videohash/' + encodeURIComponent( apMatch[1] ) + '/vt/frame" allowFullScreen="true"></iframe>';
		}

		// Direct video file
		if ( /\.(mp4|webm|ogg)(\?.*)?$/i.test( trimmed ) ) {
			return '<video controls autoplay playsinline src="' + escapeHtml( trimmed ) + '"></video>';
		}

		return '<iframe src="' + escapeHtml( trimmed ) + '" allowfullscreen></iframe>';
	}

	function resolveAjaxUrl() {
		if ( window.wspFrontendData && window.wspFrontendData.ajaxUrl ) {
			return window.wspFrontendData.ajaxUrl;
		}
		if ( window.wc_add_to_cart_params && window.wc_add_to_cart_params.ajax_url ) {
			return window.wc_add_to_cart_params.ajax_url;
		}
		if ( window.woodmart_settings && window.woodmart_settings.ajaxurl ) {
			return window.woodmart_settings.ajaxurl;
		}
		return '/wp-admin/admin-ajax.php';
	}

	function resolveNonce() {
		return ( window.wspFrontendData && window.wspFrontendData.nonce ) ? window.wspFrontendData.nonce : '';
	}

	function resolveLang() {
		return ( window.wspFrontendData && window.wspFrontendData.lang ) ? window.wspFrontendData.lang : '';
	}

	var wspShippingState = ( window.wspFrontendData && window.wspFrontendData.shippingState ) ? window.wspFrontendData.shippingState : null;

	function formatWcPrice( amount ) {
		var fmt = ( window.wspFrontendData && window.wspFrontendData.priceFormat ) ? window.wspFrontendData.priceFormat : {};
		var decimals = ( typeof fmt.decimals === 'number' ) ? fmt.decimals : 2;
		var decSep   = fmt.decimal_sep || '.';
		var thouSep  = ( typeof fmt.thousand_sep === 'string' ) ? fmt.thousand_sep : ',';
		var symbol   = fmt.symbol || '€';
		var pos      = fmt.pos || 'left';

		var num = Math.max( 0, Number( amount ) || 0 );
		var fixed = num.toFixed( decimals );
		var parts = fixed.split( '.' );
		parts[0] = parts[0].replace( /\B(?=(\d{3})+(?!\d))/g, thouSep );
		var formatted = decimals > 0 ? parts.join( decSep ) : parts[0];

		if ( 'left' === pos ) {
			return symbol + formatted;
		}
		if ( 'left_space' === pos ) {
			return symbol + ' ' + formatted;
		}
		if ( 'right_space' === pos ) {
			return formatted + ' ' + symbol;
		}
		return formatted + symbol;
	}

	function readDomShippingState() {
		var $stateEl = $( '.wsp-shipping-cart-state' ).first();
		if ( $stateEl.length ) {
			var parsed = parseJsonAttr( $stateEl, 'data-state' );
			if ( parsed && typeof parsed === 'object' ) {
				wspShippingState = parsed;
			}
		}
		return wspShippingState;
	}

	function resolveProductScopeRoot( $el ) {
		if ( ! $el || ! $el.length ) {
			return $( [] );
		}
		var $mod = $el.closest( '.wsp-modular-widget[data-wsp-product-scope]' );
		if ( $mod.length ) {
			var scopeId = $mod.attr( 'data-wsp-product-scope' );
			return scopeId
				? $( '.wsp-modular-widget[data-wsp-product-scope="' + scopeId + '"]' )
				: $mod;
		}
		return $el.closest( '.wsp-product-page' );
	}

	function collectScopeGalleryData( $root ) {
		var merged = { defaultGallery: [], variationGalleries: {}, variationsMap: [] };
		if ( ! $root || ! $root.length ) {
			return merged;
		}
		$root.each( function() {
			var $node = $( this );
			var gd    = parseJsonAttr( $node, 'data-wsp-gallery' );
			if ( gd && typeof gd === 'object' ) {
				if ( Array.isArray( gd.defaultGallery ) && gd.defaultGallery.length ) {
					merged.defaultGallery = gd.defaultGallery;
				}
				if ( gd.variationGalleries && typeof gd.variationGalleries === 'object' && Object.keys( gd.variationGalleries ).length ) {
					merged.variationGalleries = gd.variationGalleries;
				}
				if ( Array.isArray( gd.variationsMap ) && gd.variationsMap.length ) {
					merged.variationsMap = gd.variationsMap;
				}
			}
			var vd = parseJsonAttr( $node, 'data-wsp-variations' );
			if ( vd && typeof vd === 'object' ) {
				if ( vd.variationGalleries && typeof vd.variationGalleries === 'object' && ! Object.keys( merged.variationGalleries ).length ) {
					merged.variationGalleries = vd.variationGalleries;
				}
				if ( Array.isArray( vd.variationsMap ) && vd.variationsMap.length && ! merged.variationsMap.length ) {
					merged.variationsMap = vd.variationsMap;
				}
			}
		} );
		return merged;
	}

	function updateSingleShippingBar( $bar, state ) {
		if ( ! $bar || ! $bar.length ) {
			return;
		}
		if ( $bar.length > 1 ) {
			$bar.each( function() {
				updateSingleShippingBar( $( this ), state );
			} );
			return;
		}
		var $root = resolveProductScopeRoot( $bar );
		var i18n  = ( window.wspFrontendData && window.wspFrontendData.i18n ) ? window.wspFrontendData.i18n : {};

		var source       = String( $bar.attr( 'data-source' ) || 'auto_wc' );
		var fallback     = Math.max( 0, parseFloat( $bar.attr( 'data-fallback' ) ) || 0 );
		var includeTax   = '1' === $bar.attr( 'data-include-tax' );
		var hideEmpty    = '1' === $bar.attr( 'data-hide-empty' );
		var previewOn    = '1' === $bar.attr( 'data-preview-enabled' );
		var unitPrice    = Math.max( 0, parseFloat( $bar.attr( 'data-product-price' ) ) || 0 );
		var customMsg    = String( $bar.attr( 'data-custom-msg' ) || '' );
		var customDone   = String( $bar.attr( 'data-custom-done' ) || '' );

		var threshold = parseFloat( $bar.attr( 'data-threshold' ) ) || 0;
		var subtotal  = parseFloat( $bar.attr( 'data-subtotal' ) ) || 0;
		var isEmpty   = $bar.hasClass( 'is-empty' );

		var couponFree = false;
		if ( state && typeof state === 'object' ) {
			if ( 'custom' === source ) {
				threshold = fallback;
			} else if ( state.wc_threshold !== null && typeof state.wc_threshold !== 'undefined' && Number( state.wc_threshold ) > 0 ) {
				threshold = Number( state.wc_threshold );
			} else {
				threshold = fallback;
			}

			if ( includeTax && typeof state.subtotal_incl !== 'undefined' ) {
				subtotal = Math.max( 0, Number( state.subtotal_incl ) || 0 );
			} else if ( ! includeTax && typeof state.subtotal_excl !== 'undefined' ) {
				subtotal = Math.max( 0, Number( state.subtotal_excl ) || 0 );
			} else if ( typeof state.subtotal !== 'undefined' ) {
				subtotal = Math.max( 0, Number( state.subtotal ) || 0 );
			}
			isEmpty    = ( typeof state.is_empty === 'boolean' ) ? state.is_empty : ( subtotal <= 0 );
			couponFree = !! state.coupon_free;
			$bar.attr( 'data-threshold', String( threshold ) );
			$bar.attr( 'data-subtotal', String( subtotal ) );
		}

		if ( threshold <= 0 ) {
			$bar.attr( 'hidden', 'hidden' );
			return;
		}

		var qtyVal = parseFloat( $root.find( 'form.cart input.qty' ).first().val() );
		var qty    = ( ! isNaN( qtyVal ) && qtyVal > 0 ) ? qtyVal : 1;

		var unlocked  = couponFree || ( subtotal >= threshold );
		var remaining = unlocked ? 0 : Math.max( 0, threshold - subtotal );
		var percent   = 0;
		if ( unlocked ) {
			percent = 100;
		} else if ( threshold > 0 && subtotal > 0 ) {
			percent = Math.min( 99, Math.max( 1, Math.floor( ( subtotal / threshold ) * 100 ) ) );
		}

		var remStr       = formatWcPrice( remaining );
		var thresholdStr = formatWcPrice( threshold );
		var headlineHtml = '';

		if ( unlocked ) {
			headlineHtml = customDone ? escapeHtml( customDone ) : escapeHtml( i18n.shippingUnlockedTitle || 'Free shipping unlocked!' );
		} else if ( isEmpty ) {
			if ( customMsg ) {
				headlineHtml = escapeHtml( customMsg ).replace( '{remaining}', '<strong>' + escapeHtml( remStr ) + '</strong>' );
			} else {
				var thTpl = i18n.shippingThresholdTpl || 'Free shipping on orders over %s';
				headlineHtml = escapeHtml( thTpl ).replace( '%s', '<strong>' + escapeHtml( thresholdStr ) + '</strong>' );
			}
		} else {
			if ( customMsg ) {
				headlineHtml = escapeHtml( customMsg ).replace( '{remaining}', '<strong>' + escapeHtml( remStr ) + '</strong>' );
			} else {
				var remTpl = i18n.shippingRemainingTpl || 'Add %s more for Free Shipping';
				headlineHtml = escapeHtml( remTpl ).replace( '%s', '<strong>' + escapeHtml( remStr ) + '</strong>' );
			}
		}

		var previewPct = 0;
		var subText    = '';
		var subReady   = false;
		var projected  = subtotal;

		if ( unlocked ) {
			subText  = i18n.shippingUnlockedSub || 'Your order qualifies for complimentary delivery.';
			subReady = true;
		} else if ( previewOn && unitPrice > 0 ) {
			projected = subtotal + ( unitPrice * qty );
			if ( projected >= threshold ) {
				previewPct = 100;
				subText    = i18n.shippingWithProductUnlocked || 'Adding this item unlocks Free Shipping!';
				subReady   = true;
			} else {
				previewPct   = Math.min( 99, Math.max( percent, Math.floor( ( projected / threshold ) * 100 ) ) );
				var afterRem = Math.max( 0, threshold - projected );
				var withTpl  = i18n.shippingWithProductRemTpl || 'With this item: %s left for Free Shipping';
				subText      = withTpl.replace( '%s', formatWcPrice( afterRem ) );
			}
		}

		var hasPreview = previewOn && ! unlocked && ( previewPct > percent || ( unitPrice > 0 && projected >= threshold ) );

		$bar.toggleClass( 'is-unlocked', unlocked )
			.toggleClass( 'is-empty', isEmpty )
			.toggleClass( 'has-preview', hasPreview )
			.toggleClass( 'is-preview-ready', subReady );

		if ( hideEmpty && isEmpty ) {
			$bar.attr( 'hidden', 'hidden' );
		} else {
			$bar.removeAttr( 'hidden' );
		}

		$bar.find( '.wsp-ship-title' ).html( headlineHtml );
		var $pctWrap = $bar.find( '.wsp-ship-pct' );
		if ( $pctWrap.find( '.wsp-ship-pct-cur' ).length ) {
			$pctWrap.find( '.wsp-ship-pct-cur' ).text( String( percent ) + '%' );
			var $proj = $pctWrap.find( '.wsp-ship-pct-proj' );
			if ( hasPreview ) {
				$proj.find( '.wsp-ship-pct-proj-val' ).text( String( previewPct ) + '%' );
				$proj.removeAttr( 'hidden' );
			} else {
				$proj.attr( 'hidden', 'hidden' );
			}
		} else {
			$pctWrap.text( String( percent ) + '%' );
		}
		$bar.find( '.wsp-ship-track' ).attr( 'aria-valuenow', String( percent ) );
		$bar.find( '.wsp-ship-fill' ).css( 'width', String( percent ) + '%' );
		$bar.find( '.wsp-ship-preview-fill' ).css( 'width', String( hasPreview ? previewPct : 0 ) + '%' );

		var $sub = $bar.find( '.wsp-ship-sub' );
		if ( subText ) {
			$sub.find( '.wsp-ship-sub-text' ).text( subText );
			$sub.removeAttr( 'hidden' );
		} else {
			$sub.attr( 'hidden', 'hidden' );
		}

		if ( unlocked && ! ( hideEmpty && isEmpty ) ) {
			maybeTriggerBarCelebration( $bar );
		} else {
			stopBarCelebration( $bar, true );
		}
	}

	function isBarInViewport( el ) {
		if ( ! el || ! el.getBoundingClientRect || el.offsetParent === null ) {
			return false;
		}
		var rect = el.getBoundingClientRect();
		var vh   = window.innerHeight || document.documentElement.clientHeight || 0;
		var vw   = window.innerWidth || document.documentElement.clientWidth || 0;
		if ( rect.width <= 0 || rect.height <= 0 || vh <= 0 ) {
			return false;
		}
		var visibleH = Math.min( rect.bottom, vh ) - Math.max( rect.top, 0 );
		var visibleW = Math.min( rect.right, vw ) - Math.max( rect.left, 0 );
		return visibleW > 20 && visibleH >= Math.min( rect.height * 0.35, 36 );
	}

	function stopBarCelebration( $bar, resetCelebrated ) {
		if ( ! $bar || ! $bar.length ) {
			return;
		}
		var rafId = $bar.data( 'wspConfettiRaf' );
		if ( rafId ) {
			window.cancelAnimationFrame( rafId );
			$bar.removeData( 'wspConfettiRaf' );
		}
		$bar.removeClass( 'is-celebrating' );
		$bar.find( '.wsp-ship-confetti-canvas, .wsp-ship-shine-layer' ).remove();
		if ( resetCelebrated ) {
			$bar.data( 'wspCelebrated', false );
		}
	}

	function celebrateShippingUnlock( $bar ) {
		if ( ! $bar || ! $bar.length || ! $bar.hasClass( 'is-unlocked' ) || $bar.is( '[hidden]' ) ) {
			return;
		}
		stopBarCelebration( $bar, false );
		$bar.data( 'wspCelebrated', true );
		$bar.addClass( 'is-celebrating' );
		$( '<span class="wsp-ship-shine-layer" aria-hidden="true"></span>' ).appendTo( $bar );

		var reducedMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( reducedMotion ) {
			window.setTimeout( function() {
				$bar.removeClass( 'is-celebrating' );
				$bar.find( '.wsp-ship-shine-layer' ).remove();
			}, 1500 );
			return;
		}

		var canvas = document.createElement( 'canvas' );
		canvas.className = 'wsp-ship-confetti-canvas';
		canvas.setAttribute( 'aria-hidden', 'true' );
		$bar.append( canvas );

		var dpr  = Math.min( window.devicePixelRatio || 1, 2 );
		var cssW = Math.max( 240, canvas.clientWidth || ( $bar.outerWidth() + 64 ) );
		var cssH = Math.max( 160, canvas.clientHeight || ( $bar.outerHeight() + 128 ) );
		canvas.width  = Math.round( cssW * dpr );
		canvas.height = Math.round( cssH * dpr );

		var ctx = canvas.getContext( '2d' );
		if ( ! ctx ) {
			return;
		}
		ctx.scale( dpr, dpr );

		// Origin zone inside the canvas corresponds directly to the bar body (top offset 78px, left offset 32px).
		var barCenterX = cssW * 0.5;
		var barCenterY = 78 + ( ( $bar.outerHeight() || 80 ) * 0.48 );
		var barWidth   = Math.max( 160, cssW - 64 );

		var palette = [
			'#1f7a4c',
			'#2fa366',
			'#62d394',
			'#c3935b',
			'#e2b874',
			'#f5d999',
			'#ffffff',
			'#d97706'
		];

		var particles = [];
		var total     = 52;
		for ( var i = 0; i < total; i++ ) {
			// Two lively bursts from left/right & center spread across the shipping box.
			var cluster   = ( i % 3 === 0 ) ? -0.24 : ( ( i % 3 === 1 ) ? 0.24 : 0 );
			var originX   = barCenterX + ( cluster * barWidth * 0.72 ) + ( ( Math.random() - 0.5 ) * barWidth * 0.34 );
			var originY   = barCenterY + ( ( Math.random() - 0.5 ) * 16 );
			var angle     = -Math.PI / 2 + ( ( Math.random() - 0.5 ) * 1.9 );
			var speed     = 2.6 + Math.random() * 4.9;
			var shapeRoll = Math.random();
			var shape     = shapeRoll < 0.58 ? 'rect' : ( shapeRoll < 0.82 ? 'circle' : 'star' );

			particles.push( {
				x: originX,
				y: originY,
				vx: Math.cos( angle ) * speed + ( cluster * 1.4 ),
				vy: Math.sin( angle ) * speed - 0.8,
				w: 5 + Math.random() * 5,
				h: 3 + Math.random() * 3.5,
				color: palette[ i % palette.length ],
				shape: shape,
				rot: Math.random() * Math.PI * 2,
				vRot: ( Math.random() - 0.5 ) * 0.24,
				flutterPhase: Math.random() * Math.PI * 2,
				flutterSpeed: 0.14 + Math.random() * 0.14,
				life: 0,
				maxLife: 92 + Math.floor( Math.random() * 38 )
			} );
		}

		function drawFourPointStar( c, r ) {
			c.beginPath();
			for ( var s = 0; s < 8; s++ ) {
				var rad = ( s % 2 === 0 ) ? r : r * 0.38;
				var ang = ( s * Math.PI ) / 4;
				if ( s === 0 ) {
					c.moveTo( Math.cos( ang ) * rad, Math.sin( ang ) * rad );
				} else {
					c.lineTo( Math.cos( ang ) * rad, Math.sin( ang ) * rad );
				}
			}
			c.closePath();
			c.fill();
		}

		var frame = function() {
			ctx.clearRect( 0, 0, cssW, cssH );
			var alive = 0;

			for ( var j = 0; j < particles.length; j++ ) {
				var p = particles[ j ];
				p.life += 1;
				if ( p.life >= p.maxLife ) {
					continue;
				}
				alive += 1;
				p.vx *= 0.978;
				p.vy = ( p.vy + 0.135 ) * 0.986;
				p.x  += p.vx + Math.sin( p.life * 0.11 + p.flutterPhase ) * 0.35;
				p.y  += p.vy;
				p.rot += p.vRot;
				p.flutterPhase += p.flutterSpeed;

				var progress = p.life / p.maxLife;
				var alpha    = progress < 0.65 ? 1 : Math.max( 0, 1 - ( ( progress - 0.65 ) / 0.35 ) );

				ctx.save();
				ctx.globalAlpha = alpha;
				ctx.translate( p.x, p.y );
				ctx.rotate( p.rot );
				ctx.fillStyle = p.color;

				if ( 'circle' === p.shape ) {
					ctx.beginPath();
					ctx.arc( 0, 0, p.h * 0.72, 0, Math.PI * 2 );
					ctx.fill();
				} else if ( 'star' === p.shape ) {
					drawFourPointStar( ctx, p.w * 0.56 );
				} else {
					var flipY = Math.max( 0.25, Math.abs( Math.cos( p.flutterPhase ) ) );
					ctx.fillRect( -p.w * 0.5, -p.h * 0.5 * flipY, p.w, p.h * flipY );
				}
				ctx.restore();
			}

			if ( alive > 0 ) {
				$bar.data( 'wspConfettiRaf', window.requestAnimationFrame( frame ) );
			} else {
				stopBarCelebration( $bar, false );
			}
		};

		$bar.data( 'wspConfettiRaf', window.requestAnimationFrame( frame ) );
	}

	function maybeTriggerBarCelebration( $bar ) {
		if ( ! $bar || ! $bar.length || ! $bar.hasClass( 'is-unlocked' ) || $bar.is( '[hidden]' ) ) {
			return;
		}
		if ( $bar.data( 'wspCelebrated' ) ) {
			return;
		}
		if ( isBarInViewport( $bar[0] ) ) {
			celebrateShippingUnlock( $bar );
		}
	}

	function bindShippingCelebrationObserver( $bar ) {
		if ( ! $bar || ! $bar.length || $bar.data( 'wspCelebObsBound' ) ) {
			return;
		}
		$bar.data( 'wspCelebObsBound', true );

		if ( typeof IntersectionObserver !== 'undefined' ) {
			var io = new IntersectionObserver(
				function( entries ) {
					for ( var i = 0; i < entries.length; i++ ) {
						var entry = entries[ i ];
						if ( entry.isIntersecting && entry.intersectionRatio >= 0.25 ) {
							maybeTriggerBarCelebration( $bar );
						} else if ( ! entry.isIntersecting || entry.intersectionRatio === 0 ) {
							// Reset celebration flag whenever bar scrolls completely out of viewport
							// so returning to a 100% unlocked bar re-triggers confetti every scroll.
							if ( entry.boundingClientRect && ( entry.boundingClientRect.width > 0 || entry.boundingClientRect.height > 0 ) ) {
								stopBarCelebration( $bar, true );
							}
						}
					}
				},
				{ threshold: [ 0, 0.25, 0.55 ] }
			);
			io.observe( $bar[0] );
			$bar.data( 'wspCelebObserver', io );
		} else {
			$( window ).on( 'scroll.wspShipCeleb resize.wspShipCeleb', function() {
				if ( isBarInViewport( $bar[0] ) ) {
					if ( ! $bar.data( 'wspInView' ) ) {
						$bar.data( 'wspInView', true );
						maybeTriggerBarCelebration( $bar );
					}
				} else if ( $bar.data( 'wspInView' ) ) {
					$bar.data( 'wspInView', false );
					stopBarCelebration( $bar, true );
				}
			} );
		}

		// Trigger shortly after initial render if bar is already unlocked & inside viewport.
		window.setTimeout( function() {
			if ( isBarInViewport( $bar[0] ) ) {
				$bar.data( 'wspInView', true );
				maybeTriggerBarCelebration( $bar );
			}
		}, 180 );
	}

	function writeDomShippingState( state ) {
		if ( ! state || typeof state !== 'object' ) {
			return;
		}
		wspShippingState = state;
		var $stateEl = $( '.wsp-shipping-cart-state' );
		if ( $stateEl.length ) {
			$stateEl.attr( 'data-state', JSON.stringify( state ) );
		}
	}

	function extractShippingStateFromFragments( fragments ) {
		if ( ! fragments || typeof fragments !== 'object' ) {
			return null;
		}
		var rawHtml = fragments['div.wsp-shipping-cart-state'] || fragments['.wsp-shipping-cart-state'];
		if ( typeof rawHtml !== 'string' || ! rawHtml ) {
			return null;
		}
		try {
			var $parsed = $( '<div></div>' ).html( rawHtml ).find( '.wsp-shipping-cart-state' );
			if ( $parsed.length ) {
				var st = parseJsonAttr( $parsed, 'data-state' );
				if ( st && typeof st === 'object' ) {
					return st;
				}
			}
		} catch ( e ) {
			return null;
		}
		return null;
	}

	var wspShippingSyncTimer  = null;
	var wspShippingSyncTicket = 0;

	function refreshAllShippingBars( stateOverride ) {
		var state = ( stateOverride && typeof stateOverride === 'object' ) ? stateOverride : readDomShippingState();
		if ( stateOverride && typeof stateOverride === 'object' ) {
			writeDomShippingState( stateOverride );
		}
		$( '.wsp-shipping-bar' ).each( function() {
			updateSingleShippingBar( $( this ), state );
		} );
	}

	function fetchLiveShippingState( immediate, delayMs ) {
		if ( ! $( '.wsp-shipping-bar' ).length ) {
			return;
		}
		clearTimeout( wspShippingSyncTimer );
		var run = function() {
			var ticket = ++wspShippingSyncTicket;
			$.ajax( {
				url: resolveAjaxUrl(),
				type: 'POST',
				dataType: 'json',
				data: {
					action: 'wsp_get_shipping_state',
					lang: resolveLang()
				},
				success: function( res ) {
					if ( ticket !== wspShippingSyncTicket ) {
						return;
					}
					if ( res && res.success && res.data && res.data.shipping_state ) {
						refreshAllShippingBars( res.data.shipping_state );
					}
				}
			} );
		};
		if ( immediate ) {
			run();
		} else {
			wspShippingSyncTimer = setTimeout( run, typeof delayMs === 'number' ? delayMs : 120 );
		}
	}

	function checkMiniCartEmptyOrMismatch() {
		if ( ! $( '.wsp-shipping-bar' ).length ) {
			return;
		}
		var $emptyMsg = $( '.cart-widget-side .woocommerce-mini-cart__empty-message, .wd-side-cart .woocommerce-mini-cart__empty-message, .widget_shopping_cart .woocommerce-mini-cart__empty-message' );
		var $hdrCount = $( '.wd-header-cart .wd-cart-number' ).first();
		var hdrZero   = false;
		if ( $hdrCount.length ) {
			var hdrTxt = $hdrCount.clone().children().remove().end().text().trim();
			if ( '0' === hdrTxt ) {
				hdrZero = true;
			}
		}
		if ( ( $emptyMsg.length || hdrZero ) && wspShippingState && ! wspShippingState.is_empty ) {
			refreshAllShippingBars( {
				subtotal: 0,
				subtotal_incl: 0,
				subtotal_excl: 0,
				remaining: wspShippingState.threshold || 0,
				percent: 0,
				unlocked: false,
				coupon_free: false,
				is_empty: true,
				cart_count: 0,
				wc_threshold: wspShippingState.wc_threshold
			} );
		}
	}

	function getCookieValue( name ) {
		if ( typeof document === 'undefined' || ! document.cookie ) {
			return '';
		}
		var escaped = name.replace( /([.*+?^=!:${}()|[\]/\\])/g, '\\$1' );
		var match   = document.cookie.match( new RegExp( '(?:^|;\\s*)' + escaped + '=([^;]*)' ) );
		return match ? decodeURIComponent( match[1] ) : '';
	}

	$( document.body ).on(
		'wc_fragments_refreshed.wspShipping wc_fragments_loaded.wspShipping added_to_cart.wspShipping removed_from_cart.wspShipping updated_wc_div.wspShipping updated_cart_totals.wspShipping cart_totals_refreshed.wspShipping wc_cart_emptied.wspShipping woodmart_cart_updated.wspShipping wd_cart_updated.wspShipping',
		function( evt, fragments ) {
			if ( evt && 'wc_cart_emptied' === evt.type ) {
				refreshAllShippingBars( {
					subtotal: 0,
					subtotal_incl: 0,
					subtotal_excl: 0,
					remaining: ( wspShippingState && wspShippingState.threshold ) ? wspShippingState.threshold : 0,
					percent: 0,
					unlocked: false,
					coupon_free: false,
					is_empty: true,
					cart_count: 0,
					wc_threshold: wspShippingState ? wspShippingState.wc_threshold : null
				} );
				return;
			}
			var fragState = extractShippingStateFromFragments( fragments );
			if ( fragState ) {
				refreshAllShippingBars( fragState );
				return;
			}
			checkMiniCartEmptyOrMismatch();
			fetchLiveShippingState( false, 100 );
		}
	);

	// Intercept WoodMart side-cart, WooCommerce mini-cart remove/qty/coupon jQuery AJAX calls automatically.
	$( document ).ajaxSuccess( function( event, xhr, settings ) {
		if ( ! $( '.wsp-shipping-bar' ).length || ! settings ) {
			return;
		}
		var url      = String( settings.url || '' );
		var postData = '';
		if ( typeof settings.data === 'string' ) {
			postData = settings.data;
		} else if ( window.FormData && settings.data instanceof window.FormData && typeof settings.data.forEach === 'function' ) {
			var fdPairs = [];
			settings.data.forEach( function( val, key ) {
				if ( typeof val === 'string' ) {
					fdPairs.push( String( key ) + '=' + val );
				}
			} );
			postData = fdPairs.join( '&' );
		} else if ( settings.data && typeof settings.data === 'object' ) {
			try {
				postData = $.param( settings.data );
			} catch ( e ) {
				postData = '';
			}
		}
		var combined = url + '&' + postData;

		if ( -1 !== combined.indexOf( 'wsp_get_shipping_state' ) || -1 !== combined.indexOf( 'wsp_add_to_cart' ) ) {
			return;
		}

		var isCartAjax = /remove_from_cart|remove_item|get_refreshed_fragments|add_to_cart|woodmart_.*cart|woodmart_get_fragments|wd_.*cart|update_cart|apply_coupon|remove_coupon|wc\/store/i.test( combined );
		if ( ! isCartAjax ) {
			return;
		}

		var json = xhr && xhr.responseJSON ? xhr.responseJSON : null;
		if ( ! json && xhr && typeof xhr.responseText === 'string' && '{' === $.trim( xhr.responseText ).charAt( 0 ) ) {
			try {
				json = JSON.parse( xhr.responseText );
			} catch ( err ) {
				json = null;
			}
		}

		if ( json ) {
			if ( json.shipping_state && typeof json.shipping_state === 'object' ) {
				refreshAllShippingBars( json.shipping_state );
				return;
			}
			var fragState = extractShippingStateFromFragments( json.fragments );
			if ( fragState ) {
				refreshAllShippingBars( fragState );
				return;
			}
		}

		checkMiniCartEmptyOrMismatch();
		fetchLiveShippingState( false, 110 );
	} );

	// Also intercept native window.fetch() requests (used by WC Store API & newer theme mini-cart updates).
	if ( typeof window.fetch === 'function' && ! window.fetch.__wspWrapped ) {
		var origFetch = window.fetch;
		var wrappedFetch = function( input, init ) {
			var reqUrl  = ( typeof input === 'string' ) ? input : ( ( input && input.url ) ? String( input.url ) : '' );
			var reqBody = ( init && typeof init.body === 'string' ) ? init.body : '';
			var probe   = reqUrl + '&' + reqBody;
			var isCartFetch = ( -1 === probe.indexOf( 'wsp_get_shipping_state' ) && -1 === probe.indexOf( 'wsp_add_to_cart' ) )
				&& /wc-ajax|remove_from_cart|remove_item|woodmart_.*cart|wd_.*cart|wc\/store\/.*cart|update_cart|apply_coupon|remove_coupon/i.test( probe );

			var p = origFetch.apply( this, arguments );
			if ( isCartFetch && p && typeof p.then === 'function' ) {
				p.then( function( response ) {
					if ( $( '.wsp-shipping-bar' ).length ) {
						fetchLiveShippingState( false, 120 );
					}
					return response;
				}, function() {} );
			}
			return p;
		};
		wrappedFetch.__wspWrapped = true;
		window.fetch = wrappedFetch;
	}

	// Direct click safety net on WoodMart side-cart & WooCommerce mini-cart remove / qty buttons.
	$( document ).on(
		'click.wspMiniCartSync',
		'.cart-widget-side .remove, .wd-side-cart .remove, .widget_shopping_cart .remove, .remove_from_cart_button, .wd-remove-from-cart, .cart-widget-side .plus, .cart-widget-side .minus, .wd-side-cart .plus, .wd-side-cart .minus, .widget_shopping_cart .plus, .widget_shopping_cart .minus',
		function() {
			if ( ! $( '.wsp-shipping-bar' ).length ) {
				return;
			}
			window.setTimeout( function() {
				checkMiniCartEmptyOrMismatch();
				fetchLiveShippingState( false, 90 );
			}, 420 );
			window.setTimeout( function() {
				checkMiniCartEmptyOrMismatch();
				fetchLiveShippingState( false, 90 );
			}, 1150 );
		}
	);

	$( document ).on( 'visibilitychange.wspShipping', function() {
		if ( ! document.hidden && $( '.wsp-shipping-bar' ).length ) {
			fetchLiveShippingState( false, 80 );
		}
	} );

	$( window ).on( 'pageshow.wspShipping', function( evt ) {
		if ( evt && evt.originalEvent && evt.originalEvent.persisted && $( '.wsp-shipping-bar' ).length ) {
			fetchLiveShippingState( true );
		}
	} );

	function bindWoodmartMiniCartObserver() {
		if ( typeof MutationObserver === 'undefined' || ! $( '.wsp-shipping-bar' ).length ) {
			return;
		}
		var seen = [];
		var attach = function() {
			$( '.cart-widget-side, .wd-side-cart, .wd-header-cart, .widget_shopping_cart, .wd-dropdown-cart, .elementor-menu-cart__wrapper' ).each( function() {
				if ( seen.indexOf( this ) >= 0 ) {
					return;
				}
				seen.push( this );
				var obs = new MutationObserver( function( mutations ) {
					var relevant = false;
					for ( var i = 0; i < mutations.length; i++ ) {
						var tgt = mutations[ i ].target;
						if ( tgt && $( tgt ).closest( '.wsp-shipping-bar, .wsp-shipping-cart-state' ).length ) {
							continue;
						}
						relevant = true;
						break;
					}
					if ( ! relevant ) {
						return;
					}
					checkMiniCartEmptyOrMismatch();
					fetchLiveShippingState( false, 240 );
				} );
				obs.observe( this, { childList: true, subtree: true, characterData: true } );
			} );
		};
		attach();
		$( document.body ).on( 'wc_fragments_refreshed.wspObs wc_fragments_loaded.wspObs woodmart_cart_updated.wspObs wd_cart_updated.wspObs', attach );
	}

	function applyCartFragments( fragments, cartCount, shippingState ) {
		if ( fragments && typeof fragments === 'object' ) {
			$.each( fragments, function( selector, html ) {
				if ( ! selector || typeof html !== 'string' ) {
					return;
				}
				var targetSel = /_wd$/.test( selector ) ? selector.replace( /_wd$/, '' ) : selector;
				var $targets  = $( targetSel );
				if ( $targets.length ) {
					$targets.replaceWith( html );
				}
			} );
			$( document.body ).trigger( 'wc_fragments_refreshed' );
		}
		if ( shippingState && typeof shippingState === 'object' ) {
			refreshAllShippingBars( shippingState );
		} else {
			refreshAllShippingBars();
		}
		if ( typeof cartCount !== 'undefined' && cartCount !== null ) {
			var $wdNums = $( '.wd-header-cart .wd-cart-number' );
			if ( $wdNums.length ) {
				$wdNums.each( function() {
					var $el = $( this );
					var txt = $el.clone().children().remove().end().text().trim();
					if ( /^\d+$/.test( txt ) ) {
						$el.contents().filter( function() { return this.nodeType === 3; } ).first().replaceWith( String( cartCount ) + ' ' );
					}
				} );
			}
		}
	}

	var fallbackCloseBound = false;
	function bindFallbackSideCartClose() {
		if ( fallbackCloseBound ) {
			return;
		}
		fallbackCloseBound = true;
		$( document ).on( 'click.wspSideCartClose', '.wd-close-side, .woodmart-close-side, .close-side-widget', function() {
			$( '.cart-widget-side' ).removeClass( 'wd-opened woodmart-cart-opened' );
			$( '.wd-close-side, .woodmart-close-side' ).removeClass( 'wd-close-side-opened woodmart-close-side-opened' );
		} );
	}

	function openSideCartIfAllowed( $root ) {
		if ( ! $root || ! $root.hasClass( 'wsp-open-side-cart' ) ) {
			return false;
		}
		if ( $( document.body ).hasClass( 'woocommerce-cart' ) || $( document.body ).hasClass( 'woocommerce-checkout' ) ) {
			return false;
		}

		var $sideCart = $( '.cart-widget-side' ).first();
		var $dropdown = $( '.whb-sticked .wd-header-cart .wd-dropdown-cart, .whb-header .wd-header-cart .wd-dropdown-cart' ).first();
		var $elCart   = $( '.elementor-menu-cart__container' ).first();

		if ( ! $sideCart.length && ! $dropdown.length && ! $elCart.length ) {
			return false;
		}

		window.setTimeout( function() {
			if ( $sideCart.length ) {
				if ( $sideCart.hasClass( 'wd-opened' ) || $sideCart.hasClass( 'woodmart-cart-opened' ) ) {
					return;
				}
				var $opener = $( '.cart-widget-opener' ).first();
				if ( $opener.length ) {
					$opener.trigger( 'wdOpenWidgetCart' );
				}
				window.setTimeout( function() {
					if ( ! $sideCart.hasClass( 'wd-opened' ) && ! $sideCart.hasClass( 'woodmart-cart-opened' ) ) {
						bindFallbackSideCartClose();
						$sideCart.trigger( 'wdOpenSide' ).addClass( 'wd-opened woodmart-cart-opened' );
						$( '.wd-close-side, .woodmart-close-side' ).addClass( 'wd-close-side-opened woodmart-close-side-opened' );
					}
				}, 45 );
			} else if ( $dropdown.length ) {
				$dropdown.addClass( 'wd-opened' );
				window.setTimeout( function() {
					$dropdown.removeClass( 'wd-opened' );
				}, 3500 );
			} else if ( $elCart.length && ! $elCart.hasClass( 'elementor-menu-cart--shown' ) ) {
				$( '.elementor-menu-cart__toggle_button' ).first().trigger( 'click' );
			}
		}, 50 );

		return $sideCart.length > 0;
	}

	function WspProductInstance( $root ) {
		this.$root        = $root;
		this.data         = collectScopeGalleryData( $root );
		this.i18n         = ( window.wspFrontendData && window.wspFrontendData.i18n ) ? window.wspFrontendData.i18n : {};
		this.isRtl        = $root.hasClass( 'wsp-is-rtl' ) || $root.hasClass( 'wsp-dir-rtl' ) || 'rtl' === document.documentElement.dir;
		this.activeImgs   = Array.isArray( this.data.defaultGallery ) ? this.data.defaultGallery.slice() : [];
		this.activeIndex  = 0;
		this.isVarGal     = false;
		this.matchedVarId = 0;

		if ( $root.hasClass( 'wsp-hide-geo-notices' ) ) {
			document.body.classList.add( 'wsp-hide-geo-notices' );
			$( '.woocommerce-notices-wrapper, .woocommerce-store-notice, p.demo_store, .wd-estimate-delivery, .wd-free-progress-bar, .wd-shipping-progress-bar, .dokan-geolocation-location-filters, .dokan-geolocation-map-wrapper, .wcpbc-widget-country-selector-notice, .wc-geolocation-notice, .woo-geolocation-popup, .woo-geolocation-notice, .mulopimfwc-location-notice' ).not( $root.find( '*' ) ).attr( 'hidden', 'hidden' ).hide();
		}

		var modules = [
			'initNavPopovers',
			'initGallery',
			'initShippingBar',
			'initVariationForm',
			'initQuantityStepper',
			'initTabs',
			'initDescriptionFold',
			'initReviewDrawer',
			'initCustomerMediaGallery',
			'initModals',
			'initAjaxCart',
			'initStickyBar',
			'initShare',
			'initWishlist',
			'initReviewForm',
			'initCarousels',
			'initQuickCards'
		];
		for ( var m = 0; m < modules.length; m++ ) {
			try {
				if ( typeof this[ modules[ m ] ] === 'function' ) {
					this[ modules[ m ] ]();
				}
			} catch ( err ) {
				if ( window.console && window.console.warn ) {
					window.console.warn( 'WSP module init warning (' + modules[ m ] + '):', err );
				}
			}
		}
	}

	/* ======================================================================
	   Prev / Next Hover Popover Persistence Controller
	   ====================================================================== */
	WspProductInstance.prototype.initNavPopovers = function() {
		var self = this;
		var $slots = self.$root.find( '.wsp-nav-slot' );
		if ( ! $slots.length ) {
			return;
		}

		$slots.each( function() {
			var $slot = $( this );
			if ( ! $slot.find( '.wsp-nav-popover' ).length ) {
				return;
			}
			var closeTimer = null;

			function cancelClose() {
				if ( closeTimer ) {
					window.clearTimeout( closeTimer );
					closeTimer = null;
				}
			}

			function scheduleClose() {
				cancelClose();
				closeTimer = window.setTimeout( function() {
					$slot.removeClass( 'is-popover-open' );
				}, 220 );
			}

			$slot.on( 'mouseenter focusin', function() {
				cancelClose();
				$slots.not( $slot ).removeClass( 'is-popover-open' );
				$slot.addClass( 'is-popover-open' );
			} );

			$slot.on( 'mouseleave', function() {
				scheduleClose();
			} );

			$slot.on( 'focusout', function() {
				window.setTimeout( function() {
					if ( ! $slot[0].contains( document.activeElement ) ) {
						$slot.removeClass( 'is-popover-open' );
					}
				}, 25 );
			} );
		} );

		$( document ).on( 'keydown.wspNavPop', function( e ) {
			if ( 'Escape' === e.key ) {
				$slots.removeClass( 'is-popover-open' );
			}
		} );

		$( document ).on( 'pointerdown.wspNavPop', function( e ) {
			if ( ! $( e.target ).closest( self.$root.find( '.wsp-prev-next' ) ).length ) {
				$slots.removeClass( 'is-popover-open' );
			}
		} );
	};

	/* ======================================================================
	   Gallery, Zoom & Dynamic Variation Image Swapping
	   ====================================================================== */
	WspProductInstance.prototype.initGallery = function() {
		var self = this;
		var $stage = self.$root.find( '.wsp-gallery-stage' );

		self.$root.on( 'click', '.wsp-thumb-item', function() {
			var idx = parseInt( $( this ).attr( 'data-index' ), 10 ) || 0;
			self.goToSlide( idx );
		} );

		self.$root.on( 'click', '.wsp-gal-prev', function() {
			self.stepSlide( -1 );
		} );

		self.$root.on( 'click', '.wsp-gal-next', function() {
			self.stepSlide( 1 );
		} );

		self.$root.on( 'click', '.wsp-gal-reset-btn', function() {
			self.restoreDefaultGallery();
		} );

		// Hover Zoom (desktop / pointer devices only)
		var canHover = ! window.matchMedia || window.matchMedia( '(hover: hover)' ).matches;
		if ( canHover && self.$root.hasClass( 'wsp-zoom-enabled' ) ) {
			$stage.on( 'mousemove', '.wsp-gallery-slide.is-active', function( e ) {
				var rect = this.getBoundingClientRect();
				if ( ! rect.width || ! rect.height ) {
					return;
				}
				var x = ( ( e.clientX - rect.left ) / rect.width ) * 100;
				var y = ( ( e.clientY - rect.top ) / rect.height ) * 100;
				var $slide = $( this );
				$slide.addClass( 'is-zooming' );
				$slide.find( 'img' ).css( 'transform-origin', x.toFixed( 2 ) + '% ' + y.toFixed( 2 ) + '%' );
			} );

			$stage.on( 'mouseleave', '.wsp-gallery-slide', function() {
				$( this ).removeClass( 'is-zooming' ).find( 'img' ).css( 'transform-origin', 'center center' );
			} );
		}

		// Touch Swipe on Gallery Stage
		var touchStartX = 0;
		$stage.on( 'touchstart', function( e ) {
			if ( e.originalEvent && e.originalEvent.touches && e.originalEvent.touches.length === 1 ) {
				touchStartX = e.originalEvent.touches[0].clientX;
			}
		} );

		$stage.on( 'touchend', function( e ) {
			if ( ! touchStartX || ! e.originalEvent || ! e.originalEvent.changedTouches ) {
				return;
			}
			var diff = e.originalEvent.changedTouches[0].clientX - touchStartX;
			touchStartX = 0;
			if ( Math.abs( diff ) > 42 ) {
				if ( self.isRtl ) {
					self.stepSlide( diff > 0 ? 1 : -1 );
				} else {
					self.stepSlide( diff < 0 ? 1 : -1 );
				}
			}
		} );
	};

	WspProductInstance.prototype.stepSlide = function( delta ) {
		if ( ! this.activeImgs.length ) {
			return;
		}
		var next = ( this.activeIndex + delta + this.activeImgs.length ) % this.activeImgs.length;
		this.goToSlide( next );
	};

	WspProductInstance.prototype.goToSlide = function( index ) {
		if ( ! this.activeImgs.length ) {
			return;
		}
		if ( index < 0 || index >= this.activeImgs.length ) {
			index = 0;
		}
		this.activeIndex = index;

		var $slides = this.$root.find( '.wsp-gallery-slide' );
		var $thumbs = this.$root.find( '.wsp-thumb-item' );

		$slides.removeClass( 'is-active is-zooming' ).eq( index ).addClass( 'is-active' );
		$thumbs.removeClass( 'is-active' ).eq( index ).addClass( 'is-active' );

		var $activeThumb = $thumbs.eq( index );
		if ( $activeThumb.length && $activeThumb[0].scrollIntoView ) {
			var thumbsContainer = this.$root.find( '.wsp-gallery-thumbs' )[0];
			if ( thumbsContainer ) {
				var thumbRect = $activeThumb[0].getBoundingClientRect();
				var contRect  = thumbsContainer.getBoundingClientRect();
				if ( thumbRect.left < contRect.left || thumbRect.right > contRect.right ) {
					$activeThumb[0].scrollIntoView( { behavior: 'smooth', block: 'nearest', inline: 'nearest' } );
				}
			}
		}

		this.$root.find( '.wsp-gal-counter' ).text( ( index + 1 ) + ' / ' + this.activeImgs.length );
	};

	WspProductInstance.prototype.renderGalleryList = function( images, isVariationGal ) {
		if ( ! Array.isArray( images ) || ! images.length ) {
			return;
		}
		this.activeImgs  = images.slice();
		this.activeIndex = 0;
		this.isVarGal    = !! isVariationGal;

		var $track   = this.$root.find( '.wsp-gallery-track' );
		var $thumbs  = this.$root.find( '.wsp-gallery-thumbs' );
		var $prevBtn = this.$root.find( '.wsp-gal-prev' );
		var $nextBtn = this.$root.find( '.wsp-gal-next' );
		var $counter = this.$root.find( '.wsp-gal-counter' );
		var $reset   = this.$root.find( '.wsp-gal-reset-btn' );

		var slidesHtml = '';
		var thumbsHtml = '';

		var blendStyle = this.$root.hasClass( 'wsp-blend-studio' ) ? ' style="mix-blend-mode:multiply;background:transparent;"' : '';

		for ( var i = 0; i < images.length; i++ ) {
			var img = images[ i ];
			var activeCls = i === 0 ? ' is-active' : '';
			var srcsetAttr = img.srcset ? ' srcset="' + escapeHtml( img.srcset ) + '" sizes="' + escapeHtml( img.sizes || '' ) + '"' : '';

			slidesHtml += '<div class="wsp-gallery-slide' + activeCls + '" data-index="' + i + '" data-img-id="' + escapeHtml( img.id || 0 ) + '">' +
				'<img class="skip-lazy no-lazyload" src="' + escapeHtml( img.large || img.full ) + '" data-full="' + escapeHtml( img.full || img.large ) + '"' + srcsetAttr + ' alt="' + escapeHtml( img.alt || '' ) + '" decoding="sync"' + blendStyle + '>' +
				'</div>';

			thumbsHtml += '<button type="button" class="wsp-thumb-item' + activeCls + '" data-index="' + i + '">' +
				'<img class="skip-lazy no-lazyload" src="' + escapeHtml( img.thumb || img.large ) + '" alt="' + escapeHtml( img.alt || '' ) + '"' + blendStyle + '>' +
				'</button>';
		}

		$track.html( slidesHtml );
		if ( $thumbs.length ) {
			$thumbs.html( thumbsHtml );
		}

		if ( images.length > 1 ) {
			$prevBtn.removeAttr( 'hidden' );
			$nextBtn.removeAttr( 'hidden' );
			$counter.removeAttr( 'hidden' ).text( '1 / ' + images.length );
			if ( $thumbs.length ) {
				$thumbs.removeAttr( 'hidden' );
			}
		} else {
			$prevBtn.attr( 'hidden', 'hidden' );
			$nextBtn.attr( 'hidden', 'hidden' );
			$counter.attr( 'hidden', 'hidden' );
			if ( $thumbs.length ) {
				$thumbs.attr( 'hidden', 'hidden' );
			}
		}

		if ( this.isVarGal ) {
			$reset.removeAttr( 'hidden' );
		} else {
			$reset.attr( 'hidden', 'hidden' );
		}
	};

	WspProductInstance.prototype.restoreDefaultGallery = function() {
		if ( Array.isArray( this.data.defaultGallery ) && this.data.defaultGallery.length ) {
			this.renderGalleryList( this.data.defaultGallery, false );
		}
	};

	WspProductInstance.prototype.applyVariationGallery = function( variationId, fallbackImage ) {
		if ( ! this.$root.hasClass( 'wsp-variation-swap' ) ) {
			return;
		}
		var varGalleries = this.data.variationGalleries || {};
		var defaultGal   = this.data.defaultGallery || [];
		var vKey         = String( variationId || '' );

		if ( vKey && Array.isArray( varGalleries[ vKey ] ) && varGalleries[ vKey ].length ) {
			var varImgs = varGalleries[ vKey ];
			// If variation only has 1 image and that exact ID is already in defaultGallery, jump straight to it!
			if ( varImgs.length === 1 && varImgs[0].id ) {
				for ( var d = 0; d < defaultGal.length; d++ ) {
					if ( Number( defaultGal[ d ].id ) === Number( varImgs[0].id ) ) {
						if ( this.isVarGal ) {
							this.restoreDefaultGallery();
						}
						this.goToSlide( d );
						return;
					}
				}
			}
			this.renderGalleryList( varImgs, true );
			return;
		}

		// Fallback to WooCommerce variation.image payload
		if ( fallbackImage && ( fallbackImage.full_src || fallbackImage.src ) ) {
			var imgObj = {
				id: fallbackImage.attachment_id || 0,
				full: fallbackImage.full_src || fallbackImage.src,
				large: fallbackImage.src || fallbackImage.full_src,
				thumb: fallbackImage.gallery_thumbnail_src || fallbackImage.thumb_src || fallbackImage.src,
				srcset: fallbackImage.srcset || '',
				sizes: fallbackImage.sizes || '',
				alt: fallbackImage.alt || ''
			};
			for ( var i = 0; i < defaultGal.length; i++ ) {
				if ( imgObj.id && Number( defaultGal[ i ].id ) === Number( imgObj.id ) ) {
					if ( this.isVarGal ) {
						this.restoreDefaultGallery();
					}
					this.goToSlide( i );
					return;
				}
			}
			this.renderGalleryList( [ imgObj ], true );
		}
	};

	/* ======================================================================
	   Advanced Dynamic Free Shipping Progress Bar
	   ====================================================================== */
	WspProductInstance.prototype.initShippingBar = function() {
		var self = this;
		var $bar = self.$root.find( '.wsp-shipping-bar' );
		if ( $bar.length ) {
			updateSingleShippingBar( $bar, readDomShippingState() );
			bindShippingCelebrationObserver( $bar );
		}

		self.$root.on( 'change.wspShip input.wspShip', 'form.cart input.qty', function() {
			var $bars = self.$root.find( '.wsp-shipping-bar' );
			if ( $bars.length ) {
				updateSingleShippingBar( $bars, readDomShippingState() );
			}
		} );

		self.$root.on( 'click.wspShip', '.wsp-qty-btn', function() {
			setTimeout( function() {
				var $bars = self.$root.find( '.wsp-shipping-bar' );
				if ( $bars.length ) {
					updateSingleShippingBar( $bars, readDomShippingState() );
				}
			}, 15 );
		} );

		if ( ! $bar.length ) {
			return;
		}

		bindWoodmartMiniCartObserver();

		// Reconcile cached HTML shipping bar against WooCommerce session cart cookie on load.
		var itemsCookie = getCookieValue( 'woocommerce_items_in_cart' );
		var hasItemsCk  = ( '' !== itemsCookie && '0' !== itemsCookie );
		var domState    = readDomShippingState();
		if ( domState && ( ( hasItemsCk && domState.is_empty ) || ( ! hasItemsCk && ! domState.is_empty ) ) ) {
			fetchLiveShippingState( true );
		}
	};

	WspProductInstance.prototype.updateShippingPreviewPrice = function( newUnitPrice ) {
		var $bar = this.$root.find( '.wsp-shipping-bar' );
		if ( ! $bar.length ) {
			return;
		}
		var price = ( typeof newUnitPrice === 'number' && ! isNaN( newUnitPrice ) && newUnitPrice >= 0 )
			? newUnitPrice
			: ( parseFloat( $bar.attr( 'data-default-price' ) ) || 0 );
		$bar.attr( 'data-product-price', String( price ) );
		updateSingleShippingBar( $bar, readDomShippingState() );
	};

	/* ======================================================================
	   WCBoost Variation Swatches + WooCommerce Variations Integration
	   ====================================================================== */
	WspProductInstance.prototype.initVariationForm = function() {
		var self = this;
		var $form = self.$root.find( '.variations_form' );
		if ( ! $form.length ) {
			return;
		}

		// Strip any theme-injected duplicate swatches so only WCBoost / WSP swatches display.
		$form.find( '.wd-swatches-product, .wd-swatch' ).remove();

		var $mainPrice = self.$root.find( '.wsp-price-wrap .price' );
		if ( $mainPrice.length && ! $mainPrice.attr( 'data-default-price' ) ) {
			$mainPrice.attr( 'data-default-price', $mainPrice.html() );
		}

		var initialPreselectedVarId = parseInt( $form.find( 'input.variation_id' ).val(), 10 ) || 0;
		if ( initialPreselectedVarId > 0 ) {
			self.matchedVarId = initialPreselectedVarId;
		}

		// Bind variation listeners BEFORE triggering wc_variation_form() so initial found_variation is never missed.
		$form.on( 'found_variation.wsp', function( event, variation ) {
			self.matchedVarId = variation && variation.variation_id ? Number( variation.variation_id ) : 0;

			if ( variation && variation.variation_id ) {
				self.applyVariationGallery( variation.variation_id, variation.image );
			}

			// Update inline SKU, Meta SKU, Top Price, Stock Pill & Shipping Preview
			if ( variation ) {
				var $skuVal = self.$root.find( '.wsp-sku-val, .wsp-meta-sku' );
				if ( $skuVal.length ) {
					$skuVal.each( function() {
						$( this ).text( variation.sku ? variation.sku : ( $( this ).attr( 'data-default-sku' ) || '' ) );
					} );
				}

				if ( $mainPrice.length && variation.price_html ) {
					$mainPrice.html( variation.price_html );
				}

				var $priceWrap = self.$root.find( '.wsp-price-wrap' );
				var $savePill  = $priceWrap.find( '.wsp-save-pill' );
				var regPrice   = parseFloat( variation.display_regular_price ) || 0;
				var curPrice   = parseFloat( variation.display_price ) || 0;
				if ( regPrice > curPrice && curPrice > 0 ) {
					var saveAmt = regPrice - curPrice;
					var savePct = Math.round( ( saveAmt / regPrice ) * 100 );
					var saveTpl = self.i18n.youSaveTpl || 'You save %s';
					var saveTxt = ( savePct > 0 ? '-' + savePct + '% · ' : '' ) + saveTpl.replace( '%s', formatWcPrice( saveAmt ) );
					if ( ! $savePill.length && $priceWrap.length ) {
						$savePill = $( '<span class="wsp-save-pill"></span>' ).appendTo( $priceWrap );
					}
					$savePill.text( saveTxt ).show();
				} else if ( $savePill.length ) {
					$savePill.hide();
				}

				var $stockPill = self.$root.find( '.wsp-stock-pill' );
				if ( $stockPill.length ) {
					$stockPill.removeClass( 'is-in is-low is-out' );
					if ( variation.is_in_stock ) {
						var isLow = variation.max_qty && Number( variation.max_qty ) > 0 && Number( variation.max_qty ) <= 5;
						$stockPill.addClass( isLow ? 'is-low' : 'is-in' );
						var availTxt = variation.availability_html ? $( '<div />' ).html( variation.availability_html ).text().trim() : '';
						if ( ! availTxt ) {
							availTxt = $stockPill.attr( 'data-default-text' ) || self.i18n.inStock || 'In stock';
						}
						$stockPill.find( '.wsp-stock-text' ).text( availTxt );
					} else {
						$stockPill.addClass( 'is-out' );
						$stockPill.find( '.wsp-stock-text' ).text( self.i18n.outOfStock || 'Out of stock' );
					}
				}

				if ( typeof variation.display_price !== 'undefined' ) {
					self.updateShippingPreviewPrice( Number( variation.display_price ) );
					updateLoyaltyEarnBadge( self.$root, Number( variation.display_price ) );
				}

				// Update Sticky Bar & Enforce Variation Stock Quantity Limits Immediately
				self.updateStickyVariation( $form, variation );
				var varMin = ( variation.min_qty && Number( variation.min_qty ) > 0 ) ? Number( variation.min_qty ) : 1;
				var varMax = ( variation.max_qty !== '' && typeof variation.max_qty !== 'undefined' && Number( variation.max_qty ) > 0 )
					? Number( variation.max_qty )
					: ( ! variation.is_in_stock ? 0 : null );
				self.applyQtyBounds( $form, varMin, varMax, true );
				// Re-verify right after WooCommerce's own found_variation handlers settle.
				setTimeout( function() {
					if ( self.matchedVarId === Number( variation.variation_id || 0 ) ) {
						self.applyQtyBounds( $form, varMin, varMax, true );
					}
				}, 20 );
			}

			self.syncSwatchVisuals( $form );
		} );

		// Variation cleared / reset
		$form.on( 'reset_data.wsp', function() {
			self.matchedVarId = 0;
			self.restoreDefaultGallery();

			self.$root.find( '.wsp-sku-val, .wsp-meta-sku' ).each( function() {
				var def = $( this ).attr( 'data-default-sku' );
				if ( def ) {
					$( this ).text( def );
				}
			} );

			if ( $mainPrice.length && $mainPrice.attr( 'data-default-price' ) ) {
				$mainPrice.html( $mainPrice.attr( 'data-default-price' ) );
			}
			self.$root.find( '.wsp-price-wrap .wsp-save-pill' ).hide();

			var $stockPill = self.$root.find( '.wsp-stock-pill' );
			if ( $stockPill.length ) {
				var defCls = $stockPill.attr( 'data-default-class' ) || 'is-in';
				var defTxt = $stockPill.attr( 'data-default-text' ) || '';
				$stockPill.removeClass( 'is-in is-low is-out' ).addClass( defCls );
				if ( defTxt ) {
					$stockPill.find( '.wsp-stock-text' ).text( defTxt );
				}
			}

			var poolMax = self.computeMatchingPoolMaxQty( $form );
			if ( null === poolMax ) {
				var attrDefMax = parseInt( $form.find( 'input.qty' ).first().attr( 'data-default-max' ), 10 );
				poolMax = ( ! isNaN( attrDefMax ) && attrDefMax > 0 ) ? attrDefMax : null;
			}
			self.applyQtyBounds( $form, 1, poolMax, true );

			self.updateShippingPreviewPrice( null );
			self.updateStickyVariation( $form, null );
			setTimeout( function() {
				self.syncSwatchVisuals( $form );
				var latestPoolMax = self.computeMatchingPoolMaxQty( $form );
				if ( self.matchedVarId <= 0 ) {
					self.applyQtyBounds( $form, 1, latestPoolMax, true );
				}
				self.syncQtyLimits();
			}, 30 );
		} );

		// Ensure WC variation form initialized (vital in Elementor live preview).
		if ( $.fn.wc_variation_form && ! $form.data( 'wc_variation_form' ) ) {
			$form.wc_variation_form();
		}

		// Re-trigger WCBoost initialization for dynamic DOM (Elementor preview).
		$( document.body ).trigger( 'init_variation_swatches' );

		// Build fallback pills ONLY for selects not wrapped by WCBoost or WSP native swatches.
		if ( self.$root.hasClass( 'wsp-fallback-swatches' ) ) {
			self.buildFallbackPills( $form );
		}

		// Ensure native server-rendered swatches (or cases where WCBoost JS loaded late) always respond to click/keyboard.
		$form.on( 'click.wspNativeSwatch', '.wsp-native-swatches .wcboost-variation-swatches__item', function( e ) {
			e.preventDefault();
			var $item = $( this );
			if ( $item.hasClass( 'disabled' ) || $item.hasClass( 'wsp-swatch-oos' ) ) {
				return;
			}
			var $wrap   = $item.closest( '.wsp-native-swatches' );
			var $select = $wrap.find( 'select' );
			var val     = String( $item.attr( 'data-value' ) || '' );
			var nextVal = $item.hasClass( 'selected' ) ? '' : val;

			$wrap.find( '.wcboost-variation-swatches__item' ).removeClass( 'selected' ).attr( 'aria-pressed', 'false' );
			if ( nextVal ) {
				$item.addClass( 'selected' ).attr( 'aria-pressed', 'true' );
			}
			$select.trigger( 'focusin' ).val( nextVal ).trigger( 'change' );
		} );

		$form.on( 'keydown.wspNativeSwatch', '.wsp-native-swatches .wcboost-variation-swatches__item', function( e ) {
			if ( e.key === 'Enter' || e.key === ' ' ) {
				e.preventDefault();
				$( this ).trigger( 'click.wspNativeSwatch' );
			}
		} );

		// Sync visual state initially and trigger check_variations if PHP pre-selected a complete variation.
		setTimeout( function() {
			$form.find( '.wd-swatches-product, .wd-swatch' ).remove();
			$( document.body ).trigger( 'init_variation_swatches' );
			var allChosen = true;
			$form.find( '.variations select' ).each( function() {
				if ( ! $( this ).val() ) {
					allChosen = false;
				}
			} );
			if ( allChosen ) {
				$form.trigger( 'check_variations' );
			}
			self.syncSwatchVisuals( $form );
		}, 80 );

		// Instant Image Preview on ANY attribute change (even before Size is chosen!)
		$form.on( 'change.wsp', '.variations select', function() {
			setTimeout( function() {
				self.syncSwatchVisuals( $form );

				var curVarId = parseInt( $form.find( 'input.variation_id' ).val(), 10 ) || 0;
				if ( curVarId <= 0 ) {
					self.matchedVarId = 0;
					var $stockPill = self.$root.find( '.wsp-stock-pill' );
					if ( $stockPill.length ) {
						var defCls = $stockPill.attr( 'data-default-class' ) || 'is-in';
						var defTxt = $stockPill.attr( 'data-default-text' ) || '';
						$stockPill.removeClass( 'is-in is-low is-out' ).addClass( defCls );
						if ( defTxt ) {
							$stockPill.find( '.wsp-stock-text' ).text( defTxt );
						}
					}
					if ( self.$root.hasClass( 'wsp-instant-preview' ) ) {
						self.previewPartialAttributeImage( $form );
					}
					var partialMax = self.computeMatchingPoolMaxQty( $form );
					self.applyQtyBounds( $form, 1, partialMax, true );
				}
			}, 25 );
		} );

		$form.on( 'woocommerce_update_variation_values.wsp', function() {
			setTimeout( function() {
				self.syncSwatchVisuals( $form );
			}, 30 );
		} );
	};

	WspProductInstance.prototype.previewPartialAttributeImage = function( $form ) {
		var chosen = this.getChosenAttributes( $form );
		var chosenKeys = Object.keys( chosen ).filter( function( k ) { return chosen[ k ] !== ''; } );

		if ( ! chosenKeys.length ) {
			this.restoreDefaultGallery();
			return;
		}

		var map = this.data.variationsMap || [];
		for ( var i = 0; i < map.length; i++ ) {
			var v = map[ i ];
			if ( ! v.has_gallery ) {
				continue;
			}
			var matches = true;
			for ( var k = 0; k < chosenKeys.length; k++ ) {
				var attrName = chosenKeys[ k ];
				var vVal     = v.attributes && v.attributes[ attrName ] ? v.attributes[ attrName ] : '';
				if ( vVal !== '' && vVal !== chosen[ attrName ] ) {
					matches = false;
					break;
				}
			}
			if ( matches ) {
				this.applyVariationGallery( v.variation_id, null );
				return;
			}
		}
	};

	WspProductInstance.prototype.getChosenAttributes = function( $form ) {
		var chosen = {};
		$form.find( '.variations select' ).each( function() {
			var name = $( this ).attr( 'data-attribute_name' ) || $( this ).attr( 'name' );
			if ( name ) {
				chosen[ name ] = $( this ).val() || '';
			}
		} );
		return chosen;
	};

	WspProductInstance.prototype.syncSwatchVisuals = function( $form ) {
		var self = this;
		var showCheck = self.$root.hasClass( 'wsp-swatch-checkmark' );
		var markOos   = self.$root.hasClass( 'wsp-swatch-mark-oos' );
		var chosen    = self.getChosenAttributes( $form );
		var map       = self.data.variationsMap || [];

		// 1. Sync native server-rendered swatches & JS fallback pills if present
		$form.find( '.wsp-native-swatches' ).each( function() {
			var $wrap   = $( this );
			var $select = $wrap.find( 'select' );
			var val     = $select.val() || '';
			$wrap.find( '.wcboost-variation-swatches__item' ).each( function() {
				var $item   = $( this );
				var bVal    = String( $item.attr( 'data-value' ) || '' );
				var safeVal = ( window.CSS && window.CSS.escape ) ? window.CSS.escape( bVal ) : bVal.replace( /["\\]/g, '\\$&' );
				var $opt    = $select.find( 'option[value="' + safeVal + '"]' );
				var isSel   = bVal !== '' && bVal === val;
				$item.toggleClass( 'selected', isSel ).attr( 'aria-pressed', String( isSel ) );
				$item.toggleClass( 'disabled', ! $opt.length || $opt.prop( 'disabled' ) );
			} );
		} );

		$form.find( '.wsp-fallback-pills' ).each( function() {
			var $pillsWrap = $( this );
			var $select    = $pillsWrap.siblings( 'select' );
			var val        = $select.val() || '';
			$pillsWrap.find( '.wsp-fallback-pill' ).each( function() {
				var $btn     = $( this );
				var bVal     = String( $btn.attr( 'data-value' ) || '' );
				var safeVal  = ( window.CSS && window.CSS.escape ) ? window.CSS.escape( bVal ) : bVal.replace( /["\\]/g, '\\$&' );
				var $opt     = $select.find( 'option[value="' + safeVal + '"]' );
				$btn.toggleClass( 'is-selected', bVal === val );
				$btn.prop( 'disabled', ! $opt.length || $opt.prop( 'disabled' ) );
			} );
		} );

		// 2. Sync selected value text fallback if WCBoost didn't populate one
		$form.find( 'tr.wsp-variation-row' ).each( function() {
			var $row    = $( this );
			var $select = $row.find( 'td.value select' );
			var $label  = $row.find( 'th.label label' );
			if ( ! $select.length || ! $label.length ) {
				return;
			}
			// If WCBoost already manages .wcboost-variation-swatches__selected-label, leave it to WCBoost
			if ( $label.find( '.wcboost-variation-swatches__selected-label' ).length ) {
				return;
			}
			var $customHolder = $label.find( '.wsp-selected-attr-val' );
			if ( ! $customHolder.length ) {
				$customHolder = $( '<span class="wsp-selected-attr-val"></span>' );
				$label.append( $customHolder );
			}
			var selEl = $select[0];
			if ( selEl && selEl.value && selEl.selectedIndex >= 0 ) {
				$customHolder.text( ': ' + selEl.options[ selEl.selectedIndex ].text ).show();
			} else {
				$customHolder.text( '' ).hide();
			}
		} );

		// 3. Checkmark badge on selected Image & Color swatches (doesn't touch ::before/::after tooltips)
		if ( showCheck ) {
			$form.find( '.wcboost-variation-swatches--image .wcboost-variation-swatches__item, .wcboost-variation-swatches--color .wcboost-variation-swatches__item' ).each( function() {
				var $item = $( this );
				if ( $item.hasClass( 'selected' ) ) {
					if ( ! $item.find( '.wsp-swatch-check' ).length ) {
						$item.append( '<span class="wsp-swatch-check" aria-hidden="true">' + CHECK_SVG + '</span>' );
					}
				} else {
					$item.find( '.wsp-swatch-check' ).remove();
				}
			} );
		}

		// 4. Mark out-of-stock swatches cleanly across partial combinations
		if ( markOos && map.length ) {
			$form.find( '.wcboost-variation-swatches__wrapper' ).each( function() {
				var $wrapper = $( this );
				var attrName = $wrapper.attr( 'data-attribute_name' );
				if ( ! attrName ) {
					return;
				}
				$wrapper.find( '.wcboost-variation-swatches__item' ).each( function() {
					var $item   = $( this );
					var itemVal = String( $item.attr( 'data-value' ) || '' );
					var hasInStock = false;

					for ( var i = 0; i < map.length; i++ ) {
						var v = map[ i ];
						if ( ! v.is_in_stock ) {
							continue;
						}
						var vAttrs = v.attributes || {};
						if ( vAttrs[ attrName ] !== '' && vAttrs[ attrName ] !== itemVal ) {
							continue;
						}
						var compatible = true;
						for ( var otherAttr in chosen ) {
							if ( otherAttr === attrName || ! chosen[ otherAttr ] ) {
								continue;
							}
							if ( vAttrs[ otherAttr ] !== '' && vAttrs[ otherAttr ] !== chosen[ otherAttr ] ) {
								compatible = false;
								break;
							}
						}
						if ( compatible ) {
							hasInStock = true;
							break;
						}
					}

					$item.toggleClass( 'wsp-swatch-oos', ! hasInStock );
				} );
			} );
		}
	};

	WspProductInstance.prototype.buildFallbackPills = function( $form ) {
		$form.find( 'td.value' ).each( function() {
			var $cell = $( this );
			if ( $cell.find( '.wcboost-variation-swatches' ).length || $cell.find( '.wsp-fallback-pills' ).length ) {
				return;
			}
			var $select = $cell.find( 'select' );
			if ( ! $select.length ) {
				return;
			}
			$select.addClass( 'wsp-fallback-select-hidden' );
			var $wrap = $( '<div class="wsp-fallback-pills"></div>' );
			$select.find( 'option' ).each( function() {
				var val = $( this ).attr( 'value' );
				if ( ! val ) {
					return;
				}
				var $pill = $( '<button type="button" class="wsp-fallback-pill"></button>' )
					.attr( 'data-value', val )
					.text( $( this ).text() );
				$wrap.append( $pill );
			} );

			$wrap.on( 'click', '.wsp-fallback-pill', function() {
				var clickedVal = $( this ).attr( 'data-value' );
				var newVal = ( $select.val() === clickedVal ) ? '' : clickedVal;
				$select.val( newVal ).trigger( 'change' );
			} );

			$select.after( $wrap );
		} );
	};

	/* ======================================================================
	   Quantity Stepper (Global Delegated + Intelligent Stock Clamping)
	   ====================================================================== */
	WspProductInstance.prototype.computeMatchingPoolMaxQty = function( $form ) {
		var map = this.data.variationsMap || [];
		if ( ! map.length ) {
			return null;
		}
		var chosen     = this.getChosenAttributes( $form );
		var chosenKeys = Object.keys( chosen ).filter( function( k ) { return chosen[ k ] !== ''; } );

		var hasMatchingInStock = false;
		var allFinite          = true;
		var highestMax         = 0;

		for ( var i = 0; i < map.length; i++ ) {
			var v       = map[ i ];
			var matches = true;
			for ( var k = 0; k < chosenKeys.length; k++ ) {
				var attrName = chosenKeys[ k ];
				var vVal     = v.attributes && v.attributes[ attrName ] ? v.attributes[ attrName ] : '';
				if ( vVal !== '' && vVal !== chosen[ attrName ] ) {
					matches = false;
					break;
				}
			}
			if ( ! matches || ! v.is_in_stock ) {
				continue;
			}
			hasMatchingInStock = true;
			var mQty = ( typeof v.max_qty !== 'undefined' && v.max_qty !== null && v.max_qty !== '' ) ? Number( v.max_qty ) : -1;
			if ( isNaN( mQty ) || mQty <= 0 ) {
				allFinite = false;
				break;
			}
			if ( mQty > highestMax ) {
				highestMax = mQty;
			}
		}

		if ( hasMatchingInStock && allFinite && highestMax > 0 ) {
			return highestMax;
		}
		return null;
	};

	WspProductInstance.prototype.applyQtyBounds = function( $form, minQty, maxQty, triggerChange ) {
		var self    = this;
		var safeMin = ( typeof minQty === 'number' && ! isNaN( minQty ) && minQty > 0 ) ? minQty : 1;
		var hasMax  = ( typeof maxQty === 'number' && ! isNaN( maxQty ) && maxQty > 0 );

		$form.find( 'input.qty' ).each( function() {
			var $input  = $( this );
			var prevVal = parseFloat( $input.val() );
			if ( isNaN( prevVal ) ) {
				prevVal = safeMin;
			}

			$input.attr( 'min', String( safeMin ) );
			if ( hasMax ) {
				$input.attr( 'max', String( maxQty ) );
			} else if ( maxQty === 0 ) {
				$input.attr( 'max', String( safeMin ) );
			} else {
				$input.removeAttr( 'max' );
			}

			var clamped = prevVal;
			if ( hasMax && clamped > maxQty ) {
				clamped = maxQty;
			}
			if ( clamped < safeMin ) {
				clamped = safeMin;
			}
			if ( hasMax && safeMin > maxQty ) {
				clamped = maxQty;
			}

			var changed = ( clamped !== prevVal );
			if ( changed ) {
				$input.val( clamped );
				if ( triggerChange ) {
					$input.trigger( 'change' );
				}
			}

			syncWrapQtyLimits( $input.closest( '.wsp-qty-wrap' ), true );
		} );

		// Clear stale max-stock error banner if user picked a valid variant or bounds settled.
		var $notice = self.$root.find( '.wsp-ajax-notice.is-error' );
		if ( $notice.length ) {
			$notice.attr( 'hidden', 'hidden' );
		}
	};

	function syncWrapQtyLimits( $wrap, forceClamp ) {
		var $input = $wrap.find( 'input.qty' );
		if ( ! $input.length ) {
			return;
		}
		var raw     = $.trim( String( $input.val() || '' ) );
		var current = parseFloat( raw );
		var min     = parseFloat( $input.attr( 'min' ) );
		var max     = parseFloat( $input.attr( 'max' ) );
		if ( isNaN( min ) ) { min = 1; }

		if ( ! isNaN( current ) && ! isNaN( max ) && max > 0 && current > max ) {
			current = max;
			$input.val( current );
		}
		if ( forceClamp && ( isNaN( current ) || current < min ) ) {
			current = ( ! isNaN( max ) && max > 0 && min > max ) ? max : min;
			$input.val( current );
		}
		if ( isNaN( current ) ) {
			current = min;
		}

		$wrap.find( '.wsp-qty-minus' ).toggleClass( 'is-limit', current <= min );
		$wrap.find( '.wsp-qty-plus' ).toggleClass( 'is-limit', ! isNaN( max ) && max > 0 && current >= max );
	}

	WspProductInstance.prototype.syncQtyLimits = function() {
		this.$root.find( '.wsp-qty-wrap' ).each( function() {
			syncWrapQtyLimits( $( this ), true );
		} );
	};

	WspProductInstance.prototype.initQuantityStepper = function() {
		var self = this;
		var $form = self.$root.find( '.variations_form' );
		if ( $form.length && self.matchedVarId <= 0 ) {
			var initPoolMax = self.computeMatchingPoolMaxQty( $form );
			if ( null !== initPoolMax ) {
				self.applyQtyBounds( $form, 1, initPoolMax, false );
			}
		}
		self.syncQtyLimits();
		self.$root.on( 'input.wspQty', 'input.qty', function() {
			syncWrapQtyLimits( $( this ).closest( '.wsp-qty-wrap' ), false );
		} );
		self.$root.on( 'change.wspQty blur.wspQty', 'input.qty', function() {
			syncWrapQtyLimits( $( this ).closest( '.wsp-qty-wrap' ), true );
		} );
	};

	$( document ).on( 'click.wspQtyGlobal', '.wsp-product-page .wsp-qty-btn, .wsp-modular-widget .wsp-qty-btn', function( e ) {
		e.preventDefault();
		e.stopPropagation();

		var $btn   = $( this );
		var $wrap  = $btn.closest( '.wsp-qty-wrap' );
		var $input = $wrap.find( 'input.qty' );
		if ( ! $input.length ) {
			return;
		}

		var current = parseFloat( $input.val() );
		var step    = parseFloat( $input.attr( 'step' ) ) || 1;
		var min     = parseFloat( $input.attr( 'min' ) );
		var max     = parseFloat( $input.attr( 'max' ) );
		if ( isNaN( min ) ) { min = 1; }
		if ( isNaN( current ) ) { current = min; }

		var isPlus = $btn.hasClass( 'wsp-qty-plus' );
		if ( isPlus && ! isNaN( max ) && max > 0 && current >= max ) {
			$input.val( max );
			syncWrapQtyLimits( $wrap, true );
			var $root   = resolveProductScopeRoot( $btn );
			var $notice = $root.find( '.wsp-ajax-notice' );
			var i18n    = ( window.wspFrontendData && window.wspFrontendData.i18n ) ? window.wspFrontendData.i18n : {};
			var msgTpl  = i18n.maxStockReached || 'Maximum available quantity in stock reached (%d).';
			if ( $notice.length ) {
				$notice.removeClass( 'is-success is-error' ).addClass( 'is-error' )
					.html( '<span>' + escapeHtml( msgTpl.replace( '%d', String( max ) ) ) + '</span>' )
					.removeAttr( 'hidden' );
			}
			return;
		}

		var next = isPlus ? ( current + step ) : ( current - step );
		if ( next < min ) { next = min; }
		if ( ! isNaN( max ) && max > 0 && next > max ) { next = max; }

		$input.val( next ).trigger( 'change' );
		syncWrapQtyLimits( $wrap, true );

		if ( ! isPlus ) {
			resolveProductScopeRoot( $btn ).find( '.wsp-ajax-notice.is-error' ).attr( 'hidden', 'hidden' );
		}
	} );

	/* ======================================================================
	   Tabs & Accordion
	   ====================================================================== */
	WspProductInstance.prototype.initTabs = function() {
		var self = this;

		self.$root.on( 'click', '.wsp-tab-btn', function() {
			var tabKey = $( this ).attr( 'data-tab' );
			self.activateTab( tabKey );
		} );

		self.$root.on( 'click', '.wsp-accordion-trigger', function() {
			var $trigger = $( this );
			var $item    = $trigger.closest( '.wsp-tab-item' );
			var $panel   = $item.find( '.wsp-tab-panel' );
			var $section = self.$root.find( '.wsp-tabs-section' );
			var isOpen   = $item.hasClass( 'is-open' );
			var tabKey   = $trigger.attr( 'data-tab' );

			if ( $section.hasClass( 'wsp-tabs-mode-accordion' ) || $section.hasClass( 'wsp-mobile-accordion' ) ) {
				$item.toggleClass( 'is-open', ! isOpen );
				$trigger.toggleClass( 'is-open', ! isOpen ).attr( 'aria-expanded', String( ! isOpen ) );
				if ( isOpen ) {
					$panel.attr( 'hidden', 'hidden' );
				} else {
					$panel.removeAttr( 'hidden' );
					if ( 'description' === tabKey && typeof self.refreshDescriptionFold === 'function' ) {
						self.refreshDescriptionFold();
					}
				}
			} else {
				self.activateTab( tabKey );
			}
		} );

		// Smooth scroll to reviews when clicking star rating
		self.$root.on( 'click', '[data-wsp-open-tab]', function( e ) {
			var tabKey = $( this ).attr( 'data-wsp-open-tab' );
			var $target = self.$root.find( '.wsp-tab-item[data-tab="' + tabKey + '"]' );
			if ( $target.length ) {
				e.preventDefault();
				self.activateTab( tabKey );
				$( 'html, body' ).animate( { scrollTop: self.$root.find( '.wsp-tabs-section' ).offset().top - 40 }, 450 );
			}
		} );

		// Auto-activate Reviews tab if URL targets #reviews, #comment-*, #respond, or ?unapproved=
		var hash = window.location.hash || '';
		var search = window.location.search || '';
		if ( /^#(?:reviews|tab-reviews|respond|comment-\d+)/i.test( hash ) || /[?&]unapproved=\d+/i.test( search ) ) {
			if ( self.$root.find( '.wsp-tab-item[data-tab="reviews"]' ).length ) {
				self.activateTab( 'reviews' );
				var $scrollTarget = /^#comment-\d+/i.test( hash ) ? $( hash ) : self.$root.find( '.wsp-tab-item[data-tab="reviews"]' );
				if ( $scrollTarget.length ) {
					window.setTimeout( function() {
						$( 'html, body' ).animate( { scrollTop: Math.max( 0, $scrollTarget.offset().top - 60 ) }, 400 );
					}, 120 );
				}
			}
		}
	};

	WspProductInstance.prototype.activateTab = function( tabKey ) {
		var $section = this.$root.find( '.wsp-tabs-section' );
		if ( ! $section.length ) {
			return;
		}
		if ( $section.hasClass( 'wsp-tabs-mode-stacked' ) ) {
			return;
		}

		$section.find( '.wsp-tab-btn' ).each( function() {
			var active = $( this ).attr( 'data-tab' ) === tabKey;
			$( this ).toggleClass( 'is-active', active ).attr( 'aria-selected', String( active ) );
		} );

		$section.find( '.wsp-tab-item' ).each( function() {
			var $item  = $( this );
			var active = $item.attr( 'data-tab' ) === tabKey;
			$item.toggleClass( 'is-open', active );
			$item.find( '.wsp-accordion-trigger' ).toggleClass( 'is-open', active ).attr( 'aria-expanded', String( active ) );
			if ( active ) {
				$item.find( '.wsp-tab-panel' ).removeAttr( 'hidden' );
			} else {
				$item.find( '.wsp-tab-panel' ).attr( 'hidden', 'hidden' );
			}
		} );

		if ( 'description' === tabKey && typeof this.refreshDescriptionFold === 'function' ) {
			this.refreshDescriptionFold();
		}
	};

	/* ======================================================================
	   Compact Long Description Collapse Fold
	   ====================================================================== */
	WspProductInstance.prototype.refreshDescriptionFold = function() {
		var self = this;
		self.$root.find( '.wsp-desc-collapsible' ).each( function() {
			var $wrap = $( this );
			var $inner = $wrap.find( '.wsp-desc-inner' );
			var $btn = $wrap.find( '.wsp-desc-toggle-btn' );
			if ( ! $inner.length || ! $btn.length ) {
				return;
			}
			var wasExpanded = $wrap.hasClass( 'is-expanded' );
			$wrap.removeClass( 'is-collapsible' );
			var fullH = $inner[0].scrollHeight;
			if ( fullH > 205 ) {
				$wrap.addClass( 'is-collapsible' );
				$wrap.toggleClass( 'is-expanded', wasExpanded );
				$btn.removeAttr( 'hidden' );
			} else {
				$btn.attr( 'hidden', 'hidden' );
			}
		} );
	};

	WspProductInstance.prototype.initDescriptionFold = function() {
		var self = this;
		self.refreshDescriptionFold();
		self.$root.on( 'click', '.wsp-desc-toggle-btn', function() {
			var $btn  = $( this );
			var $wrap = $btn.closest( '.wsp-desc-collapsible' );
			var next  = ! $wrap.hasClass( 'is-expanded' );
			$wrap.toggleClass( 'is-expanded', next );
			$btn.attr( 'aria-expanded', String( next ) );
			$btn.find( '.wsp-desc-toggle-text' ).text(
				next ? ( self.i18n.readLess || 'Show less' ) : ( self.i18n.readMore || 'Read full description' )
			);
		} );
	};

	/* ======================================================================
	   Compact Toggleable Review Form Drawer
	   ====================================================================== */
	WspProductInstance.prototype.initReviewDrawer = function() {
		var self = this;
		self.$root.on( 'click', '.wsp-write-review-toggle', function() {
			var $btn    = $( this );
			var $drawer = self.$root.find( '.wsp-review-drawer' );
			if ( ! $drawer.length ) {
				return;
			}
			var willOpen = $drawer.is( '[hidden]' );
			if ( willOpen ) {
				$drawer.removeAttr( 'hidden' );
			} else {
				$drawer.attr( 'hidden', 'hidden' );
			}
			$btn.attr( 'aria-expanded', String( willOpen ) );
			$btn.find( 'span' ).text(
				willOpen ? ( self.i18n.hideReviewForm || 'Close Review Form' ) : ( self.i18n.writeReview || 'Write a Review' )
			);
		} );
	};

	/* ======================================================================
	   Modals: Lightbox, Size Guide & Video
	   ====================================================================== */
	WspProductInstance.prototype.initModals = function() {
		var self = this;
		var lbIndex = 0;

		function renderLightbox( idx ) {
			if ( ! self.activeImgs.length ) {
				return;
			}
			lbIndex = ( idx + self.activeImgs.length ) % self.activeImgs.length;
			var img = self.activeImgs[ lbIndex ];
			var $lb = self.$root.find( '.wsp-lightbox-modal' );
			$lb.find( '.wsp-lb-media img' ).attr( 'src', img.full || img.large ).attr( 'alt', img.alt || '' );
			$lb.find( '.wsp-lb-counter' ).text( ( lbIndex + 1 ) + ' / ' + self.activeImgs.length );
			$lb.find( '.wsp-lb-nav' ).toggle( self.activeImgs.length > 1 );
		}

		self.$root.on( 'click', '.wsp-gal-lightbox-btn, .wsp-gallery-slide.is-active img', function( e ) {
			var $lb = self.$root.find( '.wsp-lightbox-modal' );
			if ( ! $lb.length ) {
				return;
			}
			e.preventDefault();
			renderLightbox( self.activeIndex );
			$lb.removeAttr( 'hidden' );
		} );

		self.$root.on( 'click', '.wsp-lb-prev', function() {
			renderLightbox( lbIndex - 1 );
		} );

		self.$root.on( 'click', '.wsp-lb-next', function() {
			renderLightbox( lbIndex + 1 );
		} );

		// Size Guide Modal
		self.$root.on( 'click', '.wsp-size-guide-trigger', function() {
			self.$root.find( '.wsp-sguide-modal' ).removeAttr( 'hidden' );
		} );

		// Video Modal
		self.$root.on( 'click', '.wsp-gal-video-btn', function() {
			var $modal = self.$root.find( '.wsp-video-modal' );
			var url    = $modal.attr( 'data-video-url' );
			if ( $modal.length && url ) {
				$modal.find( '.wsp-video-container' ).html( buildVideoEmbedHtml( url ) );
				$modal.removeAttr( 'hidden' );
			}
		} );

		// Close any modal
		self.$root.on( 'click', '[data-wsp-close]', function() {
			var $modal = $( this ).closest( '.wsp-modal' );
			$modal.attr( 'hidden', 'hidden' );
			if ( $modal.hasClass( 'wsp-video-modal' ) ) {
				$modal.find( '.wsp-video-container' ).empty();
			}
			if ( $modal.hasClass( 'wsp-rev-lightbox' ) ) {
				$modal.find( '.wsp-rlb-media-slot video' ).each( function() {
					this.pause();
				} );
				$modal.find( '.wsp-rlb-media-slot' ).empty();
			}
		} );

		$( document ).on( 'keydown.wspModal', function( e ) {
			var $openLb  = self.$root.find( '.wsp-lightbox-modal:not([hidden])' );
			var $openRlb = self.$root.find( '.wsp-rev-lightbox:not([hidden])' );
			if ( 'Escape' === e.key ) {
				self.$root.find( '.wsp-modal:not([hidden])' ).attr( 'hidden', 'hidden' );
				self.$root.find( '.wsp-video-container' ).empty();
				self.$root.find( '.wsp-rlb-media-slot video' ).each( function() {
					this.pause();
				} );
				self.$root.find( '.wsp-rlb-media-slot' ).empty();
			} else if ( $openLb.length && ! $openRlb.length ) {
				if ( 'ArrowLeft' === e.key ) {
					renderLightbox( lbIndex + ( self.isRtl ? 1 : -1 ) );
				} else if ( 'ArrowRight' === e.key ) {
					renderLightbox( lbIndex + ( self.isRtl ? -1 : 1 ) );
				}
			}
		} );
	};

	/* ======================================================================
	   AJAX Add to Cart & Buy Now
	   ====================================================================== */
	WspProductInstance.prototype.initAjaxCart = function() {
		var self = this;
		self.$root.off( '.wspAtc' );

		function showNotice( message, isError, cartUrl, suppressScroll ) {
			var $box = self.$root.find( '.wsp-ajax-notice' );
			$box.removeClass( 'is-success is-error' ).addClass( isError ? 'is-error' : 'is-success' );
			var html = '<span>' + escapeHtml( message ) + '</span>';
			if ( ! isError && cartUrl ) {
				html += '<a class="wsp-ajax-notice-cta" href="' + escapeHtml( cartUrl ) + '">' + escapeHtml( self.i18n.viewCart || 'View Cart' ) + '</a>';
			}
			$box.html( html ).removeAttr( 'hidden' );

			if ( ! suppressScroll ) {
				var top = self.$root.offset().top - 40;
				if ( window.scrollY > top + 120 ) {
					$( 'html, body' ).animate( { scrollTop: Math.max( 0, top ) }, 300 );
				}
			}
		}

		function setBtnLoading( $btns, isLoading ) {
			$btns.each( function() {
				var $b = $( this );
				var $t = $b.find( '.wsp-btn-text' );
				if ( isLoading ) {
					$b.removeClass( 'is-added' ).addClass( 'is-loading' ).prop( 'disabled', true );
					if ( $t.length ) {
						if ( ! $b.attr( 'data-wsp-orig-text' ) ) {
							$b.attr( 'data-wsp-orig-text', $t.text() );
						}
						$t.text( self.i18n.adding || 'Adding...' );
					}
				} else {
					$b.removeClass( 'is-loading' ).prop( 'disabled', false );
					if ( $t.length && $b.attr( 'data-wsp-orig-text' ) && ! $b.hasClass( 'is-added' ) ) {
						$t.text( $b.attr( 'data-wsp-orig-text' ) );
					}
				}
			} );
		}

		function flashBtnAdded( $btns ) {
			$btns.each( function() {
				var $b = $( this );
				var $t = $b.find( '.wsp-btn-text' );
				var orig = $b.attr( 'data-wsp-orig-text' ) || ( $t.length ? $t.text() : '' );
				$b.addClass( 'is-added' );
				if ( $t.length ) {
					$t.text( self.i18n.addedShort || 'Added!' );
				}
				window.setTimeout( function() {
					$b.removeClass( 'is-added' );
					if ( $t.length && orig ) {
						$t.text( orig );
					}
				}, 1800 );
			} );
		}

		function submitFormAjax( $form, $triggerBtn, isBuyNow ) {
			if ( ! $form || ! $form.length ) {
				return;
			}
			var nowTs  = Date.now();
			var lastTs = Number( $form.data( 'wspLastSubmitTs' ) || 0 );
			if ( $triggerBtn.hasClass( 'is-loading' ) || $form.data( 'wspSubmitting' ) || ( nowTs - lastTs < 850 ) ) {
				return;
			}

			// Validate variable selection
			if ( $form.hasClass( 'variations_form' ) ) {
				var varId = parseInt( $form.find( 'input.variation_id' ).val(), 10 ) || 0;
				if ( varId <= 0 ) {
					showNotice( self.i18n.selectOptions || 'Please select product options first.', true, '', false );
					return;
				}
			}

			self.syncQtyLimits();
			$form.data( 'wspSubmitting', true );
			$form.data( 'wspLastSubmitTs', nowTs );

			var fd = new FormData( $form[0] );
			// Remove WooCommerce's add-to-cart field so WC_Form_Handler::add_to_cart_action() on wp_loaded never double-adds.
			fd.delete( 'add-to-cart' );
			fd.append( 'action', 'wsp_add_to_cart' );
			fd.append( 'wsp_atc_token', 'wsp_' + nowTs.toString( 36 ) + '_' + Math.random().toString( 36 ).slice( 2, 10 ) );
			var nonce = resolveNonce();
			if ( nonce ) {
				fd.append( 'nonce', nonce );
			}
			var lang = resolveLang();
			if ( lang ) {
				fd.append( 'lang', lang );
			}
			if ( ! fd.get( 'product_id' ) ) {
				fd.append( 'product_id', self.$root.attr( 'data-product-id' ) );
			}
			if ( isBuyNow ) {
				fd.append( 'wsp_buy_now', '1' );
			}

			var $syncBtns = isBuyNow ? $triggerBtn : $triggerBtn.add( self.$root.find( '.wsp-sticky-atc-btn' ) );
			setBtnLoading( $syncBtns, true );

			$( document.body ).trigger( 'adding_to_cart', [ $triggerBtn, {
				product_id: fd.get( 'product_id' ),
				variation_id: fd.get( 'variation_id' ) || 0,
				quantity: fd.get( 'quantity' ) || 1
			} ] );

			$.ajax( {
				url: resolveAjaxUrl(),
				type: 'POST',
				data: fd,
				processData: false,
				contentType: false,
				success: function( res ) {
					if ( res && res.success ) {
						var data = res.data || {};
						if ( data.fragments ) {
							applyCartFragments( data.fragments, data.cart_count, data.shipping_state );
							$( document.body ).trigger( 'added_to_cart', [ data.fragments, data.cart_hash || '', $triggerBtn ] );
						} else if ( data.shipping_state ) {
							refreshAllShippingBars( data.shipping_state );
						}
						if ( isBuyNow && data.redirect_url ) {
							window.location.href = data.redirect_url;
							return;
						}
						flashBtnAdded( $syncBtns );
						var drawerOpened = openSideCartIfAllowed( self.$root );
						showNotice( data.message || self.i18n.addedToCart || 'Added to cart!', false, data.cart_url || '', drawerOpened );
					} else {
						var errMsg = ( res && res.data && res.data.message ) ? res.data.message : ( self.i18n.errorGeneric || 'Error adding to cart.' );
						showNotice( errMsg, true, '', false );
					}
				},
				error: function() {
					showNotice( self.i18n.errorGeneric || 'Network error. Please try again.', true, '', false );
				},
				complete: function() {
					$form.data( 'wspSubmitting', false );
					setBtnLoading( $syncBtns, false );
				}
			} );
		}

		// Attach handler directly to each non-grouped form.cart so capture-phase guard can dispatch once and stop all theme duplicates.
		self.$root.find( 'form.cart' ).each( function() {
			var $f = $( this );
			if ( ! $f.hasClass( 'grouped_form' ) ) {
				$f.data( 'wspSubmitFn', submitFormAjax );
			}
		} );

		// Capture-phase guard: intercepts WoodMart / WC document or button click listeners BEFORE they can double-add.
		if ( ! window.__wspAtcCaptureBound ) {
			window.__wspAtcCaptureBound = true;
			document.addEventListener( 'click', function( ev ) {
				var target = ev.target && ev.target.closest ? ev.target.closest( '.single_add_to_cart_button' ) : null;
				if ( ! target || 'A' === target.tagName ) {
					return;
				}
				var scope = target.closest( '.wsp-product-page.wsp-ajax-atc-enabled, .wsp-modular-widget.wsp-ajax-atc-enabled' );
				var form  = target.closest( 'form.cart' );
				if ( ! scope || ! form || form.classList.contains( 'grouped_form' ) || target.disabled ) {
					return;
				}
				var $form = $( form );
				var fn    = $form.data( 'wspSubmitFn' );
				if ( typeof fn !== 'function' ) {
					return;
				}
				ev.preventDefault();
				ev.stopPropagation();
				ev.stopImmediatePropagation();
				fn( $form, $( target ), false );
			}, true );

			document.addEventListener( 'submit', function( ev ) {
				var form = ev.target && ev.target.matches && ev.target.matches( 'form.cart' ) ? ev.target : null;
				if ( ! form || form.classList.contains( 'grouped_form' ) ) {
					return;
				}
				var scope = form.closest( '.wsp-product-page.wsp-ajax-atc-enabled, .wsp-modular-widget.wsp-ajax-atc-enabled' );
				if ( ! scope ) {
					return;
				}
				var $form = $( form );
				var fn    = $form.data( 'wspSubmitFn' );
				if ( typeof fn !== 'function' ) {
					return;
				}
				ev.preventDefault();
				ev.stopPropagation();
				ev.stopImmediatePropagation();
				fn( $form, $form.find( '.single_add_to_cart_button' ).first(), false );
			}, true );
		}

		// Bubble fallback: isolate button clicks inside form.cart from theme document-level AJAX click handlers
		self.$root.on( 'click.wspAtc', 'form.cart .single_add_to_cart_button', function( e ) {
			var $form = $( this ).closest( 'form.cart' );
			if ( ! self.$root.hasClass( 'wsp-ajax-atc-enabled' ) || $form.hasClass( 'grouped_form' ) || 'A' === this.tagName ) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			submitFormAjax( $form, $( this ), false );
		} );

		// Standard AJAX Add to Cart (stopImmediatePropagation prevents WoodMart / WC scripts double-submitting)
		self.$root.on( 'submit.wspAtc', 'form.cart', function( e ) {
			if ( ! self.$root.hasClass( 'wsp-ajax-atc-enabled' ) ) {
				return;
			}
			if ( $( this ).hasClass( 'grouped_form' ) ) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			submitFormAjax( $( this ), $( this ).find( '.single_add_to_cart_button' ).first(), false );
		} );

		// Direct Buy Now button
		self.$root.on( 'click.wspAtc', '.wsp-buy-now-btn', function( e ) {
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			var $form = $( this ).closest( 'form.cart' );
			if ( $form.length ) {
				submitFormAjax( $form, $( this ), true );
			}
		} );
	};

	/* ======================================================================
	   Sticky Add to Cart Bar
	   ====================================================================== */
	WspProductInstance.prototype.initStickyBar = function() {
		var self = this;
		var $sticky = self.$root.find( '.wsp-sticky-atc' );
		if ( ! $sticky.length ) {
			return;
		}
		self.$root.off( '.wspSticky' );
		var $anchor = self.$root.find( '.wsp-purchase-box' );

		if ( $anchor.length && 'IntersectionObserver' in window ) {
			var observer = new IntersectionObserver( function( entries ) {
				entries.forEach( function( entry ) {
					var passedAbove = ! entry.isIntersecting && entry.boundingClientRect.top < 0;
					if ( ! $sticky.hasClass( 'is-editor-preview' ) ) {
						$sticky.toggleClass( 'is-visible', passedAbove ).attr( 'aria-hidden', String( ! passedAbove ) );
					}
				} );
			}, { threshold: 0 } );
			observer.observe( $anchor[0] );
		} else if ( ! $sticky.hasClass( 'is-editor-preview' ) ) {
			$( window ).off( 'scroll.wspStickyBar' ).on( 'scroll.wspStickyBar', function() {
				var show = ( window.scrollY || window.pageYOffset || 0 ) > 280;
				$sticky.toggleClass( 'is-visible', show ).attr( 'aria-hidden', String( ! show ) );
			} );
		}

		self.$root.on( 'click.wspSticky', '.wsp-sticky-atc-btn', function( e ) {
			e.preventDefault();
			e.stopPropagation();
			var $form = self.$root.find( 'form.cart' ).first();
			if ( ! $form.length ) {
				return;
			}
			if ( $form.hasClass( 'variations_form' ) && ! self.matchedVarId && $anchor.length ) {
				$( 'html, body' ).animate( { scrollTop: $anchor.offset().top - 70 }, 400 );
				return;
			}
			var fn         = $form.data( 'wspSubmitFn' );
			var $submitBtn = $form.find( '.single_add_to_cart_button' ).first();
			if ( typeof fn === 'function' && $submitBtn.length ) {
				fn( $form, $submitBtn, false );
			} else if ( $submitBtn.length ) {
				$submitBtn.trigger( 'click' );
			} else {
				$form.trigger( 'submit' );
			}
		} );
	};

	WspProductInstance.prototype.updateStickyVariation = function( $form, variation ) {
		var $sticky = this.$root.find( '.wsp-sticky-atc' );
		if ( ! $sticky.length ) {
			return;
		}
		var $variantText = $sticky.find( '.wsp-sticky-variant' );
		var $stickyPrice = $sticky.find( '.wsp-sticky-price' );
		var $stickyThumb = $sticky.find( '.wsp-sticky-thumb' );

		if ( ! variation ) {
			$variantText.text( $variantText.attr( 'data-default-label' ) || '' );
			return;
		}

		var parts = [];
		$form.find( 'tr.wsp-variation-row' ).each( function() {
			var $row   = $( this );
			var $sel   = $row.find( 'td.value select' );
			var selEl  = $sel[0];
			if ( selEl && selEl.value && selEl.selectedIndex >= 0 ) {
				var $lblNode = $row.find( 'th.label label' ).clone();
				$lblNode.find( '.wcboost-variation-swatches__selected-label, .wsp-selected-attr-val' ).remove();
				var attrTitle = $lblNode.text().replace( /[:\s]+$/g, '' ).trim();
				var optText   = selEl.options[ selEl.selectedIndex ].text.trim();
				parts.push( attrTitle ? ( attrTitle + ': ' + optText ) : optText );
			}
		} );
		if ( parts.length ) {
			$variantText.text( parts.join( ' • ' ) );
		}
		if ( variation.price_html ) {
			$stickyPrice.html( variation.price_html );
		}
		if ( variation.image && ( variation.image.gallery_thumbnail_src || variation.image.thumb_src ) ) {
			$stickyThumb.attr( 'src', variation.image.gallery_thumbnail_src || variation.image.thumb_src );
		}
	};

	/* ======================================================================
	   Share / Copy Link
	   ====================================================================== */
	WspProductInstance.prototype.initShare = function() {
		var self = this;
		self.$root.on( 'click', '.wsp-copy-link-btn', function() {
			var $btn  = $( this );
			var url   = $btn.attr( 'data-url' ) || window.location.href;
			var $span = $btn.find( 'span' );
			var orig  = $span.text();

			function done() {
				$span.text( self.i18n.copied || 'Copied!' );
				setTimeout( function() { $span.text( orig ); }, 2000 );
			}

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( url ).then( done ).catch( done );
			} else {
				var tmp = document.createElement( 'input' );
				tmp.value = url;
				document.body.appendChild( tmp );
				tmp.select();
				try { document.execCommand( 'copy' ); } catch ( err ) {}
				document.body.removeChild( tmp );
				done();
			}
		} );
	};

	/* ======================================================================
	   Self-Built Wishlist Toggle (Main Product + Related Carousel Cards)
	   ====================================================================== */
	WspProductInstance.prototype.initWishlist = function() {
		var self = this;
		var storageKey = 'wsp_wishlist_ids';

		function getList() {
			try {
				var raw = window.localStorage.getItem( storageKey );
				var arr = raw ? JSON.parse( raw ) : [];
				return Array.isArray( arr ) ? arr.map( Number ) : [];
			} catch ( e ) {
				return [];
			}
		}

		function saveList( list ) {
			try {
				window.localStorage.setItem( storageKey, JSON.stringify( list ) );
			} catch ( e ) {}
		}

		function syncAllUi() {
			var list = getList();
			self.$root.find( '.wsp-wishlist-btn' ).each( function() {
				var $btn = $( this );
				var pid  = Number( $btn.attr( 'data-product-id' ) || 0 );
				var active = pid > 0 && list.indexOf( pid ) !== -1;
				$btn.toggleClass( 'is-wishlisted', active ).attr( 'aria-pressed', String( active ) );
				$btn.find( '.wsp-wishlist-text' ).text(
					active ? ( self.i18n.addedWishlist || 'Saved to Wishlist' ) : ( self.i18n.addWishlist || 'Add to Wishlist' )
				);
			} );

			self.$root.find( '.wsp-rel-wish-btn' ).each( function() {
				var $btn = $( this );
				var pid  = Number( $btn.attr( 'data-product-id' ) || 0 );
				var active = pid > 0 && list.indexOf( pid ) !== -1;
				$btn.toggleClass( 'is-wishlisted', active ).attr( 'aria-pressed', String( active ) );
			} );
		}

		syncAllUi();

		self.$root.on( 'click', '.wsp-wishlist-btn, .wsp-rel-wish-btn', function( e ) {
			e.preventDefault();
			var pid = Number( $( this ).attr( 'data-product-id' ) || 0 );
			if ( pid <= 0 ) {
				return;
			}
			var list = getList();
			var idx  = list.indexOf( pid );
			var added = false;
			if ( idx === -1 ) {
				list.push( pid );
				added = true;
			} else {
				list.splice( idx, 1 );
			}
			saveList( list );
			syncAllUi();
			if ( typeof window.wspSyncWishlistSignal === 'function' ) {
				window.wspSyncWishlistSignal( pid, added );
			}
		} );
	};

	/* ======================================================================
	   Luxury Related & Upsells Interactive Carousel
	   ====================================================================== */
	WspProductInstance.prototype.initCarousels = function() {
		var self = this;

		self.$root.find( '.wsp-related-section.wsp-is-carousel' ).each( function() {
			var $section  = $( this );
			var $track    = $section.find( '.wsp-carousel-track' );
			var $cards    = $track.find( '> .wsp-rel-card' );
			var $dotsWrap = $section.find( '.wsp-car-dots' );
			var trackEl   = $track[0];

			if ( ! trackEl || ! $cards.length ) {
				return;
			}

			var loop       = '1' === $section.attr( 'data-loop' );
			var autoplayOn = '1' === $section.attr( 'data-autoplay' );
			var autoplayMs = parseInt( $section.attr( 'data-autoplay-speed' ), 10 ) || 4500;
			var showDots   = '1' === $section.attr( 'data-show-dots' );
			var timer      = null;

			function getCardStepPx() {
				var firstCard = $cards[0];
				if ( ! firstCard ) {
					return 260;
				}
				var gap = parseFloat( window.getComputedStyle( trackEl ).columnGap || window.getComputedStyle( trackEl ).gap ) || 18;
				return firstCard.getBoundingClientRect().width + gap;
			}

			function getVisibleCount() {
				var step = getCardStepPx();
				if ( step <= 0 ) {
					return 1;
				}
				return Math.max( 1, Math.round( trackEl.clientWidth / step ) );
			}

			function getMaxIndex() {
				return Math.max( 0, $cards.length - getVisibleCount() );
			}

			function getCurrentIndex() {
				var step = getCardStepPx();
				if ( step <= 0 ) {
					return 0;
				}
				return Math.min( getMaxIndex(), Math.max( 0, Math.round( Math.abs( trackEl.scrollLeft ) / step ) ) );
			}

			function scrollToIndex( idx ) {
				var maxIdx = getMaxIndex();
				if ( maxIdx === 0 ) {
					return;
				}
				var targetIdx = idx;
				if ( loop ) {
					if ( targetIdx > maxIdx ) {
						targetIdx = 0;
					} else if ( targetIdx < 0 ) {
						targetIdx = maxIdx;
					}
				} else {
					targetIdx = Math.max( 0, Math.min( maxIdx, targetIdx ) );
				}

				var step   = getCardStepPx();
				var target = targetIdx * step;
				var dirMul = self.isRtl ? -1 : 1;
				trackEl.scrollTo( {
					left: dirMul * target,
					behavior: 'smooth'
				} );
			}

			function syncControls() {
				var maxIdx  = getMaxIndex();
				var currIdx = getCurrentIndex();
				var hasOverflow = maxIdx > 0;

				$section.find( '.wsp-car-arrow' ).toggle( hasOverflow );
				if ( ! loop ) {
					$section.find( '.wsp-car-prev' ).toggleClass( 'is-disabled', currIdx <= 0 );
					$section.find( '.wsp-car-next' ).toggleClass( 'is-disabled', currIdx >= maxIdx );
				} else {
					$section.find( '.wsp-car-arrow' ).removeClass( 'is-disabled' );
				}

				if ( showDots && $dotsWrap.length ) {
					var totalPages = maxIdx + 1;
					if ( totalPages <= 1 ) {
						$dotsWrap.empty();
					} else {
						if ( $dotsWrap.children().length !== totalPages ) {
							$dotsWrap.empty();
							for ( var p = 0; p < totalPages; p++ ) {
								$dotsWrap.append( '<button type="button" class="wsp-car-dot" data-slide="' + p + '" aria-label="Slide ' + ( p + 1 ) + '"></button>' );
							}
						}
						$dotsWrap.find( '.wsp-car-dot' ).each( function( i ) {
							$( this ).toggleClass( 'is-active', i === currIdx );
						} );
					}
				}
			}

			$section.on( 'click', '.wsp-car-prev', function() {
				scrollToIndex( getCurrentIndex() - 1 );
			} );

			$section.on( 'click', '.wsp-car-next', function() {
				scrollToIndex( getCurrentIndex() + 1 );
			} );

			$section.on( 'click', '.wsp-car-dot', function() {
				var target = parseInt( $( this ).attr( 'data-slide' ), 10 ) || 0;
				scrollToIndex( target );
			} );

			// Mouse drag-to-scroll on desktop
			var isDown = false;
			var startX = 0;
			var startScroll = 0;
			var moved = false;

			$track.on( 'mousedown', function( e ) {
				if ( e.button !== 0 || $( e.target ).closest( 'button, a' ).length ) {
					return;
				}
				isDown = true;
				moved  = false;
				startX = e.pageX;
				startScroll = trackEl.scrollLeft;
				$track.addClass( 'is-dragging' );
			} );

			$( document ).on( 'mousemove.wspCar', function( e ) {
				if ( ! isDown ) {
					return;
				}
				var dx = e.pageX - startX;
				if ( Math.abs( dx ) > 4 ) {
					moved = true;
				}
				trackEl.scrollLeft = startScroll - dx;
			} );

			$( document ).on( 'mouseup.wspCar', function() {
				if ( ! isDown ) {
					return;
				}
				isDown = false;
				$track.removeClass( 'is-dragging' );
			} );

			$track.on( 'click', 'a', function( e ) {
				if ( moved ) {
					e.preventDefault();
					moved = false;
				}
			} );

			var scrollTick = null;
			$track.on( 'scroll', function() {
				window.clearTimeout( scrollTick );
				scrollTick = window.setTimeout( syncControls, 60 );
			} );

			if ( 'ResizeObserver' in window ) {
				var ro = new ResizeObserver( syncControls );
				ro.observe( trackEl );
			} else {
				$( window ).on( 'resize', syncControls );
			}

			function stopAutoplay() {
				if ( timer ) {
					window.clearInterval( timer );
					timer = null;
				}
			}

			function startAutoplay() {
				stopAutoplay();
				if ( ! autoplayOn ) {
					return;
				}
				timer = window.setInterval( function() {
					scrollToIndex( getCurrentIndex() + 1 );
				}, autoplayMs );
			}

			if ( autoplayOn ) {
				$section.on( 'mouseenter touchstart focusin', stopAutoplay );
				$section.on( 'mouseleave touchend focusout', startAutoplay );
				startAutoplay();
			}

			syncControls();
		} );
	};

	/* ======================================================================
	   Quick AJAX Add-to-Cart on Related / Upsell Cards
	   ====================================================================== */
	WspProductInstance.prototype.initQuickCards = function() {
		var self = this;

		self.$root.on( 'click', '.wsp-rel-quick-add', function( e ) {
			e.preventDefault();
			var $btn = $( this );
			var pid  = parseInt( $btn.attr( 'data-product-id' ), 10 ) || 0;
			if ( pid <= 0 || $btn.hasClass( 'is-loading' ) ) {
				return;
			}

			var $lbl = $btn.find( '.wsp-rel-atc-label' );
			var origText = $lbl.text();
			$btn.addClass( 'is-loading' ).prop( 'disabled', true );
			$lbl.text( self.i18n.adding || 'Adding...' );

			$( document.body ).trigger( 'adding_to_cart', [ $btn, { product_id: pid, quantity: 1 } ] );

			$.ajax( {
				url: resolveAjaxUrl(),
				type: 'POST',
				data: {
					action: 'wsp_add_to_cart',
					nonce: resolveNonce(),
					lang: resolveLang(),
					product_id: pid,
					quantity: 1
				},
				success: function( res ) {
					if ( res && res.success ) {
						var data = res.data || {};
						if ( data.fragments ) {
							applyCartFragments( data.fragments, data.cart_count, data.shipping_state );
							$( document.body ).trigger( 'added_to_cart', [ data.fragments, data.cart_hash || '', $btn ] );
						} else if ( data.shipping_state ) {
							refreshAllShippingBars( data.shipping_state );
						}
						openSideCartIfAllowed( self.$root );
						$btn.addClass( 'is-added' );
						$lbl.text( self.i18n.addedShort || 'Added!' );
						window.setTimeout( function() {
							$btn.removeClass( 'is-added' );
							$lbl.text( origText );
						}, 1800 );
					} else {
						$lbl.text( origText );
					}
				},
				error: function() {
					$lbl.text( origText );
				},
				complete: function() {
					$btn.removeClass( 'is-loading' ).prop( 'disabled', false );
				}
			} );
		} );
	};

	/* ======================================================================
	   Customer Photos & Videos Showcase + Unified Dual-Pane Media Lightbox
	   ====================================================================== */
	WspProductInstance.prototype.initCustomerMediaGallery = function() {
		var self = this;
		var $cmg = self.$root.find( '.wsp-cmg-section' );
		var $rlb = self.$root.find( '.wsp-rev-lightbox' );
		var activeFilter = 'all';
		var rlbItems = [];
		var rlbIndex = 0;

		function buildStarsHtml( rating ) {
			var r   = Math.max( 0, Math.min( 5, Number( rating ) || 0 ) );
			var pct = Math.round( ( r / 5 ) * 100 );
			var svg = '<svg class="wsp-star-svg" width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
			var five = svg + svg + svg + svg + svg;
			return '<span class="wsp-stars"><span class="wsp-stars-bg">' + five + '</span><span class="wsp-stars-fill" style="width:' + pct + '%;">' + five + '</span></span>';
		}

		function renderRlbSlide( idx ) {
			if ( ! rlbItems.length || ! $rlb.length ) {
				return;
			}
			rlbIndex = ( idx + rlbItems.length ) % rlbItems.length;
			var item = rlbItems[ rlbIndex ] || {};
			var $slot = $rlb.find( '.wsp-rlb-media-slot' );

			$slot.find( 'video' ).each( function() {
				this.pause();
			} );
			$slot.empty();

			if ( 'video' === item.type ) {
				var $vid = $( '<video controls autoplay playsinline></video>' );
				$vid.attr( 'src', item.full || item.url || '' );
				$slot.append( $vid );
			} else {
				var $img = $( '<img />' );
				$img.attr( 'src', item.full || item.url || item.thumb || '' );
				$img.attr( 'alt', item.alt || item.author || '' );
				$slot.append( $img );
			}

			$rlb.find( '.wsp-rlb-counter' ).text( ( rlbIndex + 1 ) + ' / ' + rlbItems.length );
			$rlb.find( '.wsp-rlb-nav' ).toggle( rlbItems.length > 1 );

			var $av = $rlb.find( '.wsp-rlb-avatar' );
			if ( item.avatar ) {
				$av.attr( 'src', item.avatar ).attr( 'alt', item.author || '' ).removeAttr( 'hidden' );
			} else {
				$av.attr( 'hidden', 'hidden' );
			}

			$rlb.find( '.wsp-rlb-author' ).text( item.author || '' );
			if ( item.verified ) {
				$rlb.find( '.wsp-rlb-verified' ).removeAttr( 'hidden' );
			} else {
				$rlb.find( '.wsp-rlb-verified' ).attr( 'hidden', 'hidden' );
			}

			if ( Number( item.rating ) > 0 ) {
				$rlb.find( '.wsp-rlb-stars' ).html( buildStarsHtml( item.rating ) ).show();
			} else {
				$rlb.find( '.wsp-rlb-stars' ).empty().hide();
			}

			$rlb.find( '.wsp-rlb-date' ).text( item.date || '' );
			$rlb.find( '.wsp-rlb-excerpt' ).text( item.excerpt || '' );
		}

		function openMediaLightbox( items, startIdx ) {
			if ( ! items.length || ! $rlb.length ) {
				return;
			}
			rlbItems = items;
			renderRlbSlide( startIdx || 0 );
			$rlb.removeAttr( 'hidden' );
		}

		function parseAllMediaFromSection() {
			var all = [];
			if ( $cmg.length ) {
				$cmg.find( '.wsp-cmg-tile' ).each( function() {
					var obj = parseJsonAttr( $( this ), 'data-media-json' );
					if ( obj && obj.url ) {
						all.push( obj );
					}
				} );
			}
			return all;
		}

		function updateCmgCountsAndVisibility() {
			if ( ! $cmg.length ) {
				return;
			}
			var $tiles     = $cmg.find( '.wsp-cmg-tile' );
			var total      = $tiles.length;
			var photoCount = $tiles.filter( '[data-media-type="image"]' ).length;
			var videoCount = $tiles.filter( '[data-media-type="video"]' ).length;

			$cmg.find( '.wsp-cmg-count-pill' ).text( String( total ) );
			$cmg.find( '[data-count-type="all"]' ).text( String( total ) );
			$cmg.find( '[data-count-type="image"]' ).text( String( photoCount ) );
			$cmg.find( '[data-count-type="video"]' ).text( String( videoCount ) );

			if ( photoCount > 0 && videoCount > 0 ) {
				$cmg.find( '.wsp-cmg-filters' ).removeAttr( 'hidden' );
			} else {
				$cmg.find( '.wsp-cmg-filters' ).attr( 'hidden', 'hidden' );
				activeFilter = 'all';
				$cmg.find( '.wsp-cmg-filter' ).removeClass( 'is-active' ).filter( '[data-filter="all"]' ).addClass( 'is-active' );
			}

			$cmg.find( '.wsp-cmg-nav-btns' ).toggle( total > 1 );
			if ( total > 0 ) {
				$cmg.removeClass( 'is-empty' ).removeAttr( 'hidden' );
				$cmg.find( '.wsp-cmg-track' ).removeAttr( 'hidden' );
				$cmg.find( '.wsp-cmg-editor-placeholder' ).attr( 'hidden', 'hidden' );
			}
		}

		self.prependCustomerMediaItems = function( items ) {
			if ( ! $cmg.length || ! Array.isArray( items ) || ! items.length ) {
				return;
			}
			var $track = $cmg.find( '.wsp-cmg-track' );
			for ( var i = items.length - 1; i >= 0; i-- ) {
				var item = items[ i ];
				if ( ! item || ! item.url ) {
					continue;
				}
				var isVideo = 'video' === item.type;
				var $btn = $( '<button type="button" class="wsp-cmg-tile"></button>' )
					.addClass( isVideo ? 'is-video' : 'is-image' )
					.attr( 'data-media-id', String( item.id || '' ) )
					.attr( 'data-media-type', isVideo ? 'video' : 'image' )
					.attr( 'data-media-json', JSON.stringify( item ) );

				var $box = $( '<span class="wsp-cmg-media-box"></span>' );
				if ( isVideo ) {
					var $vid = $( '<video class="wsp-cmg-video-thumb" muted playsinline preload="metadata"></video>' )
						.attr( 'src', item.url + '#t=0.1' );
					var $pill = $( '<span class="wsp-cmg-video-pill"><svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"></polygon></svg><span></span></span>' );
					$pill.find( 'span' ).text( self.i18n.videoLabel || 'Video' );
					var $play = $( '<span class="wsp-cmg-play-circle" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><polygon points="7 4 21 12 7 20 7 4"></polygon></svg></span>' );
					$box.append( $vid, $pill, $play );
				} else {
					var $img = $( '<img class="wsp-cmg-img-thumb" loading="lazy" />' )
						.attr( 'src', item.thumb || item.url )
						.attr( 'alt', item.alt || item.author || '' );
					$box.append( $img );
				}

				var $overlay = $( '<span class="wsp-cmg-tile-overlay"></span>' );
				$overlay.append( $( '<span class="wsp-cmg-tile-author"></span>' ).text( item.author || '' ) );
				if ( Number( item.rating ) > 0 ) {
					$overlay.append( $( '<span class="wsp-cmg-tile-star"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg> </span>' ).append( document.createTextNode( String( Math.round( Number( item.rating ) ) ) ) ) );
				}
				$box.append( $overlay );
				$btn.append( $box );
				$track.prepend( $btn );
			}
			updateCmgCountsAndVisibility();
		};

		// Filter pills (All / Photos / Videos)
		if ( $cmg.length ) {
			$cmg.on( 'click', '.wsp-cmg-filter', function() {
				var filter = $( this ).attr( 'data-filter' ) || 'all';
				activeFilter = filter;
				$cmg.find( '.wsp-cmg-filter' ).removeClass( 'is-active' );
				$( this ).addClass( 'is-active' );
				$cmg.find( '.wsp-cmg-tile' ).each( function() {
					var tType = $( this ).attr( 'data-media-type' );
					var show  = ( 'all' === filter || tType === filter );
					$( this ).toggle( show );
				} );
			} );

			$cmg.on( 'click', '.wsp-cmg-prev, .wsp-cmg-next', function() {
				var trackEl = $cmg.find( '.wsp-cmg-track' )[0];
				if ( ! trackEl ) {
					return;
				}
				var dir  = $( this ).hasClass( 'wsp-cmg-next' ) ? 1 : -1;
				var step = Math.max( 220, trackEl.clientWidth * 0.72 );
				trackEl.scrollBy( {
					left: dir * step * ( self.isRtl ? -1 : 1 ),
					behavior: 'smooth'
				} );
			} );

			$cmg.on( 'click', '.wsp-cmg-tile', function() {
				var $clicked = $( this );
				var clickedId = String( $clicked.attr( 'data-media-id' ) || '' );
				var list = [];
				var startIdx = 0;

				$cmg.find( '.wsp-cmg-tile:visible' ).each( function() {
					var obj = parseJsonAttr( $( this ), 'data-media-json' );
					if ( obj && obj.url ) {
						if ( String( obj.id ) === clickedId && this === $clicked[0] ) {
							startIdx = list.length;
						}
						list.push( obj );
					}
				} );
				openMediaLightbox( list, startIdx );
			} );
		}

		// Click any thumbnail inside a review card
		self.$root.on( 'click', '.wsp-rc-media-btn', function() {
			var $btn = $( this );
			var clickedObj = parseJsonAttr( $btn, 'data-media-json' );
			if ( ! clickedObj || ! clickedObj.url ) {
				return;
			}
			var allMedia = parseAllMediaFromSection();
			if ( ! allMedia.length ) {
				$btn.closest( '.wsp-review-card-media' ).find( '.wsp-rc-media-btn' ).each( function() {
					var obj = parseJsonAttr( $( this ), 'data-media-json' );
					if ( obj && obj.url ) {
						allMedia.push( obj );
					}
				} );
			}
			var startIdx = 0;
			for ( var i = 0; i < allMedia.length; i++ ) {
				if ( String( allMedia[ i ].id ) === String( clickedObj.id ) ) {
					startIdx = i;
					break;
				}
			}
			openMediaLightbox( allMedia, startIdx );
		} );

		// "Share Photo / Video" CTA opens Reviews tab & expands review form
		self.$root.on( 'click', '[data-wsp-open-review-form]', function( e ) {
			e.preventDefault();
			var $revTab = self.$root.find( '.wsp-tab-item[data-tab="reviews"]' );
			if ( ! $revTab.length ) {
				return;
			}
			if ( self.$root.find( '.wsp-tabs-section' ).hasClass( 'wsp-tabs-mode-accordion' ) && ! $revTab.hasClass( 'is-open' ) ) {
				$revTab.find( '.wsp-accordion-trigger' ).first().trigger( 'click' );
			} else {
				self.activateTab( 'reviews' );
			}
			var $drawer = self.$root.find( '.wsp-review-drawer' );
			var $toggle = self.$root.find( '.wsp-write-review-toggle' );
			if ( $drawer.length && $drawer.is( '[hidden]' ) ) {
				$drawer.removeAttr( 'hidden' );
				if ( $toggle.length ) {
					$toggle.attr( 'aria-expanded', 'true' );
					$toggle.find( 'span' ).text( self.i18n.hideReviewForm || 'Close Review Form' );
				}
			}
			var $scrollTarget = $drawer.length ? $drawer : $revTab;
			$( 'html, body' ).animate( { scrollTop: Math.max( 0, $scrollTarget.offset().top - 50 ) }, 450, function() {
				$drawer.find( 'textarea[name="comment"]' ).trigger( 'focus' );
			} );
		} );

		// Lightbox navigation
		if ( $rlb.length ) {
			$rlb.on( 'click', '.wsp-rlb-prev', function() {
				renderRlbSlide( rlbIndex - 1 );
			} );
			$rlb.on( 'click', '.wsp-rlb-next', function() {
				renderRlbSlide( rlbIndex + 1 );
			} );
			$( document ).on( 'keydown.wspRlb', function( e ) {
				if ( ! self.$root.find( '.wsp-rev-lightbox:not([hidden])' ).length ) {
					return;
				}
				if ( 'ArrowLeft' === e.key ) {
					renderRlbSlide( rlbIndex + ( self.isRtl ? 1 : -1 ) );
				} else if ( 'ArrowRight' === e.key ) {
					renderRlbSlide( rlbIndex + ( self.isRtl ? -1 : 1 ) );
				}
			} );
		}
	};

	/* ======================================================================
	   Self-Built Interactive SVG Star Picker + Emoji + Media + AJAX Reviews
	   ====================================================================== */
	WspProductInstance.prototype.initReviewForm = function() {
		var self = this;
		var $form = self.$root.find( '.wsp-review-form' );
		if ( ! $form.length ) {
			return;
		}
		var $picker   = $form.find( '.wsp-star-picker' );
		var $input    = $form.find( '.wsp-rating-input' );
		var $stars    = $picker.find( '.wsp-star-pick-btn' );
		var $feedback = self.$root.find( '.wsp-review-feedback' );
		var $submit   = $form.find( '.wsp-review-submit-btn' );
		var $submitTx = $submit.find( '.wsp-btn-text' );
		var $commentField = $form.find( 'textarea[name="comment"]' );
		var $dropzone = $form.find( '.wsp-media-dropzone' );
		var $fileIn   = $form.find( '.wsp-media-file-input' );
		var $previews = $form.find( '.wsp-media-upload-previews' );
		var current   = 0;
		var selectedFiles = [];

		function paint( upto, cls ) {
			$stars.each( function() {
				var r = Number( $( this ).attr( 'data-rating' ) || 0 );
				$( this ).toggleClass( cls, r <= upto );
			} );
		}

		function showReviewFeedback( msg, isError ) {
			if ( ! $feedback.length ) {
				return;
			}
			$feedback
				.removeClass( 'is-success is-error' )
				.addClass( isError ? 'is-error' : 'is-success' )
				.text( msg )
				.removeAttr( 'hidden' );
		}

		// Emoji quick-picker insertion at cursor
		$form.on( 'click', '.wsp-emoji-more-toggle', function() {
			var $grid = $form.find( '.wsp-emoji-more-grid' );
			var isHidden = $grid.is( '[hidden]' );
			if ( isHidden ) {
				$grid.removeAttr( 'hidden' );
				$( this ).attr( 'aria-expanded', 'true' ).text( '−' );
			} else {
				$grid.attr( 'hidden', 'hidden' );
				$( this ).attr( 'aria-expanded', 'false' ).text( '+' );
			}
		} );

		$form.on( 'click', '.wsp-emoji-btn', function() {
			var emoji = $( this ).attr( 'data-emoji' ) || $( this ).text();
			var el = $commentField[0];
			if ( ! el || ! emoji ) {
				return;
			}
			var val   = el.value || '';
			var start = typeof el.selectionStart === 'number' ? el.selectionStart : val.length;
			var end   = typeof el.selectionEnd === 'number' ? el.selectionEnd : val.length;
			el.value  = val.slice( 0, start ) + emoji + val.slice( end );
			var caret = start + emoji.length;
			el.focus();
			if ( typeof el.setSelectionRange === 'function' ) {
				el.setSelectionRange( caret, caret );
			}
		} );

		// Media attachment preview management
		function renderUploadPreviews() {
			if ( ! $previews.length ) {
				return;
			}
			$previews.find( 'img, video' ).each( function() {
				var src = $( this ).attr( 'data-obj-url' );
				if ( src && window.URL && window.URL.revokeObjectURL ) {
					window.URL.revokeObjectURL( src );
				}
			} );
			$previews.empty();

			if ( ! selectedFiles.length ) {
				$previews.attr( 'hidden', 'hidden' );
				return;
			}
			$previews.removeAttr( 'hidden' );

			selectedFiles.forEach( function( file, idx ) {
				var isVideo = 0 === ( file.type || '' ).indexOf( 'video/' ) || /\.(mp4|m4v|webm|mov)$/i.test( file.name );
				var objUrl  = window.URL ? window.URL.createObjectURL( file ) : '';
				var $thumb  = $( '<div class="wsp-mup-item"></div>' );

				if ( isVideo ) {
					var $vid = $( '<video muted playsinline preload="metadata"></video>' ).attr( 'src', objUrl ).attr( 'data-obj-url', objUrl );
					$thumb.append( $vid );
					$thumb.append( '<span class="wsp-mup-vbadge" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"></polygon></svg></span>' );
				} else {
					var $img = $( '<img />' ).attr( 'src', objUrl ).attr( 'data-obj-url', objUrl ).attr( 'alt', file.name );
					$thumb.append( $img );
				}

				var $rm = $( '<button type="button" class="wsp-mup-remove" aria-label="Remove">&times;</button>' ).attr( 'data-index', String( idx ) );
				$thumb.append( $rm );
				$previews.append( $thumb );
			} );
		}

		function formatBytesShort( bytes ) {
			var b = Number( bytes ) || 0;
			if ( b >= 1048576 ) {
				return ( Math.round( ( b / 1048576 ) * 10 ) / 10 ) + ' MB';
			}
			return Math.max( 1, Math.round( b / 1024 ) ) + ' KB';
		}

		function buildAsciiFilename( origName, index, fallbackExt ) {
			var nameStr = String( origName || '' );
			var dotPos  = nameStr.lastIndexOf( '.' );
			var rawExt  = dotPos > 0 ? nameStr.slice( dotPos + 1 ).toLowerCase().replace( /[^a-z0-9]/g, '' ) : '';
			var ext     = rawExt || fallbackExt || 'jpg';
			return 'review-media-' + ( index + 1 ) + '.' + ext;
		}

		function compressReviewImageFile( file, index ) {
			return new Promise( function( resolve ) {
				var fname   = String( file.name || '' );
				var ftype   = String( file.type || '' ).toLowerCase();
				var isVideo = ( 0 === ftype.indexOf( 'video/' ) ) || /\.(mp4|m4v|webm|mov|qt)$/i.test( fname );
				if ( isVideo ) {
					resolve( { file: file, name: buildAsciiFilename( fname, index, 'mp4' ) } );
					return;
				}
				var isGif = ( 'image/gif' === ftype ) || /\.gif$/i.test( fname );
				if ( isGif && file.size <= 2 * 1024 * 1024 ) {
					resolve( { file: file, name: buildAsciiFilename( fname, index, 'gif' ) } );
					return;
				}
				// Small already-compressed JPEG/WebP under 350KB does not require re-encoding unless it's non-JPEG/HEIC.
				if ( ( 'image/jpeg' === ftype || 'image/webp' === ftype ) && file.size <= 350 * 1024 ) {
					resolve( { file: file, name: buildAsciiFilename( fname, index, 'image/webp' === ftype ? 'webp' : 'jpg' ) } );
					return;
				}

				if ( ! document.createElement ) {
					resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
					return;
				}

				var finishWithSource = function( srcObj, width, height, cleanupFn ) {
					try {
						var maxEdge = 1600;
						var targetW = width;
						var targetH = height;
						if ( targetW > maxEdge || targetH > maxEdge ) {
							if ( targetW >= targetH ) {
								targetH = Math.max( 1, Math.round( ( targetH * maxEdge ) / targetW ) );
								targetW = maxEdge;
							} else {
								targetW = Math.max( 1, Math.round( ( targetW * maxEdge ) / targetH ) );
								targetH = maxEdge;
							}
						}

						var canvas = document.createElement( 'canvas' );
						canvas.width  = targetW;
						canvas.height = targetH;
						var ctx = canvas.getContext && canvas.getContext( '2d' );
						if ( ! ctx ) {
							if ( cleanupFn ) { cleanupFn(); }
							resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
							return;
						}
						ctx.fillStyle = '#ffffff';
						ctx.fillRect( 0, 0, targetW, targetH );
						ctx.drawImage( srcObj, 0, 0, targetW, targetH );

						if ( canvas.toBlob ) {
							canvas.toBlob( function( blob ) {
								if ( cleanupFn ) { cleanupFn(); }
								if ( blob && blob.size > 0 && ( blob.size < file.size || file.size > 400 * 1024 || width > maxEdge || height > maxEdge || /\.(heic|heif|bmp|png|webp)$/i.test( fname ) ) ) {
									resolve( { file: blob, name: 'review-photo-' + ( index + 1 ) + '.jpg' } );
								} else {
									resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
								}
							}, 'image/jpeg', 0.84 );
						} else {
							if ( cleanupFn ) { cleanupFn(); }
							resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
						}
					} catch ( err ) {
						if ( cleanupFn ) { cleanupFn(); }
						resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
					}
				};

				if ( typeof window.createImageBitmap === 'function' ) {
					window.createImageBitmap( file ).then( function( bmp ) {
						finishWithSource( bmp, bmp.width, bmp.height, function() {
							if ( bmp && typeof bmp.close === 'function' ) {
								bmp.close();
							}
						} );
					} ).catch( function() {
						resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
					} );
					return;
				}

				if ( ! window.URL || ! window.URL.createObjectURL ) {
					resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
					return;
				}

				var objUrl = window.URL.createObjectURL( file );
				var imgEl  = new Image();
				imgEl.onload = function() {
					finishWithSource( imgEl, imgEl.naturalWidth || imgEl.width, imgEl.naturalHeight || imgEl.height, function() {
						window.URL.revokeObjectURL( objUrl );
					} );
				};
				imgEl.onerror = function() {
					window.URL.revokeObjectURL( objUrl );
					resolve( { file: file, name: buildAsciiFilename( fname, index, 'jpg' ) } );
				};
				imgEl.src = objUrl;
			} );
		}

		function addSelectedFiles( fileList ) {
			if ( ! fileList || ! fileList.length ) {
				return;
			}
			var allowedExt     = /\.(jpe?g|png|gif|webp|heic|heif|bmp|mp4|m4v|webm|mov|qt)$/i;
			var srvMaxUpload   = ( window.wspFrontendData && Number( window.wspFrontendData.maxUploadBytes ) ) || 0;
			for ( var i = 0; i < fileList.length; i++ ) {
				if ( selectedFiles.length >= 6 ) {
					showReviewFeedback( self.i18n.mediaTooMany || 'You can attach up to 6 photos or videos per review.', true );
					break;
				}
				var f = fileList[ i ];
				var isImg = 0 === ( f.type || '' ).indexOf( 'image/' );
				var isVid = 0 === ( f.type || '' ).indexOf( 'video/' ) || /\.(mp4|m4v|webm|mov|qt)$/i.test( f.name || '' );
				if ( ! isImg && ! isVid && ! allowedExt.test( f.name || '' ) ) {
					showReviewFeedback( self.i18n.mediaInvalidType || 'Only JPG, PNG, WebP, GIF images and MP4, WebM, MOV videos are supported.', true );
					continue;
				}
				if ( isVid ) {
					var maxVidBytes = 25 * 1024 * 1024;
					if ( srvMaxUpload > 0 && srvMaxUpload < maxVidBytes ) {
						maxVidBytes = srvMaxUpload;
					}
					if ( f.size > maxVidBytes ) {
						var vidMsg = srvMaxUpload > 0 && srvMaxUpload < 25 * 1024 * 1024
							? ( self.i18n.mediaServerLimitTpl || 'The selected file exceeds the server upload limit (%s).' ).replace( '%s', formatBytesShort( srvMaxUpload ) )
							: ( self.i18n.mediaTooLarge || 'One of the selected files exceeds the maximum size.' );
						showReviewFeedback( vidMsg, true );
						continue;
					}
				} else if ( f.size > 30 * 1024 * 1024 ) {
					showReviewFeedback( self.i18n.mediaTooLarge || 'One of the selected files exceeds the maximum size.', true );
					continue;
				}
				selectedFiles.push( f );
			}
			renderUploadPreviews();
		}

		if ( $dropzone.length && $fileIn.length ) {
			$fileIn.on( 'change', function() {
				var picked = this.files ? Array.prototype.slice.call( this.files ) : [];
				this.value = '';
				addSelectedFiles( picked );
			} );

			$dropzone.on( 'keydown', function( e ) {
				if ( e.key === 'Enter' || e.key === ' ' ) {
					e.preventDefault();
					$fileIn.trigger( 'click' );
				}
			} );

			$dropzone.on( 'dragover dragenter', function( e ) {
				e.preventDefault();
				e.stopPropagation();
				$dropzone.addClass( 'is-dragover' );
			} );

			$dropzone.on( 'dragleave dragend', function( e ) {
				e.preventDefault();
				e.stopPropagation();
				$dropzone.removeClass( 'is-dragover' );
			} );

			$dropzone.on( 'drop', function( e ) {
				e.preventDefault();
				e.stopPropagation();
				$dropzone.removeClass( 'is-dragover' );
				var dt = e.originalEvent && e.originalEvent.dataTransfer;
				if ( dt && dt.files ) {
					addSelectedFiles( dt.files );
				}
			} );

			$previews.on( 'click', '.wsp-mup-remove', function() {
				var idx = parseInt( $( this ).attr( 'data-index' ), 10 );
				if ( ! isNaN( idx ) && idx >= 0 && idx < selectedFiles.length ) {
					selectedFiles.splice( idx, 1 );
					renderUploadPreviews();
				}
			} );
		}

		$stars.on( 'mouseenter', function() {
			paint( Number( $( this ).attr( 'data-rating' ) || 0 ), 'is-hover' );
		} );

		$picker.on( 'mouseleave', function() {
			paint( 0, 'is-hover' );
		} );

		$stars.on( 'click', function() {
			current = Number( $( this ).attr( 'data-rating' ) || 0 );
			$input.val( current );
			paint( current, 'is-active' );
		} );

		$form.on( 'submit', function( e ) {
			e.preventDefault();
			e.stopPropagation();

			if ( $submit.hasClass( 'is-loading' ) ) {
				return;
			}

			var ratingRequired = '1' === $form.attr( 'data-rating-required' );
			if ( $input.length && ratingRequired && ! $input.val() ) {
				showReviewFeedback( self.i18n.selectRating || 'Please choose a star rating before submitting.', true );
				return;
			}

			if ( $commentField.length && ! $.trim( $commentField.val() ) ) {
				showReviewFeedback( self.i18n.enterReviewText || 'Please write your review text.', true );
				$commentField.trigger( 'focus' );
				return;
			}

			var $authorField = $form.find( 'input[name="author"]' );
			if ( $authorField.length && $authorField.prop( 'required' ) && ! $.trim( $authorField.val() ) ) {
				showReviewFeedback( self.i18n.enterReviewerName || 'Please enter your name.', true );
				$authorField.trigger( 'focus' );
				return;
			}

			var $emailField = $form.find( 'input[name="email"]' );
			if ( $emailField.length ) {
				var emailVal = $.trim( $emailField.val() );
				if ( ( $emailField.prop( 'required' ) && ! emailVal ) || ( emailVal && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( emailVal ) ) ) {
					showReviewFeedback( self.i18n.enterReviewerEmail || 'Please enter a valid email address.', true );
					$emailField.trigger( 'focus' );
					return;
				}
			}

			var origSubmitText = $submitTx.text();
			$submit.addClass( 'is-loading' ).prop( 'disabled', true );
			$submitTx.text( self.i18n.submittingReview || 'Submitting...' );
			if ( $feedback.length ) {
				$feedback.attr( 'hidden', 'hidden' );
			}

			var restoreSubmitBtn = function() {
				$submit.removeClass( 'is-loading' ).prop( 'disabled', false );
				$submitTx.text( origSubmitText );
			};

			var handleReviewResponse = function( res ) {
				if ( res && res.success ) {
					var data = res.data || {};
					var okMsg = data.message || self.i18n.reviewPublished || 'Thank you! Your review has been published.';
					if ( data.warning_message ) {
						okMsg += ' (' + data.warning_message + ')';
					}
					showReviewFeedback( okMsg, false );

					$commentField.val( '' );
					selectedFiles = [];
					renderUploadPreviews();

					if ( $input.length ) {
						current = 0;
						$input.val( '' );
						paint( 0, 'is-active' );
					}

					if ( data.approved ) {
						if ( data.review_html ) {
							var $list = self.$root.find( '.wsp-reviews-list' );
							if ( $list.length ) {
								$list.removeAttr( 'hidden' ).prepend( data.review_html );
							}
						}
						if ( typeof data.review_count !== 'undefined' ) {
							self.$root.find( '.wsp-tab-btn[data-tab="reviews"] .wsp-tab-count, .wsp-accordion-trigger[data-tab="reviews"] .wsp-tab-count, .wsp-tab-item[data-tab="reviews"] .wsp-stacked-heading .wsp-tab-count' ).text( String( data.review_count ) );
						}
						if ( data.average_rating ) {
							self.$root.find( '.wsp-rev-score-num' ).text( data.average_rating );
						}
						if ( data.rating_bars_html ) {
							self.$root.find( '.wsp-rev-bars-compact' ).html( data.rating_bars_html ).removeAttr( 'hidden' );
						}
						if ( data.stars_html ) {
							self.$root.find( '.wsp-rev-stars-wrap' ).html( data.stars_html );
							var $hdrLink = self.$root.find( '.wsp-rating-link' );
							if ( $hdrLink.length ) {
								$hdrLink.find( '.wsp-stars' ).first().replaceWith( data.stars_html );
								if ( data.average_rating ) {
									if ( $hdrLink.find( '.wsp-rating-avg' ).length ) {
										$hdrLink.find( '.wsp-rating-avg' ).text( data.average_rating );
									} else {
										$hdrLink.find( '.wsp-stars' ).first().after( ' <span class="wsp-rating-avg">' + escapeHtml( data.average_rating ) + '</span>' );
									}
								}
								if ( data.short_count_label ) {
									$hdrLink.find( '.wsp-rating-count' ).text( data.short_count_label );
								}
							}
						}
						if ( data.count_label ) {
							self.$root.find( '.wsp-rev-score-count' ).text( data.count_label );
						}
						if ( Array.isArray( data.new_media_items ) && data.new_media_items.length && typeof self.prependCustomerMediaItems === 'function' ) {
							self.prependCustomerMediaItems( data.new_media_items );
						}
					}
				} else {
					var err = ( res && res.data && res.data.message ) ? res.data.message : ( self.i18n.errorGeneric || 'Unable to save your review. Please try again.' );
					showReviewFeedback( err, true );
				}
			};

			Promise.all( selectedFiles.map( function( file, idx ) {
				return compressReviewImageFile( file, idx );
			} ) ).then( function( preparedFiles ) {
				var srvPostMax   = ( window.wspFrontendData && Number( window.wspFrontendData.maxPostBytes ) ) || 0;
				var srvUploadMax = ( window.wspFrontendData && Number( window.wspFrontendData.maxUploadBytes ) ) || 0;
				var totalBytes   = 0;

				for ( var cIdx = 0; cIdx < preparedFiles.length; cIdx++ ) {
					var fSize = ( preparedFiles[ cIdx ] && preparedFiles[ cIdx ].file && preparedFiles[ cIdx ].file.size ) || 0;
					totalBytes += fSize;
					if ( srvUploadMax > 0 && fSize > srvUploadMax ) {
						restoreSubmitBtn();
						showReviewFeedback(
							( self.i18n.mediaServerLimitTpl || 'The selected file exceeds the server upload limit (%s).' ).replace( '%s', formatBytesShort( srvUploadMax ) ),
							true
						);
						return;
					}
				}

				if ( srvPostMax > 0 && preparedFiles.length > 0 && totalBytes > Math.max( 0, srvPostMax - 32768 ) ) {
					restoreSubmitBtn();
					showReviewFeedback(
						( self.i18n.mediaServerLimitTpl || 'The selected file exceeds the server upload limit (%s).' ).replace( '%s', formatBytesShort( srvPostMax ) ),
						true
					);
					return;
				}

				var fd = new FormData( $form[0] );
				fd.delete( 'wsp_review_media[]' );
				fd.delete( 'wsp_review_media' );
				for ( var fIdx = 0; fIdx < preparedFiles.length; fIdx++ ) {
					var item = preparedFiles[ fIdx ];
					if ( item && item.file ) {
						fd.append( 'wsp_review_media[]', item.file, item.name );
					}
				}
				fd.append( 'action', 'wsp_submit_review' );
				var rvNonce = resolveNonce();
				if ( rvNonce ) {
					fd.set( 'wsp_review_nonce', rvNonce );
				}
				var lang = resolveLang();
				if ( lang ) {
					fd.append( 'lang', lang );
				}

				$.ajax( {
					url: resolveAjaxUrl(),
					type: 'POST',
					data: fd,
					processData: false,
					contentType: false,
					timeout: 120000,
					success: function( res ) {
						handleReviewResponse( res );
					},
					error: function( xhr ) {
						// Recover valid JSON if a third-party plugin emitted stray PHP notices before/after JSON.
						var rawText = ( xhr && typeof xhr.responseText === 'string' ) ? xhr.responseText : '';
						var jsonPos = rawText.indexOf( '{"success":' );
						if ( jsonPos >= 0 ) {
							var lastBrace = rawText.lastIndexOf( '}' );
							if ( lastBrace > jsonPos ) {
								try {
									var recovered = JSON.parse( rawText.slice( jsonPos, lastBrace + 1 ) );
									handleReviewResponse( recovered );
									return;
								} catch ( parseErr ) {
									// Fall through to structured error reporting.
								}
							}
						}

						if ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) {
							showReviewFeedback( xhr.responseJSON.data.message, true );
							return;
						}

						if ( xhr && ( 413 === xhr.status || ( 400 === xhr.status && ( '0' === $.trim( rawText ) || '-1' === $.trim( rawText ) ) && preparedFiles.length > 0 ) ) ) {
							var lim = srvUploadMax || srvPostMax || ( 2 * 1024 * 1024 );
							showReviewFeedback(
								( self.i18n.mediaServerLimitTpl || 'The selected file exceeds the server upload limit (%s).' ).replace( '%s', formatBytesShort( lim ) ),
								true
							);
							return;
						}

						showReviewFeedback( self.i18n.errorGeneric || 'Network error. Please try again.', true );
					},
					complete: function() {
						restoreSubmitBtn();
					}
				} );
			} ).catch( function() {
				restoreSubmitBtn();
				showReviewFeedback( self.i18n.errorGeneric || 'Network error. Please try again.', true );
			} );
		} );
	};

	/* ======================================================================
	   Click-to-Copy Smart Coupon Promo Chip
	   ====================================================================== */
	$( document ).on( 'click.wspCouponCopy', '.wsp-coupon-chip[data-code]', function( e ) {
		e.preventDefault();
		var $chip = $( this );
		var code  = String( $chip.attr( 'data-code' ) || '' ).trim();
		if ( ! code ) {
			return;
		}

		var done = function() {
			var $label = $chip.find( '.wsp-coupon-chip-code' );
			var i18n   = ( window.wspFrontendData && window.wspFrontendData.i18n ) ? window.wspFrontendData.i18n : {};
			var orig   = $label.data( 'origCode' );
			if ( typeof orig === 'undefined' ) {
				orig = $label.text();
				$label.data( 'origCode', orig );
			}
			$chip.addClass( 'is-copied' );
			$label.text( i18n.couponCopied || 'Copied!' );
			window.clearTimeout( $chip.data( 'wspCopyTimer' ) );
			$chip.data( 'wspCopyTimer', window.setTimeout( function() {
				$chip.removeClass( 'is-copied' );
				$label.text( orig );
			}, 1800 ) );
		};

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( code ).then( done, function() {
				done();
			} );
		} else {
			try {
				var ta = document.createElement( 'textarea' );
				ta.value = code;
				ta.style.position = 'fixed';
				ta.style.opacity  = '0';
				document.body.appendChild( ta );
				ta.select();
				document.execCommand( 'copy' );
				document.body.removeChild( ta );
			} catch ( err ) {
				// Ignore clipboard fallback exceptions.
			}
			done();
		}
	} );

	/* ======================================================================
	   Bootstrap All Instances (Full Builder + Synchronized Modular Blocks)
	   ====================================================================== */
	var wspScopeRegistry = {};
	var wspModularBootTimer = null;

	function bootModularScopes() {
		var scopes = {};
		$( '.wsp-modular-widget[data-wsp-product-scope]' ).each( function() {
			var $el = $( this );
			var sid = String( $el.attr( 'data-wsp-product-scope' ) || '' );
			if ( ! sid ) {
				return;
			}
			if ( ! scopes[ sid ] ) {
				scopes[ sid ] = [];
			}
			scopes[ sid ].push( this );
		} );

		$.each( scopes, function( sid, domList ) {
			var $scopeEls = $( domList );
			var needsBoot = false;
			$scopeEls.each( function() {
				if ( ! $( this ).data( 'wspScopeInit' ) ) {
					needsBoot = true;
				}
			} );
			if ( ! needsBoot ) {
				return;
			}

			var existing = wspScopeRegistry[ sid ];
			if ( existing ) {
				// Refresh element set & gallery payload when Elementor re-renders one widget in live preview.
				existing.$root       = $scopeEls;
				existing.data        = collectScopeGalleryData( $scopeEls );
				existing.activeImgs  = Array.isArray( existing.data.defaultGallery ) ? existing.data.defaultGallery.slice() : existing.activeImgs;

				var $newOnly = $scopeEls.filter( function() {
					return ! $( this ).data( 'wspScopeInit' );
				} );
				$newOnly.data( 'wspScopeInit', true );
				if ( $newOnly.length ) {
					var savedRoot = existing.$root;
					existing.$root = $newOnly;
					try { existing.initGallery(); } catch ( e1 ) {}
					try { existing.initShippingBar(); } catch ( e2 ) {}
					try { existing.initVariationForm(); } catch ( e3 ) {}
					try { existing.initQuantityStepper(); } catch ( e4 ) {}
					try { existing.initTabs(); } catch ( e5 ) {}
					try { existing.initDescriptionFold(); } catch ( e6 ) {}
					try { existing.initReviewDrawer(); } catch ( e7 ) {}
					try { existing.initCustomerMediaGallery(); } catch ( e8 ) {}
					try { existing.initModals(); } catch ( e9 ) {}
					try { existing.initAjaxCart(); } catch ( e10 ) {}
					try { existing.initStickyBar(); } catch ( e11 ) {}
					try { existing.initShare(); } catch ( e12 ) {}
					try { existing.initWishlist(); } catch ( e13 ) {}
					try { existing.initReviewForm(); } catch ( e14 ) {}
					try { existing.initCarousels(); } catch ( e15 ) {}
					try { existing.initQuickCards(); } catch ( e16 ) {}
					existing.$root = savedRoot;
				}
				return;
			}

			$scopeEls.data( 'wspScopeInit', true );
			wspScopeRegistry[ sid ] = new WspProductInstance( $scopeEls );
		} );
	}

	function bootScope( $container ) {
		$container.find( '.wsp-product-page' ).each( function() {
			var $el = $( this );
			if ( $el.data( 'wspInitialized' ) ) {
				return;
			}
			$el.data( 'wspInitialized', true );
			new WspProductInstance( $el );
		} );

		if ( $( '.wsp-modular-widget[data-wsp-product-scope]' ).length ) {
			bootModularScopes();
		}

		initGiftWrapping( $container );
	}

	if ( document.readyState !== 'loading' ) {
		bootScope( $( document ) );
	}

	$( function() {
		bootScope( $( document ) );
	} );

	$( window ).on( 'load', function() {
		bootScope( $( document ) );
		initGiftWrapping( $( document ) );
		initLoyaltyPortal();
		$( document.body ).trigger( 'init_variation_swatches' );
	} );

	$( document.body ).on( 'updated_wc_div', function() {
		initLoyaltyPortal();
	} );

	function updateLoyaltyEarnBadge( $scope, priceVal ) {
		if ( ! $scope || ! $scope.length || isNaN( priceVal ) || priceVal <= 0 ) {
			return;
		}
		var $pills = $scope.find( '.wsp-loyalty-earn-pill' );
		if ( ! $pills.length ) {
			$pills = $( '.wsp-loyalty-earn-pill' );
		}
		$pills.each( function() {
			var $pill = $( this );
			var ovr   = $pill.attr( 'data-override' );
			if ( ovr !== '' && typeof ovr !== 'undefined' ) {
				return;
			}
			var rate  = parseFloat( $pill.attr( 'data-rate' ) ) || 1;
			var step  = parseFloat( $pill.attr( 'data-step' ) ) || 1;
			var mult  = parseFloat( $pill.attr( 'data-mult' ) ) || 1;
			var rnd   = $pill.attr( 'data-rounding' ) || 'floor';
			var tpl   = $pill.attr( 'data-tpl' ) || 'Earn +%d Loyalty Points with this purchase';
			var raw   = ( priceVal / Math.max( 0.01, step ) ) * rate * mult;
			var pts   = Math.floor( raw );
			if ( 'ceil' === rnd ) {
				pts = Math.ceil( raw );
			} else if ( 'round' === rnd ) {
				pts = Math.round( raw );
			}
			pts = Math.max( 0, pts );
			$pill.find( '.wsp-loyalty-earn-text' ).text( tpl.replace( /\{points\}|%d/g, String( pts ) ) );
		} );
	}

	function syncStandaloneGiftToForms( $box ) {
		if ( ! $box || ! $box.length ) {
			return;
		}
		var isStandalone = '1' === String( $box.attr( 'data-wsp-gift-standalone' ) || '0' );
		var scopeId      = String( $box.attr( 'data-wsp-gift-scope' ) || '' );
		var $parentForm  = $box.closest( 'form.cart' );
		if ( ! isStandalone && $parentForm.length ) {
			return;
		}

		var enabled  = $box.find( '.wsp-gift-enable-cb' ).is( ':checked' ) ? '1' : '0';
		var boxId    = String( $box.find( '.wsp-gift-box-radio:checked' ).val() || $box.find( 'input[name="wsp_gift_box_id"]' ).val() || '' );
		var cardId   = String( $box.find( '.wsp-gift-card-radio:checked' ).val() || '' );
		var msg      = String( $box.find( '.wsp-gift-message-input' ).val() || '' );

		var $forms = $( 'form.cart' );
		if ( scopeId ) {
			var $scoped = $( '[data-product-id="' + scopeId + '"] form.cart' );
			if ( $scoped.length ) {
				$forms = $scoped;
			}
		}

		$forms.each( function() {
			var $f = $( this );
			if ( $f.find( $box ).length ) {
				return;
			}
			$f.find( '.wsp-gift-sync-input' ).remove();
			var fields = {
				wsp_gift_enabled: enabled,
				wsp_gift_box_id: boxId,
				wsp_gift_card_id: cardId,
				wsp_gift_message: msg
			};
			$.each( fields, function( k, v ) {
				$( '<input>', {
					type: 'hidden',
					'class': 'wsp-gift-sync-input',
					name: k,
					value: v
				} ).appendTo( $f );
			} );
		} );
	}

	function refreshGiftBoxSummary( $box ) {
		var enabled   = $box.find( '.wsp-gift-enable-cb' ).is( ':checked' );
		var $drawer   = $box.find( '.wsp-gift-drawer' );
		$box.toggleClass( 'is-active', enabled );
		if ( enabled ) {
			$drawer.removeAttr( 'hidden' );
		} else {
			$drawer.attr( 'hidden', 'hidden' );
		}

		var $selBox  = $box.find( '.wsp-gift-box-radio:checked' );
		var $selCard = $box.find( '.wsp-gift-card-radio:checked' );
		$box.find( '.wsp-gift-box-radio' ).each( function() {
			$( this ).closest( '.wsp-gift-card-option' ).toggleClass( 'is-selected', $( this ).is( ':checked' ) );
		} );
		$box.find( '.wsp-gift-card-radio' ).each( function() {
			$( this ).closest( '.wsp-gift-card-option' ).toggleClass( 'is-selected', $( this ).is( ':checked' ) );
		} );

		var bPrice = parseFloat( $selBox.attr( 'data-price' ) ) || 0;
		var cPrice = parseFloat( $selCard.attr( 'data-price' ) ) || 0;
		var total  = bPrice + cPrice;
		var freeTx = ( window.wspFrontendData && wspFrontendData.i18n && wspFrontendData.i18n.free ) ? wspFrontendData.i18n.free : 'Free';
		var totalHtml = total > 0 ? '+' + formatWcPrice( total ) : freeTx;
		$box.find( '.wsp-gift-summary-total' ).html( totalHtml );

		var $msgInput = $box.find( '.wsp-gift-message-input' );
		if ( $msgInput.length ) {
			var maxL = parseInt( $msgInput.attr( 'maxlength' ) || '250', 10 );
			$box.find( '.wsp-gift-char-count' ).text( String( $msgInput.val() || '' ).length + ' / ' + maxL );
		}

		syncStandaloneGiftToForms( $box );
	}

	function initGiftWrapping( $scope ) {
		var $boxes = ( $scope && $scope.length ) ? $scope.find( '.wsp-gift-wrap-box' ) : $( '.wsp-gift-wrap-box' );
		$boxes.each( function() {
			var $box = $( this );
			if ( ! $box.data( 'wspUserToggled' ) && '0' === String( $box.attr( 'data-default-expanded' ) || '' ) ) {
				var $cb = $box.find( '.wsp-gift-enable-cb' );
				if ( $cb.length && ! $cb.prop( 'defaultChecked' ) ) {
					$cb.prop( 'checked', false );
				}
			}
			if ( $box.data( 'wspGwBound' ) ) {
				refreshGiftBoxSummary( $box );
				return;
			}
			$box.data( 'wspGwBound', true );
			refreshGiftBoxSummary( $box );
		} );
	}

	$( document ).on( 'change', '.wsp-gift-enable-cb, .wsp-gift-box-radio, .wsp-gift-card-radio', function() {
		var $box = $( this ).closest( '.wsp-gift-wrap-box' );
		$box.data( 'wspUserToggled', true );
		refreshGiftBoxSummary( $box );
	} );
	$( document ).on( 'input', '.wsp-gift-message-input', function() {
		refreshGiftBoxSummary( $( this ).closest( '.wsp-gift-wrap-box' ) );
	} );

	function updateRedeemPreview( $portal ) {
		var $input   = $portal.find( '[data-wsp-redeem-input]' );
		var $preview = $portal.find( '[data-wsp-redeem-preview]' );
		if ( ! $input.length || ! $preview.length ) {
			return;
		}
		var pts  = Math.max( 0, parseInt( $input.val() || '0', 10 ) );
		var unit = Math.max( 1, parseFloat( $portal.attr( 'data-unit' ) ) || 100 );
		var uval = Math.max( 0, parseFloat( $portal.attr( 'data-uval' ) ) || 5 );
		var val  = ( pts / unit ) * uval;
		var tpl  = ( window.wspFrontendData && wspFrontendData.i18n && wspFrontendData.i18n.redeemValueTpl )
			? wspFrontendData.i18n.redeemValueTpl
			: 'You will receive a %s discount voucher';
		$preview.html( tpl.replace( '%s', '<strong>' + formatWcPrice( val ) + '</strong>' ) );
	}

	function initLoyaltyPortal() {
		$( '[data-wsp-loyalty-portal]' ).each( function() {
			updateRedeemPreview( $( this ) );
		} );
	}
	$( initLoyaltyPortal );
	$( document.body ).on( 'updated_wc_div wsp_loyalty_portal_mounted', initLoyaltyPortal );

	$( document ).on( 'click', '[data-wsp-redeem-preset]', function() {
		var $btn    = $( this );
		var $portal = $btn.closest( '[data-wsp-loyalty-portal]' );
		var pts     = parseInt( $btn.attr( 'data-wsp-redeem-preset' ) || '0', 10 );
		$portal.find( '[data-wsp-redeem-input]' ).val( String( pts ) ).trigger( 'input' );
		$portal.find( '[data-wsp-redeem-preset]' ).removeClass( 'is-active' );
		$btn.addClass( 'is-active' );
	} );

	$( document ).on( 'input change', '[data-wsp-redeem-input]', function() {
		updateRedeemPreview( $( this ).closest( '[data-wsp-loyalty-portal]' ) );
	} );

	$( document ).on( 'click', '[data-wsp-redeem-submit]', function() {
		var $btn    = $( this );
		var $portal = $btn.closest( '[data-wsp-loyalty-portal]' );
		var $msg    = $portal.find( '[data-wsp-loyalty-msg]' );
		var pts     = parseInt( $portal.find( '[data-wsp-redeem-input]' ).val() || '0', 10 );
		var ajaxUrl = ( window.wspFrontendData && wspFrontendData.ajaxUrl ) || '';
		var nonce   = ( window.wspFrontendData && wspFrontendData.nonce ) || '';

		if ( ! ajaxUrl || $btn.prop( 'disabled' ) ) {
			return;
		}
		var origTxt = $btn.text();
		$btn.prop( 'disabled', true ).text( ( wspFrontendData.i18n && wspFrontendData.i18n.redeemProcessing ) || 'Creating voucher...' );
		$msg.attr( 'hidden', 'hidden' ).removeClass( 'is-error is-success' );

		$.post( ajaxUrl, {
			action: 'wsp_redeem_points',
			nonce: nonce,
			lang: ( window.wspFrontendData && wspFrontendData.lang ) || '',
			points: pts
		} ).done( function( res ) {
			if ( res && res.success && res.data ) {
				$msg.removeAttr( 'hidden' ).addClass( 'is-success' ).text( res.data.message || '' );
				$( '[data-wsp-loyalty-balance]' ).text( res.data.new_balance_fmt || String( res.data.new_balance || 0 ) );
				$( '[data-wsp-loyalty-worth]' ).html( res.data.cash_value_html || '' );
				if ( res.data.vouchers_html ) {
					$portal.find( '[data-wsp-vouchers-list]' ).html( res.data.vouchers_html );
				}
				if ( res.data.history_html ) {
					$portal.find( '[data-wsp-history-wrap]' ).html( res.data.history_html );
				}
				if ( res.data.dash_card_html ) {
					var tpl = document.getElementById( 'wsp-likadeo-loyalty-card-tpl' );
					if ( tpl ) {
						tpl.innerHTML = res.data.dash_card_html;
					}
					$( '[data-wsp-loyalty-dash-card]' ).replaceWith( res.data.dash_card_html );
				}
				$portal.find( '[data-wsp-redeem-input]' ).attr( 'max', String( res.data.new_balance || 0 ) );
			} else {
				var errMsg = ( res && res.data && res.data.message ) ? res.data.message : ( ( wspFrontendData.i18n && wspFrontendData.i18n.errorGeneric ) || 'Error' );
				$msg.removeAttr( 'hidden' ).addClass( 'is-error' ).text( errMsg );
			}
		} ).fail( function( xhr ) {
			var err = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message )
				? xhr.responseJSON.data.message
				: ( ( wspFrontendData.i18n && wspFrontendData.i18n.errorGeneric ) || 'Error' );
			$msg.removeAttr( 'hidden' ).addClass( 'is-error' ).text( err );
		} ).always( function() {
			$btn.prop( 'disabled', false ).text( origTxt );
		} );
	} );

	$( document ).on( 'click', '[data-wsp-copy-voucher]', function() {
		var $btn = $( this );
		var code = String( $btn.attr( 'data-wsp-copy-voucher' ) || '' );
		if ( ! code ) {
			return;
		}
		var orig = $btn.text();
		var done = ( window.wspFrontendData && wspFrontendData.i18n && wspFrontendData.i18n.voucherCopied ) || 'Copied!';
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( code ).catch( function() {} );
		} else {
			var ta = document.createElement( 'textarea' );
			ta.value = code;
			document.body.appendChild( ta );
			ta.select();
			try { document.execCommand( 'copy' ); } catch ( e ) {}
			document.body.removeChild( ta );
		}
		$btn.text( done );
		setTimeout( function() { $btn.text( orig ); }, 1600 );
	} );

	$( document ).on( 'click', '[data-wsp-apply-voucher]', function() {
		var $btn    = $( this );
		var code    = String( $btn.attr( 'data-wsp-apply-voucher' ) || '' );
		var $portal = $btn.closest( '[data-wsp-loyalty-portal]' );
		var $msg    = $portal.find( '[data-wsp-loyalty-msg]' );
		var ajaxUrl = ( window.wspFrontendData && wspFrontendData.ajaxUrl ) || '';
		var nonce   = ( window.wspFrontendData && wspFrontendData.nonce ) || '';
		if ( ! code || ! ajaxUrl || $btn.prop( 'disabled' ) ) {
			return;
		}
		var orig = $btn.text();
		$btn.prop( 'disabled', true ).text( ( wspFrontendData.i18n && wspFrontendData.i18n.voucherApplying ) || 'Applying...' );
		$.post( ajaxUrl, {
			action: 'wsp_apply_loyalty_coupon',
			nonce: nonce,
			lang: ( window.wspFrontendData && wspFrontendData.lang ) || '',
			code: code
		} ).done( function( res ) {
			if ( res && res.success ) {
				$msg.removeAttr( 'hidden' ).removeClass( 'is-error' ).addClass( 'is-success' ).text( res.data.message || '' );
				$( document.body ).trigger( 'wc_fragment_refresh' );
			} else {
				var err = ( res && res.data && res.data.message ) || 'Error';
				$msg.removeAttr( 'hidden' ).removeClass( 'is-success' ).addClass( 'is-error' ).text( err );
			}
		} ).fail( function( xhr ) {
			var err = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || 'Error';
			$msg.removeAttr( 'hidden' ).removeClass( 'is-success' ).addClass( 'is-error' ).text( err );
		} ).always( function() {
			$btn.prop( 'disabled', false ).text( orig );
		} );
	} );

	$( document ).on( 'click', '[data-wsp-cart-instant-redeem]', function() {
		var $btn    = $( this );
		var pts     = parseInt( $btn.attr( 'data-wsp-cart-instant-redeem' ) || '0', 10 );
		var $bar    = $btn.closest( '[data-wsp-cart-top-bar]' );
		var $msg    = $bar.find( '[data-wsp-cart-instant-msg]' );
		var ajaxUrl = ( window.wspFrontendData && wspFrontendData.ajaxUrl ) || '';
		var nonce   = ( window.wspFrontendData && wspFrontendData.nonce ) || '';
		if ( pts <= 0 || ! ajaxUrl || $btn.prop( 'disabled' ) ) {
			return;
		}
		var orig = $btn.text();
		$btn.prop( 'disabled', true ).text( ( wspFrontendData.i18n && wspFrontendData.i18n.redeemProcessing ) || 'Creating voucher...' );
		$msg.attr( 'hidden', 'hidden' ).removeClass( 'is-error is-success' );
		$.post( ajaxUrl, {
			action: 'wsp_cart_instant_redeem',
			nonce: nonce,
			lang: ( window.wspFrontendData && wspFrontendData.lang ) || '',
			points: pts
		} ).done( function( res ) {
			if ( res && res.success && res.data ) {
				$msg.removeAttr( 'hidden' ).addClass( 'is-success' ).text( res.data.message || '' );
				$btn.remove();
				var $lkRoot = $bar.closest( '.likadeo-cart-root' );
				if ( $lkRoot.length ) {
					$( document.body ).trigger( 'wsp_luxury_cart_refresh', [ $lkRoot[0] ] );
				}
				$( document.body ).trigger( 'wc_update_cart' ).trigger( 'wc_fragment_refresh' ).trigger( 'update_checkout' );
			} else {
				var err = ( res && res.data && res.data.message ) || ( ( wspFrontendData.i18n && wspFrontendData.i18n.errorGeneric ) || 'Error' );
				$msg.removeAttr( 'hidden' ).addClass( 'is-error' ).text( err );
				$btn.prop( 'disabled', false ).text( orig );
			}
		} ).fail( function( xhr ) {
			var err = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || ( ( wspFrontendData.i18n && wspFrontendData.i18n.errorGeneric ) || 'Error' );
			$msg.removeAttr( 'hidden' ).addClass( 'is-error' ).text( err );
			$btn.prop( 'disabled', false ).text( orig );
		} );
	} );

	$( document ).on( 'click', '[data-wsp-bday-save]', function() {
		var $btn    = $( this );
		var $card   = $btn.closest( '[data-wsp-bday-card]' );
		var $msg    = $card.find( '[data-wsp-bday-msg]' );
		var month   = parseInt( $card.find( '[data-wsp-bday-month]' ).val() || '0', 10 );
		var day     = parseInt( $card.find( '[data-wsp-bday-day]' ).val() || '0', 10 );
		var ajaxUrl = ( window.wspFrontendData && wspFrontendData.ajaxUrl ) || '';
		var nonce   = ( window.wspFrontendData && wspFrontendData.nonce ) || '';
		if ( ! ajaxUrl || $btn.prop( 'disabled' ) ) {
			return;
		}
		var orig = $btn.text();
		$btn.prop( 'disabled', true ).text( ( wspFrontendData.i18n && wspFrontendData.i18n.bdaySaving ) || 'Saving...' );
		$msg.attr( 'hidden', 'hidden' ).removeClass( 'is-error is-success' );
		$.post( ajaxUrl, {
			action: 'wsp_save_customer_birthday',
			nonce: nonce,
			lang: ( window.wspFrontendData && wspFrontendData.lang ) || '',
			month: month,
			day: day
		} ).done( function( res ) {
			if ( res && res.success && res.data ) {
				$msg.removeAttr( 'hidden' ).addClass( 'is-success' ).text( res.data.message || '' );
			} else {
				var err = ( res && res.data && res.data.message ) || ( ( wspFrontendData.i18n && wspFrontendData.i18n.errorGeneric ) || 'Error' );
				$msg.removeAttr( 'hidden' ).addClass( 'is-error' ).text( err );
			}
		} ).fail( function( xhr ) {
			var err = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || ( ( wspFrontendData.i18n && wspFrontendData.i18n.errorGeneric ) || 'Error' );
			$msg.removeAttr( 'hidden' ).addClass( 'is-error' ).text( err );
		} ).always( function() {
			$btn.prop( 'disabled', false ).text( orig );
		} );
	} );

	/* -------------------------------------------------------------------------
	 * Integrated Luxury Account Dashboard (AJAX Tabs, Copy/Apply Wallet, History)
	 * ---------------------------------------------------------------------- */
	var wspAccAbort = null;

	function setAccActiveTab( $shell, endpoint ) {
		var ep = endpoint || 'dashboard';
		if ( 'view-order' === ep ) {
			ep = 'orders';
		}
		$shell.find( '.wsp-acc-nav-item' ).removeClass( 'is-active' ).find( 'a' ).removeAttr( 'aria-current' );
		var $match = $shell.find( '.wsp-acc-nav-item a[data-endpoint="' + ep + '"]' ).first();
		if ( $match.length ) {
			$match.attr( 'aria-current', 'page' ).closest( '.wsp-acc-nav-item' ).addClass( 'is-active' );
			var lbl = $.trim( $match.find( 'span' ).first().text() || '' );
			if ( lbl ) {
				$shell.find( '[data-wsp-acc-mob-cur]' ).text( lbl );
			}
		}
		$shell.find( '.wsp-acc-sidebar' ).removeClass( 'is-nav-open' );
		$shell.find( '[data-wsp-acc-mob-toggle]' ).attr( 'aria-expanded', 'false' );
	}

	$( document ).on( 'click', '[data-wsp-account-dashboard] [data-wsp-acc-mob-toggle]', function( e ) {
		e.preventDefault();
		var $btn     = $( this );
		var $sidebar = $btn.closest( '.wsp-acc-sidebar' );
		var open     = ! $sidebar.hasClass( 'is-nav-open' );
		$sidebar.toggleClass( 'is-nav-open', open );
		$btn.attr( 'aria-expanded', open ? 'true' : 'false' );
	} );

	function loadAccTab( $shell, url, endpoint, push ) {
		var $stage = $shell.find( '.wsp-acc-stage' );
		var $pane  = $shell.find( '#wsp-acc-ajax-pane' );
		if ( ! $pane.length || ! url ) {
			return;
		}
		if ( wspAccAbort && typeof wspAccAbort.abort === 'function' ) {
			wspAccAbort.abort();
		}
		wspAccAbort = typeof window.AbortController === 'function' ? new window.AbortController() : null;

		$stage.addClass( 'is-loading' );
		setAccActiveTab( $shell, endpoint );

		var sep  = url.indexOf( '?' ) !== -1 ? '&' : '?';
		var opts = {};
		try { opts = JSON.parse( $shell.attr( 'data-opts' ) || '{}' ); } catch ( e ) {}
		var q = [
			'wsp_acc_ajax=1',
			'wsp_nonce=' + encodeURIComponent( $shell.attr( 'data-nonce' ) || '' ),
			'endpoint=' + encodeURIComponent( endpoint || 'dashboard' ),
			'lang=' + encodeURIComponent( $shell.attr( 'data-lang' ) || '' )
		];
		$.each( opts, function( k, v ) {
			q.push( encodeURIComponent( k ) + '=' + encodeURIComponent( v ) );
		} );
		var ajaxUrl = url + sep + q.join( '&' );

		if ( push && window.history && window.history.pushState ) {
			window.history.pushState( { wspAccUrl: url, wspAccEp: endpoint }, '', url );
		}

		if ( window.fetch ) {
			fetch( ajaxUrl, {
				credentials: 'same-origin',
				signal: wspAccAbort ? wspAccAbort.signal : undefined,
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			} )
				.then( function( res ) { return res.json(); } )
				.then( function( json ) {
					if ( json && json.success && json.data && typeof json.data.html === 'string' ) {
						$pane.html( json.data.html );
						$( document.body ).trigger( 'wsp_loyalty_portal_mounted' );
						$( document.body ).trigger( 'updated_wc_div' );
						if ( ( window.innerWidth <= 1024 || $shell.hasClass( 'is-compact' ) ) && $stage[ 0 ] && $stage[ 0 ].scrollIntoView ) {
							$stage[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'start' } );
						}
					} else {
						window.location.href = url;
					}
				} )
				.catch( function( err ) {
					if ( err && 'AbortError' === err.name ) {
						return;
					}
					window.location.href = url;
				} )
				.finally( function() {
					$stage.removeClass( 'is-loading' );
				} );
		} else {
			window.location.href = url;
		}
	}

	$( document ).on( 'click', '[data-wsp-account-dashboard] .wsp-acc-tab-trigger', function( e ) {
		var $el = $( this );
		var $shell = $el.closest( '[data-wsp-account-dashboard]' );
		var url = $el.attr( 'href' ) || $el.attr( 'data-href' ) || '';
		var ep = $el.attr( 'data-endpoint' ) || 'dashboard';
		if ( ! url || e.metaKey || e.ctrlKey || e.shiftKey ) {
			return;
		}
		e.preventDefault();
		loadAccTab( $shell, url, ep, true );
	} );

	$( document ).on( 'click', '[data-wsp-account-dashboard] #wsp-acc-ajax-pane .woocommerce-pagination a, [data-wsp-account-dashboard] #wsp-acc-ajax-pane .woocommerce-Button--next, [data-wsp-account-dashboard] #wsp-acc-ajax-pane .woocommerce-Button--previous', function( e ) {
		var $el = $( this );
		var $shell = $el.closest( '[data-wsp-account-dashboard]' );
		var url = $el.attr( 'href' ) || '';
		if ( ! url || e.metaKey || e.ctrlKey || e.shiftKey ) {
			return;
		}
		e.preventDefault();
		loadAccTab( $shell, url, 'orders', true );
	} );

	$( document ).on( 'click', '[data-wsp-account-dashboard] .wsp-acc-order-trigger, [data-wsp-account-dashboard] .wsp-acc-view-btn, [data-wsp-account-dashboard] .woocommerce-orders-table a.view, [data-wsp-account-dashboard] .woocommerce-orders-table a.likadeo-widerruf', function( e ) {
		var $el = $( this );
		var $shell = $el.closest( '[data-wsp-account-dashboard]' );
		var url = $el.attr( 'href' ) || '';
		var oid = $el.attr( 'data-order-id' ) || '';
		if ( ! url || e.metaKey || e.ctrlKey || e.shiftKey ) {
			return;
		}
		e.preventDefault();
		var targetUrl = url;
		if ( oid && targetUrl.indexOf( 'order_id=' ) === -1 ) {
			targetUrl += ( targetUrl.indexOf( '?' ) !== -1 ? '&' : '?' ) + 'order_id=' + encodeURIComponent( oid );
		}
		loadAccTab( $shell, targetUrl, 'view-order', true );
	} );

	$( document ).on( 'click', '[data-wsp-account-dashboard] .wsp-cp-code-btn', function() {
		var $btn  = $( this );
		var code  = $btn.attr( 'data-code' ) || '';
		var done  = $btn.attr( 'data-copied' ) || 'Copied';
		var $em   = $btn.find( '.wsp-cp-copy-lbl em' );
		var orig  = $em.text();
		if ( ! code ) {
			return;
		}
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( code ).catch( function() {} );
		} else {
			var ta = document.createElement( 'textarea' );
			ta.value = code;
			ta.style.position = 'fixed';
			ta.style.opacity = '0';
			document.body.appendChild( ta );
			ta.select();
			try { document.execCommand( 'copy' ); } catch ( ex ) {}
			document.body.removeChild( ta );
		}
		$btn.addClass( 'is-copied' );
		if ( $em.length ) { $em.text( done ); }
		setTimeout( function() {
			$btn.removeClass( 'is-copied' );
			if ( $em.length ) { $em.text( orig ); }
		}, 1800 );
	} );

	$( document ).on( 'click', '[data-wsp-account-dashboard] [data-wsp-acc-apply-coupon]', function() {
		var $btn    = $( this );
		var code    = String( $btn.attr( 'data-wsp-acc-apply-coupon' ) || '' );
		var $wallet = $btn.closest( '.wsp-cp-wallet' );
		var $msg    = $wallet.find( '[data-wsp-acc-wallet-msg]' );
		var ajaxUrl = ( window.wspFrontendData && wspFrontendData.ajaxUrl ) || '';
		var nonce   = ( window.wspFrontendData && wspFrontendData.nonce ) || '';
		if ( ! code || ! ajaxUrl || $btn.prop( 'disabled' ) ) {
			return;
		}
		// Copy code too so if cart is empty user already has it in clipboard!
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( code ).catch( function() {} );
		}
		var orig = $btn.text();
		$btn.prop( 'disabled', true ).text( ( wspFrontendData.i18n && wspFrontendData.i18n.voucherApplying ) || 'Applying...' );
		$.post( ajaxUrl, {
			action: 'wsp_acc_apply_coupon',
			nonce: nonce,
			lang: ( window.wspFrontendData && wspFrontendData.lang ) || '',
			code: code
		} ).done( function( res ) {
			if ( res && res.success ) {
				$msg.removeAttr( 'hidden' ).removeClass( 'is-error' ).addClass( 'is-success' ).text( res.data.message || '' );
				$( document.body ).trigger( 'wc_fragment_refresh' );
			} else {
				var err = ( res && res.data && res.data.message ) || 'Error';
				$msg.removeAttr( 'hidden' ).removeClass( 'is-success' ).addClass( 'is-error' ).text( err );
			}
		} ).fail( function( xhr ) {
			var err = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || 'Error';
			$msg.removeAttr( 'hidden' ).removeClass( 'is-success' ).addClass( 'is-error' ).text( err );
		} ).always( function() {
			$btn.prop( 'disabled', false ).text( orig );
		} );
	} );

	$( window ).on( 'popstate', function( ev ) {
		var state = ev.originalEvent && ev.originalEvent.state;
		var $shell = $( '[data-wsp-account-dashboard]' ).first();
		if ( $shell.length && state && state.wspAccUrl ) {
			loadAccTab( $shell, state.wspAccUrl, state.wspAccEp || 'dashboard', false );
		}
	} );

	function bindElementorHook() {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/wsp_full_product.default', function( $scope ) {
				bootScope( $scope );
				initGiftWrapping( $scope );
			} );

			var modularWidgets = [
				'wsp_breadcrumbs',
				'wsp_gallery',
				'wsp_title',
				'wsp_rating_meta',
				'wsp_price',
				'wsp_short_highlights',
				'wsp_add_to_cart',
				'wsp_gift_wrap',
				'wsp_shipping_bar',
				'wsp_info_notice',
				'wsp_trust_actions',
				'wsp_tabs',
				'wsp_related',
				'wsp_sticky_bar',
				'likadeo_account_dashboard'
			];
			$.each( modularWidgets, function( idx, wName ) {
				window.elementorFrontend.hooks.addAction( 'frontend/element_ready/' + wName + '.default', function( $scope ) {
					window.clearTimeout( wspModularBootTimer );
					wspModularBootTimer = window.setTimeout( function() {
						bootModularScopes();
						initGiftWrapping( $scope );
					}, 25 );
				} );
			} );
		}
	}

	/* ======================================================================
	   Visual Elementor Loop Card Builder Interactive Runtime (Free Widgets)
	   ====================================================================== */
	function initLoopCarousels( $root ) {
		var $ctx = $root && $root.length ? $root : $( document );
		$ctx.find( '[data-wsp-loop-carousel]' ).each( function() {
			var $wrap = $( this );
			if ( $wrap.data( 'wspLoopBound' ) ) {
				return;
			}
			$wrap.data( 'wspLoopBound', true );
			var track = $wrap.find( '[data-wsp-loop-track]' )[0];
			if ( ! track ) {
				return;
			}
			function stepBy( dir ) {
				var firstCard = track.querySelector( '.wsp-loop-card-item' );
				var step = firstCard ? ( firstCard.getBoundingClientRect().width + 20 ) : 280;
				var isRtl = document.documentElement.dir === 'rtl' || getComputedStyle( track ).direction === 'rtl';
				track.scrollBy( { left: ( isRtl ? -dir : dir ) * step, behavior: 'smooth' } );
			}
			$wrap.find( '[data-wsp-loop-prev]' ).on( 'click', function( e ) {
				e.preventDefault();
				stepBy( -1 );
			} );
			$wrap.find( '[data-wsp-loop-next]' ).on( 'click', function( e ) {
				e.preventDefault();
				stepBy( 1 );
			} );
			if ( '1' === String( $wrap.attr( 'data-autoplay' ) ) ) {
				var ms = Math.max( 1500, parseInt( $wrap.attr( 'data-speed' ) || '4500', 10 ) );
				window.setInterval( function() {
					if ( document.hidden ) {
						return;
					}
					stepBy( 1 );
				}, ms );
			}
		} );
	}

	$( document ).on( 'click', '[data-wsp-loop-swatch]', function( e ) {
		e.preventDefault();
		var $sw = $( this );
		var $group = $sw.closest( '[data-wsp-loop-swatches]' );
		var $card = $sw.closest( '[data-wsp-loop-card], .as-product-card, .elementor-element' ).closest( '[data-wsp-loop-card], .as-product-card' );
		if ( ! $card.length ) {
			$card = $sw.closest( '.elementor-section, .e-con' );
		}
		$group.find( '[data-wsp-loop-swatch]' ).removeClass( 'is-active' );
		$sw.addClass( 'is-active' );

		var imgSrc = $sw.attr( 'data-img-src' ) || '';
		if ( imgSrc && $card.length ) {
			$card.find( '[data-wsp-loop-main-img]' ).attr( 'src', imgSrc );
		}
		var priceHtm = $sw.attr( 'data-price-html' ) || '';
		if ( priceHtm && $card.length ) {
			$card.find( '[data-wsp-loop-price]' ).html( priceHtm );
		}
		var varId = parseInt( $sw.attr( 'data-var-id' ) || '0', 10 );
		if ( varId > 0 && $card.length ) {
			var $atc = $card.find( '[data-wsp-loop-atc]' );
			$atc.attr( 'data-variation-id', String( varId ) );
			$atc.attr( 'data-attr-key', $sw.attr( 'data-attr-key' ) || '' );
			$atc.attr( 'data-attr-val', $sw.attr( 'data-attr-val' ) || '' );
		}
	} );

	$( document ).on( 'click', '[data-wsp-loop-ss-dec], [data-wsp-loop-ss-inc]', function( e ) {
		e.preventDefault();
		e.stopPropagation();
		var $btn = $( this );
		var $wrap = $btn.closest( '.wsp-loop-atc-wrap' );
		var $stepper = $btn.closest( '[data-wsp-loop-stepper]' );
		var $val = $wrap.find( '[data-wsp-loop-ss-val]' );
		var $atc = $wrap.find( '[data-wsp-loop-atc]' );
		if ( ! $val.length || ! $atc.length ) {
			return;
		}
		var maxQty = parseInt( $stepper.attr( 'data-max' ) || '99', 10 );
		if ( ! isFinite( maxQty ) || maxQty < 1 ) {
			maxQty = 99;
		}
		var cur = parseInt( String( $val.text() ).replace( /[^0-9]/g, '' ), 10 ) || 1;
		var next = $btn.is( '[data-wsp-loop-ss-inc]' ) ? Math.min( maxQty, cur + 1 ) : Math.max( 1, cur - 1 );
		$val.text( String( next ) );
		$atc.attr( 'data-quantity', String( next ) );
	} );

	$( document ).on( 'click', '[data-wsp-loop-atc]', function( e ) {
		var $btn = $( this );
		var $wrap = $btn.closest( '.wsp-loop-atc-wrap' );
		var pType = $btn.attr( 'data-product-type' ) || 'simple';
		var pid = parseInt( $btn.attr( 'data-product-id' ) || '0', 10 );
		var vid = parseInt( $btn.attr( 'data-variation-id' ) || '0', 10 );
		var $stepVal = $wrap.find( '[data-wsp-loop-ss-val]' );
		var $stepper = $wrap.find( '[data-wsp-loop-stepper]' );
		var maxQty = parseInt( $stepper.attr( 'data-max' ) || '99', 10 );
		if ( ! isFinite( maxQty ) || maxQty < 1 ) {
			maxQty = 99;
		}
		var rawQty = $stepVal.length ? $stepVal.text() : ( $btn.attr( 'data-quantity' ) || '1' );
		var qty = Math.min( maxQty, Math.max( 1, parseInt( String( rawQty ).replace( /[^0-9]/g, '' ) || '1', 10 ) || 1 ) );

		if ( 'variable' === pType && vid <= 0 ) {
			return; // Follow permalink so shopper picks required options.
		}
		if ( pid <= 0 || ! window.wc_add_to_cart_params || ! window.wc_add_to_cart_params.wc_ajax_url ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		if ( $btn.hasClass( 'is-loading' ) || $btn.hasClass( 'is-added' ) || '1' === $btn.data( 'wspPending' ) ) {
			return;
		}
		$btn.data( 'wspPending', '1' ).addClass( 'is-loading' );
		var endpoint = window.wc_add_to_cart_params.wc_ajax_url.replace( '%%endpoint%%', 'add_to_cart' );
		var payload = {
			product_id: vid > 0 ? vid : pid,
			quantity: qty
		};
		if ( vid > 0 && $btn.attr( 'data-attr-key' ) && $btn.attr( 'data-attr-val' ) ) {
			payload[ $btn.attr( 'data-attr-key' ) ] = $btn.attr( 'data-attr-val' );
		}
		$.post( endpoint, payload ).done( function( res ) {
			if ( res && res.error && res.product_url ) {
				window.location.href = res.product_url;
				return;
			}
			$btn.addClass( 'is-added' );
			if ( $stepVal.length ) {
				window.setTimeout( function() {
					$stepVal.text( '1' );
					$btn.attr( 'data-quantity', '1' );
				}, 420 );
			}
			if ( res && res.fragments ) {
				$.each( res.fragments, function( key, html ) {
					$( key ).replaceWith( html );
				} );
			}
			$( document.body ).trigger( 'added_to_cart', [ ( res && res.fragments ) || {}, ( res && res.cart_hash ) || '', $() ] );
			$( document.body ).trigger( 'wc_fragment_refresh' );
			window.setTimeout( function() {
				$btn.removeClass( 'is-added' );
			}, 1600 );
		} ).always( function() {
			$btn.data( 'wspPending', '' ).removeClass( 'is-loading' );
		} );
	} );

	function syncLoopActionsFallback() {
		if ( window.AuraShopConfig ) {
			return;
		}
		try {
			var wl = JSON.parse( window.localStorage.getItem( 'aurashop_wishlist' ) || '[]' );
			var cp = JSON.parse( window.localStorage.getItem( 'aurashop_compare' ) || '[]' );
			if ( Array.isArray( wl ) ) {
				$( '[data-as-wishlist]' ).each( function() {
					var id = String( $( this ).attr( 'data-as-wishlist' ) || '' );
					$( this ).toggleClass( 'is-active', -1 !== wl.indexOf( id ) );
				} );
			}
			if ( Array.isArray( cp ) ) {
				$( '[data-as-compare]' ).each( function() {
					var id = String( $( this ).attr( 'data-as-compare' ) || '' );
					$( this ).toggleClass( 'is-active', -1 !== cp.indexOf( id ) );
				} );
			}
		} catch ( e ) {}
	}

	$( document ).on( 'click', '.wsp-loop-act-btn[data-as-wishlist], .wsp-loop-act-btn[data-as-compare], .wsp-loop-act-btn[data-as-quickview]', function( e ) {
		if ( window.AuraShopConfig ) {
			return; // Handled directly by aurashop-frontend.js when AuraShop is active.
		}
		var $btn = $( this );
		if ( $btn.is( '[data-as-quickview]' ) ) {
			var url = $btn.attr( 'data-product-url' );
			if ( url ) {
				e.preventDefault();
				window.location.href = url;
			}
			return;
		}
		e.preventDefault();
		var isWish = $btn.is( '[data-as-wishlist]' );
		var key    = isWish ? 'aurashop_wishlist' : 'aurashop_compare';
		var pid    = String( $btn.attr( isWish ? 'data-as-wishlist' : 'data-as-compare' ) || '' );
		if ( ! pid ) {
			return;
		}
		try {
			var list = JSON.parse( window.localStorage.getItem( key ) || '[]' );
			if ( ! Array.isArray( list ) ) {
				list = [];
			}
			var idx = list.indexOf( pid );
			var added = false;
			if ( -1 === idx ) {
				list.push( pid );
				added = true;
			} else {
				list.splice( idx, 1 );
			}
			window.localStorage.setItem( key, JSON.stringify( list ) );
			syncLoopActionsFallback();
			if ( isWish && typeof window.wspSyncWishlistSignal === 'function' ) {
				window.wspSyncWishlistSignal( pid, added );
			}
		} catch ( err ) {}
	} );

	$( function() {
		initLoopCarousels( $( document ) );
		syncLoopActionsFallback();
	} );

	$( window ).on( 'elementor/frontend/init', function() {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/wsp_loop_grid_carousel.default', function( $scope ) {
				initLoopCarousels( $scope );
				syncLoopActionsFallback();
			} );
		}
	} );

	bindElementorHook();
	$( window ).on( 'elementor/frontend/init', bindElementorHook );
} )( jQuery, window, document );
