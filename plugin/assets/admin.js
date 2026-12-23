/* Panel de Envío por Zonas. El estado completo vive en `settings`; cada campo lo cambia al escribir y se guarda todo junto. */
(function () {
	'use strict';

	const { ajaxUrl, nonce, departments, currency, weightUnit } = window.epzAdmin;
	const root = document.getElementById('epz-admin');
	let settings = window.epzAdmin.settings;
	let dirty = false;

	/** Crea un elemento. Los textos entran como nodos de texto: nada del usuario se interpreta como HTML. */
	function el(tag, props, ...children) {
		const node = document.createElement(tag);
		Object.entries(props || {}).forEach(([key, value]) => {
			if (key in node) node[key] = value; else node.setAttribute(key, value);
		});
		node.append(...children.filter((child) => child !== null && child !== undefined));
		return node;
	}

	function change() { dirty = true; }

	function input(target, key, props) {
		const node = el('input', Object.assign({ type: 'text', value: target[key] ?? '' }, props));
		node.addEventListener('input', () => { target[key] = node.value; change(); });
		return node;
	}
	const number = (target, key, props) => input(target, key, Object.assign({ type: 'number', min: 0, step: 'any', className: 'zone-settings__number' }, props));
	const field = (...children) => el('label', { className: 'zone-settings__field' }, ...children);
	const row = (name, ...children) => el('div', { className: 'zone-settings__row' }, el('span', { className: 'zone-settings__name' }, name), ...children);
	const card = (title, help, ...children) => el('section', { className: 'zone-card' }, el('h2', { className: 'zone-card__title' }, title), el('p', { className: 'zone-card__help' }, help), ...children);
	const button = (text, onclick, className) => el('button', { type: 'button', className: className || 'button', onclick }, text);

	function rateRow(label, rate, emptyText) {
		return row(label,
			field(currency, number(rate, 'price', { placeholder: emptyText, className: 'zone-settings__price', ariaLabel: 'Precio ' + label })),
			field('Días hábiles', number(rate, 'min_days', { step: 1, placeholder: 'mín.', ariaLabel: 'Días mínimos ' + label }), 'a', number(rate, 'max_days', { step: 1, placeholder: 'máx.', ariaLabel: 'Días máximos ' + label })));
	}

	function zoneFields(zone) {
		const free = el('input', { type: 'checkbox', checked: !!zone.free_shipping });
		free.addEventListener('change', () => { zone.free_shipping = free.checked; change(); });
		return [
			rateRow('Estándar', zone.standard, 'No llega'),
			rateRow('Express', zone.express, 'No llega'),
			row('Opciones', field(free, 'Recibe envío gratis'), field('Nota para el cliente', input(zone, 'note', { placeholder: 'Opcional', className: 'regular-text' }))),
		];
	}

	function chip(text, remove) {
		return el('span', { className: 'zone-chip' }, text, el('button', { type: 'button', className: 'zone-chip__remove', ariaLabel: 'Quitar ' + text, onclick: remove }, '×'));
	}

	async function request(action, data) {
		const response = await fetch(ajaxUrl, { method: 'POST', body: new URLSearchParams(Object.assign({ action, nonce }, data)) });
		const result = await response.json();
		if (!result.success) throw new Error(result.data || 'No se pudo completar.');
		return result.data;
	}

	function fill(select, label, items) {
		select.replaceChildren(el('option', { value: '' }, label), ...items.map((item) => el('option', { value: item.id }, item.name)));
		select.disabled = !items.length;
	}

	function districtPicker(zone, refresh) {
		const department = el('select', { ariaLabel: 'Departamento' });
		const province = el('select', { ariaLabel: 'Provincia' });
		const district = el('select', { ariaLabel: 'Distrito' });
		const add = button('Agregar', () => {
			const id = Number(district.value);
			const owner = settings.zones.find((other) => other.districts.some((item) => Number(item.id) === id));
			const name = district.selectedOptions[0].text;
			if (owner) return message(name + ' ya está en ' + (owner === zone ? 'esta zona' : '«' + (owner.name || 'otra zona') + '»') + '.', true);
			zone.districts.push({ id, name });
			change();
			refresh();
		});
		const reset = () => { fill(district, 'Distrito', []); add.disabled = true; };
		async function load(level, parent, select, label) {
			try {
				const items = parent.value ? await request('epz_places', { level, parent: parent.value }) : [];
				fill(select, label, items);
			} catch (error) { message(error.message, true); }
		}
		fill(department, 'Departamento', departments);
		fill(province, 'Provincia', []);
		reset();
		department.addEventListener('change', () => { fill(province, 'Provincia', []); reset(); load('provinces', department, province, 'Provincia'); });
		province.addEventListener('change', () => { reset(); load('districts', province, district, 'Distrito'); });
		district.addEventListener('change', () => { add.disabled = !district.value; });
		return row('Distritos', department, province, district, add);
	}

	function zoneCard(zone) {
		const chips = el('div', { className: 'zone-card__chips' });
		function refresh() {
			chips.replaceChildren(...(zone.districts.length ? zone.districts.map((item) => chip(item.name, () => {
				zone.districts = zone.districts.filter((other) => other !== item);
				change();
				refresh();
			})) : [el('span', { className: 'zone-card__help' }, 'Sin distritos')]));
		}
		refresh();
		return el('section', { className: 'zone-card' },
			el('div', { className: 'zone-card__header' },
				input(zone, 'name', { placeholder: 'Nombre de la zona', className: 'zone-card__name', ariaLabel: 'Nombre de la zona' }),
				button('Eliminar zona', () => {
					if (!window.confirm('¿Eliminar esta zona y sus distritos?')) return;
					settings.zones = settings.zones.filter((other) => other !== zone);
					change();
					render();
				}, 'button button-link-delete')),
			...zoneFields(zone), districtPicker(zone, refresh), chips);
	}

	function dateList(label, key) {
		const list = settings.delivery[key];
		const picker = el('input', { type: 'date', ariaLabel: label });
		const chips = el('div', { className: 'zone-settings__field' });
		function refresh() {
			chips.replaceChildren(...list.map((date) => chip(date.split('-').reverse().join('/'), () => { list.splice(list.indexOf(date), 1); change(); refresh(); })));
		}
		refresh();
		return row(label, picker, button('Agregar', () => {
			if (!picker.value || list.includes(picker.value)) return;
			list.push(picker.value);
			list.sort();
			change();
			refresh();
		}), chips);
	}

	function text(label, key) { return row(label, input(settings.texts, key, { className: 'large-text zone-settings__text', ariaLabel: label })); }

	function showStandard() {
		const box = el('input', { type: 'checkbox', checked: !!settings.free.show_standard });
		box.addEventListener('change', () => { settings.free.show_standard = box.checked; change(); });
		return field(box, 'Mostrar el estándar tachado, sin poder elegirlo');
	}

	function render() {
		const { weight, delivery } = settings;
		const newRate = () => ({ price: '', min_days: '', max_days: '' });
		root.replaceChildren(
			...settings.zones.map(zoneCard),
			button('Agregar zona', () => {
				settings.zones.push({ id: '', name: '', standard: newRate(), express: newRate(), free_shipping: true, note: '', districts: [] });
				change();
				render();
				root.querySelectorAll('.zone-card__name')[settings.zones.length - 1].focus();
			}, 'button zone-settings__add'),
			card('Resto del país', 'Se cobra cuando el distrito no está en ninguna zona. Sin precio, no hay envío a esos distritos.', ...zoneFields(settings.fallback)),
			card('Envío gratis', 'El monto mínimo se pone en el método «Envío gratuito» de WooCommerce. Cuando el pedido lo alcanza, el gratis reemplaza al estándar.',
				row('Estándar', showStandard())),
			card('Peso del paquete', 'Se usa el mayor entre el peso real y el volumétrico. Una regla vacía no se aplica.',
				row('Peso volumétrico', field('Largo × ancho × alto (cm) ÷', number(weight, 'divisor'))),
				row('Recargo', field('Más de', number(weight, 'limit'), weightUnit), field('sube el envío', number(weight, 'surcharge'), '%')),
				row('Cotización a mano', field('Más de', number(weight, 'quote_limit'), weightUnit + ': sin envío a domicilio')),
				row('Aviso', input(weight, 'quote_note', { className: 'large-text zone-settings__text', ariaLabel: 'Aviso de cotización' })),
				row('Enlace', input(weight, 'quote_link', { ariaLabel: 'Texto del enlace', placeholder: 'Texto' }), input(weight, 'quote_url', { type: 'url', className: 'regular-text', ariaLabel: 'Dirección del enlace', placeholder: 'https://wa.me/51…' }))),
			card('Días de entrega', 'Se cuentan de lunes a viernes, sin los feriados nacionales del Perú.',
				row('Hora límite', input(delivery, 'cutoff', { type: 'time', ariaLabel: 'Hora límite' }), 'Después de esta hora, el pedido cuenta desde el siguiente día hábil.'),
				dateList('Días sin despacho', 'closed_days'),
				dateList('Feriados con despacho', 'worked_days')),
			card('Textos', 'Datos disponibles: {desde}, {hasta} y {fecha} en las entregas; {recargo} y {limite} en los de peso.',
				text('Entre dos fechas', 'eta_range'), text('Una fecha', 'eta_single'), text('Mañana', 'eta_tomorrow'), text('Hoy', 'eta_today'), text('Recargo por peso', 'surcharge_note'), text('Estándar reemplazado por el gratis', 'replaced_note'),
				text('Sin distrito elegido', 'notice_district'), text('Distrito sin envío', 'notice_unavailable')),
			footer);
	}

	// ── Guardar, exportar e importar ──
	const status = el('span', { className: 'zone-settings__status', role: 'status' });
	function message(content, isError) {
		status.textContent = content;
		status.classList.toggle('zone-settings__status--error', !!isError);
	}

	const save = button('Guardar cambios', async () => {
		save.disabled = true;
		message('Guardando…');
		try {
			settings = await request('epz_save', { settings: JSON.stringify(settings) });
			dirty = false;
			render();
			message('Cambios guardados.');
		} catch (error) { message(error.message, true); }
		save.disabled = false;
	}, 'button button-primary');

	const file = el('input', { type: 'file', accept: '.json,application/json', hidden: true });
	file.addEventListener('change', async () => {
		try {
			const data = JSON.parse(await file.files[0].text());
			if (data.plugin !== 'envio-por-zonas' || !data.settings || !Array.isArray(data.settings.zones)) throw new Error();
			settings = await request('epz_check', { settings: JSON.stringify(data.settings) });
			change();
			render();
			message('Archivo cargado. Revísalo y guarda los cambios.');
		} catch (error) { message('Ese archivo no es una configuración de Envío por Zonas.', true); }
		file.value = '';
	});

	function exportFile() {
		const url = URL.createObjectURL(new Blob([JSON.stringify({ plugin: 'envio-por-zonas', settings }, null, 2)], { type: 'application/json' }));
		el('a', { href: url, download: 'envio-por-zonas.json' }).click();
		URL.revokeObjectURL(url);
	}

	const footer = el('div', { className: 'zone-settings__footer' }, save, button('Exportar', exportFile), button('Importar', () => file.click()), file, status);

	window.addEventListener('beforeunload', (event) => { if (dirty) event.preventDefault(); });
	render();
})();
