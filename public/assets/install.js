const {t}=globalThis.CoproI18n
const $=selector=>document.querySelector(selector)
const form=$('#install-form')
const fields=$('#install-fields')
const input=name=>form.elements.namedItem(name)
const locale=input('locale')
const stepTitle=index=>t('Étape {step} sur {total}').replace('{step}',String(index+1)).replace('{total}',String(panels.length))
const panels=[...form.querySelectorAll('[data-panel]')]
const steps=[...document.querySelectorAll('[data-go]')]
const next=$('#next'),prev=$('#prev'),error=$('#install-error')
const labels=()=>[t('Continuer'),t('Continuer'),t('Vérifier les réglages'),t('Installer {app}').replace('{app}',()=>document.documentElement.dataset.appName)]
const secrets=[...form.querySelectorAll('.install-secret input + button')]
const codeHelp=$('#install-code-help')
const compare=$('#install-compare'),usage=$('#install-usage'),follow=$('#install-follow')
const prerequisite=$('#install-prerequisite')
const copyButtons=codeHelp.querySelectorAll('.code-help-command button')
const securePortal=location.protocol==='https:'
const oidcButton=$('#oidc-test'),oidcStatus=$('#oidc-status')
const downloadButton=$('#oidc-download'),downloadStatus=$('#oidc-download-status')
const oidcKeys=['csrf','token','portal','oidc_issuer','oidc_client_id','oidc_client_secret']
let oidcRun=null,oidcVerified=null
$('#install-code-info').onclick=()=>{
 toggleSecret(input('token').nextElementSibling,false)
 codeHelp.showModal()
 codeHelp.scrollTop=0
}
$('#install-compare-open').onclick=()=>{
 for(const button of secrets)toggleSecret(button,false)
 compare.showModal()
 compare.scrollTop=0
}
function resetCopy(){
 for(const button of copyButtons)button.textContent=t('Copier')
}
codeHelp.addEventListener('close',resetCopy)
for(const button of [...copyButtons,$('#oidc-copy')])button.onclick=async()=>{
 const command=button.previousElementSibling
 resetCopy()
 try{
  await navigator.clipboard.writeText(command.textContent)
  button.textContent=t('Copié')
 }catch{
  window.getSelection()?.selectAllChildren(command)
  button.textContent=button.id==='oidc-copy'?t('Adresse sélectionnée'):t('Commande sélectionnée')
 }
}
let page=0,visited=0,busy=false

function toggleSecret(button,show){
 const field=document.getElementById(button.getAttribute('aria-controls'))
 field.type=show?'text':'password'
 button.setAttribute('aria-label',(show?t('Masquer le champ'):t('Afficher le champ'))+' '+field.labels[0].textContent)
}
for(const button of secrets)button.onclick=()=>{
 const field=document.getElementById(button.getAttribute('aria-controls'))
 toggleSecret(button,field.type==='password')
}

