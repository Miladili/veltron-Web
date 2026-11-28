/**
 * Veltron Commerce Admin Hub JavaScript (Widget/Module Toggles & Gift Wrap Media CRUD).
 */
( function ( $ ) {
	'use strict';

	var cfg = window.wspAdminHub || {};

	function updateWidgetCounter() {
		var $counter = $( '[data-wsp-active-widgets-count]' );
		if ( ! $counter.length ) {
			return;
		}
		var $gwFeat  = $( 'input[data-wsp-toggle-kind="feature"][data-wsp-toggle-key="gift_wrapping"]' );
		var $asFeat  = $( 'input[data-wsp-toggle-kind="feature"][data-wsp-toggle-key="aurashop_suite"]' );
		var $accFeat = $( 'input[data-wsp-toggle-kind="feature"][data-wsp-toggle-key="account_dashboard"]' );
		var $lcFeat  = $( 'input[data-wsp-toggle-kind="feature"][data-wsp-toggle-key="luxury_cart"]' );
		var $scFeat  = $( 'input[data-wsp-toggle-kind="feature"][data-wsp-toggle-key="luxury_showcase"]' );
		var gwOn     = $gwFeat.length ? $gwFeat.is( ':checked' ) : true;
		var asOn     = $asFeat.length ? $asFeat.is( ':checked' ) : true;
		var accOn    = $accFeat.length ? $accFeat.is( ':checked' ) : true;
		var lcOn     = $lcFeat.length ? $lcFeat.is( ':checked' ) : true;
		var scOn     = $scFeat.length ? $scFeat.is( ':checked' ) : true;
		var $boxes   = $( 'input[data-wsp-toggle-kind="widget"]' );
		var total    = $boxes.length;
		var on       = $boxes.filter( ':checked' ).filter( function () {
			var k = String( $( this ).data( 'wsp-toggle-key' ) || '' );
			if ( 'wsp_gift_wrap' === k && ! gwOn ) {
				return false;
			}
			if ( 'likadeo_account_dashboard' === k && ! accOn ) {
				return false;
			}
			if ( 'likadeo_luxury_cart' === k && ! lcOn ) {
				return false;
			}
			if ( 'likadeo_ultimate_products' === k && ! scOn ) {
				return false;
			}
			if ( 0 === k.indexOf( 'aurashop_' ) && ! asOn ) {
				return false;
			}
			return true;
		} ).length;
		$counter.text( on + ' / ' + total );
	}

	function applyWidgetFilters() {
		var q     = String( $( '[data-wsp-widget-filter]' ).val() || '' ).toLowerCase().trim();
		var group = String( $( '[data-wsp-group-filter].is-active' ).attr( 'data-wsp-group-filter' ) || 'all' );
		var allow = group === 'all' ? null : group.split( ',' );

		$( '.wsp-hub-widget-tile' ).each( function () {
			var $tile     = $( this );
			var hay       = String( $tile.data( 'wsp-widget-search' ) || '' );
			var tileGroup = String( $tile.data( 'wsp-widget-group' ) || '' );
			var matchQ    = ! q || -1 !== hay.indexOf( q );
			var matchG    = ! allow || -1 !== allow.indexOf( tileGroup );
			$tile.toggle( matchQ && matchG );
		} );
	}

	function showSavedPill() {
		var $pill = $( '.wsp-hub-ajax-pill' );
		if ( ! $pill.length ) {
			return;
		}
		$pill.removeAttr( 'hidden' ).text( cfg.savedNotice || 'Saved' );
		clearTimeout( showSavedPill._t );
		showSavedPill._t = setTimeout( function () {
			$pill.attr( 'hidden', 'hidden' );
		}, 1800 );
	}

	// Instant AJAX toggle for features & widgets.
	$( document ).on( 'change', 'input[data-wsp-toggle-kind]', function () {
		var $cb   = $( this );
		var kind  = $cb.data( 'wsp-toggle-kind' );
		var key   = $cb.data( 'wsp-toggle-key' );
		var isOn  = $cb.is( ':checked' );
		var $card = $cb.closest( '.wsp-hub-switch-card, .wsp-hub-widget-tile' );

		$card.toggleClass( 'is-on', isOn ).toggleClass( 'is-off', ! isOn );
		updateWidgetCounter();

		if ( ! cfg.ajaxUrl || ! cfg.nonce ) {
			return;
		}

		$.post( cfg.ajaxUrl, {
			action: 'wsp_admin_hub_toggle',
			nonce: cfg.nonce,
			kind: kind,
			key: key,
			enabled: isOn ? '1' : '0'
		} ).done( function ( res ) {
			if ( res && res.success ) {
				showSavedPill();
			}
		} );
	} );

	// Bulk Enable/Disable Modular or Suite widgets.
	$( document ).on( 'click', '[data-wsp-bulk-modular], [data-wsp-bulk-group]', function () {
		var $btn   = $( this );
		var group  = $btn.is( '[data-wsp-bulk-group]' ) ? String( $btn.data( 'wsp-bulk-group' ) ) : 'modular';
		var enable = $btn.is( '[data-wsp-bulk-group]' )
			? ( '1' === String( $btn.data( 'wsp-bulk-enable' ) ) )
			: ( '1' === String( $btn.data( 'wsp-bulk-modular' ) ) );

		$( '.wsp-hub-widget-tile[data-wsp-widget-group="' + group + '"]' ).each( function () {
			var $tile = $( this );
			var $cb   = $tile.find( 'input[data-wsp-toggle-kind="widget"]' );
			$cb.prop( 'checked', enable );
			$tile.toggleClass( 'is-on', enable ).toggleClass( 'is-off', ! enable );
		} );
		updateWidgetCounter();

		if ( cfg.ajaxUrl && cfg.nonce ) {
			$.post( cfg.ajaxUrl, {
				action: 'wsp_admin_hub_toggle',
				nonce: cfg.nonce,
				kind: 'bulk_group',
				key: group,
				enabled: enable ? '1' : '0'
			} ).done( function ( res ) {
				if ( res && res.success ) {
					showSavedPill();
				}
			} );
		}
	} );

	// Suite filter pills + widget search filter.
	$( document ).on( 'click', '[data-wsp-group-filter]', function () {
		$( '[data-wsp-group-filter]' ).removeClass( 'is-active' );
		$( this ).addClass( 'is-active' );
		applyWidgetFilters();
	} );

	$( document ).on( 'input', '[data-wsp-widget-filter]', applyWidgetFilters );

	// Gift Wrapping: Add Box or Card row.
	$( document ).on( 'click', '[data-wsp-gw-add]', function () {
		var group = String( $( this ).data( 'wsp-gw-add' ) || '' );
		var $list = $( '[data-wsp-gw-list="' + group + '"]' );
		var tplEl = document.getElementById( 'wsp-gw-tpl-' + group );
		if ( ! $list.length || ! tplEl ) {
			return;
		}
		var nextIdx = parseInt( $list.attr( 'data-next-index' ) || '0', 10 );
		var html    = tplEl.innerHTML.replace( /__INDEX__/g, String( nextIdx ) );
		$list.attr( 'data-next-index', String( nextIdx + 1 ) );
		var $newEl  = $( html );
		$list.append( $newEl );
		$newEl.find( 'input[type="text"]' ).first().trigger( 'focus' );
	} );

	// Gift Wrapping: Delete row.
	$( document ).on( 'click', '[data-wsp-gw-delete]', function () {
		if ( cfg.confirmDel && ! window.confirm( cfg.confirmDel ) ) {
			return;
		}
		$( this ).closest( '[data-wsp-gw-item]' ).remove();
	} );

	// Gift Wrapping: Media Library Image Picker.
	$( document ).on( 'click', '[data-wsp-gw-pick-img]', function ( e ) {
		e.preventDefault();
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		var $btn  = $( this );
		var $col  = $btn.closest( '.wsp-gw-media-col' );
		var frame = window.wp.media( {
			title: cfg.chooseImg || 'Select Image',
			button: { text: cfg.useImg || 'Use This Image' },
			library: { type: 'image' },
			multiple: false
		} );

		frame.on( 'select', function () {
			var att = frame.state().get( 'selection' ).first().toJSON();
			if ( ! att || ! att.id ) {
				return;
			}
			var previewUrl = ( att.sizes && att.sizes.medium && att.sizes.medium.url )
				? att.sizes.medium.url
				: att.url;
			$col.find( '[data-wsp-gw-img-id]' ).val( String( att.id ) );
			$col.find( '[data-wsp-gw-preview]' ).attr( 'src', previewUrl );
			$btn.text( cfg.changeImg || 'Change Image' );
			$col.find( '[data-wsp-gw-clear-img]' ).removeAttr( 'hidden' );
		} );

		frame.open();
	} );

	// Gift Wrapping: Clear selected image back to clean SVG placeholder.
	function getFallbackSvgDataUri( kind ) {
		var svg = ( 'card' === kind )
			? '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" rx="16" fill="#faf6ef"/><rect x="18" y="28" width="84" height="64" rx="8" fill="#ffffff" stroke="#ad8348" stroke-width="2.5"/><path d="M22 33l38 29 38-29" fill="none" stroke="#ad8348" stroke-width="2.5" stroke-linecap="round"/><circle cx="60" cy="63" r="6" fill="#ad8348" opacity="0.85"/></svg>'
			: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" rx="16" fill="#faf6ef"/><rect x="24" y="44" width="72" height="52" rx="6" fill="#282624"/><rect x="20" y="34" width="80" height="15" rx="4" fill="#3a3632"/><rect x="54" y="34" width="12" height="62" fill="#ad8348"/><rect x="24" y="59" width="72" height="8" fill="#ad8348" opacity="0.9"/><path d="M60 34c-8-14-24-12-22-3 2 7 22 3 22 3zm0 0c8-14 24-12 22-3-2 7-22 3-22 3z" fill="none" stroke="#ad8348" stroke-width="3" stroke-linecap="round"/></svg>';
		return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent( svg );
	}

	$( document ).on( 'click', '[data-wsp-gw-clear-img]', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var kind = String( $btn.data( 'kind' ) || 'box' );
		var $col = $btn.closest( '.wsp-gw-media-col' );
		$col.find( '[data-wsp-gw-img-id]' ).val( '0' );
		$col.find( '[data-wsp-gw-preview]' ).attr( 'src', getFallbackSvgDataUri( kind ) );
		$btn.attr( 'hidden', 'hidden' );
	} );

	// Loyalty Points: Live Earn & Redemption Formula Calculators.
	function updateLoyaltyAdminPreviews() {
		var $wrap = $( '[data-wsp-lp-admin]' );
		if ( ! $wrap.length ) {
			return;
		}
		var sym        = String( $wrap.attr( 'data-cur-sym' ) || '€' );
		var earnRate   = Math.max( 0, parseFloat( $( '#wsp_lp_earn_rate' ).val() ) || 0 );
		var earnStep   = Math.max( 0.01, parseFloat( $( '#wsp_lp_earn_step' ).val() ) || 1 );
		var rounding   = String( $( '#wsp_lp_rounding' ).val() || 'floor' );
		var redeemUnit = Math.max( 1, parseInt( $( '#wsp_lp_redeem_unit' ).val() || '100', 10 ) );
		var redeemVal  = Math.max( 0.01, parseFloat( $( '#wsp_lp_redeem_val' ).val() ) || 5 );

		var rawPts = ( 100 / earnStep ) * earnRate;
		var exPts  = Math.floor( rawPts );
		if ( 'ceil' === rounding ) {
			exPts = Math.ceil( rawPts );
		} else if ( 'round' === rounding ) {
			exPts = Math.round( rawPts );
		}
		exPts = Math.max( 0, exPts );

		var exVal    = ( exPts / redeemUnit ) * redeemVal;
		var perPt    = redeemVal / redeemUnit;
		var ptsPer1  = redeemVal > 0 ? Math.round( ( redeemUnit / redeemVal ) * 10 ) / 10 : 0;

		$( '[data-wsp-lp-earn-example]' ).text(
			'Live Preview: A ' + sym + '100.00 order earns +' + exPts.toLocaleString() +
			' Points (= ' + sym + exVal.toFixed( 2 ) + ' reward value · ' + exVal.toFixed( 1 ) + '% cashback).'
		);
		$( '[data-wsp-lp-redeem-example]' ).text(
			'Live Preview: ' + redeemUnit.toLocaleString() + ' Points = ' + sym + redeemVal.toFixed( 2 ) +
			' off (' + sym + perPt.toFixed( 3 ) + ' per point · ' + ptsPer1 + ' Points = ' + sym + '1.00).'
		);
		$( '[data-wsp-lp-kpi-rate]' ).text(
			redeemUnit + ' Points = ' + sym + redeemVal.toFixed( 2 )
		);
	}

	$( document ).on( 'input change', '#wsp_lp_earn_rate, #wsp_lp_earn_step, #wsp_lp_rounding, #wsp_lp_redeem_unit, #wsp_lp_redeem_val', updateLoyaltyAdminPreviews );

	// Loyalty Points: Dynamic Tier Repeater (Add / Remove).
	$( document ).on( 'click', '[data-wsp-lp-add-tier]', function () {
		var $table = $( '[data-wsp-lp-tiers-table]' );
		var tpl    = document.getElementById( 'wsp-lp-tier-tpl' );
		if ( ! $table.length || ! tpl ) {
			return;
		}
		var idx  = parseInt( $table.attr( 'data-next-index' ) || '0', 10 );
		var html = tpl.innerHTML.replace( /__INDEX__/g, String( idx ) );
		$table.attr( 'data-next-index', String( idx + 1 ) );
		var $row = $( html );
		$table.find( 'tbody' ).append( $row );
		$row.find( 'input[type="text"]' ).first().trigger( 'focus' );
	} );

	$( document ).on( 'click', '[data-wsp-lp-del-tier]', function () {
		var $tbody = $( this ).closest( 'tbody' );
		if ( $tbody.find( 'tr' ).length <= 1 ) {
			return;
		}
		$( this ).closest( 'tr' ).remove();
	} );

	// Loyalty Points: Toggle inline customer editor & history drawer.
	$( document ).on( 'click', '[data-wsp-toggle-cust-drawer]', function () {
		var uid     = String( $( this ).attr( 'data-wsp-toggle-cust-drawer' ) || '' );
		var $row    = $( this ).closest( 'tr' );
		var $drawer = $( '[data-wsp-cust-drawer="' + uid + '"]' );
		if ( ! $drawer.length ) {
			return;
		}
		var isHidden = $drawer.is( '[hidden]' );
		if ( isHidden ) {
			$drawer.removeAttr( 'hidden' );
			$row.addClass( 'is-expanded' );
		} else {
			$drawer.attr( 'hidden', 'hidden' );
			$row.removeClass( 'is-expanded' );
		}
	} );

	// Loyalty Notifications: Language template sub-tabs.
	$( document ).on( 'click', '[data-wsp-lang-tab]', function () {
		var lang = String( $( this ).data( 'wsp-lang-tab' ) || '' );
		if ( ! lang ) {
			return;
		}
		$( '[data-wsp-lang-tab]' ).removeClass( 'is-active' );
		$( this ).addClass( 'is-active' );
		$( '[data-wsp-lang-pane]' ).attr( 'hidden', 'hidden' );
		$( '[data-wsp-lang-pane="' + lang + '"]' ).removeAttr( 'hidden' );
	} );

	// Loyalty Notifications: Toggle SMTP fields & SMS driver configuration panel.
	$( document ).on( 'change', '[data-wsp-notif-email-mode]', function () {
		var mode = String( $( this ).val() || '' );
		if ( 'custom_smtp' === mode ) {
			$( '[data-wsp-smtp-box]' ).removeAttr( 'hidden' );
		} else {
			$( '[data-wsp-smtp-box]' ).attr( 'hidden', 'hidden' );
		}
	} );

	$( document ).on( 'change', '[data-wsp-sms-driver]', function () {
		var driver = String( $( this ).val() || '' );
		$( '[data-wsp-sms-fields]' ).attr( 'hidden', 'hidden' );
		$( '[data-wsp-sms-fields]' ).each( function () {
			var list = String( $( this ).data( 'wsp-sms-fields' ) || '' ).split( /\s+/ );
			if ( -1 !== list.indexOf( driver ) ) {
				$( this ).removeAttr( 'hidden' );
			}
		} );
	} );

	// Documentation Center: Copy shortcode / hook snippet button.
	$( document ).on( 'click', '[data-wsp-copy]', function () {
		var $btn = $( this );
		var text = String( $btn.attr( 'data-wsp-copy' ) || '' );
		if ( ! text ) {
			return;
		}
		var orig = $btn.data( 'orig-label' ) || $btn.text();
		$btn.data( 'orig-label', orig );
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( function () {
				$btn.text( cfg.copied || 'Copied!' );
				setTimeout( function () {
					$btn.text( orig );
				}, 1500 );
			} );
		} else {
			var ta = document.createElement( 'textarea' );
			ta.value = text;
			document.body.appendChild( ta );
			ta.select();
			document.execCommand( 'copy' );
			document.body.removeChild( ta );
			$btn.text( cfg.copied || 'Copied!' );
			setTimeout( function () {
				$btn.text( orig );
			}, 1500 );
		}
	} );

	// Chunked Batch Processor Console (Smart Indexer & Swatches).
	var batchAborted = false;

	$( document ).on( 'change', '[data-wsp-batch-task]', function () {
		var desc = String( $( this ).find( 'option:selected' ).attr( 'data-desc' ) || '' );
		$( '[data-wsp-batch-desc]' ).text( desc );
	} );

	$( document ).on( 'click', '[data-wsp-batch-stop]', function () {
		batchAborted = true;
		$( this ).prop( 'disabled', true );
	} );

	$( document ).on( 'click', '[data-wsp-batch-start]', function () {
		var $console = $( '#wsp-batch-processor' );
		var nonce    = String( $console.attr( 'data-wsp-batch-nonce' ) || '' );
		var task     = String( $( '[data-wsp-batch-task]' ).val() || 'reindex_all' );
		var size     = parseInt( $( '[data-wsp-batch-size]' ).val() || '40', 10 );
		var $start   = $( '[data-wsp-batch-start]' );
		var $stop    = $( '[data-wsp-batch-stop]' );
		var $prog    = $( '[data-wsp-batch-progress]' );
		var $status  = $( '[data-wsp-batch-status]' );
		var $pct     = $( '[data-wsp-batch-pct]' );
		var $fill    = $( '[data-wsp-batch-fill]' );
		var $log     = $( '[data-wsp-batch-log]' );

		if ( ! cfg.ajaxUrl || ! nonce ) {
			return;
		}

		batchAborted = false;
		$start.prop( 'disabled', true );
		$stop.prop( 'disabled', false ).removeAttr( 'hidden' );
		$prog.removeAttr( 'hidden' );
		$fill.css( 'width', '0%' );
		$pct.text( '0%' );
		$status.text( cfg.batchPreparing || 'Preparing product queue...' );
		$log.empty().append( $( '<div>' ).text( '[init] ' + task + ' (chunk=' + size + ')' ) );

		function appendLog( msg ) {
			$log.append( $( '<div>' ).text( msg ) );
			$log.scrollTop( $log[0].scrollHeight );
		}

		function finishJob( msg ) {
			$start.prop( 'disabled', false );
			$stop.attr( 'hidden', 'hidden' ).prop( 'disabled', false );
			if ( msg ) {
				$status.text( msg );
			}
		}

		function runStep( jobId, offset ) {
			if ( batchAborted ) {
				appendLog( '[stopped] Aborted by administrator.' );
				finishJob( 'Stopped at offset ' + offset );
				return;
			}
			$.post( cfg.ajaxUrl, {
				action: 'wsp_batch_step',
				nonce: nonce,
				job_id: jobId,
				offset: offset
			} ).done( function ( res ) {
				if ( ! res || ! res.success || ! res.data ) {
					var errMsg = ( res && res.data && res.data.message ) ? res.data.message : ( cfg.batchFailed || 'Batch step failed.' );
					appendLog( '[error] ' + errMsg );
					finishJob( errMsg );
					return;
				}
				var d = res.data;
				$fill.css( 'width', String( d.percent ) + '%' );
				$pct.text( String( d.percent ) + '%' );
				$status.text( d.processed + ' / ' + d.total + ' (' + d.elapsed_sec + 's)' );
				appendLog( '[chunk] processed ' + d.processed + '/' + d.total + ' (ok=' + d.chunk_ok + ', fail=' + d.chunk_fail + ')' );

				if ( d.done ) {
					if ( d.stats ) {
						$( '[data-wsp-index-coverage]' ).text( d.stats.indexed_products + ' / ' + d.stats.published_products );
						appendLog( '[done] Indexed: ' + d.stats.indexed_products + ' / ' + d.stats.published_products + ' · Orphans: ' + d.stats.orphaned_rows );
					} else {
						appendLog( '[done] ' + ( cfg.batchDone || 'Completed.' ) );
					}
					finishJob( ( cfg.batchDone || 'Batch operation completed.' ) + ' (' + d.processed + ' / ' + d.total + ')' );
					return;
				}
				runStep( jobId, d.next_offset );
			} ).fail( function () {
				appendLog( '[error] Network or timeout error during step at offset ' + offset );
				finishJob( cfg.batchFailed || 'Batch step failed.' );
			} );
		}

		$.post( cfg.ajaxUrl, {
			action: 'wsp_batch_prepare',
			nonce: nonce,
			task: task,
			batch_size: size,
			chunk_size: size
		} ).done( function ( res ) {
			if ( ! res || ! res.success || ! res.data ) {
				var errMsg = ( res && res.data && res.data.message ) ? res.data.message : ( cfg.batchFailed || 'Could not initialize batch job.' );
				appendLog( '[error] ' + errMsg );
				finishJob( errMsg );
				return;
			}
			var d = res.data;
			appendLog( '[ready] job=' + d.job_id + ' total=' + d.total );
			if ( 0 === parseInt( d.total, 10 ) ) {
				$fill.css( 'width', '100%' );
				$pct.text( '100%' );
				finishJob( d.message || ( cfg.batchDone || 'Nothing to process — index is already clean.' ) );
				return;
			}
			runStep( d.job_id, 0 );
		} ).fail( function () {
			appendLog( '[error] Could not connect to batch prepare endpoint.' );
			finishJob( cfg.batchFailed || 'Batch prepare failed.' );
		} );
	} );

	// Universal Clipboard Copy Button (Shortcodes, Coupon Codes, Diagnostics Reports).
	$( document ).on( 'click', '[data-wsp-copy]', function () {
		var $btn = $( this );
		var text = String( $btn.attr( 'data-wsp-copy' ) || '' );
		if ( ! text ) {
			return;
		}
		var orig = $btn.data( 'wsp-orig-label' ) || $btn.text();
		$btn.data( 'wsp-orig-label', orig );

		function markCopied() {
			$btn.text( cfg.copied || 'Copied ✓' );
			setTimeout( function () {
				$btn.text( orig );
			}, 1800 );
		}

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( markCopied ).catch( function () {
				var $tmp = $( '<textarea readonly>' ).val( text ).css( { position: 'fixed', left: '-9999px' } ).appendTo( 'body' );
				$tmp[0].select();
				try { document.execCommand( 'copy' ); } catch ( e ) {}
				$tmp.remove();
				markCopied();
			} );
		} else {
			var $tmp = $( '<textarea readonly>' ).val( text ).css( { position: 'fixed', left: '-9999px' } ).appendTo( 'body' );
			$tmp[0].select();
			try { document.execCommand( 'copy' ); } catch ( e ) {}
			$tmp.remove();
			markCopied();
		}
	} );

	// Dashboard Global Product Defaults: Sync Color Picker <-> Hex Text Input & Clear Button.
	$( document ).on( 'input change', '[data-wsp-color-picker]', function () {
		var targetId = String( $( this ).attr( 'data-wsp-color-picker' ) || '' );
		if ( targetId ) {
			$( '#' + targetId ).val( $( this ).val() );
		}
	} );

	$( document ).on( 'input', '#wsp-global-product-defaults input[type="text"][id^="wsp_gp_"]', function () {
		var val = String( $( this ).val() || '' ).trim();
		if ( /^#[0-9a-fA-F]{6}$/.test( val ) ) {
			$( '[data-wsp-color-picker="' + this.id + '"]' ).val( val );
		}
	} );

	$( document ).on( 'click', '[data-wsp-color-clear]', function () {
		var targetId = String( $( this ).attr( 'data-wsp-color-clear' ) || '' );
		if ( targetId ) {
			$( '#' + targetId ).val( '' ).trigger( 'focus' );
		}
	} );
} )( window.jQuery );

