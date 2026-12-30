import {t as l10n, trHtml, locale, unitLabel} from './i18n.js'
import {date,esc,icon} from './ui.js'

const counts=()=>({total:0,todo:0,doing:0,done:0,open:0,late:0,dueToday:0,week:0,high:0,steps:{done:0,total:0}})
const valid=s=>/^\d{4}-\d\d-\d\d$/.test(s)&&Number.isFinite(Date.parse(s))&&new Date(s).toISOString().slice(0,10)===s
const byOpen=(a,b)=>b.open-a.open||b.late-a.late||a.name.localeCompare(b.name,'fr',{numeric:true})
const rank=(d,today)=>d.due&&d.due<today?0:d.due===today?1:d.priority==='Haute'?2:3
const priority={Haute:0,Normale:1,Basse:2}
function counted(map,name,key=name){
 if(!map.has(key))map.set(key,{name,...counts()})
 const group=map.get(key)
 group.name=name
 return group
}

// Photographie des statuts actuels. Une échéance sert au calendrier, jamais à dater une clôture.
export function taskSummary({actions,exercise,today,labels=()=>[],progress=()=>({done:0,total:0})}){
 const {start,end}=exercise
 const weekEnd=new Date(Date.parse(today)+7*86400000).toISOString().slice(0,10)
 const months=new Map(),owners=new Map(),tags=new Map(),priorities=[]
 const all=counts(),outside={before:0,after:0,...counts()},undated=counts()
 if(valid(start)&&valid(end)&&start<=end){
  const first=new Date(start.slice(0,7)+'-01T00:00:00Z')
  for(let m=first;m<=Date.parse(end);m.setUTCMonth(m.getUTCMonth()+1)){
   const month=m.toISOString().slice(0,7)
   months.set(month,{month,...counts()})
  }
 }
 for(const {id,data:d} of actions){
  const due=valid(d.due)?d.due:'',owner=d.owner||'',done=d.status==='Terminé'
  // Le filtre du tableau fusionne lui aussi les variantes de casse.
  const keyed=new Map(labels(d).filter(Boolean).map(name=>[name.toLocaleLowerCase('fr'),name]))
  const names=[...keyed.values()]
  const {done:checked,total}=progress(d)
  const steps={done:checked,total}
  const groups=[all,counted(owners,owner),...Array.from(keyed,([key,name])=>counted(tags,name,key))]
  if(!due||!months.size)groups.push(undated)
  else if(due<start||due>end){
   outside[due<start?'before':'after']++
   groups.push(outside)
  }else groups.push(months.get(due.slice(0,7)))
  for(const g of groups){
   g.total++
   g.steps.done+=checked
   g.steps.total+=total
   if(done){g.done++;continue}
   g.open++
   g[d.status==='En cours'?'doing':'todo']++
   if(d.priority==='Haute')g.high++
   if(!due)continue
   if(due<today)g.late++
   if(due===today)g.dueToday++
   if(due>=today&&due<=weekEnd)g.week++
  }
  if(!done)priorities.push({id,title:d.title,owner,due,priority:d.priority,status:d.status,steps,labels:names})
 }
 priorities.sort((a,b)=>rank(a,today)-rank(b,today)||(a.due||'~').localeCompare(b.due||'~')||
  priority[a.priority]-priority[b.priority])
 return {today,weekEnd,start,end,...all,months:[...months.values()],owners:[...owners.values()].sort(byOpen),
  labels:[...tags.values()].sort(byOpen),outside,undated,priorities}
}

