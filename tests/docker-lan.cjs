// Chrome garde une véritable origine HTTP privée. Chaque serveur PHP éphémère
// reçoit directement les requêtes comme proxy local et ne les relaie jamais.
const assert=require('node:assert/strict')
const {chromium}=require('playwright')
const {PDFDocument}=require('pdf-lib')
const {createHash,randomBytes}=require('node:crypto')
const {execFileSync,spawn}=require('node:child_process')
const {once}=require('node:events')
const fs=require('node:fs'),path=require('node:path'),os=require('node:os')
const php=process.env.TEST_PHP||'php'
const origin='http://192.168.1.20:8080',wrongPort='http://192.168.1.20:8590',otherIP='http://192.168.1.21:8080'
const root=fs.mkdtempSync(path.join(os.tmpdir(),'cf-docker-lan-'))
const config=path.join(root,'local.php'),storage=path.join(root,'storage'),key=root+'/installation.key'
const env=Object.fromEntries(Object.entries(process.env).filter(([k])=>!/^(COPRO_FINANCE_|ORIGINE_|PHP_CLI_SERVER_WORKERS)/i.test(k)))
Object.assign(env,{COPRO_FINANCE_DOCKER:'1',COPRO_FINANCE_PORTAL:origin,COPRO_FINANCE_DB_DRIVER:'sqlite',
 COPRO_FINANCE_CONFIG:config,COPRO_FINANCE_STORAGE:storage,COPRO_FINANCE_INSTALL_TOKEN_FILE:key})
