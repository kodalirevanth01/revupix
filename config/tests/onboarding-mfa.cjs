const fs=require('node:fs'),path=require('node:path');
const prefix=fs.readFileSync(path.join(__dirname,'onboarding-flow.cjs'),'utf8').split('(async()=>{')[0].replace('onboarding-session.json','onboarding-mfa.json');
const {harness,fixture,check,until}=new Function('require','__dirname',prefix+'\nreturn {harness,fixture,check,until};')(require,__dirname);
(async()=>{
 const h=harness(),e=id=>h.nodes.get(id);const file=new File([fs.readFileSync(path.join(__dirname,'../public/assets/samples/alpine-corner.png'))],'mfa-image.png',{type:'image/png'});e('landing-files').files=[file];await e('landing-files').fire('change');await until(()=>e('creator-dialog').open,'creator popup');await e('creator-switch').fire('click');e('creator-email').value=fixture.email;e('creator-password').value=fixture.password;await e('creator-form').fire('submit');
 check(e('creator-title').textContent==='Verify your sign-in'&&!e('creator-code').disabled,'Landing popup advances to second-factor verification');
 check(!h.studio&&!h.requests.some(r=>r.url.includes('upload.')),'No upload or studio session before second factor');
 e('creator-code').value='invalid-code';await e('creator-form').fire('submit');check(e('creator-error').textContent.includes('incorrect')&&e('selected-count').textContent==='1 file selected','Invalid second factor preserves selected file');
 e('creator-code').value=fixture.recovery;await e('creator-form').fire('submit');await until(()=>h.studio&&!h.window.watermarkLaunch,'authenticated studio upload');check(h.errors.length===0,'MFA handoff loads shipped studio scripts without errors');
 const bid=Number(h.location.hash.split('/')[1]);const result=await(await h.network('product-api.php?action=batch&id='+bid)).json();check(result.files.length===1&&result.files[0].name===file.name&&result.files[0].expected_bytes===file.size,'Same selected file reaches studio after MFA');check(result.files[0].status==='queued','Automatic cleanup starts after verified MFA upload');check(result.batch.upload_open_until===null,'Upload completion closes batch notification marker');
 console.log('ALL 7 MFA ONBOARDING CHECKS PASSED (DOM simulated; real auth/upload APIs).');
})().catch(error=>{console.error(error);process.exitCode=1;});
