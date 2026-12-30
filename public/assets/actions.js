import {unitLabel} from './i18n.js'
import {t as l10n, trHtml} from './i18n.js'
import {bannerArt} from './section-art.js'
import {state as S,rows,api,esc,button,choices,date,icon,notify,canEdit,url,modal,recordEnabled} from './ui.js'
import {taskLabels,taskProgress,taskBadges,taskFields,bindTaskFields,openTaskLabels,paintTaskLabels} from './task-labels.js'
import {taskFilePicker,bindTaskFiles} from './task-files.js'
import {taskBanner} from './task-card.js'

const lanes=['À faire','En cours','Terminé']
const priorities=['Haute','Normale','Basse']
const normalize=value=>value.normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase('fr')
const localDay=()=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Paris',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date())
const blank=()=>({text:'',owner:'',priority:'',due:'',label:''})
let filters=blank(),scope='',moving=false,tab='board'

function trashPanel(view){
 const items=view.actionTrash||[]
 if(!items.length||!canEdit())return ''
 const admin=S.data.user.admin
 return `<details class="task-trash"><summary>${icon('trash')} ${trHtml("Corbeille des actions (")}${items.length})</summary>
  ${admin?`<div><small>${trHtml("Exercice")} ${esc(view.exercise.id)} ${trHtml("· Seul un administrateur peut supprimer définitivement les actions.")}</small>
   ${button('emptyActions',l10n("Vider la corbeille"),'trash','button-danger')}</div>`:''}
  ${items.map(item=>`<div><div><b>${esc(item.title)}</b><small>${trHtml(item.status)} ${trHtml("· Supprimée le")} ${date(item.changed)}</small></div>
   <div class="actions">${button('restoreAction:'+item.id,l10n("Restaurer"),'history')}
    ${admin?button('purgeAction:'+item.id,l10n("Supprimer définitivement"),'trash','button-danger'):''}</div></div>`).join('')}</details>`
}

export function purgeActions(id){
 if(!S.data.user.admin||!canEdit())return
 const {exercise,actionTrash}=S.data.view
 const all=id===undefined
 const selected=(actionTrash||[]).filter(row=>all||row.id===id)
 const count=selected.length
 if(!count)return
 const comments=selected.reduce((sum,row)=>sum+row.comments,0)
 const year=exercise.id
 const caption=all?l10n("Vider la corbeille des actions ?"):l10n("Supprimer définitivement cette action ?")
 const confirm=all?`<label>${trHtml("Recopiez")} ${esc(year)} ${trHtml("pour confirmer")}<input name="identifier" required autocomplete="off" pattern="${esc(year)}"></label>`:
  `<label><input type="checkbox" name="ack" required>${trHtml("Je confirme la suppression définitive.")}</label>`
 modal(caption,`<p><b>${trHtml("Exercice")} ${esc(year)}</b> · ${count} ${esc(unitLabel(count,'action'))} ${trHtml("et")} ${comments} ${esc(unitLabel(comments,'commentaire'))}</p>
   <ul class="task-purge-list">${selected.map(r=>`<li>${esc(r.title)}</li>`).join('')}</ul>
   <p class="warn">${trHtml("Cette opération est irréversible. L’historique ne permettra plus de restaurer ces contenus.")}</p>
   <p>${trHtml("Les documents liés, les actions actives et les autres exercices seront conservés.")}</p>${confirm}`,async data=>{
    if(S.id!==year)throw Error(l10n("L’exercice a changé. Rouvrez la corbeille."))
    const selection=all?{mode:'all',identifier:data.identifier}:{mode:'one',id,rev:selected[0].rev}
    await api('actionPurge',{...selection,confirm:true,count,destination:year,exerciseRev:exercise.rev})
    await S.load()
    const panel=document.querySelector('.task-trash')
    if(panel)panel.open=true
    notify(all?(l10n("Corbeille des actions vidée pour")+" ")+year+'.':l10n("Action supprimée définitivement."))
   },all?l10n("Vider définitivement"):l10n("Supprimer définitivement"))
 document.querySelector('#dialog footer .primary').classList.replace('button-confirm','button-danger')
}