function showGroup(group,show){
 if(!group)return
 group.hidden=!show
 group.disabled=!show
}
const mode=()=>input('auth_mode').value
form.addEventListener('formdata',({formData})=>{
 if(form.hasAttribute('data-docker'))formData.set('hosting','docker')
 if(mode()==='wordpress_oidc')formData.set('portal',location.origin)
})
// L’usage déplace le badge. Seul un choix explicite change le moteur prérempli.
const preferredMode=()=>usage.value==='standard'?'light':'shared'
const modeOption=value=>form.querySelector('[name=hosting][value="'+value+'"]:enabled')
function recommend(){
 if(!usage)return
 const wanted=preferredMode()
 const choice=modeOption(wanted)
 const supported=!!choice||!!form.dataset.driver
 for(const badge of form.querySelectorAll('.mode-badge')){
  badge.hidden=badge.closest('label').querySelector('input')!==choice
 }
 for(const badge of compare.querySelectorAll('[data-advice]')){
  badge.hidden=!supported||badge.dataset.advice!==wanted
 }
 const advice=$('#install-advice')
 if(follow){
  follow.hidden=!choice||choice.checked
  follow.textContent=wanted==='light'?t('Choisir SQLite'):t('Choisir MariaDB')
 }
 advice.textContent=!supported?t('MariaDB convient à cet usage. Faites activer le pilote PHP pdo_mysql pour pouvoir le choisir.'):
  usage.value==='concurrent'?t('MariaDB est fortement conseillé si plusieurs membres modifient souvent les comptes en même temps.'):
  usage.value==='dedicated'?t('MariaDB permet d’utiliser la base dédiée prévue pour le portail.'):
  t('SQLite suffit si les membres consultent les comptes et les modifient à tour de rôle.')
}
if(usage)usage.onchange=recommend
if(follow)follow.onclick=()=>{
 const choice=modeOption(preferredMode())
 if(choice){
  compare.close()
  choice.click()
  choice.focus()
 }
}
function adapt(){
 const hosting=input('hosting').value
 const fixed=hosting==='light'?'sqlite':hosting==='shared'?'mariadb':form.dataset.driver
 const choices=[...form.querySelectorAll('[name=driver]')]
 for(const option of choices){
  option.closest('label').hidden=!!fixed&&option.value!==fixed
  if(fixed)option.checked=option.value===fixed
 }
 recommend()
 showGroup($('#database-settings'),input('driver').value==='mariadb')
 const oidc=mode()==='wordpress_oidc'
 showGroup($('#local-settings'),!oidc)
 showGroup($('#wordpress-settings'),oidc&&securePortal)
 $('#wordpress-lock').hidden=securePortal
 $('#wordpress-https').hidden=securePortal||!oidc
 input('oidc_issuer').disabled=!securePortal
 $('#oidc-controls').disabled=!securePortal
 $('#oidc-portal').hidden=!securePortal
 $('#oidc-origin').textContent=securePortal?location.origin:''
}
$('#wordpress-use-local').onclick=()=>{
 form.querySelector('[name=auth_mode][value=local]').click()
 input('admin_first_name').focus()
}
function parameterChanged({target}){
 if(!oidcKeys.includes(target.name))return
 error.hidden=true
 if(target.name!=='oidc_client_id'&&target.name!=='oidc_client_secret')downloadStatus.textContent=''
 if(!oidcRun&&!oidcVerified)return
 resetOidc()
 renderControls()
}
form.addEventListener('input',parameterChanged)
form.addEventListener('change',event=>{
 parameterChanged(event)
 const {target}=event
 if(target.type!=='radio')return
 if(target.name==='auth_mode')resetOidc()
 downloadStatus.textContent=''
 for(const button of secrets)toggleSecret(button,false)
 $('#oidc-copy').textContent=t('Copier')
 adapt()
 error.hidden=true
 renderControls()
})

