import {t as l10n} from './i18n.js'
import {profile} from './dashboard-model.js'
import {normalize,alphabet,shortName} from './finance-ui.js'
import {date,money} from './ui.js'
import {contractLeads} from './contract-leads.js'

export const workSteps=['À étudier','Voté','En cours','Terminé']
const add=lines=>lines.length?lines.reduce((n,d)=>n+d.amount,0):null
const mostRecent=(a,b)=>b.data.date.localeCompare(a.data.date)
export const parisDay=()=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Paris',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date())

// Les rappels utilisent l’échéance saisie, jamais une échéance déduite du texte du préavis.
export function deadline(due,today){
 const days=Math.round((Date.parse(due)-Date.parse(today))/86400000)
 const label=days<0?l10n("Échéance passée"):days===0?l10n("Aujourd’hui"):days===1?l10n("Demain"):days<=30?l10n("Dans {jours} jours").replace('{jours}',days):l10n("À venir")
 return {key:days<0?'past':days<=30?'soon':'later',label}
}
function grouped(rows,key){
 const groups=new Map()
 for(const r of rows){
  const k=r.data[key]
  if(!groups.has(k))groups.set(k,[])
  groups.get(k).push(r)
 }
 for(const values of groups.values())values.sort(mostRecent)
 return groups
}
function terms(d){
 return [d.title,d.supplier,d.period,d.baseline,d.method,d.decision,d.status,d.source,d.reference,
  d.date,d.due,d.renewal,d.notice,date(d.date||d.due),money(d.amount)]
}

export function prepareAssets(view,kind,internal,today=parisDay()){
 const p=profile(view),records=view.records
 const items=records[kind]||[]
 const quotes=kind==='work'&&internal?grouped(records.quote||[],'work'):new Map()
 const prices=kind==='contract'&&internal?grouped(records.price||[],'contract'):new Map()
 const expenses=kind==='work'?grouped((records.expense||[]).filter(r=>r.data.work&&r.data.type!=='Provision'),'work'):new Map()
 const partial=!internal&&p.totals.collective?.workEntries!=null&&p.totals.collective.workEntries!==p.workLines.length
 const entries=items.map(row=>{
  const {id,data:d}=row
  const children=quotes.get(id)||prices.get(id)||[]
  const tickets=expenses.get(id)||[]
  const search=normalize([d,...children.map(r=>r.data),...tickets.map(r=>r.data)].flatMap(terms).join(' '))
  const entry={row,id,d,children,tickets,search,key:d.status,amount:d.amount}
  if(kind==='contract'){
   const due=deadline(d.due,today)
   return {...entry,...due,amount:children[0]?.data.amount}
  }
  if(kind==='work'){
   const voted=d.status!=='À étudier'?d.amount:null
   const accepted=add(children.filter(r=>r.data.accepted).map(r=>r.data))
   const cost=p.totals.projects?.[id]??null
   return {...entry,voted,accepted,cost,partial,amount:voted,
    remaining:voted!=null&&accepted!=null?voted-accepted:null,
    delta:!partial&&voted!=null&&cost!=null?cost-voted:null}
  }
  return entry
 })
 const byStatus=status=>entries.filter(item=>item.key===status).map(item=>item.d)
 const realized=byStatus('Réalisé'),estimated=byStatus('Estimé')
 return {p,entries,kind,internal,today,view,
  realized:add(realized),estimated:add(estimated),done:realized.length,
  accepted:kind==='work'&&internal?add(entries.flatMap(e=>e.children.filter(r=>r.data.accepted).map(r=>r.data))):null,
  soon:byStatus('soon').length,past:byStatus('past').length,
  next:entries.filter(e=>e.key==='soon').map(e=>e.d.due).sort()[0]}
}

export function selectAssets(entries,{query,status,sort}){
 const words=normalize(query).split(/\s+/)
 const results=entries.filter(item=>(!status||status===item.key)&&words.every(word=>item.search.includes(word)))
 const byTitle=(a,b)=>alphabet.compare(a.d.title,b.d.title)
 return results.sort((a,b)=>{
  switch(sort){
   case 'recent':return b.d.date.localeCompare(a.d.date)||byTitle(a,b)
   case 'due':return a.d.due.localeCompare(b.d.due)||byTitle(a,b)
   case 'supplier':return alphabet.compare(a.d.supplier,b.d.supplier)||byTitle(a,b)
   case 'amount':return (b.amount??-Infinity)-(a.amount??-Infinity)||byTitle(a,b)
   case 'name':return byTitle(a,b)
   default:return workSteps.indexOf(a.key)-workSteps.indexOf(b.key)||byTitle(a,b)
  }
 })
}

// Ces pistes ouvrent une vérification manuelle et n'alimentent aucun total.
export function suggestions({kind,internal,p,entries,view}){
 if(!internal||kind==='work')return []
 if(kind==='saving'){
  const observed=new Set(p.current.map(d=>d.category))
  const tracked=new Set(entries.filter(e=>e.d.period===p.exercise.id).map(e=>normalize(e.d.baseline)))
  return p.comparable.filter(r=>r.delta<0&&observed.has(r.category)&&r.values[p.budgetIndex]>0&&r.values[1]>=0
    &&!tracked.has(normalize('Budget de référence · '+r.category)))
   .sort((a,b)=>a.delta-b.delta).slice(0,4)
   .map(r=>({name:shortName(r.category),category:r.category,actual:r.values[1],budget:r.values[p.budgetIndex],gap:-r.delta}))
 }
 return contractLeads(view,entries,p.current)
}
