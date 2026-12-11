/* Ribbon campaign edit screen: live preview and color pickers. */
(function ($) {
	'use strict';

	$(function () {
		var ribbon = document.getElementById('vos-db-ribbon-preview');
		if (!ribbon) {
			return;
		}

		function update() {
			ribbon.textContent = $('#vos-db-text').val() || (window.vosDbCampaign && window.vosDbCampaign.placeholder) || 'Ribbon text';
			ribbon.style.setProperty('--vos-db-ribbon-bg', $('#vos-db-bg').val() || '#d63638');
			ribbon.style.setProperty('--vos-db-ribbon-fg', $('#vos-db-fg').val() || '#ffffff');
		}

		var options = {
			change: function (event, ui) {
				$(event.target).val(ui.color.toString());
				update();
			},
			clear: function () {
				setTimeout(update, 0);
			}
		};

		$('#vos-db-bg, #vos-db-fg').wpColorPicker(options);
		$('#vos-db-text').on('input', update);
		update();
	});
})(jQuery);
