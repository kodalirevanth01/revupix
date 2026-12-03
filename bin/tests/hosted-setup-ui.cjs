'use strict';
// Run with node tests/hosted-setup-ui.cjs. The API's ownership checks run separately.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../public/assets/studio.js'), 'utf8');
const app = {dataset: {}};
const context = vm.createContext({
  document: {querySelector: selector => selector === '#app' ? app : null},
  window: {addEventListener() {}}, location: new URL('https://studio.example/app.php'), URL, setInterval() {}
});
vm.runInContext(source.replace(/init\(\);\s*$/, ''), context);
function render(state, mode='login') {
  context.fixture = state;
  context.mode = mode;
  vm.runInContext('auth=fixture; renderAuth(mode)', context);
  return app.innerHTML;
}
const filename = 'revupix-owner-' + 'a'.repeat(32) + '.php';
const hosted = render({setup:true, setup_mode:'hosted', setup_proof_file:filename});
assert.ok(hosted.includes(filename));
assert.match(hosted, /local\.php/);
assert.match(hosted, /id="refresh-proof"/);
assert.match(hosted, /id="auth-form"/);
const local = render({setup:true, setup_mode:'local'});
assert.match(local, /Create administrator/);
assert.doesNotMatch(local, /setup-proof|Copy filename/);
const installed = render({setup:false});
assert.match(installed, /Welcome back/);
assert.doesNotMatch(installed, /Create administrator|setup-proof/);
context.location = new URL('http://studio.example/subdir/app.php');
const insecure = render({setup:true, setup_mode:'https_required'});
assert.match(insecure, /https:\/\/studio\.example\/subdir\/app\.php/);
assert.doesNotMatch(insecure, /id="auth-form"|name="password"|proof-filename/);
context.location = new URL('https://studio.example/app.php');
const proxy = render({setup:true, setup_mode:'https_required'});
assert.match(proxy, /trusted reverse proxy/);
assert.doesNotMatch(proxy, /name="password"|Open secure setup/);
console.log('PASS hosted ownership instructions, direct localhost, installed sign-in, HTTP and TLS proxy states.');
