import {unitLabel} from './i18n.js'
import {t as l10n, trHtml} from './i18n.js'
import {bannerArt} from './section-art.js'
import {state as S,rows,enabled,canEdit,esc,icon,date,button,choices,modal} from './ui.js'
import {taskSummary} from './task-dashboard.js'
import {taskBadges,taskLabels,paintTaskLabels} from './task-labels.js'

const states={question:['À traiter','En cours',"Traité"],action:['À faire','En cours','Terminé']}
const normalize=text=>text.normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase('fr')
const blank=()=>({current:null,search:'',category:'',status:'',all:false})
let agenda={}
const navButton=(step,label)=>`<button type="button" class="meeting-step" data-step="${step}" aria-label="${label}">${icon('arrow')}</button>`

export function meetingPage(topics,dossier){
 const tasks=enabled('action')?rows('action'):[]
 const scope=S.data.user.id+'-'+S.id
 if(agenda.scope!==scope)agenda={scope,mode:!topics.length&&tasks.length?'action':'question',question:blank(),action:blank()}
 if(!enabled('action'))agenda.mode='question'
 return `<section class="analysis-page meeting-page" aria-label="${trHtml("Ordre du jour")}">
  <div class="meeting-hero illustrated-band">
   <div>
    <small>${trHtml("Conseil syndical ·")} ${esc(S.id)}</small><h2 data-meeting-title></h2>
    <div class="actions">
     <button type="button" data-present>${icon('meeting')} ${trHtml("Projeter")}</button>
     ${button('export:minutes',l10n("Compte rendu"),'export','button-warm')}
    </div>
   </div>
   <div class="meeting-progress"></div>
   ${bannerArt('meeting')}
  </div>
  <div class="meeting-modes">
   <div role="group" aria-label="${trHtml("Contenu de la réunion")}">
    <button type="button" data-mode="question">${icon('chat')} ${trHtml("Questions")} <b>${topics.length}</b></button>
    ${enabled('action')?`<button type="button" data-mode="action">${icon('kanban')} ${trHtml("Actions")} <b>${tasks.length}</b></button>`:''}
   </div>
   <div class="meeting-tools">
    <button type="button" id="meeting-all"></button>
    ${canEdit()?button('form:question',l10n("Nouvelle question"),'add','button-confirm'):''}
   </div>
  </div>
  <div class="meeting-layout">
   <div class="meeting-rail">
    <div class="meeting-filters">
     <div><strong>${trHtml("Ordre du jour")}</strong><span id="count" role="status"></span></div>
     <label>${icon('search')}<input type="search" aria-label="${trHtml("Rechercher dans l’ordre du jour")}" placeholder="${trHtml("Rechercher")}"></label>
     <select data-group-filter></select><select data-state-filter aria-label="${trHtml("Statut")}"></select>
     <button type="button" class="meeting-urgent" hidden></button>
    </div>
    <div class="meeting-index" role="group" aria-label="${trHtml("Choisir un sujet")}"></div>
   </div>
   <div class="meeting-stage">
    <div class="meeting-navigation">
     ${navButton(-1,l10n("Question précédente"))}
     <span id="meeting-position" aria-live="polite"></span>
     <select id="jump" aria-label="${trHtml("Aller au sujet")}"></select>
     ${navButton(1,l10n("Question suivante"))}
    </div>
    <div class="analysis-list"></div>
    <div class="meeting-empty" hidden></div>
   </div>
  </div>
  ${dossier}
 </section>`
}

