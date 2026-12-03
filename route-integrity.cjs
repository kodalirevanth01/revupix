'use strict';
/** Contract checks for feature-directory navigation and browser entry points. No database required. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const context = vm.createContext({document:{addEventListener(){}}, location:new URL('https://studio.example.test/public/app.php'), URL});
vm.runInContext(read('public/assets/suite.js'), context);
const catalogue = read('app/features.php');
const rows = catalogue.split('\n').filter(line => /^\s*\['/.test(line));
assert.equal(rows.length, 31, 'Review the public feature catalogue when its size changes.');
const routeSource = read('public/assets/studio.js');
let destinations = 0;
for (const row of rows) {
  const id = /^\s*\['([^']+)'/.exec(row)?.[1];
  const route = /'(#[^']+|extension\.php)'/.exec(row)?.[1];
  assert.ok(route, id + ' must have a navigable destination');
  if (route.startsWith('#brand/')) {
    const brandRoute = route.slice('#brand/'.length);
    assert.equal(vm.runInContext('suiteBrandRoute(' + JSON.stringify(brandRoute) + ')', context), brandRoute, id + ' silently fell back to dashboard');
  } else if (route.startsWith('#')) {
    const view = route.slice(1).split('/')[0];
    assert.ok(routeSource.includes("view==='" + view + "'"), id + ' has no main route handler');
  } else {
    assert.ok(fs.existsSync(path.join(root, 'public', route)), id + ' endpoint is missing');
  }
  destinations++;
}
let assets = 0;
for (const [entry, served] of [['public/app.php','public'],['public/index.php','public'],['modules/brand/public/index.php','public/brand']]) {
  for (const match of read(entry).matchAll(/(?:src|href)="([^"?]+)(?:\?[^\"]*)?"/g)) {
    const value = match[1];
    if (!/\.(js|css)$/.test(value) || /^(https?:|#|<)/.test(value)) continue;
    assert.ok(fs.existsSync(path.resolve(root, served, value)), entry + ' points at missing asset ' + value);
    assets++;
  }
}
// Redirects must preserve request bodies; all targets stay in the canonical public directory.
for (const filename of ['api.php','product-api.php','file.php','download.php','backup-download.php']) {
  const source = read(filename);
  assert.ok(source.includes("'Location: public/" + filename + "'"), filename + ' must target its public counterpart');
  assert.match(source, /true,\s*307/, filename + ' must preserve POST requests');
  assert.match(source, /strpbrk\(\$query, "\\r\\n"\)/, filename + ' must reject raw header separators');
  assert.doesNotMatch(source, /require[^\n]+\.\.\/app/, filename + ' must not include from outside its application');
}
console.log(`PASS ${destinations} catalogue destinations, ${assets} browser assets, and five canonical endpoint redirects (static redirect contract; PHP execution requires the host).`);
