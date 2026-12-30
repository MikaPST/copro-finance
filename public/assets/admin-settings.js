import {t as l10n, trHtml, locale} from './i18n.js'
import {$,api,button,esc,modal,notify,icon,state as S} from './ui.js'
import {archivePassword,bindPassword} from './archive-password.js'
import {bindFileDrop} from './document-intake.js'
import {mcpHandlers} from './mcp-admin.js'
import {mcpReadHandlers} from './mcp-read.js'
import {accountsHandlers} from './accounts.js'

const groups=[
 [l10n("Finances et patrimoine"),[
  ['compare',l10n("Comparatifs"),l10n("Tableaux entre exercices. Chaque indicateur garde son comparateur.")],
  ['saving',l10n("Économies"),l10n("Suivi des économies estimées et réalisées.")],
  ['work',l10n('Travaux'),l10n("Suivi des chantiers et devis. Les montants restent dans le bilan et les dépenses.")],
  ['contract',l10n("Contrats"),l10n("Mandats, prestataires, tarifs et dates de renouvellement.")]
 ]],
 [l10n("Organisation du Conseil"),[
  ['review',l10n("Revue des comptes"),l10n("Suivi des questions, contrôle des justificatifs et demandes de pièces.")],
  ['action',l10n("Actions"),l10n("Tableau Kanban du Conseil, échéances et commentaires.")],
  ['meeting',l10n("Mode réunion"),l10n("Ordre du jour et navigation par sujet. Les PV restent importables.")],
  ['assembly',l10n("Préparation AG"),l10n("Propositions et décisions à présenter en assemblée.")]
 ]],
 [l10n("Questions et échanges"),[
  ['question',l10n("Analyses"),l10n("Affiche la page des analyses et des suggestions. Les questions restent accessibles dans les autres outils actifs.")],
  ['syndic',l10n("Échanges syndic"),l10n("Accès du syndic aux questions transmises et aux réponses.")],
  ['notifications',l10n("Notifications"),l10n("Cloche et rappels par e-mail pour les actions, contrats et demandes de pièces.")]
 ]]
]
const options=groups.flatMap(([,items])=>items)
const presets=[
 ['basic',l10n("Essentiel"),[]],
 ['council',l10n("Conseil syndical"),['compare','question','review','action','meeting','assembly','notifications']],
 ['assets',l10n("Patrimoine"),['compare','saving','work','contract','action','notifications']],
 ['all',l10n("Tout activer"),options.map(([key])=>key)]
]