function actionCard(item,questions,evidence){
 const d=item.data
 const q=questions.find(q=>q.id===d.question)
 return `<article class="meeting-action">
  <div class="analysis-chips">
   <span class="analysis-chip analysis-status" data-tone="${item.tone}">${trHtml(item.status)}</span>
   ${d.priority?`<span class="analysis-chip meeting-priority" data-high="${d.priority==='Haute'}">${icon('flag')} ${trHtml("Priorité")} ${esc(l10n(d.priority).toLocaleLowerCase())}</span>`:''}
   ${d.pinned?icon('pin'):''}
  </div>
  <h2>${esc(d.title)}</h2>
  ${taskBadges(d)}
  ${d.description?`<p class="meeting-description">${esc(d.description)}</p>`:''}
  <dl>
   <div><dt>${trHtml("Responsable")}</dt><dd>${esc(d.owner)||l10n("À attribuer")}</dd></div>
   <div data-late="${item.late}"><dt>${trHtml("Échéance")}</dt><dd>${d.due?date(d.due):l10n("À définir")}${item.late?(" "+l10n("· En retard")):''}</dd></div>
  </dl>
  ${q?`<button class="meeting-related" type="button" data-related="${esc(q.id)}">${icon('chat')} ${trHtml("Question liée ·")} ${esc(q.title)} ${icon('arrow')}</button>`:''}
  ${evidence(d)}
  <div class="analysis-actions"><a href="#action">${trHtml("Ouvrir le Kanban")}</a>
   ${canEdit()?button('comment:action:'+item.id,l10n("Commenter"),'chat')+button('form:action:'+item.id,l10n("Modifier l’action"),'pencil','button-confirm'):''}
  </div>
 </article>`
}

// Construire uniquement la diapositive visible. Les pièces, responsables, étapes et notes restent hors projection.
function project(items,start,isTask,onStep){
 let index=start
 modal((l10n("Projection ·")+" ")+S.id,`<div class="meeting-project">
  <progress aria-label="${trHtml("Position dans la présentation")}" max="${items.length}"></progress>
  <div class="meeting-slide" aria-live="polite" tabindex="0"></div>
  <div class="meeting-slide-nav">
   ${navButton(-1,l10n("Sujet précédent"))} <strong></strong> ${navButton(1,l10n("Sujet suivant"))}
  </div>
  <p>${trHtml("Flèches ← et → pour naviguer · Échap pour quitter")}</p>
 </div>`)
 const dialog=document.getElementById('dialog')
 const box=dialog.querySelector('.meeting-project')
 function draw(){
  const {status,data:d}=items[index]
  box.querySelector('.meeting-slide').innerHTML=`<div><small>${esc(isTask?l10n("Action"):d.category||l10n("Question"))} · ${trHtml(status)}</small>
   <h2>${esc(d.title)}</h2>
   ${isTask?(d.description?`<p>${esc(d.description)}</p>`:'')+taskBadges({labels:d.labels})+(d.due?`<strong>${trHtml("Échéance du")} ${date(d.due)}</strong>`:'')
    :`${d.finding?`<p>${esc(d.finding)}</p>`:''}${d.question?`<blockquote>${esc(d.question)}</blockquote>`:''}`}
  </div>`
  paintTaskLabels(box)
  box.querySelector('progress').value=index+1
  box.querySelector('.meeting-slide-nav strong').textContent=(index+1)+(' '+l10n('sur')+' ')+items.length
  box.querySelector('[data-step="-1"]').disabled=index===0
  box.querySelector('[data-step="1"]').disabled=index===items.length-1
  box.querySelector('.meeting-slide').scrollTop=0
 }
 const step=delta=>{
  if(index+delta<0||index+delta>=items.length)return
  index+=delta
  draw()
  onStep(index)
 }
 const keys=e=>{
  if(!dialog.open||!box.isConnected||e.altKey||e.ctrlKey||e.metaKey||!['ArrowLeft','ArrowRight'].includes(e.key))return
  e.preventDefault()
  step(e.key==='ArrowRight'?1:-1)
 }
 box.onclick=e=>{
  const b=e.target.closest('[data-step]')
  if(b&&!b.disabled)step(Number(b.dataset.step))
 }
 document.addEventListener('keydown',keys)
 dialog.addEventListener('close',()=>document.removeEventListener('keydown',keys),{once:true})
 draw()
}

