import {t as l10n, trHtml} from './i18n.js'
import {$,api,button,choices,date as formatDate,esc,icon,modal,money,notify,state as S} from './ui.js'

const maxExercises=5
const settingsButton=(label=l10n("Configurer le connecteur"),style='')=>button('mcpSettings',label,'admin',style)
const addDestination=(style='')=>button('mcpAddDestination',l10n("Ajouter une destination"),'add',style)
const demoLink=settings=>settings?.demoUrl
 ?`<a class="btn button-confirm" href="${esc(settings.demoUrl)}" target="_blank" rel="noopener">${trHtml("Essayer avec des données fictives")} ${icon('arrow')}</a>`:''
const demoNote=settings=>settings.sandbox
 ?`<div class="mcp-notice mcp-demo">${trHtml("Bac à sable · exercices fictifs")}</div>`:''
const chosenDestination=settings=>settings.destinations.find(({id})=>id===settings.destination)

function renderCard(card,settings){
 if(!card?.isConnected)return
 const destination=chosenDestination(settings)
 const ready=settings.enabled&&destination
 const caption=ready?l10n("Actif"):settings.destinations.length?l10n("Désactivé"):l10n("Aucune destination")
 const text=ready?destination.label:settings.destinations.length?l10n("Choisissez un service pour démarrer."):l10n("Le service MCP reste à configurer.")
 card.querySelector('[data-mcp-status]').textContent=caption
 card.dataset.mcpState=ready?'active':settings.destinations.length?'off':'missing'
 card.querySelector('[data-mcp-caption]').textContent=settings.sandbox?(l10n("Bac à sable ·")+" ")+text:text
 card.querySelector('[data-mcp-actions]').innerHTML=ready
  ?button('mcpAnalyze',l10n("Préparer une analyse"),'review','button-confirm')+settingsButton(l10n("Paramètres"))
  :settings.destinations.length?settingsButton(l10n("Configurer le connecteur"),'button-confirm')+demoLink(settings)
  :addDestination('button-confirm')+settingsButton(l10n("Voir la configuration"))+demoLink(settings)
}

export function mcpAdmin(){
 if(!S.data.user?.admin)return ''
 queueMicrotask(async()=>{
  const card=$('[data-mcp-admin]')
  if(!card||card.dataset.mcpLoaded)return
  card.dataset.mcpLoaded='1'
  try {renderCard(card,await api('mcpSettings'))}
  catch {if(card.isConnected)card.querySelector('[data-mcp-status]').textContent=l10n("État indisponible")}
 })
 return `<article data-mcp-admin class="mcp-card">
  <div class="mcp-card-title"><span class="mcp-card-icon">${icon('compare')}</span><div><h2>${trHtml("Connecteur MCP · Reclassement")}</h2>
   <p>${trHtml("Le portail interroge un service externe. Vérifiez ses propositions de reclassement avant de les appliquer aux brouillons.")}</p></div>
   <span class="mcp-state" data-mcp-status>${trHtml("Vérification…")}</span></div>
  <div class="mcp-card-tail"><small data-mcp-caption></small><div class="actions" data-mcp-actions>${settingsButton()}</div></div>
 </article>`
}

function showUnavailable(settings){
 modal(l10n("Configuration MCP"),`<div class="mcp-panel mcp-settings">
  <div class="mcp-notice mcp-missing"><strong>${trHtml("Aucune destination configurée")}</strong>
   <p>${trHtml("Ajoutez l’adresse de votre service MCP pour tester la connexion depuis cette page.")}</p></div>
  <div class="actions">${addDestination('button-confirm')}${settings.demoUrl?demoLink(settings):''}</div>
 </div>`)
}

