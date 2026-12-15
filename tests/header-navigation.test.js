const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function initialize() {
	const listeners = {};
	const classes = new Set();
	let expanded = false;
	let toggleClicks = 0;
	let toggleListener;
	const item = {
		querySelector: () => toggle,
		contains: (target) => target !== outside,
		classList: {
			toggle(name, enabled) {
				if (enabled) classes.add(name);
				else classes.delete(name);
			},
			remove: (name) => classes.delete(name),
		},
	};
	function target(submenu = false, member = true) {
		return {
			closest(selector) {
				if (selector === '.dmbc-nav-members') return member ? item : null;
				if (selector === '.wp-block-navigation__submenu-container') return submenu ? item : null;
				return null;
			},
		};
	}
	const label = target();
	const submenu = target(true);
	const outside = target(false, false);
	const toggle = {
		...target(),
		getAttribute: () => expanded ? 'true' : 'false',
		addEventListener: (_event, callback) => { toggleListener = callback; },
		click() {
			toggleClicks++;
			expanded = !expanded;
			toggleListener();
		},
	};
	const document = {
		addEventListener(event, callback) {
			(listeners[event] ??= []).push(callback);
		},
		querySelectorAll: (selector) => selector === '.dmbc-nav-members' || classes.has('is-open') ? [item] : [],
	};
	vm.runInNewContext(
		fs.readFileSync(path.join(__dirname, '../src/header-navigation.js'), 'utf8'),
		{ document }
	);
	listeners.DOMContentLoaded.forEach((callback) => callback());
	return {
		label, submenu, outside, toggle, classes,
		get expanded() { return expanded; },
		get toggleClicks() { return toggleClicks; },
		click(target) {
			let prevented = false;
			const event = { target, preventDefault: () => { prevented = true; } };
			listeners.click.forEach((callback) => callback(event));
			return prevented;
		},
	};
}

test('member dropdown toggles from its label and closes on outside clicks', () => {
	const menu = initialize();
	assert.equal(menu.click(menu.label), true);
	assert.equal(menu.expanded, true);
	assert.equal(menu.classes.has('is-open'), true);
	menu.click(menu.label);
	assert.equal(menu.expanded, false);
	menu.click(menu.label);
	menu.click(menu.outside);
	assert.equal(menu.expanded, false);
	assert.equal(menu.classes.has('is-open'), false);
});

test('submenu links retain navigation and native toggle clicks are not repeated', () => {
	const menu = initialize();
	menu.toggle.click();
	menu.click(menu.toggle);
	assert.equal(menu.toggleClicks, 1);
	assert.equal(menu.expanded, true);
	assert.equal(menu.click(menu.submenu), false);
	assert.equal(menu.toggleClicks, 1);
	assert.equal(menu.classes.has('is-open'), true);
});
