import {t as l10n, trHtml} from './i18n.js'
import {api,esc,state as S,rows,modal,button,field,notify,icon} from './ui.js'
import {boardHtml,deadline,paintBoard} from './task-public.js'

const viewName=view=>view==='dashboard'?l10n("Bilan et KPI"):l10n("Tableau Kanban")
const scopeFor=(view,allow)=>allow!==false?'board':view==='dashboard'?'dashboard':'kanban'
const siteView=(view,allow)=>allow===false?viewName(view)+' uniquement':(l10n("Ouverture sur «")+" ")+viewName(view)+' »'
const sharedWarning=l10n("Ce code et le lien simple utilisent le même accès. La restriction s’applique aux deux.")
const separateWarning=l10n("Le lien simple, distinct du code du site, donne accès aux deux vues.")
const photoPreview=key=>api('actionShare',{mode:'photo',key})
const photoCount=n=>n===1?l10n("1 photo sélectionnée"):n+(" "+l10n("photos sélectionnées"))

function bindPhotos(root,initial){
 const picker=root.querySelector('.task-photo-picker')
 if(!picker)return ()=>[]
 const selected=new Set(initial)
 const count=()=>picker.querySelector('summary span').textContent=selected.size?photoCount(selected.size):l10n("Aucune photo partagée")
 count()
 const list=picker.querySelector('.task-photo-list')
 let loaded=false
 picker.ontoggle=async()=>{
  if(!picker.open||loaded)return
  loaded=true
  list.textContent=l10n("Recherche des photos jointes aux actions…")
  try{
   const {items}=await api('actionShare',{mode:'photoChoices'})
   if(!items.length){list.textContent=l10n("Aucune photo disponible. Joignez un JPG ou un PNG à une action.");return}
   list.replaceChildren()
   const observer=new IntersectionObserver(entries=>{
    for(const entry of entries)if(entry.isIntersecting){
     observer.unobserve(entry.target)
     load(entry.target)
    }
   })
   async function load(label){
    const box=label.querySelector('input'),container=label.querySelector('.task-photo-thumb')
    try{
     const {image}=await api('actionShare',{mode:'photo',key:box.value,thumbnail:true})
     const img=new Image()
     img.alt=''
     img.src=image
     await img.decode()
     container.replaceChildren(img)
     box.disabled=false
    }catch{container.textContent=l10n("Photo indisponible")}
   }
   for(const {key,title} of items){
    const label=document.createElement('label')
    label.innerHTML=`<span class="task-photo-thumb">${trHtml("Chargement…")}</span><span><input type="checkbox" disabled> </span>`
    const box=label.querySelector('input')
    box.value=key
    box.checked=selected.has(key)
    box.disabled=!box.checked
    box.parentElement.append(title)
    box.onchange=()=>{
     if(box.checked)selected.add(key)
     else selected.delete(key)
     count()
    }
    list.append(label)
    observer.observe(label)
   }
  }catch(error){list.textContent=error.message;loaded=false}
 }
 return ()=>picker.hidden?[]:[...selected]
}

function copyControl(btn,input,label){
 btn.onclick=async()=>{
  try{await navigator.clipboard.writeText(input.value);btn.textContent=label}
  catch{input.focus();input.select();btn.textContent=l10n("Copiez le texte sélectionné")}
 }
}

