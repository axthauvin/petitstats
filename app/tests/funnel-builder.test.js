const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const context = { console };
context.window = context;
vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../dashboard/src/assets/js/funnels.js'), 'utf8'), context);
const page = context.FunnelsPage;
page.data = {
  pages: ['/', '/blog', '/blog/first', '/blog/second', '/magasins', '/pricing'],
  events: ['Signup'],
};

/** The value Enter picks for what was typed, on a step already holding `step`. */
function picked(typed, step = { type: 'pageview', value: '' }) {
  const { options } = page.searchOptions(typed);
  return options[page.defaultOption(options, step, typed.trim())]?.value;
}

test('Enter keeps what was typed in a step', () => {
  assert.equal(picked('/blog/*'), '/blog/*');
  assert.equal(picked('/blog/*', { type: 'pageview', value: '/blog/*' }), '/blog/*');
  assert.equal(picked('/blog'), '/blog');
  assert.equal(picked('/'), '/');
  assert.equal(picked('signup'), 'Signup');
  assert.equal(picked('/not-yet'), '/not-yet');
});

test('Enter completes a partial name', () => {
  assert.equal(picked('mag'), '/magasins');
  assert.equal(picked('/blo'), '/blog');
});

test('a folder suggests the group of its pages', () => {
  assert.equal(picked('/blog/'), '/blog/*');
  assert.equal(page.suggestedGroup('/blog'), '/blog/*');
  assert.equal(page.suggestedGroup('/pricing'), null);
  assert.equal(page.suggestedGroup('/'), null);
});

test('Enter never changes a step while its list is only browsed', () => {
  assert.equal(picked(''), undefined);
  assert.equal(picked('', { type: 'pageview', value: '/magasins' }), '/magasins');
});
