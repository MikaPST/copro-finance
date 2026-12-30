import {unitLabel} from './i18n.js'
import {t as l10n, trHtml, locale} from './i18n.js'
import {visual,gauge,electricityPlan} from './dashboard-visuals.js'
import {importGuide,periodText} from './import-guide.js'
import {guideBand} from './section-art.js'
import {esc,money,date,table,empty,state as S,api,icon,button,canEdit,enabled,questionPage} from './ui.js'
import {cards,profile,versions,difference,metricSources,metricEvidence,duration,periodStatus} from './dashboard-model.js'
import {picker,sourceLinks,tableFilters,renderTable,sign,euros,rate,relative} from './dashboard-tables.js'

export function bars(series) {
 const values=series.filter(x=>x[1]!=null)
 if(!values.length)return empty(l10n("Données non disponibles"))
 const max=Math.max(1,...values.map(x=>Math.abs(x[1])))
 return `<div class="bars">${values.map(([label,n],i)=>`<div class="bar" tabindex="0" title="${esc(label)} · ${money(n)}"><div class="row"><span>${esc(label)}</span><b>${money(n)}</b></div><progress class="c${n<0?3:i%4}" max="${max}" value="${Math.abs(n)}" aria-label="${esc(label)}"></progress></div>`).join('')}</div><details><summary>${trHtml("Voir le tableau")}</summary>${table([l10n("Libellé"),l10n("Montant")],values.map(([l,n])=>[esc(l),money(n)]))}</details>`
}
const settings=new Map()
const expanded=new Set()
let owner,context
const cardInfo=key=>{const card=cards[key];return card?[key.startsWith('chart:')?card[0]:l10n(card[0]),...card.slice(1)]:[key.slice(6),'chart']}
function controls(key,opt){
 const [title]=cardInfo(key)
 const ids=S.data.years.map(x=>x.id)
 const first=[context.id,...ids.filter(id=>id!==context.id)]
 const references=[['',key==='posts'?l10n("Même année"):l10n("Aucune")],...ids]
 return `<div class="dash-choices">
 ${picker('year',l10n("Exercice"),first,opt.year||context.id,title)}
 ${picker('compare',l10n("Comparer à"),references,opt.compare||'',title)}
 </div>`
}
const glyphs={reference:'budget',actual:'expense',variance:'saving',execution:'compare',revision:'history',funded:'review',concentration:'compare',over:'bell',excess:'compare',questions:'question',high:'bell',documents:'document',distribution:'compare',monthly:'year'}
function frame(key){
 const [title,type]=cardInfo(key)
 const opt=settings.get(key)||{}
 settings.set(key,opt)
 for(const name of ['year','compare'])if(!S.data.years.some(e=>e.id===opt[name]))opt[name]=''
 if(opt.year===context.id)opt.year=''
 const launcher=S.data.years.length>1?`<button type="button" class="dash-compare" data-compare aria-haspopup="dialog" aria-label="${trHtml("Comparer ·")} ${esc(title)}" title="${trHtml("Changer d’exercice ou comparer cette carte")}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8h17l-5-5m6 13H4l5 5"/></svg></button>`:''
 return `<article class="dash-card dash-${type}" data-card="${esc(key)}" aria-label="${esc(title)}">
 <div class="dash-head">${glyphs[key]?`<span class="dash-icon">${icon(glyphs[key])}</span>`:''}<h3>${esc(title)}</h3>
 <button type="button" class="dash-reset" title="${trHtml("Revenir à l’exercice global et retirer la comparaison")}" aria-label="${trHtml("Réinitialiser")} ${esc(title)} ${trHtml("sur l’exercice global")}" data-reset>${icon('history')}</button>${launcher}</div>
 <div data-filters></div><div data-content aria-live="polite"></div></article>`
}
function editPeriods(root,card){
 const key=card.dataset.card,opt=settings.get(key)
 const dialog=root.querySelector('#period-dialog')
 dialog.innerHTML=`<div class="row"><h2 id="period-title">${esc(card.getAttribute('aria-label'))}</h2><button aria-label="${trHtml("Fermer")}" data-dismiss>${icon('close')}</button></div>
 <p>${trHtml("Les autres cartes gardent leurs périodes.")}</p>${controls(key,opt)}
 <footer><button data-dismiss>${trHtml("Annuler")}</button><button class="apply-period" data-apply>${trHtml("Appliquer")}</button></footer>`
 dialog.querySelectorAll('[data-dismiss]').forEach(button=>button.onclick=()=>dialog.close())
 dialog.querySelector('[data-apply]').onclick=()=>{
  const year=dialog.querySelector('[data-option="year"]').value
  opt.year=year===context.id?'':year
  opt.compare=dialog.querySelector('[data-option="compare"]').value
  if(!opt.compare&&key==='breakdown'){delete opt.show;delete opt.sort;delete opt.dir}
  dialog.close()
  draw(card)
 }
 dialog.showModal()
}
function format(n,type){
 if(n==null)return '—'
 return type==='money'?money(n):type==='rate'?rate(n):String(n)
}
function comparison(n,base,type){
 const {delta,percent}=difference(n,base)
 if(delta==null)return `<span class="missing">${trHtml("Écart indisponible · donnée absente")}</span>`
 if(type==='rate')return `<b>${sign(delta)}${delta.toLocaleString(locale,{maximumFractionDigits:2})} pt${Math.abs(delta)>1?'s':''}</b>`
 const amount=type==='money'?euros(delta):sign(delta)+delta+(" "+l10n("unité"))+(Math.abs(delta)===1?'':'s')
 return `<b>${amount}</b> · ${relative(percent)}${percent==null?(" "+l10n("(base nulle)")):''}`
}
function warning(a,b,key){
 if(!b||a.exercise.id===b.exercise.id)return ''
 const alerts=[]
 if(!a.exercise.scope||a.exercise.scope!==b.exercise.scope)alerts.push(l10n("Périmètre différent ou à vérifier"))
 const days=[duration(a.exercise),duration(b.exercise)]
 if(days.includes(null))alerts.push(l10n("Durée à vérifier"))
 else if(days[0]!==days[1])alerts.push(l10n("Durées différentes (")+days.join(' '+l10n('et')+' ')+' '+l10n('jours')+')')
 if(['reference','actual','execution','variance','costs','trajectory','monthly','distribution','over','excess','posts','breakdown'].includes(key)){
  if(a.numbers.actual==null&&b.numbers.actual==null)alerts.push(l10n("Réalisé absent pour les deux exercices"))
  else for(const p of [a,b])if(p.numbers.actual==null||p.exercise.actual_status!=='Approuvé')alerts.push(p.exercise.id+' · '+periodStatus(p.exercise,p.totals,false))
 }
 return alerts.length?`<p class="dash-warning">${alerts.join(' · ')}</p>`:''
}
function hint(p,key){
 const budget=versions[p.budgetIndex]?.toLowerCase()
 if(key==='over')return p.comparable.length?`${l10n("Sur")} ${p.comparable.length} ${l10n("postes comparables")}`:l10n("Comparaison indisponible")
 if(key==='excess')return l10n("Avant compensation par les baisses")
 if(key==='funded')return l10n("Postes avec un budget positif")
 if(key==='concentration')return l10n("Du budget de référence")
 if(key==='revision'){
  const d=difference(p.budgets[2],p.budgets[0])
  return d.percent==null?l10n("Budget révisé moins budget initial"):relative(d.percent)+(" "+l10n("par rapport au budget initial"))
 }
 if(key==='variance'&&p.numbers.variance!=null&&p.numbers.reference>0){
  const n=p.numbers.variance
  return n?rate(Math.abs(n)/p.numbers.reference*100)+(n<0?(" "+l10n("sous le budget")):(" "+l10n("au-dessus du budget"))):l10n("Budget respecté")
 }
 if(p.totals.evidence?.initialVote){
  if(key==='voted')return l10n("Budget initial adopté en assemblée")
  if(key==='initial')return l10n("Montant confirmé par le vote")
  if(key==='reference'&&p.budgetIndex===4)return l10n("Budget initial voté")
 }
 if(p.totals.evidence?.revisionVote){
  if(key==='voted')return l10n("Dernier vote · révision adoptée en AG")
  if(key==='initial')return l10n("Premier budget voté, avant révision")
  if(key==='revised')return l10n("Révision adoptée en assemblée")
 }
 if(p.totals.evidence?.voteInitial&&key==='initial')return l10n("Premier budget voté pour cet exercice")
 if(p.totals.evidence?.proposalInitial&&key==='initial')return l10n("Premier budget voté pour cet exercice")
 if(p.totals.evidence?.proposalVote&&['voted','proposed'].includes(key))return l10n("Proposition adoptée sans modification")
 if(key==='proposed'&&p.totals.evidence?.revisionProposal)return l10n("Proposition de révision adoptée")
 if(key==='proposed'&&p.totals.evidence?.voteProposal)return l10n("Proposition adoptée sans modification")
 if(key==='reference')return budget?l10n('Budget '+versions[p.budgetIndex].toLowerCase()):l10n("Aucun budget de référence")
 if(key==='review')return `${p.done} / ${p.topics.length} ${l10n("sujets traités")}`
 if(key==='execution'||key==='variance'){
  if(!budget)return l10n("Budget de référence absent")
  if(key==='execution'&&p.budgets[p.budgetIndex]===0)return l10n("Budget de référence nul")
  return l10n('Sur budget '+budget)
 }
 if(key==='workBudget'&&p.totals.collective?.workCount)return p.totals.collective.workCount+' '+unitLabel(p.totals.collective.workCount,'chantier')
 if(key==='workBudget')return p.projects.length?esc(p.projects.length===1?p.projects[0].title:p.projects.length+' '+l10n('chantiers')):l10n("Aucun budget travaux renseigné")
 if(key==='actual')return p.numbers.actual==null?l10n("Réalisé absent"):esc(({Approuvé:l10n("Approuvées"),Partiel:l10n("Partielles")})[p.exercise.actual_status]||l10n(p.exercise.actual_status))+(p.entries?' · '+p.entries+(p.entries===1?(" "+l10n("écriture")):(" "+l10n("écritures"))):'')
 return ({initial:l10n("Prévision de départ"),revised:l10n("Dernière révision"),proposed:l10n("Préparation de l’AG"),voted:l10n("Décision de l’AG"),works:l10n("Hors charges courantes")})[key]||''
}
function goTo(p,page){
 if(page==='action'&&!enabled('action'))page='contract'
 if(page==='review'||page==='question')page=questionPage(page)
 if(page&&!enabled(page))return ''
 const id=p.exercise.id
 return page?`<a class="dash-open" href="${id===S.id?'#'+page:'?exercise='+encodeURIComponent(id)+'#'+page}" ${id!==S.id?'target="_blank" rel="noopener"':''}>${trHtml("Ouvrir ·")} ${esc(id)} →</a>`:''
}
function metric(key,a,b){
 const [,type,link]=cardInfo(key)
 const k=key==='focus'?'high':key
 const n=a.numbers[k]
 const amount=type==='money'&&['variance','revision'].includes(k)?euros(n):format(n,type)
 const gaugeView=k==='execution'?gauge(n):''
 const fact=metricEvidence(a,k)
 const missing={actual:l10n("État des dépenses à obtenir"),execution:l10n("Dépenses à obtenir"),variance:l10n("Dépenses à obtenir"),
  works:a.numbers.workBudget!=null?l10n("Factures des travaux à obtenir"):l10n("Dépenses de travaux non documentées"),
  workBudget:l10n("Aucun vote de travaux identifié")}
 const reason=a.numbers.actual==null||['works','workBudget'].includes(k)?missing[k]:''
 const detailsText=n==null?fact?.detail||l10n("Données non disponibles")+(reason?' · '+reason:''):hint(a,k)
 const sources=type==='list'||(n==null&&!fact)?'':sourceLinks(a,metricSources(a,k),true)
 const main=`<div class="value-line"><strong class="dash-value${fact?.label?' documented-status':''}">${fact?.label||amount}</strong>${gaugeView}</div><small>${detailsText}</small>${sources}`
 let comparisonInfo=''
 if(b){
  const base=b.numbers[k]
  const ref=metricEvidence(b,k)
  const info=base==null?ref?.label||l10n("Données non disponibles"):['reference','execution','variance','actual','review'].includes(k)?hint(b,k):''
  comparisonInfo=`<div class="dash-delta"><small>${b.exercise.id} · ${format(base,type)} ${info}</small>${fact?.label||ref?.label?l10n("Écart non calculable"):comparison(n,base,type)}${base==null&&!ref?'':sourceLinks(b,metricSources(b,k))}</div>`
 }
 const progress=k==='review'&&n!=null?`<progress max="100" value="${n}" aria-label="${trHtml("Taux de revue")}"></progress>`:''
 const details=type==='list'?list(key,a)+(b?`<details><summary>${trHtml("Liste de référence ·")} ${b.exercise.id}</summary>${list(key,b)}</details>`:''):''
 const over=k==='over'&&a.overruns.length?`<details class="over-list"><summary>${trHtml("Voir les écarts")}</summary>${a.overruns.map(row=>`<div class="line"><span>${esc(row.category)}</span><b>${euros(row.delta)}</b>${sourceLinks(a,[...a.current,...a.lines[a.budgetIndex]].filter(d=>d.category===row.category),true)}</div>`).join('')}</details>`:''
 return main+progress+comparisonInfo+details+over+goTo(a,link)
}
function list(key,p){
 const entries=key==='documents'?p.documents:key==='due'?p.due:p.focus
 return entries.slice(0,5).map(d=>`<div class="line"><b>${esc(d.title)}</b>${key==='documents'?sourceLinks(p,[{document:d.id}]):key==='due'?date(d.due):sourceLinks(p,[d])+'<small>'+esc(d.category)+'</small>'}</div>`).join('')||empty(l10n("Aucun élément disponible."))
}
function series(key,p){
 if(key==='trajectory')return versions.map((name,i)=>[name,p.budgets[i]])
 const data=key==='costs'?Object.entries(p.totals.categories):[]
 if(data.length)return data
 const chart=key==='costs'?'costchart':key.slice(6)
 return (p.initial.charts?.[chart]||[]).map(([label,n])=>[label,n==null?null:Math.round(n*100)])
}
function chart(key,a,b){
 const current=series(key,a)
 const [, ,link]=cardInfo(key)
 const detail=key==='costs'&&!a.entries&&current.some(([,n])=>n!=null)?`<p class="caption">${trHtml("Sélection initiale, non exhaustive.")}</p>`:''
 if(!b&&key==='trajectory'&&Object.keys(a.totals.aliases||{}).length){
  const single=current.filter(([,n],i)=>n!=null&&a.totals.aliases[i]==null).map(([label,n])=>{
   if((label==='Initial'&&a.totals.evidence.initialVote)||(label==='Voté'&&a.totals.evidence.voteInitial)||(label==='Proposé'&&a.totals.evidence.proposalVote))label="Budget initial voté"
   if(label==='Révisé'&&a.totals.evidence.revisionVote)label="Budget révisé voté"
   return [l10n(label),n]
  })
  return bars(single)+sourceLinks(a,[...metricSources(a,'initial'),...metricSources(a,'voted')],true)+goTo(a,link)
 }
 if(!b)return bars(key==='trajectory'?current.map(([name,n])=>[l10n(name),n]):current)+detail+goTo(a,link)
 const left=new Map(current),right=new Map(series(key,b))
 const lines=[...new Set([...left.keys(),...right.keys()])].map(label=>{
  const n=left.get(label),base=right.get(label)
  const {delta,percent}=difference(n,base)
  return [esc(key==='trajectory'?l10n(label):label),money(n),money(base),euros(delta),delta==null?'—':relative(percent)]
 })
 return table([l10n("Poste"),a.exercise.id,b.exercise.id,l10n("Écart €"),l10n("Écart %")],lines)+detail+goTo(a,link)
}
// L'état global (dont le nonce et les brouillons) ne change jamais lors d'une sélection locale.
function loadYear(ctx,id){
 if(!id)return null
 if(!ctx.cache.has(id)){
  const request=api('dashboard',null,null,{exercise:id}).then(v=>{
   if(v.exercise.id!==id||v.exercise.rev!==ctx.revisions.get(id))throw Error(l10n("Exercice modifié. Actualisez le dossier."))
   return profile(v)
  }).catch(err=>{ctx.cache.delete(id);throw err})
  ctx.cache.set(id,request)
 }
 return ctx.cache.get(id)
}
async function draw(card,{filters=true,focusSort=null}={}){
 const ctx=context,key=card.dataset.card,opt=settings.get(key)
 const [,type]=cardInfo(key)
 const slot=card.querySelector('[data-content]')
 const token=(card.drawToken||0)+1
 card.drawToken=token
 const year=opt.year||ctx.id,ref=opt.compare||''
 const valid=()=>card.isConnected&&ctx===context&&token===card.drawToken
 const reset=card.querySelector('[data-reset]')
 reset.classList.toggle('changed',Object.entries(opt).some(([k,v])=>v!==''&&v!==undefined))
 card.querySelector('[data-compare]')?.classList.toggle('chosen',!!(opt.year||opt.compare))
 try{
  const primary=loadYear(ctx,year),other=loadYear(ctx,ref)
  let a=primary,b=other
  if(primary instanceof Promise||other instanceof Promise){
   slot.textContent=l10n("Chargement…")
   card.setAttribute('aria-busy','true')
   ;[a,b]=await Promise.all([primary,other])
   if(!valid())return
   ctx.cache.set(year,a);if(ref)ctx.cache.set(ref,b)
  }
  if(!valid())return
  if(type==='table'&&filters)card.querySelector('[data-filters]').innerHTML=tableFilters(key,a,b,opt,cardInfo(key)[0])
  let history=S.data.loadedProfiles
  if(key==='power'&&!b&&!history&&electricityPlan(a)){
   // Un nouveau brouillon vide ne doit pas évincer un budget publié de l’historique.
   const others=S.data.years.filter(e=>e.id!==year&&e.state!=='Archivé')
    .sort((x,y)=>Number(y.state==='Publié')-Number(x.state==='Publié')).slice(0,2)
   const results=await Promise.allSettled(others.map(e=>loadYear(ctx,e.id)))
   if(!valid())return
   history=[a,...results.filter(r=>r.status==='fulfilled').map(r=>r.value)]
    .sort((x,y)=>x.exercise.id.localeCompare(y.exercise.id))
  }
  const graph=type==='visual'?visual(key,a,b,opt,history):null
  if(graph){
   card.querySelector('h3').textContent=graph.title
   card.setAttribute('aria-label',graph.title)
   card.querySelector('[data-compare]')?.setAttribute('aria-label',(l10n("Comparer ·")+" ")+graph.title)
  }
  card.classList.toggle('is-over',['variance','execution'].includes(key)&&a.numbers.variance>0)
  const content=graph?graph.html:type==='table'?renderTable(key,a,b,opt):type==='chart'?chart(key,a,b):metric(key,a,b)
  const print=`<p class="dash-print">${year}${ref?(" "+l10n("· Référence")+" ")+ref:''}</p>`
  const label=year!==ctx.id||ref?`<small class="dash-context">${esc(year)} · ${trHtml(a.exercise.state)}</small>`:''
  slot.innerHTML=print+label+content+warning(a,b,key)
  if(focusSort)card.querySelector(`[data-sort="${focusSort}"]`)?.focus({preventScroll:true})
 }catch(err){
  if(valid()){
   slot.innerHTML=`<p class="warn">${esc(err.message)}</p><button data-retry>${trHtml("Réessayer")}</button>`
   card.querySelector('[data-filters]').replaceChildren()
  }
 }finally{if(valid())card.removeAttribute('aria-busy')}
}
function mount(ctx){
 const root=document.querySelector('[data-overview]')
 if(!root||ctx!==context)return
 for(const section of root.querySelectorAll('details.dash-more')){
  const name=section.querySelector('summary').id
  section.open=expanded.has(name)
  section.addEventListener('toggle',()=>{
   if(ctx!==context||!section.isConnected)return
   if(section.open)expanded.add(name)
   else expanded.delete(name)
  })
 }
 for(const card of root.querySelectorAll('[data-card]'))draw(card)
 const change=e=>{
  const el=e.target,key=el.dataset.option
  if(!key||(key==='search')!==(e.type==='input'))return
  const card=el.closest('[data-card]')
  if(!card)return
  const opt=settings.get(card.dataset.card)
  opt[key]=el.value
  if(key==='group'){delete opt.sort;delete opt.dir}
  draw(card,{filters:false})
 }
 root.addEventListener('change',change)
 root.addEventListener('input',change)
 root.addEventListener('click',e=>{
  const btn=e.target.closest('button'),card=btn?.closest('[data-card]')
  if(btn?.dataset.jump){
   const target=root.querySelector('#'+btn.dataset.jump)
   if(target){target.closest('details').open=true;target.focus();target.scrollIntoView({block:'start'})}
   return
  }
  if(!card)return
  const key=card.dataset.card,opt=settings.get(key)
  if(btn.hasAttribute('data-compare'))editPeriods(root,card)
  else if(btn.dataset.mode){
   opt[btn.dataset.mode]=btn.dataset.value
   draw(card)
   card.querySelector(`[data-mode="${btn.dataset.mode}"][aria-pressed="true"]`)?.focus({preventScroll:true})
  }else if(btn.dataset.period){
   opt.year=btn.dataset.period===ctx.id?'':btn.dataset.period
   opt.compare=''
   draw(card)
   card.querySelector('[data-compare]')?.focus({preventScroll:true})
  }else if(btn.hasAttribute('data-reset')){
   settings.set(key,{})
   draw(card)
   card.querySelector('[data-compare]')?.focus({preventScroll:true})
  }else if(btn.dataset.sort){
   const sort=btn.dataset.sort
   opt.dir=(opt.sort||'label')===sort?-(opt.dir||1):1
   opt.sort=sort;draw(card,{filters:false,focusSort:sort})
  }else if(btn.hasAttribute('data-retry'))draw(card)
 })
}
function essentials(p){
 const {exercise:e,numbers:n,budgetIndex:i}=p
 const days=duration(e)
 const dates=periodText(e)+(days==null?'':` · ${days} ${unitLabel(days,'jour')}`)
 const version=versions[i]?.toLowerCase()
 const status=n.actual==null?l10n("Dépenses à obtenir"):e.actual_status==='Approuvé'?l10n("Dépenses approuvées"):e.actual_status==='Partiel'?l10n("Dépenses enregistrées à ce jour"):l10n("Dépenses à vérifier")
 let title,help
 if(n.variance!=null){
  title=n.variance===0?l10n("Dépenses égales au budget"):`${money(Math.abs(n.variance))} ${l10n(n.variance>0?'de plus que le budget':'de moins que le budget')}${locale==='fr-FR'?' '+version:' · '+l10n('Budget '+version)}`
  help=status+(e.actual_status==='Partiel'?l10n(". L’écart peut encore évoluer."):(" "+l10n("· Hors travaux et provisions.")))
 }else if(n.reference!=null){
  title=`${l10n('Budget '+versions[i].toLowerCase())} · ${money(n.reference)}`
  help=l10n("Dépenses à obtenir pour calculer l’écart au budget.")
 }else if(n.actual!=null){
  title=status
  help=l10n("Budget de référence absent. L’écart ne peut pas encore être calculé.")
 }else{
  title=canEdit()?l10n("Préparez le suivi de l’exercice"):l10n("Les comptes de la résidence")
  help=canEdit()?l10n("Renseignez le budget et les dépenses pour suivre les charges courantes."):l10n("Le budget et les dépenses ne sont pas encore disponibles.")
 }
 const approved=S.data.years.find(y=>y.actual_status==='Approuvé'&&y.id!==e.id)
 let action=''
 if(n.actual==null&&approved&&S.handlers?.year)action=button('year:'+approved.id,(l10n("Voir les comptes approuvés")+" ")+approved.id,'year','guide-primary')
 else if(n.reference!=null&&enabled('budget'))action=`<a class="btn guide-primary" href="#budget">${icon('budget')} ${trHtml("Voir le budget")}</a>`
 else if(n.actual!=null&&enabled('expense'))action=`<a class="btn guide-primary" href="#expense">${icon('expense')} ${trHtml("Voir les dépenses")}</a>`
 else if(canEdit()&&n.reference==null&&n.actual==null)action=button('intake',l10n("Importer des documents"),'upload','guide-primary')
 return `<div class="essentials">${guideBand('home',title,help,action,dates)}</div>`
}
export function dashboard(){
 const {view,user,years}=S.data
 const access=user.id+'-'+user.edit+'-'+user.admin
 if(owner!==access){settings.clear();expanded.clear();owner=access}
 const ctx={id:view.exercise.id,revisions:new Map(years.map(e=>[e.id,e.rev])),cache:new Map([[view.exercise.id,profile(view)]])}
 context=ctx
 const e=view.exercise
 const p=ctx.cache.get(e.id)
 const main=['reference','actual','variance','execution']
 const secondary=['over','excess','questions','high']
 const financial=['initial','revised','revision','proposed','voted','funded','concentration','workBudget','works']
 const tracking=enabled('review')?l10n("Suivi de la revue"):l10n("Suivi des questions")
 const activity=[...(enabled('review')?['review']:[]),'done',...(user.edit&&enabled('action')?['actions']:[])]
 const showDue=user.edit&&(enabled('action')||enabled('contract'))
 const chartKeys=S.data.chartKeys||Object.keys(view.initial.charts||{})
 const otherCharts=chartKeys.filter(id=>!['budgetchart','costchart','electricchart'].includes(id)).map(id=>{
  const key='chart:'+id
  cards[key]=[id==='syndicchart'?l10n("Honoraires du syndic"):id,'chart']
  return key
 })
 queueMicrotask(()=>mount(ctx))
 return `<div data-overview>
 <dialog id="period-dialog" aria-labelledby="period-title"></dialog>
 ${essentials(p)}
 <div class="kpis main-kpis">${main.map(frame).join('')}</div>
 ${user.edit?importGuide(view,'overview'):''}
 <div class="dashboard overview-graphics">${frame('distribution')}${frame('monthly')}</div>
 <div class="dash-intro"><h2>${trHtml("À surveiller")}</h2><div class="dash-shortcuts"><button data-jump="review-title">${tracking} ↓</button><button data-jump="tables-title">${trHtml("Tableaux par poste ↓")}</button></div></div>
 <div class="kpis alert-kpis">${secondary.map(frame).join('')}</div>
 <details class="dash-more"><summary id="finance-title">${trHtml("Versions du budget, travaux et graphiques")}</summary>
 <div class="kpis finance-kpis">${financial.map(frame).join('')}</div>
 <div class="dashboard">${['trajectory','costs','allMonths','power',...otherCharts].map(frame).join('')}</div>
 </details>
 <details class="dash-more"><summary class="dash-section" id="review-title">${tracking} · ${p.numbers.questions} ${p.numbers.questions>1?l10n("questions ouvertes"):l10n("question ouverte")}</summary>
 <div class="kpis activity">${activity.map(frame).join('')}</div>
 <div class="dashboard lists">${['focus','documents',...(showDue?['due']:[])].map(frame).join('')}</div>
 </details>
 <details class="dash-more"><summary class="dash-section" id="tables-title">${trHtml("Tableaux par poste et ventilation des dépenses")}</summary>${frame('posts')}${frame('breakdown')}</details>
 ${view.initial.summary?`<article><h2>${trHtml("Lecture du dossier")}</h2><p>${esc(view.initial.summary)}</p></article>`:''}
 <p class="caption">${trHtml("Exercice global")} ${esc(e.id)} · ${esc(e.scope||l10n("Périmètre à confirmer"))} · ${e.end?date(e.start)+' au '+date(e.end):l10n("Dates à préciser")} · ${esc(view.totals.origin)}</p>
 </div>`
}
