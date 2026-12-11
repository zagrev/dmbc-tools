document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('.dmbc-songlist-content').forEach((content) => {
		const control = content.querySelector('.dmbc-songlist-sort');
		const list = content.querySelector('.dmbc-songlist-items');
		if (!control || !list) {
			return;
		}

		const toggle = control.querySelector('.dmbc-songlist-sort-toggle');
		const originalItems = Array.from(list.children);
		const groups = [];
		let notes = [];
		originalItems.forEach((item) => {
			if (item.classList.contains('dmbc-songlist-song')) {
				const name = item.dataset.songName.trim().replace(/^(?:a|an|the)\s+/i, '');
				groups.push({ song: item, notes, name, index: groups.length });
				notes = [];
			} else {
				notes.push(item);
			}
		});
		const trailingNotes = notes;
		const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });

		const updateOrder = () => {
			const items = toggle.checked
				? [...groups].sort((a, b) => collator.compare(a.name, b.name) || a.index - b.index)
					.flatMap((group) => [...group.notes, group.song]).concat(trailingNotes)
				: originalItems;
			items.forEach((item) => list.appendChild(item));
		};
		toggle.addEventListener('change', updateOrder);
		if (toggle.checked) {
			updateOrder();
		}
		control.hidden = false;
	});

	document.querySelectorAll('.dmbc-songlist-playlist-download').forEach((link) => {
		const rawUrls = link.dataset.playlistUrls;
		if (!rawUrls) {
			return;
		}

		let urls;
		try {
			urls = JSON.parse(rawUrls);
		} catch (_error) {
			return;
		}

		if (!Array.isArray(urls) || urls.length === 0) {
			return;
		}

		const playlistUrls = urls.map((url) => new URL(url, window.location.origin).href);
		const playlist = ['#EXTM3U', ...playlistUrls].join('\n') + '\n';
		const blob = new Blob([playlist], { type: 'audio/x-mpegurl;charset=utf-8' });
		link.href = URL.createObjectURL(blob);
	});
});
