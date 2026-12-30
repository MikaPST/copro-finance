import {t as l10n, trHtml, locale} from './i18n.js'
import {state as S,api,esc,button,canEdit,money,choices,date,icon,enabled} from './ui.js'
import {guideBand} from './section-art.js'
import {periodText} from './import-guide.js'
import {profile,difference,ratio,duration,metricSources,metricEvidence} from './dashboard-model.js'
import {euros,rate,relative,sourceLinks} from './dashboard-tables.js'
import {alphabet,normalize,shortName,numberOf,categoryIcon,quantity,searchBox,metric,tools,audit} from './finance-ui.js'

const titles=[l10n("Budget initial"),l10n("Dépenses"),l10n("Budget révisé"),l10n("Budget proposé"),l10n("Budget voté")]
const keys=['initial','actual','revised','proposed','voted']
const amount=n=>n==null?`<span class="bud-missing" title="${trHtml("Données non disponibles")}" aria-label="${trHtml("Données non disponibles")}">—</span>`:money(n)
const sourceIndex=(p,i)=>p.totals.aliases?.[i]??i
const labels=(p,i)=>titles.filter((_,idx)=>sourceIndex(p,idx)===i).join(' · ')
const before=(p,years)=>years.filter(y=>y.end&&p.exercise.start&&y.end<p.exercise.start).sort((a,b)=>b.end.localeCompare(a.end))
const shareText=n=>n==null?'—':n.toLocaleString(locale,{maximumFractionDigits:1})+' %'

export function comparisons(p,years){
 const ref=sourceIndex(p,p.budgetIndex)
 const previous=before(p,years)
 const local=[0,2,4,3].filter(i=>p.budgets[i]!=null&&sourceIndex(p,i)===i&&i!==ref)
 const others=years.filter(y=>y.id!==p.exercise.id&&!previous.includes(y))
 const options=[['1',l10n("Dépenses")],...local.map(i=>[String(i),titles[i]]),...[...previous,...others].map(y=>[y.id,l10n('Budget')+' '+y.id])]
 const fallback=p.numbers.actual!=null||p.budgetIndex==null?'1':local.includes(0)?'0':previous[0]?.id??String(local[0]??1)
 return {options,fallback}
}

// Même sens de lecture que dans la vue d’ensemble. Aucune conversion des absences en zéros.
export function compareBudget(p,selection,other){
 const external=selection.includes('-')
 const actual=selection==='1'
 const b=external?other:p
 const index=external?b?.budgetIndex:Number(selection)
 const base=b?.budgets[index]??null
 const ref=p.numbers.reference
 const variation=(a,v)=>actual?difference(v,a):difference(a,v)
 const map=new Map(p.totals.byCategory.map(x=>[x.category,x.values]))
 const prior=new Map(external&&b?b.totals.byCategory.map(x=>[x.category,x.values[index]]):[])
 const lines=[...new Set([...map.keys(),...prior.keys()])].map((category,id)=>{
  const values=map.get(category)||[]
  const n=values[p.budgetIndex]??null
  const v=(external?prior.get(category):values[index])??null
  return {category,id,values,n,v,share:ratio(n,ref),...variation(n,v)}
 })
 const title=external?l10n('Budget')+' '+selection:titles[index]
 return {external,actual,b,index,base,ref,title,lines,...variation(ref,base)}
}

// Le bandeau et la répartition ne portent que sur la référence de l’exercice actif.
function allocation(c){
 const plan=c.lines.filter(x=>x.n!=null).sort((a,b)=>b.n-a.n)
 if(!(c.ref>0)||plan.some(x=>x.n<0)||plan.reduce((sum,x)=>sum+x.n,0)!==c.ref)return []
 return plan.filter(x=>x.n>0)
}