const servers=[],errors=[]
let browser
async function serve(settings){
 const child=spawn(php,['-S','127.0.0.1:0','-t','public',path.join(root,'proxy.php')],
  {env:settings,windowsHide:true,stdio:['ignore','ignore','pipe']})
 servers.push(child)
 const [line]=await Promise.race([once(child.stderr,'data'),once(child,'exit')])
 child.stderr.resume()
 const url=String(line).match(/http:\/\/127\.0\.0\.1:[1-9]\d*/)?.[0]
 assert(url,'Démarrage du serveur PHP local')
 return {server:url}
}
async function open(proxy){
 const page=await browser.newPage({proxy,serviceWorkers:'block',locale:'en-GB'})
 page.setDefaultTimeout(10000)
 page.on('pageerror',e=>errors.push(e.name))
 await page.route('**/*',route=>[origin,wrongPort,otherIP].includes(new URL(route.request().url()).origin)?route.continue():route.abort())
 return page
}
async function status(page,url,expected,check){
 const code=(await page.goto(url)).status()
 assert.equal(code,expected,check+' · HTTP '+code+' au lieu de '+expected)
}
async function opening(page,custom=false){
 let resume
 const pending=new Promise(resolve=>{resume=resolve})
 const state=u=>u.searchParams.get('action')==='state'
 const hold=async route=>{await pending;await route.continue()}
 await page.route(state,hold)
 try{
  await page.reload({waitUntil:'domcontentloaded'})
  const panel=page.locator('.portal-opening')
  await panel.getByRole('status').waitFor()
  await page.evaluate(()=>document.fonts.ready)
  assert(await page.locator('#rail').isHidden())
  const logo=await panel.locator('img').getAttribute('src')
  assert.equal(logo,await page.locator('#rail .brand img').getAttribute('src'))
  assert.equal(logo.startsWith('data:image/png;base64,'),custom)
  if(custom){
   assert.equal(await panel.locator('h1').innerText(),'Les Jardins')
   assert.equal(await page.locator('html').getAttribute('data-brand'),'ocean')
  }
  assert(await panel.locator('.opening-delay').isHidden())
  for(const [width,height] of [[1000,620],[375,740]]){
   await page.setViewportSize({width,height})
   assert(await panel.evaluate(el=>el.scrollWidth<=el.clientWidth && el.querySelector('img').naturalWidth>0))
   assert((await panel.locator('.opening-scene').boundingBox()).height>110)
   if(process.env.TEST_SCREENSHOTS)await page.screenshot({path:path.join(process.env.TEST_SCREENSHOTS,(custom?'perso-':'ouverture-')+width+'.png')})
  }
  await page.emulateMedia({reducedMotion:'reduce'})
  assert.equal(await panel.locator('.opening-track').evaluate(el=>getComputedStyle(el,'::before').animationName),'none')
  await panel.evaluate(el=>el.querySelector('.opening-delay').getAnimations().forEach(a=>a.finish()))
  await panel.getByRole('link',{name:'Réessayer'}).waitFor()
 }finally{
  resume()
  await page.unroute(state,hold)
  await page.setViewportSize({width:1280,height:800})
 }
 await page.locator('#nav a[href="#admin"]').waitFor()
 assert.equal(await page.locator('.portal-opening').count(),0)
}
async function updates(page){
 await page.locator('[data-release-alert]').click()
 const card=page.locator('[data-releases]')
 await card.locator('[data-release-status="available"]').waitFor()
 const guide=card.locator('.docker-release')
 const command='docker pull ghcr.io/mikapst/copro-finance:latest'
 assert.equal(await guide.locator('h3').innerText(),'Image Docker 1.5.18 disponible')
 assert.deepEqual(await guide.locator('code').allTextContents(),[command])
 assert.equal(await guide.locator('button').count(),1)
 assert.equal(await guide.locator('select,[role=tab],details').count(),0)
 assert.doesNotMatch(await guide.innerText(),/compose|\.env/i)
 assert.equal(await card.locator('[data-release-auto],[data-release-install],[data-release-mail="installed"]').count(),0)
 assert.equal(await card.locator('[data-release-mail="available"]').count(),1)
 for(const width of [1280,360]){
  await page.setViewportSize({width,height:800})
  assert(await guide.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.getBoundingClientRect().right<=innerWidth))
  if(process.env.TEST_SCREENSHOTS)await guide.screenshot({path:path.join(process.env.TEST_SCREENSHOTS,'docker-latest-'+width+'.png')})
 }
 // En HTTP privé l’accès au presse-papiers peut être refusé.
 await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:undefined}))
 await guide.locator('[data-release-copy]').click()
 assert.equal(await page.evaluate(()=>getSelection().toString()),command)
 await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async text=>{window.copied=text}}}))
 await guide.locator('[data-release-copy]').click()
 assert.equal(await page.evaluate(()=>window.copied),command)
 await page.evaluate(()=>{delete navigator.clipboard;delete window.copied})
 await page.setViewportSize({width:1280,height:800})
 await card.locator('[data-release-check]').click()
 await card.locator('[data-release-status="current"]').waitFor()
 assert.equal(await page.locator('[data-release-alert],[data-release-command],[data-release-copy]').count(),0)
 await page.evaluate(()=>history.replaceState(null,'',location.pathname))
}
async function share(page,proxy){
 const token=await page.evaluate(async()=>{
  const id='2040-2041'
  const post=async(action,data,year=id)=>{
   const suffix='&exercise='+year
   const {nonce}=await (await fetch('/?action=state'+suffix)).json()
   const res=await fetch('/?action='+action+suffix,{method:'POST',
    headers:{'Content-Type':'application/json','X-Finance-Nonce':nonce},body:JSON.stringify(data)})
   if(!res.ok)throw Error(action+' · '+res.status)
   return res.json()
  }
  await post('create',{id,title:'Exemple',start:'2040-10-01',end:'2041-09-30'},'')
  await post('record',{kind:'action',rev:0,data:{title:'Éclairage',priority:'Normale',status:'À faire',owner:'PRIVÉ'}})
  const {view}=await (await fetch('/?action=state&exercise='+id)).json()
  const settings={previous:'',hours:1,scope:'board',exerciseRev:view.exercise.rev}
  const {proof}=await post('actionShare',{...settings,mode:'preview'})
  return (await post('actionShare',{...settings,mode:'create',confirm:true,proof})).token
 })
 const guest=await open(proxy)
 const [response,doc]=await Promise.all([
  guest.waitForResponse(r=>r.request().method()==='POST'&&r.url()===origin+'/?action=publicActions'),
  guest.goto(origin+'/?action=publicActions#'+token)
 ])
 for(const r of [doc,response])assert.equal(r.headers()['referrer-policy'],'no-referrer')
 assert.equal(response.status(),200,'Lecture du tableau partagé')
 assert.equal(await response.request().headerValue('referer'),null)
 assert.equal(await response.request().headerValue('cookie'),null)
 await guest.locator('.task-public-card').getByText('Éclairage').waitFor()
 assert.doesNotMatch(await guest.locator('#shared-board').innerText(),/PRIVÉ/)
 assert.equal(await guest.locator('#shared-board :is(a,form,input,button:not([data-public-view],.task-public-open))').count(),0)
 await guest.close()
}
;(async()=>{
 try{
  fs.mkdirSync(storage)
  execFileSync(php,['docker/prepare.php','--start'],{env,stdio:'ignore',windowsHide:true})
  const token=fs.readFileSync(key,'utf8').trim(),password=randomBytes(24).toString('hex')
  // Équivalent du SetEnvIfExpr de docker/apache.conf pour le proxy de confiance.
  fs.writeFileSync(path.join(root,'proxy.php'),`<?php
   if (($_SERVER['HTTP_X_FORWARDED_PROTO']??'')!=='https') return false;
   $_SERVER['HTTPS']='on';
   require $_SERVER['DOCUMENT_ROOT'].'/index.php';`)
  const disabled=await serve(env)
  browser=await chromium.launch({channel:'chrome',headless:true,proxy:disabled})
  const closed=await open(disabled)
  await status(closed,origin,403,'HTTP LAN interdit par défaut')
  const automatic={...env}
  delete automatic.COPRO_FINANCE_PORTAL
  const enabled=await serve(automatic)
  const page=await open(enabled)
  // Réponses locales indépendantes de la publication réelle, sans requête vers GitHub.
  await page.route(u=>['updates','updatesCheck','updatesDiscover'].includes(u.searchParams.get('action')),async route=>{
   const available=new URL(route.request().url()).searchParams.get('action')!=='updatesCheck'
   return route.fulfill({json:{docker:true,classic:false,current:'1.5.17',latest:available?'1.5.18':'1.5.17',
    available,checked:new Date().toISOString(),offer:'a'.repeat(64),mail:{available:true,ready:'off'}}})
  })
  const refusals=async()=>{
   await status(page,wrongPort,403,'Port non déclaré')
   await page.setExtraHTTPHeaders({'X-Forwarded-Proto':'https'})
   await status(page,origin,403,'HTTPS annoncé par le proxy')
   await page.setExtraHTTPHeaders({})
  }
  await refusals()
  await status(page,origin,200,'Assistant sur l’adresse LAN déclarée')
  assert.deepEqual(await page.evaluate(()=>[location.origin,isSecureContext,!!crypto.subtle]),[origin,false,false])
  const csrf=(await page.context().cookies(origin)).find(c=>c.name==='ofInstallLan8080')
  assert(csrf?.httpOnly&&!csrf.secure&&csrf.sameSite==='Strict','Cookie de l’assistant LAN')
  const form=page.locator('#install-form[data-docker][data-driver=sqlite]')
  assert.equal(await form.locator('[name=portal]').inputValue(),origin)
  // Le navigateur suggère l’anglais. Le choix du français doit ensuite primer sur cet appareil.
  const language=page.locator('#install-locale')
  assert.equal(await language.inputValue(),'en')
  await language.selectOption('fr')
  assert.equal(await page.locator('html').getAttribute('lang'),'fr')
  await form.locator('#token').fill(token)
  const next=()=>page.locator('#next').click()
  await next()
  await next()
  await form.locator('[name=auth_mode][value=wordpress_oidc]').check()
  assert(await page.locator('#wordpress-https').isVisible())
  assert(await page.locator('#next').isHidden())
  assert.deepEqual(await form.evaluate(async f=>{
   const r=await fetch('/?action=installCheck',{method:'POST',headers:{'Content-Type':'application/json'},
    body:JSON.stringify(Object.fromEntries(new FormData(f)))})
   return [r.status,(await r.json()).details?.field]
  }),[403,'oidc'])
  await page.locator('#wordpress-use-local').click()
  const email='admin@example.test'
  for(const [name,value] of Object.entries({admin_first_name:'Lou',admin_name:'Test',admin_email:email,
   admin_password:password,admin_confirm:password}))await form.locator('[name='+name+']').fill(value)
  await next()
  await form.locator('[name=confirm]').check()
  assert(!fs.existsSync(config))
  await next()
  await page.locator('#open-portal').click()
  assert(fs.existsSync(config))
  await page.locator('#email').fill(email)
  await page.locator('#password').fill(password)
  await page.locator('#login-form [type=submit]').click()
  await page.locator('#nav a[href="#admin"]').waitFor()
  await opening(page)
  await updates(page)
  const logo=await page.evaluate(()=>{
   const c=document.createElement('canvas'),g=c.getContext('2d')
   c.width=c.height=64
   g.fillStyle='#87d6e4'
   g.beginPath();g.ellipse(20,25,11,22,-.8,0,Math.PI*2);g.fill()
   g.fillStyle='#fff'
   g.beginPath();g.ellipse(44,23,10,19,.8,0,Math.PI*2);g.fill()
   g.fillRect(29,36,6,23)
   return c.toDataURL()
  })
  fs.writeFileSync(path.join(storage,'branding.json'),JSON.stringify({name:'Jardins Finance',residence:'Les Jardins',rev:1,theme:'ocean',logo}))
  await opening(page,true)
  const cookies=await page.context().cookies(origin)
  assert(!cookies.some(c=>c.name.startsWith('ofInstall')))
  const session=cookies.find(c=>c.name==='ofLocalLan8080')
  assert(session?.httpOnly&&!session.secure&&session.sameSite==='Lax'&&session.path==='/', 'Cookie de session LAN')
  await page.reload()
  await page.locator('#nav a[href="#admin"]').waitFor()
  assert.deepEqual(await page.evaluate(async()=>{
   const {authMode,user}=await (await fetch('/?action=state')).json()
   const {driver}=await (await fetch('/?action=technical')).json()
   return [authMode,user.role,user.admin,driver]
  }),['local','Administrateur',true,'SQLite'])
  await share(page,enabled)
  await status(page,otherIP,403,'Adresse différente après installation')
  const explicit=await open(await serve({...env,COPRO_FINANCE_ALLOW_HTTP_LAN:'1'}))
  await status(explicit,origin,200,'Ancienne configuration explicite')
  await explicit.close()
  await closed.context().addCookies(cookies)
  await status(closed,origin,403,'Désactivation du LAN malgré la session ouverte')
  await refusals()
  await status(page,origin,200,'Session persistante sur le port déclaré')
  const pdf=await PDFDocument.create()
  pdf.addPage()
  const bytes=await pdf.save()
  const digest=await page.evaluate(async data=>{
   const {fingerprint}=await import('/assets/document-reader.js')
   return fingerprint(new Blob([Uint8Array.from(data)],{type:'application/pdf'}))
  },Array.from(bytes))
  assert.equal(digest,createHash('sha256').update(bytes).digest('hex'))
  assert.deepEqual(errors,[])
  console.log('Docker · HTTP automatique et explicite, adresse confirmée, installation SQLite, session locale, partage, empreinte PDF et refus contrôlés')
 }finally{
  await browser?.close()
  for(const child of servers)if(child.pid&&child.exitCode===null&&child.signalCode===null){child.kill();await once(child,'exit')}
  if(path.dirname(root)===path.resolve(os.tmpdir())&&path.basename(root).startsWith('cf-docker-lan-'))
   fs.rmSync(root,{recursive:true,force:true,maxRetries:3})
 }
})().catch(err=>{
 console.error(err.message.split('\n')[0].replace(/[a-f0-9]{32,}/ig,'…'),err.stack.match(/docker-lan\.cjs:\d+:\d+/)?.[0]||'')
 process.exitCode=1
})
