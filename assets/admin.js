/* global wp, viaEditor */
(() => {
	'use strict';

	const panel = document.getElementById('via-panel');
	if (!panel) return;

	const list = panel.querySelector('.via-list');
	const template = panel.querySelector('#via-card-template');
	const field = panel.querySelector('[name="via_videos"]');
	const videos = {};
	const pickers = {};

	function sync() {
		field.value = JSON.stringify(videos);
		field.disabled = false;
		field.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function newKey() {
		let key;
		do {
			const n = window.crypto.getRandomValues(new Uint32Array(1))[0];
			key = 'v' + n.toString(16).padStart(8, '0');
		} while (videos[key]);
		return key;
	}

	// Browsers can drop Persian and Arabic digits before a number input emits its event.
	function digits(value) {
		return value.replace(/[۰-۹٠-٩]/g, digit => digit.charCodeAt(0) & 15).replace(/\D/g, '');
	}

	function chooseFiles(onSelect, multiple) {
		const action = multiple ? 'add' : 'replace';
		if (!pickers[action]) {
			const frame = wp.media({
				title: multiple ? viaEditor.choose : viaEditor.replace,
				button: { text: viaEditor[action] },
				library: { type: 'video' },
				multiple,
			});
			pickers[action] = { frame };
			frame.on('open', () => frame.state().get('selection').reset());
			frame.on('select', () => {
				frame.state().get('selection').each(item => pickers[action].onSelect(item.toJSON()));
				sync();
			});
		}
		pickers[action].onSelect = onSelect;
		pickers[action].frame.open();
	}

	async function copyCode(input) {
		try {
			await navigator.clipboard.writeText(input.value);
			return viaEditor.copied;
		} catch {
			input.focus();
			input.select();
			return document.execCommand?.('copy') ? viaEditor.copied : viaEditor.copyManual;
		}
	}

	function insertCode(code) {
		// In the block editor, insert immediately after the selected block.
		if (wp.blocks && wp.data && document.getElementById('editor')) {
			const editor = wp.data.select('core/block-editor');
			const post = wp.data.select('core/editor');
			if (!editor || post?.getEditorMode?.() === 'text') return false;

			const selected = editor.getSelectedBlockClientId();
			const root = selected ? editor.getBlockRootClientId(selected) : '';
			if (!editor.canInsertBlockType('core/shortcode', root)) return false;
			const index = selected ? editor.getBlockIndex(selected, root) + 1 : editor.getBlockCount(root);
			const block = wp.blocks.createBlock('core/shortcode', { text: code });
			wp.data.dispatch('core/block-editor').insertBlocks([block], index, root);
			return !!editor.getBlock(block.clientId);
		}

		const visual = window.tinymce?.get('content');
		if (visual && !visual.isHidden()) {
			visual.focus();
			visual.insertContent('<p>' + code + '</p>');
			return true;
		}

		const content = document.querySelector('textarea#content');
		if (!content) return false;
		content.setRangeText('\n\n' + code + '\n\n', content.selectionStart, content.selectionEnd, 'end');
		content.dispatchEvent(new Event('input', { bubbles: true }));
		content.focus();
		return true;
	}

	function addCard(key, video, media) {
		const card = template.content.firstElementChild.cloneNode(true);
		const find = selector => card.querySelector(selector);
		const inputs = card.querySelectorAll('[data-field]');
		const width = find('[data-field="width"]');
		const alignments = card.querySelectorAll('[data-align]');
		const preview = find('.via-preview');
		const player = find('video');
		const error = find('.via-error');
		const code = find('.via-code');
		const status = find('.via-status');

		videos[key] = video;
		code.value = '[via_video id="' + key + '"]';
		inputs.forEach(input => { input.value = video[input.dataset.field]; });

		function updateLayout() {
			find('.via-height').hidden = video.mode !== 'fixed';
			find('.via-fit').hidden = video.mode === 'auto';
			alignments.forEach(button => {
				button.setAttribute('aria-pressed', button.dataset.align === video.align);
			});
			player.style.width = video.width + video.unit;
			player.style.height = video.mode === 'fixed' ? video.height + 'px' : 'auto';
			player.style.aspectRatio = video.mode.includes('/') ? video.mode : 'auto';
			player.style.objectFit = video.fit;
			player.style.marginLeft = video.align === 'left' ? '0' : 'auto';
			player.style.marginRight = video.align === 'right' ? '0' : 'auto';
		}

		function showFile() {
			find('.via-name').textContent = media.url ? media.filename : viaEditor.missing;
			find('.via-size').textContent = media.url && media.width && media.height
				? media.width + ' × ' + media.height : '';
			preview.hidden = !media.url;
			player.setAttribute('aria-label', media.filename);
			error.hidden = true;
			if (preview.open && media.url) player.src = media.url;
		}

		preview.addEventListener('toggle', () => {
			if (!preview.open) {
				player.pause();
			} else if (player.getAttribute('src') !== media.url) {
				player.src = media.url;
			}
		});
		player.addEventListener('error', () => {
			error.textContent = viaEditor.noPreview;
			error.hidden = false;
		});

		inputs.forEach(input => {
			const name = input.dataset.field;
			if (input.inputMode === 'numeric') {
				input.addEventListener('input', () => {
					const number = digits(input.value);
					if (number !== input.value) input.value = number;
					if (!input.value) return;
					const max = name === 'width' && video.unit === '%' ? 100 : 7680;
					video[name] = Math.min(max, Math.max(1, Number(number)));
					updateLayout();
					sync();
				});
				input.addEventListener('blur', () => { input.value = video[name]; });
				return;
			}

			input.addEventListener('change', () => {
				video[name] = input.value;
				if (name === 'unit') {
					video.width = video.unit === '%' ? 100 : Math.min(media.width || 720, 7680);
					width.value = video.width;
				}
				updateLayout();
				sync();
			});
		});

		alignments.forEach(button => {
			button.addEventListener('click', () => {
				video.align = button.dataset.align;
				updateLayout();
				sync();
			});
		});
		find('.via-replace').addEventListener('click', () => {
			chooseFiles(file => {
				media = file;
				video.attachment = file.id;
				showFile();
			}, false);
		});
		find('.via-remove').addEventListener('click', () => {
			if (!window.confirm(viaEditor.confirm)) return;
			player.pause();
			card.remove();
			delete videos[key];
			sync();
		});
		code.addEventListener('click', () => code.select());
		find('.via-copy').addEventListener('click', async () => {
			status.textContent = await copyCode(code);
		});
		find('.via-insert').addEventListener('click', () => {
			status.textContent = insertCode(code.value) ? viaEditor.inserted : viaEditor.cannotAdd;
		});

		showFile();
		updateLayout();
		list.appendChild(card);
	}

	Object.entries(JSON.parse(panel.dataset.items)).forEach(([key, item]) => {
		addCard(key, item.video, item.media);
	});

	panel.querySelector('.via-add').addEventListener('click', () => {
		chooseFiles(media => addCard(newKey(), {
			attachment: media.id,
			width: 100, unit: '%',
			mode: 'auto', height: 360,
			align: 'center', fit: 'contain',
		}, media), true);
	});
})();