function budgetBand(p,plan){
 const [first,second]=plan
 const dates=periodText(p.exercise)
 if(first&&first.n!==second?.n){
  const title=(l10n("Premier poste ·")+" ")+shortName(first.category)
  const help=`${money(first.n)} ${l10n("prévus, soit")} ${shareText(first.share)} ${l10n("du")} ${titles[p.budgetIndex].toLowerCase()}.`
  const jump=`<button type="button" class="guide-primary" data-jump="${first.id}">${trHtml("Voir le poste")} ${icon('arrow')}</button>`
  return guideBand('budget',title,help,jump,dates)
 }
 if(p.numbers.reference==null){
  const title=p.numbers.proposed!=null?l10n("Budget proposé"):canEdit()?l10n("Préparez le budget de la résidence"):l10n("Budget de référence indisponible")
  const help=p.numbers.proposed!=null?l10n("Le budget proposé ne sert pas de référence pour calculer les écarts."):
   canEdit()?l10n("Importez le comparatif du syndic ou saisissez les montants par poste."):l10n("Aucun budget initial, voté ou révisé n’est disponible pour cet exercice.")
  const link=canEdit()&&enabled('document')?`<a class="btn guide-primary" href="#document">${icon('document')} ${trHtml("Ouvrir les documents")}</a>`:''
  return guideBand('budget',title,help,link,dates)
 }
 return guideBand('budget',titles[p.budgetIndex],first?l10n("Plusieurs postes se partagent la première place. Consultez leur répartition ci-dessous."):
  l10n("Consultez les montants par poste et les différentes versions du budget."),'',dates)
}

function strip(p,plan){
 if(!plan.length)return ''
 const top=plan.slice(0,3)
 const rest=p.numbers.reference-top.reduce((sum,x)=>sum+x.n,0)
 const groups=rest?[...top,{n:rest,category:'Autres postes',share:ratio(rest,p.numbers.reference)}]:top
 let offset=0
 const segments=groups.map((x,i)=>{
  const rect=`<rect class="bud-c${i}" x="${offset}" y="0" width="${x.share}" height="10"/>`
  offset+=x.share
  return rect
 }).join('')
 return `<div class="bud-strip">
 <div class="bud-strip-title"><h2>${trHtml("Répartition du budget")}</h2>${rest?`<span>${trHtml("Les trois premiers postes représentent")} <b>${rate(p.numbers.concentration)}</b> ${trHtml("du budget.")}</span>`:''}</div>
 <svg class="bud-chart" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">${segments}</svg>
 <div class="bud-legend">${groups.map((x,i)=>{
  const text=`<i class="bud-c${i}"></i>${esc(shortName(x.category))} <b>${shareText(x.share)}</b>`
  return x.id==null?`<span>${text}</span>`:`<button type="button" title="${trHtml("Ouvrir ce poste")}" data-jump="${x.id}">${text}</button>`
 }).join('')}</div></div>`
}

function overview(p,c,options,selection,loading,error){
 const {actual,external,ref,base,delta,percent,b}=c
 const status=p.exercise.actual_status
 const funded=p.numbers.funded
 const desc=ref==null?l10n("Aucune version de référence"):titles[p.budgetIndex]+(sourceIndex(p,4)===p.budgetIndex&&p.budgetIndex!==4?(" "+l10n("voté")):'')
 const select=options.length===1?l10n("Dépenses"):`<span class="bud-pick"><select aria-label="${trHtml("Comparer le budget avec")}" data-bud-compare>${choices(options,selection)}</select></span>`
 const state=actual?(status==='Approuvé'?l10n("Approuvées"):status==='Partiel'?l10n("Partielles"):l10n('À vérifier')):''
 const info=loading?l10n("Lecture de l’exercice…"):error?l10n("Comparaison indisponible"):base==null?(actual?l10n("Aucun réalisé renseigné"):l10n("Budget non renseigné")):
  actual?state+(p.numbers.execution==null?'':' · '+rate(p.numbers.execution)+(" "+l10n("du budget"))):external?titles[b.budgetIndex]:(l10n("Exercice")+" ")+p.exercise.id
 const what=actual?l10n("Écart au budget"):external?l10n("Écart entre budgets"):l10n("Évolution du budget")
 const formula=actual?l10n("Dépenses − budget de référence"):(l10n("Référence −")+" ")+c.title.toLowerCase()
 const tone=delta===0?'':delta>0?(actual?'fin-over':'fin-up'):'fin-down'
 const explain=delta===0?l10n("Aucun écart"):actual?(delta>0?l10n('au-dessus du budget'):l10n("sous le budget")):(delta>0?l10n("de plus"):l10n("de moins"))
 const note=percent==null||base<0||ref<0?esc(formula):`<b>${delta===0?'':rate(Math.abs(percent))}</b> ${explain}`
 const warnings=[]
 if(error)warnings.push(`${esc(error)} <button type="button" data-bud-retry>${trHtml("Réessayer")}</button>`)
 if(external&&b){
  if(duration(p.exercise)!==duration(b.exercise))warnings.push(l10n("Durées différentes. Les montants ne sont pas annualisés."))
  if(p.exercise.scope!==b.exercise.scope)warnings.push(l10n("Les périmètres déclarés diffèrent. Vérifiez les postes avant de comparer."))
 }
 if(!actual&&p.numbers.actual==null)warnings.push((l10n("Dépenses non disponibles pour")+" ")+esc(p.exercise.id)+'.'+(ref!=null&&base!=null?(" "+l10n("Les écarts comparent deux budgets.")):''))
 if(actual&&base!=null&&status!=='Approuvé')warnings.push(status==='Partiel'?l10n("Les dépenses sont partielles. L’écart peut encore évoluer."):l10n("Les dépenses restent à vérifier."))
 return `<div class="fin-metrics">
 ${metric(l10n("Budget de référence"),ref==null?null:money(ref),desc+(funded==null?'':' · '+quantity(funded,'poste financé')),'budget','fin-reference')}
 ${metric(select,loading?'…':base==null?null:money(base),esc(info),actual?'expense':'history')}
 ${metric(what,loading?'…':delta==null?null:euros(delta),note,'compare',tone)}
 </div>${warnings.length?`<div class="bud-notes">${warnings.join(' ')}</div>`:''}`
}

