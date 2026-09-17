/* Stellar Content Studio — admin */
jQuery(function ($) {
	'use strict';

	var __ = (typeof wp !== 'undefined' && wp.i18n && wp.i18n.__) ? wp.i18n.__ : function (s) { return s; };
	var sprintf = (typeof wp !== 'undefined' && wp.i18n && wp.i18n.sprintf) ? wp.i18n.sprintf : function (s) { return s; };

	function post(action, data) {
		return $.post(ECGB.ajax, $.extend({ action: action, _ajax_nonce: ECGB.nonce }, data));
	}

	function setStatusBadge($row, status) {
		var $cell = $row.find('.ecgb-status-cell');
		if (status === 'pending') {
			$cell.html('<span class="ecgb-badge ecgb-badge-pending">' + __('Pending review', 'stellar-content-studio-for-woocommerce') + '</span>');
		} else if (status === 'applied') {
			$cell.html('<span class="ecgb-badge ecgb-badge-applied">' + __('Applied', 'stellar-content-studio-for-woocommerce') + '</span>');
		} else if (status === 'working') {
			$cell.html('<span class="ecgb-badge ecgb-badge-working">' + __('Generating…', 'stellar-content-studio-for-woocommerce') + '</span>');
		} else if (status === 'error') {
			$cell.html('<span class="ecgb-badge ecgb-badge-error">' + __('Error', 'stellar-content-studio-for-woocommerce') + '</span>');
		}
	}

	/* ----------------------------- Generate ----------------------------- */

	function generateOne(productId) {
		var $row = $('tr[data-id="' + productId + '"]').first();
		setStatusBadge($row, 'working');
		$row.find('.ecgb-generate-one, .ecgb-review-btn').prop('disabled', true);

		return post('ecgb_generate', { product_id: productId })
			.then(function (res) {
				if (res && res.success) {
					setStatusBadge($row, 'pending');
					$row.find('.ecgb-generate-one').text(__('Rewrite Description', 'stellar-content-studio-for-woocommerce')).prop('disabled', false);
					$row.find('.ecgb-review-btn').prop('disabled', false);
				} else {
					setStatusBadge($row, 'error');
					$row.find('.ecgb-generate-one').prop('disabled', false);
					notify($row, (res && res.data && res.data.message) || __('Generation failed.', 'stellar-content-studio-for-woocommerce'), true);
				}
			}, function () {
				setStatusBadge($row, 'error');
				$row.find('.ecgb-generate-one').prop('disabled', false);
				notify($row, __('Request failed (timeout or network). Try again.', 'stellar-content-studio-for-woocommerce'), true);
			});
	}

	$(document).on('click', '.ecgb-generate-one', function () {
		generateOne($(this).closest('tr').data('id'));
	});

	$('#ecgb-check-all').on('change', function () {
		$('.ecgb-check').prop('checked', this.checked);
	});

	$('#ecgb-generate-selected').on('click', function () {
		var ids = $('.ecgb-check:checked').map(function () { return $(this).val(); }).get();
		if (!ids.length) { alert(__('Select at least one product first.', 'stellar-content-studio-for-woocommerce')); return; }

		var $btn = $(this).prop('disabled', true);
		var $progress = $('#ecgb-progress');
		var done = 0;

		// Sequential — one API call at a time to avoid server timeouts.
		ids.reduce(function (chain, id) {
			return chain.then(function () {
				/* translators: 1: current item number, 2: total number of items */
				$progress.text(sprintf(__('Generating %1$d of %2$d…', 'stellar-content-studio-for-woocommerce'), done + 1, ids.length));
				return generateOne(id).then(function () { done++; });
			});
		}, $.Deferred().resolve().promise()).always(function () {
			/* translators: 1: number generated, 2: total selected */
			$progress.text(sprintf(__('Done — %1$d of %2$d generated.', 'stellar-content-studio-for-woocommerce'), done, ids.length));
			$btn.prop('disabled', false);
		});
	});

	/* ------------------------------ Review ------------------------------ */

	function esc(s) {
		return String(s == null ? '' : s)
			.replace(/&/g, '&amp;').replace(/</g, '&lt;')
			.replace(/>/g, '&gt;').replace(/"/g, '&quot;');
	}

	function panelHtml(d) {
		var en = d.en || {}, ar = d.ar || {};
		// Second column reflects whatever language Settings → Translation is
		// actually configured for (name + writing direction) instead of
		// assuming Arabic — only the internal data-f names stay "ar_*" for
		// backward compatibility with how drafts are stored. On a
		// single-language store (no WPML/Polylang/TranslatePress active,
		// ECGB.translationActive false) there's no second language to show at
		// all — Stellar Content Studio only ever generated English for it, so the column is
		// left out rather than showing an always-empty one.
		var translationActive = (typeof ECGB !== 'undefined') ? !!ECGB.translationActive : true;
		var secName = (typeof ECGB !== 'undefined' && ECGB.secLangName) ? ECGB.secLangName : __('Translation', 'stellar-content-studio-for-woocommerce');
		var secDir  = (typeof ECGB !== 'undefined' && ECGB.secLangRtl) ? 'rtl' : 'ltr';
		var secondCol = translationActive ?
			'<div class="ecgb-lang-col" dir="' + secDir + '">' +
				'<h3>' + esc(secName) + '</h3>' +
				'<label>' + __('Product title', 'stellar-content-studio-for-woocommerce') + '</label>' +
				'<input type="text" class="ecgb-f" data-f="ar_title" value="' + esc(ar.title) + '">' +
				'<label>' + __('Focus keyword', 'stellar-content-studio-for-woocommerce') + '</label>' +
				'<input type="text" class="ecgb-f" data-f="ar_kw" value="' + esc(ar.focus_keyword) + '">' +
				'<label>' + __('Short description', 'stellar-content-studio-for-woocommerce') + '</label>' +
				'<textarea class="ecgb-f" data-f="ar_short" rows="3">' + esc(ar.short_description) + '</textarea>' +
				'<label>' + __('Long description (HTML)', 'stellar-content-studio-for-woocommerce') + '</label>' +
				'<textarea class="ecgb-f ecgb-long" data-f="ar_long" rows="14">' + esc(ar.long_description) + '</textarea>' +
			'</div>' : '';
		return '' +
		'<div class="ecgb-grid' + (translationActive ? '' : ' ecgb-grid-single') + '">' +
			'<div class="ecgb-lang-col">' +
				'<h3>' + esc(__('English', 'stellar-content-studio-for-woocommerce')) + '</h3>' +
				'<label>' + __('Focus keyword', 'stellar-content-studio-for-woocommerce') + '</label>' +
				'<input type="text" class="ecgb-f" data-f="en_kw" value="' + esc(en.focus_keyword) + '">' +
				'<label>' + __('Short description', 'stellar-content-studio-for-woocommerce') + '</label>' +
				'<textarea class="ecgb-f" data-f="en_short" rows="3">' + esc(en.short_description) + '</textarea>' +
				'<label>' + __('Long description (HTML)', 'stellar-content-studio-for-woocommerce') + '</label>' +
				'<textarea class="ecgb-f ecgb-long" data-f="en_long" rows="14">' + esc(en.long_description) + '</textarea>' +
			'</div>' +
			secondCol +
		'</div>' +
		'<div class="ecgb-actions">' +
			'<button type="button" class="button ecgb-save-draft">' + __('Save draft', 'stellar-content-studio-for-woocommerce') + '</button> ' +
			'<button type="button" class="button ecgb-apply" data-publish="0">' + __('Apply (keep current status)', 'stellar-content-studio-for-woocommerce') + '</button> ' +
			'<button type="button" class="button button-primary ecgb-apply" data-publish="1">' + __('Apply &amp; publish', 'stellar-content-studio-for-woocommerce') + '</button> ' +
			'<span class="ecgb-panel-msg"></span>' +
		'</div>';
	}

	$(document).on('click', '.ecgb-review-btn', function () {
		var id = $(this).closest('tr').data('id');
		var $reviewRow = $('tr.ecgb-review-row[data-id="' + id + '"]');

		if (!$reviewRow.prop('hidden')) { $reviewRow.prop('hidden', true); return; }

		post('ecgb_get_draft', { product_id: id }).then(function (res) {
			if (res && res.success) {
				$reviewRow.find('.ecgb-review-panel').html(panelHtml(res.data.draft));
				$reviewRow.prop('hidden', false);
			} else {
				alert((res && res.data && res.data.message) || __('Could not load draft.', 'stellar-content-studio-for-woocommerce'));
			}
		});
	});

	function collect($panel, id) {
		var data = { product_id: id };
		$panel.find('.ecgb-f').each(function () {
			data[$(this).data('f')] = $(this).val();
		});
		return data;
	}

	function notify($scope, msg, isError) {
		var $m = $scope.find('.ecgb-panel-msg');
		if (!$m.length) { if (isError) alert(msg); return; }
		$m.text(msg).toggleClass('ecgb-msg-error', !!isError);
		setTimeout(function () { $m.text(''); }, 6000);
	}

	$(document).on('click', '.ecgb-save-draft', function () {
		var $row = $(this).closest('tr.ecgb-review-row');
		var id = $row.data('id');
		post('ecgb_save_draft', collect($row, id)).then(function (res) {
			notify($row, res && res.success ? __('Draft saved.', 'stellar-content-studio-for-woocommerce') : __('Save failed.', 'stellar-content-studio-for-woocommerce'), !(res && res.success));
		});
	});

	$(document).on('click', '.ecgb-apply', function () {
		var publish = $(this).data('publish');
		var $row = $(this).closest('tr.ecgb-review-row');
		var id = $row.data('id');
		var $btns = $row.find('button').prop('disabled', true);

		var data = collect($row, id);
		data.publish = publish;

		post('ecgb_apply', data).then(function (res) {
			$btns.prop('disabled', false);
			if (res && res.success) {
				notify($row, res.data.message, false);
				setStatusBadge($('tr[data-id="' + id + '"]').first(), 'applied');
			} else {
				notify($row, (res && res.data && res.data.message) || __('Apply failed.', 'stellar-content-studio-for-woocommerce'), true);
			}
		}, function () {
			$btns.prop('disabled', false);
			notify($row, __('Request failed.', 'stellar-content-studio-for-woocommerce'), true);
		});
	});

	/* --------------------------- Add Products page --------------------------- */

	var $addTable = $('#ecgb-add-table');
	if ($addTable.length) {
		var rowTpl = $('#ecgb-row-tpl').html();

		function applyPlanRestrictions($row) {
			if (ECGB.isPro) return;
			$row.find('.ecgb-pick-gallery')
				.prop('disabled', true)
				.attr('title', __('Gallery images are a Pro feature. Free plan uses the featured image only.', 'stellar-content-studio-for-woocommerce'));
		}

		function addRow() {
			var $row = $(rowTpl).appendTo($addTable.find('tbody'));
			applyPlanRestrictions($row);
		}
		addRow(); addRow(); addRow();

		$('#ecgb-add-row').on('click', addRow);
		$(document).on('click', '.ecgb-remove-row', function () {
			$(this).closest('tr').remove();
		});

		function thumbsHtml(items) {
			return items.map(function (i) {
				var url = (i.sizes && i.sizes.thumbnail) ? i.sizes.thumbnail.url : i.url;
				return '<img src="' + url + '" alt="">';
			}).join('');
		}

		function openPicker(multiple, onSelect) {
			var frame = wp.media({
				title: multiple ? __('Select gallery images', 'stellar-content-studio-for-woocommerce') : __('Select featured image', 'stellar-content-studio-for-woocommerce'),
				multiple: multiple ? 'add' : false,
				library: { type: 'image' },
				button: { text: __('Use selected', 'stellar-content-studio-for-woocommerce') }
			});
			frame.on('select', function () {
				onSelect(frame.state().get('selection').toJSON());
			});
			frame.open();
		}

		$(document).on('click', '.ecgb-pick-featured', function () {
			var $row = $(this).closest('tr');
			openPicker(false, function (items) {
				if (!items.length) return;
				$row.find('.ecgb-featured-id').val(items[0].id);
				$row.find('.ecgb-featured-thumb').html(thumbsHtml([items[0]]));
			});
		});

		$(document).on('click', '.ecgb-pick-gallery', function () {
			if (!ECGB.isPro) { alert(__('Gallery images are a Pro feature. Upgrade to use more than one photo per product.', 'stellar-content-studio-for-woocommerce')); return; }
			var $row = $(this).closest('tr');
			openPicker(true, function (items) {
				if (!items.length) return;
				$row.find('.ecgb-gallery-ids').val(items.map(function (i) { return i.id; }).join(','));
				$row.find('.ecgb-gallery-thumbs').html(thumbsHtml(items));
			});
		});

		function setAddStatus($row, html) {
			$row.find('.ecgb-add-status').html(html);
		}

		function processRow($row) {
			var name = $.trim($row.find('.ecgb-name').val() || '');
			var featured = $row.find('.ecgb-featured-id').val();
			var gallery = $row.find('.ecgb-gallery-ids').val();

			if (!name) { return $.Deferred().resolve('skipped').promise(); }
			if ($row.data('ecgb-done')) { return $.Deferred().resolve('done').promise(); }

			setAddStatus($row, '<span class="ecgb-badge ecgb-badge-working">' + __('Creating…', 'stellar-content-studio-for-woocommerce') + '</span>');

			return post('ecgb_create_product', {
				name: name,
				featured_id: featured,
				gallery_ids: gallery,
				price: $row.find('.ecgb-price').val(),
				cat_id: $row.find('.ecgb-cat').val()
			}).then(function (res) {
				if (!(res && res.success)) {
					setAddStatus($row, '<span class="ecgb-badge ecgb-badge-error">' +
						((res && res.data && res.data.message) || __('Create failed', 'stellar-content-studio-for-woocommerce')) + '</span>');
					return 'error';
				}
				var pid = res.data.product_id;
				var editLink = res.data.edit_link;
				$row.data('ecgb-pid', pid);
				setAddStatus($row, '<span class="ecgb-badge ecgb-badge-working">' + __('Generating…', 'stellar-content-studio-for-woocommerce') + '</span>');

				return post('ecgb_generate', { product_id: pid }).then(function (gen) {
					if (gen && gen.success) {
						$row.data('ecgb-done', 1);
						setAddStatus($row, '<span class="ecgb-badge ecgb-badge-pending">' + __('Pending review', 'stellar-content-studio-for-woocommerce') + '</span> <a href="' + editLink + '" target="_blank">' + __('edit', 'stellar-content-studio-for-woocommerce') + '</a>');
						return 'done';
					}
					/* translators: %s: error message from the failed generation */
					setAddStatus($row, '<span class="ecgb-badge ecgb-badge-error">' +
						sprintf(__('Created (draft), generation failed: %s', 'stellar-content-studio-for-woocommerce'), (gen && gen.data && gen.data.message) || __('error', 'stellar-content-studio-for-woocommerce')) + '</span> <a href="' + editLink + '" target="_blank">' + __('edit', 'stellar-content-studio-for-woocommerce') + '</a>');
					return 'error';
				}, function () {
					setAddStatus($row, '<span class="ecgb-badge ecgb-badge-error">' + __('Created (draft), generation timed out — regenerate from the Generator page.', 'stellar-content-studio-for-woocommerce') + '</span>');
					return 'error';
				});
			}, function () {
				setAddStatus($row, '<span class="ecgb-badge ecgb-badge-error">' + __('Request failed.', 'stellar-content-studio-for-woocommerce') + '</span>');
				return 'error';
			});
		}

		$('#ecgb-create-generate').on('click', function () {
			var $rows = $addTable.find('tbody tr.ecgb-add-row').filter(function () {
				return $.trim($('.ecgb-name', this).val() || '') !== '';
			});
			if (!$rows.length) { alert(__('Fill in at least one product name.', 'stellar-content-studio-for-woocommerce')); return; }

			var $btn = $(this).prop('disabled', true);
			var $progress = $('#ecgb-add-progress');
			var done = 0, total = $rows.length;

			$rows.toArray().reduce(function (chain, el) {
				return chain.then(function () {
					done++;
					/* translators: 1: current item number, 2: total number of items */
					$progress.text(sprintf(__('Processing %1$d of %2$d…', 'stellar-content-studio-for-woocommerce'), done, total));
					return processRow($(el));
				});
			}, $.Deferred().resolve().promise()).always(function () {
				$progress.text(__('Done.', 'stellar-content-studio-for-woocommerce'));
				$btn.prop('disabled', false);
				$('#ecgb-goto-review').prop('hidden', false);
			});
		});
	}

	/* ------------------------------ Word Preferences ------------------------------ */

	var $wpHidden = $('#ecgb_word_prefs');
	if ($wpHidden.length && $('#ecgb-wp-table').length) {
		var $wpTable = $('#ecgb-wp-table');
		var $wpBody = $wpTable.find('tbody');
		var $wpOther = $('#ecgb-wp-other');
		var wpRowTpl = $('#ecgb-wp-row-tpl').html();

		// Matches the shape most rules already use: "use X instead of Y[, Z…]"
		// (also accepts "or" as a separator, e.g. "…instead of سكيرت or جونلة").
		// Anything that doesn't match this — any language, any punctuation —
		// is left completely alone in the "Other rules" box so nothing typed
		// before this page existed is ever silently dropped.
		var USE_INSTEAD_RE = /^use\s+(.+?)\s+instead of\s+(.+)$/i;

		function addWpRow(useVal, insteadVal) {
			var $row = $(wpRowTpl).appendTo($wpBody);
			$row.find('.ecgb-wp-use').val(useVal || '');
			$row.find('.ecgb-wp-instead').val(insteadVal || '');
			return $row;
		}

		function parseIntoRows(text) {
			$wpBody.empty();
			var otherLines = [];
			String(text || '').split(/\r\n|\r|\n/).forEach(function (line) {
				var trimmed = $.trim(line);
				if (!trimmed) return;
				var m = trimmed.match(USE_INSTEAD_RE);
				if (m) {
					var alts = m[2].split(/\s*,\s*|\s+or\s+/i).filter(Boolean).join(', ');
					addWpRow($.trim(m[1]), alts);
				} else {
					otherLines.push(line);
				}
			});
			$wpOther.val(otherLines.join('\n'));
			if (!$wpBody.children().length) addWpRow('', ''); // always show at least one blank row
		}

		function serialize() {
			var lines = [];
			$wpBody.find('.ecgb-wp-row').each(function () {
				var use = $.trim($(this).find('.ecgb-wp-use').val() || '');
				var instead = $.trim($(this).find('.ecgb-wp-instead').val() || '');
				if (use && instead) lines.push('use ' + use + ' instead of ' + instead);
			});
			var other = $.trim($wpOther.val() || '');
			if (other) lines.push(other);
			$wpHidden.val(lines.join('\n'));
		}

		parseIntoRows($wpHidden.val());

		$('#ecgb-wp-add-row').on('click', function () { addWpRow('', ''); });
		$(document).on('click', '.ecgb-wp-remove-row', function () {
			$(this).closest('tr').remove();
			if (!$wpBody.children().length) addWpRow('', '');
		});

		$wpTable.closest('form').on('submit', serialize);
	}

	/* ----------------------------- License (Settings) ----------------------------- */

	if ($('#ecgb-activate-license').length) {
		$('#ecgb-activate-license').on('click', function () {
			var $btn = $(this).prop('disabled', true);
			var $status = $('#ecgb-license-status').removeClass('ecgb-error').text(__('Activating…', 'stellar-content-studio-for-woocommerce'));
			var key = $.trim($('#ecgb-license-key').val() || '');

			if (!key) {
				$btn.prop('disabled', false);
				$status.addClass('ecgb-error').text(__('Enter a license key.', 'stellar-content-studio-for-woocommerce'));
				return;
			}

			post('ecgb_activate_license', { license_key: key }).then(function (res) {
				if (res && res.success) {
					$status.text(__('Activated — reloading…', 'stellar-content-studio-for-woocommerce'));
					window.location.reload();
				} else {
					$btn.prop('disabled', false);
					$status.addClass('ecgb-error').text((res && res.data && res.data.message) || __('Activation failed.', 'stellar-content-studio-for-woocommerce'));
				}
			}, function () {
				$btn.prop('disabled', false);
				$status.addClass('ecgb-error').text(__('Connection error.', 'stellar-content-studio-for-woocommerce'));
			});
		});
	}
});
