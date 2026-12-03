'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const storage = new Map();
const selections = new Map();
const calls = [];
const account = {name:'Free', remaining:0, limit:10, used:10, reserved:0, email_verified:false, storage_limit:1000};
const user = {id:17, role:'creator', name:'Test Creator', email:'fixture@example.test'};
const fixtures = {
  bootstrap:{account, user, retained_videos:10, storage_bytes:0},
  billing:{account, subscriptions:[], providers:{stripe:false}, plans:[{id:1, name:'Creator', monthly_videos:300, price_minor:0, currency:'INR'}]},
  'billing.invoices':{invoices:[]},
  devices:{devices:[]}, watch:{folders:[]}, 'security.state':{enabled:false},
  support:{tickets:[]}, 'support.create':{ok:true},
  notifications:{items:[], unread:0},
  organization:{organization:null}, workflows:{workflows:[], runs:[], projects:[]}
};
function node(selector) {
  if (!storage.has(selector)) storage.set(selector, {innerHTML:'', isConnected:true, addEventListener(event, handler) {this['on' + event] = handler;}});
  return storage.get(selector);
}
const context = vm.createContext({
  state:fixtures.bootstrap, view:'billing', location:{hash:'#billing'}, window:{},
  document:{}, $:node, $$:selector => selections.get(selector) || [], on:(selector, event, fn) => node(selector)['on' + event] = fn,
  api:async (action, data) => {calls.push({action,data}); return fixtures[action];},
  esc:value => String(value ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('"','&quot;'),
  money:(v,c) => c + (v/100), number:n => Number(n || 0).toLocaleString(), niceDate:v => v || '',
  field:(name,key,value) => name + ': ' + value, selectField:(name,key,options,value) => name + ': ' + value,
  heading:(name,desc,action='') => '<h1>' + name + '</h1>' + desc + action,
  passwordConfirmation:'password', toast() {}, act:fn => fn()
});
const run = code => vm.runInContext(code, context);
for (const name of ['pages.js','experience.js','v8.js']) {
  run(fs.readFileSync(path.join(__dirname,'../public/assets',name),'utf8'));
}
const main = () => node('#main').innerHTML;
const plan = fixtures.billing.plans[0];
(async () => {
  const ask = {dataset:{askPlan:'1'}};
  selections.set('[data-ask-plan]',[ask]);
  context.modal = (...args) => {context.lastModal=args;};
  await run('renderBilling()');
  assert.match(main(),/Ask about Creator/);
  assert.doesNotMatch(main(),/Price being configured|disabled/);
  ask.onclick();
  assert.match(context.lastModal[1], /Category: billing/);
  await context.lastModal[3]({category:'billing',subject:'Plan enquiry',body:'Please send the plan price.'});
  assert.equal(calls.at(-1).action,'support.create');
  assert.equal(calls.at(-1).data.media_id,0);
  account.organization = null;
  plan.price_minor = 14900;
  fixtures.billing.providers.stripe = true;
  await run('renderBilling()');
  assert.match(main(),/data-plan="1"/);
  plan.kind = 'organization';
  await run('renderBilling()');
  assert.match(main(),/href="#team">Create organization/);
  account.organization = {owner_id:42};
  await run('renderBilling()');
  assert.match(main(),/href="#team">View your organization/);
  account.organization.owner_id = user.id;
  await run('renderBilling()');
  assert.match(main(),/data-plan="1"/);
  await run('renderAccount()');
  assert.match(main(),/id="change-password"/);
  assert.match(main(),/id="new-device"/);
  assert.match(node('#account-security').innerHTML,/id="enable-mfa"/);
  assert.match(node('#account-preferences').innerHTML,/id="notify-email"/);
  await run('renderTeam()');
  assert.match(main(),/id="create-team"/);
  assert.match(main(),/href="#brand\/reviews"/);
  fixtures.organization = {organization:{owner_id:17,name:'Example',seat_limit:4},members:[user],invitations:[]};
  await run('renderTeam()');
  assert.match(main(),/id="invite-member"/);
  await run('renderNotifications()');
  assert.match(main(),/caught up/);
  assert.doesNotMatch(main(),/id="read-all"/);
  fixtures.notifications = {unread:1,items:[{id:2,title:'Example',body:'Ready',kind:'batch',link:'#batch/2'}]};
  await run('renderNotifications()');
  assert.match(main(),/data-open-notice="2" data-link="#batch\/2"/);
  assert.match(main(),/id="read-all"/);
  await run('renderSupport()');
  assert.match(main(),/No open conversations yet/);
  assert.doesNotMatch(main(),/<table>/);
  await run('renderWorkflows()');
  assert.match(main(),/Automatic cleanup/);
  fixtures.workflows = {default:5,projects:[],workflows:[{id:5,name:'Launch kit',definition:'{"captions":true,"formats":["source"]}'}],runs:[{id:3, name:'sample',status:'processing',project_id:7}]};
  await run('renderWorkflows()');
  assert.match(main(),/data-default-workflow="0"/);
  assert.match(main(),/data-cancel-workflow="3"/);
  assert.match(main(),/href="#brand\/project\/7"/);
  console.log('PASS plan enquiries and checkout eligibility, account security, team roles, inbox, support and workflow states');
})().catch(error => { console.error(error); process.exitCode=1; });