function actionWarning(row,restore=false){
 const count=rows('comment').filter(c=>c.data.action===row.id).length
 return `<p><b>${esc(row.data?.title||row.title)}</b> · ${esc(S.id)}</p><p>${restore?
  l10n("L’action retrouvera sa colonne et ses commentaires."):
  `${count?l10n("L’action et ses commentaires seront placés"):l10n("L’action sera placée")} ${l10n("dans la corbeille de cet exercice. Les rappels seront arrêtés et les documents conservés.")}`}</p>`
}

async function moveToTrash(row,exercise,restore){
 if(!canEdit()||exercise.id!==S.id)throw Error(l10n("Rouvrez le tableau dans le bon exercice."))
 await api(restore?'actionRestore':'actionTrash',{id:row.id,rev:row.rev,exerciseRev:exercise.rev,destination:exercise.id,confirm:true})
 filters=blank()
 await S.load()
 notify(restore?l10n("Action restaurée."):l10n("Action déplacée dans la corbeille."))
}

export function confirmAction(id,restore=false){
 if(!canEdit())return
 const {view}=S.data
 const row=(restore?view.actionTrash:rows('action'))?.find(r=>r.id===id)
 if(!row)return
 modal(restore?l10n("Restaurer cette action ?"):l10n("Supprimer cette action ?"),actionWarning(row,restore),
  ()=>moveToTrash(row,view.exercise,restore),restore?l10n("Restaurer"):l10n("Mettre à la corbeille"))
 if(!restore)document.querySelector('#dialog footer .primary').classList.replace('button-confirm','button-danger')
}

export function bindActionForm(dialog,row){
 bindTaskFields(dialog,rows('action'))
 bindTaskFiles(dialog)
 dialog.querySelector('[name=owner]').setAttribute('list','task-owners')
 dialog.querySelector('[name=owner]').placeholder=l10n("À attribuer")
 dialog.querySelector('[name=title]').focus()
 if(!row||!canEdit())return
 const {exercise}=S.data.view
 const footer=dialog.querySelector('footer')
 footer.insertAdjacentHTML('afterbegin','<button type="button" class="button-danger task-remove">'+icon('trash')+`${trHtml("Supprimer")}</button>`)
 const remove=footer.querySelector('.task-remove')
 const form=dialog.querySelector('form')
 const title=dialog.querySelector('#modalTitle')
 remove.onclick=()=>{
  const previous=title.textContent
  title.textContent=l10n("Supprimer cette action ?")
  form.hidden=true
  form.insertAdjacentHTML('afterend',`<section class="task-delete">${actionWarning(row)}
    <p role="alert" class="warn"></p><footer><button type="button">${trHtml("Annuler")}</button><button type="button" class="button-danger">${trHtml("Mettre à la corbeille")}</button></footer></section>`)
  const panel=form.nextElementSibling
  const [cancel,confirm]=panel.querySelectorAll('button')
  cancel.focus()
  cancel.onclick=()=>{panel.remove();form.hidden=false;title.textContent=previous;remove.focus()}
  confirm.onclick=async()=>{
   cancel.disabled=confirm.disabled=true
   try{await moveToTrash(row,exercise,false);if(panel.isConnected)dialog.close()}
   catch(error){panel.querySelector('.warn').textContent=error.message}
   finally{cancel.disabled=confirm.disabled=false}
  }
 }
}

export function actionForm(input,data) {
 const owners=[...new Set(rows('action').map(r=>r.data.owner).filter(Boolean))].sort()
 const attachments=[['question',l10n("une question")],['contract',l10n("un contrat")],['work',l10n("un chantier")]].filter(([key])=>recordEnabled(key))
 const hasLinks=attachments.some(([key])=>data[key])||data.document||data.references?.length
 return `<section class="task-form">
  <div class="task-stamp">${icon('year')}${trHtml("Exercice")} ${esc(S.id)} <span>${trHtml("Conseil syndical")}</span></div>
  ${S.data.view.actionBoardLive?`<p class="notice">${trHtml("Ce tableau est public et se met à jour automatiquement. Le titre, les étiquettes, la description et le statut seront visibles sur le site internet. Réservez les informations internes aux commentaires.")}</p>`:''}
  ${S.data.view.actionDashboardLive?`<p class="notice">${trHtml("Le bilan public affiche les indicateurs et les noms des étiquettes. Gardez les informations personnelles hors des étiquettes.")}</p>`:''}
  ${input('title',l10n("Action à réaliser"))}
  <div class="task-grid">${input('owner')}${input('due')}${input('priority')}${input('status')}</div>
  <div class="task-pin-option">${input('pinned')}</div>
  <datalist id="task-owners">${choices(owners)}</datalist>
  ${taskFields(data,rows('action'))}
  ${taskFilePicker()}
  <details ${hasLinks?'open':''}><summary>${trHtml("Associer")} ${attachments.map(([,label])=>label).join(', ')} ${trHtml("ou un PDF")}</summary>
   <div class="task-grid">${attachments.map(([key])=>input(key)).join('')}${input('document','Document')}</div>
   <div id="refs"></div><button type="button" id="addRef">${icon('add')}${trHtml("Ajouter une page PDF")}</button>
  </details>
 </section>`
}