function showLinks(root,year,{token,expires,linkExpires,linkId,embedOrigin,live,permanent,embedView,embedSwitch,embedToken}){
 const url=new URL('?action=publicActions',location.href)
 url.hash=token
 const local=['127.0.0.1','localhost','[::1]'].includes(url.hostname)
 const embed=new URL(url)
 embed.hash=embedToken||''
 embed.searchParams.set('embed',linkId)
 const restricted=embedSwitch===false
 // L'identifiant de la règle de cadrage peut être public. Le jeton reste après #.
 const snippet=`<iframe title="${trHtml("Suivi des actions")} ${esc(year)}" src="${esc(embed.href)}" width="100%" height="680" loading="lazy" referrerpolicy="no-referrer" allow="fullscreen" sandbox="allow-scripts allow-same-origin allow-popups" credentialless></iframe>`
 const direct=`<label>${trHtml("Lien de consultation · Les deux vues figées")}<input class="task-share-url" readonly value="${esc(url.href)}"></label>
   <div class="task-link-tools"><button type="button" class="task-copy">${trHtml("Copier le lien")}</button>
   <a target="_blank" rel="noopener noreferrer" href="${esc(url.href)}">${trHtml("Voir la page publique ↗")}</a></div>`
 modal(permanent?l10n("Intégration permanente activée"):l10n("Lien temporaire activé"),`<p>${trHtml("Copiez")} ${restricted?l10n("le code d’intégration"):embedOrigin?l10n("le lien et le code"):l10n("ce lien")} ${trHtml("maintenant")}. ${permanent?l10n("Seul le lien simple expirera"):l10n("Le partage expirera")} ${trHtml("le")} ${deadline(linkExpires??expires)}${trHtml(". Vous pouvez arrêter le partage depuis « Partage actif ».")}</p>
   ${local?`<p class="notice">${trHtml("Sur cette installation locale, le partage est accessible sur cet ordinateur uniquement. Pour l’intégrer sur un autre site, créez le partage depuis le portail hébergé en HTTPS.")}</p>`:''}
   ${restricted?'':direct}
   ${embedOrigin?`<section class="task-embed">
    <h3>${icon('embed')} ${trHtml("Intégrer le tableau sur un site internet")}</h3>
    <p>${trHtml("Sur")} <strong>${esc(embedOrigin)}</strong>${trHtml(", collez ce code dans le HTML de la page ou dans un bloc HTML de votre éditeur.")} ${live?l10n("Le tableau s’actualise toutes les 30 secondes."):l10n("Le tableau reste figé.")}</p>
    <p>${siteView(embedView,embedSwitch)}. ${permanent?(l10n("Ce code est valable sans date d’expiration.")+" "):''}${trHtml("Vous pouvez modifier la vue et le suivi dans « Partage actif » sans changer le code. Un changement de lien ou de site nécessite un nouveau code.")}</p>
    <label>${trHtml("Code de l’iframe")}<textarea readonly class="task-embed-code" spellcheck="false" rows="5">${esc(snippet)}</textarea></label>
    <button type="button" class="task-copy-embed">${icon('document')} ${trHtml("Copier le code d’intégration")}</button>
   </section>`:''}
   ${restricted?`<details><summary>${trHtml("Lien simple séparé · Accès aux deux vues")}</summary>
    <p class="notice">${trHtml("Ce lien donne aussi accès aux titres et descriptions des tâches. Pour respecter la vue unique, utilisez le code d’intégration.")}</p>${direct}</details>`:''}`)
 const link=root.querySelector('.task-share-url')
 copyControl(root.querySelector('.task-copy'),link,l10n("Lien copié"))
 if(embedOrigin)copyControl(root.querySelector('.task-copy-embed'),root.querySelector('.task-embed-code'),l10n("Code copié"))
 // Ne pas garder le secret ni dans les champs masqués ni dans le lien après fermeture.
 root.addEventListener('close',()=>{if(!root.open&&root.contains(link))root.replaceChildren()},{once:true})
}

const liveText=scope=>scope==='dashboard'
 ?l10n("Toutes les 30 secondes, les indicateurs et les graphiques tiennent compte des tâches ajoutées, modifiées ou retirées.")
 :l10n("Toutes les 30 secondes, le site affiche les nouvelles tâches et les changements de titre, de statut, d’étiquettes et de description. Les tâches mises à la corbeille disparaissent du tableau.")
