import {unitLabel} from './i18n.js'
import {t as l10n, locale} from './i18n.js'
export const cards={
 distribution:['Répartition par poste','visual'],monthly:['Électricité du parking','visual'],
 allMonths:['Dépenses par mois','visual'],power:['Budget d’électricité de la résidence','visual'],
 reference:['Budget de référence','money'],over:['Postes en dépassement','count'],excess:['Dépassements cumulés','money'],
 funded:['Postes budgétés','count'],concentration:['Part des 3 premiers','rate'],revision:['Révision du budget','money'],
 initial:['Budget initial','money'],actual:['Dépenses','money'],revised:['Budget révisé','money'],proposed:['Budget proposé','money'],
 workBudget:['Travaux · budget voté','money'],
 voted:['Budget voté','money'],variance:['Écart au budget','money'],execution:['Budget consommé','rate'],works:['Travaux · dépenses','money'],
 review:['Revue des comptes','rate','review'],done:['Sujets traités','count','review'],questions:['Questions ouvertes','count','question'],
 high:['Priorités hautes','count','question'],actions:['Actions ouvertes','count','action'],
 documents:['Documents récents','list','document'],due:['Prochaines échéances','list','action'],focus:['Points de vigilance','list','question'],
 trajectory:['Trajectoire budgétaire','chart','budget'],costs:['Dépenses par poste','chart','expense'],
 posts:['Comparaison par poste','table'],breakdown:['Ventilation du réalisé','table']
}

