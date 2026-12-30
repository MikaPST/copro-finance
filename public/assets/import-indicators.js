import {t as l10n, trHtml} from './i18n.js'
import {button,enabled,esc,icon,money,questionPage} from './ui.js'
import {cards,profile,metricEvidence,metricSources,monthly} from './dashboard-model.js'
import {rate,sourceReferences} from './dashboard-tables.js'

// Le bilan reprend les calculs des cartes. Les décisions et le travail du Conseil
// sont séparés des valeurs chiffrées, sans supposer qu'il existe un budget révisé.
const groups=[
 [l10n("Charges courantes"),['reference','actual','variance','execution']],
 [l10n("Répartition par poste"),['funded','concentration','over','excess']],
 [l10n("Versions du budget"),['initial','voted','proposed','revised','revision']],
 [l10n("Électricité"),['before','net','residence']],
 [l10n("Travaux"),['workBudget','works']]
]
const scopes={before:l10n("Parking avant répartition"),net:l10n("Parking net"),residence:l10n("Résidence, parking inclus")}
function needed(p,key){
 const n=p.numbers
 if(['variance','execution'].includes(key)){
  if(n.reference==null&&n.actual==null)return l10n("Budget et dépenses")
  if(n.reference==null)return l10n("Budget de référence")
  if(n.actual==null)return l10n("État des dépenses")
  return l10n("Taux impossible avec un budget nul")
 }
 if(['over','excess'].includes(key))return l10n("Budget et dépenses sur les mêmes postes")
 if(key==='concentration'&&n.reference!=null&&n.reference<=0)return l10n("Budget positif nécessaire")
 if(key==='concentration')return l10n("Budget par poste")
 if(key==='revision')return n.initial==null?(n.revised==null?l10n("Budget initial et révisé"):l10n("Budget initial")):l10n("Budget révisé")
 return help[key][0]
}
const formatted=(kind,n)=>kind==='rate'?rate(n):kind==='money'?money(n):String(n)
export function indicatorState(view){
 const p=profile(view)
 const values=groups.flatMap(([,keys])=>keys.map(key=>{
  const series=scopes[key]?monthly(p,key):null
  const [label,kind]=series?[scopes[key],'money']:cards[key]
  const n=series?series.total:p.numbers[key]
  const explanation=n==null?metricEvidence(p,key)?.label:null
  const value=n!=null?formatted(kind,n):explanation||needed(p,key)
  const sources=series?series.rows:metricSources(p,key)
  const status=n!=null?'number':explanation?'explained':'missing'
  return [key,{label:series?label:l10n(label),n,value,sources,status}]
 }))
 return {p,values:Object.fromEntries(values)}
}
// Les 18 indicateurs financiers forment le dénominateur. Les compteurs du
// Conseil sont suivis séparément et un montant nul est bien une valeur calculée.
const themes={
 reference:['expense','green'],funded:['compare','blue'],initial:['budget','purple'],
 before:['power','gold'],workBudget:['tools','coral']
}
const glyphs={
 power:'M14 2 4 14h7l-1 8 10-13h-7z',
 tools:'M20 6l-4 4-2-2 4-4a6 6 0 0 0-8 7l-7 7 3 3 7-7a6 6 0 0 0 7-8Z',
 chevron:'M6 9l6 6 6-6',file:'M14 2H5v20h14V7l-5-5v5h5M9 12h6M9 16h4',
 check:'M5 12l5 5 9-10',all:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z'
}
const glyph=name=>glyphs[name]?`<svg aria-hidden="true" viewBox="0 0 24 24"><path d="${glyphs[name]}"/></svg>`:icon(name)
const statusText={number:l10n("Calculé"),explained:l10n("Justifié"),missing:l10n("À compléter")}
const statusIcon={number:'check',explained:'review',missing:'clock'}
const marker=(status,label=true)=>`<span class="indicator-marker ${status}" title="${statusText[status]}">${glyph(statusIcon[status])}${label?`<span class="indicator-sr">${statusText[status]} · </span>`:''}</span>`
const many=(n,single,plural)=>n+' '+(n>1?plural:single)
const help={
 reference:[l10n("Budget par poste"),l10n("Vérifiez le détail par poste dans le comparatif ou les annexes. Un projet seul ne fixe pas le budget de référence.")],
 actual:[l10n("Relevé ou factures"),l10n("Intégrez les lignes du relevé de dépenses ou les factures vérifiées. Les appels de fonds individuels restent hors des charges.")],
 variance:[null,l10n("L’écart correspond aux dépenses courantes moins le budget de référence.")],
 execution:[null,l10n("Le taux compare les dépenses au budget de référence. Il faut un budget non nul.")],
 funded:[l10n("Budget par poste"),l10n("Le décompte retient les postes dont le budget de référence est positif.")],
 concentration:[null,l10n("La part des trois plus gros postes se calcule sur le budget de référence détaillé.")],
 over:[null,l10n("Seuls les postes où les dépenses dépassent le budget sont comptés. Il faut pouvoir comparer les mêmes postes.")],
 excess:[null,l10n("Seuls les dépassements des postes comparables sont additionnés.")],
 initial:[l10n("Tableau de départ"),l10n("Vérifiez le premier budget de l’exercice dans le tableau par poste ou les annexes de l’AG.")],
 voted:[l10n("PV et budget"),l10n("Rapprochez la résolution adoptée du tableau par poste. Vérifiez la période et le montant.")],
 proposed:[l10n("Projet de budget"),l10n("Relisez la proposition présentée à l’AG. Si plusieurs hypothèses subsistent, repérez la page du rapport qui les présente.")],
 revised:[l10n("Décision de l’AG"),l10n("Vérifiez le tableau révisé et la décision de l’AG. Si le budget n’a pas été révisé, repérez la page qui le confirme.")],
 revision:[null,l10n("Le calcul compare le budget révisé au budget initial. En l’absence de révision, consultez la ligne « Budget révisé ».")],
 before:[l10n("Relevé du parking"),l10n("Repérez les écritures d’électricité du parking avant la réaffectation aux garages.")],
 net:[l10n("Relevé du parking"),l10n("Vérifiez les dépenses d’électricité du parking et les éventuels montants réaffectés aux garages.")],
 residence:[l10n("Relevé ou factures"),l10n("Vérifiez les écritures d’électricité de toute la résidence, parking compris.")],
 workBudget:[l10n("PV de l’AG"),l10n("Vérifiez le montant adopté pour chaque chantier. En l’absence de travaux, contrôlez les annexes 4 et 5.")],
 works:[l10n("Factures de travaux"),l10n("Rattachez les factures aux chantiers concernés. Un montant voté ne prouve pas qu’il a été dépensé.")]
}