const durations=[[1,l10n("1 heure")],[24,l10n("24 heures")],[168,l10n("7 jours")],[720,l10n("30 jours")]]
const period=hours=>durations.find(([value])=>value===hours)?.[1]||''
const publicWarning=l10n("Toute personne qui récupère l’adresse de l’iframe peut consulter le contenu affiché et transmettre cette adresse.")
function linkDuration(old,embedHours){
 const until=old.linkExpires??old.expires
 const now=Date.now()/1000
 if(until<=now)return l10n("Lien simple expiré")
 if(embedHours&&until>now+embedHours*3600)return l10n("Le lien simple prendra fin avec l’intégration.")
 return (l10n("Lien simple valable jusqu’au")+" ")+deadline(until)
}
function siteExample(){
 const actions=rows('action')
 const rate=actions.length?Math.round(100*actions.filter(r=>r.data.status==='Terminé').length/actions.length):0
 return `<div class="task-site-example">
   <div class="task-mini-site" aria-hidden="true">
    <div><i></i>${trHtml("Vie de la résidence")}</div>
    <div>${['À faire','En cours','Terminé'].map(status=>`<span>${trHtml(status)}<b>${actions.filter(r=>r.data.status===status).length}</b></span>`).join('')}</div>
    <section class="task-mini-kpi">${trHtml("Avancement")} <strong>${rate} %</strong><progress value="${rate}" max="100"></progress></section>
   </div>
   <div id="task-site-help">
    <p>${trHtml("Ce cadre permet de suivre les actions sans quitter votre site.")}</p>
    <p>${trHtml("Après validation, collez le code fourni dans un bloc HTML de votre page.")}</p>
   </div>
  </div>`
}
function shareFields(old,update){
 const selection=update?old.selection:null
 const legacy=update&&!old.snapshot.scope
 const initial=selection?.embedView==='dashboard'?'dashboard':'board'
 const follow=`<fieldset class="task-embed-view" ${update?'':'disabled'}>
   <legend>${trHtml("Vue affichée par défaut")}</legend>
   <div class="appearance-options">
    ${['board','dashboard'].map(view=>`<label>
     <input type="radio" name="embedView" value="${view}" ${initial===view?'checked':''}>
     <span>${icon(view==='board'?'kanban':'compare')}${viewName(view)}</span>
    </label>`).join('')}
   </div>
   <label class="task-view-choice">
    <span>${trHtml("Autoriser les visiteurs à changer de vue")}</span>
    <span class="module-toggle"><input type="checkbox" role="switch" name="embedSwitch" aria-describedby="task-view-help" ${selection?.embedSwitch===false?'':'checked'}></span>
   </label>
   <small id="task-view-help" aria-live="polite"></small>
  </fieldset>
  ${update&&old.sharedAccess?'':`<details class="task-photo-picker" hidden>
   <summary>${trHtml("Photos dans l’iframe")} <span></span></summary>
   <p>${trHtml("Cochez uniquement les photos que tout visiteur peut voir. Vérifiez les visages, les plaques et les noms. Les nouvelles photos resteront privées.")}</p>
   <div class="task-photo-list"></div>
  </details>`}
  <div class="task-follow">
   <label><input type="checkbox" name="live" ${update?(selection?.live?'checked':''):'disabled checked'}> ${trHtml("Actualiser automatiquement toutes les 30 secondes")}</label>
   <small>${trHtml("Les changements seront repris dans les vues autorisées.")}</small>
   <label><input type="checkbox" name="permanent" ${update?(old.permanent?'checked':''):'disabled'}> ${trHtml("Sans date d’expiration pour l’iframe")}</label>
   <small>${trHtml("Le tableau reste public jusqu’à l’arrêt du partage ou à l’archivage. Le lien simple reste temporaire.")}</small>
   ${update&&old.permanent?`<div class="task-temporary" hidden>${field('embedHours',l10n("Durée de l’iframe après validation"),'24',durations)}</div>`:''}
  </div>`
 return `${update?`<section class="task-embed">
    <h3>${icon('embed')} ${trHtml("Suivi sur le site internet")}</h3>
    ${follow}
    <p>${trHtml("Le code d’intégration et le site autorisé restent les mêmes.")}</p>
   </section>`:`
   ${old.id?`<p class="notice">${trHtml("Un nouveau lien remplacera immédiatement le précédent et désactivera son éventuelle intégration.")}</p>`:''}
   ${field('hours',l10n("Durée de consultation"),'24',durations)}
   <section class="task-embed task-site">
    <label class="task-site-title">
     <span class="task-site-icon">${icon('embed')}</span>
     <span>${trHtml("Intégrer le tableau sur un site internet")} <span class="task-site-term">iframe</span></span>
     <span class="module-toggle"><input type="checkbox" role="switch" name="embedEnabled" aria-describedby="task-site-help" aria-controls="task-site-options"></span>
    </label>
    ${siteExample()}
    <div id="task-site-options" hidden>
     <label>${trHtml("Adresse du site autorisé")}
      <input type="url" disabled required name="embedOrigin" autocomplete="off" placeholder="https://residence.example.org"
       maxlength="270" value="${esc(old.embedOrigin)}" aria-describedby="embed-advice"></label>
     <small id="embed-advice">${trHtml("Saisissez l’adresse HTTPS du site, sans le chemin de la page. Seul ce site pourra intégrer le tableau.")}</small>
     ${follow}
    </div>
   </section>`}
   ${legacy?`<p class="notice">${trHtml("Ce partage utilise un ancien format. Après confirmation, les visiteurs verront le nouveau contenu présenté dans l’aperçu.")}</p>`:''}`
}