// Les cinq positions sont celles de Finance::totals. Les montants restent en centimes.
export const versions=['Initial','Réalisé','Révisé','Proposé','Voté']
export function votable(t){
 const index=t.referenceIndex??(t.budgets[3]!=null?3:null)
 const revision=index===2&&(t.evidence?.initialVote||t.evidence?.proposalVote)
 if(![0,2,3].includes(index)||(t.budgets[4]!=null&&!revision))return null
 return {index,version:versions[index],amount:t.budgets[index]}
}
export function difference(current,base){
 if(current==null||base==null)return {delta:null,percent:null}
 const delta=current-base
 return {delta,percent:base===0?null:delta/base*100}
}
export const ratio=(n,d)=>n==null||!d?null:n/d*100
const recordData=(view,kind)=>(view.records[kind]||[]).map(r=>({...r.data,id:r.id}))
const byLabel=new Intl.Collator('fr',{numeric:true,sensitivity:'base'})
export function profile(view){
 const {exercise,totals,initial}=view
 const budgets=totals.budgets
 const budgetIndex=totals.referenceIndex
 const baseline=budgetIndex===null?null:budgets[budgetIndex]
 const topics=[...initial.items,...recordData(view,'question')]
 const open=topics.filter(q=>view.fields[q.id+':status']?.value!=='Traité')
 const focus=open.filter(q=>q.priority==='Haute')
 const actions=recordData(view,'action').filter(d=>d.status!=='Terminé')
 const due=[...actions,...recordData(view,'contract')].filter(d=>d.due).sort((a,b)=>a.due.localeCompare(b.due))
 const documents=recordData(view,'document')
 const expenses=recordData(view,'expense').filter(d=>d.type!=='Provision')
 const current=expenses.filter(d=>!d.work)
 const projects=recordData(view,'work').filter(d=>['Voté','En cours','Terminé'].includes(d.status)&&d.amount!=null)
 const budgetRows=recordData(view,'budget')
 const lines=versions.map((v,i)=>i===1?current:budgetRows.filter(d=>d.version===v))
 for(const [to,from] of Object.entries(totals.aliases||{}))lines[to]=lines[from]
 const done=topics.length-open.length
 const comparable=totals.byCategory.filter(r=>r.delta!=null)
 const overruns=comparable.filter(r=>r.delta>0).sort((a,b)=>b.delta-a.delta)
 const planned=budgetIndex==null?[]:totals.byCategory.filter(r=>r.values[budgetIndex]!=null)
 const numbers={
  workBudget:totals.collective?totals.collective.workBudget:projects.length?projects.reduce((n,d)=>n+d.amount,0):null,
  over:comparable.length?overruns.length:null,excess:comparable.length?overruns.reduce((sum,r)=>sum+r.delta,0):null,
  funded:planned.length?planned.filter(r=>r.values[budgetIndex]>0).length:null,
  concentration:planned.length&&baseline>0?ratio(planned.map(r=>r.values[budgetIndex]).sort((a,b)=>b-a).slice(0,3).reduce((a,b)=>a+b,0),baseline):null,
  revision:difference(budgets[2],budgets[0]).delta,
  reference:baseline,initial:budgets[0],actual:budgets[1],revised:budgets[2],proposed:budgets[3],voted:budgets[4],
  variance:difference(budgets[1],baseline).delta,execution:ratio(budgets[1],baseline),works:totals.works,
  review:ratio(done,topics.length),done,questions:open.length,high:focus.length,actions:actions.length,
  documents:documents.length,due:due.length
 }
 return {exercise,totals,initial,comparable,overruns,budgets,budgetIndex,numbers,lines,done,topics,open,focus,documents,due,
  workLines:expenses.filter(d=>d.work),projects,current,entries:totals.collective?.entries??current.length}
}
export function metricSources(p,key){
 if(key==='actual'&&p.exercise.actual_status==='Approuvé'&&p.totals.evidence?.accountsApproval)return [...p.current,p.totals.evidence.accountsApproval]
 const fact=metricEvidence(p,key)
 if(fact)return [fact]
 const decision=p.totals.evidence?.revisionVote
 if(decision){
  if(key==='revision')return [...p.lines[0],decision]
  if(key==='revised'||(key==='reference'&&p.budgetIndex===2))return [decision]
 }
 const idx=['initial','actual','revised','proposed','voted'].indexOf(key)
 if(idx!==-1)return p.lines[idx]
 if(key==='over'||key==='excess'){
  const names=new Set(p.overruns.map(r=>r.category))
  const rows=[...p.current,...(p.lines[p.budgetIndex]||[])]
  return names.size?rows.filter(d=>names.has(d.category)):p.comparable.length?rows:[]
 }
 if(key==='revision')return [...p.lines[0],...p.lines[2]]
 if(['funded','concentration'].includes(key))return p.lines[p.budgetIndex]||[]
 if(key==='reference')return p.lines[p.budgetIndex]||[]
 if(key==='questions')return p.open
 if(key==='review')return p.topics
 if(key==='done')return p.topics.filter(d=>!p.open.includes(d))
 if(key==='works')return p.workLines
 if(key==='workBudget')return p.projects
 if(key==='high')return p.focus
 if(key==='execution'||key==='variance')return [...p.current,...(p.lines[p.budgetIndex]||[])]
 return []
}
// Une absence documentée est affichable, mais ne participe jamais à un calcul.
export function metricEvidence(p,key){
 const proof=p.totals.evidence
 if(!proof)return null
 if(key==='voted'&&proof.initialVote)return proof.initialVote
 if(key==='voted'&&proof.proposalVote)return proof.proposalVote
 if(key==='initial'&&proof.proposalInitial)return proof.proposalInitial
 if(key==='voted'&&proof.revisionVote)return proof.revisionVote
 if(key==='initial'&&proof.voteInitial)return proof.voteInitial
 if(key==='initial'&&proof.originalBudget)return {...proof.originalBudget,detail:l10n("Total voté avant la révision, sans répartition par poste.")}
 if(key==='proposed'&&(proof.voteProposal||proof.revisionProposal))return proof.voteProposal||proof.revisionProposal
 if(p.numbers[key]!=null)return null
 if(key==='revised'&&proof.noRevision)return {...proof.noRevision,label:l10n("Aucune révision identifiée"),detail:l10n("Le budget voté reste la référence.")}
 if(key==='revision'&&proof.noRevision)return {...proof.noRevision,label:l10n("Sans objet"),detail:l10n("Aucun budget révisé à comparer.")}
 if(key==='proposed'&&proof.proposalOptions)return {...proof.proposalOptions,label:l10n("Plusieurs estimations"),detail:l10n("Les pièces présentent plusieurs hypothèses.")}
 if(['workBudget','works'].includes(key)&&proof.noWorks)return {...proof.noWorks,label:l10n("Sans objet"),detail:l10n("Annexes 4 et 5 · Hors charges courantes")}
 return null
}
export function categories(p,version){
 const map=new Map()
 if(version==null)return map
 for(const row of p.totals.byCategory){
  const n=row.values[version]
  if(n!=null)map.set(row.category,{n,lines:[]})
 }
 for(const d of p.lines[version])map.get(d.category)?.lines.push(d)
 return map
}
export function duration(e){
 if(!e.start||!e.end)return null
 return 1+(Date.parse(e.end)-Date.parse(e.start))/86400000
}
export function periodStatus(e,t,includeDuration=true){
 const length=duration(e)
 const nature=t.budgets[1]==null?'Réalisé absent':e.actual_status==='Approuvé'?'Réalisé approuvé':
  e.actual_status==='Partiel'?'Réalisé partiel':'Réalisé à vérifier'
 return includeDuration?l10n(nature)+' · '+(length==null?l10n('durée inconnue'):length+' '+unitLabel(length,'jour')):l10n(nature)
}
export function breakdown(p,group,category,supplier,compare=false){
 const map=new Map()
 const aggregate=p.totals.collective
 if(aggregate){
  if(group==='category'){
   for(const [label,row] of categories(p,1))map.set(label,{...row,count:aggregate.counts[label]})
  }else if(group==='month'||group==='quarter'){
   for(const [month,data] of Object.entries(aggregate.months)){
    const key=periodLabel(month==='sans date'?null:month+'-01',group,compare)
    if(!map.has(key))map.set(key,{n:0,count:0,lines:[]})
    const row=map.get(key)
    row.n+=data.all
    row.count+=data.entries
   }
  }
  return map
 }
 for(const d of p.current){
  if(category&&category!==d.category||supplier&&supplier!==d.supplier)continue
  const key=group==='month'||group==='quarter'?periodLabel(d.date,group,compare):d[group]
  if(!map.has(key))map.set(key,{n:0,lines:[]})
  const row=map.get(key)
  row.n+=d.amount
  row.lines.push(d)
 }
 return map
}
function periodLabel(date,group,compare){
 if(!date)return 'Date absente'
 const month=Number(date.slice(5,7))
 const label=group==='month'?date.slice(5,7)+' · '+new Intl.DateTimeFormat(locale,{month:'long',timeZone:'UTC'}).format(new Date(date)):'T'+Math.ceil(month/3)
 return compare?label:date.slice(0,4)+' · '+label
}
export function compareRows(a,b,opts){
 const rows=[]
 for(const label of new Set([...a.keys(),...b.keys()])){
  const current=a.get(label),base=b.get(label)
  const {delta,percent}=difference(current?.n,base?.n)
  if(opts.search&&!label.toLocaleLowerCase('fr').includes(opts.search.toLocaleLowerCase('fr')))continue
  if(opts.show==='missing'&&delta!=null||opts.show==='over'&&!(delta>0)||opts.show==='under'&&!(delta<0))continue
  rows.push({label,current,base,amount:current?.n,reference:base?.n,delta,percent})
 }
 const {sort='label',dir=1}=opts
 return rows.sort((a,b)=>{
  if(sort==='label')return byLabel.compare(a.label,b.label)*dir
  if(a[sort]==null||b[sort]==null)return Number(a[sort]==null)-Number(b[sort]==null)
  return (a[sort]-b[sort])*dir||byLabel.compare(a.label,b.label)
 })
}