// Les lignes sans pièce propre dépendent d’autres indicateurs. Réutiliser les
// montants du tableau de bord, sans refaire les calculs dans le bilan.
function calculation(key,n){
 if(key==='variance')return `${l10n("Dépenses (")}${money(n.actual)}${l10n(") moins budget de référence (")}${money(n.reference)}${l10n("). Un écart négatif indique des dépenses inférieures au budget.")}`
 if(key==='execution')return `${l10n("Les dépenses de")} ${money(n.actual)} ${l10n("sont rapportées au budget de référence de")} ${money(n.reference)}.`
 if(key==='revision')return `${l10n("Budget révisé (")}${money(n.revised)}${l10n(") moins budget initial (")}${money(n.initial)}).`
 if(!help[key][0]||key==='funded')return help[key][1]
 return ''
}

const toggleGroup=(name,open=false)=>`<button type="button" class="indicator-fold" aria-expanded="${open}" aria-label="${esc(name)}">${glyph('chevron')}</button>`
function council(n,summary){
 const items=[[l10n("Questions ouvertes"),n.questions,questionPage()],[l10n("Sujets traités"),n.done,questionPage('review')],[l10n("Priorités hautes"),n.high,questionPage()]]
 if(enabled('action'))items.push([l10n("Actions ouvertes"),n.actions,'action'])
 return `<section class="indicator-group indicator-council" data-tone="sage">
  <h3><span class="indicator-symbol">${icon('chat')}</span>${trHtml("Suivi du Conseil")}<small>${trHtml("Suivi manuel")}</small>${toggleGroup(l10n("Suivi du Conseil"))}</h3>
  ${items.map(([label,count,target])=>target?`<a href="#${target}"${summary?' data-act="close"':''}><span>${label}</span><b>${count}</b>${icon('arrow')}</a>`:
   `<div class="indicator-line"><div class="indicator-static"><span>${label}</span><b>${count}</b></div></div>`).join('')}
 </section>`
}
// Une seule ligne de titre par version de PDF, même si le calcul cite de nombreuses pages.
function proofLinks(refs){
 const files=new Map()
 for(const ref of refs){
  const file=ref.href.split('#')[0]
  if(!files.has(file))files.set(file,[])
  files.get(file).push(ref)
 }
 return [...files.values()].map(list=>{
  const links=list.sort((a,b)=>a.page-b.page).map(({href,text,year,page})=>
   `<a href="${esc(href)}" target="_blank" rel="noopener" aria-label="${esc(text)} · ${esc(year)} · ${trHtml("Ouvrir le PDF")}">${page?'p. '+page:l10n("Ouvrir")} ↗</a>`)
  return `<div class="indicator-sources"><b>${esc(list[0].title)}</b><span>${links.join('')}</span></div>`
 }).join('')
}
function lineFor(view,p,key,item,change,old){
 const {label,value,status,sources}=item
 const fact={revised:'noRevision',proposed:'proposalOptions',workBudget:'noWorks'}[key]
 const explain=fact&&view.exercise.state==='Brouillon'&&p.documents.length&&status!=='number'&&
  (fact!=='noWorks'||(!view.records.work?.length&&!p.workLines.length))?
  button('documentFinding:'+fact,status==='explained'?l10n("Revoir la justification"):l10n("Justifier"),'review'):''
 const refs=status==='missing'?[]:sourceReferences(p,sources)
 const [hint,description]=help[key]
 const automatic=hint===null
 const title=`<span class="indicator-name">${esc(label)}${change?`<i>${trHtml("Mis à jour")}</i>`:''}</span>`
 const result=status==='missing'?`<span class="indicator-need">${automatic?l10n("Calcul en attente"):hint}</span>`:
  `<b class="indicator-value">${esc(value)}</b>`
 const previous=change&&old?.n!=null?`<small>${trHtml("Avant ·")} ${esc(old.value)}</small>`:''
 const evidence=refs.length?`<span class="indicator-pages" title="${many(refs.length,l10n("référence PDF"),l10n("références PDF"))}">${glyph('file')}${refs.length}<span class="indicator-sr"> ${refs.length>1?l10n("références"):l10n("référence")} PDF</span></span>`:''
 const proof=status==='explained'?metricEvidence(p,key)?.detail:''
 const reason=status==='missing'&&automatic?`<p><b>${trHtml("À vérifier")}</b> · ${esc(value)}</p>`:''
 const text=status==='number'?calculation(key,p.numbers):status==='missing'?description:proof
 const body=`${text?`<p>${esc(text)}</p>`:''}${reason}${explain}${proofLinks(refs)}`
 const data=`class="indicator-line ${status}" data-indicator="${key}"${change?' data-updated':''}`
 const content=`${marker(status)}${title}<span class="indicator-result">${result}${previous}</span>${evidence}`
 return body?`<details ${data}><summary>${content}${glyph('chevron')}</summary><div class="indicator-detail">${body}</div></details>`:
  `<div ${data}><div class="indicator-static">${content}</div></div>`
}
export function indicatorReport(view,before){
 const {p,values}=indicatorState(view)
 const previous=before&&before.exercise.id===view.exercise.id?indicatorState(before).values:null
 const all=Object.values(values)
 const count=all.filter(x=>x.status==='number').length
 const explained=all.filter(x=>x.status==='explained').length
 const changed=key=>previous&&(previous[key].n!==values[key].n||previous[key].status!==values[key].status)
 const updates=Object.keys(values).filter(changed).length
 const heading=previous?(updates?many(updates,l10n("indicateur mis à jour"),l10n("indicateurs mis à jour")):l10n("Indicateurs financiers inchangés")):l10n("Détail des indicateurs")
 const done=count+explained,total=all.length,remaining=total-done
 const filters=[['all',l10n("Tous"),total],['missing',l10n("À compléter"),remaining],['number',l10n("Calculés"),count],['explained',l10n("Justifiés"),explained]]
 if(updates)filters.push(['updated',l10n("Mis à jour"),updates])
 const filter=([id,text,n])=>`<button type="button" data-indicator-filter="${id}" aria-pressed="${id==='all'}"${n?'':' disabled'}>
  ${id==='all'?glyph('all'):id==='updated'?icon('history'):marker(id,false)}${text} <b>${n}</b></button>`
 const firstKey=Object.keys(values).find(changed)||Object.keys(values).find(key=>values[key].status==='number')||
  Object.keys(values).find(key=>values[key].status==='explained')||'reference'
 const card=([name,keys])=>{
  const [symbol,tone]=themes[keys[0]]
  const ready=keys.filter(k=>values[k].status!=='missing').length
  return `<section class="indicator-group" data-tone="${tone}">
   <h3><span class="indicator-symbol">${glyph(symbol)}</span>${esc(name)}
    <span class="indicator-fraction" aria-label="${ready} ${trHtml("sur")} ${keys.length} ${trHtml("renseignés")}">${ready} / ${keys.length}
    <span aria-hidden="true">${keys.map(k=>`<i class="${values[k].status}"></i>`).join('')}</span></span>${toggleGroup(name,keys.includes(firstKey))}
   </h3>
   ${keys.map(k=>lineFor(view,p,k,values[k],changed(k),previous?.[k])).join('')}
  </section>`
 }
 const approval=p.numbers.actual==null?'':view.exercise.actual_status==='Approuvé'?l10n("Comptes approuvés."):
  (l10n("Dépenses")+" ")+(view.exercise.actual_status==='Partiel'?'partielles':l10n("à vérifier"))+l10n(". Utilisez le PV qui approuve les comptes de cet exercice, même si l’AG a lieu l’année suivante.")
 return `<details class="indicator-report" data-indicator-report>
  <summary>
   <span class="indicator-ring" aria-hidden="true">
    <svg viewBox="0 0 48 48"><circle cx="24" cy="24" r="20"/><circle cx="24" cy="24" r="20" pathLength="${total}" stroke-dasharray="${done} ${total}"/></svg>
    <b>${done}<small>/${total}</small></b>
   </span>
   <span class="indicator-heading"><strong>${heading}</strong>
    <small>${count?many(count,l10n("valeur calculée"),l10n("valeurs calculées")):l10n("Aucune valeur calculée")}${explained?' · '+many(explained,l10n("absence justifiée"),l10n("absences justifiées")):''} · ${remaining?remaining+(" "+l10n("à compléter")):l10n("Tous renseignés")}</small>
   </span>
   <span class="indicator-toggle">${glyph('chevron')}</span>
  </summary>
  <div class="indicator-toolbar">
   <div role="group" aria-label="${trHtml("Filtrer les indicateurs")}" data-indicator-filters>${filters.map(filter).join('')}</div>
   <span class="indicator-sr" role="status" data-indicator-count></span>
   <small>${trHtml("Ouvrez une ligne pour vérifier un calcul ou ses justificatifs.")}</small>
  </div>
  <div class="indicator-groups">${groups.map(card).join('')}${council(p.numbers,!!previous)}</div>
  ${approval?`<p class="indicator-approval">${icon('review')}${esc(approval)}</p>`:''}
 </details>`
}