function renderControls(){
 fields.disabled=busy
 form.setAttribute('aria-busy',String(busy))
 for(const [i,step] of steps.entries()){
  if(i===page)step.setAttribute('aria-current','step')
  else step.removeAttribute('aria-current')
  step.disabled=busy||i>visited
  step.children[0].textContent=i<page?'✓':String(i+1)
 }
 prev.hidden=page===0
 prev.disabled=busy
 const provider=mode()
 next.hidden=page===2&&provider!=='local'&&!securePortal
 next.disabled=!!prerequisite||busy||!!oidcRun||(page>=2&&provider==='wordpress_oidc'&&(!securePortal||!oidcVerified))
 next.children[0].textContent=busy?(page===3?t('Installation en cours…'):t('Vérification en cours…')):labels()[page]
 next.children[1].hidden=busy
 const testing=!!oidcRun?.popup
 downloadButton.disabled=oidcButton.disabled=busy||!securePortal||!!oidcRun
 downloadButton.querySelector('span').textContent=oidcRun&&!testing?t('Préparation du ZIP…'):t('Télécharger Copro Finance Connect (.zip)')
 oidcButton.querySelector('span').textContent=testing?t('Test en cours…'):oidcVerified?t('Refaire le test'):t('Tester la connexion')
 oidcStatus.classList.toggle('verified',!!oidcVerified)
 oidcStatus.textContent=!securePortal?t('Test disponible sur un portail HTTPS.'):
  testing?t('Validez la connexion dans la fenêtre WordPress. Vous avez cinq minutes.'):
  oidcVerified?t('Compte administrateur vérifié')+(oidcVerified.name?' · '+oidcVerified.name:'.'):
  t('Une fenêtre WordPress va s’ouvrir. Confirmez votre compte, puis revenez ici pour vérifier les réglages.')
}
locale.addEventListener('change',()=>{
 globalThis.CoproI18n.use(locale.value)
 document.documentElement.lang=locale.value
 document.title=t('Installation')+' · '+document.documentElement.dataset.appName
 for(const el of document.querySelectorAll('[data-install-text]'))el.textContent=t(el.dataset.installText)
 for(const attr of ['aria-label','title']){
  const key='data-install-'+attr
  for(const el of document.querySelectorAll('['+key+']'))el.setAttribute(attr,t(el.getAttribute(key)))
 }
 window.dispatchEvent(new Event('copro:locale'))
 for(const field of form.querySelectorAll('input'))field.setCustomValidity('')
 resetCopy()
 $('#oidc-copy').textContent=t('Copier')
 downloadStatus.textContent=''
 recommend()
 openPage(0,false)
})
function openPage(index,focus=true){
 if(oidcRun)resetOidc()
 page=index
 visited=Math.max(index,Math.min(visited,2))
 for(const button of secrets)toggleSecret(button,false)
 input('confirm').checked=false
 for(const [i,panel] of panels.entries())panel.hidden=i!==index
 $('#install-step').textContent=stepTitle(index)
 error.hidden=true
 renderControls()
 if(focus){
  panels[page].querySelector('h1').focus({preventScroll:true})
  window.scrollTo(0,0)
 }
}
function report(message){
 error.textContent=message
 error.hidden=false
 error.focus()
}
function issuerField(){
 const field=input('oidc_issuer')
 let valid=false
 try{
  const url=new URL(field.value)
  valid=url.protocol==='https:'&&!url.username&&!url.password&&!url.port&&!url.search&&!url.hash&&!/\/(wp-admin(?:\/.*)?|wp-login\.php)\/?$/i.test(url.pathname)
 }catch{}
 field.setCustomValidity(!field.value||valid?'':t('Indiquez l’adresse publique HTTPS de WordPress, sans /wp-admin, identifiants, port ni paramètres.'))
 return field
}
function valid(index,testing=false){
 if(index===0){
  if(prerequisite||!panels[0].querySelector('[name=hosting]:checked:enabled'))return false
  const mismatch=mode()==='wordpress_oidc'&&securePortal&&input('portal').value.replace(/\/+$/,'')!==location.origin
  input('portal').setCustomValidity(mismatch?t('Saisissez l’adresse du portail actuellement ouvert.'):'')
 }
 if(index===1&&!panels[index].querySelector('[name=driver]:checked:enabled')){
  report(t('Activez l’extension PHP pdo_mysql pour continuer avec MariaDB.'))
  return false
 }
 if(index===2&&mode()!=='local'&&!securePortal){
  report($('#wordpress-https').innerText)
  return false
 }
 if(index===2&&mode()==='local'){
  const first=input('admin_first_name').value.trim(),last=input('admin_name').value.trim()
  input('admin_first_name').setCustomValidity(first?'':t('Indiquez le prénom.'))
  input('admin_name').setCustomValidity(!last?t('Indiquez le nom.'):Array.from(first+' '+last).length>100?t('Limitez le prénom et le nom à 100 caractères au total.'):'')
  const password=input('admin_password').value
  const length=Array.from(password).length
  input('admin_password').setCustomValidity(length>=15&&length<=128&&password.trim()?'':t('Choisissez entre 15 et 128 caractères.'))
  input('admin_confirm').setCustomValidity(input('admin_confirm').value===password?'':t('Les deux mots de passe ne correspondent pas.'))
 }
 if(index===2&&mode()==='wordpress_oidc'){
  issuerField()
  if(!testing&&!oidcVerified){
   if(page!==2)openPage(2)
   report(t('Testez la connexion avec le compte administrateur WordPress pour continuer.'))
   return false
  }
 }
 for(const field of panels[index].querySelectorAll('input:enabled')){
  if(!field.checkValidity()){
   if(index!==page)openPage(index)
   field.reportValidity()
   return false
  }
 }
 return true
}
for(const [i,step] of steps.entries())step.onclick=()=>{
 if(busy||page===i)return
 for(let j=page;j<i;j++)if(!valid(j))return
 openPage(i)
}
prev.onclick=()=>openPage(page-1)

