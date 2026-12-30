// Essai de la fenêtre d’administration. Les requêtes sont toutes interceptées, sans compte ni site réel.
const {chromium}=require('playwright')
const assert=require('node:assert/strict')
const fs=require('node:fs')
const path=require('node:path')
const site='https://portail.invalid/'
const html=`<!doctype html><html lang="fr"><meta charset="utf-8"><link rel="stylesheet" href="/assets/style.css">
<link rel="stylesheet" href="/assets/accounts.css"><body><main></main><dialog id="dialog"></dialog>
<script type="module">
import {state} from '/assets/ui.js'
import {accountsAdmin,accountsHandlers} from '/assets/accounts.js'
state.data={authMode:'wordpress_oidc',user:{admin:true,id:10000000000001},nonce:'test',
 sessionPolicy:{minutes:30,renewable:true}}
document.querySelector('main').innerHTML=accountsAdmin()
document.addEventListener('click',e=>{
 const action=e.target.closest('[data-act]')?.dataset.act||''
 if(action==='close')document.querySelector('#dialog').close()
 if(action.startsWith('wordpressAccess'))accountsHandlers.wordpressAccess(action.split(':')[1])
})
</script></body></html>`
const admin='administrator',owner='copro_finance_coproprietaire',council='copro_finance_conseil_syndical'
const manager='copro_finance_syndic'
const revision='1'.repeat(64),stamp='2'.repeat(64),review='3'.repeat(64)
const demo={
 roles:[{slug:admin,label:'Administrateur',count:2,lock:'admin',profile:''},
  {slug:'contributor',label:'Conseiller syndical',count:1,profile:council}],
 total:3,revision
}
const authority={state:'legacy',self:91,defaultProfile:'',notify:false,revision}
const primary={id:91,name:'Alex Exemple',roles:[admin],profile:admin,stamp,source:'manual',canEdit:false,wpAdmin:true,canAssign:false,principal:false}
const member={id:72,name:'Dominique <Test>',roles:[admin],profile:'',stamp,source:'admin',canEdit:false,wpAdmin:true,canAssign:false,principal:false,adminChoice:'inherit'}
const other={id:11,name:'Sam Fictif',roles:['contributor'],profile:council,stamp,source:'rule',canEdit:true,wpAdmin:false}
const list=[primary,member,other]
;(async()=>{
 const b=await chromium.launch({channel:'chrome',headless:true})
 try{
  const page=await b.newPage({viewport:{width:1290,height:890},acceptDownloads:true})
  const errors=[],calls=[]
  let request=null,fail=false,expectedCode=''
  page.on('pageerror',err=>errors.push(err.message))
  await page.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url())
   const action=url.searchParams.get('action')
   const send=json=>route.fulfill({json})
   if(url.origin+'/'!==site){errors.push('Hôte inattendu');return route.abort()}
   if(req.method()==='POST'&&action==='sessionActivity')return send({})
   if(req.method()==='POST'&&action==='wordpressAccess'){
    const p=req.postDataJSON()
    calls.push(p.op)
    if(p.op!=='apply'&&p.proof)errors.push('Code envoyé avant confirmation')
    if(p.op==='roles')return send(demo)
    if(p.op==='members')return send({members:list.filter(m=>!p.role||m.roles.includes(p.role)),more:false})
    if(p.op==='apply'){
     if((expectedCode===undefined?Object.hasOwn(p,'proof'):p.proof!==expectedCode)||p.confirm!==true||p.review!==review)errors.push('Preuve ou confirmation incorrecte')
     if(fail)return route.fulfill({status:409,json:{error:'Demande expirée.'}})
     if(request.op==='claim'){
      authority.state='principal'
      primary.principal=member.canAssign=true
     }else if(request.op==='adminPolicy'){
      authority.defaultProfile=request.defaultProfile
      authority.notify=request.notify
     }else if(request.op==='adminProfile'){
      member.profile=member.adminChoice=request.profile
      member.source='manual'
     }else if(request.op==='transfer')authority.state='delegate'
     return send({applied:request.op,id:request.id??authority.self})
    }
    request=p
    const simple=p.op==='adminProfile'&&[owner,council,manager,''].includes(p.profile)
    return send({review,op:p.op,member:p.id===member.id?member:undefined,requiresProof:simple?false:undefined})
   }
   if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:html})
   if(/^\/assets\/(?:accounts\.(?:css|js)|style\.css|ui\.js|i18n\.js|fonts\/[\w-]+\.woff2)$/.test(url.pathname))
    return route.fulfill({path:path.resolve('public','.'+url.pathname)})
   errors.push('Chemin inattendu');return route.abort()
  })
  const d=page.locator('#dialog')
  const target=d.locator('.wp-member').filter({hasText:member.name})
  const show=async name=>{
   await page.evaluate(()=>document.fonts.ready)
   assert(await d.evaluate(x=>x.scrollWidth<=x.clientWidth+1&&x.getBoundingClientRect().right<=innerWidth),'Débordement '+name)
   if(process.env.TEST_SCREENSHOTS){
    fs.mkdirSync(process.env.TEST_SCREENSHOTS,{recursive:true})
    await d.screenshot({path:path.join(process.env.TEST_SCREENSHOTS,'admins-'+name+'.png')})
   }
  }
  const admins=()=>d.locator('[data-tab=admins]').click()
  const members=()=>d.locator('[data-tab=members]').click()
  const apply=d.locator('[data-admin-apply]'),code=d.locator('[name=proof]')
  const ssh=async()=>{
   await d.locator('[data-method=ssh]').click()
   await code.fill('invalide')
   assert(await apply.isDisabled())
   expectedCode='a'.repeat(64)
   await code.fill(' '+expectedCode+' ')
   await apply.click()
  }
  const choose=async value=>{
   await target.locator('[data-admin-choice]').selectOption(value)
   await target.locator('[data-admin-review]').click()
   await apply.waitFor()
   assert.deepEqual(request,{op:'adminProfile',id:member.id,stamp,profile:value})
   if([owner,council,manager,''].includes(value)){
    assert.equal(await d.locator('.wp-proof,[name=proof],[data-method]').count(),0)
    assert(await apply.isEnabled())
    expectedCode=undefined
   }else assert(await apply.isDisabled())
  }
  const open=()=>page.locator('[data-act="wordpressAccess:members"]').click()
  await page.goto(site)
  const accountCard=page.locator('.accounts-current')
  const accountActions=accountCard.locator('.wp-buttons')
  const roleButton=accountActions.getByRole('button',{name:'Associer les rôles'})
  const memberButton=accountActions.getByRole('button',{name:'Gérer les comptes'})
  await accountActions.waitFor()
  await page.evaluate(()=>document.fonts.ready)
  const checkLayout=()=>accountActions.evaluate(group=>{
   const card=group.parentElement
   const bounds=group.getBoundingClientRect()
   const padding=parseFloat(getComputedStyle(card).paddingRight)
   const buttons=[...group.querySelectorAll('button')].map(button=>{
    const box=button.getBoundingClientRect()
    return {width:box.width,height:box.height,top:box.top,right:box.right,left:box.left}
   })
   return {width:bounds.width,left:bounds.left,right:bounds.right,
    available:card.clientWidth-2*padding,overflow:document.documentElement.scrollWidth>innerWidth+1,buttons}
  })
  for(const width of [320,360,390,430]){
   await page.setViewportSize({width,height:800})
   const layout=await checkLayout()
   assert(Math.abs(layout.width-layout.available)<=1,`Réglages ${width} px : groupe de ${layout.width} px sur ${layout.available} px disponibles`)
   assert(!layout.overflow,`Débordement des réglages à ${width} px`)
   for(const button of layout.buttons){
    assert(button.width>=120&&button.height>=44&&button.height<=60,`Bouton illisible à ${width} px : ${JSON.stringify(button)}`)
    assert(button.left>=layout.left-1&&button.right<=layout.right+1,`Bouton hors du panneau à ${width} px`)
   }
   const session=page.getByRole('button',{name:'Enregistrer',exact:true})
   assert(await session.isVisible()&&await session.isDisabled())
  }
  await page.setViewportSize({width:320,height:800})
  await roleButton.focus()
  await roleButton.press('Enter')
  await d.locator('[data-tab=roles]').waitFor()
  await d.locator('[data-act=close]').click()
  await open()
  await target.getByText('Géré dans WordPress').waitFor()
  assert(!await d.locator('[data-tab=admins]').isVisible())
  await d.locator('[data-act=close]').click()
  await page.setViewportSize({width:1290,height:890})
  const desktop=await checkLayout()
  assert(Math.abs(desktop.buttons[0].top-desktop.buttons[1].top)<=1,'Boutons alignés sur ordinateur')
  assert(await memberButton.isVisible())
  demo.authority=authority
  await open()
  await target.waitFor()
  assert.equal(await d.locator('[data-admin-choice]').count(),0)
  await d.locator('[data-tab=roles]').click()
  await d.locator('[data-admin-settings]').click()
  await show('migration')
  await d.locator('[data-claim]').click()
  await apply.waitFor()
  assert.deepEqual(request,{op:'claim',revision})
  const before=calls.length
  const get=async()=>{
   const ticket=page.waitForEvent('download')
   await d.locator('[data-download]').click()
   const file=await ticket
   assert.equal(file.suggestedFilename(),'administrator.key')
   const value=fs.readFileSync(await file.path(),'utf8')
   await file.delete()
   return value
  }
  expectedCode=await get()
  assert(/^[a-f0-9]{64}$/.test(expectedCode))
  assert.equal(await code.inputValue(),'')
  assert(!await code.isVisible())
  assert(!await d.locator('[data-reveal]').isVisible())
  assert.equal(await d.locator('[data-file] code').innerText(),'config/administrator.key')
  assert.match(await d.locator('[data-file]').innerText(),/à côté de local\.php/)
  assert.equal(expectedCode,await get())
  assert.equal(await code.getAttribute('type'),'password')
  assert(await apply.isDisabled())
  assert.equal(calls.length,before)
  await d.locator('[data-deposited] input').check()
  await apply.click()
  await d.locator('[name=defaultProfile]').waitFor()
  assert.equal(await code.count(),0)
  assert.equal(await d.locator('[name=defaultProfile]').inputValue(),'')
  assert.equal(await d.locator('[name=defaultProfile] option[value='+manager+']').count(),0)
  await show('strategie')
  const strategy=d.locator('[name=defaultProfile]')
  await strategy.selectOption(admin)
  assert(await d.locator('[data-policy-warning]').isVisible())
  await strategy.selectOption('')
  assert(!await d.locator('[data-policy-warning]').isVisible())
  assert(await d.locator('[data-policy-review]').isDisabled())
  await d.locator('[name=notify]').check()
  await d.locator('[data-policy-review]').click()
  await apply.waitFor()
  assert.deepEqual(request,{op:'adminPolicy',revision,defaultProfile:'',notify:true})
  await ssh()
  await d.locator('[name=notify]:checked').waitFor()
  await d.locator('[data-view-admins]').click()
  await target.waitFor()
  assert.equal(await d.locator('.wp-member').count(),2)
  await d.locator('[name=role]').selectOption('')
  await d.locator('.wp-member').filter({hasText:other.name}).waitFor()
  // Le conseil n’hérite pas d’un profil tant que l’association n’a pas été validée.
  const shortcut=d.locator('[data-view-roles]'),guide=d.locator('[data-role-guide]')
  assert.equal(await shortcut.count(),0)
  const initialCalls=calls.length
  other.source='none'
  demo.roles[1].profile=other.profile=''
  await d.locator('[data-refresh]').click()
  await shortcut.waitFor()
  await show('sans-regle')
  await shortcut.click()
  assert(await d.locator('[data-tab=roles]').evaluate(el=>document.activeElement===el))
  assert.match(await guide.innerText(),/Aucun rôle WordPress/)
  assert(await d.locator('[data-review]').isDisabled())
  await show('roles')
  const mapping=d.locator('[data-mapping="1"]')
  await mapping.selectOption(council)
  assert.match(await guide.innerText(),/à confirmer/)
  await mapping.selectOption('')
  assert.match(await guide.innerText(),/Aucun rôle WordPress/)
  await page.setViewportSize({width:360,height:800})
  await show('roles-mobile')
  await members()
  await shortcut.waitFor()
  await show('sans-regle-mobile')
  await page.setViewportSize({width:1290,height:890})
  demo.roles[1].profile=other.profile=council
  other.source='rule'
  await d.locator('[data-refresh]').click()
  await d.locator('.wp-member').filter({hasText:other.name}).getByText('Par rôle').waitFor()
  assert.equal(await shortcut.count(),0)
  await d.locator('[data-tab=roles]').click()
  assert.doesNotMatch(await guide.innerText(),/Aucun rôle WordPress/)
  assert(calls.slice(initialCalls).every(op=>['roles','members'].includes(op)),'Information sans écriture WordPress')
  member.formerAdmin=true
  await members()
  assert.equal(await target.locator('[data-admin-choice]').count(),0)
  await target.locator('[data-restore-roles]').click()
  await apply.waitFor()
  assert.deepEqual(request,{op:'adminProfile',id:member.id,stamp,profile:'inherit'})
  await d.locator('[data-method=ssh]').click()
  await code.fill('a'.repeat(64))
  await d.locator('[data-reveal]').click()
  assert.equal(await code.getAttribute('type'),'text')
  await d.locator('[data-method=file]').click()
  assert.equal(await code.inputValue(),'')
  assert(await apply.isDisabled())
  member.formerAdmin=false
  await members()
  await target.waitFor()
  assert.equal(await d.locator('.wp-member').count(),3)
  assert.equal(await d.locator('.wp-member').filter({hasText:primary.name}).locator('button,select').count(),0)
  assert.equal(await d.locator('.wp-member').filter({hasText:other.name}).locator('[data-member]').count(),1)
  await show('comptes')
  for(const width of [640,390,320]){
   await page.setViewportSize({width,height:815})
   await page.evaluate(()=>document.documentElement.dataset.theme='dark')
   await show('comptes-'+width)
  }
  await choose(owner)
  await show('profil-320')
  await d.locator('[data-back]').click()
  await page.setViewportSize({width:1280,height:900})
  await page.evaluate(()=>document.documentElement.dataset.theme='light')
  await choose(council)
  await show('profil')
  fail=true
  await apply.click()
  await d.locator('.warn').filter({hasText:'Demande expirée'}).waitFor()
  assert.equal(await code.count(),0)
  await d.locator('[data-back]').click()
  fail=false
  await choose(council)
  await apply.click()
  await target.locator('b').filter({hasText:'Conseil syndical'}).waitFor()
  assert.equal(await target.locator('[data-transfer]').count(),0)
  await choose(manager)
  await apply.click()
  await target.locator('b').filter({hasText:'Syndic'}).waitFor()
  await choose('')
  await apply.click()
  await target.locator('b').filter({hasText:'Aucun accès'}).waitFor()
  await choose(admin)
  await ssh()
  await target.locator('[data-transfer]').click()
  await apply.waitFor()
  assert.deepEqual(request,{op:'transfer',id:member.id,stamp})
  await show('transfert')
  await Promise.all([page.waitForEvent('load'),ssh()])
  await open()
  await target.waitFor()
  assert.equal(await d.locator('[data-admin-choice],[data-transfer],[data-claim]').count(),0)
  await admins()
  assert(await d.locator('[name=defaultProfile]').isDisabled())
  assert(await d.locator('[name=notify]').isDisabled())
  assert.deepEqual(errors,[])
  console.log('Accès WordPress · ancienne version, désignation, clé locale, SSH, profils, transfert, révision et mobile validés.')
 }finally{await b.close()}
})().catch(err=>{console.error(err.message);process.exitCode=1})
