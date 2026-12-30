// Installations indépendantes du ZIP. Comptes, GitHub et SMTP exclusivement fictifs.
// En option, --bootstrap rejoue le bouton d’un ancien ZIP officiel vers le nouveau
// avec TEST_PREVIOUS_PORTAL_ZIP et TEST_PORTAL_ZIP, chacun accompagné de son .sha256.
const assert=require('node:assert/strict')
const {chromium}=require('playwright')
const {spawn,spawnSync,execFileSync}=require('node:child_process')
const {once}=require('node:events')
const {randomBytes}=require('node:crypto')
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),net=require('node:net')
const php=process.env.TEST_PHP||path.resolve('.tools/php/php.exe')
const args=process.env.TEST_PHP?[]:['-n','-d','extension_dir='+path.resolve('.tools/php/ext'),
 ...['pdo_sqlite','mbstring','fileinfo','zip','sodium','gd','curl','openssl'].flatMap(x=>['-d','extension='+x])]
const host=path.resolve('tests/update-host.php')
const prepend=[...args,'-d','auto_prepend_file='+host]
const isAction=action=>r=>new URL(r.url()).searchParams.get('action')===action
async function exercise(browser,mode){
 const web=mode==='web'
 const bootstrap=mode==='bootstrap'
 const series=['series','series-worker','migration'].includes(mode)
 const workerSeries=mode==='series-worker'
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'cf-updates-')),site=path.join(dir,'site')
 const storage=path.join(dir,'cf-contacts-test')
 const env={...process.env,TEST_UPDATE_SITE:dir,COPRO_FINANCE_CONFIG:path.join(storage,'config.php'),
  COPRO_FINANCE_DOCKER:'0',COPRO_FINANCE_APP:''}
 let server
 try{
  const probe=net.createServer().listen(0,'127.0.0.1')
  await once(probe,'listening')
  const address='127.0.0.1:'+probe.address().port,url='http://'+address
  probe.close()
  await once(probe,'close')
  fs.mkdirSync(storage)
  const password=randomBytes(30).toString('hex')
  execFileSync(php,[...args,'tests/contacts-fixture.php',storage,url],{input:password,env})
  execFileSync(php,[...args,host,mode==='scheduled'?'web':mode],{env})
  const [from,to]=JSON.parse(fs.readFileSync(path.join(dir,'versions.json')))
  const changesSeries=from.split('.').slice(0,2).join('.')!==to.split('.').slice(0,2).join('.')
  if(!bootstrap)assert.equal(changesSeries,series)
  const state=path.join(storage,'portal-updates.json')
  const read=()=>JSON.parse(fs.readFileSync(state))
  const change=fn=>{const s=read();fn(s);fs.writeFileSync(state,JSON.stringify(s))}
  const run=(expected=0,mode='--worker')=>{
   const r=spawnSync(php,[...prepend,'bin/update.php',mode],{cwd:site,env,encoding:'utf8',windowsHide:true})
   assert.equal(r.status,expected,r.stderr||r.stdout)
   return r.stdout
  }
  const log=path.join(dir,'network.log')
  const backups=path.join(storage,'backups')
  const outbox=path.join(dir,'outbox.jsonl')
  const messages=()=>fs.existsSync(outbox)?fs.readFileSync(outbox,'utf8').trim().split('\n').map(line=>JSON.parse(line)):[]
  const checkTemplate=(m,installed)=>{
   const [major,minor,patch]=from.split('.').map(Number)
   if(bootstrap&&major===1&&(minor<5||minor===5&&patch<6))return
   assert(m.subject.startsWith('Horizon Finance · ')&&m.body.includes('#123951'))
   assert(m.body.includes('cid:copro-logo')&&m.body.includes('cid:copro-maintenance'))
   assert(m.images['copro-logo']&&m.images['copro-maintenance'])
   assert(m.body.includes('align="center" style="padding:22px'))
   if(!bootstrap){
    assert.equal(m.body.includes('data-updated="yes"'),installed,'La confirmation utilise le modèle de la version installée')
    assert(m.body.includes('color:#87D6E4">Finance</span>'))
   }
  }
  if(mode==='scheduled'){
   fs.writeFileSync(state,JSON.stringify({automatic:true}))
   run(0,'--check')
   assert.deepEqual(messages(),[],'Pas de notification de disponibilité en mode automatique')
   run(0,'--scheduled')
   const [mail]=messages()
   assert.equal(read().result,'installed')
   assert(mail.html&&mail.subject.includes(to)&&mail.subject.includes('installé')&&mail.alt.includes(from))
   assert.deepEqual(mail.recipients,['administrator@example.test'])
   checkTemplate(mail,true)
   run(0,'--scheduled')
   assert.equal(messages().length,1)
   assert.equal(fs.readdirSync(backups).length,1)
   console.log('Automatique · une confirmation, aucune annonce et une seule sauvegarde')
   return
  }
  const verifyMessages=count=>{
   const mail=messages()
   assert.equal(mail.length,count,'Nombre de notifications reçues')
   for(const [index,m] of mail.entries()){
    assert(m.smtp&&m.host==='smtp.example.test'&&m.from==='portail@example.test')
    assert.deepEqual(m.recipients,['administrator@example.test'])
    assert(m.subject.includes(to))
    assert.match(m.subject,index===0?/disponible/i:/installé/i)
    assert.equal(m.charset.toUpperCase(),'UTF-8')
    assert.equal(m.html,true)
    checkTemplate(m,index===1)
    assert.match(m.body,/<[a-z][^>]*>/i)
    assert(!/<[a-z][^>]*>/i.test(m.alt))
    for(const body of [m.body,m.alt]){
     assert(body.includes(to)&&body.includes(from))
     assert(body.includes(url+'/?maintenance=updates#admin'))
    }
   }
  }
  const unchanged=()=>{
   assert(!fs.existsSync(backups),'Aucune sauvegarde avant autorisation et vérification des migrations')
   assert(!fs.readdirSync(site).some(name=>name.startsWith('.copro-')))
   assert(!fs.readdirSync(storage).some(name=>name.startsWith('.portal-update-')))
   assert(!fs.existsSync(path.join(site,'public/assets/new/test.js')))
   assert(!fs.existsSync(path.join(site,'migrations/999.sql')))
   assert.equal(fs.readFileSync(path.join(site,'app/version.php'),'utf8').trim().split('\n').pop(),"return '"+from+"';")
  }
  if(series){
   fs.writeFileSync(state,JSON.stringify({automatic:true}))
   assert.match(run(0,'--scheduled'),/Confirmez la mise à jour/)
   const result=read()
   assert.equal(result.result,'manual','Le changement de série nécessite un accord explicite')
   assert.equal(result.latest,to)
   assert.equal(result.job,null)
   assert.equal(result.automatic,true)
   unchanged()
   verifyMessages(1)
   assert.match(messages()[0].alt,/nouvelle série.*confirmation/iu)
   if(workerSeries)run()
  }
  server=spawn(php,[...prepend,'-S',address,'-t','public'],{cwd:site,env,windowsHide:true,stdio:['ignore','ignore','pipe']})
  await once(server.stderr,'data')
  server.stderr.resume()
  const errors=[]
  const login=async role=>{
   const p=await browser.newPage({locale:'fr-FR',viewport:{width:1270,height:940},serviceWorkers:'block'})
   p.setDefaultTimeout(18000)
   p.on('pageerror',e=>errors.push(e.message))
   await p.route('**/*',route=>new URL(route.request().url()).origin===url?route.continue():route.abort())
   await p.goto(url)
   await p.fill('#login-form #email',role+'@example.test')
   await p.fill('#login-form input[type=password]',password)
   const calls=[]
   const observe=r=>{if(isAction('updatesDiscover')(r))calls.push(r)}
   p.on('request',observe)
   const [discovery]=await Promise.all([p.waitForResponse(isAction('updatesDiscover')),p.waitForNavigation(),
    p.locator('#login-form').evaluate(form=>form.requestSubmit())])
   const req=discovery.request(),nonce=req.headers()['x-finance-nonce']
   assert.equal(discovery.status(),200,role)
   const data=await discovery.json()
   assert.equal(req.method(),'POST')
   assert.deepEqual(req.postDataJSON(),{})
   assert(nonce)
   p.off('request',observe)
   assert.equal(calls.length,1,role+' · vérification unique à la connexion')
   const send=async(action,body={},token=nonce)=>p.evaluate(async([address,action,body,token])=>{
    const endpoint=new URL(address)
    endpoint.searchParams.set('action',action)
    const res=await fetch(endpoint,action==='updates'?{}:{method:'POST',
     headers:{'Content-Type':'application/json','X-Finance-Nonce':token},body:JSON.stringify(body)})
    return res.status
   },[req.url(),action,body,token])
   assert.equal(await send('updatesDiscover',{},'invalide'),403)
   return {p,data,send}
  }
  // Un échec ancien ne doit pas bloquer l’annonce d’une version plus récente.
  const oldNotice={version:'1.5.3',status:'failed'}
  if(web)fs.writeFileSync(state,JSON.stringify({notices:{available:oldNotice}}))
  if(web)for(const role of ['copro_finance_conseil_syndical','copro_finance_coproprietaire','copro_finance_syndic']){
   const {p,data,send}=await login(role)
   assert.deepEqual(data,{ok:true},role+' · aucune donnée de maintenance renvoyée')
   assert.equal(await p.locator('[data-release-alert],[data-releases]').count(),0)
   for(const action of ['updates','updatesCheck','updatesMode','updatesMail','updatesCancel','updatesInstall','updatesStep']){
    assert.equal(await send(action),403,role+' · '+action)
   }
   verifyMessages(1)
   await p.close()
  }
  const {p,data,send}=await login('administrator')
  assert.equal(fs.readFileSync(log,'utf8'),'appel\n','Un seul contrôle GitHub partagé entre les profils')
  assert(data.available&&data.latest===to&&!data.webIssue)
  assert.equal(data.compatible,!changesSeries)
  if(!bootstrap||changesSeries)assert.equal(data.manualCompatible,true)
  assert.equal(data.workerReady,workerSeries)
  assert(data.mail.available&&data.mail.installed)
  assert.equal(await send('updatesDiscover',{url:'https://example.test/'}),422)
  const alert=p.locator('#rail [data-release-alert]')
  await alert.waitFor()
  assert.equal(await alert.getAttribute('href'),'#admin')
  assert.equal(await alert.getAttribute('data-release-alert'),to)
  await alert.click()
  const card=p.locator('[data-releases]'),button=card.locator('[data-release-install]')
  const verify=card.locator('[data-release-check]')
  const primary=async control=>assert(await control.evaluate(el=>el.classList.contains('button-confirm')))
  const checkPlacement=async mobile=>{
   const actions=card.locator('.release-actions')
   assert.equal(await actions.locator('[data-release-install]').count(),1)
   await primary(button)
   assert(!await verify.evaluate(el=>el.classList.contains('button-confirm')))
   const [installBox,verifyBox,infoBox]=await Promise.all([button.boundingBox(),verify.boundingBox(),card.locator('.admin-period').boundingBox()])
   assert(installBox.y+installBox.height<=infoBox.y,'Installation proposée avant le détail des versions')
   if(mobile)assert(installBox.y+installBox.height<=verifyBox.y,'Installation en premier sur téléphone')
   else assert(Math.abs(installBox.y-verifyBox.y)<2,'Vérification et installation sur la même ligne')
  }
  const badge=async(status,label)=>{
   const tag=card.locator('.release-heading [role=status][data-release-status="'+status+'"]')
   await tag.waitFor()
   assert.equal((await tag.innerText()).trim(),label)
  }
  const assetVersion=async()=>{
   // Les imports relatifs, y compris différés, doivent changer d’adresse avec le point d’entrée.
   const files=await p.evaluate(async()=>{
    await import('/assets/task-dashboard.js')
    return performance.getEntriesByType('resource').map(e=>new URL(e.name))
     .filter(u=>/^\/assets\/.*\.(js|css)$/.test(u.pathname)).map(u=>[u.pathname,u.search])
   })
   const params=new Set(files.map(([,search])=>search))
   assert.equal(params.size,1,'Même version pour les modules et les styles')
   const [stamp]=params
   assert.match(stamp,/^\?v=[0-9a-f]{16}$/)
   for(const file of ['app.js','admin-page.js','admin-settings.js','ui.js','task-dashboard.js','admin.css']){
    assert(files.some(([name])=>name==='/assets/'+file),file)
   }
   return stamp
  }
  const shot=async label=>{
   if(!web||!process.env.TEST_SCREENSHOTS)return
   fs.mkdirSync(process.env.TEST_SCREENSHOTS,{recursive:true})
   const size=p.viewportSize()
   try{
    await p.setViewportSize({...size,height:Math.ceil((await card.boundingBox()).height)+420})
    await card.evaluate(el=>el.scrollIntoView({block:'center',behavior:'instant'}))
    await card.screenshot({path:path.join(process.env.TEST_SCREENSHOTS,'update-'+label+'.png')})
   }finally{await p.setViewportSize(size)}
  }
  const check=async()=>{
   const [response]=await Promise.all([p.waitForResponse(isAction('updatesCheck')),card.locator('[data-release-check]').click()])
   await card.locator('[data-release-notice]').filter({hasText:'Vérification terminée'}).waitFor()
   return response
  }
  await button.waitFor()
  if(!bootstrap)await badge('available','Mise à jour disponible')
  if(web){
   const hits=()=>fs.readFileSync(log,'utf8').trim().split('\n').length
   const reopen=async age=>{
    await p.locator('[data-admin-section=home]').click()
    // Une mise à jour s’est terminée juste avant la publication du correctif suivant.
    change(s=>{
     s.latest=from
     s.checked=new Date(Date.now()-age).toISOString()
     s.job={status:'installed',from:'1.0.0',to:from,created:s.checked}
    })
    await p.locator('[data-admin-section=system]').click()
   }
   await reopen(1000)
   await badge('current','À jour')
   await primary(verify)
   assert.equal(hits(),1,'Une ouverture rapprochée réutilise le résultat commun')
   assert.equal(await button.count(),0)
   for(const count of [2,3]){
    const response=await check()
    assert.deepEqual(response.request().postDataJSON(),{})
    await badge('available','Mise à jour disponible')
    assert.equal(hits(),count,'Chaque clic manuel interroge le dépôt immédiatement')
    assert(await card.locator('[data-release-check]').isEnabled())
   }
   await reopen(12*60*60*1000)
   await badge('current','À jour')
   assert.equal(await send('updatesDiscover'),200)
   assert.equal(hits(),3,'Les visites automatiques restent espacées de 24 h')
   await check()
   await button.waitFor()
   assert.equal(hits(),4,'La recherche manuelle ignore le cache des visites')
   assert.equal(read().job.status,'installed')
   const previous=card.locator('.release-previous')
   assert(!await previous.evaluate(el=>el.open))
   await previous.locator('summary').click()
   assert(await previous.locator('[data-release-result]').isVisible())
   await previous.locator('summary').click()
   await p.setViewportSize({width:1270,height:940})
   await checkPlacement(false)
   assert.deepEqual(read().notices.available,{version:to,status:'sent'})
   // Simuler un échec pour la version proposée, puis revérifier sans réexpédier.
   change(s=>{s.job=null;s.notices.available.status='failed'})
   await check()
   assert.equal(await card.locator('.release-mail .warn').innerText(),'Échec de l’envoi · '+to)
   assert.match(await card.locator('.release-mail').innerText(),/Testez l’envoi.*Messagerie SMTP/)
   verifyMessages(1)
   console.log('Maintenance · visites espacées de 24 h, recherches manuelles consécutives et nouvelle offre après installation OK')
  }
  const previousAssets=web?await assetVersion():null
  assert((await button.innerText()).includes(to))
  assert.equal(await card.locator('[data-release-auto]').isChecked(),series)
  assert((await card.locator('[data-worker-command]').textContent()).endsWith(' --worker'))
  assert.equal(await card.locator('.release-worker').evaluate(el=>el.open),false)
  await shot('ready')
  await p.setViewportSize({width:360,height:800})
  const mobile=async()=>assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Débordement sur mobile')
  await mobile()
  if(web)await checkPlacement(true)
  await shot('mobile')
  const progress=card.locator('[data-release-result] progress')
  const reload=card.locator('[data-release-reload]')
  const payload={version:to,offer:data.offer}
  const post=(body=payload,token)=>send('updatesInstall',body,token)
  assert.equal(await post(payload,'invalide'),403)
  assert.equal(await post({...payload,url:'https://example.test/'}),422)
  assert.equal(await post({...payload,offer:'0'.repeat(64)}),409)
  if(bootstrap){
   verifyMessages(1)
   let install=button
   if(changesSeries){
    assert.equal(await post(),409,'La nouvelle série nécessite une confirmation')
    await button.click()
    install=card.locator('[data-release-confirm]')
    await install.waitFor()
    const title=await card.locator('#release-series-title').innerText()
    assert(title.includes(from)&&title.includes(to))
    assert.equal(read().job,null)
    unchanged()
   }
   const [accepted]=await Promise.all([p.waitForResponse(isAction('updatesInstall')),install.click()])
   assert.equal(accepted.status(),200)
   assert.deepEqual(accepted.request().postDataJSON(),changesSeries?{...payload,from,confirmSeries:true}:payload)
   await reload.waitFor({timeout:30000})
   assert.equal(read().job.mode,'web')
   verifyMessages(2)
   console.log('ZIP '+from+' → '+to+' · mise à jour par le bouton de la version précédente')
  }else if(series){
   assert.equal(data.mail.ready,'ready')
   assert.equal(await post(),409,'Refus sans confirmation de la série')
   assert.equal(await post({...payload,confirmSeries:true}),409,'Refus sans version de départ')
   const approved={...payload,from,confirmSeries:true}
   for(const body of [{...payload,from},{...approved,from:to},{...approved,confirmSeries:false},{...approved,confirmSeries:'true'}]){
    assert.equal(await post(body),409,'Confirmation stricte et limitée à la version de départ')
   }
   assert.equal(read().job,null)
   verifyMessages(1)
   const confirm=card.locator('[data-release-confirm]'),dismiss=card.locator('[data-release-dismiss]')
   const requests=[],steps=[]
   p.on('request',req=>{
    if(isAction('updatesInstall')(req))requests.push(req.postDataJSON())
    if(isAction('updatesStep')(req))steps.push(req.postDataJSON())
   })
   assert(!await confirm.isVisible())
   await button.click()
   await confirm.waitFor()
   const title=await card.locator('#release-series-title').innerText()
   assert(title.includes(from)&&title.includes(to))
   await mobile()
   await dismiss.click()
   await confirm.waitFor({state:'hidden'})
   await button.waitFor()
   assert(await button.evaluate(el=>el===document.activeElement))
   assert.deepEqual(requests,[],'Annuler ne crée aucune demande')
   assert.equal(read().job,null)
   assert.equal(fs.readFileSync(log,'utf8'),'appel\n','Annuler ne télécharge aucun paquet')
   unchanged()
   await p.setViewportSize({width:1270,height:940})
   if(mode==='series')await card.evaluate(el=>{
    // Vérifier les valeurs même si l’hébergeur regroupe les lignes du flux.
    window.observedPercent=[]
    new MutationObserver(list=>{
     for(const item of list)if(item.target.tagName==='PROGRESS')window.observedPercent.push(item.oldValue,item.target.value)
    }).observe(el,{subtree:true,attributes:true,attributeFilter:['value'],attributeOldValue:true})
   })
   await button.click()
   const [accepted]=await Promise.all([p.waitForResponse(isAction('updatesInstall')),confirm.click()])
   assert.equal(accepted.status(),200)
   assert.deepEqual(requests,[approved])
   const queuedPublic=(await accepted.json()).job
   assert.equal(queuedPublic.status,'queued')
   assert(!['seriesApproval','runtime','instance','digest','baseDigest'].some(key=>Object.hasOwn(queuedPublic,key)))
   if(workerSeries){
    await card.locator('[data-release-cancel]').waitFor()
    const queued=read().job
    assert.equal(queued.status,'queued')
    assert.equal(queued.mode,'worker')
    assert.deepEqual(queued.seriesApproval,[from,to,data.offer])
    assert(queued.runtime.php&&queued.runtime.extensions.includes('pdo_sqlite'))
    assert.equal(await send('updatesStep',{id:queued.id,step:'queued'}),409)
    run(0,'--scheduled')
    assert.deepEqual(read().job,queued,'La tâche quotidienne laisse intacte la demande explicite')
    unchanged()
    run()
   }
   if(mode==='migration'){
    await card.locator('[data-release-result]').filter({hasText:/migration/i}).waitFor({timeout:30000})
    assert.equal(read().job.status,'migration')
    assert(!read().job.backup)
    assert.equal(await button.count(),0)
    unchanged()
    execFileSync(php,[...args,host,'verify-migration'],{env})
    verifyMessages(1)
    assert.deepEqual(steps.map(s=>s.step),['queued','sourceReady','packagesReady'])
    await p.close()
    assert.deepEqual(errors,[])
    console.log('Nouvelle série avec migration 999 · intervention manuelle avant sauvegarde, code et schéma intacts')
    return
   }
   await reload.waitFor({timeout:30000})
   assert.equal(read().job.mode,workerSeries?'worker':'web')
   if(mode==='series'){
    const observed=await p.evaluate(()=>window.observedPercent.map(Number))
    for(const n of [42,48,55,62,68,78,85,95])assert(observed.includes(n),'Étape reçue dans Chrome · '+n+' %')
   }
   if(!workerSeries)assert.deepEqual(steps.map(s=>s.step),['queued','sourceReady','packagesReady'])
   verifyMessages(2)
   console.log(mode+' · changement automatique refusé, alerte unique, annulation et confirmation explicite vérifiées')
  }else if(web){
   assert.equal(data.mail.ready,'ready')
   for(const name of ['available','installed']){
    assert(await card.locator('[data-release-mail="'+name+'"]').isChecked())
   }
   verifyMessages(1)
   assert.equal(await send('updatesMail',{available:true,installed:false},'invalide'),403)
   assert.equal(await send('updatesMail',{available:true,installed:'oui'}),422)
   assert.equal(await send('updatesStep',{id:'x',step:'queued'}),409)
   assert.equal(await send('updatesStep',{id:'x',step:'replacing'}),422)
   // Le serveur a enregistré la première étape, mais le navigateur perd la réponse.
   const routeSteps='**/*action=updatesStep*'
   let lost
   await p.route(routeSteps,async route=>{
    lost=route.request().postDataJSON()
    await route.fetch()
    await route.abort('connectionreset')
   },{times:1})
   const [install]=await Promise.all([p.waitForRequest(isAction('updatesInstall')),button.click()])
   assert.deepEqual(install.postDataJSON(),payload)
   const resume=card.locator('[data-release-resume]')
   await resume.waitFor()
   const paused=read().job
   assert.equal(paused.mode,'web')
   assert.equal(paused.status,'sourceReady')
   assert.deepEqual(lost,{id:paused.id,step:'queued'})
   assert.equal(await progress.getAttribute('value'),'20')
   assert.equal(await card.locator('[data-release-percent]').innerText(),'20 %')
   assert.equal(await post(),409)
   assert.equal(await send('updatesStep',lost),409)
   const next={id:paused.id,step:'sourceReady'}
   assert.equal(await send('updatesStep',next,'invalide'),403)
   assert.equal(await send('updatesStep',{...next,id:'0'.repeat(32)}),409)
   assert.equal(await send('updatesStep',{...next,path:'autre.zip'}),422)
   await p.reload()
   await resume.waitFor()
   assert.deepEqual(read().job,paused,'Aucune réexécution après le rechargement')
   const cache=path.join(storage,'.portal-update-'+paused.id+'-base.zip')
   fs.appendFileSync(cache,'fichier modifié')
   const [resumed]=await Promise.all([p.waitForRequest(isAction('updatesStep')),resume.click()])
   assert.deepEqual(resumed.postDataJSON(),next)
   await card.getByText('Le paquet a changé.',{exact:false}).waitFor()
   assert.equal(read().job.status,'changed')
   assert(!fs.existsSync(cache)&&!fs.existsSync(backups))
   assert.equal(await post(),409)
   await check()
   verifyMessages(1)
   await p.setViewportSize({width:1270,height:940})
   // Un clic sans tâche planifiée. Perdre la toute dernière réponse ne doit pas rejouer le remplacement.
   const steps=[],values=[],reported=[]
   let proceed
   const pause=new Promise(resolve=>{proceed=resolve})
   await p.route(routeSteps,async route=>{
    const step=route.request().postDataJSON()
    steps.push(step)
    values.push(await progress.getAttribute('value'))
    if(step.step==='sourceReady')await pause
    if(step.step==='packagesReady'){
     const response=await route.fetch()
     for(const line of (await response.text()).trim().split('\n')){
      const event=JSON.parse(line)
      if(event.phase)reported.push(event.phase)
     }
     await route.abort('connectionreset')
    }else await route.continue()
   })
   const second=req=>isAction('updatesStep')(req)&&req.postDataJSON().step==='sourceReady'
   try{
    await Promise.all([p.waitForRequest(second),button.click()])
    await card.locator('.release-phases summary').click()
    assert.equal(await card.locator('.release-phases li[aria-current=step]').innerText(),'Télécharger la nouvelle version')
    await shot('progress')
    await p.setViewportSize({width:360,height:800})
    await mobile()
    // Décaler uniquement le chronomètre de cet onglet. Garder les mesures réseau natives après rechargement.
    await p.evaluate(()=>{performance.now=()=>Performance.prototype.now.call(performance)+31000})
    await card.locator('[data-release-wait]').filter({hasText:'Aucun nouveau signal'}).waitFor()
    assert.equal(await progress.getAttribute('value'),'20','Le temps écoulé ne simule aucun avancement')
    await p.setViewportSize({width:1270,height:940})
   }finally{
    await p.evaluate(()=>{delete performance.now})
    proceed()
   }
   await reload.waitFor({timeout:30000})
   await p.unroute(routeSteps)
   assert.deepEqual(values,['0','20','40'])
   assert.deepEqual([...new Set(reported)],['checking','preparing','backup','attachments','compressing','verifyingBackup','replacing','verifyingInstall'])
   assert.deepEqual(steps,['queued','sourceReady','packagesReady'].map(step=>({id:read().job.id,step})))
   assert.equal(await progress.getAttribute('value'),'100')
   assert.equal(await progress.getAttribute('max'),'100')
   assert.equal(await card.locator('[data-release-percent]').innerText(),'100 %')
   assert.equal(await card.locator('.release-phases li.is-done').count(),5)
   assert(!await card.locator('[data-release-wait]').isVisible())
   assert.equal(read().job.mode,'web')
   assert.equal(read().heartbeat,null)
   assert.equal(await send('updatesStep',steps.at(-1)),409)
   assert(!fs.readdirSync(storage).some(name=>name.startsWith('.portal-update-')))
   verifyMessages(2)
   console.log('Contrôle partagé, profils, nonce, progression web, reprise et perte de la réponse finale vérifiés')
  }else{
   await check()
   fs.unlinkSync(log)
   run()
   run(0,'--scheduled')
   assert(!fs.existsSync(log),'Aucun appel GitHub à vide ou sans activation quotidienne')
   await card.locator('.release-worker summary').click()
   await card.locator('[data-worker-refresh]').click()
   await card.locator('[data-release-notice]').filter({hasText:'Traitement en arrière-plan actif'}).waitFor()
   const [install]=await Promise.all([p.waitForRequest(isAction('updatesInstall')),button.click()])
   const cancel=card.locator('[data-release-cancel]')
   await cancel.waitFor()
   assert.equal(read().job.status,'queued')
   assert.equal(read().job.mode,'worker')
   assert.equal(await send('updatesStep',{id:read().job.id,step:'queued'}),409)
   await mobile()
   assert.deepEqual(install.postDataJSON(),payload)
   assert.equal(await post(),409)
   await p.reload()
   await cancel.click()
   await card.getByText('Demande annulée.',{exact:false}).waitFor()
   run()
   assert(!fs.existsSync(log))
   change(s=>s.heartbeat='2000-01-01T00:00:00Z')
   assert.equal(await post(),200)
   const fallback=read().job
   assert.equal(fallback.mode,'web','Retour au parcours web si la tâche ne répond plus')
   run()
   assert.deepEqual(read().job,fallback,'Le worker ne reprend pas une demande web')
   assert.equal(await send('updatesCancel',{id:fallback.id}),200)
   change(s=>s.checked='2000-01-01T00:00:00Z')
   assert.equal(await post(),409)
   await p.reload()
   await button.waitFor()
   assert(fs.existsSync(log),'Actualisation de l’offre périmée en ouvrant Maintenance')
   fs.unlinkSync(log)
   assert.equal(await post(),200)
   change(s=>delete s.job.digest)
   run()
   assert.equal(read().job.status,'expired')
   assert.equal(await post(),200)
   change(s=>s.job.created='2000-01-01T00:00:00Z')
   run()
   assert.equal(read().job.status,'expired')
   assert.equal(await post(),200)
   change(s=>s.job.status='checking')
   await p.reload()
   await card.locator('[data-release-stage]').filter({hasText:'Téléchargement et vérification des fichiers'}).waitFor()
   assert.equal(await progress.getAttribute('value'),'1')
   assert.equal(await card.locator('.release-phases li.is-done').count(),0,'Les téléchargements de la tâche viennent de commencer')
   run()
   assert.equal(read().job.status,'interrupted')
   assert(!fs.existsSync(log),'Aucun rejeu après annulation, expiration ou interruption')
   console.log('Accès admin, nonce, offre, doublon, fermeture, annulation et expiration vérifiés')
   assert.equal(await post(),200)
   const target=path.join(dir,to+'.zip'),originalSize=fs.statSync(target).size
   fs.appendFileSync(target,'changement')
   run(1)
   assert.equal(read().job.status,'changed')
   fs.truncateSync(target,originalSize)
   assert(!fs.existsSync(backups))
   assert.equal(await post(),409)
   await check()
   assert.equal(await post(),200)
   fs.writeFileSync(backups,'indisponible')
   run(1)
   assert.equal(read().job.status,'backupFailed')
   assert(!fs.existsSync(path.join(site,'.copro-previous.zip')))
   fs.unlinkSync(backups)
   await p.reload()
   await card.getByText('Échec de la sauvegarde.',{exact:false}).waitFor()
   await button.click()
   await cancel.waitFor()
   const marker=path.join(site,'.copro-updating')
   fs.writeFileSync(marker,'test')
   run(1)
   const status=await p.evaluate(async()=>{const r=await fetch('?action=updates');return [r.status,await r.json()]})
   assert(status[0]===503&&status[1].details.maintenance)
   await card.locator('[data-release-notice]').filter({hasText:'Portail en maintenance'}).waitFor()
   fs.unlinkSync(marker)
   run()
   await reload.waitFor({timeout:30000})
  }
  assert.equal(read().job.status,'installed')
  assert.deepEqual(fs.readdirSync(backups),[read().job.backup])
  assert(fs.readFileSync(path.join(site,'.copro-previous.zip')).equals(fs.readFileSync(path.join(dir,from+'.zip'))))
  assert.equal(fs.readFileSync(path.join(site,'app/version.php'),'utf8').trim().split('\n').pop(),"return '"+to+"';")
  if(!bootstrap&&process.platform!=='win32')assert((fs.statSync(path.join(site,'public/assets/new')).mode&5)===5)
  assert(!await alert.count())
  assert((await card.innerText()).includes(read().job.backup))
  await shot('installed')
  await p.setViewportSize({width:360,height:800})
  await mobile()
  await Promise.all([p.waitForResponse(isAction('updatesDiscover')),p.reload()])
  await badge('current','À jour')
  await card.getByText('Version installée · '+to).waitFor()
  assert(!await card.locator('[data-release-reload]').count())
  assert(!await button.count())
  if(web){
   assert.notEqual(await assetVersion(),previousAssets,'Après installation, un simple rechargement renouvelle les modules')
   await p.locator('[data-admin-section=home]').click()
   await p.goto(url+'/?maintenance=updates#admin')
   await card.getByText('Version installée · '+to).waitFor()
   assert.equal(await p.locator('[data-admin-section=system]').getAttribute('aria-pressed'),'true')
   await check()
   const notifications=card.locator('.release-mail')
   assert.equal(await notifications.locator('.warn').count(),0,'L’annonce ne concerne plus une version déjà installée')
   change(s=>s.notices.available=oldNotice)
   await check()
   assert.deepEqual(read().notices.available,oldNotice,'La trace du dernier essai reste intacte')
   assert(!(await notifications.innerText()).includes(oldNotice.version),'Une ancienne annonce ne décrit pas l’état actuel')
   assert.deepEqual(await notifications.locator('small').filter({hasText:'Envoyé'}).allInnerTexts(),['Envoyé · '+to])
   verifyMessages(2)
   // Les deux messages ont été générés avec les préférences initiales. Vérifier ensuite les réglages.
   const field=card.locator('[data-release-mail="available"]')
   for(const available of [false,true]){
    const [response]=await Promise.all([p.waitForResponse(isAction('updatesMail')),field.click()])
    assert.equal(response.status(),200)
    assert.deepEqual(response.request().postDataJSON(),{available,installed:true})
    await card.locator('[data-release-notice]').filter({hasText:'Préférences de notification enregistrées'}).waitFor()
    assert.deepEqual(read().mail,{available,installed:true})
    assert.equal(await field.isChecked(),available)
   }
   const current=await check()
   verifyMessages(2)
   await badge('current','À jour')
   await mobile()
   await p.setViewportSize({width:1270,height:940})
   await shot('current')
   // Contrôle expiré, panne et reprise. Aucun de ces essais ne doit déclencher d’installation.
   const answer=async body=>{
    const stub=route=>route.fulfill(body)
    await p.route(url=>url.searchParams.get('action')==='updatesCheck',stub,{times:1})
    await verify.click()
   }
   const offer={...await current.json(),available:true,latest:'9.0.0',offer:'a'.repeat(64),compatible:true,webIssue:null}
   for(const mask of [{docker:true,classic:false},{webIssue:'Installation bloquée',workerReady:false},
       {compatible:false,manualCompatible:false}]){
    await answer({json:{...offer,...mask}})
    await badge('available','Mise à jour disponible')
    assert.equal(await button.count(),0,'Offre non installable depuis le portail')
    await primary(verify)
   }
   await answer({json:{...offer,offer:null,checked:'2001-01-01T00:00:00Z'}})
   await badge('unknown','Version à vérifier')
   assert.equal(await button.count(),0)
   await answer({json:offer})
   await button.waitFor()
   await answer({status:503,json:{error:'Service de test indisponible.'}})
   await badge('unavailable','Vérification indisponible')
   assert.equal(await button.count(),0,'Ne pas conserver une offre après un échec de vérification')
   await primary(verify)
   assert(await verify.isEnabled())
   await check()
   await badge('current','À jour')
   verifyMessages(2)
   console.log('SMTP fictif · deux notifications HTML et texte, administrateur seul et aucun nouvel envoi')
  }else if(mode==='worker'||workerSeries)run()
  assert.equal(fs.readdirSync(backups).length,1)
  execFileSync(php,[...args,host,'verify'],{env})
  await p.close()
  if(series||bootstrap){
   const reopened=await login('administrator')
   assert.equal(reopened.data.current,to)
   assert(!reopened.data.available)
   await reopened.p.goto(url+'/?maintenance=updates#admin')
   await reopened.p.locator('[data-releases]').getByText('Version installée · '+to).waitFor()
   verifyMessages(2)
   await reopened.p.close()
  }
  assert.deepEqual(errors,[])
  console.log(mode+' · Installation unique, sauvegarde restaurée à part et reconnexion au portail OK')
 }finally{
  if(server&&server.exitCode===null&&server.signalCode===null){
   const closed=once(server,'exit')
   if(server.kill())await closed
  }
  if(path.dirname(dir)===os.tmpdir()&&/^cf-updates-[A-Za-z0-9_-]+$/.test(path.basename(dir)))fs.rmSync(dir,{recursive:true,force:true,maxRetries:5})
 }
}
;(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true})
 try{
  if(process.argv.includes('--bootstrap'))return await exercise(browser,'bootstrap')
  await exercise(browser,'web')
  await exercise(browser,'worker')
  await exercise(browser,'scheduled')
  await exercise(browser,'series')
  await exercise(browser,'series-worker')
  await exercise(browser,'migration')
 }finally{await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1})