export function moduleSettings(){
 const {modules,user}=S.data
 if(!user.admin||!modules)return ''
 queueMicrotask(()=>{
  const form=$('[data-modules]')
  if(!form||S.data.modules!==modules)return
  const values=()=>Object.fromEntries(options.map(([key])=>[key,form.elements[key].checked]))
  const update=()=>{
   const next=values(),count=Object.values(next).filter(Boolean).length
   const dirty=options.some(([key])=>next[key]!==modules.enabled[key])
   form.querySelector('[data-module-count]').textContent=count?`${count} ${l10n("sur")} ${options.length} ${count>1?l10n("activées"):l10n("activée")}`:l10n("Aucune option activée")
   form.querySelector('[type=submit]').disabled=!dirty
   form.querySelector('[type=reset]').disabled=!dirty
   form.querySelector('[data-syndic-alert]').hidden=!modules.enabled.syndic||next.syndic
   form.querySelector('[data-notification-alert]').hidden=!next.notifications||next.action||next.contract||next.review
   for(const [preset,,keys] of presets){
    const matches=options.every(([key])=>next[key]===keys.includes(key))
    form.querySelector(`[data-preset="${preset}"]`).setAttribute('aria-pressed',String(matches))
   }
   groups.forEach(([,items],index)=>{
    const total=items.filter(([key])=>next[key]).length
    form.querySelector(`[data-module-group="${index}"]`).textContent=`${total} / ${items.length}`
   })
   form.querySelector('[data-module-state]').textContent=dirty?l10n("Modifications en attente"):l10n("Configuration enregistrée")
   form.querySelectorAll('[role=switch]').forEach(input=>input.closest('label').querySelector('.module-value').textContent=input.checked?l10n("Activé"):l10n("Désactivé"))
   S.editingModules=dirty
   const reminder=$('[data-admin-pending]')
   if(reminder)reminder.hidden=!dirty
  }
  form.onchange=update
  form.onreset=event=>{
   event.preventDefault()
   for(const [key] of options)form.elements[key].checked=modules.enabled[key]
   update()
  }
  form.querySelectorAll('[data-preset]').forEach(button=>button.onclick=()=>{
   const keys=presets.find(([id])=>id===button.dataset.preset)[2]
   for(const [key] of options)form.elements[key].checked=keys.includes(key)
   update()
  })
  form.onsubmit=event=>{
   event.preventDefault()
   const next=values()
   const diff=options.filter(([key])=>next[key]!==modules.enabled[key])
   if(!diff.length)return
   const items=diff.map(([key,label])=>`<li>${next[key]?l10n("Activer"):l10n("Désactiver")} <b>${label}</b></li>`).join('')
   const warning=modules.enabled.syndic===next.syndic?'':next.syndic?
    `<p class="warn">${trHtml("Les comptes syndic autorisés retrouveront les questions et les pièces qui leur sont adressées.")}</p>`:
    `<p class="warn">${trHtml("Le syndic ne pourra plus consulter les questions, ouvrir les pièces ni répondre jusqu’à la réactivation.")}</p>`
   modal(l10n("Appliquer à toute la résidence ?"),`<p>${trHtml("Ces réglages concernent tous les exercices, pour chaque profil autorisé.")}</p>
    <ul>${items}</ul>${warning}
    ${modules.enabled.action&&!next.action?`<p class="notice">${trHtml("Désactiver Actions révoque tous les liens publics des bilans. Il faudra créer de nouveaux liens pour les partager à nouveau.")}</p>`:''}
    <p>${trHtml("Les données et les pièces restent enregistrées. Vous pourrez réactiver ces fonctions à tout moment.")}</p>`,async()=>{
     await api('modulesSave',{enabled:next,rev:modules.rev,confirm:true})
     S.editingModules=false
     await S.load()
     notify(l10n("Fonctionnalités mises à jour pour tous les exercices."))
    },l10n("Appliquer les changements"))
  }
  update()
 })
 return `<article class="module-panel">
  <form data-modules>
   <div class="module-title">
    <h2>${trHtml("Fonctionnalités")}</h2><span class="admin-tag" data-module-count role="status"></span>
   </div>
   <p class="module-help">${trHtml("Choisissez une configuration de départ ou ajustez chaque outil. Après confirmation, vos choix s’appliqueront à tous les exercices de la résidence.")}</p>
   <div class="module-presets" role="group" aria-label="${trHtml("Configurations de départ")}">
    ${presets.map(([id,label])=>`<button type="button" data-preset="${id}" aria-pressed="false">${label}</button>`).join('')}
   </div>
   <details class="admin-core"><summary>${trHtml("Fonctions toujours disponibles selon le profil")}</summary>
    <p>${trHtml("Vue d’ensemble, exercices, budgets, dépenses, documents, bilan, publication, historique et administration. Une désactivation conserve les données et les pièces.")}</p></details>
   ${groups.map(([group,items],index)=>`<section class="module-section" aria-label="${group}">
    <div class="module-title"><h3>${group}</h3><span data-module-group="${index}"></span></div>
    <div class="module-options">${items.map(([key,label,description])=>`<label>
     <span class="module-symbol">${icon(key==='notifications'?'bell':key)}</span>
     <span><b>${label}</b><small id="module-${key}-help">${description}</small></span>
     <span class="module-toggle"><input role="switch" type="checkbox" name="${key}" aria-label="${label}" aria-describedby="module-${key}-help" ${modules.enabled[key]?'checked':''}><span class="module-value"></span></span>
    </label>`).join('')}</div>
   </section>`).join('')}
   <p class="warn" data-syndic-alert hidden>${trHtml("Le syndic perdra temporairement l’accès à ses échanges.")}</p>
   <p class="warn" data-notification-alert hidden>${trHtml("Pour recevoir des rappels, activez au moins un des outils Actions, Contrats ou Revue des comptes.")}</p>
   <div class="module-buttons"><small data-module-state></small><button type="reset">${trHtml("Annuler")}</button>
    <button type="submit" class="button-confirm">${trHtml("Enregistrer les réglages")}</button></div>
  </form>
 </article>`
}

