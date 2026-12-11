/* Settings screen: color mode, ranges, category rules and live preview. */
(function ($) {
	'use strict';

	var MAX_RANGES = 10;
	var FALLBACK_COLOR = '#d63638';
	var $rules;
	var nextIndex = 0;

	// Translatable texts (PHP delivers them with wp_localize_script).
	var I18N = (window.vosDbAdmin && window.vosDbAdmin.i18n) || {};

	function rangeText(from, to) {
		return (I18N.rangeLabel || '{from}% \u2013 {to}%').replace('{from}', from).replace('{to}', to);
	}

	function clamp(value, min, max) {
		return Math.min(max, Math.max(min, value));
	}

	/* ---------- Percentage ranges ---------- */

	// Same split as VOS_DB_Settings::ranges(): contiguous integers covering 1-100.
	function computeRanges(n) {
		var out = [];
		var prev = 0;
		for (var i = 1; i <= n; i++) {
			var end = Math.floor((i * 100) / n);
			out.push([prev + 1, end]);
			prev = end;
		}
		return out;
	}

	function setBadgeColor($scope, color) {
		$scope.find('.vos-db-badge').each(function () {
			this.style.setProperty('--vos-db-color', color);
		});
	}

	function updateRanges() {
		var n = clamp(parseInt($('#vos-db-range-count').val(), 10) || 1, 1, MAX_RANGES);
		var ranges = computeRanges(n);

		$('.vos-db-range-row').each(function () {
			var $row = $(this);
			var i = parseInt($row.data('index'), 10);

			if (i > n) {
				$row.hide();
				return;
			}

			$row.show();
			$row.find('.vos-db-range-label').text(rangeText(ranges[i - 1][0], ranges[i - 1][1]));
			$row.find('.vos-db-badge__text').text('-' + ranges[i - 1][1] + '%');
		});
	}

	/* ---------- Live preview ---------- */

	function setClasses($el, remove, add) {
		var classes = ($el.attr('class') || '').split(/\s+/).filter(function (c) {
			return c && !remove(c);
		});
		if (add) {
			classes.push(add);
		}
		$el.attr('class', classes.join(' '));
	}

	// Same calculation as VOS_DB_Settings::range_index().
	function rangeColor(percent) {
		var n = clamp(parseInt($('#vos-db-range-count').val(), 10) || 1, 1, MAX_RANGES);
		var index = clamp(Math.ceil((percent * n) / 100), 1, n);
		return $('.vos-db-range-row[data-index="' + index + '"] .vos-db-color').val() || FALLBACK_COLOR;
	}

	function categoryColor() {
		var term = $('#vos-db-live-cat').val();
		if (term && term !== 'default') {
			var $rule = $rules.children('.vos-db-rule').filter(function () {
				return String($(this).data('term')) === term;
			});
			if ($rule.length) {
				return $rule.find('.vos-db-color').val() || FALLBACK_COLOR;
			}
		}
		return $('#vos-db-cat-default').val() || FALLBACK_COLOR;
	}

	function buildCategorySelect() {
		var $select = $('#vos-db-live-cat');
		var previous = $select.val();

		$select.empty().append($('<option>').val('default').text(I18N.noRule || 'No rule (default color)'));
		$rules.children('.vos-db-rule').each(function () {
			$select.append(
				$('<option>')
					.val(String($(this).data('term')))
					.text($(this).find('.vos-db-rule-name').text())
			);
		});

		$select.val($select.find('option[value="' + previous + '"]').length ? previous : 'default');
	}

	function updatePreview() {
		var $stage = $('.vos-db-live-stage');
		var $badge = $stage.find('.vos-db-badge');
		if (!$badge.length) {
			return;
		}

		var mode = $('.vos-db-mode:checked').val();
		var percent = clamp(parseInt($('#vos-db-live-percent').val(), 10) || 25, 1, 100);

		// Shape (also in the range table thumbnails).
		var shape = $('input[name$="[shape]"]:checked').val();
		var shapes = $('input[name$="[shape]"]')
			.map(function () {
				return 'vos-db-badge--' + this.value;
			})
			.get();
		$stage.add('.vos-db-ranges').find('.vos-db-badge').each(function () {
			setClasses(
				$(this),
				function (c) {
					return shapes.indexOf(c) !== -1;
				},
				shape ? 'vos-db-badge--' + shape : ''
			);
		});

		// Animation.
		var animation = $('input[name$="[animation]"]:checked').val();
		setClasses(
			$badge,
			function (c) {
				return c.indexOf('vos-db-badge--anim-') === 0;
			},
			animation && animation !== 'none' ? 'vos-db-badge--anim-' + animation : ''
		);

		// Typography: CSS variables on the stage.
		var fonts = (window.vosDbAdmin && window.vosDbAdmin.fonts) || {};
		var family = fonts[$('#vos-db-font-family').val()];
		var fontStyle = $('#vos-db-font-style').val();
		var size = clamp(parseInt($('#vos-db-font-size').val(), 10) || 14, 10, 32);
		$stage[0].style.setProperty('--vos-db-font-size', size + 'px');
		if (family) {
			$stage[0].style.setProperty('--vos-db-font-family', family);
		}
		$stage[0].style.setProperty('--vos-db-font-weight', fontStyle === 'bold' ? '700' : '400');
		$stage[0].style.setProperty('--vos-db-font-style', fontStyle === 'italic' ? 'italic' : 'normal');

		// Color and text.
		$badge[0].style.setProperty('--vos-db-color', mode === 'category' ? categoryColor() : rangeColor(percent));
		$badge.find('.vos-db-badge__text').text('-' + percent + '%');

		$('.vos-db-live-cat-field').toggle(mode === 'category');
	}

	/* ---------- Category rules ---------- */

	function refreshRules() {
		var used = {};
		$rules.children('.vos-db-rule').each(function (i) {
			$(this).find('.vos-db-rule-order').text(i + 1 + '.');
			used[String($(this).data('term'))] = true;
		});

		var $select = $('#vos-db-rule-select');
		$select.find('option').each(function () {
			$(this).prop('disabled', !!used[this.value]);
		});

		var $first = $select.find('option:not(:disabled)').first();
		$select.val($first.length ? $first.val() : '');
		$('#vos-db-rule-add').prop('disabled', !$first.length);

		$('.vos-db-rules-empty').toggle($rules.children('.vos-db-rule').length === 0);

		buildCategorySelect();
		updatePreview();
	}

	function addRule() {
		var $option = $('#vos-db-rule-select option:selected');
		if (!$option.length || $option.prop('disabled')) {
			return;
		}

		var name = $('<div>').text($option.text()).html();
		var color = $('#vos-db-cat-default').val();
		if (!/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/.test(color || '')) {
			color = FALLBACK_COLOR;
		}
		var html = $('#vos-db-rule-template')
			.html()
			.replace(/__INDEX__/g, nextIndex++)
			.replace(/__TERM__/g, $option.val())
			.replace(/__NAME__/g, name)
			.replace(/__COLOR__/g, color);

		var $row = $(html);
		$rules.append($row);
		$row.find('.vos-db-color').wpColorPicker(colorOptions);
		refreshRules();
	}

	/* ---------- Color mode ---------- */

	function updateMode() {
		var mode = $('.vos-db-mode:checked').val();
		$('.vos-db-panel-range').toggle(mode === 'range');
		$('.vos-db-panel-category').toggle(mode === 'category');
		updatePreview();
	}

	/* ---------- Color pickers ---------- */

	var colorOptions = {
		change: function (event, ui) {
			var color = ui.color.toString();
			$(event.target).val(color);
			setBadgeColor($(event.target).closest('.vos-db-range-row'), color);
			updatePreview();
		},
		clear: function () {
			setTimeout(updatePreview, 0);
		}
	};

	$(function () {
		// Range table thumbnails: initial color.
		$('.vos-db-range-row').each(function () {
			var $row = $(this);
			setBadgeColor($row, $row.find('.vos-db-color').val());
		});

		$('.vos-db-color').wpColorPicker(colorOptions);

		$('#vos-db-range-count').on('input change', updateRanges);
		updateRanges();

		// Categories.
		$rules = $('#vos-db-rules');
		nextIndex = $rules.children('.vos-db-rule').length;

		$rules.sortable({
			handle: '.vos-db-rule-handle',
			axis: 'y',
			placeholder: 'vos-db-rule-placeholder',
			update: refreshRules
		});
		$rules.on('click', '.vos-db-rule-remove', function () {
			$(this).closest('.vos-db-rule').remove();
			refreshRules();
		});
		$('#vos-db-rule-add').on('click', addRule);

		// Any change in the form or in the test controls updates the preview.
		$('#vos-db-form').on('input change', updatePreview);
		$('#vos-db-live-percent, #vos-db-live-cat').on('input change', updatePreview);
		$('.vos-db-mode').on('change', updateMode);

		refreshRules();
		updateMode();
	});
})(jQuery);
