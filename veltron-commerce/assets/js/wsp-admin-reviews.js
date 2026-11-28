(function( $ ) {
	'use strict';

	if ( typeof window.wspAdminReviewsData === 'undefined' ) {
		return;
	}

	var cfg  = window.wspAdminReviewsData;
	var i18n = cfg.i18n || {};

	function showNotice( msg, isError ) {
		var $n = $( '.wsp-adm-notice' );
		if ( ! $n.length ) {
			return;
		}
		$n.toggleClass( 'is-error', !! isError ).text( msg ).removeAttr( 'hidden' );
		clearTimeout( showNotice._t );
		showNotice._t = setTimeout( function() {
			$n.attr( 'hidden', 'hidden' );
		}, 4500 );
	}

	function syncCountsAndSidebarBadge( counts, pendingCount ) {
		if ( counts && typeof counts === 'object' ) {
			$.each( counts, function( k, val ) {
				var $badge = $( '.wsp-adm-tab-count[data-count-key="' + k + '"]' );
				if ( $badge.length ) {
					$badge.text( String( val ) );
					if ( 'pending' === k ) {
						$badge.toggleClass( 'is-pending', Number( val ) > 0 );
					}
				}
			} );
		}
		if ( typeof pendingCount !== 'undefined' && null !== pendingCount ) {
			var $menuBadge = $( '#toplevel_page_wsp-reviews-media .awaiting-mod' );
			if ( $menuBadge.length ) {
				var cnt = Number( pendingCount ) || 0;
				$menuBadge.find( '.pending-count' ).text( String( cnt ) );
				$menuBadge.toggle( cnt > 0 );
			}
		}
	}

	function postAdminAction( payload ) {
		return $.ajax( {
			url: cfg.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: $.extend( { action: 'wsp_admin_review_action', nonce: cfg.nonce }, payload )
		} );
	}

	function buildStarsHtml( rating ) {
		var r = parseInt( rating, 10 ) || 0;
		if ( r <= 0 ) {
			return '';
		}
		var out = '<span class="wsp-adm-stars">';
		for ( var s = 1; s <= 5; s++ ) {
			out += '<span class="dashicons ' + ( s <= r ? 'dashicons-star-filled is-on' : 'dashicons-star-empty' ) + '"></span>';
		}
		out += '</span>';
		return out;
	}

	function updateCardStatusVisuals( $card, statusRaw ) {
		var cls   = 'is-pending';
		var label = i18n.pendingLabel || 'Pending';
		if ( '1' === statusRaw ) {
			cls   = 'is-approved';
			label = i18n.approvedLabel || 'Approved';
		} else if ( 'spam' === statusRaw ) {
			cls   = 'is-spam';
			label = i18n.spamLabel || 'Spam';
		} else if ( 'trash' === statusRaw ) {
			cls   = 'is-trash';
			label = i18n.trashLabel || 'Trash';
		}

		$card.attr( 'data-status', statusRaw )
			.removeClass( 'is-approved is-pending is-spam is-trash' )
			.addClass( cls );

		$card.find( '.wsp-adm-status-pill' )
			.removeClass( 'is-approved is-pending is-spam is-trash' )
			.addClass( cls )
			.text( label );

		var $primaryBtn = $card.find( '.wsp-act-status' ).first();
		if ( $primaryBtn.length ) {
			if ( '1' === statusRaw ) {
				$primaryBtn.attr( 'data-target-status', 'hold' )
					.removeClass( 'button-primary' )
					.html( '<span class="dashicons dashicons-hidden"></span> ' + ( i18n.unapproveBtn || 'Unapprove' ) );
			} else {
				$primaryBtn.attr( 'data-target-status', 'approve' )
					.addClass( 'button-primary' )
					.html( '<span class="dashicons dashicons-yes-alt"></span> ' + ( i18n.approveBtn || 'Approve' ) );
			}
		}
	}

	function removeMediaTileFromDom( commentId, mediaId ) {
		var $card = $( '.wsp-adm-card[data-comment-id="' + commentId + '"]' );
		$card.find( '.wsp-adm-media-tile[data-media-id="' + mediaId + '"]' ).fadeOut( 180, function() {
			$( this ).remove();
			if ( ! $card.find( '.wsp-adm-media-tile' ).length ) {
				$card.find( '.wsp-adm-media-grid' ).remove();
			}
		} );
		$( '.wsp-ed-media-list .wsp-adm-media-tile[data-media-id="' + mediaId + '"]' ).remove();
		if ( ! $( '.wsp-ed-media-list .wsp-adm-media-tile' ).length ) {
			$( '.wsp-ed-media-wrap' ).attr( 'hidden', 'hidden' );
		}
		$( '.wsp-wp-mb-card[data-media-id="' + mediaId + '"]' ).fadeOut( 180, function() {
			$( this ).remove();
		} );
	}

	// 1. Approve / Unapprove / Spam / Trash single review
	$( document ).on( 'click', '.wsp-act-status', function() {
		var $btn   = $( this );
		var $card  = $btn.closest( '.wsp-adm-card' );
		var cid    = parseInt( $card.attr( 'data-comment-id' ), 10 ) || 0;
		var target = String( $btn.attr( 'data-target-status' ) || '' );
		if ( ! cid || ! target ) {
			return;
		}

		$card.addClass( 'is-busy' );
		postAdminAction( {
			task: 'set_status',
			comment_id: cid,
			status: target
		} ).done( function( res ) {
			if ( res && res.success && res.data ) {
				updateCardStatusVisuals( $card, String( res.data.status || '0' ) );
				syncCountsAndSidebarBadge( res.data.counts, res.data.pending_count );
				showNotice( i18n.saved || 'Changes saved.', false );
			} else {
				showNotice( ( res && res.data && res.data.message ) ? res.data.message : ( i18n.errorGeneric || 'Error' ), true );
			}
		} ).fail( function() {
			showNotice( i18n.errorGeneric || 'Error', true );
		} ).always( function() {
			$card.removeClass( 'is-busy' );
		} );
	} );

	// 2. Delete Review Forever (+ ALL attached photos & videos)
	$( document ).on( 'click', '.wsp-act-delete', function() {
		var $card = $( this ).closest( '.wsp-adm-card' );
		var cid   = parseInt( $card.attr( 'data-comment-id' ), 10 ) || 0;
		if ( ! cid ) {
			return;
		}
		if ( ! window.confirm( i18n.confirmDeleteReview || 'Permanently delete this review and all attached media?' ) ) {
			return;
		}

		$card.addClass( 'is-busy' );
		postAdminAction( {
			task: 'delete_review',
			comment_id: cid
		} ).done( function( res ) {
			if ( res && res.success && res.data ) {
				syncCountsAndSidebarBadge( res.data.counts, res.data.pending_count );
				$card.slideUp( 200, function() {
					$( this ).remove();
				} );
				showNotice( i18n.saved || 'Review and media deleted.', false );
			} else {
				$card.removeClass( 'is-busy' );
				showNotice( ( res && res.data && res.data.message ) ? res.data.message : ( i18n.errorGeneric || 'Error' ), true );
			}
		} ).fail( function() {
			$card.removeClass( 'is-busy' );
			showNotice( i18n.errorGeneric || 'Error', true );
		} );
	} );

	// 3. Delete single photo/video attachment permanently (card tile, modal tile, lightbox, or native WP Edit Comment metabox)
	function handleSingleMediaDelete( cid, mid, onDone ) {
		if ( ! cid || ! mid ) {
			return;
		}
		if ( ! window.confirm( i18n.confirmDeleteMedia || 'Delete this photo/video permanently?' ) ) {
			return;
		}
		postAdminAction( {
			task: 'delete_media',
			comment_id: cid,
			media_id: mid
		} ).done( function( res ) {
			if ( res && res.success && res.data ) {
				removeMediaTileFromDom( cid, mid );
				syncCountsAndSidebarBadge( res.data.counts );
				showNotice( i18n.saved || 'Media deleted.', false );
				if ( typeof onDone === 'function' ) {
					onDone();
				}
			} else {
				showNotice( ( res && res.data && res.data.message ) ? res.data.message : ( i18n.errorGeneric || 'Error' ), true );
			}
		} ).fail( function() {
			showNotice( i18n.errorGeneric || 'Error', true );
		} );
	}

	$( document ).on( 'click', '.wsp-adm-media-del', function( e ) {
		e.stopPropagation();
		var $btn = $( this );
		handleSingleMediaDelete(
			parseInt( $btn.attr( 'data-comment-id' ), 10 ) || 0,
			parseInt( $btn.attr( 'data-media-id' ), 10 ) || 0
		);
	} );

	$( document ).on( 'click', '.wsp-mb-delete-media', function() {
		var $btn = $( this );
		handleSingleMediaDelete(
			parseInt( $btn.attr( 'data-comment-id' ), 10 ) || 0,
			parseInt( $btn.attr( 'data-media-id' ), 10 ) || 0
		);
	} );

	// 4. Media Preview Lightbox
	var $lightbox = $( '.wsp-adm-lightbox' );
	var activeLbMedia = null;

	function closeAllModals() {
		$( '.wsp-adm-modal' ).attr( 'hidden', 'hidden' );
		$lightbox.find( '.wsp-adm-lb-stage' ).empty();
		activeLbMedia = null;
	}

	$( document ).on( 'click', '[data-adm-close]', closeAllModals );
	$( document ).on( 'keydown', function( e ) {
		if ( 'Escape' === e.key ) {
			closeAllModals();
		}
	} );

	$( document ).on( 'click', '.wsp-adm-media-preview', function() {
		var raw = $( this ).attr( 'data-media-json' );
		if ( ! raw ) {
			return;
		}
		var item;
		try {
			item = JSON.parse( raw );
		} catch ( err ) {
			return;
		}
		activeLbMedia = item;
		var $stage = $lightbox.find( '.wsp-adm-lb-stage' ).empty();
		if ( 'video' === item.type ) {
			$stage.append(
				$( '<video controls autoplay playsinline></video>' ).attr( 'src', item.url )
			);
		} else {
			$stage.append(
				$( '<img alt="" />' ).attr( 'src', item.url )
			);
		}
		$lightbox.find( '.wsp-adm-lb-author' ).text( item.author || '' );
		$lightbox.find( '.wsp-adm-lb-prod' ).text( item.product || '' );
		$lightbox.removeAttr( 'hidden' );
	} );

	$( document ).on( 'click', '.wsp-adm-lb-delete', function() {
		if ( ! activeLbMedia ) {
			return;
		}
		handleSingleMediaDelete(
			parseInt( activeLbMedia.comment_id, 10 ) || 0,
			parseInt( activeLbMedia.id, 10 ) || 0,
			closeAllModals
		);
	} );

	// 5. Edit Review Modal
	var $editModal = $( '.wsp-adm-edit-modal' );

	$( document ).on( 'click', '.wsp-act-edit', function() {
		var $card = $( this ).closest( '.wsp-adm-card' );
		var cid   = parseInt( $card.attr( 'data-comment-id' ), 10 ) || 0;
		if ( ! cid ) {
			return;
		}

		$editModal.find( '.wsp-ed-cid' ).val( cid );
		$editModal.find( '.wsp-ed-author' ).val( $card.attr( 'data-author' ) || '' );
		$editModal.find( '.wsp-ed-email' ).val( $card.attr( 'data-email' ) || '' );
		$editModal.find( '.wsp-ed-rating' ).val( $card.attr( 'data-rating' ) || '0' );
		$editModal.find( '.wsp-ed-status' ).val( $card.attr( 'data-status' ) || '0' );
		$editModal.find( '.wsp-ed-content' ).val( $card.attr( 'data-content' ) || '' );

		var $mediaWrap = $editModal.find( '.wsp-ed-media-wrap' );
		var $mediaList = $editModal.find( '.wsp-ed-media-list' ).empty();
		var $tiles     = $card.find( '.wsp-adm-media-tile' );

		if ( $tiles.length ) {
			$tiles.each( function() {
				$mediaList.append( $( this ).clone() );
			} );
			$mediaWrap.removeAttr( 'hidden' );
		} else {
			$mediaWrap.attr( 'hidden', 'hidden' );
		}

		$editModal.removeAttr( 'hidden' );
		$editModal.find( '.wsp-ed-content' ).trigger( 'focus' );
	} );

	$( document ).on( 'submit', '.wsp-adm-edit-form', function( e ) {
		e.preventDefault();
		var $form = $( this );
		var $save = $form.find( '.wsp-ed-save' );
		var cid   = parseInt( $form.find( '.wsp-ed-cid' ).val(), 10 ) || 0;
		if ( ! cid ) {
			return;
		}

		var origSaveLabel = $save.text();
		$save.prop( 'disabled', true ).text( i18n.saving || 'Saving...' );
		postAdminAction( {
			task: 'edit_review',
			comment_id: cid,
			author: $form.find( '.wsp-ed-author' ).val(),
			email: $form.find( '.wsp-ed-email' ).val(),
			rating: $form.find( '.wsp-ed-rating' ).val(),
			status: $form.find( '.wsp-ed-status' ).val(),
			content: $form.find( '.wsp-ed-content' ).val()
		} ).done( function( res ) {
			if ( res && res.success && res.data ) {
				var d     = res.data;
				var $card = $( '.wsp-adm-card[data-comment-id="' + cid + '"]' );
				$card.attr( 'data-author', d.author || '' )
					.attr( 'data-email', d.email || '' )
					.attr( 'data-rating', String( d.rating || 0 ) )
					.attr( 'data-content', d.raw_content || '' );
				$card.find( '.wsp-adm-author-name' ).text( d.author || '' );
				$card.find( '.wsp-adm-email' ).text( d.email || '' );
				$card.find( '.wsp-adm-content' ).html( d.content_html || '' );
				$card.find( '.wsp-adm-rating-row' ).attr( 'data-rating-display', String( d.rating || 0 ) ).html( buildStarsHtml( d.rating || 0 ) );
				updateCardStatusVisuals( $card, String( d.status || '0' ) );
				syncCountsAndSidebarBadge( d.counts, d.pending_count );
				closeAllModals();
				showNotice( i18n.saved || 'Changes saved.', false );
			} else {
				showNotice( ( res && res.data && res.data.message ) ? res.data.message : ( i18n.errorGeneric || 'Error' ), true );
			}
		} ).fail( function() {
			showNotice( i18n.errorGeneric || 'Error', true );
		} ).always( function() {
			$save.prop( 'disabled', false ).text( origSaveLabel );
		} );
	} );

	// 6. Select All & Bulk Actions
	$( document ).on( 'change', '.wsp-adm-select-all', function() {
		var checked = $( this ).is( ':checked' );
		$( '.wsp-adm-row-check' ).prop( 'checked', checked );
	} );

	$( document ).on( 'click', '.wsp-adm-bulk-apply', function() {
		var action = String( $( '.wsp-adm-bulk-select' ).val() || '' );
		var ids    = [];
		$( '.wsp-adm-row-check:checked' ).each( function() {
			var v = parseInt( $( this ).val(), 10 );
			if ( v > 0 ) {
				ids.push( v );
			}
		} );

		if ( ! action || ! ids.length ) {
			showNotice( i18n.selectItemsFirst || 'Please select at least one review first.', true );
			return;
		}

		if ( 'delete_forever' === action && ! window.confirm( i18n.confirmBulkDeleteReviews || 'Permanently delete selected reviews and media?' ) ) {
			return;
		}
		if ( 'delete_media' === action && ! window.confirm( i18n.confirmBulkDeleteMedia || 'Delete attached media from selected reviews?' ) ) {
			return;
		}

		var $btn = $( this ).prop( 'disabled', true );
		postAdminAction( {
			task: 'bulk',
			bulk_action: action,
			comment_ids: ids
		} ).done( function( res ) {
			if ( res && res.success ) {
				window.location.reload();
			} else {
				showNotice( ( res && res.data && res.data.message ) ? res.data.message : ( i18n.errorGeneric || 'Error' ), true );
			}
		} ).fail( function() {
			showNotice( i18n.errorGeneric || 'Error', true );
		} ).always( function() {
			$btn.prop( 'disabled', false );
		} );
	} );
})( jQuery );
