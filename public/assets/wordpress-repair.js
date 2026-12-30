// Ce script ne s'exécute que sur la page de réparation WordPress.
;(() => {
 const {t}=globalThis.CoproI18n
 const wizard=document.getElementById('repair-wizard')
 if(!wizard)return
 const find=selector=>wizard.querySelector(selector)
 const access=find('#repair-access'),connection=find('#repair-connection')
 const [first,second]=wizard.querySelectorAll('.repair-steps li')
 const tabs=[...wizard.querySelectorAll('[role=tab]')]
 const download=find('#repair-download'),value=find('#repair-value'),show=find('#repair-show')
 const check=find('#repair-check'),back=find('#repair-back'),status=find('#repair-status')
 const driver=find('#repair-driver')
 const url='/?action=wordpressRepair'
 const active=()=>tabs.find(tab=>tab.getAttribute('aria-selected')==='true')
 function say(message,error=false){
  status.classList.toggle('repair-failure',error)
  status.textContent=message
 }
 function mask(masked){
  value.type=masked?'password':'text'
  show.title=masked?t('Afficher le code'):t('Masquer le code')
  show.setAttribute('aria-label',show.title)
 }
 function select(tab){
  for(const item of tabs){
   const selected=item===tab
   item.tabIndex=selected?0:-1
   item.setAttribute('aria-selected',String(selected))
   document.getElementById(item.getAttribute('aria-controls')).hidden=!selected
  }
  check.querySelector('span').textContent=tab.id==='tab-hosting'?t('Vérifier le dépôt'):t('J’ai le code')
  mask(true)
  say('')
 }
 for(const [index,tab] of tabs.entries()){
  tab.addEventListener('click',()=>select(tab))
  tab.addEventListener('keydown',event=>{
   const at={ArrowLeft:(index+tabs.length-1)%tabs.length,ArrowRight:(index+1)%tabs.length,Home:0,End:tabs.length-1}[event.key]
   if(!Number.isInteger(at))return
   event.preventDefault()
   select(tabs[at])
   tabs[at].focus()
  })
 }
 function selectDriver(){
  for(const type of ['sqlite','mariadb'])find('[data-command="'+type+'"]').hidden=driver.value!==type
  say('')
 }
 driver.addEventListener('change',selectDriver)
 selectDriver()
 select(tabs[0])
 find('.repair-tabs').hidden=find('.repair-driver').hidden=false

 // Un nouveau téléchargement dans le même onglet reprend le même code.
 // Aucun envoi réseau, stockage persistant ni chaîne aléatoire de secours.
 download.addEventListener('click',()=>{
  let objectUrl
  try{
   if(!value.value){
    const bytes=window.crypto.getRandomValues(new Uint8Array(24))
    value.value=Array.from(bytes,n=>n.toString(16).padStart(2,'0')).join('')
    bytes.fill(0)
   }
   const file=new Blob([value.value],{type:'application/octet-stream'})
   objectUrl=URL.createObjectURL(file)
   const link=document.createElement('a')
   link.href=objectUrl
   link.download='wordpress-repair.key'
   wizard.append(link)
   try{link.click()}finally{link.remove()}
   find('#repair-generated').hidden=false
   download.querySelector('span').textContent=t('Télécharger à nouveau le même fichier')
   say(t('Déposez le fichier sur le serveur, puis vérifiez le dépôt.'))
  }catch{
   say(t('Téléchargement impossible. Utilisez un navigateur récent en HTTPS ou la commande SSH.'),true)
  }finally{
   if(objectUrl)setTimeout(()=>URL.revokeObjectURL(objectUrl),10000)
  }
 })
 show.addEventListener('click',()=>mask(value.type!=='password'))
 for(const button of wizard.querySelectorAll('[data-copy]')){
  button.hidden=false
  button.addEventListener('click',async()=>{
   const source=document.getElementById(button.dataset.copy)
   const secret=source===value
   try{
    await navigator.clipboard.writeText(secret?source.value:source.textContent)
    say(secret?t('Code copié. Gardez-le confidentiel.'):t('Commande copiée.'))
   }catch{
    if(secret){
     mask(false)
     value.focus()
     value.select()
    }else{
     const range=document.createRange()
     range.selectNodeContents(source)
     window.getSelection().removeAllRanges()
     window.getSelection().addRange(range)
    }
    say(t('Copie automatique indisponible. Copiez le texte sélectionné avec votre appareil.'))
   }
  })
 }

 function step(next){
  first.removeAttribute('aria-current')
  second.removeAttribute('aria-current')
  const current=next?second:first
  current.setAttribute('aria-current','step')
  access.hidden=next
  connection.hidden=!next
  mask(true)
  say('')
 }
 check.addEventListener('click',async()=>{
  if(check.disabled)return
  const hosting=active().id==='tab-hosting'
  check.disabled=true
  const method=active()
  say(t('Vérification du fichier sur le serveur…'))
  try{
   // Le contrôle de présence ne reçoit jamais la clé. Seul le formulaire final la transmet au portail.
   const response=await fetch(url,{headers:{Accept:'application/json'},cache:'no-store',mode:'same-origin',redirect:'error'})
   if(!response.ok)throw Error()
   const result=await response.json()
   if(method!==active())return
   if(result.ready!==true){
    say(hosting?t('Aucun fichier valide détecté. Vérifiez le nom, le dossier et la date du fichier, puis réessayez.'):
     t('Aucun code valide détecté. Exécutez la commande sur le serveur du portail puis réessayez.'),true)
    return
   }
   const template=find('#repair-fields')
   if(template)template.replaceWith(template.content.cloneNode(true))
   const field=find('[name=repair_code]')
   const auto=hosting && value.value!==''
   field.value=auto?value.value:''
   find('#repair-origin').textContent=auto?t('Code repris depuis le fichier généré dans cet onglet. Il sera vérifié à la validation.'):
    t('Collez le code du terminal ou le contenu du fichier wordpress-repair.key.')
   step(true)
   const target=auto?find('[name=client_id]'):field
   target.focus({preventScroll:true})
   first.scrollIntoView({block:'nearest'})
  }catch{
   if(method===active())say(t('Le portail ne répond pas. Gardez cet onglet ouvert et réessayez dans quelques instants.'),true)
  }finally{check.disabled=false}
 })
 back.addEventListener('click',()=>{
  find('form').reset()
  step(false)
  active().focus()
 })
 window.addEventListener('pagehide',()=>{
  value.value=''
  find('form')?.reset()
  find('#repair-generated').hidden=true
  download.querySelector('span').textContent=t('Générer et télécharger le fichier .key')
  mask(true)
  say('')
 })
 download.hidden=check.hidden=back.hidden=false
})()
