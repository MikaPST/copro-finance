import {t as l10n, trHtml} from './i18n.js'
import {$,api,esc,icon,state as S} from './ui.js'

const themes={foret:l10n("Forêt"),ocean:l10n("Océan"),lavande:l10n("Lavande"),terracotta:l10n("Terracotta"),ardoise:l10n("Ardoise")}
const {defaultName,defaultResidence}=document.documentElement.dataset
const defaults={name:defaultName,residence:defaultResidence,theme:'foret',logo:''}
const defaultLogo='/assets/brand/copro.png'

// Réencoder le contenu graphique localement évite d’envoyer le fichier source et ses métadonnées.
async function imageData(file){
 const bytes=new Uint8Array(await file.slice(0,8).arrayBuffer())
 const match=prefix=>prefix.every((byte,index)=>byte===bytes[index])
 const png=file.type==='image/png'&&match([137,80,78,71,13,10,26,10])
 const jpeg=file.type==='image/jpeg'&&match([255,216,255])
 if(!png&&!jpeg)throw Error(l10n("Choisissez une image PNG ou JPEG."))
 const image=await createImageBitmap(file).catch(()=>null)
 if(!image)throw Error(l10n("L’image est illisible. Essayez un autre fichier PNG ou JPEG."))
 try{
  const canvas=document.createElement('canvas')
  const ratio=Math.min(1,256/Math.max(image.width,image.height))
  canvas.width=Math.max(1,Math.round(image.width*ratio))
  canvas.height=Math.max(1,Math.round(image.height*ratio))
  const context=canvas.getContext('2d')
  context.imageSmoothingQuality='high'
  context.drawImage(image,0,0,canvas.width,canvas.height)
  const data=canvas.toDataURL('image/png')
  if(!data.startsWith('data:image/png;base64,')||data.length>22+4*Math.ceil(524288/3))throw Error(l10n("Le logo doit tenir dans 512 Kio après conversion."))
  return data
 }finally{image.close()}
}

async function setupBranding(){
 const card=$('[data-branding]')
 if(!card)return
 const find=selector=>card.querySelector(selector)
 const form=find('[data-branding-form]'),fields=form.elements
 const preview=find('[data-brand-preview]'),drop=find('[data-brand-drop]')
 const save=find('[type=submit]'),reset=find('[type=reset]'),remove=find('[data-brand-remove]')
 const status=find('[data-brand-status]'),error=find('[data-brand-error]'),reload=find('[data-brand-reload]')
 const message=text=>{error.textContent=text;error.hidden=!text}
 let saved,logo,reading=false,saving=false
 S.editingBranding=false
 const values=()=>({name:fields.namedItem('name').value.trim(),residence:fields.residence.value.trim(),theme:fields.theme.value})
 function update(){
  const data=values()
  const changed=Object.keys(data).some(key=>data[key]!==saved[key])||logo!==saved.logo
  S.editingBranding=changed||reading||saving
  preview.dataset.palette=data.theme
  const mark=preview.querySelector('img')
  if(mark.getAttribute('src')!==(logo||defaultLogo))mark.src=logo||defaultLogo
  const wordmark=preview.querySelector('strong')
  if(data.name.endsWith(' Finance')){
   const accent=document.createElement('span')
   accent.textContent=l10n("Finance")
   wordmark.replaceChildren(data.name.slice(0,-accent.textContent.length),accent)
  }else wordmark.textContent=data.name||l10n("Nom de l’application")
  preview.querySelector('small').textContent=data.residence||l10n("Nom de la résidence")
  remove.hidden=!logo
  drop.querySelector('b').textContent=logo?l10n("Remplacer le logo"):l10n("Choisir un logo")
  status.textContent=saving?l10n("Enregistrement…"):reading?l10n("Préparation du logo…"):changed?l10n("Modifications en attente"):l10n("Apparence enregistrée")
  for(const area of form.querySelectorAll('fieldset'))area.disabled=reading||saving
  reset.disabled=save.disabled=!changed||reading||saving
 }
 function fill(data){
  fields.namedItem('name').value=data.name
  fields.residence.value=data.residence
  fields.theme.value=data.theme
  logo=data.logo
  message('')
  update()
 }
 async function load(){
  reload.hidden=true
  form.hidden=true
  message('')
  status.textContent=l10n("Lecture des réglages…")
  try{
   const result=await api('branding')
   if(!card.isConnected)return
   saved=result
   fill(result)
   form.hidden=false
  }catch(err){
   message(err.message)
   status.textContent=''
   reload.hidden=false
  }
 }
 reload.onclick=load
 form.oninput=event=>{if(event.target!==fields.logo)update()}
 form.onreset=event=>{event.preventDefault();fill(saved)}
 find('[data-brand-defaults]').onclick=()=>fill(defaults)
 remove.onclick=()=>{logo='';message('');update()}
 async function choose(files){
  if(reading||saving||!files.length)return
  if(files.length!==1)return message(l10n("Déposez un seul logo à la fois."))
  reading=true
  message('')
  update()
  try{logo=await imageData(files[0])}
  catch(err){message(err.message)}
  finally{
   reading=false
   if(card.isConnected)update()
  }
 }
 fields.logo.onchange=()=>{
  const files=Array.from(fields.logo.files)
  fields.logo.value=''
  choose(files)
 }
 drop.ondragover=event=>{event.preventDefault();drop.classList.add('is-over')}
 drop.ondragleave=()=>drop.classList.remove('is-over')
 drop.ondrop=event=>{
  event.preventDefault()
  drop.classList.remove('is-over')
  choose(event.dataTransfer.files)
 }
 form.onsubmit=async event=>{
  event.preventDefault()
  if(!saved||save.disabled||saving||reading)return
  const data=values()
  for(const [key,limit,label] of [['name',40,l10n("Le nom de l’application")],['residence',60,l10n("Le nom de la résidence")]]){
   const length=Array.from(data[key]).length
   if(length<1||length>limit){
    fields.namedItem(key).focus()
    return message(`${label} ${l10n("doit comprendre entre 1 et")} ${limit} ${l10n("caractères.")}`)
   }
   if(/[\p{Cc}\p{Cf}<>]/u.test(data[key])){
    fields.namedItem(key).focus()
    return message(`${label} ${l10n("contient un caractère invisible ou un chevron. Retirez-le avant d’enregistrer.")}`)
   }
  }
  if(S.editingModules&&!window.confirm(l10n("La page va se recharger. Les changements de fonctionnalités en attente seront perdus. Enregistrer l’apparence ?")))return
  message('')
  saving=true
  update()
  try{
   await api('brandingSave',{...data,logo:logo===saved.logo?null:logo,rev:saved.rev})
   S.editingBranding=false
   location.reload()
  }catch(err){
   saving=false
   if(!card.isConnected)return
   update()
   if(err.status===409){
    message(l10n("Un autre administrateur a modifié la charte. Rechargez les réglages pour retrouver la version enregistrée."))
    reload.textContent=l10n("Abandonner mes changements et recharger")
    reload.hidden=false
   }else message(err.message)
  }
 }
 await load()
}

