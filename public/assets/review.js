import {t as l10n, trHtml} from './i18n.js'
import {preferenceKey} from './preferences.js'
import {$,$$,state as S,rows,api,esc,button,field,modal,notify,choices,date,empty,canEdit,enabled,icon} from './ui.js'
import {meetingPage,mountMeeting} from './meeting.js'
import {reviewWorkspace,mountReview,reviewDraft} from './review-workspace.js'
import {formRecord,list,pdf} from './records.js'
import {initHistory} from './history.js'
import {actionBoard} from './actions.js'
import {insights,insightsPanel} from './analysis-insights.js'
import {nextDocument} from './import-guide.js'
const pending=new Map(),conflicts=new Map(),filters={q:'',category:'',status:''}
const statuses=['À traiter','En cours',"Traité"]
const statusTones={'À traiter':'todo','En cours':'ongoing','Traité':'done'}
const priorityTones={Haute:'high',Normale:'normal',Basse:'low'}
let saving=false,backoff=0,retry=0,generation=0,polling=false
const questions=()=>[...S.data.view.initial.items,...rows('question').map(r=>({...r.data,id:r.id,editable:true}))]
const value=k=>pending.get(k)?.value??S.data.view.fields[k]?.value
const status=message=>{$('#sync').textContent=message}
function control(key,label,type='text'){
 const v=value(key),meta=S.data.view.fields[key]
 if(!canEdit())return `<p><b>${esc(label)}</b> · ${esc(v===true?l10n('Reçu'):v===false?l10n('Attendu'):type==='select'&&v?l10n(v):v||'—')}</p>`
 const attr=`data-field="${esc(key)}"`
 const input=type==='select'?`<select ${attr}>${choices(statuses.map(x=>[x,l10n(x)]),v)}</select>`:type==='check'?`<input type="checkbox" ${attr} ${v?'checked':''}>`:`<textarea ${attr}>${esc(v)}</textarea>`
 return `<label>${esc(label)}${input}</label><small data-meta="${esc(key)}">${meta?.author?(l10n("Compte n°")+" ")+meta.author+' · '+date(meta.changed)+(" "+l10n("· rév.")+" ")+meta.rev:''}</small>${conflicts.has(key)?button('resolve:'+key,l10n("Résoudre le conflit")):''}`
}
function commentEntries(kind,id){
 return rows('comment').filter(r=>r.data[kind]===id).map(r=>
  `<p>${esc(r.data.title)}<br><small>${trHtml("Compte n°")} ${r.author} · ${date(r.changed)}</small></p>`).join('')
}
function comments(kind,id){
 if(!S.data.user.edit)return ''
 return commentEntries(kind,id)+(canEdit()?button('comment:'+kind+':'+id,l10n("Commenter")):'')
}
function evidenceFor(question,documents){
 const refs=[...(question.references||[])]
 const direct=documents.get(question.document)
 if(direct && !refs.some(ref=>documents.get(ref.document||ref.file)===direct&&ref.page===question.page)){
  refs.unshift({document:question.document,page:question.page})
 }
 const links=new Map()
 for(const ref of refs){
  const doc=documents.get(ref.document||ref.file)
  if(!doc)continue
  const version=(ref.document&&ref.file)||doc.data.file
  const page=Number.isInteger(ref.page)&&ref.page>0?ref.page:null
  const title=doc.data.title?.trim()||ref.label||l10n("Justificatif PDF")
  const code=/^D\d{2,}\b/i.exec(title)?.[0]
  const tooltip=version&&version!==doc.data.file?title+(" "+l10n("· version antérieure")):title
  links.set(JSON.stringify([doc.id,version,page]),pdf(doc.id,page,version,code||'PDF',tooltip))
 }
 if(!links.size)return ''
 return `<div class="analysis-evidence">
  <div class="analysis-links" role="group" aria-label="${trHtml("Justificatifs PDF")}">${[...links.values()].join('')}</div>
 </div>`
}
function analysisCard(q,i,documents,meeting=false){
 const key=q.id+':'
 const mayEdit=canEdit()
 const internal=S.data.user.edit
 const st=value(key+'status')||statuses[0]
 const more=internal?commentEntries('question',q.id):''
 const follow=mayEdit
  ? `<div class="analysis-field">${control(key+'status',l10n("Statut"),'select')}</div>
     <div class="analysis-field">${control(key+'answer',l10n("Réponse du syndic"))}</div>`
  : `<p class="analysis-answer"><b>${trHtml("Réponse du syndic")}</b>
     <span>${esc(value(key+'answer'))||l10n("Aucune réponse disponible.")}</span></p>`
 return `<article class="topic analysis-card" data-topic="${i}" data-priority="${priorityTones[q.priority]||'normal'}" aria-labelledby="analysis-title-${i}">
  <div class="analysis-head">
   <div>
    <div class="analysis-chips">
     ${q.category?`<span class="analysis-chip analysis-category">${esc(q.category)}</span>`:''}
     ${q.priority?`<span class="analysis-chip analysis-priority">${trHtml("Priorité")} ${esc(l10n(q.priority).toLocaleLowerCase())}</span>`:''}
     <span class="analysis-chip analysis-status" data-status-chip data-tone="${statusTones[st]||'todo'}">${trHtml(st)}</span>
    </div>
    <h2 id="analysis-title-${i}">${esc(q.title)}</h2>
   </div>
   ${q.editable&&mayEdit?button('form:question:'+q.id,l10n("Modifier")):''}
  </div>
  <div class="analysis-body">
   <div class="analysis-copy">
    ${q.finding?`<p class="analysis-finding">${esc(q.finding)}</p>`:''}
    ${q.hypothesis?`<p><b>${trHtml("Hypothèse")}</b> · ${esc(q.hypothesis)}</p>`:''}
    ${q.method?`<p><b>${trHtml("Méthode")}</b> · ${esc(q.method)}</p>`:''}
    ${q.question?`<div class="analysis-prompt"><h3>${trHtml("Question au syndic")}</h3><p>${esc(q.question)}</p></div>`:''}
    ${S.page==='review'&&internal&&q.source?`<p class="review-source">${trHtml("Source ·")} ${esc(q.source)}</p>`:''}
    ${evidenceFor(q,documents)}
   </div>
   <section class="analysis-follow" aria-label="${trHtml("Suivi de la question")}">
    ${follow}
    ${internal?`<details class="analysis-internal"><summary>${trHtml("Notes internes et commentaires")}</summary>
    <div class="analysis-field">${control(key+'notes',l10n("Notes internes du Conseil"))}</div>${more}</details>`:''}
   </section>
  </div>
  ${mayEdit?`<div class="analysis-actions">
   ${meeting||!enabled('syndic')?'':button('contactSyndic:'+i,l10n("Échange avec le syndic"),'syndic')}
   ${button('comment:question:'+q.id,l10n("Commenter"))}
   ${enabled('review')?button('related:check:'+q.id,l10n("Demander une pièce"),'document','button-warm'):''}
   ${enabled('action')?button('related:action:'+q.id,l10n("Créer une action"),'add','button-confirm'):''}
  </div>`:''}
 </article>`
}
function questionDocuments(){
 const documents=new Map()
 for(const doc of rows('document')){
  documents.set(doc.id,doc)
  if(doc.data.filename)documents.set(doc.data.filename,doc)
 }
 return documents
}
function review(){
 const edit=S.data.user.edit
 const topics=questions(),documents=questionDocuments()
 if(S.page==='review')return reviewWorkspace(topics,control,q=>evidenceFor(q,documents),
  topics.map((q,i)=>analysisCard(q,i,documents)).join(''))
 const scope=S.data.user.id+'-'+S.id
 if(filters.scope!==scope){
  Object.assign(filters,{scope,q:'',category:'',status:sessionStorage.getItem(preferenceKey(sessionStorage,'status-'+scope))||''})
 }
 if(S.page==='question'){
  const categories=[...new Set(topics.map(q=>q.category).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'fr'))
  const noQuestions=!topics.length
  const intro=insightsPanel(S.data.view,{internal:edit,edit:canEdit(),match:canEdit()?nextDocument(S.data.view):null,pdf})
  return `<section class="analysis-page" aria-label="${trHtml("Questions d’analyse")}">
   ${intro}
   <div class="analysis-tracking"><div><h2>${edit?l10n("Questions du Conseil"):l10n("Questions partagées")}</h2>
    ${canEdit()?`<p>${trHtml("Préparez vos questions et suivez les réponses du syndic. Aucun envoi automatique.")}</p>`:
      noQuestions?`<p>${trHtml("Aucune question à afficher pour cet exercice.")}</p>`:''}</div>
    ${canEdit()?button('form:question',l10n("Nouvelle question"),'add','button-confirm'):''}</div>
   <div${noQuestions?' hidden':''}>
   <div class="analysis-toolbar">
    <div class="analysis-filters">
     <label>${trHtml("Rechercher")}<input id="search" type="search" placeholder="${trHtml("Titre, sujet ou source")}" value="${esc(filters.q)}"></label>
     <label>${trHtml("Catégorie")}<select id="category">${choices([['',l10n("Toutes")],...categories],filters.category)}</select></label>
     <label>${trHtml("Statut")}<select id="status">${choices([['',l10n("Tous")],...statuses.map(x=>[x,l10n(x)])],filters.status)}</select></label>
    </div>
   </div>
   <p class="analysis-count" id="count" role="status"></p>
   <div class="analysis-list">${topics.map((q,i)=>analysisCard(q,i,documents)).join('')}</div>
   <p class="empty analysis-empty" data-analysis-empty hidden>${trHtml("Aucun sujet ne correspond à ces filtres.")}</p>
   </div>
  </section>`
 }
}
function meetingSupport(initial){
 const received=initial.documents.filter((_,i)=>value('doc:'+i)).length
 return `<section class="meeting-support" aria-label="${trHtml("Dossier de réunion")}">
  <div><h2>${trHtml("Dossier de réunion")}</h2><small>${trHtml("Le PDF inclut toutes les questions et les notes internes du Conseil, même après filtrage.")}</small></div>
  <details><summary>${icon('year')}${trHtml("Réunions et comptes rendus")}</summary>${list('meeting')}</details>
  ${enabled('action')?`<details><summary>${icon('kanban')}${trHtml("Actions à suivre")}</summary><p><a href="#action">${trHtml("Ouvrir le tableau des actions")}</a></p>${list('action','',rows('action').filter(r=>r.data.status!=='Terminé'))}</details>`:''}
  ${enabled('review')?`<details><summary>${icon('document')}${trHtml("Justificatifs et demandes de pièces")}</summary>
    <h3>${trHtml("Justificatifs d’origine ·")} ${received} / ${initial.documents.length}</h3>
    ${initial.documents.map((d,i)=>control('doc:'+i,d,'check')).join('')}${list('check')}
  </details>`:''}
  <details><summary>${icon('lock')}${trHtml("Notes générales du Conseil")}</summary>${control('general',l10n("Conseil syndical uniquement"))}</details>
 </section>`
}
function filter(){
 if(!$('#search'))return
 Object.assign(filters,{q:$('#search').value.toLowerCase(),category:$('#category').value,status:$('#status').value})
 sessionStorage.setItem(preferenceKey(sessionStorage,'status-'+filters.scope),filters.status)
 const topics=questions()
 let n=0,done=0
 for(const el of $$('.topic')){
  const q=topics[el.dataset.topic],st=value(q.id+':status')||statuses[0]
  const hay=[q.title,q.finding,q.question,q.source,q.category,value(q.id+':answer'),value(q.id+':notes')].join(' ').toLowerCase()
  el.hidden=(!!filters.category&&q.category!==filters.category)||(!!filters.status&&st!==filters.status)||!hay.includes(filters.q)
  const chip=el.querySelector('[data-status-chip]')
  if(chip){
   chip.textContent=l10n(st||statuses[0])
   chip.dataset.tone=statusTones[st]||'todo'
  }
  if(!el.hidden){n++;if(st==='Traité')done++}
 }
 $('#count').textContent=`${n} ${n>1?'sujets':'sujet'} · ${done} ${done>1?l10n("traités"):l10n("traité")}`
 const emptyAnalysis=$('[data-analysis-empty]')
 if(emptyAnalysis){
  emptyAnalysis.hidden=n>0
  emptyAnalysis.textContent=topics.length?l10n("Aucun sujet ne correspond à ces filtres."):l10n("Aucun sujet disponible pour cet exercice.")
 }
}
function queue(k,v){
 const prev=pending.get(k)
 pending.set(k,{field:k,value:v,rev:prev?.rev??S.data.view.fields[k].rev})
 generation++;S.locked=true
 status(conflicts.size?l10n("Conflit · cliquer ici"):l10n("En attente…"))
}
function resolve(...parts){
 const k=parts.join(':')||conflicts.keys().next().value
 const remote=conflicts.get(k)
 if(!remote)return
 modal(l10n("Modification concurrente"),`<h3>${trHtml("Version du serveur · Compte n°")} ${remote.author}</h3><pre>${esc(remote.value)}</pre><h3>${trHtml("Votre saisie")}</h3><pre>${esc(pending.get(k).value)}</pre>${button('discard:'+k,l10n("Garder la version du serveur"))}`,()=>{
  pending.get(k).rev=remote.rev;conflicts.delete(k);status(l10n("En attente…"))
 },l10n("Enregistrer ma version"))
}
function failed(e){
 if(e.status===401||e.status===403)status(l10n("Se reconnecter"))
 else status(navigator.onLine&&e.status?(l10n("Erreur ·")+" ")+e.message:l10n("Hors connexion"))
 backoff=Math.min(30000,Math.max(1500,backoff*2));retry=Date.now()+backoff
}
async function flush(){
 if(saving||!pending.size||Date.now()<retry)return
 saving=true
 try{
  for(const [k,item] of [...pending]){
   if(conflicts.has(k)||pending.get(k)!==item)continue
   status(l10n("Enregistrement…"))
   try{
    const next=await api('save',item)
    S.data.view.fields[k]=next
    if(pending.get(k)===item)pending.delete(k)
    else pending.get(k).rev=next.rev
    const meta=$$('[data-meta]').find(el=>el.dataset.meta===k)
    if(meta)meta.textContent=`${l10n("Compte n°")} ${next.author} · ${date(next.changed)} ${l10n("· rév.")} ${next.rev}`
    generation++;retry=backoff=0
   }catch(e){
    if(e.status===409&&e.current){conflicts.set(k,e.current);if(!$('#dialog').open)resolve(k);continue}
    if([401,403].includes(e.status)){
     try{
      const current=await api('state')
      if(current.user.id===S.data.user.id&&current.user.edit&&current.nonce!==S.data.nonce){
       S.data.nonce=current.nonce;status(l10n("Reprise…"));return
      }
     }catch{}
    }
    throw e
   }
  }
  status(conflicts.size?l10n("Conflit · cliquer ici"):pending.size?l10n("En attente…"):l10n('Enregistré'))
 }catch(e){failed(e)}
 finally{saving=false;S.locked=!!pending.size}
}
const focused=()=>document.activeElement?.matches('input,textarea,select')||$('#dialog').open||(S.page==='admin'&&(S.editingModules||S.editingBranding))
async function sync(){
 if(polling||!S.id||Date.now()<retry||document.hidden||S.locked||focused())return
 const year=S.id,version=generation,previous=S.data
 polling=true
 try{
  const fresh=await api('state',null,null,{stamp:previous.stamp})
  if(year!==S.id||version!==generation||previous!==S.data)return
  S.updateSyndicCount?.(fresh.syndicPending)
  if(fresh.unchanged){S.data.nonce=fresh.nonce;backoff=retry=0;status(previous.user.edit?l10n('Enregistré'):l10n("Lecture seule"));return}
  if(fresh.user.id!==previous.user.id||fresh.user.edit!==previous.user.edit||fresh.user.admin!==previous.user.admin){location.replace('/');return}
  if(focused()||S.locked)return
  retry=backoff=0
  if(fresh.logoutNonce!==previous.logoutNonce||fresh.modules?.rev!==previous.modules?.rev||fresh.sessionPolicy?.rev!==previous.sessionPolicy?.rev||
   fresh.wordpressConnect?.installed!==previous.wordpressConnect?.installed||fresh.wordpressConnect?.available!==previous.wordpressConnect?.available||
   fresh.user.canReopen!==previous.user.canReopen||fresh.user.name!==previous.user.name||fresh.view?.actionShareUntil!==previous.view?.actionShareUntil||JSON.stringify(fresh.years)!==JSON.stringify(previous.years)){
   S.data=fresh;S.render()
  } else S.data.nonce=fresh.nonce
  status(fresh.user.edit?l10n('Enregistré'):l10n("Lecture seule"))
 }catch(e){if(!S.locked&&[401,403,404].includes(e.status))location.replace('/');else failed(e)}
 finally{polling=false}
}
function seeQuestion(index){
 if(S.page!=='question'||!enabled('question')||!/^\d+$/.test(index))return
 const card=$(`[data-topic="${index}"]`)
 if(!card)return
 for(const field of ['#search','#category','#status'])$(field).value=''
 filter()
 const title=card.querySelector('h2')
 title.tabIndex=-1
 title.focus({preventScroll:true})
 card.scrollIntoView({block:'center'})
}
function askVariance(index){
 if(S.page!=='question'||!enabled('question')||!canEdit()||S.id!==S.data.view.exercise.id||!/^\d+$/.test(index))return
 if(S.locked)return notify(l10n("Attendez la fin de l’enregistrement avant de préparer une question."))
 const item=insights(S.data.view,true).items[index]
 if(!item)return
 if(item.existing>=0)return seeQuestion(String(item.existing))
 formRecord('question',undefined,item.draft)
}
export function initReview(){
 initHistory()
 S.extraRecord=(kind,r)=>kind==='action'?comments('action',r.id):''
 S.afterRender=()=>{
  if(S.page==='review')return mountReview($('.review-page'),questions(),value)
  if(S.page!=='meeting')return filter()
  const topics=questions(),documents=questionDocuments()
  mountMeeting($('.meeting-page'),{questions:topics,statusOf:q=>value(q.id+':status')||statuses[0],
   reviewText:q=>[value(q.id+':answer'),value(q.id+':notes')].join(' '),
   questionCard:i=>analysisCard(topics[i],i,documents,true),evidence:data=>evidenceFor(data,documents)})
 }
 Object.assign(S.screens,{question:review,review,meeting:()=>meetingPage(questions(),meetingSupport(S.data.view.initial)),action:actionBoard})
 Object.assign(S.handlers,{askVariance,seeQuestion,resolve,reviewDraft:index=>{
  const draft=reviewDraft(index)
  if(S.page==='review'&&canEdit()&&draft)formRecord('question',undefined,draft)
 },discard:(...p)=>{
  const k=p.join(':')
  S.data.view.fields[k]=conflicts.get(k);conflicts.delete(k);pending.delete(k)
  S.locked=!!pending.size;$('#dialog').close();S.render();status(S.locked?l10n("En attente…"):l10n('Enregistré'))
 },comment:(type,id)=>formRecord('comment',undefined,{[type]:id}),related:(kind,id)=>formRecord(kind,undefined,{question:id}),
 notifications:async()=>{
  if(!S.id)return notify(l10n("Créer un exercice pour activer les rappels."))
  const {prefs,items}=await api('notifications')
  const details=items.map(x=>{
   const d=[...rows('action'),...rows('contract'),...rows('check')].find(r=>r.id===x.target)
   return d?`<p>${x.seen?'Lu':l10n("Nouveau")} · ${esc(d.data.title)} · ${date(x.due)}</p>`:''
  }).join('')
  modal(l10n("Notifications"),(details||empty(l10n("Aucune échéance signalée.")))+field('notifications',l10n("Rappels internes"),prefs.notifications,'checkbox')+field('mail',l10n("Rappels par e-mail si activés sur le serveur"),prefs.mail,'checkbox')+button('seen',l10n("Tout marquer comme lu")),async(p,f)=>{await api('preferences',{notifications:f.elements.notifications.checked,mail:f.elements.mail.checked})})
 },seen:async()=>{await api('seen',{});$('#dialog').close()}})
 document.addEventListener('input',e=>{
  const el=e.target,k=el.dataset.field
  if(k&&canEdit()){queue(k,el.type==='checkbox'?el.checked:el.value);if(el.tagName==='SELECT')filter()}
  if(['search','status','category'].includes(el.id))filter()
 })
 $('#sync').onclick=()=>{
  if(conflicts.size)return resolve()
  if($('#sync').textContent===l10n('Se reconnecter')){
   modal(l10n("Rétablir la session"),`<p>${trHtml("Les saisies restent en mémoire dans cet onglet. Reconnectez-vous avec le même compte dans un autre onglet et revenez ici.")}</p><a target="_blank" rel="noopener" href="/">${trHtml("Ouvrir la connexion")}</a>`)
  }else if(pending.size){retry=0;flush()}
  else notify(l10n("Aucune saisie en attente."))
 }
 window.addEventListener('beforeunload',e=>{if(S.locked||saving){e.preventDefault();e.returnValue=''}})
 window.addEventListener('online',()=>{retry=0;flush()})
 setInterval(flush,900);setInterval(sync,5000)
}
