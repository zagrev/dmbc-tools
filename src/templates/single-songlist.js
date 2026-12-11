document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('.dmbc-songlist-playlist-download').forEach((link) => {
		const rawPaths = link.dataset.playlistPaths;
		if (!rawPaths) {
			return;
		}

		let paths;
		try {
			paths = JSON.parse(rawPaths);
		} catch (_error) {
			return;
		}

		if (!Array.isArray(paths) || paths.length === 0) {
			return;
		}

		const playlist = ['#EXTM3U', ...paths].join('\n') + '\n';
		const blob = new Blob([playlist], { type: 'audio/x-mpegurl;charset=utf-8' });
		link.href = URL.createObjectURL(blob);
	});
});
