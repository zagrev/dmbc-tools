const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

test('downloaded playlist preserves library-relative paths', async () => {
	const paths = ['./Song A/Part 1.MP3', './#Song B/100% ready.mp3'];
	const link = { dataset: { playlistPaths: JSON.stringify(paths) } };
	let playlistBlob;
	const context = {
		Blob,
		URL: { createObjectURL: (blob) => { playlistBlob = blob; return 'blob:playlist'; } },
		document: {
			addEventListener: (_event, callback) => callback(),
			querySelectorAll: (selector) => selector === '.dmbc-songlist-playlist-download' ? [link] : [],
		},
	};

	vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../src/templates/single-songlist.js'), 'utf8'), context);

	assert.equal(link.href, 'blob:playlist');
	assert.equal(await playlistBlob.text(), '#EXTM3U\n./Song A/Part 1.MP3\n./#Song B/100% ready.mp3\n');
});
