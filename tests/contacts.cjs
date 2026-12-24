// Recette sur des comptes éphémères, avec connexion par le formulaire du portail.
const assert=require('node:assert/strict')
const {chromium}=require('playwright')
const {execFileSync,spawn}=require('node:child_process')
const path=require('node:path')
const fs=require('node:fs')
const os=require('node:os')
const {randomBytes}=require('node:crypto')
const net=require('node:net')
const {once}=require('node:events')
const php=process.env.TEST_PHP||path.resolve('.tools/php/php.exe')
const args=process.env.TEST_PHP?[]:['-n','-d','extension_dir='+path.resolve('.tools/php/ext'),...['pdo_sqlite','mbstring','fileinfo','zip','sodium'].flatMap(x=>['-d','extension='+x])]
const isolated=fs.mkdtempSync(path.join(os.tmpdir(),'cf-contacts-'))
let browser,server
;(async()=>{
 const probe=net.createServer().listen(0,'127.0.0.1')
 await once(probe,'listening')
 const address='127.0.0.1:'+probe.address().port,url='http://'+address
 const password=randomBytes(32).toString('hex')
 execFileSync(php,[...args,'tests/contacts-fixture.php',isolated,url],{input:password})
 const env={...process.env,COPRO_FINANCE_CONFIG:path.join(isolated,'config.php')}
 probe.close()
 await once(probe,'close')
 server=spawn(php,[...args,'-S',address,'-t','public'],{env,windowsHide:true,stdio:'ignore'})
 browser=await chromium.launch({channel:'chrome',headless:true})
 const errors=[]
 const open=async role=>{
  const c=await browser.newContext({locale:'fr-FR',colorScheme:'light',viewport:{width:1540,height:1040}})
  const p=await c.newPage()
  p.setDefaultTimeout(15000)
  p.on('pageerror',err=>errors.push(err.message))
  p.on('response',r=>{if(r.status()>=500)console.error(r.status(),new URL(r.url()).searchParams.get('action')||new URL(r.url()).pathname)})
  await p.goto(url)
  await p.locator('#login-form #email').fill(role+'@example.test')
  await p.locator('#login-form input[type=password]').fill(password)
  await Promise.all([p.waitForNavigation(),p.locator('#login-form').evaluate(form=>form.requestSubmit())])
  await p.goto(url+'/#contacts')
  await p.locator('.ct-toolbar').waitFor()
  return p
 }
 const admin=await open('administrator'),cs=await open('copro_finance_conseil_syndical')
 const owner=await open('copro_finance_coproprietaire'),agent=await open('copro_finance_syndic')
 const edit=async(p,act)=>p.locator(`[data-ct="${act}"]`).click()
 const shot=async(p,name)=>{
  if(process.env.TEST_SCREENSHOTS)await p.screenshot({path:path.join(process.env.TEST_SCREENSHOTS,'contacts-'+name+'.png'),fullPage:name!=='partage'})
 }
 const share=async(p,key)=>p.locator(`#dialog [name=share][value=${key}]`).check()
 const save=async(p,fields={})=>{
  for(const [name,value] of Object.entries(fields))await p.locator(`#dialog [name=${name}]`).fill(value)
  await p.locator('#dialog footer .primary').click()
  await p.locator('#dialog').waitFor({state:'hidden'}).catch(async e=>{console.log(await p.locator('#dialog .warn').innerText());throw e})
 }
 const count=async(p,n)=>{
  await p.reload()
  await p.locator('.ct-toolbar').waitFor()
  assert.equal(await p.locator('.ct-card').count(),n)
 }
 assert.equal(await owner.locator('[data-ct=create]').count(),0)
 assert.equal(await agent.locator('[data-ct=mine]').count(),0)
 await edit(owner,'mine')
 assert.equal(await owner.locator('.ct-consent input:checked').count(),0)
 assert.equal(await owner.locator('.ct-consent input').count(),2)
 await save(owner,{firstName:'Lou',lastName:'Brun',email:'lou@example.test',mobile:'06 39 98 00 04'})
 await count(cs,0);await count(agent,0);await count(admin,1)
 const ownerCard=admin.locator('.ct-card.ct-owner')
 await ownerCard.locator('[data-edit-contact]').click()
 assert.equal(await admin.locator('.ct-consent input').count(),0)
 await save(admin,{lastName:'Brunet'})
 await count(owner,1)
 assert.match(await owner.locator('.ct-card').innerText(),/Lou Brunet/)
 await edit(owner,'mine')
 await share(owner,'council')
 await save(owner)
 await count(cs,1);await count(agent,0)
 assert.equal(await cs.locator('[data-edit-contact]').count(),0)
 await edit(cs,'mine')
 await share(cs,'owners');await share(cs,'council')
 await save(cs,{firstName:'Louise',lastName:'Mercier',email:'louise@example.test',phone:'01 99 00 12 03'})
 await count(owner,2);await count(agent,0)
 await edit(admin,'mine')
 await share(admin,'syndic')
 await share(admin,'council')
 await save(admin,{firstName:'Paul',lastName:'Morel',email:'paul@example.test',mobile:'06 39 98 00 05'})
 await edit(cs,'create')
 assert.match(await cs.locator('#dialog [data-ct-visibility]').innerText(),/Tous les profils/)
 assert.equal(await cs.locator('#dialog input[name=share]').count(),0)
 await save(cs,{company:'Cabinet des Rives',position:'Gestionnaire',firstName:'Eva',lastName:'Simon',mobile:'06 39 98 00 02',phone:'01 99 00 12 06',email:'gestion@example.test'})
 await edit(cs,'create')
 await cs.locator('#dialog [value=professional]').check()
 assert.match(await cs.locator('#dialog [data-ct-visibility]').innerText(),/Le syndic peut la consulter/)
 await save(cs,{company:'Atelier du Parc',position:'Électricité',firstName:'Jules',lastName:'Roux',phone:'01 99 00 12 07',email:'atelier@example.test'})
 await count(agent,3);await count(owner,3);await count(admin,5);await count(cs,5)
 for(const p of [owner,agent,cs,admin]){
  assert.equal(await p.locator('.ct-syndic a[href="mailto:gestion@example.test"]').count(),1)
  assert.equal(await p.locator('.ct-syndic [data-edit-contact]').count(),Number([admin,cs].includes(p)))
  assert.equal(await p.locator('.ct-professional a[href="mailto:atelier@example.test"]').count(),Number(p!==owner))
  assert.equal(await p.locator('.ct-professional [data-edit-contact]').count(),Number([admin,cs].includes(p)))
 }
 assert.equal(await admin.locator('.ct-card [data-edit-contact]').count(),5)
 await shot(admin,'administration')
 await shot(agent,'syndic')
 await agent.locator('[data-kind=professional]').click()
 assert.equal(await agent.locator('.ct-card').count(),1)
 assert.equal(await agent.locator('.ct-card a[href="tel:0199001207"]').count(),1)
 assert.match(await agent.locator('.ct-card .ct-bottom').innerText(),/Conseil, syndic et administrateurs/)
 await agent.locator('[data-kind=all]').click()
 assert.equal(await agent.locator('[data-ct=create],[data-edit-contact]').count(),0)
 assert.equal(await agent.locator('.ct-owner,.ct-council').count(),0)
 for(const width of [844,390,320]){
  await agent.setViewportSize({width,height:800})
  assert(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`Carnet du syndic trop large à ${width}px`)
 }
 const ownerAPI=await owner.evaluate(async()=>{
  const {api}=await import('/assets/ui.js')
  const state=await api('state')
  const listing=await api('contacts')
  const result=[]
  for(const payload of [{kind:'professional'},{kind:'personal',op:'save',account_id:123}]){
   try{await api('contactSave',payload)}catch(e){result.push(e.status)}
  }
  const csrf=await fetch('/?action=contactSave',{method:'POST',headers:{'Content-Type':'application/json'},body:'{}'})
  return {result,csrf:csrf.status,privateInState:JSON.stringify(state).includes('lou@example.test'),
   professional:JSON.stringify(listing).includes('atelier@example.test'),readOnly:!state.user.edit}
 })
 assert.deepEqual(ownerAPI,{result:[403,422],csrf:403,privateInState:false,professional:false,readOnly:true})
 assert.equal(await agent.evaluate(async()=>(await fetch('/?action=contactSave',{method:'POST'})).status),403)
 assert(!(await owner.locator('.ct-list').innerText()).includes('Atelier du Parc'))
 assert.equal(await agent.locator('.ct-list a[href="mailto:paul@example.test"]').count(),1)
 await agent.locator('a[href="#questions"]').click()
 await agent.locator('#syndic-inbox').waitFor()
 assert.equal(await agent.locator('.ct-card').count(),0)
 await cs.locator('#menu').click()
 await cs.waitForTimeout(300)
 await cs.locator('#notice').waitFor({state:'hidden'})
 await shot(cs,'clair')
 await cs.locator('.ct-search input').fill('electricite')
 assert.equal(await cs.locator('.ct-card').count(),1)
 await cs.locator('.ct-search input').fill('')
 await cs.locator('[data-kind=professional]').click()
 assert.equal(await cs.locator('.ct-card').count(),1)
 await cs.locator('[data-kind=all]').click()
 await cs.emulateMedia({media:'print'})
 assert(!await cs.locator('.ct-card').first().isVisible())
 await cs.emulateMedia({media:'screen'})
 await cs.evaluate(()=>document.documentElement.dataset.theme='dark')
 await shot(cs,'sombre')
 await cs.evaluate(()=>document.documentElement.dataset.theme='light')
 await cs.locator('#menu').click()
 for(const p of [owner,admin,cs]){
  for(const width of [844,390,320]){
   await p.setViewportSize({width,height:800})
   assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`Débordement à ${width}px`)
  }
 }
 await edit(cs,'mine')
 assert(await cs.locator('#dialog').evaluate(el=>el.scrollWidth<=el.clientWidth+1))
 await cs.setViewportSize({width:1150,height:930})
 await cs.locator('#notice').waitFor({state:'hidden'})
 await shot(cs,'partage')
 await cs.locator('#dialog input[value=owners]').uncheck()
 await save(cs)
 await count(owner,2)
 await ownerCard.locator('[data-edit-contact]').click()
 await save(admin,{lastName:'Brun'})
 await count(cs,4);await count(owner,2)
 await ownerCard.locator('[data-edit-contact]').click()
 await edit(admin,'delete');await save(admin)
 await count(owner,1)
 assert.equal(await owner.locator('[data-ct=mine]').innerText(),'Créer ma fiche')
 assert.deepEqual(errors,[])
 console.log('Carnet · création, confidentialité, partage et retrait, syndic, professionnels, filtres, suppression, impression et écrans 320–1540 px OK')
})().catch(err=>{console.error(err);process.exitCode=1}).finally(async()=>{
 await browser?.close()
 if(server && server.exitCode===null && server.signalCode===null){
  const stopped=once(server,'exit')
  if(server.kill())await stopped
 }
 fs.rmSync(isolated,{recursive:true,force:true,maxRetries:3})
})