export function backupSettings(){
 return `<article class="exercise-backups" aria-labelledby="backups-title">
  <div class="row"><h2 id="backups-title">${trHtml("Sauvegardes des exercices")}</h2>
   <span class="backup-protection">${icon('lock')} ${trHtml("Fichier chiffré par mot de passe")}</span></div>
  <div class="backup-options">
   <section>
    <h3>${icon('drive')} ${trHtml("Enregistrer sur cet appareil")}</h3>
    <p>${trHtml("Choisissez un ou plusieurs exercices et les PDF à conserver dans un même fichier.")}</p>
    ${button('transferExport',l10n("Créer une sauvegarde"),'export','button-confirm')}
   </section>
   <section>
    <h3>${icon('history')} ${trHtml("Restaurer depuis un fichier")}</h3>
    <p>${trHtml("Après vérification, les exercices sont ajoutés en brouillon. Aucun exercice existant n’est remplacé.")}</p>
    ${button('transferImport',l10n("Importer une sauvegarde"),'upload')}
   </section>
  </div></article>`
}

function selection(catalog,defaults,conflicts=[]){
 return `<fieldset class="transfer-exercises"><legend>${trHtml("Exercices et PDF")}</legend>${catalog.map(entry=>{
  const conflict=conflicts.includes(entry.id)
  const checked=!conflict&&defaults.includes(entry.id)
  const count=entry.pdfs.length
  const suffix=' · '+entry.id
  const label=entry.title?.endsWith(suffix)?entry.title.slice(0,-suffix.length):entry.title
  const title=label&&![entry.id,'Exercice '+entry.id].includes(label)?' · '+esc(label):''
  return `<div class="transfer-exercise">
   <label class="transfer-year"><input type="checkbox" name="exercise" value="${esc(entry.id)}" ${checked?'checked':''} ${conflict?'disabled':''}>
   <span><strong>${esc(entry.id)}</strong>${title}</span>
   <small>${conflict?l10n("Exercice déjà présent"):count?count+' PDF':l10n("Aucun PDF")}</small></label>
   ${count&&!conflict?`<details><summary>${trHtml("Choisir les PDF")}</summary><div class="transfer-pdfs">${entry.pdfs.map(pdf=>
    `<label><input type="checkbox" name="pdf" value="${esc(pdf.id)}" checked ${checked?'':'disabled'}>
      <span>${esc(pdf.title)}<small>${pdf.received?(l10n("Reçu du syndic ·")+" "):''}${pdf.versions} ${trHtml(pdf.versions>1?"versions":"version")}</small></span></label>`
   ).join('')}</div></details>`:''}</div>`
 }).join('')}</fieldset>${defaults.length?'<div class="backup-summary" role="status"></div>':''}`
}

function bindSelection(){
 const form=$('#dialog form')
 const go=form.querySelector('footer .primary')
 if(!go)return
 const summary=form.querySelector('.backup-summary')
 const confirmation=form.querySelector('.transfer-year input[required]')
 const years=form.querySelectorAll('[name=exercise]:enabled')
 const update=()=>{
  if(confirmation)confirmation.checked=false
  let count=0,pdfs=0
  for(const year of years){
   if(year.checked)count++
   const row=year.closest('.transfer-exercise')
   const files=row.querySelectorAll('[name=pdf]')
   for(const pdf of files)pdf.disabled=!year.checked
   if(files.length){
    const included=row.querySelectorAll('[name=pdf]:checked:enabled').length
    pdfs+=included
    row.querySelector('small').textContent=year.checked?`${included} / ${files.length} PDF`:files.length+' PDF'
   }
  }
  go.disabled=!count
  summary.textContent=count?`${l10n("Sélection ·")} ${count} ${l10n(count>1?"exercices":"exercice")} ${l10n("et")} ${pdfs} PDF`:l10n("Sélectionnez au moins un exercice.")
 }
 form.querySelector('.transfer-exercises').addEventListener('change',update)
 update()
}

function selected(form){
 const data=new FormData(form)
 return {exercises:data.getAll('exercise'),pdfs:data.getAll('pdf')}
}