function facts(p,i,category,records){
 const lines=(p.lines[i]||[]).filter(d=>d.category===category)
 const r=records.get(lines[0]?.id)
 const details=r?`<div class="bud-origin">${date(r.data.date)} · ${esc(r.data.source)}${audit(r)}</div>`:''
 const edit=r&&canEdit()?button('form:budget:'+r.id,l10n("Modifier")):''
 const tickets=i===1&&lines.length?`<button type="button" data-bud-expenses="${esc(category)}">${trHtml("Voir")} ${quantity(lines.length,'ticket')} ${icon('arrow')}</button>`:''
 const source=sourceLinks(p,lines,true)
 return `${details}${source}${edit}${tickets}`
}
function detail(p,c,x,records){
 const rows=[0,2,3,4,1].filter(i=>i===sourceIndex(p,i)&&(x.values[i]!=null||i===sourceIndex(p,p.budgetIndex)||i===1))
 const line=(label,n,content)=>`<div class="bud-proof"><div><b>${esc(label)}</b><span>${n==null?l10n("Données non disponibles"):money(n)}</span></div>${content}</div>`
 return `<div class="bud-detail"><h3>${esc(x.category)}</h3>
 ${rows.map(i=>line(labels(p,i),x.values[i],facts(p,i,x.category,records))).join('')}
 ${c.external&&c.b?line(c.title,x.v,sourceLinks(c.b,(c.b.lines[c.index]||[]).filter(d=>d.category===x.category),true)):''}
 ${x.delta!=null&&x.percent==null?`<small>${trHtml("Le montant de départ est nul. Le pourcentage ne peut pas être calculé.")}</small>`:''}</div>`
}
function change(c,x){
 if(x.delta==null)return amount(null)
 const tone=x.delta===0?'':x.delta>0?(c.actual?'fin-over':'fin-up'):'fin-down'
 return `<span class="bud-delta ${tone}">${euros(x.delta)}${x.percent==null?'':`<small>${relative(x.percent)}</small>`}</span>`
}
function posts(p,c,state){
 const term=normalize(state.search)
 const items=c.lines.filter(x=>normalize([x.category,shortName(x.category)].join(' ')).includes(term))
 const field=state.sort==='change'?'delta':'n'
 const name=(a,b)=>alphabet.compare(shortName(a.category),shortName(b.category))
 items.sort((a,b)=>state.sort==='name'?name(a,b):a[field]==null||b[field]==null?Number(a[field]==null)-Number(b[field]==null)||name(a,b):
  (field==='delta'?Math.abs(b.delta)-Math.abs(a.delta):b.n-a.n)||name(a,b))
 const heading=titles[p.budgetIndex]||'Budget'
 const row=x=>{
  const code=numberOf(x.category)
  // Ne pas substituer une prévision à la version retenue pour le calcul.
  const extra=x.n==null?[0,2,3,4].filter(i=>x.values[i]!=null&&sourceIndex(p,i)===i&&(c.external||c.index!==i))
   .map(i=>`<small>${titles[i]} · ${money(x.values[i])}</small>`).join(''):''
  const part=x.share!=null&&x.share>=0&&x.share<=100?`<progress aria-hidden="true" max="100" value="${x.share}"></progress>`:''
  return `<details class="bud-row" data-bud-id="${x.id}"><summary class="bud-grid">
   <span class="bud-name">${categoryIcon(x.category)}<span>${esc(shortName(x.category))}${code?`<small>${code}</small>`:''}${extra}</span></span>
   <span class="bud-share">${part}${shareText(x.share)}</span>
   <span class="bud-ref"><span class="bud-label">${heading}</span>${amount(x.n)}</span>
   <span class="bud-base"><span class="bud-label">${esc(c.title)}</span>${amount(x.v)}</span>
   <span class="bud-gap"><span class="bud-label">${trHtml("Écart")}</span>${change(c,x)}</span><i class="bud-arrow"></i>
  </summary><div data-proof></div></details>`
 }
 return `<div class="bud-count" role="status">${quantity(items.length,'poste')}${term?(' '+l10n('sur')+' ')+c.lines.length:''} ${trHtml("· Ouvrez un poste pour voir les montants et les justificatifs.")}</div>
 ${items.length?`<div class="bud-grid bud-head"><span>${trHtml("Poste")}</span><span>${trHtml("Part du budget")}</span><span>${heading}</span><span>${esc(c.title)}</span><span>${trHtml("Écart")}</span></div>
 ${items.map(row).join('')}`:`<div class="fin-empty">${term?`${trHtml("Aucun poste ne correspond à cette recherche.")} <button type="button" data-bud-reset>${trHtml("Effacer la recherche")}</button>`:l10n("Aucun poste disponible pour cet exercice.")}</div>`}
 <div class="bud-foot">${c.actual?l10n("Écart = dépenses − budget de référence. Les provisions et les travaux sont exclus."):(l10n("Écart = budget de référence −")+" ")+esc(c.title.toLowerCase())+'.'} ${trHtml("Un tiret indique une donnée indisponible.")}</div>`
}

