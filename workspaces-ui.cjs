'use strict';
/* Real Chromium + shipped UI scripts against deterministic HTTP fixtures.
 * This verifies client behavior and permissions presentation; it is not a PHP/MySQL integration test. */
const assert = require('node:assert/strict');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '../public');
const requests = [];
const token = 'a'.repeat(64);
const owner = {id:1,name:'Fixture Owner',email:'owner@example.test',role:'admin',active:1};
const editor = {id:2,name:'Fixture Editor',email:'editor@example.test',role:'member',active:1};
let user = owner, loggedIn = true, invitation = null, createdId = 100;
let profile = {full_name:owner.name,display_name:'Fixture creator',workspace_type:'organization',timezone:'Asia/Kolkata',onboarding_completed:true};
let organization = {id:5,name:'Fixture Studio',owner_id:1,current_role:'owner',description:'The studio for this browser test.',seat_limit:5,country:'India',timezone:'Asia/Kolkata',legal_name:'Fixture Studio',website:'https://example.test',industry:'Media',billing_email:owner.email};
let members = [{...owner,role:'owner'},{...editor,role:'member'}], invitations = [];
let teams = [{id:10,name:'General',description:'Shared creative work.',owner_id:1,current_role:'manager',can_manage:true,is_default:1,archived_at:null,publication_count:0,members:[{...owner,role:'manager'},{...editor,role:'editor'}]}];
const engines = {summary:'partial',cleanup:{online:false},branding:{online:true},supervisor:{online:true}};
const account = () => ({name:'Free',remaining:10,limit:10,used:0,reserved:0,email_verified:true,storage_limit:1000,ip_remaining:null,is_owner:user.id===1,organization:organization?{...organization}:null});
const bootstrap = () => ({account:account(),user:{...user},workspace_profile:{...profile},workspace:{profile:{...profile},organization:organization?{...organization}:null,needs_setup:false},security:{enabled:false},retained_videos:10,storage_bytes:0,worker:false,engines,batches:[],presets:[],csrf:'fixture-csrf'});
function state() {
  const pending=invitations.filter(invite=>invite.status==='pending').length;
  return {organization:organization?{...organization}:null,profile:{...profile},members,teams,invitations,activity:[],mail_enabled:false,setup:{personal_billing_active:false,initial_seats:5},permissions:{manage:!!organization&&user.id===1,owner:!!organization&&user.id===1,manage_roles:!!organization&&user.id===1,billing:!!organization&&user.id===1},seats:organization?{limit:5,members:members.length,pending,available:Math.max(0,5-members.length-pending)}:null};
}
function respond(action, data, endpoint) {
  requests.push({action,data});
  if(endpoint==='api.php') {
    if(action==='state')return {setup:false,user:loggedIn?{...user}:null,csrf:'fixture-csrf'};
    if(action==='logout'){loggedIn=false;return {ok:true};}
    if(action==='login'){loggedIn=true;return {ok:true};}
  }
  if(action==='bootstrap')return bootstrap();
  if(action==='organization')return state();
  if(action==='notifications')return {items:[],unread:0,engines};
  if(action==='usage')return {account:account()};
  if(action==='creator.setup'){profile={...profile,...data,workspace_type:'creator',onboarding_completed:true};user={...user,name:data.full_name||user.name};return {ok:true};}
  if(action==='organization.update'){Object.assign(organization,data);return {ok:true};}
  if(action==='organization.create'){organization={id:++createdId,name:data.name,owner_id:user.id,current_role:'owner',seat_limit:5,...data};profile.workspace_type='organization';members=[{...user,role:'owner'}];teams=[{id:++createdId,name:'General',owner_id:user.id,current_role:'manager',can_manage:true,members:[{...user,role:'manager'}],publication_count:0,archived_at:null}];return {ok:true,id:organization.id};}
  if(action==='organization.invite'||action==='organization.invitation.resend'){
    if(action.endsWith('resend')){const old=invitations.find(item=>item.id===data.id);old.status='revoked';data={...data,email:old.email,role:old.role};}
    const invite={id:++createdId,email:data.email,role:data.role,status:'pending',expires_at:'2030-12-02 12:00:00'};invitations.unshift(invite);return {ok:true,id:invite.id,url:base+'/app.php#invite/'+token,email_sent:false,expires_at:invite.expires_at};
  }
  if(action==='organization.invitation.revoke'){invitations.find(item=>item.id===data.id).status='revoked';return {ok:true};}
  if(action==='organization.member.role'){members.find(item=>item.id===data.id).role=data.role;return {ok:true};}
  if(action==='organization.remove'){members=members.filter(item=>item.id!==data.id);return {ok:true};}
  if(action==='organization.team.create'){const team={id:++createdId,...data,owner_id:user.id,current_role:'manager',can_manage:true,archived_at:null,publication_count:0,members:[{...user,role:'manager'}]};teams.push(team);return {ok:true,id:team.id};}
  if(action==='organization.team.update'){Object.assign(teams.find(item=>item.id===data.id),data);return {ok:true};}
  if(action==='organization.team.archive'){teams.find(item=>item.id===data.id).archived_at=data.archived?'2026-12-02 12:00:00':null;return {ok:true};}
  if(action==='organization.team.member'){const team=teams.find(item=>item.id===data.team_id);team.members=team.members.filter(item=>item.id!==data.user_id);if(data.role!=='remove')team.members.push({...members.find(item=>item.id===data.user_id),role:data.role});return {ok:true};}
  if(action==='register'){user={id:11,name:data.name,email:data.email,role:'user',active:1};loggedIn=true;profile={full_name:data.name,display_name:data.name,workspace_type:'creator',timezone:data.timezone||'Asia/Kolkata',onboarding_completed:true};return {ok:true,csrf:'fixture-csrf'};}
  if(action==='invitation.preview')return {organization:{id:21,name:'Invited Studio'},invitation:{email:user.email,role:'member',expires_at:'2030-12-02 12:00:00'},personal_billing_active:false,already_in_organization:false};
  if(action==='invitation.accept'){organization={id:21,name:'Invited Studio',owner_id:77,current_role:'member',seat_limit:5};profile.workspace_type='organization';members=[{...user,role:'member'}];teams=[];return {ok:true};}
  throw new Error('Unexpected API request: '+endpoint+' '+action);
}
const styles=['app.css','studio.css','typography.css','workspace.css','workspace-views.css','workspace-auth.css','revupix-studio.css','workspaces.css','workspace-polish.css'].filter(name=>fs.existsSync(path.join(root,'assets',name)));
const scripts=['pages.js','admin.js','experience.js','suite.js','brand-workspace.js','v8.js','workspace-sample.js','workspaces.js','studio.js'];
const html=`<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">${styles.map(name=>'<link rel="stylesheet" href="assets/'+name+'">').join('')}<style>:root{--brand-background:#0c0815;--brand-surface:#1d152c;--brand-primary:#7312eb;--brand-secondary:#ec559b;--brand-accent:#f4ac52;--brand-on-surface:#f8f5fc;--brand-on-background:#f8f5fc;--brand-font-body:Archivo,Arial,sans-serif;--brand-font-heading:Archivo,Arial,sans-serif;--brand-font-accent:Allura,cursive}</style>${scripts.map(name=>'<script src="assets/'+name+'" defer></script>').join('')}</head><body class="studio-page"><div id="app" data-product-name="Revupix" data-studio-logo="assets/revupix/wordmark.png" data-studio-copy='{"studio_auth_title":"Remove distractions.","studio_auth_accent":"Add your signature.","studio_auth_description":"Your creative workspace."}'></div><div id="toast" role="status"></div><dialog id="dialog"><form id="dialog-form"></form></dialog><dialog id="cleaned-player"></dialog></body></html>`;
let base;
const server=http.createServer(async(req,res)=>{
  try{
    const url=new URL(req.url,'http://localhost');
    const endpoint=path.basename(url.pathname);
    if(endpoint==='api.php'||endpoint==='product-api.php'){
      let body='';for await(const chunk of req)body+=chunk;
      const value=respond(url.searchParams.get('action')||'state',body?JSON.parse(body):undefined,endpoint);
      res.setHeader('Content-Type','application/json');res.end(JSON.stringify(value));return;
    }
    if(endpoint==='app.php'||url.pathname==='/'){res.setHeader('Content-Type','text/html');res.end(html);return;}
    const file=path.resolve(root,'.'+decodeURIComponent(url.pathname));
    if(!file.startsWith(root+path.sep)||!fs.existsSync(file)||!fs.statSync(file).isFile()){res.writeHead(404);res.end();return;}
    const type={'.js':'text/javascript','.css':'text/css','.webp':'image/webp','.png':'image/png','.woff2':'font/woff2','.svg':'image/svg+xml'}[path.extname(file)]||'application/octet-stream';res.setHeader('Content-Type',type);res.end(fs.readFileSync(file));
  }catch(error){res.writeHead(500,{'Content-Type':'application/json'});res.end(JSON.stringify({error:error.message}));}
});
(async()=>{
  await new Promise(resolve=>server.listen(Number(process.env.WORKSPACE_FIXTURE_PORT||0),'0.0.0.0',resolve));base='http://127.0.0.1:'+server.address().port;
  if(process.env.WORKSPACE_FIXTURE_SERVER==='1'){console.log('Workspace fixture ready: '+base+'/app.php#team');return;}
  const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
  const context=await browser.newContext({viewport:{width:1440,height:1000}});const page=await context.newPage();
  const errors=[];page.on('pageerror',error=>errors.push(error.message));
  try{
    await page.goto(base+'/app.php#team');await page.locator('.workspace-hero h2').waitFor();
    assert.equal(await page.locator('.workspace-hero h2').textContent(),'Fixture Studio');
    assert.equal(await page.locator('#worker-status').innerText(),'Processing limited');
    assert.match(await page.locator('#worker-status span').getAttribute('title'),/Cleanup: offline · Branding: online/);
    assert.equal(await page.locator('[data-workspace-role]').count(),1);
    await page.locator('[data-workspace-invite]').first().click();
    await page.locator('#dialog input[name=email]').fill('invitee@example.test');
    await page.locator('#dialog button[type=submit]').click();
    await page.locator('#dialog input[name=invitation_url]').waitFor();
    assert.match(await page.locator('#dialog input[name=invitation_url]').inputValue(),/#invite\/[a-f0-9]{64}$/);
    await page.locator('#close-dialog').click();
    assert.equal(invitations[0].email,'invitee@example.test');
    await page.locator('[data-invitation-revoke]').click();await page.locator('#dialog button[type=submit]').click();await page.waitForFunction(()=>!document.querySelector('#dialog').open);
    assert.equal(invitations[0].status,'revoked');
    await page.locator('.workspace-tabs a[href="#team/settings"]').click();await page.locator('#workspace-settings-form').waitFor();
    await page.locator('#workspace-settings-form input[name=name]').fill('Updated Studio');await page.locator('#workspace-settings-form button[type=submit]').click();
    await page.waitForFunction(()=>document.querySelector('.workspace-hero h2')?.textContent==='Updated Studio');
    assert.equal(await page.locator('.rail-workspace strong').textContent(),'Updated Studio');
    await page.locator('.workspace-tabs a[href="#team/teams"]').click();await page.locator('#workspace-create-team').click();
    await page.locator('#dialog input[name=name]').fill('Social production');await page.locator('#dialog textarea[name=description]').fill('Our channel team');await page.locator('#dialog button[type=submit]').click();
    await page.waitForFunction(()=>document.querySelectorAll('.workspace-team-card').length===2);
    const created=teams.find(team=>team.name==='Social production');assert.ok(created);
    await page.locator('[data-team-open="'+created.id+'"]').click();await page.locator('#workspace-team-add').click();
    await page.locator('#dialog select[name=user_id]').selectOption('2');await page.locator('#dialog select[name=role]').selectOption('reviewer');await page.locator('#dialog button[type=submit]').click();
    await page.waitForFunction(()=>!document.querySelector('#dialog').open);assert.equal(created.members.find(member=>member.id===2).role,'reviewer');
    await page.locator('[data-team-open="'+created.id+'"]').click();await page.locator('#workspace-team-archive').click();await page.locator('#dialog button[type=submit]').click();
    await page.waitForFunction(()=>document.querySelector('[data-team-restore]')!==null);assert.ok(created.archived_at);
    await page.locator('.workspace-archived summary').click();await page.locator('[data-team-restore="'+created.id+'"]').click();await page.locator('#dialog button[type=submit]').click();
    await page.waitForFunction(()=>!document.querySelector('#dialog').open);assert.equal(created.archived_at,null);
    if(process.env.WORKSPACE_SCREENSHOT_DIR){fs.mkdirSync(process.env.WORKSPACE_SCREENSHOT_DIR,{recursive:true});await page.screenshot({path:path.join(process.env.WORKSPACE_SCREENSHOT_DIR,'workspace-teams-desktop.png'),fullPage:true});}
    await page.setViewportSize({width:390,height:844});await page.goto(base+'/app.php#team');await page.locator('.workspace-hero h2').waitFor();
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'Mobile page must not overflow horizontally');
    if(process.env.WORKSPACE_SCREENSHOT_DIR)await page.screenshot({path:path.join(process.env.WORKSPACE_SCREENSHOT_DIR,'workspace-members-mobile.png'),fullPage:true});
    organization=null;members=[];teams=[];invitations=[];profile.workspace_type='creator';
    await page.setViewportSize({width:1440,height:1000});await page.goto(base+'/app.php#team/settings');await page.locator('#workspace-creator-form').waitFor();
    await page.locator('#workspace-creator-form input[name=display_name]').fill('My new studio');await page.locator('#workspace-creator-form button[type=submit]').click();await page.waitForFunction(()=>document.querySelector('.workspace-hero h2')?.textContent==='My new studio');
    assert.equal(profile.display_name,'My new studio');
    await page.goto(base+'/app.php#setup');await page.locator('#workspace-setup-form').waitFor();
    await page.locator('#workspace-setup-form input[value=organization]').check();assert.equal(await page.locator('#workspace-setup-organization').isVisible(),true);
    await page.locator('#workspace-setup-organization input[name=name]').fill('New organization');await page.locator('#workspace-setup-form button[type=submit]').click();
    await page.waitForFunction(()=>document.querySelector('.workspace-hero h2')?.textContent==='New organization');
    organization=null;members=[];teams=[];invitations=[];loggedIn=false;
    await page.goto(base+'/app.php#invite/'+token);await page.locator('#auth-form').waitFor();await page.locator('a[href="#signup"]').click();
    await page.locator('#auth-form input[name=name]').waitFor();assert.equal(await page.locator('input[name=workspace_type]').inputValue(),'creator');
    await page.locator('#auth-form input[name=name]').fill('Invited creator');await page.locator('#auth-form input[name=email]').fill('newmember@example.test');await page.locator('#auth-form input[name=password]').fill('FixturePassword123!');await page.locator('#auth-form button[type=submit]').click();
    await page.locator('#workspace-accept-invite').waitFor();assert.match(page.url(),/#invite\//);assert.match(await page.locator('.workspace-invite-card').innerText(),/Invited Studio/);
    await page.locator('#workspace-accept-invite').click();await page.waitForFunction(()=>location.hash==='#team');await page.locator('.workspace-hero h2').waitFor();
    assert.equal(await page.locator('.workspace-hero h2').textContent(),'Invited Studio');
    assert.equal(await page.locator('[data-workspace-invite]').count(),0,'A member cannot invite organization members');
    assert.equal(await page.locator('[data-workspace-role]').count(),0,'A member cannot change organization roles');
    assert.deepEqual(errors,[]);
    console.log('PASS Chromium workspace UI: roles, invitations, settings, creative teams, archive/restore, creator profile, responsive layout, setup, invite-signup return, membership acceptance, health indicator.');
  }finally{await context.close();await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>{if(process.env.WORKSPACE_FIXTURE_SERVER!=='1')server.close();});