function bindViews(root,enabled,sharedAccess,count){
 const options=root.querySelector('.task-embed-view')
 if(!options)return
 const toggle=options.querySelector('[name=embedSwitch]')
 const refresh=()=>{
  const both=options.disabled||toggle.checked
  const view=options.querySelector('[name=embedView]:checked').value
  const scope=scopeFor(view,both)
  const picker=root.querySelector('.task-photo-picker')
  if(picker)picker.hidden=options.disabled||scope==='dashboard'
  options.querySelector('legend').textContent=both?l10n("Vue affichée par défaut"):l10n("Vue unique sur le site")
  options.querySelector('#task-view-help').textContent=both
   ?l10n("Les visiteurs peuvent passer du Kanban au bilan et inversement.")
   :scope==='dashboard'?l10n("Seuls les indicateurs, les graphiques et les étiquettes sont visibles sur le site.")
   :l10n("Le site affiche uniquement les cartes du Kanban, sans le bilan.")
  const title=both?l10n("Tableau complet"):scope==='dashboard'?l10n("Bilan uniquement"):l10n("Kanban uniquement")
  const text=scope==='dashboard'?l10n("Les titres et descriptions des tâches ne seront pas transmis au site.")
   :l10n("Les titres, statuts, étiquettes et descriptions de toutes les tâches seront publics, même si vous avez filtré le tableau.")
  root.querySelector('.task-scope').innerHTML=`<strong>${title} · ${count} ${trHtml("action")}${count===1?'':'s'}</strong>
   <p>${text}</p>
   <p>${trHtml("Les responsables, étapes, commentaires et PDF restent privés.")}${picker&&!picker.hidden?(" "+l10n("Seules les photos cochées seront visibles dans l’iframe.")):''}</p>
   ${scope!=='kanban'?`<p class="task-calendar-included">${icon('year')} ${trHtml("Bilan et KPI · échéances par mois incluses")}</p>`:''}
   ${both?'':`<p class="task-share-access">${icon('lock')}${sharedAccess?sharedWarning:separateWarning}</p>`}`
 }
 options.addEventListener('change',refresh)
 enabled?.addEventListener('change',refresh)
 refresh()
}

