/**
 * SEO Tuning screen — bulk suggest/save for SEO title, meta description,
 * focus keyword, and image alt text.
 *
 * Dynamic values (AJAX URL, nonce, translated strings) are supplied by
 * wp_localize_script() as the `ECGB_SEO` global (see ECGB_SEO::assets()
 * in includes/class-ecgb-seo.php) — this file itself is static, no PHP.
 */
( function() {
	'use strict';

	var AJAX  = ECGB_SEO.ajax;
	var NONCE = ECGB_SEO.nonce;
	var I18N  = ECGB_SEO.i18n;

	var status = document.getElementById( 'ecgb-seo-status' );

	function rowData( tr ) {
		var altField = tr.querySelector( '.es-alt' );
		return {
			id: tr.getAttribute( 'data-id' ),
			img_id: tr.getAttribute( 'data-img-id' ),
			name: tr.querySelector( '.es-name' ).value,
			seo_title: tr.querySelector( '.es-title' ).value,
			meta_description: tr.querySelector( '.es-desc' ).value,
			focus_keyword: tr.querySelector( '.es-kw' ).value,
			alt_text: altField ? altField.value : ''
		};
	}
	function markDirty( tr ) { tr.style.background = '#fff8e5'; }

	function refreshCounts( tr ) {
		tr.querySelectorAll( '.es-count' ).forEach( function( span ) {
			var max = parseInt( span.getAttribute( 'data-max' ), 10 );
			var field = span.closest( 'label' ).nextElementSibling;
			var len = field ? field.value.length : 0;
			span.textContent = '(' + len + '/' + max + ')';
			span.style.color = len > max ? '#b32d2e' : '#787c82';
		} );
	}
	document.querySelectorAll( '#ecgb-seo-table tbody tr' ).forEach( function( tr ) {
		refreshCounts( tr );
		tr.querySelectorAll( 'input,textarea' ).forEach( function( el ) {
			el.addEventListener( 'input', function() { markDirty( tr ); refreshCounts( tr ); } );
		} );
	} );

	async function suggest( tr ) {
		var st = tr.querySelector( '.es-row-status' );
		st.textContent = I18N.thinking; st.style.color = '#787c82';
		var fd = new FormData();
		fd.append( 'action', 'ecgb_seo_suggest' );
		fd.append( '_nonce', NONCE );
		fd.append( 'id', tr.getAttribute( 'data-id' ) );
		try {
			var res = await fetch( AJAX, { method: 'POST', body: fd, credentials: 'same-origin' } );
			var json = await res.json();
			if ( ! json.success ) { st.textContent = json.data || I18N.error; st.style.color = '#b32d2e'; return; }
			var d = json.data;
			if ( d.name ) { tr.querySelector( '.es-name' ).value = d.name; }
			if ( d.seo_title ) { tr.querySelector( '.es-title' ).value = d.seo_title; }
			if ( d.meta_description ) { tr.querySelector( '.es-desc' ).value = d.meta_description; }
			if ( d.focus_keyword ) { tr.querySelector( '.es-kw' ).value = d.focus_keyword; }
			if ( d.alt_text ) { var altF = tr.querySelector( '.es-alt' ); if ( altF ) altF.value = d.alt_text; }
			markDirty( tr ); refreshCounts( tr );
			st.textContent = I18N.suggested; st.style.color = '#00733e';
		} catch ( e ) { st.textContent = I18N.requestFailed; st.style.color = '#b32d2e'; }
	}

	document.querySelectorAll( '.es-suggest' ).forEach( function( btn ) {
		btn.addEventListener( 'click', function() { suggest( btn.closest( 'tr' ) ); } );
	} );

	document.getElementById( 'ecgb-seo-suggest-all' ).addEventListener( 'click', async function() {
		var rows = Array.from( document.querySelectorAll( '#ecgb-seo-table tbody tr' ) );
		for ( var i = 0; i < rows.length; i++ ) {
			status.textContent = I18N.suggestingOf.replace( '%1$d', i + 1 ).replace( '%2$d', rows.length );
			await suggest( rows[ i ] );
		}
		status.textContent = I18N.doneReview;
	} );

	document.getElementById( 'ecgb-seo-save-all' ).addEventListener( 'click', async function() {
		var rows = Array.from( document.querySelectorAll( '#ecgb-seo-table tbody tr' ) ).map( rowData );
		status.textContent = I18N.saving;
		var fd = new FormData();
		fd.append( 'action', 'ecgb_seo_save' );
		fd.append( '_nonce', NONCE );
		fd.append( 'rows', JSON.stringify( rows ) );
		try {
			var res = await fetch( AJAX, { method: 'POST', body: fd, credentials: 'same-origin' } );
			var json = await res.json();
			if ( json.success ) {
				status.textContent = I18N.productsSaved.replace( '%d', json.data.saved );
				document.querySelectorAll( '#ecgb-seo-table tbody tr' ).forEach( function( tr ) { tr.style.background = ''; } );
			} else {
				status.textContent = json.data || I18N.saveFailed;
			}
		} catch ( e ) { status.textContent = I18N.saveReqFailed; }
	} );
} )();
