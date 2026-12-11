const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function makeList(items, checked = false) {
	const toggle = {
		checked,
		addEventListener: (_event, handler) => { toggle.change = handler; },
	};
	const control = {
		hidden: true,
		querySelector: () => toggle,
	};
	const list = {
		children: items,
		appendChild(item) {
			this.children.splice(this.children.indexOf(item), 1);
			this.children.push(item);
		},
	};
	const content = {
		querySelector: (selector) => selector === '.dmbc-songlist-sort' ? control : list,
	};
	return { content, control, toggle, list };
}

function item(id, name) {
	return {
		id,
		dataset: { songName: name },
		classList: { contains: () => name !== undefined },
	};
}

function initialize(contents) {
	const document = {
		addEventListener: (_event, callback) => callback(),
		querySelectorAll: (selector) => selector === '.dmbc-songlist-content' ? contents : [],
	};
	vm.runInNewContext(
		fs.readFileSync(path.join(__dirname, '../src/templates/single-songlist.js'), 'utf8'),
		{ document, Intl }
	);
}

test('sorting moves preceding notes with songs and restores the original order', () => {
	const items = [
		item('note-z-1'), item('note-z-2'), item('z', 'Zebra'),
		item('note-a'), item('a', 'Alpha'), item('a2', 'alpha'),
		item('ten', 'Song 10'), item('two', 'Song 2'), item('trailing'),
	];
	const original = [...items];
	const { content, control, toggle, list } = makeList(items);
	initialize([content]);
	assert.equal(control.hidden, false);
	toggle.checked = true;
	toggle.change();
	assert.deepEqual(list.children.map((entry) => entry.id), [
		'note-a', 'a', 'a2', 'two', 'ten', 'note-z-1', 'note-z-2', 'z', 'trailing',
	]);
	toggle.checked = false;
	toggle.change();
	assert.deepEqual(list.children, original);
});

test('multiple lists sort independently, including a restored checked toggle', () => {
	const first = makeList([item('z', 'Zebra'), item('a', 'Alpha')], true);
	const second = makeList([item('z2', 'Zebra'), item('a2', 'Alpha')]);
	initialize([first.content, second.content]);
	assert.deepEqual(first.list.children.map((entry) => entry.id), ['a', 'z']);
	assert.deepEqual(second.list.children.map((entry) => entry.id), ['z2', 'a2']);
	second.toggle.checked = true;
	second.toggle.change();
	assert.deepEqual(second.list.children.map((entry) => entry.id), ['a2', 'z2']);
});

test('title sorting ignores leading articles without changing titles or notes', () => {
	const items = [
		item('the-zebra', '  The Zebra'), item('note-apple'), item('an-apple', 'An Apple'),
		item('anthem', 'Anthem'), item('song-10', 'A Song 10'), item('song-2', 'Song 2'),
		item('the', 'The'), item('there', 'There'), item('a-zebra', 'a Zebra'),
	];
	const original = [...items];
	const { content, toggle, list } = makeList(items);
	initialize([content]);
	toggle.checked = true;
	toggle.change();
	assert.deepEqual(list.children.map((entry) => entry.id), [
		'anthem', 'note-apple', 'an-apple', 'song-2', 'song-10', 'the', 'there', 'the-zebra', 'a-zebra',
	]);
	assert.equal(list.children[7].dataset.songName, '  The Zebra');
	toggle.checked = false;
	toggle.change();
	assert.deepEqual(list.children, original);
});