export async function openShare(){
 const view=S.data.view,year=view.exercise.id
 const current=()=>S.id===year&&view===S.data.view&&S.page==='action'&&S.data.user.admin
 if(!current())return
 const old=await api('actionShare',{mode:'status'})
 if(!current())return
 const root=document.getElementById('dialog')
 const valid=()=>{if(!current())throw Error(l10n("L’exercice a changé, rouvrez la fenêtre."))}
 function draw(update){
  const active=old.id?`<div class="task-live"><strong>${old.permanent?l10n("Intégration sans date d’expiration"):(old.embedOrigin?l10n("Intégration active"):l10n("Lien actif"))+' jusqu’au '+deadline(old.expires)}</strong>
   ${old.embedOrigin?`<p>${old.selection?.live?l10n("Suivi automatique"):l10n("Contenu figé")} ${trHtml("sur")} <b>${esc(old.embedOrigin)}</b>${old.snapshot.scope?' · '+siteView(old.selection?.embedView,old.selection?.embedSwitch):''}</p>`:''}
   ${old.permanent||old.linkExpires&&old.linkExpires!==old.expires?`<p>${linkDuration(old)}</p>`:''}
   ${old.embedOrigin?`<p>${trHtml("Pour activer le plein écran sur une ancienne intégration, ajoutez")} <code>allow="fullscreen"</code> ${trHtml("à la balise iframe du site. Gardez la même adresse.")}</p>`:''}
   <details><summary>${trHtml("Voir le contenu partagé")}</summary>${boardHtml(old.snapshot)}</details>
   <div class="task-link-tools">
    ${old.embedOrigin?button('',update?l10n("Remplacer le lien ou le site"):l10n("Conserver le code actuel"),'','task-replace'):''}
    ${button('',l10n("Arrêter le partage"),'close','button-danger task-stop')}
   </div></div>`:''
  const count=rows('action').length
  const canSubmit=update||count>0
  modal((update?(l10n("Partage actif ·")+" "):(l10n("Partager le tableau ·")+" "))+year,`${active}
   ${canSubmit?`<section class="task-scope"></section>
    ${shareFields(old,update)}`:`<p>${trHtml("Créez une action pour partager le tableau.")}</p>`}`,
   canSubmit?(p,form)=>preview(p,form,update,photos()):null,l10n("Prévisualiser"))
  paintBoard(root,old.selection?.embedView,null,photoPreview)
  const photos=bindPhotos(root,update?old.snapshot.cards?.flatMap(card=>card.photos||[])||[]:[])
  const replace=root.querySelector('.task-replace')
  if(replace)replace.onclick=()=>draw(!update)
  const enabled=root.querySelector('[name=embedEnabled]'),site=root.querySelector('[name=embedOrigin]')
  const permanent=root.querySelector('[name=permanent]'),temporary=root.querySelector('[name=embedHours]')
  const duration=root.querySelector('[name=hours]')
  if(permanent){
   permanent.onchange=()=>{
    if(duration)duration.closest('label').firstChild.textContent=enabled.checked&&permanent.checked?l10n("Durée du lien simple"):l10n("Durée de consultation")
    if(temporary){
     temporary.disabled=permanent.checked
     temporary.closest('.task-temporary').hidden=permanent.checked
    }
   }
   permanent.onchange()
  }
  if(enabled)enabled.onchange=()=>{
   site.disabled=!enabled.checked
   root.querySelector('#task-site-options').hidden=!enabled.checked
   root.querySelector('.task-embed-view').disabled=!enabled.checked
   root.querySelector('[name=live]').disabled=!enabled.checked
   permanent.disabled=!enabled.checked
   permanent.onchange()
   if(enabled.checked)site.focus()
  }
  bindViews(root,enabled,update&&old.sharedAccess,count)
  const stop=root.querySelector('.task-stop')
  if(stop)stop.onclick=()=>modal(l10n("Arrêter le partage ?"),`<p>${trHtml("Le lien public de l’exercice")} ${esc(year)} ${old.embedOrigin?(l10n("et son intégration sur")+" ")+esc(old.embedOrigin)+(" "+l10n("ne permettront")):l10n("ne permettra")} ${trHtml("plus d’ouvrir le tableau.")}</p>`,async()=>{
   valid()
   await api('actionShare',{mode:'revoke',previous:old.id,confirm:true})
   if(current()){delete view.actionShareUntil;delete view.actionSharePermanent;delete view.actionBoardLive;delete view.actionDashboardLive;S.render()}
   notify(l10n("Partage arrêté."))
  },l10n("Révoquer le lien"))
 }
 async function preview(p,form,update,photos){
  valid()
  const selection={previous:old.id,scope:'board',calendar:true,exerciseRev:view.exercise.rev,live:!!p.live,permanent:!!p.permanent,
   ...(photos.length?{photos}:{}),
   ...(update||p.embedEnabled?{embedView:p.embedView,embedSwitch:!!p.embedSwitch}:{}),
   ...(p.embedHours?{embedHours:Number(p.embedHours)}:{}),
   ...(update?{version:old.version}:{hours:Number(p.hours),embedOrigin:p.embedEnabled?p.embedOrigin.trim():''})}
  const {snapshot,proof,embedOrigin,embedView,embedSwitch,sharedAccess,live,permanent,viewOnly}=await api('actionShare',{...selection,mode:update?'previewUpdate':'preview'})
  const scope=scopeFor(selection.embedView,selection.embedSwitch)
  const shown=new Set(snapshot.cards?.flatMap(card=>card.photos||[])||[])
  if(shown.size!==photos.length||photos.some(key=>!shown.has(key)))throw Error(l10n("La sélection de photos a changé. Rouvrez le partage."))
  const count=snapshot.counts.reduce((sum,n)=>sum+n,0)
  if(snapshot.scope!==scope||(!(update&&viewOnly&&!live)&&count!==rows('action').length)
   ||(scope==='dashboard'?snapshot.cards!==undefined:snapshot.cards?.length!==count))
   throw Error(l10n("La vue demandée est indisponible. Actualisez les actions et vérifiez la version du serveur."))
  if((update&&old.embedOrigin!==embedOrigin)||(p.embedEnabled&&!embedOrigin)||selection.embedView!==embedView||selection.embedSwitch!==embedSwitch||(selection.live&&!live)||selection.permanent!==!!permanent)
   throw Error(l10n("L’intégration demandée est indisponible. Vérifiez le site autorisé et la version du serveur."))
  valid()
  if(!form.isConnected||!root.open)return false
  const original=[...root.childNodes]
  const duration=permanent?l10n("Intégration publique sans date d’expiration. Vous pourrez l’arrêter dans « Partage actif »."):
   selection.embedHours?`${l10n("L’intégration expirera")} ${period(selection.embedHours)} ${l10n("après validation.")}`:
   update?`${l10n("L’intégration reste valable jusqu’au")} ${deadline(old.expires)}.`:`${l10n("Consultation pendant")} ${period(selection.hours)}.`
  const access=embedSwitch===false?(sharedAccess?sharedWarning:separateWarning):l10n("Le lien simple s’ouvre sur le tableau Kanban.")
  const opening=embedOrigin?`<p class="task-opening">${siteView(embedView,embedSwitch)}. ${viewOnly&&!sharedAccess?(l10n("Seule la vue du site change.")+" "):''}${access}</p>`:''
  const review=scope==='dashboard'?l10n("Vérifiez les noms des étiquettes. Le site affichera le bilan sans les titres ni les descriptions des tâches.")
   :l10n("Les visiteurs peuvent ouvrir chaque carte et lire le texte complet. Retirez les informations personnelles avant de partager.")
  const readAll=scope==='dashboard'?'':`<label class="task-review-full"><input type="checkbox"> ${trHtml("Afficher tous les textes pour la relecture")}</label>`
  const consent=scope==='board'?l10n("du tableau complet"):scope==='dashboard'?l10n("du bilan seul sur le site"):l10n("du Kanban seul sur le site")
  const photoNote=shown.size?`<p class="notice">${photoCount(shown.size)} ${trHtml("pour l’iframe uniquement. Ouvrez les cartes pour vérifier les images avant de confirmer.")}</p>`:''
  modal(l10n("Aperçu du partage"),`${opening}<p>${review}</p>${photoNote}${readAll}${boardHtml(snapshot)}
   ${embedOrigin?`<section class="task-embed"><h3>${live?l10n("Suivi automatique"):l10n("Tableau figé")} ${trHtml("sur")} <strong>${esc(embedOrigin)}</strong></h3>
    <p>${live?liveText(scope):l10n("Les modifications des tâches ne seront pas reprises automatiquement.")}</p>
    ${live&&scope!=='kanban'?`<p>${trHtml("Les échéances mensuelles suivront aussi les changements de date.")}</p>`:''}
    <p>${publicWarning}</p>
    <p>${update?linkDuration(old,selection.embedHours):(l10n("Lien simple valable pendant")+" ")+period(selection.hours)} ${trHtml("· Tableau figé")}</p></section>`:''}
   <p class="${permanent?'notice':''}"><strong>${duration}</strong> ${update?l10n("Le code d’intégration reste le même."):old.id?l10n("Le lien précédent sera révoqué."):''}</p>
   <label><input type="checkbox" name="confirm" required>${trHtml("J’autorise le partage public")} ${consent}${shown.size?' avec '+photoCount(shown.size)+(" "+l10n("dans l’iframe")):''}${permanent?(" "+l10n("sans date d’expiration")):''}${live?l10n(", avec actualisation automatique"):''}.${!update&&embedSwitch===false?(" "+l10n("Le lien simple séparé donnera accès aux deux vues, titres et descriptions compris.")):''}</label>
   <button type="button" class="task-revise">${trHtml("Modifier les paramètres")}</button>`,async(p,preview)=>{
     valid()
     const result=await api('actionShare',{...selection,mode:update?'update':'create',proof,confirm:!!p.confirm})
     if(!preview.isConnected||!root.open||!current())return false
     delete view.actionShareUntil
     delete view.actionSharePermanent
     delete view.actionBoardLive
     delete view.actionDashboardLive
     if(result.live)view[scope==='dashboard'?'actionDashboardLive':'actionBoardLive']=true
     if(result.permanent)view.actionSharePermanent=true
     else view.actionShareUntil=result.expires
     S.render()
     if(update){
      notify(siteView(result.embedView,result.embedSwitch)+l10n(". Le code d’intégration reste le même."))
      return
     }
     showLinks(root,year,result)
     return false
  },update?l10n("Mettre à jour sans changer le code"):old.id?l10n("Remplacer le lien"):l10n("Activer le lien"))
  paintBoard(root,embedView,null,photoPreview)
  const full=root.querySelector('.task-review-full input')
  if(full)full.onchange=()=>root.querySelector('.task-public-board').classList.toggle('task-compact',!full.checked)
  root.scrollTop=0
  root.querySelector('.task-revise').onclick=()=>{
   root.replaceChildren(...original)
   form.querySelector('footer .primary').disabled=false
   const focus=form.querySelector('[name=embedView]:enabled:checked')||form.querySelector('[name=hours]')
   focus?.focus()
  }
  return false
 }
 draw(!!old.embedOrigin)
}
