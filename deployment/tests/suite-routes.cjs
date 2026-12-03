const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/../public/assets/suite.js','utf8');
let count=0;
function test(url,expected){
 const location=new URL(url),history={replaceState(_a,_b,value){location.href=new URL(value,location).href;}};
 const ctx=vm.createContext({location,history,URL,document:{addEventListener(){}}});vm.runInContext(source,ctx);
 vm.runInContext('suiteNormalizeEntry()',ctx);
 location.hash='#login';vm.runInContext('suiteAfterAuth()',ctx);
 assert.equal(location.hash,expected);assert.equal(location.origin,'https://studio.example.test');count++;
}
test('https://studio.example.test/app.php#brand/premium/captions','#brand/premium/captions');
test('https://studio.example.test/app.php#brand/project/42','#brand/project/42');
test('https://studio.example.test/app.php?entry=brand#premium/captions','#brand/premium/captions');
test('https://studio.example.test/app.php?entry=brand#project/42','#brand/project/42');
test('https://studio.example.test/app.php?entry=brand#settings','#account');
test('https://studio.example.test/app.php?entry=brand#admin','#admin');
test('https://studio.example.test/app.php?entry=brand#//evil.example','#brand/dashboard');
test('https://studio.example.test/app.php?entry=brand#../../settings','#brand/dashboard');
test('https://studio.example.test/app.php#tools','#tools');
test('https://studio.example.test/app.php#signup','#home');
console.log(`PASS ${count} sign-in return routes, legacy fragments, account forwarding and unsafe destination guards.`);