// La catégorie 602 couvre toute la résidence. Seul le sous-compte du parking
// ou un poste explicitement libellé comme tel permet de l'isoler.
export const isParking=d=>d.accountCode?d.accountCode==='60201500':/^électricité (du )?parking$/iu.test(d.category?.trim())
export const isPower=d=>d.accountCode?d.accountCode.startsWith('602'):isParking(d)||/^(602[\s·-]|électricité$)/iu.test(d.category?.trim())
export function monthly(p,scope){
 const match=scope==='all'?()=>true:scope==='residence'?isPower:isParking
 const source=p.current.filter(match)
 const transfers=source.filter(d=>d.garageShare)
 const rows=source.filter(d=>scope!=='before'||!d.garageShare)
 const sum=ds=>ds.reduce((n,d)=>n+d.amount,0)
 const months=new Map()
 const add=key=>{if(!months.has(key))months.set(key,{key,n:null,lines:[]})}
 const {start,end}=p.exercise
 if(start&&end){
  const dt=new Date(start.slice(0,7)+'-01T00:00:00Z')
  const last=Date.parse(end)
  for(;dt.getTime()<=last;dt.setUTCMonth(dt.getUTCMonth()+1))add(dt.toISOString().slice(0,7))
 }
 for(const d of rows){
  const key=d.date?.slice(0,7)||'sans date'
  add(key)
  months.get(key).lines.push(d)
 }
 const aggregate=p.totals?.collective?.months
 if(aggregate)for(const key of Object.keys(aggregate))add(key)
 for(const m of months.values()){
  m.lines.sort((a,b)=>(a.date||'').localeCompare(b.date||''))
  if(aggregate)m.n=aggregate[m.key]?.[scope]??null
  else if(m.lines.length)m.n=sum(m.lines)
 }
 const series=[...months.values()].sort((a,b)=>a.key.localeCompare(b.key))
 const total=series.reduce((n,m)=>m.n==null?n:(n??0)+m.n,null)
 const shares=aggregate?Object.values(aggregate).filter(d=>d.garages!=null):null
 return {months:series,rows,transfers,total,hasTransfer:!!(shares??transfers).length,
  transfer:shares?shares.reduce((n,d)=>n+d.garages,0):sum(transfers)}
}
