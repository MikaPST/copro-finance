import {t as l10n, trHtml, locale} from './i18n.js'
import {$,state as S,rows,api,esc,button,modal,notify,choices,date,money,empty,canEdit,icon,url,recordEnabled} from './ui.js'
import {guideBand} from './section-art.js'

const modes={
 events:{label:l10n("Modifications"),icon:'history',hint:l10n("Évolution des fiches et des montants"),
  title:l10n("Retrouver une modification"),help:l10n("Ouvrez une ligne pour voir qui a modifié une fiche et comparer les versions."),
  empty:l10n("Aucune modification enregistrée"),detail:l10n("Les ajouts et modifications de fiches apparaîtront ici. Pour les opérations comme la création de l’exercice, consultez l’audit.")},
 legacy:{label:l10n("Réponses, notes et statuts"),icon:'review',hint:l10n("Suivi de la revue des comptes"),
  title:l10n("Retrouver les notes du Conseil"),help:l10n("Consultez les réponses, les notes et les changements de statut enregistrés dans la revue des comptes."),
  empty:l10n("Aucune saisie dans la revue"),detail:l10n("Les réponses, les notes et les changements de statut apparaîtront ici après leur enregistrement.")},
 audit:{label:l10n("Audit"),icon:'lock',hint:l10n("Imports, publications et exports"),
  title:l10n("Consulter le journal d’audit"),help:l10n("Vérifiez les opérations sur l’exercice et leur résultat. Ce journal est en lecture seule."),
  empty:l10n("Aucune opération consignée"),detail:l10n("Les imports, exports et publications de cet exercice apparaîtront ici.")}
}
const views={readable:l10n("Journal détaillé"),json:l10n("Technique · JSON")}
const kinds={budget:l10n('Budget'),expense:l10n('Dépense'),document:l10n('Document'),question:l10n("Analyse"),work:l10n('Travaux'),meeting:l10n("Réunion"),comment:l10n("Commentaire"),action:l10n('Action'),assembly:l10n("Assemblée générale"),contract:l10n('Contrat'),price:l10n("Tarif"),quote:l10n('Devis'),saving:l10n("Économie"),check:l10n("Justificatif"),field:l10n("Champ de revue")}
const fields={general:l10n("Notes générales"),answer:l10n("Réponse du syndic"),notes:l10n("Notes du conseil"),status:l10n("Statut"),doc:l10n("Réception du justificatif")}
const actions={'syndic mise à disposition':l10n("Question ouverte au syndic"),'syndic retrait':l10n("Question retirée de l’espace syndic"),'syndic demande de complément':l10n("Complément demandé au syndic"),'syndic clôture':l10n("Échange avec le syndic clôturé"),'syndic réponse':l10n("Réponse du syndic reçue"),suppression:l10n("Suppression du brouillon"),attestation:l10n("Vérification des justificatifs des indicateurs"),modification:l10n("Enregistrement"),restauration:l10n("Restauration"),création:l10n("Création de l’exercice"),métadonnées:l10n("Mise à jour de l’exercice"),préférences:l10n("Préférences de notification"),import:l10n("Import de données"),annulation:l10n("Annulation d’import"),export:l10n("Export du dossier"),migration:l10n("Migration des données"),Publié:l10n("Publication de l’exercice"),Archivé:l10n("Archivage de l’exercice"),Brouillon:l10n("Retour en brouillon"),'En validation':l10n("Envoi en validation")}
const extras={references:l10n("Pages justificatives"),file:l10n("Fichier PDF"),version:l10n("Version"),filename:l10n("Nom du fichier")}
const day=new Intl.DateTimeFormat(locale,{timeZone:'Europe/Paris',dateStyle:'full'})
const clock=new Intl.DateTimeFormat(locale,{timeZone:'Europe/Paris',timeStyle:'medium'})
const parsed=v=>{try{return JSON.parse(v)}catch{return v}}
const label=d=>d?.title||[d?.supplier,d?.reference].filter(Boolean).join(' · ')||d?.category
const linked=(kind,id)=>rows(kind).find(r=>r.id===id)?.data
const topic=id=>linked('question',id)||S.data.view.initial.items.find(q=>q.id===id)
const nameOf=(kind,id)=>label(kind==='question'?topic(id):linked(kind,id))
const equal=(a,b)=>JSON.stringify(a)===JSON.stringify(b)
const human=v=>v==null?'—':v===''?l10n("Vide"):v===true?l10n("Oui"):v===false?l10n("Non"):String(v)
const fieldTitle=id=>{
 if(id==='general')return fields.general
 const [ref,key]=id.split(':')
 if(ref==='doc')return fields.doc+' · '+(S.data.view.initial.documents[key]||(l10n("Pièce")+" ")+(Number(key)+1))
 return [fields[key]||l10n("Champ de revue"),nameOf('question',ref)].filter(Boolean).join(' · ')
}
function documentLink(id,page,file){
 const doc=linked('document',id)
 const p=Number.isInteger(page)&&page>0?page:null
 if(!doc)return l10n("Pièce indisponible")+(p?' · p. '+p:'')
 const title=doc.title||l10n("Justificatif")
 const text=p?title.split(' · ')[0]+' · p. '+p:title
 const href=url('pdf',file?{file:id,version:file}:{file:id})+(p?'#page='+p:'')
 return `<a target="_blank" rel="noopener" title="${esc(title)}" href="${esc(href)}">${esc(text)} ↗</a>`
}
function format(item,key,data){
 const value=data?.[key]
 if(value==null)return '—'
 if(key==='references')return value.length?`<span class="log-refs">${value.map(r=>documentLink(r.document,r.page,r.file)).join('')}</span>`:l10n("Aucune page")
 if(key==='file')return documentLink(item.id,null,value)
 if(key==='document')return documentLink(value,data.page)
 const type=item.schema[key]?.[1]
 if(type==='money')return money(value)
 if(type==='date')return date(value)
 if(typeof type==='string'&&type.startsWith('@'))return esc(nameOf(type.slice(1),value)||l10n("Élément indisponible"))
 return esc(human(value))
}
function eventInfo(r,mode){
 const [kind,...rest]=r.target.split(':'),id=rest.join(':')
 const before=parsed(r.before_value),after=parsed(r.after_value)
 const data=after??before
 const schema=S.data.schema[kind]||{}
 const field=kind==='field'
 const audit=mode==='audit'
 const title=field?fieldTitle(id):label(data)||nameOf(kind,id)||kinds[kind]
 const names=key=>schema[key]?.[0]||extras[key]||l10n("Autre information")
 const changes=field||audit?[]:[...new Set([...Object.keys(before||{}),...Object.keys(after||{})])].filter(key=>!equal(before?.[key],after?.[key]))
 const type=audit?'audit':mode==='legacy'?'saved':after==null?'removed':before==null?'added':'updated'
 const verb=audit?actions[r.action]||r.action:['document','action','comment'].includes(kind)&&type==='added'&&r.rev>1?l10n("Restauration"):({saved:l10n("Enregistrement"),removed:l10n("Suppression"),added:l10n("Ajout"),updated:l10n("Modification")})[type]
 const category=r.target==='modèle de lecture'?l10n("Documents"):kinds[kind]||l10n("Exercice")
 let headline=title||category,summary=''
 if(!audit&&['action','comment'].includes(kind)&&before==null&&after==null){
  return {kind,id,before,after,field,audit,changes,schema,names,headline:category,category,summary:l10n("Contenu effacé définitivement"),type,verb:l10n("Historique")}
 }
 if(audit){
  headline=title||verb
  if(!title&&r.action==='export')headline+=' · '+({annual:l10n("Bilan interne PDF"),annualPublic:l10n("Bilan copropriétaires PDF"),tasksPdf:l10n("Bilan des actions en PDF"),tasksXlsx:l10n("Bilan des actions dans Excel"),tasksCsv:l10n("Bilan des actions en CSV")}[r.target]||r.target.toUpperCase())
  if(r.target==='modèle de lecture')headline=({mémorisation:l10n("Modèle de lecture ajouté"),correction:l10n("Modèle de lecture corrigé"),
   activation:l10n("Modèle de lecture réactivé"),désactivation:l10n("Modèle de lecture suspendu"),suppression:l10n("Modèle de lecture oublié")})[r.action]||l10n("Modèle de lecture")
  summary=(title?verb+' · ':'')+(r.result==='OK'?l10n("Opération réussie"):r.result)
 }else if(field){
  summary=(mode==='events'?human(before)+' → ':'')+human(after)
 }else if(type==='updated'){
  const first=changes[0]
  if(first==='amount')summary=money(before.amount)+' → '+money(after.amount)
  else if(['status','priority','title','category','supplier'].includes(first))summary=names(first)+' · '+human(before[first])+' → '+human(after[first])
  else summary=first?names(first):l10n("Aucune différence de contenu")
  if(changes.length>1)summary+=' · '+changes.slice(1,3).map(names).join(' · ')
  if(changes.length>3)summary+=' · '+(changes.length-3)+(changes.length===4?(" "+l10n("autre champ")):(" "+l10n("autres champs")))
 }else if(data){
  summary=[data.category!==title?data.category:'',kind==='budget'?l10n(data.version):'',data.amount!=null?money(data.amount):'',l10n(data.status),data.priority?(l10n("Priorité")+" ")+l10n(data.priority):'',data.date?date(data.date):'',data.due?(l10n("Échéance du")+" ")+date(data.due):'',kind==='document'?(l10n("Version")+" ")+data.version:'',data.references?.length?data.references.length+(data.references.length===1?(" "+l10n("page liée")):(" "+l10n("pages liées"))):''].filter(Boolean).join(' · ')
 }
 return {kind,id,before,after,field,audit,changes,schema,names,headline,category,summary,type,
  verb:audit&&r.target==='modèle de lecture'?l10n("Modèles de lecture"):verb}
}
function differences(item){
 const {before,after,field,changes,names,type}=item
 if(['action','comment'].includes(item.kind)&&before==null&&after==null)return empty(l10n("Seule la trace de cette opération est conservée."))
 const both=before!=null&&after!=null
 const pair=(key,a,b)=>`<div><dt>${esc(key)}</dt>${both?`<dd class="log-old"><small>${trHtml("Avant")}</small>${a}</dd>`:''}<dd><small>${both?l10n("Après"):after==null?l10n("Avant la suppression"):l10n("Valeur enregistrée")}</small>${after==null?a:b}</dd></div>`
 const lines=field?pair(l10n("Valeur"),esc(human(before)),esc(human(after))):changes.map(k=>pair(names(k),format(item,k,before),format(item,k,after))).join('')
 if(!lines)return empty(l10n("Aucune différence de contenu."))
 const refs=type==='updated'&&after?.references?.length&&!changes.includes('references')?format(item,'references',after):''
 return `<dl class="log-diff ${both?'paired':''}">${lines}</dl>${refs}`
}
function objectFor(r){
 const obj={...r}
 for(const key of ['before_value','after_value','value'])if(key in obj)obj[key]=parsed(obj[key])
 return obj
}
function entry(r,i,state,when){
 const item=eventInfo(r,state.mode)
 const {verb,category,type,headline,summary,audit,kind}=item
 const author=r.author?(r.author_name||(l10n("Compte n°")+" ")+r.author):l10n("Système")
 const role=r.author_role
 const unidentified=!!r.author&&!r.author_name&&!role
 const revision=r.rev!=null?(l10n("Rév.")+" ")+r.rev:''
 const technical=state.view==='json'
 const body=technical?`<div class="log-code"><div>${button('copyLog:'+i,l10n("Copier le JSON"))}</div><pre tabindex="0"><code>${esc(JSON.stringify(objectFor(r),null,2))}</code></pre></div>`:
  audit?`<p>${esc(verb)} · ${esc(headline)} · ${esc(author)} · ${esc(r.result==='OK'?l10n("Opération réussie"):r.result)}</p>`:differences(item)
 const task=kind==='action'?item.id:kind==='comment'?(item.before?.action||item.after?.action):null
 const trashed=kind==='document'&&S.data.view.library?.trash.some(doc=>doc.id===item.id)?'document':
  task&&S.data.view.actionTrash?.some(row=>row.id===task)?'action':''
 const restore=(side,label)=>trashed?(side==='after'?`<a href="#${trashed}">${trHtml("Voir la corbeille dans")} ${trashed==='action'?l10n("Actions"):l10n("Documents")}</a>`:''):
  canEdit()&&!audit&&item[side]!=null?button('restore:'+i+':'+side,label,'history','button-warm'):''
 const controls=!audit&&!recordEnabled(task?'action':kind)?`<small>${trHtml("Réactivez cet outil dans Administration pour restaurer une version.")}</small>`:
  restore('before',l10n("Restaurer la version précédente"))+restore('after',l10n("Restaurer cette version"))
 return `<details class="log-entry ${type}" data-index="${i}" ${state.expanded.has(i)?'open':''}>
 <summary><time datetime="${esc(r.changed)}">${when}</time>
 <span class="log-icon">${icon(Object.hasOwn(kinds,kind)?kind:'history')}</span>
 <span class="log-main"><span class="log-kicker"><b>${esc(audit?l10n("Audit"):verb)}</b>${esc(category)}${r.batch?' · '+trHtml('Import'):''}</span>
 <strong>${esc(headline)}</strong>${summary?`<span class="log-summary">${esc(summary)}</span>`:''}</span>
 <span class="log-author"><span class="log-author-name"${r.author?` title="${trHtml("Compte n°")} ${esc(r.author)}"`:''}>${esc(author)}</span>
 ${role?`<small class="log-author-role">${esc(role)}</small>`:unidentified?`<small>${trHtml("Identité d’époque indisponible")}</small>`:''}
 ${revision?`<small>${revision}</small>`:''}</span></summary>
 <div class="log-body">${body}${controls?`<div class="log-restore">${controls}</div>`:''}</div></details>`
}
function entries(data,state){
 let last='',html=''
 data.rows.forEach((r,i)=>{
  const instant=new Date(r.changed),valid=Number.isFinite(instant.getTime())
  const label=valid?day.format(instant):l10n("Date non renseignée")
  if(label!==last){
   html+=(last?'</section>':'')+`<section class="log-day"><h2>${esc(label)}</h2>`
   last=label
  }
  html+=entry(r,i,state,valid?clock.format(instant):'—')
 })
 if(last)return html+'</section>'
 const info=modes[state.mode]
 const filtered=state.group||state.page>1
 return `<div class="log-empty empty"><h3>${filtered?l10n("Aucun événement dans cette sélection"):info.empty}</h3>
  ${filtered?button('logReset',l10n("Revenir au journal complet")):`<p>${info.detail}</p>`}</div>`
}
function journals(mode,totals){
 return `<div class="log-modes" role="group" aria-label="${trHtml("Journal à consulter")}">${Object.entries(modes).map(([id,item])=>
  `<button type="button" aria-pressed="${mode===id}" data-act="log:${id}">
   <span class="fin-icon">${icon(item.icon)}</span>
   <span>${item.label}<small>${item.hint}</small></span><b>${esc(totals[id])}</b>
  </button>`).join('')}</div>`
}
function tabs(name,options,value,label){
 return `<div class="log-tabs ${name}" role="group" aria-label="${label}">${Object.entries(options).map(([id,text])=>`<button type="button" aria-pressed="${value===id}" data-act="${name}:${id}">${esc(text)}</button>`).join('')}</div>`
}
function renderLog(root,state){
 const {mode,view,page,group,data}=state
 const names=mode==='events'?kinds:mode==='audit'?actions:fields
 const labels=data.groups.map(({label,n})=>[label,(names[label]?l10n(names[label]):label)+' ('+n+')']).sort((a,b)=>a[1].localeCompare(b[1],'fr'))
 const pages=Math.max(1,Math.ceil(data.total/30))
 const nav=pages>1?`<div class="log-pages">${page>1?button('log:'+mode+':'+(page-1),l10n("Précédent")):''}<span>${trHtml("Page")} ${page} ${trHtml("sur")} ${pages}</span>${data.more?button('log:'+mode+':'+(page+1),l10n("Suivant")):''}</div>`:''
 const info=modes[mode]
 const band=data.total?guideBand('history',info.title,info.help):
  guideBand('history',l10n("Suivre l’activité de l’exercice"),l10n("Sélectionnez un journal pour consulter les opérations enregistrées sur cet exercice."))
 root.innerHTML=band+journals(mode,data.journalTotals)+`
 ${data.total?`<div class="log-toolbar">
  <div class="log-filter">
   <select aria-label="${trHtml("Filtrer par type sur tout l’exercice")}" id="logGroup">${choices([['',l10n("Tous les types")],...labels],group)}</select>
   <span role="status">${data.total} ${trHtml("événement")}${data.total===1?'':'s'} ${trHtml("· Heure de Paris")}</span>
  </div>
  ${tabs('logView',views,view,l10n("Présentation du journal"))}
 </div>${nav}`:''}
 <div id="historyRows">${entries(data,state)}</div>${nav}`
 root.querySelector('#logGroup')?.addEventListener('change',e=>reload({group:e.target.value,page:1},'#logGroup'))
}
const defaults=()=>({mode:'events',view:'readable',page:1,group:'',year:S.id})
let state=defaults()
function reload(options,focus){
 state={...state,...options,focus}
 S.render()
}
function historyScreen(){
 if(!$('[data-history]'))state=defaults()
 else if(state.year!==S.id)state={...defaults(),view:state.view,mode:state.mode}
 const current=state={...state,expanded:new Set(state.view==='json'?[0]:[]),data:null}
 const {mode,page,group}=current
 queueMicrotask(async()=>{
  const root=$('[data-history]')
  if(!root||state!==current)return
  try{
   const data=await api('history',null,null,{mode,page,group})
   if(!root.isConnected||state!==current||current.year!==S.id)return
   current.data=data
   renderLog(root,current)
   if(current.focus){
    root.querySelector(current.focus)?.focus({preventScroll:true})
    current.focus=null
    window.scrollTo(0,0)
   }
  }catch(e){
   if(root.isConnected)root.innerHTML=`<p role="alert">${esc(e.message)}</p>${button('log:'+mode+':'+page,l10n("Réessayer"))}`
  }
 })
 return `<div class="fin-page" data-history><p role="status">${trHtml("Chargement du journal…")}</p></div>`
}
function restore(index,side){
 const {data,mode,year}=state
 const row=data?.rows[index]
 if(!row||!canEdit()||mode==='audit'||year!==S.id)return
 const item=eventInfo(row,mode)
 if(!['before','after'].includes(side)||item[side]==null)return
 const preview={...item,before:null,after:item[side],changes:item.field?[]:Object.keys(item[side])}
 modal(l10n("Restaurer cette version"),`<p><b>${esc(item.headline)}</b> · ${esc(year)} · ${date(row.changed)}</p>
 <p>${trHtml("Cette opération remplace la valeur actuelle et crée une nouvelle révision. L’exercice repasse en brouillon. La version déjà publiée reste accessible aux copropriétaires.")}</p>${differences(preview)}`,async()=>{
  if(year!==S.id)throw Error(l10n("L’exercice a changé. Rouvrez l’historique."))
  await api('restore',{seq:row.seq,mode,side,confirm:true,rev:row.current})
  state={...state,page:1}
  await S.load()
  notify(l10n("Version restaurée. Une nouvelle révision a été créée."))
 },l10n("Restaurer"))
}
export function initHistory(){
 S.screens.history=historyScreen
 Object.assign(S.handlers,{restore,
  logReset:()=>reload({group:'',page:1},'#logGroup'),
  log:(mode,page)=>reload({mode,page:Number(page||1),group:mode===state.mode?state.group:''},`[data-act="log:${mode}"]`),
  logView:view=>{
   if(view===state.view||!state.data)return
   const root=$('[data-history]')
   state.expanded=new Set([...root.querySelectorAll('.log-entry[open]')].map(el=>Number(el.dataset.index)))
   if(view==='json'&&!state.expanded.size)state.expanded.add(0)
   state.view=view
   renderLog(root,state)
   root.querySelector(`[data-act="logView:${view}"]`).focus({preventScroll:true})
  },
  copyLog:async index=>{
   const row=state.data?.rows[index]
   if(!row||state.view!=='json'||state.year!==S.id)return
   try{await navigator.clipboard.writeText(JSON.stringify(objectFor(row),null,2));notify(l10n("JSON de cet événement copié."))}
   catch{notify(l10n("Copie indisponible. Sélectionnez le texte dans la vue technique."))}
  }
 })
}
