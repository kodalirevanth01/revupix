'use strict';
/* Frontend contract tests using shipped functions and deterministic API/DOM doubles. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const nodes=new Map(), selections=new Map(), requests=[];
function node(key){if(!nodes.has(key))nodes.set(key,{innerHTML:'',textContent:'',value:'',checked:false,open:true,elements:{user_id:{value:'2',addEventListener(){}},role:{value:'editor'}},close(){this.open=false;},addEventListener(event,fn){this['on'+event]=fn;},querySelector(){return node('submit');},querySelectorAll(){return[];}});return nodes.get(key);}
const owner={id:1,name:'Owner Name',email:'owner@example.test',active:1};
const member={id:2,name:'Member Name',email:'member@example.test',active:1,role:'member'};
const otherAdmin={id:3,name:'Other Admin',email:'admin@example.test',active:1,role:'admin'};
let fixtures={};
const bootstrap={user:owner,account:{name:'Free',is_owner:false},batches:[],workspace_profile:{display_name:'Creator Studio',timezone:'Asia/Kolkata',onboarding_completed:true}};
const context=vm.createContext({
  state:bootstrap,auth:{user:owner},view:'team',location:{hash:'#team'},window:{isSecureContext:false},navigator:{},document:{},suiteAuthReturn:'',
  $:node,$$:selector=>selections.get(selector)||[],on:(selector,event,fn)=>node(selector)['on'+event]=fn,
  api:async(action,data,query)=>{requests.push({action,data,query});if(fixtures[action] instanceof Error)throw fixtures[action];return fixtures[action]??{ok:true};},
  esc:value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
  number:value=>Number(value||0).toLocaleString(),niceDate:value=>value||'',
  field:(label,name,value='',type='text',extra='')=>`<label>${label}<input name="${name}" type="${type}" value="${String(value).replaceAll('"','&quot;')}" ${extra}></label>`,
  selectField:(label,name,choices,value)=>`<label>${label}<select name="${name}">${choices.map(([v,l])=>`<option value="${v}" ${String(v)===String(value)?'selected':''}>${l}</option>`).join('')}</select></label>`,
  checkbox:(label,name,checked)=>`<label><input type="checkbox" name="${name}" ${checked?'checked':''}>${label}</label>`,
  heading:(title,description)=>`<h1>${title}</h1><p>${description}</p>`,
  studioIcon:()=>'<svg></svg>',studioProductName:()=>'Revupix',updateUsage(){},toast(){},setTimeout:fn=>fn(),
  modal:(title,body,label,callback)=>{context.lastModal={title,body,label,callback};},
  formValues:form=>form.values||{}
});
const run=source=>vm.runInContext(source,context);
for(const name of ['pages.js','workspaces.js'])run(fs.readFileSync(path.join(__dirname,'../public/assets',name),'utf8'));
const main=()=>node('#main').innerHTML;
const orgFixture=()=>({organization:{id:5,name:'Studio <script>alert(1)</script>',owner_id:1,current_role:'owner',country:'India',timezone:'Asia/Kolkata'},profile:bootstrap.workspace_profile,members:[{...owner,role:'owner'},member,otherAdmin],invitations:[{id:9,email:'new@example.test',role:'member',status:'pending',expires_at:'2030-12-02 12:00:00'}],teams:[{id:15,name:'General',owner_id:1,current_role:'manager',can_manage:true,description:'Shared work',members:[{...owner,role:'manager'},member],publication_count:0}],permissions:{manage:true,owner:true,manage_roles:true,billing:true},seats:{limit:5,members:3,pending:1,available:1},setup:{personal_billing_active:false},activity:[],mail_enabled:false});
let checks=0;
function check(value,label){assert.ok(value,label);checks++;}
(async()=>{
  fixtures={organization:{organization:null,profile:bootstrap.workspace_profile,permissions:{manage:false,owner:false},setup:{},teams:[]}};
  await run('renderTeam()');
  check(main().includes('Creator Studio'),'Creator workspace name is displayed');
  check(main().includes('workspace-create-organization'),'Creator has real organization setup action');
  check(!main().includes('data-workspace-role='),'Creator has no organization member actions');
  context.creatorChecklist={organization:null,profile:bootstrap.workspace_profile,setup:{brand_kits:0}};
  check(/href="#brand\/brands" class="workspace-step "/.test(run('workspaceSteps(creatorChecklist)')),'Creator brand checklist stays incomplete before saving a brand kit');
  context.creatorChecklist.setup.brand_kits=1;
  check(/href="#brand\/brands" class="workspace-step is-done"/.test(run('workspaceSteps(creatorChecklist)')),'Creator brand checklist completes after a saved brand kit');
  fixtures.organization=orgFixture();await run('renderTeam()');
  check(main().includes('Studio &lt;script&gt;alert(1)&lt;/script&gt;')&&!main().includes('<script>alert'),'Organization names are escaped');
  check(main().includes('data-workspace-role="2"'),'Owner can change ordinary member role');
  check(!main().includes('data-workspace-role="1"'),'Owner cannot edit their own ownership role');
  check(main().includes('data-invitation-revoke="9"'),'Pending invitation can be revoked');
  check(main().includes('1 pending'),'Pending seats are shown');
  const roleButton={dataset:{workspaceRole:'2'}};selections.set('[data-workspace-role]',[roleButton]);
  run('bindWorkspaceMemberControls(workspaceData)');roleButton.onclick();
  await context.lastModal.callback({role:'admin'});
  check(requests.some(r=>r.action==='organization.member.role'&&r.data.id===2&&r.data.role==='admin'),'Role action sends scoped member id and requested role');
  selections.clear();
  const adminData=orgFixture();adminData.permissions={manage:true,owner:false,manage_roles:false};adminData.organization.current_role='admin';context.state={...bootstrap,user:{...owner,id:4}};fixtures.organization=adminData;
  await run('renderTeam()');
  check(!main().includes('data-workspace-role='),'Organization administrators cannot change roles');
  check(!main().includes('data-workspace-remove="3"'),'Organization administrators cannot remove another administrator');
  check(main().includes('data-workspace-remove="2"'),'Organization administrator can remove a regular member');
  run('showWorkspaceInvite(workspaceData)');
  check(!context.lastModal.body.includes('<option value="admin"'),'Administrator cannot invite another administrator');
  fixtures['organization.invite']={ok:true,url:'https://example.test/app.php#invite/'+'a'.repeat(64),email_sent:false,email_error:'Mail is unavailable. Copy the link.'};
  await context.lastModal.callback({email:'invitee@example.test',role:'member'});
  check(requests.some(r=>r.action==='organization.invite'&&r.data.email==='invitee@example.test'),'Invitation action sends email and role');
  check(context.lastModal.body.includes('Mail is unavailable. Copy the link.'),'Email failures retain the usable invitation link');
  const memberData=orgFixture();memberData.permissions={manage:false,owner:false,manage_roles:false};memberData.organization.current_role='member';context.state={...bootstrap,user:member};fixtures.organization=memberData;
  await run('renderTeam()');
  check(!main().includes('data-workspace-invite'),'Members cannot invite others');
  check(!main().includes('data-workspace-remove='),'Members cannot remove others');
  context.location.hash='#team/settings';await run('renderTeam()');
  check(main().includes('class="workspace-fields" disabled'),'Organization settings are read-only for ordinary members');
  check(main().includes('id="workspace-leave"'),'Nonowners can leave');
  context.state=bootstrap;fixtures.organization=orgFixture();context.location.hash='#team';fixtures.organization.seats.available=0;await run('renderTeam()');
  check(main().includes('data-workspace-invite disabled'),'No seats disables new invitations');
  check(main().includes('All seats are in use or reserved'),'Full seat capacity has actionable guidance');
  context.location.hash='#team/teams';await run('renderTeam()');
  check(main().includes('id="workspace-create-team"')&&main().includes('data-team-open="15"'),'Organization owner can create and manage creative teams');
  run('showWorkspaceCreativeTeam(workspaceData,workspaceData.teams[0])');
  check(context.lastModal.body.includes('workspace-team-archive'),'Organization owner can archive creative teams');
  check(context.lastModal.body.includes('workspace-team-ownership'),'Team owner has a transfer-ownership link');
  node('#workspace-team-edit').onclick();await context.lastModal.callback({name:'Renamed team',description:'Updated description'});
  check(requests.some(r=>r.action==='organization.team.update'&&r.data.id===15&&r.data.name==='Renamed team'),'Creative team editing carries team id and data');
  run('showWorkspaceOrganizationCreate({},true)');
  check(context.lastModal.body.includes('acknowledge_personal_billing')&&context.lastModal.body.includes('required'),'Existing personal billing requires explicit acknowledgement');
  fixtures.organization={organization:null,profile:bootstrap.workspace_profile,permissions:{manage:false,owner:false},setup:{},teams:[]};
  fixtures.bootstrap=bootstrap;fixtures['invitation.preview']={organization:{name:'Invited Studio'},invitation:{email:owner.email,role:'member',expires_at:'2030-12-02 12:00:00'},personal_billing_active:true};
  context.location.hash='#invite/'+'a'.repeat(64);await run('renderWorkspaceInvitation("'+ 'a'.repeat(64) +'")');
  check(main().includes('Invited Studio')&&main().includes('workspace-accept-invite'),'Invitation preview identifies the actual organization');
  node('input[name="acknowledge_personal_billing"]').checked=false;
  await node('#workspace-accept-invite').onclick({currentTarget:{disabled:false}});
  check(node('#workspace-invite-error').textContent.includes('Confirm that you understand'),'Invitation acceptance is blocked until continuing personal billing is acknowledged');
  node('input[name="acknowledge_personal_billing"]').checked=true;
  await node('#workspace-accept-invite').onclick({currentTarget:{disabled:false}});
  check(requests.some(r=>r.action==='invitation.accept'&&r.data.token==='a'.repeat(64)&&r.data.acknowledge_personal_billing),'Invitation acceptance sends correct token and acknowledgement');
  check(context.location.hash==='team','Accepted invitation returns to organization');
  const suite=fs.readFileSync(path.join(__dirname,'../public/assets/suite.js'),'utf8');
  const suiteContext=vm.createContext({document:{addEventListener(){}},location:{href:'https://example.test/app.php#invite/'+'b'.repeat(64),hash:'#invite/'+'b'.repeat(64)},history:{replaceState(a,b,v){suiteContext.location.hash=new URL(v,suiteContext.location.href).hash;}},URL});
  vm.runInContext(suite,suiteContext);vm.runInContext('suiteNormalizeEntry()',suiteContext);suiteContext.location.hash='#signup';vm.runInContext('suiteAfterAuth()',suiteContext);
  check(suiteContext.location.hash==='#invite/'+'b'.repeat(64),'Invite route survives signup/login handoff');
  console.log('PASS '+checks+' workspace frontend contract checks (VM/HTTP-independent; no PHP or visual browser execution).');
})().catch(error=>{console.error(error);process.exitCode=1;});