async function post(action,payload,signal){
 const zip=action==='installOidcPlugin'
 const result=await fetch('/?action='+action,{
  method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',signal,
  headers:{'Content-Type':'application/json','Accept':zip?'application/zip, application/json':'application/json'},
  body:JSON.stringify(payload)
 })
 if(zip&&result.ok&&result.headers.get('Content-Type')?.split(';')[0]==='application/zip')return result.blob()
 const data=await result.json()
 if(signal?.aborted)return null
 if(!result.ok||data.ok!==true){
  if(data.details?.field==='oidc'){
   resetOidc()
   openPage(2)
  }else if(data.details?.field==='token'){
   resetOidc()
   openPage(0)
  }
  report(typeof data.error==='string'?data.error:t('Impossible de valider ces réglages. Vérifiez vos choix.'))
  return null
 }
 return data
}

// La preuve reste dans un cookie HttpOnly. Une fenêtre fermée ne vaut jamais confirmation.
function resetOidc(){
 oidcVerified=null
 if(!oidcRun)return
 oidcRun.controller.abort()
 clearTimeout(oidcRun.timer)
 clearTimeout(oidcRun.expiry)
 if(oidcRun.popup&&!oidcRun.popup.closed)oidcRun.popup.close()
 oidcRun=null
}
function readyForOidc(){
 return page===2&&!busy&&!oidcRun&&securePortal&&mode()==='wordpress_oidc'&&valid(0)
}
function pluginParams(){
 return {locale:locale.value,csrf:input('csrf').value,token:input('token').value,portal:location.origin,
  auth_mode:'wordpress_oidc',oidc_issuer:input('oidc_issuer').value}
}
downloadButton.onclick=async()=>{
 if(!readyForOidc()||!issuerField().reportValidity())return
 error.hidden=true
 downloadStatus.textContent=''
 toggleSecret(input('oidc_client_secret').nextElementSibling,false)
 const run={controller:new AbortController()}
 oidcRun=run
 renderControls()
 try{
  const file=await post('installOidcPlugin',pluginParams(),run.controller.signal)
  if(oidcRun!==run||!file)return
  if(!(file instanceof Blob)||!file.size)throw Error()
  const link=document.createElement('a')
  link.href=URL.createObjectURL(file)
  link.download='copro-finance-connect.zip'
  link.click()
  setTimeout(()=>URL.revokeObjectURL(link.href),0)
  downloadStatus.textContent=t('Téléchargement lancé. Passez à l’étape 2 dans WordPress.')
 }catch{
  if(oidcRun===run)report(t('Impossible de télécharger l’extension. Vérifiez la connexion puis réessayez.'))
 }finally{
  if(oidcRun===run){oidcRun=null;renderControls()}
 }
}
oidcButton.onclick=async()=>{
 if(!readyForOidc()||!valid(2,true))return
 error.hidden=true
 toggleSecret(input('oidc_client_secret').nextElementSibling,false)
 oidcVerified=null
 const popup=window.open('about:blank','_blank','popup,width=560,height=760')
 if(!popup){
  renderControls()
  return report(t('Autorisez les fenêtres contextuelles du portail puis relancez le test.'))
 }
 popup.opener=null
 const run={popup,controller:new AbortController()}
 oidcRun=run
 renderControls()
 const finish=(message='',verified=null)=>{
  if(oidcRun!==run)return
  resetOidc()
  oidcVerified=verified
  renderControls()
  if(message)report(message)
 }
 run.expiry=setTimeout(()=>finish(t('Le test a expiré. Relancez-le pour confirmer la connexion.')),300000)
 // Ces requêtes ne reçoivent ni les réglages de la base ni les identifiants locaux.
 const request=action=>post(action,{
  ...pluginParams(),oidc_client_id:input('oidc_client_id').value,oidc_client_secret:input('oidc_client_secret').value
 },run.controller.signal)
 const failed=()=>finish(t('Impossible de vérifier la connexion à WordPress. Vérifiez les réglages puis relancez le test.'))
 const poll=async()=>{
  if(oidcRun!==run)return
  try{
   const closed=popup.closed
   const reply=await request('installOidcStatus')
   if(oidcRun!==run)return
   if(!reply)return finish()
   if(reply.status==='verified')return finish('',{name:typeof reply.name==='string'?reply.name:''})
   if(reply.status!=='pending')return failed()
   if(closed)return finish(t('La fenêtre a été fermée avant la confirmation. Relancez le test.'))
   run.timer=setTimeout(poll,2000)
  }catch{failed()}
 }
 try{
  const start=await request('installOidcStart')
  if(oidcRun!==run)return
  if(!start)return finish()
  const target=new URL(start.authorize)
  if(target.protocol!=='https:'||target.origin!==new URL(input('oidc_issuer').value).origin||target.username||target.password)return failed()
  if(!popup.closed)popup.location.replace(target.href)
  run.timer=setTimeout(poll,2000)
 }catch{failed()}
}