function timeline(p){
 const narrative=[l10n("Prévision de départ."),l10n("Charges courantes hors travaux et provisions."),l10n("Ajustement du budget initial."),l10n("Montant soumis au vote."),l10n("Montant adopté en assemblée générale.")]
 const entry=i=>{
  const value=p.budgets[i],fact=metricEvidence(p,keys[i])
  const same=sourceIndex(p,i)
  const text=value==null?fact?.detail||'':narrative[i]+(same===i?'':(" "+l10n("Montants repris du")+" ")+titles[same].toLowerCase()+'.')
  return `<div class="bud-stage">
  <div><h3>${titles[i]}${i===p.budgetIndex?`<span>${trHtml("Référence")}</span>`:''}</h3><small>${esc(text)}</small></div>
  <b>${value==null?esc(fact?.label||l10n("Données non disponibles")):money(value)}</b>
  <div>${sourceLinks(p,metricSources(p,keys[i]),true)}</div></div>`
 }
 return `<div class="bud-timeline"><h2>${trHtml("Les versions de l’exercice")}</h2><p>${trHtml("Une seule version sert de référence pour tous les postes. Les montants des différentes versions ne s’additionnent pas.")}</p>
 ${[0,2,3,4,1].map(entry).join('')}<p class="caption">${esc(p.totals.origin.replace(/\.$/,''))}.</p></div>`
}

