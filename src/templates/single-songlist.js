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
});