async function mcpSettings(selected=null){
 if(!S.data.user?.admin)return
 const settings=await api('mcpSettings')
 renderCard($('[data-mcp-admin]'),settings)
 if(!settings.destinations.length)return showUnavailable(settings)
 const options=[['',l10n("Choisir une destination")],...settings.destinations.map(({id,label})=>[id,label])]
 modal(l10n("Configuration MCP"),`<div class="mcp-panel mcp-settings">
  ${demoNote(settings)}
  <label class="mcp-toggle"><input type="checkbox" name="enabled" ${settings.enabled?'checked':''}>
   <span><strong>${trHtml("Activer le connecteur")}</strong><small>${trHtml("Autorise l’administrateur à lancer des analyses.")}</small></span></label>
  <label class="mcp-destination">${trHtml("Destination du service")} <select name="destination">${choices(options,selected??settings.destination??'')}</select></label>
  <div class="actions mcp-destination-actions">
   <button type="button" data-mcp-test>${icon('checked')}${trHtml("Tester la connexion")}</button>
   <button type="button" data-mcp-edit>${icon('pencil')}${trHtml("Modifier")}</button>
   ${addDestination()}
  </div>
  <p class="mcp-secondary" data-mcp-address></p><p class="mcp-test-result" role="status" data-mcp-result></p>
 </div>`,async(data,form)=>{
  const saved=await api('mcpSave',{enabled:form.elements.enabled.checked,destination:data.destination||null,rev:settings.rev})
  renderCard($('[data-mcp-admin]'),saved)
  notify(l10n("Configuration du connecteur MCP enregistrée."))
 })
 const form=$('#dialog form')
 const test=form.querySelector('[data-mcp-test]')
 const edit=form.querySelector('[data-mcp-edit]')
 const result=form.querySelector('[data-mcp-result]')
 const address=form.querySelector('[data-mcp-address]')
 const destination=()=>settings.destinations.find(({id})=>id===form.elements.destination.value)
 const update=()=>{
  const active=destination()
  form.elements.destination.required=form.elements.enabled.checked
  test.disabled=!active
  edit.hidden=active?.rev==null
  address.textContent=active?.url||''
  result.textContent=''
  delete result.dataset.status
 }
 form.addEventListener('change',update)
 edit.onclick=()=>destinationEditor(settings,destination())
 test.onclick=async()=>{
  const active=destination()
  if(!active)return
  test.disabled=true
  delete result.dataset.status
  result.textContent=l10n("Test en cours…")
  try{
   await api('mcpDestinationTest',{destination:active.id})
   if(destination()?.id!==active.id)return
   result.dataset.status='success'
   result.textContent=l10n("Connexion réussie. L’outil de correction est disponible.")
  }catch(error){
   if(destination()?.id!==active.id)return
   result.dataset.status='error'
   result.textContent=error.message
  }finally{if(destination()?.id===active.id)test.disabled=false}
 }
 update()
}

function destinationEditor(settings,destination){
 modal(destination?l10n("Modifier la destination MCP"):l10n("Ajouter une destination MCP"),`<div class="mcp-panel mcp-settings">
  ${demoNote(settings)}
  <label>${trHtml("Nom du service")}<input name="label" value="${esc(destination?.label||'')}" maxlength="120" required placeholder="${trHtml("Service comptable")}"></label>
  <label>${trHtml("Adresse MCP")}<input type="url" name="url" value="${esc(destination?.url||settings.sandboxUrl||'')}" maxlength="512" required
   placeholder="https://mcp.example.org/mcp" spellcheck="false" autocomplete="off"></label>
  <label>${trHtml("Jeton d’accès")} <span class="mcp-secondary">${trHtml("facultatif")}</span>
   <input type="password" name="token" maxlength="2048" autocomplete="new-password" placeholder="${destination?.hasToken?l10n("Jeton déjà enregistré"):l10n("Jeton Bearer")}"></label>
  ${destination?.hasToken?`<label class="mcp-toggle"><input type="checkbox" name="removeToken"><span>${trHtml("Retirer le jeton enregistré")}</span></label>`:''}
  <p class="mcp-secondary">${trHtml("Le test vérifie l’outil disponible sans transmettre de données d’exercice.")}</p>
 </div>`,async(data,form)=>{
  const saved=await api('mcpDestinationSave',{label:data.label,url:data.url,token:data.token||'',
   removeToken:form.elements.removeToken?.checked===true,...(destination?{id:destination.id,rev:destination.rev}:{})})
  if(form.isConnected&&$('#dialog').open){
   await mcpSettings(saved.id)
   notify(l10n("Destination MCP enregistrée. Vous pouvez tester la connexion."))
  }
  return false
 },l10n("Enregistrer la destination"))
}

async function mcpAddDestination(){
 if(!S.data.user?.admin)return
 destinationEditor(await api('mcpSettings'))
}

