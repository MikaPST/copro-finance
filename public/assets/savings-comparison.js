import {unitLabel} from './i18n.js'
import {t as l10n, trHtml} from './i18n.js'
import {state as S,api,esc,choices,icon,money,date,canEdit,notify} from './ui.js'
import {profile,categories,compareRows,difference,duration,periodStatus} from './dashboard-model.js'
import {euros,relative,sourceReferences,referenceLinks} from './dashboard-tables.js'
import {shortName,categoryIcon,normalize,quantity} from './finance-ui.js'

const label=p=>esc(p.exercise.id)
const color=n=>n<0?'green':n>0?'gold':'neutral'
const variation=({delta,percent})=>`<strong>${euros(delta)}</strong>${percent==null?'':`<small>${relative(percent)}</small>`}`
const baseline=(base,row)=>`${l10n("Dépenses")} ${base.exercise.id} · ${row.label}`

// Les colonnes « réalisé » du tableau de bord excluent déjà les travaux et les provisions.
// Un poste absent d’un des deux exercices ne donne jamais lieu à un calcul.
export function spendingChange(p,base){
 const a=p.exercise,b=base.exercise
 const rows=compareRows(categories(p,1),categories(base,1),{sort:'delta'})
 const alerts=[]
 const days=duration(a),otherDays=duration(b)
 if(days==null||otherDays==null)alerts.push(l10n('Dates à compléter.'))
 else if(days!==otherDays)alerts.push(`${l10n("Durées différentes (")}${otherDays} ${l10n("et")} ${days} ${l10n('jours')}).`)
 else if(a.start.slice(5)!==b.start.slice(5)||a.end.slice(5)!==b.end.slice(5))alerts.push(l10n('Les périodes couvrent des dates différentes dans l’année.'))
 if(!a.scope||!b.scope)alerts.push(l10n('Périmètre à préciser.'))
 else if(a.scope!==b.scope)alerts.push(l10n('Les périmètres déclarés diffèrent.'))
 if(a.actual_status==='Partiel'||b.actual_status==='Partiel')alerts.push(l10n('Les dépenses sont encore partielles.'))
 if(a.start&&b.end&&b.end>=a.start)alerts.push(l10n('La période de comparaison ne précède pas l’exercice ouvert.'))
 // Les noms anonymisés peuvent correspondre à des postes différents d’une publication à l’autre.
 if(p.totals.collective||base.totals.collective){
  for(const row of rows)if(/^(?:Autre poste|Poste \d+)(?: \(\d+\))?$| \(\d+\)$/.test(row.label)){
   row.delta=row.percent=null
   row.anonymous=true
  }
 }
 // Un crédit de référence rend le signe du pourcentage trompeur.
 const change=difference(p.numbers.actual,base.numbers.actual)
 if(base.numbers.actual<0)change.percent=null
 for(const row of rows)if(row.reference<0)row.percent=null
 return {rows,alerts,change}
}

export function savingsComparison(p,years){
 const others=years.filter(y=>y.id!==p.exercise.id)
 const prior=others.filter(y=>y.end&&p.exercise.start&&y.end<p.exercise.start).sort((a,b)=>b.end.localeCompare(a.end))[0]
 const options=others.map(y=>y.id)
 if(!prior)options.unshift(['',l10n("Choisir un exercice")])
 return `<section class="pat-comparison" aria-labelledby="saving-comparison">
  <div class="pat-compare-head"><h2 id="saving-comparison">${icon('compare')}${trHtml("Dépenses d’un exercice à l’autre")}</h2>
   ${others.length?`<label>${trHtml("Comparer à")}<select data-savings-year>${choices(options,prior?.id||'')}</select></label>`:''}
  </div>
  <div data-savings-body>${others.length?'':`<p>${trHtml("La comparaison sera disponible dès qu’un second exercice sera accessible.")}</p>`}</div>
 </section>`
}

function period(p){
 const {start,end,scope}=p.exercise
 const days=duration(p.exercise)
 return `<div><b>${label(p)}</b><strong>${money(p.numbers.actual)}</strong>
 <small>${days==null?trHtml("Dates à confirmer"):date(start)+' '+l10n('au')+' '+date(end)+' · '+days+' '+unitLabel(days,'jour')}</small>
 <small>${esc(scope)||trHtml("Périmètre à préciser")} · ${periodStatus(p.exercise,p.totals,false)}</small></div>`
}

