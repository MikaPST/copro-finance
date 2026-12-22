import {visual,gauge,electricityPlan} from './dashboard-visuals.js'
import {importGuide,periodText} from './import-guide.js'
import {guideBand} from './section-art.js'
import {esc,money,date,table,empty,state as S,api,icon,button,canEdit,enabled,questionPage} from './ui.js'
import {cards,profile,versions,difference,metricSources,metricEvidence,duration,periodStatus} from './dashboard-model.js'
import {picker,sourceLinks,tableFilters,renderTable,sign,euros,rate,relative} from './dashboard-tables.js'

export function bars(series) {
 const values=series.filter(x=>x[1]!=null)
 if(!values.length)return empty('Données non disponibles')
 const max=Math.max(1,...values.map(x=>Math.abs(x[1])))
 return `<div class="bars">${values.map(([label,n],i)=>`<div class="bar" tabindex="0" title="${esc(label)} · ${money(n)}"><div class="row"><span>${esc(label)}</span><b>${money(n)}</b></div><progress class="c${n<0?3:i%4}" max="${max}" value="${Math.abs(n)}" aria-label="${esc(label)}"></progress></div>`).join('')}</div><details><summary>Voir le tableau</summary>${table(['Libellé','Montant'],values.map(([l,n])=>[esc(l),money(n)]))}</details>`
}
const settings=new Map()
const expanded=new Set()
let owner,context
const cardInfo=key=>cards[key]||[key.slice(6),'chart']
function controls(key,opt){
 const [title]=cardInfo(key)
 const ids=S.data.years.map(x=>x.id)
 const first=[context.id,...ids.filter(id=>id!==context.id)]
 const references=[['',key==='posts'?'Même année':'Aucune'],...ids]
 return `<div class="dash-choices">
 ${picker('year','Exercice',first,opt.year||context.id,title)}
 ${picker('compare','Comparer à',references,opt.compare||'',title)}
 </div>`
}
const glyphs={reference:'budget',actual:'expense',variance:'saving',execution:'compare',revision:'history',funded:'review',concentration:'compare',over:'bell',excess:'compare',questions:'question',high:'bell',documents:'document',distribution:'compare',monthly:'year'}
function frame(key){
 const [title,type]=cardInfo(key)
 const opt=settings.get(key)||{}
 settings.set(key,opt)
 for(const name of ['year','compare'])if(!S.data.years.some(e=>e.id===opt[name]))opt[name]=''
 if(opt.year===context.id)opt.year=''
 const launcher=S.data.years.length>1?`<button type="button" class="dash-compare" data-compare aria-haspopup="dialog" aria-label="Comparer · ${esc(title)}" title="Changer d’exercice ou comparer cette carte"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8h17l-5-5m6 13H4l5 5"/></svg></button>`:''
 return `<article class="dash-card dash-${type}" data-card="${esc(key)}" aria-label="${esc(title)}">
 <div class="dash-head">${glyphs[key]?`<span class="dash-icon">${icon(glyphs[key])}</span>`:''}<h3>${esc(title)}</h3>
 <button type="button" class="dash-reset" title="Revenir à l’exercice global et retirer la comparaison" aria-label="Réinitialiser ${esc(title)} sur l’exercice global" data-reset>${icon('history')}</button>${launcher}</div>
 <div data-filters></div><div data-content aria-live="polite"></div></article>`
}
function editPeriods(root,card){
 const key=card.dataset.card,opt=settings.get(key)
 const dialog=root.querySelector('#period-dialog')
 dialog.innerHTML=`<div class="row"><h2 id="period-title">${esc(card.getAttribute('aria-label'))}</h2><button aria-label="Fermer" data-dismiss>${icon('close')}</button></div>
 <p>Les autres cartes gardent leurs périodes.</p>${controls(key,opt)}
 <footer><button data-dismiss>Annuler</button><button class="apply-period" data-apply>Appliquer</button></footer>`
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
 if(delta==null)return '<span class="missing">Écart indisponible · donnée absente</span>'
 if(type==='rate')return `<b>${sign(delta)}${delta.toLocaleString('fr-FR',{maximumFractionDigits:2})} pt${Math.abs(delta)>1?'s':''}</b>`
 const amount=type==='money'?euros(delta):sign(delta)+delta+' unité'+(Math.abs(delta)===1?'':'s')
 return `<b>${amount}</b> · ${relative(percent)}${percent==null?' (base nulle)':''}`
}
function warning(a,b,key){
 if(!b||a.exercise.id===b.exercise.id)return ''
 const alerts=[]
 if(!a.exercise.scope||a.exercise.scope!==b.exercise.scope)alerts.push('Périmètre différent ou à vérifier')
 const days=[duration(a.exercise),duration(b.exercise)]
 if(days.includes(null))alerts.push('Durée à vérifier')
 else if(days[0]!==days[1])alerts.push('Durées différentes ('+days.join(' et ')+' jours)')
 if(['reference','actual','execution','variance','costs','trajectory','monthly','distribution','over','excess','posts','breakdown'].includes(key)){
  if(a.numbers.actual==null&&b.numbers.actual==null)alerts.push('Réalisé absent pour les deux exercices')
  else for(const p of [a,b])if(p.numbers.actual==null||p.exercise.actual_status!=='Approuvé')alerts.push(p.exercise.id+' · '+periodStatus(p.exercise,p.totals,false))
 }
 return alerts.length?`<p class="dash-warning">${alerts.join(' · ')}</p>`:''
}
function hint(p,key){
 const budget=versions[p.budgetIndex]?.toLocaleLowerCase('fr')
 if(key==='over')return p.comparable.length?`Sur ${p.comparable.length} postes comparables`:'Comparaison indisponible'
 if(key==='excess')return 'Avant compensation par les baisses'
 if(key==='funded')return 'Postes avec un budget positif'
 if(key==='concentration')return 'Du budget de référence'
 if(key==='revision'){
  const d=difference(p.budgets[2],p.budgets[0])
  return d.percent==null?'Budget révisé moins budget initial':relative(d.percent)+' par rapport au budget initial'
 }
 if(key==='variance'&&p.numbers.variance!=null&&p.numbers.reference>0){
  const n=p.numbers.variance
  return n?rate(Math.abs(n)/p.numbers.reference*100)+(n<0?' sous le budget':' au-dessus du budget'):'Budget respecté'
 }
 if(p.totals.evidence?.initialVote){
  if(key==='voted')return 'Budget initial adopté en assemblée'
  if(key==='initial')return 'Montant confirmé par le vote'
  if(key==='reference'&&p.budgetIndex===4)return 'Budget initial voté'
 }
 if(p.totals.evidence?.revisionVote){
  if(key==='voted')return 'Dernier vote · révision adoptée en AG'
  if(key==='initial')return 'Premier budget voté, avant révision'
  if(key==='revised')return 'Révision adoptée en assemblée'
 }
 if(p.totals.evidence?.voteInitial&&key==='initial')return 'Premier budget voté pour cet exercice'
 if(p.totals.evidence?.proposalInitial&&key==='initial')return 'Premier budget voté pour cet exercice'
 if(p.totals.evidence?.proposalVote&&['voted','proposed'].includes(key))return 'Proposition adoptée sans modification'
 if(key==='proposed'&&p.totals.evidence?.revisionProposal)return 'Proposition de révision adoptée'
 if(key==='proposed'&&p.totals.evidence?.voteProposal)return 'Proposition adoptée sans modification'
 if(key==='reference')return budget?'Budget '+budget:'Aucun budget de référence'
 if(key==='review')return `${p.done} / ${p.topics.length} sujets traités`
 if(key==='execution'||key==='variance')return budget?`Sur budget ${budget}${key==='execution'&&p.budgets[p.budgetIndex]===0?' nul':''}`:'Budget de référence absent'
 if(key==='workBudget'&&p.totals.collective?.workCount)return p.totals.collective.workCount+(p.totals.collective.workCount===1?' chantier':' chantiers')
 if(key==='workBudget')return p.projects.length?esc(p.projects.length===1?p.projects[0].title:p.projects.length+' chantiers'):'Aucun budget travaux renseigné'
 if(key==='actual')return p.numbers.actual==null?'Réalisé absent':esc(({Approuvé:'Approuvées',Partiel:'Partielles'})[p.exercise.actual_status]||p.exercise.actual_status)+(p.entries?' · '+p.entries+(p.entries===1?' écriture':' écritures'):'')
 return ({initial:'Prévision de départ',revised:'Dernière révision',proposed:'Préparation de l’AG',voted:'Décision de l’AG',works:'Hors charges courantes'})[key]||''
}
function goTo(p,page){
 if(page==='action'&&!enabled('action'))page='contract'
 if(page==='review'||page==='question')page=questionPage(page)
 if(page&&!enabled(page))return ''
 const id=p.exercise.id
 return page?`<a class="dash-open" href="${id===S.id?'#'+page:'?exercise='+encodeURIComponent(id)+'#'+page}" ${id!==S.id?'target="_blank" rel="noopener"':''}>Ouvrir · ${esc(id)} →</a>`:''
}
function metric(key,a,b){
 const [,type,link]=cardInfo(key)
 const k=key==='focus'?'high':key
 const n=a.numbers[k]
 const amount=type==='money'&&['variance','revision'].includes(k)?euros(n):format(n,type)
 const gaugeView=k==='execution'?gauge(n):''
 const fact=metricEvidence(a,k)
 const missing={actual:'État des dépenses à obtenir',execution:'Dépenses à obtenir',variance:'Dépenses à obtenir',
  works:a.numbers.workBudget!=null?'Factures des travaux à obtenir':'Dépenses de travaux non documentées',
  workBudget:'Aucun vote de travaux identifié'}
 const reason=a.numbers.actual==null||['works','workBudget'].includes(k)?missing[k]:''
 const detailsText=n==null?fact?.detail||'Données non disponibles'+(reason?' · '+reason:''):hint(a,k)
 const sources=type==='list'||(n==null&&!fact)?'':sourceLinks(a,metricSources(a,k),true)
 const main=`<div class="value-line"><strong class="dash-value${fact?.label?' documented-status':''}">${fact?.label||amount}</strong>${gaugeView}</div><small>${detailsText}</small>${sources}`
 let comparisonInfo=''
 if(b){
  const base=b.numbers[k]
  const ref=metricEvidence(b,k)
  const info=base==null?ref?.label||'Données non disponibles':['reference','execution','variance','actual','review'].includes(k)?hint(b,k):''
  comparisonInfo=`<div class="dash-delta"><small>${b.exercise.id} · ${format(base,type)} ${info}</small>${fact?.label||ref?.label?'Écart non calculable':comparison(n,base,type)}${base==null&&!ref?'':sourceLinks(b,metricSources(b,k))}</div>`
 }
 const progress=k==='review'&&n!=null?`<progress max="100" value="${n}" aria-label="Taux de revue"></progress>`:''
 const details=type==='list'?list(key,a)+(b?`<details><summary>Liste de référence · ${b.exercise.id}</summary>${list(key,b)}</details>`:''):''
 const over=k==='over'&&a.overruns.length?`<details class="over-list"><summary>Voir les écarts</summary>${a.overruns.map(row=>`<div class="line"><span>${esc(row.category)}</span><b>${euros(row.delta)}</b>${sourceLinks(a,[...a.current,...a.lines[a.budgetIndex]].filter(d=>d.category===row.category),true)}</div>`).join('')}</details>`:''
 return main+progress+comparisonInfo+details+over+goTo(a,link)
}
function list(key,p){
 const entries=key==='documents'?p.documents:key==='due'?p.due:p.focus
 return entries.slice(0,5).map(d=>`<div class="line"><b>${esc(d.title)}</b>${key==='documents'?sourceLinks(p,[{document:d.id}]):key==='due'?date(d.due):sourceLinks(p,[d])+'<small>'+esc(d.category)+'</small>'}</div>`).join('')||empty('Aucun élément disponible.')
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
 const detail=key==='costs'&&!a.entries&&current.some(([,n])=>n!=null)?'<p class="caption">Sélection initiale, non exhaustive.</p>':''
 if(!b&&key==='trajectory'&&Object.keys(a.totals.aliases||{}).length){
  const single=current.filter(([,n],i)=>n!=null&&a.totals.aliases[i]==null).map(([label,n])=>{
   if((label==='Initial'&&a.totals.evidence.initialVote)||(label==='Voté'&&a.totals.evidence.voteInitial)||(label==='Proposé'&&a.totals.evidence.proposalVote))label='Budget initial voté'
   if(label==='Révisé'&&a.totals.evidence.revisionVote)label='Budget révisé voté'
   return [label,n]
  })
  return bars(single)+sourceLinks(a,[...metricSources(a,'initial'),...metricSources(a,'voted')],true)+goTo(a,link)
 }
 if(!b)return bars(current)+detail+goTo(a,link)
 const left=new Map(current),right=new Map(series(key,b))
 const lines=[...new Set([...left.keys(),...right.keys()])].map(label=>{
  const n=left.get(label),base=right.get(label)
  const {delta,percent}=difference(n,base)
  return [esc(label),money(n),money(base),euros(delta),delta==null?'—':relative(percent)]
 })
 return table(['Poste',a.exercise.id,b.exercise.id,'Écart €','Écart %'],lines)+detail+goTo(a,link)
}
// L'état global (dont le nonce et les brouillons) ne change jamais lors d'une sélection locale.
function loadYear(ctx,id){
 if(!id)return null
 if(!ctx.cache.has(id)){
  const request=api('dashboard',null,null,{exercise:id}).then(v=>{
   if(v.exercise.id!==id||v.exercise.rev!==ctx.revisions.get(id))throw Error('Exercice modifié. Actualisez le dossier.')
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
   slot.textContent='Chargement…'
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
   card.querySelector('[data-compare]')?.setAttribute('aria-label','Comparer · '+graph.title)
  }
  card.classList.toggle('is-over',['variance','execution'].includes(key)&&a.numbers.variance>0)
  const content=graph?graph.html:type==='table'?renderTable(key,a,b,opt):type==='chart'?chart(key,a,b):metric(key,a,b)
  const print=`<p class="dash-print">${year}${ref?' · Référence '+ref:''}</p>`
  const label=year!==ctx.id||ref?`<small class="dash-context">${esc(year)} · ${esc(a.exercise.state)}</small>`:''
  slot.innerHTML=print+label+content+warning(a,b,key)
  if(focusSort)card.querySelector(`[data-sort="${focusSort}"]`)?.focus({preventScroll:true})
 }catch(err){
  if(valid()){
   slot.innerHTML=`<p class="warn">${esc(err.message)}</p><button data-retry>Réessayer</button>`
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
 const dates=periodText(e)+(days==null?'':` · ${days} jour${days>1?'s':''}`)
 const version=versions[i]?.toLocaleLowerCase('fr')
 const status=n.actual==null?'Dépenses à obtenir':e.actual_status==='Approuvé'?'Dépenses approuvées':e.actual_status==='Partiel'?'Dépenses enregistrées à ce jour':'Dépenses à vérifier'
 let title,help
 if(n.variance!=null){
  title=n.variance===0?'Dépenses égales au budget':`${money(Math.abs(n.variance))} de ${n.variance>0?'plus':'moins'} que le budget ${version}`
  help=status+(e.actual_status==='Partiel'?'. L’écart peut encore évoluer.':' · Hors travaux et provisions.')
 }else if(n.reference!=null){
  title=`Budget ${version} de ${money(n.reference)}`
  help='Dépenses à obtenir pour calculer l’écart au budget.'
 }else if(n.actual!=null){
  title=status
  help='Budget de référence absent. L’écart ne peut pas encore être calculé.'
 }else{
  title=canEdit()?'Préparez le suivi de l’exercice':'Les comptes de la résidence'
  help=canEdit()?'Renseignez le budget et les dépenses pour suivre les charges courantes.':'Le budget et les dépenses ne sont pas encore disponibles.'
 }
 const approved=S.data.years.find(y=>y.actual_status==='Approuvé'&&y.id!==e.id)
 let action=''
 if(n.actual==null&&approved&&S.handlers?.year)action=button('year:'+approved.id,'Voir les comptes approuvés '+approved.id,'year','guide-primary')
 else if(n.reference!=null&&enabled('budget'))action=`<a class="btn guide-primary" href="#budget">${icon('budget')} Voir le budget</a>`
 else if(n.actual!=null&&enabled('expense'))action=`<a class="btn guide-primary" href="#expense">${icon('expense')} Voir les dépenses</a>`
 else if(canEdit()&&n.reference==null&&n.actual==null)action=button('intake','Importer des documents','upload','guide-primary')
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
 const tracking=enabled('review')?'Suivi de la revue':'Suivi des questions'
 const activity=[...(enabled('review')?['review']:[]),'done',...(user.edit&&enabled('action')?['actions']:[])]
 const showDue=user.edit&&(enabled('action')||enabled('contract'))
 const chartKeys=S.data.chartKeys||Object.keys(view.initial.charts||{})
 const otherCharts=chartKeys.filter(id=>!['budgetchart','costchart','electricchart'].includes(id)).map(id=>{
  const key='chart:'+id
  cards[key]=[id==='syndicchart'?'Honoraires du syndic':id,'chart']
  return key
 })
 queueMicrotask(()=>mount(ctx))
 return `<div data-overview>
 <dialog id="period-dialog" aria-labelledby="period-title"></dialog>
 ${essentials(p)}
 <div class="kpis main-kpis">${main.map(frame).join('')}</div>
 ${user.edit?importGuide(view,'overview'):''}
 <div class="dashboard overview-graphics">${frame('distribution')}${frame('monthly')}</div>
 <div class="dash-intro"><h2>À surveiller</h2><div class="dash-shortcuts"><button data-jump="review-title">${tracking} ↓</button><button data-jump="tables-title">Tableaux par poste ↓</button></div></div>
 <div class="kpis alert-kpis">${secondary.map(frame).join('')}</div>
 <details class="dash-more"><summary id="finance-title">Versions du budget, travaux et graphiques</summary>
 <div class="kpis finance-kpis">${financial.map(frame).join('')}</div>
 <div class="dashboard">${['trajectory','costs','allMonths','power',...otherCharts].map(frame).join('')}</div>
 </details>
 <details class="dash-more"><summary class="dash-section" id="review-title">${tracking} · ${p.numbers.questions} ${p.numbers.questions>1?'questions ouvertes':'question ouverte'}</summary>
 <div class="kpis activity">${activity.map(frame).join('')}</div>
 <div class="dashboard lists">${['focus','documents',...(showDue?['due']:[])].map(frame).join('')}</div>
 </details>
 <details class="dash-more"><summary class="dash-section" id="tables-title">Tableaux par poste et ventilation des dépenses</summary>${frame('posts')}${frame('breakdown')}</details>
 ${view.initial.summary?`<article><h2>Lecture du dossier</h2><p>${esc(view.initial.summary)}</p></article>`:''}
 <p class="caption">Exercice global ${esc(e.id)} · ${esc(e.scope||'Périmètre à confirmer')} · ${e.end?date(e.start)+' au '+date(e.end):'Dates à préciser'} · ${esc(view.totals.origin)}</p>
 </div>`
}