// Les valeurs sensibles restent dans les champs du formulaire et ne sont jamais reprises dans le résumé.
function review(result){
 const summary=$('#install-summary'),checks=$('#install-checks')
 summary.replaceChildren()
 const row=(key,value)=>{
  const title=document.createElement('dt'),detail=document.createElement('dd')
  title.textContent=key
  detail.textContent=value
  summary.append(title,detail)
 }
 const choice=name=>form.querySelector('input[name="'+name+'"]:checked').closest('label').querySelector('b').textContent
 row(t('Langue du portail'),locale.selectedOptions[0].textContent)
 row(t('Adresse du portail'),result.portal)
 row(t('Mode d’installation'),(form.hasAttribute('data-docker')&&!form.dataset.driver?'Docker · ':'')+choice('hosting'))
 row(t('Base de données'),choice('driver'))
 if(input('driver').value==='mariadb'&&input('name'))row(t('Base dédiée'),input('name').value+' · '+input('host').value)
 const provider=mode()
 row(t('Connexion'),provider==='local'?choice('auth_mode'):'WordPress · Copro Finance Connect (OpenID Connect)')
 if(provider==='local')row(t('Administrateur'),input('admin_first_name').value.trim()+' '+input('admin_name').value.trim()+' · '+input('admin_email').value)
 else if(provider==='wordpress_oidc'){
  row(t('Site WordPress'),input('oidc_issuer').value)
  if(oidcVerified?.name)row(t('Administrateur'),oidcVerified.name)
 }
 checks.replaceChildren()
 for(const text of result.checks){
  const li=document.createElement('li')
  li.textContent=text
  checks.append(li)
 }
 checks.parentElement.hidden=!checks.childElementCount
}
function complete(){
 resetOidc()
 form.reset()
 form.hidden=true
 $('#install-step').hidden=true
 fields.disabled=true
 for(const button of steps){
  button.disabled=true
  button.removeAttribute('aria-current')
  button.children[0].textContent='✓'
 }
 $('#install-summary').replaceChildren()
 $('#installed').hidden=false
 $('#done-title').focus()
}
form.onsubmit=async event=>{
 event.preventDefault()
 if(busy||oidcRun||form.hidden)return
 error.hidden=true
 adapt()
 for(let i=0;i<=page;i++)if(!valid(i))return
 if(page<2)return openPage(page+1)
 const apply=page===3
 const payload=Object.fromEntries(new FormData(form))
 payload.confirm=apply&&input('confirm').checked
 busy=true
 renderControls()
 try{
  const data=await post(apply?'installApply':'installCheck',payload)
  if(!data)input('confirm').checked=false
  else if(apply)complete()
  else{
   review(data)
   openPage(3)
  }
 }catch{
  input('confirm').checked=false
  report(apply?t('Le serveur n’a pas confirmé la fin de l’installation. Rechargez la page pour vérifier son état.'):
   t('Impossible de vérifier les réglages. Vérifiez la connexion au serveur, puis réessayez.'))
 }finally{
  busy=false
  if(!form.hidden)renderControls()
 }
}
window.addEventListener('pagehide',()=>{
 resetOidc()
 for(const button of secrets)document.getElementById(button.getAttribute('aria-controls')).value=''
})
window.addEventListener('pageshow',event=>{if(event.persisted)window.location.reload()})
adapt()
openPage(0,false)