function resources(d,links){
 const result=[]
 for(const [kind,label] of [['question',l10n("Question")],['contract',l10n("Contrat")],['work',l10n("Chantier")]]){
  if(recordEnabled(kind)&&d[kind])result.push(`<div><b>${esc(label)}</b> · ${esc(links[kind].get(d[kind])||l10n("Fiche indisponible"))}</div>`)
 }
 const pdf=(id,version,page)=>{
  const file=links.document.get(id)
  if(!file)return
  const href=url('pdf',{file:id,version:version||file.file})+(page?'#page='+page:'')
  result.push(`<a href="${esc(href)}" target="_blank" rel="noopener">${icon('document')}${esc(file.title)}${page?' · p. '+esc(page):''} ↗</a>`)
 }
 if(d.document)pdf(d.document)
 for(const ref of d.references||[])pdf(ref.document,ref.file,ref.page)
 return result.length?`<details class="task-links"><summary>${result.length} ${result.length>1?trHtml("éléments liés"):trHtml("élément lié")}</summary>${result.join('')}</details>`:''
}

function taskCard(row,links,today,editable,column){
 const {id,data:d}=row
 const done=column===2
 const due=done||!d.due?'':d.due<today?'late':d.due===today?'today':''
 const names=(d.owner||'').split(/\s+/)
 const initials=d.owner?(names[0][0]+(names.length>1?names.at(-1)[0]:'')).toLocaleUpperCase('fr'):'?'
 const comments=links.comments.get(id)||0
 const controls=editable?`<label class="task-move">${trHtml("Déplacer")} ${icon('arrow')}
  <select aria-label="${trHtml("Déplacer")} ${esc(d.title)}" data-move>${choices(lanes.map(x=>[x,l10n(x)]),d.status)}</select></label>`:''
 const pinText=d.pinned?l10n("Désépingler"):l10n("Épingler en haut de la colonne")
 const pinButton=`<button type="button" class="task-pin" data-pin aria-pressed="${!!d.pinned}" title="${pinText}" aria-label="${pinText} · ${esc(d.title)}">${icon('pin')}</button>`
 return `<article class="task-card" data-task="${esc(id)}" data-pinned="${!!d.pinned}" ${editable?'draggable="true"':''} aria-label="${esc(d.title)}">
  ${taskBanner(esc(d.title),column)}
  <div class="task-head">
   <span class="task-priority" data-level="${priorities.indexOf(d.priority)}">${icon('flag')}${trHtml(d.priority)}</span>
   ${editable?`<div class="task-tools">${pinButton}<button class="task-edit" type="button" data-act="form:action:${esc(id)}" aria-label="${trHtml("Modifier")} ${esc(d.title)}" title="${trHtml("Modifier")}">${icon('pencil')}</button>
    <button class="task-edit task-discard" type="button" data-act="trashAction:${esc(id)}" aria-label="${trHtml("Supprimer")} ${esc(d.title)}" title="${trHtml("Supprimer")}">${icon('trash')}</button></div>`:d.pinned?`<span class="task-pin-note">${icon('pin')}${trHtml("Épinglée")}</span>`:''}
  </div>
  ${taskBadges(d)}
  ${d.description?`<details class="task-desc"><summary>${trHtml("Description")}</summary><p>${esc(d.description)}</p></details>`:''}
  <div class="task-owner"><span aria-hidden="true">${esc(initials)}</span>${esc(d.owner)||l10n("Non attribuée")}</div>
  <div class="task-date" data-due="${due}">${icon('year')}${d.due?(due==='late'?(l10n("En retard ·")+" "):due==='today'?(l10n("Aujourd’hui ·")+" "):(l10n("Échéance ·")+" "))+date(d.due):l10n("Date à définir")}</div>
  ${resources(d,links)}
  ${editable||comments?`<div class="task-foot">
   <details class="task-comments"><summary>${icon('chat')}${comments?comments+' '+esc(unitLabel(comments,'commentaire')):l10n("Commenter")}</summary>
    <div>${S.extraRecord('action',row)}</div>
   </details>${controls}
  </div>`:''}
 </article>`
}