const amount=n=>n+' '+esc(unitLabel(n,'action'))
function metric(filter,image,label,n,hint){
 return `<button type="button" class="td-metric" data-task-filter="${filter}" ${n?'':'disabled'}
  aria-label="${label} · ${amount(n)}. ${hint}${n?l10n(". Voir sur le tableau"):''}">
  <span>${icon(image)}${label}</span>${n?icon('arrow'):''}
  <strong>${n}</strong><small>${hint}</small>
 </button>`
}
function metrics(s){
 return `<div class="td-heading"><h2>${trHtml("Situation au")} ${date(s.today)}</h2>
  ${s.steps.total?`<span class="td-steps">${icon('review')}${trHtml("Étapes cochées ·")} ${s.steps.done} ${trHtml("sur")} ${s.steps.total}</span>`:''}</div>
 <div class="td-metrics">
  ${metric('late','clock',l10n("En retard"),s.late,l10n("Échéance dépassée"))}
  ${metric('today','year',l10n("Aujourd’hui"),s.dueToday,l10n("À traiter ce jour"))}
  ${metric('week','history',l10n('D’ici 7 jours'),s.week,l10n("Aujourd’hui inclus"))}
  ${metric('open','flag',l10n("Ouvertes"),s.open,s.todo+(" "+l10n("à faire ·")+" ")+s.doing+(" "+l10n("en cours")))}
  ${metric('done','checked',l10n("Terminées"),s.done,(l10n("Sur")+" ")+amount(s.total))}
 </div>`
}

function jump(d,today){
 const late=d.due&&d.due<today
 const info=late?l10n("En retard"):d.due===today?l10n("Aujourd’hui"):d.priority==='Haute'?l10n("Priorité haute"):d.due?l10n("À venir"):l10n("À planifier")
 const when=d.due?date(d.due):l10n("Date à définir")
 return `<button type="button" class="td-entry" data-task-jump="${esc(d.id)}" aria-label="${trHtml("Voir l’action")} ${esc(d.title)} · ${esc(d.owner)||l10n("Non attribuée")} · ${when}">
  <span class="td-entry-head"><span class="td-state" data-tone="${late?'late':d.due===today||d.priority==='Haute'?'soon':'open'}">${info}</span>
   ${d.priority==='Haute'&&(late||d.due===today)?icon('flag')+'Haute':''}
   ${d.due?`<time>${when}</time>`:`<small>${when}</small>`}</span>
  <b>${esc(d.title)}</b>
  <span class="td-entry-meta">${esc(d.owner)||l10n("Non attribuée")}${d.steps.total?`<span>${icon('review')}${d.steps.done}/${d.steps.total}</span>`:''}</span>
  ${icon('arrow')}
 </button>`
}
function focusList(s){
 return `<section class="td-panel td-focus">
  <div class="td-heading"><h3>${icon('flag')}${trHtml("À traiter en priorité")}</h3>${s.high?`<small>${s.high} ${trHtml("en priorité haute")}</small>`:''}</div>
  ${s.open?s.priorities.slice(0,3).map(d=>jump(d,s.today)).join(''):
    `<div class="td-clear">${icon('checked')}${trHtml("Toutes les actions sont terminées.")}</div>`}
 </section>`
}

const shortMonth=new Intl.DateTimeFormat(locale,{month:'short',timeZone:'UTC'})
const longMonth=new Intl.DateTimeFormat(locale,{month:'long',year:'numeric',timeZone:'UTC'})
function monthBar(m,max,current){
 const start=new Date(m.month+'-01T00:00:00Z')
 const other=m.open-m.late
 const hint=longMonth.format(start)+' · '+amount(m.total)+' · '+m.late+(" "+l10n("en retard ·")+" ")+other+(" "+l10n("autres ouvertes ·")+" ")+m.done+(" "+l10n("terminées"))
 const segments=[['done',0,m.done],['open',m.done,other],['late',m.done+other,m.late]]
 const graph=vertical=>`<svg class="td-${vertical?'column':'row'}" aria-hidden="true" viewBox="0 0 ${vertical?'1 '+max:max+' 1'}" preserveAspectRatio="none">
  ${segments.map(([tone,offset,n])=>n?`<rect data-tone="${tone}" ${vertical?`y="${max-offset-n}" width="1" height="${n}"`:`x="${offset}" width="${n}" height="1"`}/>`:'').join('')}
 </svg>`
 return `<div class="td-month" data-task-month="${m.month}" ${current?'aria-current="date"':''} role="img" aria-label="${hint}" title="${hint}">
  <b>${m.total}</b><span>${graph(true)}${graph(false)}</span>
  <time datetime="${m.month}">${shortMonth.format(start)} <small>${m.month.slice(0,4)}</small></time>
 </div>`
}
function calendar(s){
 if(s.undated.total===s.total&&s.total)return `<section class="td-panel td-calendar">
  <div class="td-heading"><h3>${icon('year')}${trHtml("Échéances par mois")}</h3></div>
  <p>${amount(s.total)} ${trHtml("sans échéance. Ajoutez une date sur une carte pour la retrouver dans le calendrier.")}</p>
  <button type="button" data-task-filter="undated">${trHtml("Voir les actions sans échéance")}</button>
 </section>`
 const max=Math.max(1,...s.months.map(m=>m.total))
 const current=s.today>=s.start&&s.today<=s.end?s.today.slice(0,7):''
 return `<section class="td-panel td-calendar">
  <div class="td-heading"><h3>${icon('year')}${trHtml("Échéances par mois")}</h3>
   <small>${l10n('Du')} ${date(s.start)} ${trHtml("au")} ${date(s.end)}</small></div>
  <p>${trHtml("Chaque action figure au mois de son échéance, avec son état actuel.")}</p>
  <div class="td-legend"><span data-tone="late">${trHtml("En retard")}</span><span data-tone="open">${trHtml("Autres ouvertes")}</span><span data-tone="done">${trHtml("Terminées")}</span></div>
  <div class="td-chart ${s.months.length>13?'td-long':''}">
   ${s.months.map(m=>monthBar(m,max,current===m.month)).join('')}
  </div>
  <div class="td-outside"><b>${trHtml("Hors période")}</b>
   <span>${s.outside.total?amount(s.outside.total)+' · '+s.outside.before+' avant · '+s.outside.after+(" "+l10n("après")):l10n("Aucune action")}</span>
   ${s.undated.total?`<span>${trHtml("Sans échéance ·")} ${s.undated.total}</span>`:''}
  </div>
 </section>`
}