async function backupRequest(form,action,payload,file){
 const submit=form.querySelector('footer .primary')
 const label=submit.textContent
 const progress={transferExport:l10n("Création en cours…"),transferPreview:l10n("Vérification en cours…"),transferImport:l10n("Import en cours…")}
 const fields=form.querySelectorAll('.transfer-exercises,.archive-password,.backup-drop,form > label')
 fields.forEach(field=>field.inert=true)
 submit.textContent=progress[action]
 try{return await api(action,payload,file)}
 finally{
  fields.forEach(field=>field.inert=false)
  submit.textContent=label
 }
}

async function exportArchive(){
 const {exercises,maxBytes}=await api('transferCatalog')
 if(!exercises.length){notify(l10n("Aucun exercice à sauvegarder. Vous pouvez importer une sauvegarde existante."));return}
 const current=exercises.find(entry=>entry.id===S.id)||exercises[0]
 modal(l10n("Créer une sauvegarde"),`<p class="backup-intro">${trHtml("La sauvegarde contient les données des exercices cochés et toutes les versions des PDF sélectionnés.")}</p>
  ${selection(exercises,[current.id])}
  ${archivePassword()}`,async(data,form)=>{
  if(data.secret!==data.repeated)throw Error(l10n("Les mots de passe ne correspondent pas."))
  if(Array.from(data.secret).length<12)throw Error(l10n("Choisissez un mot de passe de 12 caractères minimum."))
  const choice=selected(form)
  const archive=await backupRequest(form,'transferExport',{...choice,secret:data.secret})
  if(!form.isConnected||!form.closest('dialog').open)return
  const a=document.createElement('a')
  const url=URL.createObjectURL(archive)
  a.href=url
  const years=choice.exercises.length===1?choice.exercises[0]:choice.exercises.length+'-exercices'
  const date=new Date().toLocaleDateString('sv-SE')
  a.download=`${document.documentElement.dataset.filePrefix}-sauvegarde-${years}-${date}.zip.sealed`
  a.click()
  setTimeout(()=>URL.revokeObjectURL(url),30000)
  notify(archive.size>maxBytes?l10n("Téléchargement lancé. La sauvegarde dépasse la limite d’import de ce serveur."):l10n("Téléchargement de la sauvegarde lancé."))
 },l10n("Télécharger la sauvegarde"))
 bindSelection()
 bindPassword($('#dialog .archive-password'))
}

async function importArchive(){
 const {maxBytes}=await api('transferCatalog')
 const size=(maxBytes/1048576).toLocaleString(locale,{maximumFractionDigits:1})
 let archive=null
 modal(l10n("Importer une sauvegarde"),`<p class="backup-intro">${trHtml("Ouvrez une sauvegarde pour vérifier son contenu. Vous choisirez ensuite les exercices et les PDF à importer.")}</p>
  <section class="intake-drop backup-drop">
   <div class="intake-icon">${icon('upload')}</div>
   <div><h3 role="status">${trHtml("Glissez la sauvegarde ici")}</h3><small>${trHtml("Fichier .zip.sealed ·")} ${esc(size)} ${trHtml("Mio maximum")}</small></div>
   <button type="button" class="button-confirm">${trHtml("Parcourir")}</button>
   <input type="file" name="archive" aria-label="${trHtml("Fichier de sauvegarde")}" accept=".sealed" hidden>
  </section>
  <label>${trHtml("Mot de passe ou clé de restauration")} <input name="secret" type="password" maxlength="1024" autocomplete="off" required></label>`,async({secret},form)=>{
  if(!archive)throw Error(l10n("Choisissez une sauvegarde à vérifier."))
  const report=await backupRequest(form,'transferPreview',{secret},archive)
  if(!form.isConnected||!form.closest('dialog').open)return false
  previewBackup(report,archive,secret)
 },l10n("Vérifier la sauvegarde"))
 const form=$('#dialog form'),drop=form.querySelector('.backup-drop')
 const browse=drop.querySelector('button'),picker=form.elements.archive
 const status=drop.querySelector('[role=status]'),warn=form.querySelector('[role=alert]')
 const verify=form.querySelector('footer .primary')
 verify.disabled=true
 const select=files=>{
  if(drop.inert||!files.length)return
  const [file]=files
  const error=files.length!==1?l10n("Choisissez une seule sauvegarde à la fois."):
   !/\.sealed$/i.test(file.name)?l10n("Choisissez une sauvegarde au format .zip.sealed."):
   !file.size?l10n("Le fichier sélectionné est vide."):
   file.size>maxBytes?(l10n("La sauvegarde dépasse la taille maximale de")+" ")+size+(" "+l10n("Mio.")):''
  if(archive)form.elements.secret.value=''
  archive=error?null:file
  verify.disabled=!archive
  status.textContent=archive?file.name:l10n("Glissez la sauvegarde ici")
  browse.textContent=archive?l10n("Changer de fichier"):l10n("Parcourir")
  warn.textContent=error
  picker.value=''
 }
 browse.onclick=()=>picker.click()
 picker.onchange=()=>select(picker.files)
 bindFileDrop(drop,select)
}