function showPreview(preview,settings){
 if(!preview.token||!preview.proposals.length){
  modal(l10n("Aperçu des corrections MCP"),`<div class="mcp-panel">${demoNote(settings)}
   <div class="mcp-notice"><strong>${trHtml("Aucun reclassement proposé")}</strong><p>${trHtml("Les dépenses éligibles de cette sélection ne nécessitent aucune correction.")}</p></div>
   <div class="actions">${button('mcpAnalyze',l10n("Choisir d’autres exercices"),'year')}</div></div>`)
  return
 }
 const entries=preview.proposals.map(proposal=>{
  const {id,exercise,accountCode,date,reference,amountCents,before,after,reason}=proposal
  const details=[date&&formatDate(date),accountCode&&`${l10n("Compte")} ${accountCode}`,reference&&`${l10n("Réf.")} ${reference}`].filter(Boolean).join(' · ')
  return `<label class="mcp-choice mcp-proposal">
   <input type="checkbox" name="proposal" value="${esc(id)}" aria-label="${trHtml("Sélectionner la correction")} ${esc(reference||accountCode||exercise)}">
   <span class="mcp-proposal-content"><span class="mcp-proposal-head"><strong>${esc(exercise)}</strong><b>${esc(money(amountCents))}</b></span>
    ${details?`<small class="mcp-secondary">${esc(details)}</small>`:''}
    <span class="mcp-diff"><span><small>${trHtml("Poste actuel")}</small><span>${esc(before)}</span></span>
     <span class="mcp-arrow">${icon('arrow')}</span><span class="mcp-new-post"><small>${trHtml("Poste proposé")}</small><strong>${esc(after)}</strong></span></span>
    ${reason?`<small class="mcp-secondary">${esc(reason)}</small>`:''}</span>
  </label>`
 }).join('')
 const expires=Math.ceil(preview.expiresIn/60)
 modal(l10n("Aperçu des corrections MCP"),`<div class="mcp-panel" data-mcp-preview>
  ${demoNote(settings)}
  <p>${trHtml("Relisez les changements de poste.")}${expires>0?` ${l10n("Aperçu valable")} ${expires} min.`:''}</p>
  <fieldset class="mcp-list"><legend>${trHtml("Corrections proposées")}</legend>${entries}</fieldset>
  <p class="mcp-secondary mcp-count" data-mcp-count role="status"></p>
  <label class="mcp-toggle mcp-confirm"><input type="checkbox" name="confirm" required>
   <span>${trHtml("Je valide les corrections sélectionnées.")}</span></label>
 </div>`,async(_,form)=>{
  const ids=new FormData(form).getAll('proposal')
  if(!ids.length||!form.elements.confirm.checked)throw Error(l10n("Sélectionnez et confirmez les corrections à appliquer."))
  const result=await api('mcpApply',{token:preview.token,ids,confirm:true})
  const message=result.applied===1?l10n("Une correction appliquée au brouillon."):`${result.applied} ${l10n("corrections appliquées aux brouillons.")}`
  try {await S.load();notify(message)}
  catch {notify(message+(" "+l10n("Actualisez la page pour les consulter.")))}
 },l10n("Appliquer la sélection"))
 const form=$('#dialog form')
 const update=event=>{
  if(event?.target.name==='proposal')form.elements.confirm.checked=false
  const count=new FormData(form).getAll('proposal').length
  form.querySelector('[data-mcp-count]').textContent=count?`${count} ${count>1?l10n("corrections sélectionnées"):l10n("correction sélectionnée")}`:l10n("Aucune correction sélectionnée")
  form.querySelector('footer .primary').disabled=!count||!form.elements.confirm.checked
 }
 form.addEventListener('change',update)
 update()
}

async function mcpAnalyze(){
 if(!S.data.user?.admin)return
 const settings=await api('mcpSettings')
 if(!settings.destinations.length)return showUnavailable(settings)
 const destination=chosenDestination(settings)
 if(!settings.enabled||!destination)return mcpSettings()
 const drafts=settings.exercises.filter(({state})=>state==='Brouillon')
 if(!drafts.length){
  modal(l10n("Préparer une analyse MCP"),`<div class="mcp-panel">${demoNote(settings)}<p>${trHtml("Aucun exercice en brouillon à analyser.")}</p></div>`)
  return
 }
 const selection=drafts.map(({id,title})=>`<label class="mcp-choice">
  <input type="checkbox" name="exercise" value="${esc(id)}">
  <span><strong>${esc(id)}</strong>${title&&title!==id?`<small class="mcp-secondary">${esc(title)}</small>`:''}</span>
 </label>`).join('')
 modal(l10n("Préparer une analyse MCP"),`<div class="mcp-panel" data-mcp-selection>
  ${demoNote(settings)}
  <div class="mcp-notice"><strong>${esc(destination.label)}</strong>
   <p>${trHtml("Le service reçoit les périodes sélectionnées, les codes de comptes et de postes, des identifiants techniques et les budgets agrégés par poste.")}</p></div>
  <fieldset class="mcp-list"><legend>${trHtml("Exercices en brouillon")}</legend>${selection}</fieldset>
  <p class="mcp-secondary mcp-count" data-mcp-count role="status"></p>
 </div>`,async(_,form)=>{
  const exercises=new FormData(form).getAll('exercise')
  if(!exercises.length||exercises.length>maxExercises)throw Error(`${l10n("Sélectionnez de 1 à")} ${maxExercises} ${l10n("brouillons")}.`)
  const fields=form.querySelector('fieldset')
  fields.disabled=true
  const counter=form.querySelector('[data-mcp-count]')
  counter.textContent=l10n("Analyse en cours…")
  try{
   const preview=await api('mcpPreview',{exercises,rev:settings.rev})
   if(form.isConnected&&$('#dialog').open)showPreview(preview,settings)
  }finally{
   fields.disabled=false
   if(form.isConnected)update()
  }
  return false
 },l10n("Analyser la sélection"))
 const form=$('#dialog form')
 const update=()=>{
  const count=new FormData(form).getAll('exercise').length
  form.querySelector('[data-mcp-count]').textContent=count?`${count} ${l10n("sur")} ${maxExercises} ${l10n("sélectionnés")}`:l10n("Choisissez jusqu’à cinq exercices.")
  form.querySelector('footer .primary').disabled=count<1||count>maxExercises
 }
 form.addEventListener('change',update)
 update()
}

export const mcpHandlers={mcpSettings,mcpAnalyze,mcpAddDestination}