function ownerList(s){
 const named=s.owners.filter(o=>o.name).length
 return `<section class="td-panel td-owners">
  <div class="td-heading"><h3>${icon('assembly')}${trHtml("Par responsable")}</h3><small>${named} ${named>1?trHtml("responsables"):trHtml("responsable")}</small></div>
  <div class="td-owner-line td-owner-head" aria-hidden="true"><span>${trHtml("Responsable")}</span><span>${trHtml("Ouvertes")}</span><span>${trHtml("Dont en retard")}</span><span>${trHtml("Terminées")}</span></div>
  ${s.owners.map(o=>`<button type="button" class="td-owner-line" data-task-owner="${esc(o.name)||l10n("Non attribuée")}"
    aria-label="${esc(o.name)||l10n("Non attribuées")} · ${o.open} ${trHtml("ouvertes")} ${trHtml("dont")} ${o.late} ${trHtml("en retard ·")} ${o.done} ${trHtml("terminées")}">
    <span>${esc(o.name)||l10n("Non attribuées")}</span>
    <b>${o.open}<small>${trHtml("ouvertes")}</small></b><b ${o.late?'data-tone="late"':''}>${o.late}<small>${trHtml("en retard")}</small></b>
    <b>${o.done}<small>${trHtml("terminées")}</small></b>${icon('arrow')}</button>`).join('')}
 </section>`
}
function labelList(s){
 if(!s.labels.length)return ''
 return `<section class="td-panel td-labels">
  <h3>${icon('compare')}${trHtml("Par étiquette")}</h3>
  <p>${trHtml("Actions ouvertes sur le total de chaque étiquette. Une action peut en avoir plusieurs.")}</p>
  <div>${s.labels.map(tag=>`<button type="button" data-task-label="${esc(tag.name)}">
   <span class="task-chip">${esc(tag.name)}</span><b>${tag.open}/${tag.total}</b></button>`).join('')}</div>
 </section>`
}

export function taskDashboard(args){
 const s=taskSummary(args)
 return `<section class="task-dashboard" aria-label="${trHtml("Bilan des actions de l’exercice")} ${esc(args.exercise.id)}">
  ${s.total?metrics(s)+`<div class="td-pair">${calendar(s)}${focusList(s)}</div>
  <div class="td-pair">${ownerList(s)}${labelList(s)}</div>`:
  `<div class="td-panel td-clear">${icon('review')}<h3>${trHtml("Aucune action sur cet exercice")}</h3>
   <p>${trHtml("Le bilan se complétera à mesure que le Conseil ajoutera des actions au tableau.")}</p></div>`}
 </section>`
}