function previewBackup(report,archive,secret){
 const defaults=report.catalog.map(x=>x.id).filter(id=>!report.conflicts.includes(id))
 const message=!defaults.length?l10n("Tous les exercices de cette sauvegarde sont déjà présents. Aucun changement à effectuer."):
  report.conflicts.length?l10n("Les exercices déjà présents sont exclus de l’import. Les autres seront ajoutés en brouillon après confirmation."):
  l10n("Vérifiez les exercices et les PDF à reprendre. Seule votre sélection sera ajoutée en brouillon après confirmation.")
 modal(l10n("Aperçu de la sauvegarde"),`<p class="backup-intro">${message}</p>
  ${selection(report.catalog,defaults,report.conflicts)}
  ${defaults.length?`<label class="transfer-year"><input type="checkbox" required> ${trHtml("Je confirme l’ajout en brouillon.")}</label>`:
   `<footer>${button('close',l10n("Fermer"))}${button('transferImport',l10n("Choisir une autre sauvegarde"),'document','button-confirm')}</footer>`}`,
  defaults.length?async(_,form)=>{
   const result=await backupRequest(form,'transferImport',{...selected(form),secret,sha256:report.sha256,token:report.token,confirm:true},archive)
   const label=result.exercises.length===1?(l10n("Exercice")+" ")+result.exercises[0].id+(" "+l10n("importé en brouillon.")):result.exercises.length+(" "+l10n("exercices importés en brouillon."))
   try {await S.load(result.exercises[0].id);notify(label)}
   catch {notify(label+(" "+l10n("Actualisez le dossier pour le consulter.")))}
  }:null,l10n("Confirmer l’import"))
 bindSelection()
 const dialog=$('#dialog')
 dialog.scrollTop=0
 dialog.querySelector('.row button').focus()
 // L’aperçu n’a plus besoin du fichier ni du secret une fois la fenêtre fermée.
 dialog.addEventListener('close',()=>{secret=archive=null},{once:true})
}

