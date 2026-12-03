'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = name => fs.readFileSync(path.join(__dirname, '..', 'public', name), 'utf8');
const app = read('app.php');
const handoff = read('assets/site.js');
const version = /src="assets\/studio\.js\?v=([^"]+)"/.exec(app)[1];
for (const asset of ['studio', 'v8', 'workspace-sample']) {
  assert.ok(handoff.includes('assets/' + asset + '.js?v=' + version), asset + ' handoff cache version');
}
assert.match(handoff, new RegExp('assets/revupix-studio\\.css\\?v=' + version.replaceAll('.', '\\.')));
assert.match(app, /brand_head\(/);
assert.match(read('studio-shell.php'), /data-studio-logo=/);
const node = {dataset: {productName:'Sample <maker>', studioLogo:'brand-logo.php?slot=studio&v=revision', studioCopy:'{"studio_home_title":"Client home"}'}};
const sandbox = vm.createContext({document:{querySelector:()=>node,addEventListener(){}},window:{addEventListener(){}},setInterval(){}});
vm.runInContext(read('assets/studio.js').replace(/init\(\);\s*$/, ''),sandbox);
const markup = vm.runInContext('studioLockup()',sandbox);
assert.match(markup,/alt="Sample &lt;maker&gt;"/);
assert.match(markup,/brand-logo\.php\?slot=studio&amp;v=revision/);
assert.match(markup,/By Revuteck/);
assert.equal(vm.runInContext('studioWelcomeCopy().studio_home_title',sandbox),'Client home');
console.log('PASS direct and website studio entries share cache versions, escaped saved identity and editable welcome text.');
