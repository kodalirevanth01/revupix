const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const {createHash,webcrypto,randomBytes}=require('node:crypto');
const {File}=require('node:buffer');
const source=fs.readFileSync(path.join(__dirname,'..','branding-upload.js'),'utf8');
const state=new Map();const ctx={Uint8Array,Uint32Array,DataView,TextEncoder,Blob,File,console,crypto:undefined,uploadPaused:false,uploadKind:'media',csrf:'test',user:{id:42},location:{pathname:'/brand/'},localStorage:{getItem:k=>state.get(k)||null,setItem:(k,v)=>state.set(k,v),removeItem:k=>state.delete(k)},document:{querySelector:()=>null},setTimeout:f=>setTimeout(f,0),xhrUpload:null};vm.createContext(ctx);vm.runInContext(source,ctx);
(async()=>{
let n=0;const check=(x,msg)=>{assert.ok(x,msg);n++;};
for(const b of [Buffer.alloc(0),Buffer.from('abc'),randomBytes(55),randomBytes(56),randomBytes(64),randomBytes(128),randomBytes(4194304)]){assert.equal(ctx.r01Sha256Fallback(b),createHash('sha256').update(b).digest('hex'));n++;}
const raw=Buffer.alloc(4194304+17,3),a=new File([raw],'test.mp4');const fp=await ctx.r01BrandFingerprint(a,'media');ctx.crypto=webcrypto;assert.equal(await ctx.r01BrandFingerprint(a,'media'),fp);n++;
const changed=Buffer.from(raw);changed[2097152]=4;check((await ctx.r01BrandFingerprint(new File([changed],'test.mp4'),'media'))!==fp,'middle byte fingerprint');check((await ctx.r01BrandFingerprint(a,'logo'))!==fp,'kind fingerprint');
const id='a'.repeat(40),asset={id:77,name:'test.mp4'};let received=0,finalized=false,lostChunk=true,lostFinish=true,finishCalls=0;const calls=[];
ctx.fetch=async(url,opt)=>{const u=new URL(url,'http://localhost/brand/');const act=u.searchParams.get('action');calls.push(act);let b=act==='upload.chunk'?null:JSON.parse(opt.body);const ok=data=>({ok:true,status:200,json:async()=>data});if(act==='upload.begin'){assert.equal(b.fingerprint,fp);return ok({id,offset:received,chunk_bytes:4194304});}if(act==='upload.chunk'){assert.equal(Number(u.searchParams.get('offset')),received);received+=opt.body.size;if(lostChunk){lostChunk=false;throw Error('lost chunk acknowledgement');}return ok({offset:received});}if(act==='upload.status')return ok({id,offset:received,asset:finalized?asset:null});if(act==='upload.finish'){finishCalls++;assert.equal(received,a.size);finalized=true;if(lostFinish){lostFinish=false;throw Error('lost commit acknowledgement');}return ok({asset});}throw Error('unexpected request '+act);};
const saved=await ctx.r01BrandUpload(a,()=>{});assert.equal(saved.id,77);n++;check(finishCalls===1,'no blind finalization retry');check(calls.filter(x=>x==='upload.status').length===2,'status reconciles both lost replies');check(state.size===0,'confirmed upload clears local recovery');
ctx.fetch=async(url,opt)=>({ok:false,status:403,json:async()=>({error:'Sign in again'})});await assert.rejects(ctx.r01BrandUpload(a,()=>{}),/403/);n++;
ctx.uploadPaused=true;await assert.rejects(ctx.r01BrandUpload(a,()=>{}),/paused/);n++;
console.log(`${n} browser uploader checks passed (Node Web Crypto and HTTP fallback; mocked network).`);
})().catch(e=>{console.error(e);process.exit(1);});
