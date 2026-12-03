'use strict';
/* Creator and organization workspace screens. All state is loaded from the signed-in API. */
let workspaceData = null;

function workspaceInitials(name) {
  return String(name || 'Workspace').trim().split(/\s+/).slice(0, 2).map(word => word[0] || '').join('').toUpperCase();
}
function workspaceTimezoneChoices(current = '') {
  const local = Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Kolkata';
  const zones = [...new Set([current, local, 'Asia/Kolkata', 'Asia/Kuala_Lumpur', 'Asia/Singapore', 'Asia/Dubai', 'Europe/London', 'Europe/Paris', 'America/New_York', 'America/Chicago', 'America/Los_Angeles', 'Australia/Sydney', 'UTC'].filter(Boolean))];
  return zones.map(zone => [zone, zone.replaceAll('_', ' ')]);
}
function workspaceRole(role) {
  return ({owner:'Owner', admin:'Administrator', member:'Member', manager:'Manager', editor:'Editor', reviewer:'Reviewer'})[role] || 'Member';
}
function workspaceBadge(label, variant = '') {
  return `<span class="workspace-badge ${esc(variant)}">${esc(label)}</span>`;
}
function workspaceRegistrationFields() {
  return `<fieldset class="workspace-choice auth-workspace-choice"><legend>How will you use ${esc(studioProductName())}?</legend>
    <label class="workspace-choice-card"><input type="radio" name="workspace_type" value="creator" checked><span><strong>Just me</strong><small>A personal creator workspace</small></span></label>
    <label class="workspace-choice-card"><input type="radio" name="workspace_type" value="organization"><span><strong>With a team</strong><small>An organization with members</small></span></label>
    </fieldset><div id="signup-organization" hidden>${field('Organization name', 'organization_name', '', 'text', 'maxlength="150" autocomplete="organization"')}</div>
    <input type="hidden" name="timezone" value="${esc(Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Kolkata')}">`;
}
function bindWorkspaceRegistration() {
  const form = $('#auth-form');
  if (!form?.elements.workspace_type || !form.elements.organization_name) return;
  const paint = () => {
    const isOrganization = form.elements.workspace_type.value === 'organization';
    $('#signup-organization').hidden = !isOrganization;
    form.elements.organization_name.required = isOrganization;
    form.elements.organization_name.disabled = !isOrganization;
  };
  $$('input[name="workspace_type"]', form).forEach(input => input.addEventListener('change', paint));
  paint();
}
function workspaceBillingAcknowledgement() {
  return '<label class="option-row workspace-billing-ack"><input type="checkbox" name="acknowledge_personal_billing" required>I understand my personal subscription is not cancelled by joining or creating an organization.</label>';
}
function workspaceProfileFields(profile = {}) {
  return `<div class="workspace-form-grid">${field('Your full name', 'full_name', profile.full_name || state.user.name, 'text', 'maxlength="100" autocomplete="name" required')}
    ${field('Workspace name', 'display_name', profile.display_name || state.user.name + '’s studio', 'text', 'maxlength="100" required')}
    ${selectField('Your time zone', 'timezone', workspaceTimezoneChoices(profile.timezone), profile.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Kolkata')}</div>`;
}
function workspaceOrganizationFields(org = {}, compact = false) {
  return `<div class="workspace-form-grid">${field('Organization name', 'name', org.name || '', 'text', 'maxlength="150" autocomplete="organization" required')}
    ${field('Legal / registered name', 'legal_name', org.legal_name || '', 'text', 'maxlength="150"')}
    ${field('Website', 'website', org.website || '', 'url', 'maxlength="255" placeholder="https://yourcompany.com"')}
    ${field('Billing contact email', 'billing_email', org.billing_email || '', 'email', 'maxlength="190" autocomplete="email"')}
    ${field('Industry', 'industry', org.industry || '', 'text', 'maxlength="80" placeholder="e.g. Media & production"')}
    ${field('Country', 'country', org.country || '', 'text', 'maxlength="80" autocomplete="country-name" placeholder="e.g. India"')}
    ${selectField('Organization time zone', 'timezone', workspaceTimezoneChoices(org.timezone), org.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Kolkata')}
    </div>${compact ? '' : `<label class="workspace-wide-label">About your organization<textarea name="description" rows="3" maxlength="1000" placeholder="What does your team create?">${esc(org.description || '')}</textarea></label>`}`;
}
function bindWorkspaceForm(selector, submit) {
  on(selector, 'submit', async event => {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');
    if (button?.disabled) return;
    const error = form.querySelector('[data-workspace-error]');
    if (error) error.textContent = '';
    if (button) button.disabled = true;
    try { await submit(formValues(form)); }
    catch (problem) { if (error) error.textContent = problem.message; else toast(problem.message, true); }
    finally { if (button) button.disabled = false; }
  });
}
async function refreshWorkspaceState() {
  state = await api('bootstrap');
  auth.user = state.user;
  updateUsage();
  updateWorkspaceIdentity();
}
function workspaceIdentityMarkup() {
  const org = state?.workspace?.organization || state?.account?.organization;
  const profile = state?.workspace_profile || state?.workspace?.profile || {};
  const title = org?.name || profile.display_name || 'Personal workspace';
  return `<a href="#team" class="rail-workspace" title="${esc(title)}"><span class="rail-workspace-avatar">${esc(workspaceInitials(title))}</span><span><strong>${esc(title)}</strong><small>${org ? 'Organization workspace' : 'Creator workspace'}</small></span>${studioIcon('chevron')}</a>${state?.workspace?.needs_setup ? '<a class="rail-setup-link" href="#setup">Complete your workspace setup →</a>' : ''}`;
}
function updateWorkspaceIdentity() {
  const host = $('#rail-workspace-identity');
  if (host) host.innerHTML = workspaceIdentityMarkup();
  const profileName=$('.profile-link strong'),profileInitial=$('.profile-initial');
  if(profileName)profileName.textContent=state.user.name;
  if(profileInitial)profileInitial.textContent=workspaceInitials(state.user.name).slice(0,1);
  const profileRole=$('.profile-link small');
  if(profileRole){const role=state.account.is_owner?'Owner':state.user.role==='admin'?'Administrator':state.workspace?.organization?workspaceRole(state.workspace.organization.current_role):'Creator';profileRole.textContent=role+' account';}
}
function workspaceSteps(data) {
  const org = data.organization;
  const tasks = [
    [true, 'Workspace created', org?.name || data.profile?.display_name || 'Your creator studio', '#team/settings'],
    [org ? !!(org.country && org.timezone) : !!data.profile?.onboarding_completed, 'Complete your profile', org ? 'Add company details and a time zone' : 'Set your studio name and time zone', '#team/settings'],
    [org ? (data.members?.length || 0) > 1 || (data.seats?.pending || 0) > 0 : (state.batches?.length || 0) > 0, org ? 'Bring in your people' : 'Create your first project', org ? 'Invite teammates and assign roles' : 'Upload an image or video to start', org ? '#team/members' : '#home'],
    [org ? (data.teams || []).some(team => !team.archived_at) : Number(data.setup?.brand_kits || 0) > 0, org ? 'Set up shared creative work' : 'Save your brand style', org ? 'Choose the right members for each team' : 'Keep logos and reusable layouts together', org ? '#team/teams' : '#brand/brands']
  ];
  return `<aside class="workspace-checklist"><div class="workspace-section-title"><h2>Make yourself at home</h2><span>${tasks.filter(task => task[0]).length}/${tasks.length}</span></div>${tasks.map(([done, title, detail, href]) => `<a href="${href}" class="workspace-step ${done ? 'is-done' : ''}"><span class="workspace-check" aria-hidden="true">${done ? '✓' : '→'}</span><span><strong>${esc(title)}</strong><small>${esc(detail)}</small></span></a>`).join('')}</aside>`;
}
function workspaceStat(label, value, detail, variant = '') {
  return `<article class="workspace-stat ${variant}"><span>${esc(label)}</span><strong>${esc(value)}</strong><small>${esc(detail)}</small></article>`;
}
function workspaceInviteStatus(invite) {
  if (invite.status) return invite.status;
  if (invite.used_at) return 'accepted';
  if (invite.revoked_at) return 'revoked';
  return new Date(String(invite.expires_at).replace(' ', 'T') + 'Z') <= new Date() ? 'expired' : 'pending';
}
function workspaceMemberRows(data, search = '') {
  const org = data.organization;
  const members = (data.members || []).filter(member => `${member.name} ${member.email}`.toLowerCase().includes(search.toLowerCase()));
  return members.map(member => {
    const isOwner = Number(member.id) === Number(org.owner_id);
    const own = Number(member.id) === Number(state.user.id);
    const role = isOwner ? 'owner' : member.role || member.org_role || 'member';
    const canManage = data.permissions.manage && !isOwner && !own && (data.permissions.owner || role !== 'admin');
    return `<tr><td><span class="workspace-person"><span class="workspace-avatar ${isOwner ? 'owner' : ''}">${esc(workspaceInitials(member.name))}</span><span><strong>${esc(member.name)}${own ? ' <span class="workspace-you">You</span>' : ''}</strong><small>${esc(member.email)}</small></span></span></td>
      <td>${workspaceBadge(workspaceRole(role), isOwner ? 'accent' : '')}</td><td>${workspaceBadge(Number(member.active) === 0 ? 'Disabled' : 'Active', Number(member.active) === 0 ? 'muted' : 'success')}</td>
      <td><div class="workspace-row-actions">${canManage ? `${data.permissions.manage_roles || data.permissions.owner ? `<button type="button" class="quiet" data-workspace-role="${Number(member.id)}">Change role</button>` : ''}<button type="button" class="quiet danger" data-workspace-remove="${Number(member.id)}">Remove</button>` : `<span class="workspace-muted">${isOwner ? 'Owns this organization' : own ? 'Your account' : 'Member'}</span>`}</div></td></tr>`;
  }).join('') || '<tr><td colspan="4"><div class="workspace-table-empty">No members match your search.</div></td></tr>';
}
function workspaceMembersPanel(data) {
  const invitations = data.invitations || [];
  const canInvite = data.permissions.manage && Number(data.seats.available) > 0;
  return `<section class="workspace-panel"><div class="workspace-section-title"><div><h2>People in your organization</h2><p>Organization access and shared plan membership.</p></div>${data.permissions.manage ? `<button type="button" class="primary" data-workspace-invite ${canInvite ? '' : 'disabled'}>Invite member</button>` : ''}</div>
    <label class="workspace-search"><span class="sr-only">Search organization members</span><input type="search" id="workspace-member-search" placeholder="Search name or email" autocomplete="off"></label>
    ${viewTable(['Member', 'Organization role', 'Status', 'Actions'], workspaceMemberRows(data))}
    <p class="workspace-footnote">Owner manages billing and ownership. Administrators manage organization details and members. Creative team permissions are assigned separately.</p></section>
    ${data.permissions.manage ? `<section class="workspace-panel"><div class="workspace-section-title"><div><h2>Invitations</h2><p>Pending invitations reserve a seat until accepted, revoked or expired.</p></div><span class="workspace-count">${number(data.seats.pending)} pending</span></div>
      ${invitations.length ? viewTable(['Invited email', 'Role', 'Status', 'Expires', 'Actions'], invitations.map(invite => {
        const status = workspaceInviteStatus(invite);
        return `<tr><td><strong>${esc(invite.email)}</strong></td><td>${esc(workspaceRole(invite.role || 'member'))}</td><td>${workspaceBadge(status[0].toUpperCase() + status.slice(1), status === 'accepted' ? 'success' : status === 'pending' ? 'accent' : 'muted')}</td><td>${esc(niceDate(invite.expires_at))}</td><td><div class="workspace-row-actions">${['pending', 'expired'].includes(status) ? `<button class="quiet" data-invitation-resend="${Number(invite.id)}">Renew link</button>` : ''}${status === 'pending' ? `<button class="quiet danger" data-invitation-revoke="${Number(invite.id)}">Revoke</button>` : ''}</div></td></tr>`;
      }).join('')) : `<div class="workspace-empty compact"><span class="workspace-empty-icon">${studioIcon('team')}</span><h3>Your next collaborator starts here</h3><p>Create an invitation and share its private link, or send it by email when delivery is configured.</p>${canInvite ? '<button type="button" data-workspace-invite>Create an invitation</button>' : '<a href="#billing">Review seat availability</a>'}</div>`}</section>` : ''}`;
}
function workspaceCreativeTeamsPanel(data) {
  const teams = data.teams || [];
  const activeTeams = teams.filter(team => !team.archived_at);
  const archivedTeams = teams.filter(team => !!team.archived_at);
  const card = team => {
    const manage = !!team.can_manage || data.permissions.manage || ['owner','manager'].includes(team.current_role || team.role);
    const members = team.members || [];
    const archived = !!team.archived_at;
    return `<article class="workspace-team-card ${archived ? 'is-archived' : ''}"><header><span class="workspace-team-symbol">${studioIcon('workflows')}</span>${workspaceBadge(archived ? 'Archived' : team.current_role || team.role ? workspaceRole(team.current_role || team.role) : 'Organization access', archived ? 'muted' : '')}</header>
      <h3>${esc(team.name)}</h3><p>${esc(team.description || 'A shared space for approved templates and creative work.')}</p>
      <div class="workspace-team-people"><span class="workspace-avatar-stack">${members.slice(0,4).map(member => `<span title="${esc(member.name)}">${esc(workspaceInitials(member.name))}</span>`).join('')}</span><span>${number(members.length)} member${members.length === 1 ? '' : 's'}${team.publication_count !== undefined ? ' · ' + number(team.publication_count) + ' publications' : ''}</span></div>
      <div class="workspace-team-actions">${archived ? (manage ? `<button data-team-restore="${Number(team.id)}">Restore team</button>` : '') : `<button class="primary" data-team-open="${Number(team.id)}">${manage ? 'Manage team' : 'View members'}</button>${team.current_role || team.role ? '<a href="#brand/premium/teams">Shared work →</a>' : '<span class="workspace-muted">Assign members to share work</span>'}`}</div></article>`;
  };
  return `<section class="workspace-panel"><div class="workspace-section-title"><div><h2>Creative teams</h2><p>Group people around a channel, client or project. Share saved versions deliberately.</p></div>${data.permissions.manage ? '<button type="button" id="workspace-create-team" class="primary">Create team</button>' : ''}</div>
    ${activeTeams.length ? `<div class="workspace-team-grid">${activeTeams.map(card).join('')}</div>` : `<div class="workspace-empty"><span class="workspace-empty-icon">${studioIcon('workflows')}</span><h3>A shared space for every creative team</h3><p>Create a team, choose its members, then publish templates from your studio.</p>${data.permissions.manage ? '<button type="button" id="workspace-create-first-team" class="primary">Create your first team</button>' : '<p>Ask an organization administrator to create a creative team.</p>'}</div>`}
    ${archivedTeams.length ? `<details class="workspace-archived"><summary>Archived teams (${archivedTeams.length})</summary><div class="workspace-team-grid">${archivedTeams.map(card).join('')}</div></details>` : ''}</section>
    <div class="workspace-role-guide">${[['Manager','Manage members, publish work and control shared templates.'],['Editor','Create working copies and publish approved revisions.'],['Reviewer','View the versions shared with this team.']].map(([title, detail]) => `<section><h3>${title}</h3><p>${detail}</p></section>`).join('')}</div>`;
}
function workspaceActivityPanel(data) {
  const events = (data.activity || []).slice(0, 10);
  const names = {'organization.created':'Organization created','organization.updated':'Organization details updated','organization.invited':'Member invited','organization.joined':'Member joined','organization.member_removed':'Member removed','organization.member_role_changed':'Member role changed','organization.left':'Member left','organization.invitation_revoked':'Invitation revoked','organization.invitation_resent':'Invitation renewed','organization.invitation_renewed':'Invitation renewed','organization.team_created':'Creative team created','organization.team_create':'Creative team created','organization.team_updated':'Creative team updated','organization.team_update':'Creative team updated','organization.team_archived':'Creative team archived','organization.team_restored':'Creative team restored','organization.team_member_changed':'Creative team membership updated','organization.team_member':'Creative team membership updated'};
  return `<section class="workspace-panel"><div class="workspace-section-title"><h2>Organization activity</h2></div>${events.length ? `<ol class="workspace-activity">${events.map(event => `<li><span class="workspace-activity-dot"></span><div><strong>${esc(names[event.event] || String(event.event || 'Organization update').replaceAll('organization.', '').replaceAll('_', ' ').replaceAll('.', ' '))}</strong><small>${event.actor || event.name ? esc(event.actor || event.name) + ' · ' : ''}${esc(niceDate(event.created_at))}</small></div></li>`).join('')}</ol>` : '<p class="workspace-muted">Organization changes will appear here as your team starts working.</p>'}</section>`;
}
function workspaceSettingsPanel(data) {
  const org = data.organization;
  return `<section class="workspace-panel"><div class="workspace-section-title"><div><h2>Organization details</h2><p>Your workspace identity and company contact information.</p></div>${workspaceBadge(data.permissions.owner ? 'Owner access' : data.permissions.manage ? 'Administrator access' : 'Read only')}</div>
    <form id="workspace-settings-form"><fieldset class="workspace-fields" ${data.permissions.manage ? '' : 'disabled'}>${workspaceOrganizationFields(org)}</fieldset><div class="form-error" role="alert" data-workspace-error></div>${data.permissions.manage ? '<div class="workspace-form-footer"><span>Changes apply to this organization.</span><button type="submit" class="primary">Save organization</button></div>' : ''}</form></section>
    <section class="workspace-panel"><div class="workspace-section-title"><h2>Ownership & membership</h2></div><div class="workspace-settings-rows"><div><span><strong>${data.permissions.owner ? 'Transfer organization ownership' : 'Your organization membership'}</strong><small>${data.permissions.owner ? 'Offer ownership to an existing member. Acceptance is required before the owner changes.' : 'Your personal media stays with your account when you leave.'}</small></span>${data.permissions.owner ? '<a class="button" href="#privacy">Manage ownership</a>' : '<button type="button" id="workspace-leave" class="danger">Leave organization</button>'}</div><div><span><strong>Organization plan & seats</strong><small>${number(data.seats.members)} members · ${number(data.seats.pending)} pending invitations · ${number(data.seats.limit)} seats</small></span><a class="button" href="#billing">View plan & usage</a></div></div></section>${workspaceActivityPanel(data)}`;
}
async function renderWorkspaceTeam() {
  const requested=location.hash;
  const data = await api('organization');
  if(location.hash!==requested)return;
  workspaceData = data;
  data.permissions ||= {manage:false, owner:false, billing:false};
  data.profile ||= state.workspace_profile || {};
  data.seats ||= {limit:Number(data.organization?.seat_limit || 0),members:(data.members || []).length,pending:0,available:0};
  updateWorkspaceIdentity();
  if (!data.organization) return renderCreatorWorkspace(data);
  const org = data.organization;
  const section = ['members','teams','settings'].includes(location.hash.split('/')[1]) ? location.hash.split('/')[1] : 'members';
  const pending = Number(data.seats.pending || 0);
  const activeTeams = (data.teams || []).filter(team => !team.archived_at).length;
  $('#main').innerHTML = heading('Organization & team', 'People, shared spaces and the details that make this workspace yours.') + `<div class="workspace-view">
    <section class="workspace-hero"><div class="workspace-hero-main"><span class="workspace-org-icon">${esc(workspaceInitials(org.name))}</span><div><div class="workspace-eyebrow">ORGANIZATION WORKSPACE ${workspaceBadge(workspaceRole(org.current_role || data.current_role || (data.permissions.owner ? 'owner' : 'member')))}</div><h2>${esc(org.name)}</h2><p>${esc(org.description || 'Bring your people, brand and creative work together.')}</p></div></div><div class="workspace-hero-actions">${data.permissions.manage ? '<a class="button" href="#team/settings">Organization settings</a>' : '<a class="button" href="#team/teams">Explore creative teams</a>'}${data.permissions.manage && Number(data.seats.available) > 0 ? '<button class="primary" type="button" data-workspace-invite>Invite member</button>' : ''}</div></section>
    <div class="workspace-stats">${workspaceStat('Members', number(data.seats.members), 'People in this organization')}${workspaceStat('Pending invitations', number(pending), pending ? 'Seats held for invited teammates' : 'Ready when your team is')}${workspaceStat('Available seats', number(data.seats.available), 'Of ' + number(data.seats.limit) + ' total seats', Number(data.seats.available) === 0 ? 'attention' : '')}${workspaceStat('Creative teams', number(activeTeams), 'Shared templates & work')}</div>
    ${Number(data.seats.available) === 0 && data.permissions.manage ? '<div class="workspace-notice"><span>All seats are in use or reserved. Revoke an unused invitation or review your team plan to add people.</span><a href="#billing">View plan & seats →</a></div>' : ''}
    <nav class="workspace-tabs" aria-label="Organization sections">${[['members','Members & invitations'],['teams','Creative teams'],['settings','Organization settings']].map(([id,label]) => `<a href="#team/${id}" ${section === id ? 'aria-current="page"' : ''}>${label}</a>`).join('')}</nav>
    <div class="workspace-body"><div class="workspace-primary">${section === 'members' ? workspaceMembersPanel(data) : section === 'teams' ? workspaceCreativeTeamsPanel(data) : workspaceSettingsPanel(data)}</div><div class="workspace-secondary">${workspaceSteps(data)}<aside class="workspace-sharing"><h2>Share with intention</h2><p>Membership gives access to the organization plan. Personal uploads stay private; creative teams see the versions you publish to them.</p><a href="#brand/premium/teams">Open shared templates →</a><a href="#brand/reviews">Private project reviews →</a><a href="#brand/premium/clients">Client review links →</a></aside></div></div></div>`;
  bindWorkspaceControls(data);
}
function renderCreatorWorkspace(data) {
  const profile = data.profile;
  const name = profile.display_name || state.user.name + '’s studio';
  const settings = location.hash.split('/')[1] === 'settings';
  $('#main').innerHTML = heading('Your workspace', 'A home for your projects today, with room for your team tomorrow.') + `<div class="workspace-view"><section class="workspace-hero creator"><div class="workspace-hero-main"><span class="workspace-org-icon">${esc(workspaceInitials(name))}</span><div><div class="workspace-eyebrow">CREATOR WORKSPACE ${workspaceBadge('Personal', 'accent')}</div><h2>${esc(name)}</h2><p>Create, clean and deliver your work in your own private studio.</p></div></div><div class="workspace-hero-actions"><a class="button" href="#team/settings">Edit workspace</a><button type="button" class="primary" id="workspace-create-organization">Set up an organization</button></div></section>
    <div class="workspace-body"><div class="workspace-primary">${settings ? `<section class="workspace-panel"><div class="workspace-section-title"><div><h2>Creator profile</h2><p>Your name, studio identity and preferred time zone.</p></div></div><form id="workspace-creator-form">${workspaceProfileFields(profile)}<div class="form-error" role="alert" data-workspace-error></div><div class="workspace-form-footer"><span>Your projects remain in this account.</span><button type="submit" class="primary">Save creator profile</button></div></form></section>` : ''}
    <section class="workspace-panel"><div class="workspace-section-title"><div><h2>Pick up your next creative task</h2><p>Everything starts with a file, a brand or an idea.</p></div></div><div class="workspace-task-grid">${[['home','upload','Clean up your media','Upload images or videos and review the result.'],['brand/batch','brand','Add your signature','Place your own logos, text and reusable styles.'],['brand/brands','tools','Build your brand kit','Keep logos and layouts ready for every project.'],['downloads','library','Review & deliver','Preview finished files and download your exports.']].map(([href, icon, title, detail]) => `<a href="#${href}" class="workspace-task"><span>${studioIcon(icon)}</span><h3>${title}</h3><p>${detail}</p><b aria-hidden="true">↗</b></a>`).join('')}</div></section>
    <section class="workspace-team-callout"><span>${studioIcon('team')}</span><div><h2>Great work can be a team effort.</h2><p>Create an organization, invite your collaborators and organize shared work into creative teams. Your existing files stay in your account.</p><div class="workspace-callout-benefits"><span>Member roles</span><span>Private invitations</span><span>Shared templates</span></div></div><button type="button" id="workspace-create-organization-inline">Create organization</button></section></div><div class="workspace-secondary">${workspaceSteps(data)}<aside class="workspace-sharing"><h2>Already invited to a team?</h2><p>Open your private invitation link while signed in with the email address it was sent to. You can review the organization before joining.</p><p class="workspace-muted">Signed in as<br><strong>${esc(state.user.email)}</strong></p></aside></div></div></div>`;
  const create = () => showWorkspaceOrganizationCreate(data.profile,!!data.setup?.personal_billing_active);
  on('#workspace-create-organization','click',create);
  on('#workspace-create-organization-inline','click',create);
  bindWorkspaceForm('#workspace-creator-form', async values => {
    await api('creator.setup',values);await refreshWorkspaceState();await renderWorkspaceTeam();toast('Creator profile saved.');
  });
}
function showWorkspaceOrganizationCreate(profile = {}, personalBilling = false) {
  modal('Create your organization', `<p>Give your organization a name and invite people when you are ready. A creative team is created for your first shared templates.</p>${workspaceOrganizationFields({timezone:profile.timezone,billing_email:state.user.email},true)}${personalBilling ? workspaceBillingAcknowledgement() : ''}<p class="workspace-footnote">Creating an organization does not start a paid subscription. Existing personal uploads remain private.</p>`, 'Create organization', async values => {
    await api('organization.create',values);await refreshWorkspaceState();location.hash='team/members';await renderWorkspaceTeam();toast('Your organization is ready. Invite your first teammate.');
  });
}
async function renderWorkspaceSetup() {
  const requested=location.hash;
  const data = await api('organization');
  if(location.hash!==requested)return;
  if (data.organization) {location.hash='team/settings';return;}
  $('#main').innerHTML = heading('Make this workspace yours', 'Choose how you want to create. You can add an organization later.') + `<div class="workspace-view workspace-onboarding"><section class="workspace-panel"><div class="workspace-setup-intro"><span class="workspace-org-icon">${studioIcon('brand')}</span><h2>Your next chapter starts here</h2><p>Set up your creator profile or bring your team into one organized workspace.</p></div>
    <form id="workspace-setup-form"><fieldset class="workspace-choice"><legend>Choose your workspace</legend><label class="workspace-choice-card"><input type="radio" name="workspace_type" value="creator" checked><span><strong>Single creator</strong><small>My own projects, brand kits and exports</small></span></label><label class="workspace-choice-card"><input type="radio" name="workspace_type" value="organization"><span><strong>Organization & team</strong><small>Member roles and shared creative teams</small></span></label></fieldset>
    <div id="workspace-setup-creator">${workspaceProfileFields(data.profile || {})}</div><div id="workspace-setup-organization" hidden><fieldset disabled>${workspaceOrganizationFields({billing_email:state.user.email},true)}${data.setup?.personal_billing_active ? workspaceBillingAcknowledgement() : ''}</fieldset></div>
    <div class="form-error" role="alert" data-workspace-error></div><div class="workspace-form-footer"><a href="#home">Back to studio</a><button type="submit" class="primary">Save workspace</button></div></form></section></div>`;
  const form = $('#workspace-setup-form');
  const paint = () => {
    const organization = form.elements.workspace_type.value === 'organization';
    $('#workspace-setup-creator').hidden=organization;
    $$('input,select', $('#workspace-setup-creator')).forEach(input=>input.disabled=organization);
    $('#workspace-setup-organization').hidden=!organization;
    $('#workspace-setup-organization fieldset').disabled=!organization;
  };
  $$('input[name="workspace_type"]',form).forEach(input=>input.addEventListener('change',paint));
  bindWorkspaceForm('#workspace-setup-form',async values=>{
    const organization=values.workspace_type==='organization';
    await api(organization?'organization.create':'creator.setup',values);await refreshWorkspaceState();location.hash=organization?'team/members':'home';toast('Your workspace is ready.');
  });
}
async function workspaceCopyLink(url) {
  if (navigator.clipboard && window.isSecureContext) {
    await navigator.clipboard.writeText(url);
  } else {
    const input = $('#dialog-form input[name="invitation_url"]');
    input?.focus();input?.select();
    if (!input || !document.execCommand('copy')) throw new Error('Select the invitation link and copy it with your keyboard.');
  }
  toast('Invitation link copied.');
}
function showWorkspaceInvitationLink(result) {
  setTimeout(()=>modal('Invitation ready',`<p>${result.email_sent ? 'The invitation email was submitted for delivery. You can also share the link below.' : 'Share this private link with the invited person. They must use the matching email address to accept.'}</p>${result.email_error ? `<p class="form-error" role="alert">${esc(result.email_error)}</p>` : ''}${field('Private invitation link','invitation_url',result.url,'text','readonly')}<p class="workspace-footnote">The link expires in seven days. Renewing it replaces the previous invitation link.</p>`, 'Copy invitation link', ()=>workspaceCopyLink(result.url)),0);
}
function showWorkspaceInvite(data) {
  const roles = data.permissions.owner ? [['member','Member'],['admin','Administrator']] : [['member','Member']];
  const defaultTeam=(data.teams||[]).find(team=>Number(team.is_default)&&!team.archived_at);
  const creativeAccess=defaultTeam?'Members join '+defaultTeam.name+' as editors; administrators join it as managers. Other creative teams are assigned separately.':'Assign creative teams after the invitation is accepted.';
  modal('Invite a teammate',`${field('Email address','email','','email','maxlength="190" autocomplete="email" required')}${selectField('Organization role','role',roles,'member')}<p class="workspace-footnote">New members get organization plan access. ${esc(creativeAccess)}</p>${data.mail_enabled ? checkbox('Send the invitation by email','send_email',true) : '<p class="workspace-notice">Email delivery is not configured. Create a private invitation link to share with your teammate.</p>'}`, 'Create invitation',async values=>{
    const result=await api('organization.invite',values);await renderWorkspaceTeam();showWorkspaceInvitationLink(result);
  });
}
function bindWorkspaceControls(data) {
  $$('[data-workspace-invite]').forEach(button=>button.onclick=()=>showWorkspaceInvite(data));
  on('#workspace-member-search','input',event=>{
    const table = $('#workspace-member-search').closest('section').querySelector('tbody');
    table.innerHTML = workspaceMemberRows(data,event.target.value);bindWorkspaceMemberControls(data);
  });
  bindWorkspaceMemberControls(data);
  $$('[data-invitation-revoke]').forEach(button=>button.onclick=()=>modal('Revoke this invitation?','<p>The private link will stop working and its reserved seat will become available.</p>','Revoke invitation',async()=>{await api('organization.invitation.revoke',{id:Number(button.dataset.invitationRevoke)});await renderWorkspaceTeam();toast('Invitation revoked.');}));
  $$('[data-invitation-resend]').forEach(button=>button.onclick=()=>modal('Renew this invitation?',`<p>A new invitation link will be created for the same person. The previous link will stop working.</p>${data.mail_enabled ? checkbox('Send the new invitation by email','send_email',true) : ''}`,'Create new link',async values=>{const result=await api('organization.invitation.resend',{id:Number(button.dataset.invitationResend),...values});await renderWorkspaceTeam();showWorkspaceInvitationLink(result);}));
  bindWorkspaceForm('#workspace-settings-form',async values=>{await api('organization.update',values);await refreshWorkspaceState();await renderWorkspaceTeam();toast('Organization details saved.');});
  on('#workspace-leave','click',()=>modal('Leave this organization?','<p>You will lose organization plan and creative team access. Your published work will stop being shared with this organization. Personal files, independent teams and existing working copies stay with their accounts.</p>','Leave organization',async()=>{await api('organization.leave',{});await refreshWorkspaceState();location.hash='team';await renderWorkspaceTeam();toast('You have left the organization.');}));
  const createTeam=()=>modal('Create a creative team',`${field('Team name','name','','text','maxlength="100" required')}<label>What will this team create?<textarea name="description" rows="3" maxlength="500" placeholder="A channel, client or project…"></textarea></label><p class="workspace-footnote">Choose the team’s members after creating it.</p>`,'Create team',async values=>{await api('organization.team.create',values);await renderWorkspaceTeam();toast('Creative team created. Add its members to start sharing.');});
  on('#workspace-create-team','click',createTeam);on('#workspace-create-first-team','click',createTeam);
  $$('[data-team-open]').forEach(button=>button.onclick=()=>showWorkspaceCreativeTeam(data,(data.teams || []).find(team=>Number(team.id)===Number(button.dataset.teamOpen))));
  $$('[data-team-restore]').forEach(button=>button.onclick=()=>modal('Restore this creative team?','<p>The team and its published work will become available to its current members again.</p>','Restore team',async()=>{await api('organization.team.archive',{id:Number(button.dataset.teamRestore),archived:false});await renderWorkspaceTeam();toast('Creative team restored.');}));
}
function bindWorkspaceMemberControls(data) {
  $$('[data-workspace-role]').forEach(button=>button.onclick=()=>{
    const member=data.members.find(item=>Number(item.id)===Number(button.dataset.workspaceRole));
    const choices=data.permissions.owner ? [['member','Member'],['admin','Administrator']] : [['member','Member']];
    modal('Change organization role',`<p>${esc(member.name)} · ${esc(member.email)}</p>${selectField('Organization role','role',choices,member.role || member.org_role || 'member')}<p class="workspace-footnote">Creative team roles are managed separately.</p>`,'Save role',async values=>{await api('organization.member.role',{id:Number(member.id),...values});await renderWorkspaceTeam();toast('Member role updated.');});
  });
  $$('[data-workspace-remove]').forEach(button=>button.onclick=()=>{
    const member=data.members.find(item=>Number(item.id)===Number(button.dataset.workspaceRemove));
    modal('Remove this member?',`<p><strong>${esc(member.name)}</strong> will lose organization plan and creative team access, and their published work will stop being shared with this organization. Personal files, independent teams and existing working copies stay with their accounts.</p>`,'Remove member',async()=>{await api('organization.remove',{id:Number(member.id)});await refreshWorkspaceState();await renderWorkspaceTeam();toast('Member removed.');});
  });
}
function showWorkspaceCreativeTeam(data, team) {
  if (!team) return;
  const manage=!!team.can_manage || data.permissions.manage || ['manager','owner'].includes(team.current_role || team.role);
  const owner=Number(team.owner_id);
  const rows=(team.members || []).map(member=>`<tr><td><strong>${esc(member.name)}</strong><small>${esc(member.email)}</small></td><td>${workspaceBadge(workspaceRole(member.role))}${Number(member.id)===owner ? ' '+workspaceBadge('Team owner','accent') : ''}</td></tr>`).join('');
  modal(team.name,`<p>${esc(team.description || 'Members can access the work published to this creative team.')}</p>${viewTable(['Member','Creative role'],rows || '<tr><td colspan="2">No members yet.</td></tr>')}<div class="workspace-modal-actions">${manage ? '<button type="button" id="workspace-team-add">Manage members</button><button type="button" id="workspace-team-edit">Edit team</button>' : ''}${data.permissions.manage ? '<button type="button" id="workspace-team-archive" class="danger">Archive team</button>' : ''}${owner === Number(state.user.id) ? '<a href="#privacy" id="workspace-team-ownership">Transfer ownership</a>' : ''}<a href="#brand/premium/teams" id="workspace-team-publications">Open shared work →</a></div>`,'Done',async()=>{});
  on('#workspace-team-publications','click',()=>$('#dialog').close());
  on('#workspace-team-ownership','click',()=>$('#dialog').close());
  on('#workspace-team-edit','click',()=>{
    $('#dialog').close();
    modal('Edit creative team',`${field('Team name','name',team.name,'text','maxlength="100" required')}<label>Description<textarea name="description" rows="3" maxlength="500">${esc(team.description || '')}</textarea></label>`,'Save team',async values=>{await api('organization.team.update',{id:Number(team.id),...values});await renderWorkspaceTeam();toast('Creative team updated.');});
  });
  on('#workspace-team-add','click',()=>{
    $('#dialog').close();
    const members=(data.members || []).filter(member=>Number(member.active)!==0 && Number(member.id)!==owner);
    if(!members.length){modal('Invite organization members first','<p>Invite someone to the organization before adding them to this creative team. The team owner already has manager access.</p>','Done',async()=>{});return;}
    modal('Manage creative team members',`${selectField('Organization member','user_id',members.map(member=>[member.id,member.name+' · '+member.email]),members[0].id)}${selectField('Team role','role',[['editor','Editor'],['reviewer','Reviewer'],['manager','Manager'],['remove','Remove from this team']],'editor')}<p class="workspace-footnote">This changes access to this creative team only. Removing a member also stops sharing their publications with this team. Personal originals and existing working copies remain available to their owners. The team owner keeps manager access.</p>`,'Save membership',async values=>{await api('organization.team.member',{team_id:Number(team.id),user_id:Number(values.user_id),role:values.role});await renderWorkspaceTeam();toast('Creative team membership updated.');});
    const form=$('#dialog-form');
    const update=()=>{const current=(team.members || []).find(member=>Number(member.id)===Number(form.elements.user_id.value));form.elements.role.value=current?.role || 'editor';};
    form.elements.user_id.addEventListener('change',update);update();
  });
  on('#workspace-team-archive','click',()=>{
    $('#dialog').close();
    modal('Archive this creative team?','<p>Members will no longer be able to access this team’s shared work. The team and its publications are retained so an owner or manager can restore it later. Private working copies are unchanged.</p>','Archive team',async()=>{await api('organization.team.archive',{id:Number(team.id),archived:true});await renderWorkspaceTeam();toast('Creative team archived.');});
  });
}
async function renderWorkspaceInvitation(token) {
  $('#main').innerHTML=heading('Your invitation','Review the organization before joining.')+'<div class="workspace-view"><div class="workspace-panel"><p role="status">Checking your invitation…</p></div></div>';
  try {
    const result=await api('invitation.preview',undefined,'&token='+encodeURIComponent(token || ''));
    const invite=result.invitation || result;
    const org=result.organization || invite.organization || {};
    const name=org.name || invite.organization_name || invite.name || 'Your invited organization';
    const email=invite.email || state.user.email;
    if(location.hash!=='#invite/'+token)return;
    const already=!!result.already_member;
    const inOrganization=!!result.already_in_organization;
    $('#main').innerHTML=heading('You’re invited','A shared creative workspace is waiting for you.')+`<div class="workspace-view workspace-onboarding"><section class="workspace-panel workspace-invite-card"><span class="workspace-org-icon">${esc(workspaceInitials(name))}</span><p class="workspace-eyebrow">ORGANIZATION INVITATION</p><h2>${esc(name)}</h2><p>Join as ${esc(workspaceRole(invite.role || 'member').toLowerCase())} using <strong>${esc(email)}</strong>.</p><div class="workspace-invite-facts"><span><strong>Personal files</strong><small>Stay private in your account</small></span><span><strong>Creative collaboration</strong><small>Join your organization’s shared teams</small></span><span><strong>Invitation expires</strong><small>${esc(niceDate(invite.expires_at))}</small></span></div>${result.personal_billing_active ? workspaceBillingAcknowledgement() : ''}${inOrganization ? '<p class="workspace-notice">You already belong to an organization. Open Organization settings to leave it before accepting this invitation. Owners must transfer ownership first.</p>' : ''}<div class="form-error" id="workspace-invite-error" role="alert"></div><div class="workspace-invite-actions">${already ? '<a class="button primary" href="#team">Open organization</a>' : `<button type="button" class="primary" id="workspace-accept-invite" ${inOrganization ? 'disabled' : ''}>Accept invitation</button>`}<a class="button" href="#home">Back to my studio</a></div></section></div>`;
    on('#workspace-accept-invite','click',async event=>{
      const button=event.currentTarget;button.disabled=true;
      try{const acknowledgment=$('input[name="acknowledge_personal_billing"]');if(acknowledgment && !acknowledgment.checked)throw new Error('Confirm that you understand your personal subscription will continue before joining.');await api('invitation.accept',{token,acknowledge_personal_billing:!!acknowledgment?.checked});await refreshWorkspaceState();suiteAuthReturn='';location.hash='team';toast('You have joined '+name+'.');}
      catch(error){$('#workspace-invite-error').textContent=error.message;button.disabled=false;}
    });
  } catch(error) {
    $('#main').innerHTML=heading('Invitation unavailable','Your organization membership has not changed.')+`<div class="workspace-view workspace-onboarding"><section class="workspace-panel workspace-empty"><span class="workspace-empty-icon">${studioIcon('team')}</span><h2>We couldn’t open this invitation</h2><p>${esc(error.message)}</p><p class="workspace-muted">Signed in as ${esc(state.user.email)}. If the invitation is for another email, sign out and use that account. Expired links can be renewed by the organization owner.</p><a class="button primary" href="#home">Back to my studio</a></section></div>`;
  }
}