let state={}
export function budget(){
 const view=S.data.view,p=profile(view),{options,fallback}=comparisons(p,S.data.years)
 const plan=allocation(compareBudget(p,'1',null))
 if(state.view!==view)state={view,selection:fallback,sort:'amount',mode:'posts',search:''}
 const s=state
 const records=new Map((view.records.budget||[]).map(r=>[r.id,r]))
 queueMicrotask(()=>{
  const root=document.querySelector('[data-budget]')
  if(!root||S.data.view!==view)return
  const find=q=>root.querySelector(q)
  let c,token=0
  function renderPosts(){
   find('[data-posts]').innerHTML=posts(p,c,s)
   for(const el of root.querySelectorAll('.bud-row'))el.addEventListener('toggle',()=>{
    const slot=el.querySelector('[data-proof]')
    if(el.open&&!slot.hasChildNodes())slot.innerHTML=detail(p,c,c.lines[el.dataset.budId],records)
   })
  }
  function draw(other,loading=false,error=''){
   c=compareBudget(p,s.selection,other)
   const focus=find('[data-bud-compare]')===document.activeElement
   find('[data-overview]').innerHTML=overview(p,c,options,s.selection,loading,error)
   if(focus)find('[data-bud-compare]').focus({preventScroll:true})
   renderPosts()
  }
  async function compare(){
   const key=s.selection,request=++token
   if(!key.includes('-'))return draw(null)
   draw(null,true)
   try{
    const v=await api('dashboard',null,null,{exercise:key})
    if(!root.isConnected||request!==token)return
    if(v.exercise.id!==key||v.exercise.rev!==S.data.years.find(y=>y.id===key)?.rev)throw Error(l10n("Exercice modifié. Actualisez la page."))
    draw(profile(v))
   }catch(e){if(root.isConnected&&request===token)draw(null,false,e.message)}
  }
  function switchMode(){
   find('[data-breakdown]').hidden=s.mode!=='posts'
   find('[data-versions]').hidden=s.mode!=='versions'
   for(const el of root.querySelectorAll('[data-bud-mode]'))el.setAttribute('aria-pressed',String(el.dataset.budMode===s.mode))
  }
  root.onchange=e=>{
   if(e.target.matches('[data-bud-compare]')){s.selection=e.target.value;compare()}
   if(e.target.matches('[data-bud-sort]')){s.sort=e.target.value;renderPosts()}
  }
  root.oninput=e=>{if(e.target.matches('[data-find=budget]')){s.search=e.target.value;renderPosts()}}
  root.onclick=e=>{
   const el=e.target.closest('button')
   if(!el)return
   if(el.dataset.budMode){s.mode=el.dataset.budMode;switchMode()}
   if(el.hasAttribute('data-bud-retry'))compare()
   if(el.dataset.budExpenses){S.expensePost={view,category:el.dataset.budExpenses};location.hash='expense'}
   if(el.hasAttribute('data-bud-reset')||el.hasAttribute('data-jump')){
    if(s.mode!=='posts'){s.mode='posts';switchMode()}
    const input=find('[data-find=budget]')
    input.value=s.search=''
    renderPosts()
    if(!el.hasAttribute('data-jump'))return input.focus()
    const row=find(`[data-bud-id="${el.dataset.jump}"]`)
    row.open=true
    row.querySelector('summary').focus({preventScroll:true})
    row.scrollIntoView({block:'start'})
   }
  }
  switchMode()
  compare()
 })
 return `<section class="fin-page" data-budget>
 ${budgetBand(p,plan)}
 <div data-overview></div>
 <div class="fin-toolbar"><div role="group" aria-label="${trHtml("Vue du budget")}" class="bud-modes">
 <button type="button" data-bud-mode="posts">${icon('compare')}${trHtml("Par poste")}</button>
 <button type="button" data-bud-mode="versions">${icon('history')}${trHtml("Versions et votes")}</button></div>${tools('budget')}</div>
 <div class="bud-panel" data-breakdown>
 ${strip(p,plan)}
 <div class="bud-controls">${searchBox('budget',l10n("Rechercher un poste ou un compte"),s.search)}
 <select data-bud-sort aria-label="${trHtml("Trier les postes")}">${choices([['amount',l10n("Budget décroissant")],['change',l10n("Plus grands écarts")],['name',l10n("Ordre alphabétique")]],s.sort)}</select></div>
 <div data-posts></div></div>
 <div class="bud-panel" data-versions hidden>${timeline(p)}</div></section>`
}
