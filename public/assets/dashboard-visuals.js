import {t as l10n, trHtml, locale} from './i18n.js'
import {esc,money,date,state as S} from './ui.js'
import {categories,versions,monthly} from './dashboard-model.js'
import {sourceLinks,rate,euros} from './dashboard-tables.js'

const sum=items=>items.reduce((s,d)=>s+d.n,0)
const short=s=>s.replace(/^\d+\s*·\s*/,'').replace(/^Énergie de chauffage et ECS$/,'Chauffage et eau chaude')
const proof=(p,lines)=>sourceLinks(p,lines,true)
const tabs=(key,choices,active,label)=>`<div class="viz-tabs" role="group" aria-label="${label}">${choices.map(([id,text])=>`<button type="button" data-mode="${key}" data-value="${id}" aria-pressed="${active===id}">${text}</button>`).join('')}</div>`
const portion=(n,total)=>total>0?(100*n/total).toLocaleString(locale,{maximumFractionDigits:1})+' %':'—'
function slices(p,mode){
 const idx=mode==='expenses'?1:p.budgetIndex
 const list=[...categories(p,idx)].map(([name,item])=>({name,...item})).sort((a,b)=>b.n-a.n)
 const total=p.budgets[idx]
 const valid=list.length>0&&total>0&&sum(list)===total&&list.every(item=>item.n>=0)
 return {list,total,valid}
}
function ring(items,total){
 let offset=0
 const arcs=items.map((d,i)=>{
  const fraction=100*d.n/total
  const gap=items.length===1?0:Math.min(.6,fraction*.12)
  const circle=`<circle class="sector hue-${i}" cx="60" cy="60" r="51" pathLength="100" stroke-dasharray="${fraction-gap} ${100-fraction+gap}" stroke-dashoffset="${-offset}" />`
  offset+=fraction
  return circle
 })
 const top=items.slice(0,3)
 return `<div class="share-ring"><svg viewBox="0 0 120 120" aria-hidden="true">${arcs.join('')}</svg>
 <div><b>${rate(sum(top)/total*100)}</b><small>${top.length===1?l10n("1 poste"):top.length+(" "+l10n("premiers postes"))}</small></div></div>`
}
function distribution(p,b,opt){
 const mode=opt.basis||'expenses'
 const {list,total,valid}=slices(p,mode)
 const other=b?slices(b,mode):null
 const subtitle=mode==='expenses'?l10n('Charges courantes'):p.budgetIndex==null?l10n('Budget de référence'):l10n('Budget '+versions[p.budgetIndex].toLowerCase())
 const controls=tabs('basis',[['expenses',l10n("Dépenses")],['budget',l10n("Budget")]],mode,l10n("Montants à répartir"))
 const head=`<div class="viz-top">${controls}<small>${esc(subtitle)}</small></div>`
 if(!list.length){
  const help=mode==='expenses'?l10n("Aucune dépense ventilée par poste pour cet exercice."):l10n("Aucun budget détaillé pour cet exercice.")
  const link=mode==='expenses'&&p.budgetIndex!=null&&p.totals.byCategory.some(r=>r.values[p.budgetIndex]!=null)?`<button type="button" class="viz-period" data-mode="basis" data-value="budget">${trHtml("Afficher la répartition du budget →")}</button>`:''
  const comparison=b?`<div class="viz-compare">${esc(b.exercise.id)} · ${other.total==null?l10n("Données non disponibles"):money(other.total)} ${trHtml("· Écart indisponible")}${proof(b,other.list.flatMap(d=>d.lines))}</div>`:''
  return head+`<div class="spread empty-spread"><div class="share-ring" aria-hidden="true"><svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="51" stroke-dasharray="4 3"/></svg><div><b>—</b></div></div>
   <div><strong>${trHtml("Données non disponibles")}</strong><p class="viz-note">${help}</p>${link}</div></div>${comparison}`
 }
 const positive=valid?list.filter(d=>d.n>0):list
 const groups=positive.slice(0,5).map(d=>({...d,items:[d]}))
 if(positive.length>5){
  const items=positive.slice(5)
  groups.push({name:l10n("Autres postes (")+items.length+')',n:sum(items),items})
 }
 const rows=groups.map(({name,n,items},i)=>{
  const detail=items.map(item=>{
   const info=p.totals.byCategory.find(r=>r.category===item.name)
   const extra=mode==='expenses'&&info?.delta!=null?`<span>${trHtml("Écart au budget")} ${euros(info.delta)}</span>${proof(p,p.lines[p.budgetIndex]?.filter(r=>r.category===item.name)||[])}`:''
   const ref=other?.list.find(r=>r.name===item.name)
   const comparison=b?`<span>${esc(b.exercise.id)} · ${money(ref?.n)}${ref?' · '+euros(item.n-ref.n):(" "+l10n("· non renseigné"))}</span>${proof(b,ref?.lines||[])}`:''
   return `<div class="viz-detail"><b>${esc(item.name)} · ${money(item.n)}</b>${proof(p,item.lines)}${extra}${comparison}</div>`
  }).join('')
  return `<details class="share-row"><summary><i class="hue-${i}"></i><span>${esc(short(name))}</span>${valid?`<small>${portion(n,total)}</small>`:''}<b>${money(n)}</b></summary>${detail}</details>`
 }).join('')
 const comparison=b?`<p class="viz-compare">${esc(b.exercise.id)} · ${money(other.total)}${other.total!=null&&total!=null?(" "+l10n("· Écart")+" ")+euros(total-other.total):(" "+l10n("· montant absent"))}</p>`:''
 return head+`<div class="spread">${valid?ring(groups,total):''}<div class="share-total"><small>${positive.length} ${!valid?(positive.length>1?trHtml("postes"):trHtml("poste")):mode==='expenses'?(positive.length>1?trHtml("postes de charges"):trHtml("poste de charges")):(positive.length>1?trHtml("postes financés"):trHtml("poste financé"))}</small>
 <b>${money(total)}</b><span>${valid?l10n("Ouvrez un poste pour voir le détail."):l10n("Répartition en pourcentage indisponible.")}</span></div></div>${comparison}<div class="share-rows">${rows}</div>`
}
const monthName=new Intl.DateTimeFormat(locale,{month:'short',year:'2-digit',timeZone:'UTC'})
const monthLong=new Intl.DateTimeFormat(locale,{month:'long',year:'numeric',timeZone:'UTC'})
const labelMonth=(key,format)=>key==='sans date'?l10n("Sans date"):format.format(new Date(key+'-01T00:00:00Z'))
const entryDetail=(p,lines)=>lines.map(d=>`<div class="month-line"><span>${date(d.date)} · ${esc(d.garageShare?l10n("Part des garages"):d.nature||d.type)} · ${esc(d.supplier)}</span><b>${money(d.amount)}</b>${proof(p,[d])}</div>`).join('')
function monthlyRows(p,series,b,base){
 const values=series.months.map(d=>d.n).filter(n=>n!=null)
 const high=Math.max(0,...values),low=Math.min(0,...values),range=high-low||1
 const zero=-100*low/range
 const align=base&&series.months.length<=12&&base.months.length<=12
 return series.months.map(({key,n,lines})=>{
  const label=esc(labelMonth(key,monthName)),full=esc(labelMonth(key,monthLong))
  const width=Math.abs(n||0)*100/range
  const style=n<0?'refund':n>0&&n===high?'peak':'charge'
  const other=align&&key!=='sans date'?base.months.find(d=>d.key.slice(5)===key.slice(5)):null
  const bar=`<svg class="month-track" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
   ${n?`<rect class="${style}" x="${n<0?zero-width:zero}" width="${width}" height="8" rx="1"/>`:''}
   ${low<0?`<line x1="${zero}" x2="${zero}" y1="0" y2="8"/>`:''}</svg>`
  const ref=align?`<b class="month-ref">${money(other?.n)}</b>`:''
  const row=`<span>${label}</span>${bar}<b class="${style}">${money(n)}</b>${ref}`
  if(!lines.length&&!other?.lines.length)return `<div class="month-summary${n==null?' unposted':''}" title="${full} · ${n==null?l10n("aucune écriture"):money(n)}">${row}</div>`
  return `<details class="month-row"><summary class="month-summary" title="${full} · ${trHtml("voir les écritures")}">${row}</summary>
  <div class="month-detail">${entryDetail(p,lines)}${other?.lines.length?`<b>${esc(b.exercise.id)}${n!=null?(" "+l10n("· Écart")+" ")+euros(n-other.n):''}</b>${entryDetail(b,other.lines)}`:''}</div></details>`
 }).join('')
}
function reconciliation(p,mode,series){
 if(mode==='all'||p.totals.collective)return ''
 const rows=mode==='before'?[...series.rows,...series.transfers]:series.rows
 if(!rows.some(d=>d.amount<0))return ''
 const groups=new Map()
 const whole=mode==='residence'
 for(const d of rows){
  const key=d.garageShare&&!whole?l10n("Part des garages individuels"):
   d.nature==='Ventilation interne'?l10n("Transferts internes"):
   d.nature==='Estimation créditrice'?l10n("Crédits estimés"):
   d.amount<0?l10n("Avoirs et régularisations"):l10n("Montants au débit")
  if(!groups.has(key))groups.set(key,{n:0,lines:[]})
  const g=groups.get(key)
  g.n+=d.amount
  g.lines.push(d)
 }
 const detail=(label,n,lines)=>`<div class="bridge-line"><span>${label}</span><b>${money(n)}</b>${proof(p,lines)}</div>`
 const total=series.total+(mode==='before'?series.transfer:0)
 const target=p.current.filter(d=>d.accountCode==='60203000')
 const counterpart=!whole&&series.transfer&&target.length&&target.reduce((s,d)=>s+d.amount,0)===-series.transfer?
  `<p>${trHtml("Les")} ${money(-series.transfer)} ${trHtml("sont portés au compte des garages individuels. Le total de la résidence reste inchangé.")}${proof(p,target)}</p>`:''
 const credit=groups.has(l10n('Crédits estimés'))?`<p>${trHtml("Les crédits estimés réduisent les charges comptables. Leur remboursement reste à confirmer.")}</p>`:''
 return `<details class="bridge"><summary>${trHtml("Comment retrouver le total")} ${whole?l10n("de la résidence"):l10n("net du parking")} ?</summary>
 ${[...groups].sort((a,b)=>b[1].n-a[1].n).map(([name,g])=>detail(name,g.n,g.lines)).join('')}
 <div class="bridge-line"><strong>${whole?l10n("Électricité de la résidence"):l10n("Net parking")}</strong><b>${money(total)}</b></div>${credit}${counterpart}</details>`
}
export function electricityPlan(p){
 const rows=[...categories(p,p.budgetIndex)].filter(([name])=>/^(602(?:\s|·|-)|électricité$)/iu.test(name.trim()))
 if(!rows.length)return null
 return {n:rows.reduce((s,[,row])=>s+row.n,0),lines:rows.flatMap(([,row])=>row.lines)}
}
function planHistory(p,b,power,history){
 const periods=b?[p,b]:history||[p]
 const plans=periods.map(period=>({period,plan:electricityPlan(period)})).filter(d=>d.plan)
 if(plans.length<2)return b?`<p class="viz-note">${trHtml("Budget d’électricité absent sur la période de comparaison.")}</p>`:''
 const max=Math.max(1,...plans.map(d=>Math.abs(d.plan.n)))
 const rows=plans.map(({period,plan})=>{
  const id=period.exercise.id
  return `<details class="plan-row"><summary><span>${esc(id)}</span><progress aria-label="${trHtml("Budget d’électricité")} ${esc(id)}" max="${max}" value="${Math.abs(plan.n)}"></progress><b>${money(plan.n)}</b></summary>
  <div>${trHtml("Budget "+versions[period.budgetIndex].toLowerCase())} · ${period.exercise.start?date(period.exercise.start)+' '+trHtml('au')+' '+date(period.exercise.end):l10n("Dates à vérifier")}${proof(period,plan.lines)}</div></details>`
 }).join('')
 const delta=b?`<p>${trHtml("Écart entre les budgets d’électricité")} <b>${euros(power.n-plans[1].plan.n)}</b></p>`:''
 return `<div class="plan-trend"><h4>${trHtml("Budgets annuels d’électricité")}</h4>${rows}${delta}</div>`
}
function powerView(p,b,history){
 const title=l10n("Budget d’électricité de la résidence")
 const power=electricityPlan(p)
 if(!power){
  const base=b&&electricityPlan(b)
  const ref=b?`<div class="viz-compare">${esc(b.exercise.id)} · ${money(base?.n)} ${trHtml("· Écart indisponible")}${proof(b,base?.lines||[])}</div>`:''
  return {title,html:`<p class="viz-empty">${trHtml("Données non disponibles")}</p>`+ref}
 }
 const budget=`<div class="power-plan"><small>${trHtml("Budget annuel d’électricité · résidence entière")}</small><strong>${money(power.n)}</strong>${p.numbers.reference>0?`<span>${portion(power.n,p.numbers.reference)} ${trHtml("du budget de la résidence")}</span>`:''}${proof(p,power.lines)}</div>`
 return {title,html:budget+planHistory(p,b,power,history)+`<p class="viz-note">${trHtml("Le budget annuel ne permet pas de déduire un coût par mois.")}</p>`}
}
function monthlyView(p,b,mode){
 const series=monthly(p,mode)
 const base=b?monthly(b,mode):null
 const choices=[['before',l10n("Avant répartition")],['net',l10n("Net parking")],['residence',l10n("Toute la résidence")]]
 const showPower=mode!=='all'
 const controls=showPower?tabs('scope',choices,mode,l10n("Périmètre de l’électricité")):''
 const title=mode==='residence'?l10n("Électricité de la résidence"):mode==='all'?l10n("Dépenses par mois"):l10n("Électricité du parking")
 const header=`<div class="viz-top">${controls}<b class="month-total">${money(series.total)}</b></div>`
 const compare=b?`<div class="viz-compare">${esc(b.exercise.id)} · ${money(base.total)}${base.total!=null&&series.total!=null?(" "+l10n("· Écart")+" ")+euros(series.total-base.total):(" "+l10n("· comparaison indisponible"))}${proof(b,base.rows)}</div>`:''
 if(series.total==null){
  const legacy=p.initial.charts?.electricchart
  if(mode==='before'&&legacy?.length&&!p.entries&&!b){
   const max=Math.max(1,...legacy.map(d=>Math.abs(d[1]||0)))
   const list=legacy.map(([label,n])=>`<div class="month-summary"><span>${esc(label)}</span><progress max="${max}" value="${Math.abs(n||0)}" aria-label="${esc(label)}"></progress><b>${money(n==null?null:Math.round(n*100))}</b></div>`).join('')
   return {title,html:controls+`<p>${trHtml("Relevé initial avant réaffectation aux garages.")}</p>${list}`}
  }
  const available=S.data.years.filter(e=>e.id!==p.exercise.id&&e.actual_status==='Approuvé')
  const link=available.map(e=>`<button type="button" class="viz-period" data-period="${esc(e.id)}">${trHtml("Voir")} ${esc(e.id)} ${trHtml("sur cette carte →")}</button>`).join('')
  const referenceMonths=base?.total!=null?`<div class="months">
   <h4>${trHtml("Écritures par mois ·")} ${esc(b.exercise.id)}</h4>
   ${monthlyRows(b,base)}
   <p class="viz-note">${trHtml("Les montants suivent le mois d’écriture. Un tiret indique un mois sans écriture.")}</p>
   </div>`:''
  const missing=`<div class="viz-unavailable"><strong>${trHtml("Données non disponibles")}</strong><small>${showPower?l10n("Aucune écriture d’électricité pour ce périmètre."):l10n("Aucune dépense enregistrée.")}</small></div>`
  const tracks=referenceMonths||`<div class="months">${monthlyRows(p,series)}</div>`
  return {title,html:header+compare+missing+tracks+link}
 }
 const showRef=base&&series.months.length<=12&&base.months.length<=12
 const headings=showRef?`<div class="month-summary month-heading"><span>${trHtml("Mois")}</span><span></span><b>${esc(p.exercise.id)}</b><b>${esc(b.exercise.id)}</b></div>`:''
 const transfer=series.hasTransfer&&['before','net'].includes(mode)?`<div class="transfer">${mode==='before'?l10n("Part des garages"):l10n("Avant répartition")} <b>${money(mode==='before'?series.transfer:series.total-series.transfer)}</b> · ${mode==='before'?l10n("Net parking"):l10n("Part des garages")} <b>${money(mode==='before'?series.total+series.transfer:series.transfer)}</b> ${proof(p,series.transfers)}</div>`:''
 const proofList=transfer?'':proof(p,series.rows)
 const note=l10n("Mois d’écriture")+(showPower?l10n(", distinct du mois de consommation"):'')+'. '+(series.months.some(d=>d.n==null)?(l10n("Un tiret indique un mois sans écriture.")+" "):'')+
  (p.totals.collective?(series.rows.length?l10n("Seules les écritures partagées sont détaillées."):l10n("Montants mensuels sans détail des factures.")):l10n("Ouvrez un mois pour voir les pièces."))
 return {title,html:header+compare+`<div class="months${showRef?' with-base':''}">${headings}${monthlyRows(p,series,b,base)}</div>${transfer}${proofList}<p class="viz-note">${note}</p>${reconciliation(p,mode,series)}`}
}
export function visual(key,p,b,opt,history){
 if(key==='monthly')return monthlyView(p,b,opt.scope||'before')
 if(key==='allMonths')return monthlyView(p,b,'all')
 if(key==='power')return powerView(p,b,history)
 return {title:l10n("Répartition par poste"),html:distribution(p,b,opt)}
}
export function gauge(value){
 if(value==null)return ''
 const filled=Math.min(100,Math.max(0,value))
 return `<svg class="execution-ring" viewBox="0 0 42 42" aria-hidden="true"><circle cx="21" cy="21" r="16"/><circle cx="21" cy="21" r="16" pathLength="100" stroke-dasharray="${filled} 100"/></svg>`
}