export function brandingCard(){
 if(!S.data.user?.admin)return ''
 queueMicrotask(setupBranding)
 return `<article data-branding aria-labelledby="branding-title">
  <h2 id="branding-title">${trHtml("Identité visuelle")}</h2>
  <p>${trHtml("Le logo apparaît sur le portail, sur la page de connexion et dans l’onglet du navigateur. Les e-mails reprennent le nom et les couleurs de l’application.")}</p>
  <form data-branding-form hidden>
   <fieldset class="brand-editor" aria-label="${trHtml("Identité du portail")}">
    <div class="brand-fields">
     <label>${trHtml("Nom de l’application")}<input name="name" autocomplete="off" required placeholder="${esc(defaultName)}"></label>
     <label>${trHtml("Nom de la résidence")}<input name="residence" autocomplete="off" required placeholder="${esc(defaultResidence)}"></label>
     <div class="brand-file">
      <label data-brand-drop>
       ${icon('upload')}<span><b>${trHtml("Choisir un logo")}</b><small>${trHtml("Déposez un PNG ou un JPEG. La transparence des PNG est conservée.")}</small></span>
       <input type="file" name="logo" accept="image/png,image/jpeg" aria-label="${trHtml("Choisir un logo")}">
      </label>
      <button type="button" data-brand-remove aria-label="${trHtml("Retirer le logo")}" hidden>${icon('trash')} ${trHtml("Retirer")}</button>
     </div>
    </div>
    <div data-brand-preview data-palette="foret" aria-label="${trHtml("Aperçu de l’identité visuelle")}">
     <span>${trHtml("Aperçu")}</span>
     <div class="brand-sample"><img width="46" height="46" alt="" src="${defaultLogo}">
      <div><strong></strong><small></small></div>
     </div>
     <div class="brand-sample-menu" aria-hidden="true">
      <span>${icon('home')} ${trHtml("Vue d’ensemble")}</span><span>${icon('budget')} ${trHtml("Budgets")}</span>
     </div>
    </div>
   </fieldset>
   <fieldset class="brand-themes">
    <legend>${trHtml("Palette de couleurs")}</legend>
    <div>${Object.entries(themes).map(([key,title])=>`<label>
     <span data-palette="${key}" aria-hidden="true"></span>
     <input type="radio" name="theme" value="${key}" required>${esc(title)}
    </label>`).join('')}</div>
   </fieldset>
   <fieldset class="brand-buttons" aria-label="${trHtml("Enregistrer l’apparence")}">
    <button type="button" data-brand-defaults>${icon('history')} ${trHtml("Rétablir la charte par défaut")}</button>
    <button type="reset">${trHtml("Annuler")}</button>
    <button type="submit" class="button-confirm">${trHtml("Enregistrer l’apparence")}</button>
   </fieldset>
  </form>
  <small role="status" data-brand-status>${trHtml("Lecture des réglages…")}</small>
  <p role="alert" data-brand-error hidden></p>
  <button type="button" data-brand-reload hidden>${trHtml("Réessayer")}</button>
 </article>`
}