function lane(index,entries,links,today,editable){
 const title=trHtml(lanes[index])
 const instructions=[l10n("Ajoutez une action et précisez son échéance quand elle est connue."),l10n("Déplacez ici les actions qui ont démarré."),l10n("Les actions terminées restent consultables ici.")]
 const tasks=entries.filter(r=>r.data.status===lanes[index])
 const open=index<2
 tasks.sort((a,b)=>Number(!!b.data.pinned)-Number(!!a.data.pinned)||(open?
   Number(!a.data.due)-Number(!b.data.due)||(a.data.due||'').localeCompare(b.data.due||'')||priorities.indexOf(a.data.priority)-priorities.indexOf(b.data.priority):
   (b.changed||'').localeCompare(a.changed||'')))
 return `<section class="task-lane" data-lane="${index}" aria-label="${title}">
   <div class="lane-head"><span class="lane-dot" aria-hidden="true"></span>
    <h2>${title}</h2><b data-count>${tasks.length}</b>
    ${editable?`<button type="button" data-add-task="${index}" aria-label="${trHtml("Ajouter une action ·")} ${title}" title="${trHtml("Ajouter dans «")} ${title} »">${icon('add')}</button>`:''}
   </div>
   <div class="lane-cards">${tasks.map(row=>taskCard(row,links,today,editable,index)).join('')}</div>
   <div class="lane-empty" ${tasks.length?'hidden':''}>
    ${icon(['review','clock','checked'][index])}
    <b>${[l10n("Rien à faire"),l10n("Aucune action en cours"),l10n("Aucune action terminée")][index]}</b>
    ${editable?`<span>${instructions[index]}</span>`:''}
   </div>
   <p class="lane-none" hidden>${trHtml("Aucune action pour ces filtres.")}</p>
 </section>`
}