// Chaque bilan a ses filtres, y compris si le compte rendu d’import recouvre la bibliothèque.
export function mountIndicatorReport(root){
 const report=root.querySelector('[data-indicator-report]')
 if(!report)return
 const controls=report.querySelector('[data-indicator-filters]')
 const groups=report.querySelectorAll('.indicator-group')
 // Sur mobile, retrouver les thèmes ouverts dans « Tous » après un filtrage.
 const expanded=new Set(report.querySelectorAll('.indicator-fold[aria-expanded=true]'))
 let filter='all'
 for(const group of groups){
  const fold=group.querySelector('.indicator-fold')
  fold.onclick=()=>{
   const open=fold.getAttribute('aria-expanded')!=='true'
   fold.setAttribute('aria-expanded',String(open))
   if(filter==='all')open?expanded.add(fold):expanded.delete(fold)
  }
 }
 controls.onclick=event=>{
  const selected=event.target.closest('button[data-indicator-filter]')
  if(!selected||selected.disabled||selected.dataset.indicatorFilter===filter)return
  filter=selected.dataset.indicatorFilter
  for(const button of controls.querySelectorAll('button'))button.setAttribute('aria-pressed',String(button===selected))
  let count=0
  for(const group of groups){
   let visible=0
   for(const line of group.querySelectorAll('[data-indicator]')){
    line.hidden=!(filter==='all'||(filter==='updated'?line.hasAttribute('data-updated'):line.classList.contains(filter)))
    if(!line.hidden)visible++
   }
   count+=visible
   group.hidden=filter!=='all'&&!visible
   const fold=group.querySelector('.indicator-fold')
   fold.setAttribute('aria-expanded',String(filter!=='all'||expanded.has(fold)))
  }
  report.querySelector('[data-indicator-count]').textContent=many(count,l10n("indicateur affiché"),l10n("indicateurs affichés"))
 }
}
