/* Caja «Pío» del editor: elegir el audio o el GPX en la biblioteca de medios. */
(function ($) {
	$(document).on('click', '.pio-elegir', function (e) {
		e.preventDefault();
		var campo = document.getElementById($(this).data('campo'));
		var tipo = $(this).data('tipo');
		var marco = wp.media({ title: $(this).text(), multiple: false, library: tipo ? { type: tipo } : {} });
		marco.on('select', function () {
			var a = marco.state().get('selection').first().toJSON();
			campo.value = a.id;
		});
		marco.open();
	});
})(jQuery);