export function actionBoard(){
 const {view,user}=S.data
 const year=view.exercise.id
 const key=user.id+'-'+year
 if(key!==scope){scope=key;filters=blank();tab='board'}
 const editable=canEdit()
 const today=localDay()
 const entries=rows('action')
 const total=entries.length
 const shared=view.actionSharePermanent||view.actionShareUntil
 const active=entries.filter(r=>r.data.status!==lanes[2])
 const open=active.length,done=total-open,late=active.filter(r=>r.data.due&&r.data.due<today).length
 const percent=total?Math.round(done*100/total):0
 const owners=[...new Set(entries.map(r=>r.data.owner||l10n("Non attribuée")))].sort((a,b)=>a.localeCompare(b,'fr'))
 if(!owners.includes(filters.owner))filters.owner=''
 const labels=[...new Map(entries.flatMap(r=>taskLabels(r.data)).map(l=>[l.toLocaleLowerCase('fr'),l])).values()].sort((a,b)=>a.localeCompare(b,'fr'))
 if(!labels.includes(filters.label))filters.label=''
 const admin=user.admin?`<details class="task-year-options"><summary>${trHtml("Gérer l’exercice")}</summary><div>
  ${total?button('taskCarry',l10n("Reporter les actions"),'arrow'):''}
  ${['Brouillon','Publié'].includes(view.exercise.state)?button('transition:Archivé',l10n("Archiver l’exercice"),'history'):''}
  <a href="#year">${trHtml("Voir les exercices")}</a>
 </div></details>`:''
 const links={document:new Map(rows('document').map(r=>[r.id,r.data])),comments:new Map()}
 for(const kind of ['question','work','contract'])links[kind]=new Map(rows(kind).map(r=>[r.id,r.data.title]))
 for(const q of view.initial.items||[])links.question.set(q.id,q.title)
 for(const {data:c} of rows('comment'))if(c.action)links.comments.set(c.action,1+(links.comments.get(c.action)||0))
 const select=(name,label,all,options)=>`<label>${label}<select name="${name}">${choices([['',all],...options],filters[name])}</select></label>`
 queueMicrotask(()=>{
  const root=document.querySelector('[data-kanban]')
  if(root&&S.page==='action'&&S.data.view===view)mountBoard(root,entries,view,today,editable)
 })
 return `<section class="task-board" data-kanban aria-label="${trHtml("Tableau des actions")}">
  <div class="task-overview illustrated-band">
   <div class="task-heading"><span>${trHtml("Conseil syndical ·")} ${esc(year)}</span>
    <h2>${!total?l10n("Planifier les premières actions"):!open?l10n("Toutes les actions sont terminées"):open+' '+unitLabel(open,'action')+(" "+l10n("à suivre"))}</h2>
    ${late?`<span class="task-alert">${icon('clock')}${late} ${trHtml("en retard")}</span>`:''}
    ${editable?`<div class="actions">${button('form:action',l10n("Ajouter une action"),'add','task-add')}</div>`:`<div>${trHtml("Consultation uniquement")}</div>`}
   </div>
   <div class="task-progress">
    <div><span>${total?done+(' '+l10n('sur')+' ')+total+(' '+unitLabel(done,'terminée')):l10n("Avancement")}</span><b>${percent} %</b></div>
    <progress max="100" value="${percent}" aria-label="${trHtml("Actions terminées")}"></progress>
   </div>
   ${bannerArt('action')}
  </div>
  <div class="task-toolbar">
   <div class="task-switch" role="group" aria-label="${trHtml("Affichage des actions")}">
    <button type="button" data-task-tab="board" aria-pressed="${tab==='board'}">${icon('home')}${trHtml("Tableau")}</button>
    <button type="button" data-task-tab="report" aria-pressed="${tab==='report'}">${icon('compare')}${trHtml("Bilan annuel")}</button>
   </div>
   <div class="task-tools-year">
    ${editable?`<button type="button" data-manage-labels aria-label="${trHtml("Gérer les étiquettes")}" title="${trHtml("Gérer les étiquettes")}">${icon('tag')}${trHtml("Étiquettes")}</button>`:''}
    ${user.edit?button('export:tasksPdf',l10n("Rapport"),'export'):''}
    ${user.admin&&view.exercise.state!=='Archivé'?button('taskShares',shared?l10n("Partage actif"):l10n("Partager"),'share',shared?'button-warm':''):''}${admin}</div>
  </div>
  <div data-task-stats hidden></div>
  ${view.actionBoardLive?`<p class="notice">${trHtml("Tableau public · Les titres, étiquettes, descriptions et statuts sont mis à jour automatiquement sur le site internet.")}</p>`:''}
  ${view.actionDashboardLive?`<p class="notice">${trHtml("Bilan public · Le site actualise les indicateurs et la répartition par étiquette sans afficher les fiches des tâches.")}</p>`:''}
  <div data-task-area>
  ${total?`<button type="button" class="task-toggle" aria-expanded="false" aria-controls="task-filters">${trHtml("Filtrer les actions")}</button>
  <form class="task-filters" id="task-filters" aria-label="${trHtml("Filtrer les actions")}">
   <label>${trHtml("Rechercher")}<input type="search" name="text" placeholder="${trHtml("Action, équipe, étiquette…")}" value="${esc(filters.text)}"></label>
   ${select('owner',l10n("Responsable"),l10n("Tous"),owners)}
   ${labels.length?select('label',l10n("Étiquette"),l10n("Toutes"),labels):''}
   ${select('priority',l10n("Priorité"),l10n("Toutes"),priorities.map(x=>[x,l10n(x)]))}
   ${select('due',l10n("Suivi"),l10n("Toutes les actions"),[['open',l10n("Ouvertes")],['done',l10n("Terminées")],['undated',l10n("Sans échéance")],['late',l10n("En retard")],['today',l10n("Aujourd’hui")],['week',l10n('D’ici 7 jours')]])}
   <button type="reset">${trHtml("Réinitialiser")}</button>
  </form>`:''}
  ${trashPanel(view)}
  <div class="task-hint"><span role="status" data-shown></span>${editable&&total?`<small>${trHtml("Glissez les cartes entre les colonnes ou utilisez « Déplacer ».")}</small>`:''}</div>
  <div class="task-lanes" data-list="action">${lanes.map((_,i)=>lane(i,entries,links,today,editable)).join('')}</div>
  </div>
 </section>`
}