function overview(p,base,{rows,alerts,change}){
 const up=rows.filter(r=>r.delta>0).length,down=rows.filter(r=>r.delta<0).length
 const missing=rows.filter(r=>r.delta==null).length
 const text=change.delta==null?'Dépenses à compléter':change.delta<0?'Baisse globale':change.delta>0?'Hausse globale':'Total inchangé'
 const summary=`<div class="pat-compare-totals">${period(base)}${period(p)}
   <div class="${color(change.delta)}"><b>${trHtml(text)}</b><div data-savings-delta>${variation(change)}</div>
   <small>${label(p)} ${trHtml("moins")} ${label(base)} ${trHtml("· Hors travaux et provisions")}</small></div>
  </div>
  ${alerts.length?`<p data-savings-warning>${esc(alerts.join(' '))} ${trHtml("Les montants ne sont pas annualisés.")}</p>`:''}`
 if(!rows.length)return summary+`<p>${trHtml("Aucune dépense ventilée par poste pour ces exercices.")}</p>`
 const filters=[['','Tous les postes',rows.length],['down','En baisse',down],['up','En hausse',up],['missing','Sans écart calculable',missing]]
 const options=filters.filter(([,,count])=>count).map(([id,title,count])=>[id,l10n(title)+' ('+count+')'])
 return summary+`<details data-savings-posts>
  <summary>${trHtml("Comparer par poste")} <span>${quantity(down,'baisse')} · ${quantity(up,'hausse')}</span></summary>
  <div class="pat-compare-head"><p>${trHtml("Une baisse reste à vérifier sur les factures. Le tiret indique une valeur indisponible.")}
    ${missing?trHtml('Les totaux incluent aussi les postes sans comparaison.'):''}
    ${rows.some(r=>r.reference!=null&&r.reference<=0)?trHtml('Le pourcentage exige une référence positive.'):''}
    ${rows.some(r=>r.anonymous)?trHtml('Les postes anonymisés ne sont pas rapprochés.'):''}</p>
   <select aria-label="${trHtml("Filtrer les variations")}" data-savings-filter>${choices(options)}</select>
  </div>
  <div data-savings-lines></div>
 </details>`
}

function amount(p,item,internal){
 const refs=internal&&item?referenceLinks(sourceReferences(p,item.lines),{singleLabel:'PDF'}):''
 return `<div><small>${label(p)}</small><b>${money(item?.n)}</b>${refs}</div>`
}

function line(p,base,r,i,internal,offer){
 return `<div class="pat-compare-line">
  <div>${categoryIcon(r.label)}<b>${esc(r.label)}</b></div>
  ${amount(base,r.base,internal)}${amount(p,r.current,internal)}
  <div class="${color(r.delta)}"><small>${trHtml("Écart")}</small>${variation(r)}
   ${offer?`<button type="button" data-study="${i}">${trHtml("Étudier la baisse")}</button>`:''}</div>
 </div>`
}

export function mountSavingsComparison(root,{p,entries,internal},view){
 const select=root.querySelector('[data-savings-year]')
 if(!select)return
 const body=root.querySelector('[data-savings-body]')
 const active=()=>root.isConnected&&S.data.view===view&&S.id===p.exercise.id&&S.page==='saving'
 const tracked=new Set(entries.filter(e=>e.d.period===p.exercise.id).map(e=>normalize(e.d.baseline)))
 let count=0,expanded=false
 async function load(){
  const request=++count,id=select.value
  const year=S.data.years.find(y=>y.id===id)
  const valid=()=>active()&&count===request
  expanded=body.querySelector('[data-savings-posts]')?.open??expanded
  if(!year||id===S.id){body.innerHTML=`<p>${trHtml("Choisissez un exercice pour le comparer à")} `+label(p)+'.</p>';return}
  body.innerHTML=`<p role="status">${trHtml("Lecture des dépenses de")} `+esc(id)+'…</p>'
  try{
   const data=await api('dashboard',null,null,{exercise:id})
   if(!valid())return
   if(data.exercise.id!==id||data.exercise.rev!==year.rev)throw Error(l10n("Cet exercice a changé. Actualisez la page."))
   const base=profile(data)
   const result=spendingChange(p,base),{rows}=result
   body.innerHTML=overview(p,base,result)
   const details=body.querySelector('[data-savings-posts]')
   if(!details)return
   const filter=details.querySelector('[data-savings-filter]'),slot=details.querySelector('[data-savings-lines]')
   const offer=r=>canEdit()&&base.exercise.end&&base.exercise.end<p.exercise.start&&r.delta<0&&r.amount>=0&&!tracked.has(normalize(baseline(base,r)))
   function draw(){
    const match=r=>({down:r.delta<0,up:r.delta>0,missing:r.delta==null})[filter.value]??true
    slot.innerHTML=rows.map((r,i)=>match(r)?line(p,base,r,i,internal,offer(r)):'').join('')
   }
   filter.onchange=draw
   details.ontoggle=()=>{if(details.open&&!slot.children.length)draw()}
   details.open=expanded
   slot.onclick=event=>{
    const button=event.target.closest('[data-study]')
    if(!button||!valid())return
    const r=rows[button.dataset.study]
    if(!r||!offer(r))return
    if(S.locked)return notify(l10n("Terminez l’enregistrement en cours avant de continuer."))
    S.handlers.form('saving',undefined,{status:'Estimé',title:shortName(r.label),period:p.exercise.id,baseline:baseline(base,r)})
   }
  }catch(error){
   if(!valid())return
   body.innerHTML=`<p role="alert">${esc(error.message)} <button type="button">${trHtml("Réessayer")}</button></p>`
   body.querySelector('button').onclick=load
  }
 }
 select.onchange=load
 load()
}