export function mountMeeting(root,{questions,statusOf,reviewText,questionCard,evidence}){
 const find=s=>root.querySelector(s)
 const tasks=enabled('action')?rows('action'):[]
 const today=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Paris'}).format(new Date())
 const {priorities}=taskSummary({actions:tasks,exercise:S.data.view.exercise,today})
 const byId=new Map(tasks.map(t=>[t.id,t]))
 const ordered=[...priorities.map(t=>byId.get(t.id)),...tasks.filter(t=>t.data.status==='Terminé')]
 const search=find('.meeting-filters input'),category=find('[data-group-filter]'),status=find('[data-state-filter]')
 const list=find('.analysis-list'),index=find('.meeting-index'),jump=find('#jump'),all=find('#meeting-all')
 const projectButton=find('[data-present]'),empty=find('.meeting-empty')
 const urgent=find('.meeting-urgent')
 let matches=[],pos=-1,mode,filter,isTask
 const item=(id,data,st,i)=>({
  id,data,status:st,i,groups:isTask?taskLabels(data):[data.category].filter(Boolean),
  tone:['todo','ongoing','done'][states[mode].indexOf(st)]||'todo',
  late:!!(isTask&&st!=='Terminé'&&data.due&&data.due<today)
 })
 function items(){
  return isTask?ordered.map(({id,data},i)=>item(id,data,data.status,i)):
   questions.map((q,i)=>item(q.id,q,statusOf(q),i))
 }
 function open(next,id){
  mode=agenda.mode=next
  filter=agenda[mode]
  isTask=mode==='action'
  if(id)Object.assign(filter,blank(),{current:id})
  for(const el of root.querySelectorAll('[data-mode]'))el.setAttribute('aria-pressed',String(el.dataset.mode===mode))
  const create=find('.meeting-modes [data-act]')
  if(create){
   create.dataset.act='form:'+mode
   create.innerHTML=icon('add')+(isTask?l10n("Ajouter une action"):l10n("Nouvelle question"))
  }
  search.value=filter.search
  const groups=[...new Set(items().flatMap(t=>t.groups))].sort((a,b)=>a.localeCompare(b,'fr'))
  if(!groups.includes(filter.category))filter.category=''
  category.setAttribute('aria-label',isTask?l10n("Étiquette"):l10n("Catégorie"))
  category.innerHTML=choices([['',isTask?l10n("Étiquettes"):l10n("Catégories")],...groups],filter.category)
  status.innerHTML=choices([['',l10n("Statuts")],...states[mode].map(x=>[x,l10n(x)]),isTask?['urgent',l10n("En retard")]:['urgent',l10n("Priorité haute")]],filter.status)
  all.innerHTML=icon('menu')+(isTask?l10n("Toutes les actions"):l10n("Toutes les questions"))
  for(const b of find('.meeting-navigation').querySelectorAll('[data-step]')){
   b.setAttribute('aria-label',b.dataset.step==='1'?(isTask?l10n('Action suivante'):l10n('Question suivante')):(isTask?l10n('Action précédente'):l10n('Question précédente')))
  }
  refresh()
 }
 function refresh(){
  const source=items(),total=source.length,done=source.filter(t=>t.tone==='done').length
  const left=total-done,rate=total?Math.round(done/total*100):0
  find('[data-meeting-title]').textContent=!total?(isTask?l10n("Suivi des actions"):l10n("Préparer la réunion")):
   left?(left+' '+unitLabel(left,isTask?'action':'question')+(isTask?(" "+l10n("à suivre")):(" "+l10n("à traiter")))):
   isTask?l10n("Toutes les actions sont terminées"):l10n("Toutes les questions sont traitées")
  find('.meeting-progress').innerHTML=total?`<div><span>${isTask?l10n("Terminées"):l10n("Traitées")} · ${done} ${trHtml("sur")} ${total}</span><b>${rate} %</b></div>
   <progress aria-label="${trHtml("Avancement")}" value="${done}" max="${total}"></progress>`:''
  const text=normalize(filter.search.trim())
  const priority=t=>isTask?t.late:t.data.priority==='Haute'&&t.tone!=='done'
  const candidates=source.filter(t=>{
   const {groups,data:d}=t
   return (!filter.category||groups.includes(filter.category))&&
    (!text||normalize([d.title,d.description,d.owner,d.finding,d.source,...groups,...(isTask?[]:[d.question,reviewText(d)])].join(' ')).includes(text))
  })
  const urgentCount=candidates.filter(priority).length
  urgent.hidden=!urgentCount&&filter.status!=='urgent'
  urgent.setAttribute('aria-pressed',String(filter.status==='urgent'))
  urgent.innerHTML=icon(isTask?'clock':'flag')+(isTask?urgentCount+(" "+l10n("en retard")):urgentCount+(" "+l10n("en priorité haute")))+
   (filter.status==='urgent'?icon('close'):'')
  matches=candidates.filter(t=>!filter.status||(filter.status==='urgent'?priority(t):filter.status===t.status))
  if(!matches.some(t=>t.id===filter.current))filter.current=matches[0]?.id
  find('#count').textContent=matches.length+' / '+total
  const none=!matches.length
  find('.meeting-rail').hidden=all.hidden=!total
  projectButton.disabled=none
  empty.hidden=!none
  if(none)empty.innerHTML=`${icon(total?'search':isTask?'kanban':'chat')}
   <h2>${total?l10n("Aucun résultat"):isTask?l10n("Aucune action à suivre"):l10n("Aucune question à l’ordre du jour")}</h2>
   ${total?`<button type="button" data-clear>${trHtml("Effacer les filtres")}</button>`:
    `<p>${isTask?l10n("Les tâches du Kanban sont disponibles ici dès leur création."):l10n("Les questions créées ici et dans les analyses sont réunies pour la séance.")}</p>`}`
  index.innerHTML=matches.map((t,i)=>`<button type="button" data-pick="${i}" data-tone="${t.tone}">
   <span>${t.tone==='done'?icon('checked'):String(i+1).padStart(2,'0')}</span>
   <span>${esc(t.data.title)}<small>${trHtml(t.status)}${t.late?`<em>${trHtml("En retard")}</em>`:t.data.priority==='Haute'&&t.tone!=='done'?`<em>${trHtml("Priorité haute")}</em>`:''}</small></span>
  </button>`).join('')
  jump.innerHTML=choices(matches.map((t,i)=>[i,t.data.title]))||`<option>${trHtml("Aucun sujet")}</option>`
  show()
 }
 function show(){
  pos=matches.findIndex(t=>t.id===filter.current)
  find('.meeting-navigation').hidden=pos<0||filter.all
  find('[data-step="-1"]').disabled=pos<=0
  find('[data-step="1"]').disabled=pos>=matches.length-1
  all.setAttribute('aria-pressed',String(filter.all))
  jump.value=String(pos)
  find('#meeting-position').textContent=pos<0?'':l10n(isTask?'Action':'Question')+' '+(pos+1)+(' '+l10n('sur')+' ')+matches.length
  const picked=index.querySelector('[aria-current]')
  picked?.removeAttribute('aria-current')
  const active=index.children[pos]
  if(active&&!filter.all){
   active.setAttribute('aria-current','true')
   const a=active.getBoundingClientRect(),r=index.getBoundingClientRect()
   if(a.top<r.top||a.bottom>r.bottom)index.scrollTop+=a.top-r.top-(r.height-a.height)/2
  }
  const visible=filter.all?matches:matches.slice(pos,pos+1)
  list.innerHTML=visible.map(t=>isTask?actionCard(t,questions,evidence):questionCard(t.i)).join('')
  if(isTask)paintTaskLabels(list)
 }
 function pick(i){
  if(!matches[i])return
  filter.current=matches[i].id
  filter.all=false
  show()
 }
 function apply(){
  Object.assign(filter,{search:search.value,category:category.value,status:status.value})
  refresh()
 }
 search.oninput=category.onchange=status.onchange=apply
 jump.onchange=()=>pick(Number(jump.value))
 root.addEventListener('click',e=>{
  const b=e.target.closest('button')
  if(!b||b.disabled)return
  if(b.dataset.mode)open(b.dataset.mode)
  if(b.dataset.related)open('question',b.dataset.related)
  if(b===urgent){status.value=filter.status==='urgent'?'':'urgent';apply()}
  if(b.hasAttribute('data-clear')){Object.assign(filter,blank());open(mode);search.focus()}
  if(b===all){filter.all=!filter.all;show()}
  if(b.dataset.step)pick(pos+Number(b.dataset.step))
  if(b.dataset.pick)pick(Number(b.dataset.pick))
  if(b===projectButton&&matches.length)project(matches,filter.all?0:pos,isTask,pick)
 })
 // La file de sauvegarde de la revue a reçu l’input avant le changement de statut.
 list.addEventListener('change',e=>{
  if(!e.target.dataset.field?.endsWith(':status'))return
  const key=e.target.dataset.field
  refresh()
  const select=[...list.querySelectorAll('select[data-field]')].find(el=>el.dataset.field===key)
  ;(select||status).focus({preventScroll:true})
 })
 open(agenda.mode)
}