function mountBoard(root,entries,view,today,editable){
 paintTaskLabels(root)
 const columns=[...root.querySelectorAll('[data-lane]')]
 const byId=new Map(entries.map(r=>[r.id,r]))
 const form=root.querySelector('form')
 const week=new Date(Date.parse(today)+7*86400000).toISOString().slice(0,10)
 function applyFilters(){
  const text=normalize(filters.text.trim())
  let visible=0
  const filtered=Object.values(filters).some(Boolean)
  for(const column of columns){
   let count=0
   for(const card of column.querySelectorAll('[data-task]')){
    const d=byId.get(card.dataset.task).data
    const due=filters.due
    const matchDue=!due||(due==='undated'?!d.due:due==='done'?d.status===lanes[2]:d.status!==lanes[2]&&
     (due==='open'||d.due&&(due==='late'?d.due<today:due==='today'?d.due===today:d.due>=today&&d.due<=week)))
    card.hidden=!matchDue||!!filters.owner&&(d.owner||l10n("Non attribuée"))!==filters.owner||!!filters.priority&&d.priority!==filters.priority||
     !!filters.label&&!taskLabels(d).some(l=>l.toLocaleLowerCase('fr')===filters.label.toLocaleLowerCase('fr'))||
     !normalize([d.title,d.owner,d.labels,d.description,d.checklist].join(' ')).includes(text)
    if(!card.hidden)count++
   }
   visible+=count
   column.querySelector('[data-count]').textContent=count
   column.querySelector('.lane-none').hidden=!filtered||count>0
   column.querySelector('.lane-empty').hidden=filtered||count>0
  }
  root.querySelector('[data-shown]').textContent=entries.length?visible+(filtered?(' '+l10n('sur')+' ')+entries.length:'')+' '+unitLabel(filtered?entries.length:visible,'action'):''
 }
 if(form){
  const toggle=root.querySelector('.task-toggle')
  toggle.onclick=()=>toggle.setAttribute('aria-expanded',toggle.getAttribute('aria-expanded')!=='true')
  if(Object.values(filters).some(Boolean))toggle.setAttribute('aria-expanded','true')
  form.onsubmit=e=>e.preventDefault()
  form.oninput=()=>{filters={...blank(),...Object.fromEntries(new FormData(form))};applyFilters()}
  form.onreset=e=>{
   e.preventDefault()
   filters=blank()
   for(const name of Object.keys(filters))if(form.elements[name])form.elements[name].value=''
   applyFilters()
  }
 }
 applyFilters()
 const area=root.querySelector('[data-task-area]'),stats=root.querySelector('[data-task-stats]')
 async function switchTab(next){
  tab=next
  for(const button of root.querySelectorAll('[data-task-tab]'))button.setAttribute('aria-pressed',String(button.dataset.taskTab===tab))
  area.hidden=tab!=='board'
  stats.hidden=!area.hidden
  if(tab==='report'&&!stats.childElementCount){
   stats.textContent=l10n("Préparation du bilan…")
   try{
    const {taskDashboard}=await import('./task-dashboard.js')
    if(root.isConnected){
     stats.innerHTML=taskDashboard({actions:entries,exercise:view.exercise,today,labels:taskLabels,progress:taskProgress})
     paintTaskLabels(stats)
    }
   }catch{stats.textContent=l10n("Impossible de charger le bilan. Actualisez la page.")}
  }
 }
 root.querySelectorAll('[data-task-tab]').forEach(b=>b.onclick=()=>switchTab(b.dataset.taskTab))
 stats.onclick=e=>{
  const el=e.target.closest('[data-task-owner],[data-task-label],[data-task-filter],[data-task-jump]')
  if(!el||!form)return
  const {taskOwner,taskLabel,taskFilter,taskJump}=el.dataset
  filters={...blank(),owner:taskOwner||'',label:taskLabel||'',due:taskFilter||''}
  for(const name of Object.keys(filters))if(form.elements[name])form.elements[name].value=filters[name]
  root.querySelector('.task-toggle').setAttribute('aria-expanded',String(!taskJump))
  applyFilters()
  switchTab('board')
  const card=taskJump&&[...area.querySelectorAll('[data-task]')].find(el=>el.dataset.task===taskJump)
  const dest=card||root.querySelector('[data-shown]')
  dest.tabIndex=-1
  dest.focus({preventScroll:true})
  dest.scrollIntoView({block:'center'})
 }
 switchTab(tab)
 if(!editable)return
 const valid=()=>!moving&&!S.locked&&S.id===view.exercise.id&&view===S.data.view&&canEdit()
 async function changeCard(id,patch,message,focus){
  const row=byId.get(id)
  if(!valid()||!row)return
  moving=true
  root.setAttribute('aria-busy','true')
  root.inert=true
  try{
   await api('record',{kind:'action',id,rev:row.rev,data:{...row.data,...patch}})
   if(S.id!==view.exercise.id)return
   await S.load()
   const card=[...document.querySelectorAll('[data-task]')].find(el=>el.dataset.task===id)
   if(card&&!card.hidden){
    card.querySelector(focus)?.focus({preventScroll:true})
    if(focus==='[data-pin]')card.scrollIntoView({block:'nearest'})
   }
   notify(message+(card?.hidden?(" "+l10n("Elle est masquée par vos filtres.")):''))
  }catch(error){
   if(error.status===409&&S.id===view.exercise.id){
    await S.load().catch(()=>{})
    notify(l10n("Cette action a été modifiée entre-temps. Vérifiez la carte avant de réessayer."))
   }else notify(error.message)
  }finally{root.inert=false;root.removeAttribute('aria-busy');moving=false}
 }
 function move(id,status){
  if(lanes.includes(status)&&byId.get(id)?.data.status!==status)
   return changeCard(id,{status},`${l10n("Action déplacée vers «")} ${status} ».`,'[data-move]')
 }
 root.onchange=e=>{
  if(!e.target.matches('[data-move]'))return
  const id=e.target.closest('[data-task]').dataset.task
  const status=e.target.value
  e.target.value=byId.get(id).data.status
  move(id,status)
 }
 root.onclick=e=>{
  if(e.target.closest('[data-manage-labels]')&&valid())return openTaskLabels()
  const pin=e.target.closest('[data-pin]')
  if(pin&&valid()){
   const id=pin.closest('[data-task]').dataset.task
   const pinned=!byId.get(id).data.pinned
   return changeCard(id,{pinned},pinned?l10n("Action épinglée en haut de la colonne."):l10n("Action désépinglée."),'[data-pin]')
  }
  const add=e.target.closest('[data-add-task]')
  if(add&&valid())S.handlers.form('action',undefined,{status:lanes[Number(add.dataset.addTask)]})
 }
 let held
 function clear(){
  held?.classList.remove('dragging')
  held=null
  for(const column of columns)column.classList.remove('receiving')
 }
 root.ondragstart=e=>{
  const card=e.target.closest('[data-task]')
  if(!valid()||!card||e.target.closest('a,button,select,summary')){e.preventDefault();return}
  held=card
  e.dataTransfer.effectAllowed='move'
  e.dataTransfer.setData('text/plain',card.dataset.task)
  card.classList.add('dragging')
 }
 root.ondragend=clear
 for(const column of columns){
  column.ondragover=e=>{
   if(!held||column.contains(held))return
   e.preventDefault()
   e.dataTransfer.dropEffect='move'
   column.classList.add('receiving')
  }
  column.ondragleave=e=>{if(!column.contains(e.relatedTarget))column.classList.remove('receiving')}
  column.ondrop=e=>{
   if(!held)return
   e.preventDefault()
   const id=held.dataset.task
   clear()
   move(id,lanes[Number(column.dataset.lane)])
  }
 }
}