async function smtpSettings(){
 const prefs=await api('smtpSettings')
 const settings=data=>({...data,rev:prefs.rev,port:Number(data.port),enabled:data.enabled==='on',removePassword:data.removePassword==='on'})
 modal(l10n("Configurer le SMTP"),`<label class="transfer-year smtp-toggle"><input type="checkbox" name="enabled" ${prefs.enabled?'checked':''}> ${trHtml("Activer l’envoi des notifications par e-mail")}</label>
  <div class="smtp-fields">
   <label>${trHtml("Serveur SMTP")}<input name="host" value="${esc(prefs.host)}" placeholder="smtp.example.org" maxlength="253"></label>
   <label>${trHtml("Port")}<input type="number" name="port" min="1" max="65535" value="${prefs.port}" required></label>
   <label>${trHtml("Chiffrement")}<select name="security"><option value="starttls" ${prefs.security==='starttls'?'selected':''}>STARTTLS</option><option value="smtps" ${prefs.security==='smtps'?'selected':''}>${trHtml("TLS implicite")}</option></select></label>
   <label>${trHtml("Identifiant SMTP")}<input name="username" value="${esc(prefs.username)}" maxlength="255" autocomplete="off"></label>
   <p class="smtp-hint" role="status" hidden></p>
   <label>${trHtml("Mot de passe SMTP")}<input name="password" type="password" maxlength="512" autocomplete="new-password" placeholder="${prefs.hasPassword?l10n("Mot de passe enregistré"):''}"></label>
   <label>${trHtml("Adresse d’expédition")}<input name="fromEmail" type="email" value="${esc(prefs.fromEmail)}" maxlength="254"></label>
   <label>${trHtml("Nom d’expédition")}<input name="fromName" value="${esc(prefs.fromName)}" placeholder="${esc(document.documentElement.dataset.appName)}" maxlength="100"><small>${trHtml("Vide, ce champ reprend le nom du portail.")}</small></label>
  </div>
  ${prefs.hasPassword?`<label class="transfer-year smtp-toggle"><input name="removePassword" type="checkbox"> ${trHtml("Effacer le mot de passe enregistré")}</label>`:''}
  <section class="smtp-test" aria-labelledby="smtp-test-title">
   <h3 id="smtp-test-title">${icon('mail')} ${trHtml("Tester l’envoi")}</h3>
   <p>${trHtml("Un seul message avec les réglages ci-dessus, sans les enregistrer ni activer les notifications.")}</p>
   <div><label>${trHtml("Adresse de test")}<input type="text" inputmode="email" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="254" data-smtp-recipient placeholder="vous@example.org"></label>
    <button type="button" data-smtp-test>${trHtml("Envoyer un e-mail de test")}</button></div>
   <p role="status" aria-live="polite" data-smtp-status></p>
  </section>`,async data=>{
  if(test.disabled)return false
  test.disabled=true
  let saved
  try{saved=await api('smtpSave',settings(data))}
  finally{test.disabled=false}
  $('[data-admin-page]')?.dispatchEvent(new CustomEvent('smtp-saved',{detail:saved.enabled}))
  notify(l10n("Paramètres SMTP enregistrés."))
 })
 const dialog=$('#dialog'), form=dialog.querySelector('form')
 const test=form.querySelector('[data-smtp-test]'), recipient=form.querySelector('[data-smtp-recipient]')
 const status=form.querySelector('[data-smtp-status]'), hint=form.querySelector('.smtp-hint')
 const updateHint=()=>{
  const port=Number(form.elements.port.value), security=form.elements.security.value
  const preferred=port===465&&security==='starttls'?l10n('TLS implicite'):port===587&&security==='smtps'?'STARTTLS':''
  hint.hidden=!preferred
  hint.textContent=preferred?l10n("Le port {port} utilise généralement « {mode} ». Vérifiez les réglages indiqués par votre hébergeur.").replace('{port}',port).replace('{mode}',preferred):''
 }
 updateHint()
 form.addEventListener('input',()=>{
  status.textContent=''
  recipient.removeAttribute('aria-invalid')
  form.querySelector('.warn').textContent=''
  updateHint()
 })
 recipient.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();test.click()}})
 dialog.addEventListener('close',()=>{recipient.value='';status.textContent=''},{once:true})
 test.onclick=async()=>{
  if(test.disabled || !form.reportValidity())return
  const address=recipient.value.trim()
  status.dataset.kind='error'
  if(!/^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+$/.test(address)){
   status.textContent=l10n("Indiquez une seule adresse de test valide.")
   recipient.setAttribute('aria-invalid','true')
   recipient.focus()
   return
  }
  const payload=settings(Object.fromEntries(new FormData(form)))
  const controls=[...form.querySelectorAll('input,select,button:not([data-act=close])')].filter(el=>!el.disabled)
  controls.forEach(el=>{el.disabled=true})
  form.querySelector('.warn').textContent=''
  status.dataset.kind='sending'
  status.textContent=l10n("Envoi du message de test en cours…")
  try{
   const result=await api('smtpTest',{...payload,recipient:address})
   if(!result.sent)throw new Error(l10n("Envoi non confirmé par le serveur SMTP."))
   status.dataset.kind='success'
   status.textContent=l10n("Message accepté par le serveur SMTP. Vérifiez votre boîte de réception et vos courriers indésirables.")
  }catch(err){
   status.dataset.kind='error'
   status.textContent=err.status?err.message:l10n("Envoi non confirmé. Vérifiez votre connexion et votre boîte de réception.")
  }finally{
   controls.forEach(el=>{el.disabled=false})
   if(dialog.open && form.isConnected)test.focus({preventScroll:true})
  }
 }
}

export const adminHandlers={transferExport:exportArchive,transferImport:importArchive,smtpSettings,...accountsHandlers,...mcpHandlers,...mcpReadHandlers}
