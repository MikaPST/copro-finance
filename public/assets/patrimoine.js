import {state as S,rows,button,canEdit,enabled,choices,esc,icon,money,date,notify,modal} from './ui.js'
import {audit,quantity,searchBox} from './finance-ui.js'
import {sourceLinks,sourceReferences} from './dashboard-tables.js'
import {prepareAssets,selectAssets,suggestions,workSteps} from './patrimoine-model.js'
import {bannerArt} from './section-art.js'
import {legacyPanel,reviewLegacy} from './contract-review.js'
import {savingsComparison,mountSavingsComparison} from './savings-comparison.js'

const pages={
 saving:{
  label:'économie',create:'Ajouter une économie',search:'Économie, période, référence…',
  filters:[['','Toutes'],['Estimé','Estimées'],['Réalisé','Réalisées']],
  sorts:[['amount','Montant décroissant'],['name','Nom de A à Z']],
  start:'Suivre les économies de la résidence',intro:'Comparez deux périodes, notez le gain attendu puis confirmez-le à partir des factures.',
  steps:[['compare','Comparer','Choisissez la période et le montant de référence.'],['saving','Estimer','Décrivez le calcul du gain attendu.'],['checked','Confirmer','Actualisez la même fiche avec le montant obtenu.']]
 },
 work:{
  label:'chantier',create:'Ajouter un chantier',search:'Chantier, prestataire, facture…',
  filters:[['','Tous'],...workSteps.map((status,i)=>[status,['À étudier','Votés','En cours','Terminés'][i]])],
  sorts:[['progress','Par avancement'],['recent','Plus récents'],['amount','Budget décroissant'],['name','Nom de A à Z']],
  start:'Suivre un chantier de A à Z',intro:'Regroupez la décision d’assemblée, les devis et les factures de chaque chantier hors charges courantes.',
  steps:[['assembly','Décision','Créez le projet à l’étude ou indiquez le montant voté.'],['contract','Devis','Ajoutez les offres et marquez celles retenues.'],['expense','Factures','Reliez les dépenses au chantier pour suivre le budget.']]
 },
 contract:{
  label:'contrat',create:'Ajouter un contrat',search:'Contrat, prestataire, tarif…',
  filters:[['','Tous'],['soon','Sous 30 jours'],['past','Échéance passée'],['later','Plus tard']],
  sorts:[['due','Par échéance'],['supplier','Par prestataire'],['name','Nom de A à Z']],
  start:'Anticiper les renouvellements',intro:'Rassemblez les contrats de la résidence, leurs échéances et les tarifs de chaque prestataire.',
  steps:[['contract','Contrat','Ajoutez le prestataire et les dates du contrat.'],['bell','Échéance','Choisissez le jour où le Conseil doit agir.'],['history','Tarifs','Conservez chaque nouveau tarif avec sa date et sa source.']]
 }
}
const edit=(kind,id,label='Modifier')=>canEdit()?button('form:'+kind+':'+id,label,'pencil','pat-edit'):''
const follow=(key,id,label,glyph='add',style='')=>`<button type="button" class="${style}" data-follow="${key}" data-ref="${esc(id)}">${glyph?icon(glyph):''}${esc(label)}</button>`
const chip=(label,tone)=>`<span class="pat-chip ${tone}">${esc(label)}</span>`
const fact=(label,value)=>`<div class="pat-fact"><small>${label}</small><b>${value}</b></div>`
const supporting=(p,row)=>`<div class="pat-support">${sourceLinks(p,[row.data],true)}${audit(row)}</div>`
const entryDate=iso=>`<time datetime="${esc(iso)}">${date(iso)}</time>`
const pill=(status)=>chip(status,({'À étudier':'gold','Voté':'purple','En cours':'blue','Terminé':'green'})[status])
const drawer=(label,inside,key='detail')=>`<details class="pat-drawer" data-section="${key}"><summary>${label}</summary><div>${inside}</div></details>`
const stepList=page=>`<div class="pat-steps">${page.steps.map(([glyph,label,help])=>`<div><span class="fin-icon">${icon(glyph)}</span><div><h3>${label}</h3><small>${help}</small></div></div>`).join('')}</div>`

function evidenceFor({p,entries,kind,internal}){
 // Les agrégats de la publication peuvent inclure des lignes dont les pièces restent privées.
 // Les liens viennent exclusivement des fiches visibles dans cet exercice.
 const match=key=>entries.filter(e=>!key||e.key===key).map(e=>e.d)
 const lists=kind==='saving'?[match('Réalisé'),match('Estimé')]:
  kind==='contract'?[match(),match('soon'),match('past')]:
  [p.projects,...(internal?[entries.flatMap(e=>e.children.filter(r=>r.data.accepted).map(r=>r.data))]:[]),p.workLines]
 return lists.map(lines=>sourceReferences(p,lines))
}
function proofButton(refs,i,name){
 if(!refs?.length)return ''
 const title=esc('Justificatifs · '+name+' · '+(refs.length===1?refs[0].text:quantity(refs.length,'référence')))
 const attrs=`class="pat-proof" aria-label="${title}" title="${title}"`
 return refs.length===1?`<a ${attrs} href="${esc(refs[0].href)}" target="_blank" rel="noopener">PDF ↗</a>`:
  `<button type="button" ${attrs} data-pat-proof="${i}">PDF · ${refs.length}</button>`
}
function banner(model,proofs){
 const {p,entries,kind,internal,realized,estimated,done,soon,past,today,next,accepted}=model
 const n=entries.length,page=pages[kind],{numbers,totals}=p
 const na=kind==='work'&&totals.evidence?.noWorks
 const art=bannerArt(kind)
 const add=canEdit()?button('form:'+kind,page.create,'add','pat-create'):''
 if(na||(!n&&(kind!=='work'||numbers.workBudget==null&&numbers.works==null))){
  const title=na?'Aucun chantier signalé':!internal?'Aucune '+(kind==='saving'?'économie':'fiche de travaux')+' publiée':page.start
  const hint=na?'Les annexes 4 et 5 ne signalent aucune opération de travaux.':
    !internal?'Le Conseil n’a publié aucune fiche pour cet exercice.':page.intro
  return `<div class="pat-banner pat-welcome illustrated-band"><div><h2>${title}</h2><p>${hint}</p>
   ${na?sourceLinks(p,[na],true):''}${add}</div>${art}</div>${canEdit()&&!na?stepList(page):''}`
 }
 let index=0
 function metric(name,value,note,glyph){
  const i=index++
  return `<div class="pat-stat"><span>${icon(glyph)}${name}${proofButton(proofs[i],i,name)}</span><strong>${value}</strong><small>${note}</small></div>`
 }
 let stats
 if(kind==='saving'){
  stats=metric('Économies réalisées',money(realized),done?quantity(done,'fiche')+(done>1?' confirmées':' confirmée'):'Aucun gain confirmé','saving')+
   metric('Estimations',money(estimated),estimated==null?'Aucune estimation':quantity(n-done,'fiche')+' à confirmer','clock')+
   metric('Fiches confirmées',done+' / '+n,`<progress value="${done}" max="${n}" aria-label="Fiches confirmées"></progress>`,'checked')
 }else if(kind==='contract'){
  stats=metric('Contrats suivis',String(n),'Au '+date(today),'contract')+
   metric('Sous 30 jours',String(soon),next?'Prochaine le '+date(next):'Aucune échéance proche','bell')+
   metric('Échéances passées',String(past),past?'Renouvellement à vérifier':'Aucune date dépassée','history')
 }else{
  const count=totals.collective?.workCount??p.projects.length
  stats=metric('Budget voté',money(numbers.workBudget),count?quantity(count,'chantier')+' avec budget':'Montant non renseigné','budget')+
   (internal?metric('Devis retenus',money(accepted),accepted==null?'Aucun devis retenu':'Engagements sur devis','contract'):'')+
   metric('Dépenses',money(numbers.works),numbers.works==null?'Aucune dépense connue':'Travaux hors provisions','expense')
 }
 return `<div class="pat-banner illustrated-band">${stats}${art}</div>`
}

function priceList(p,entry){
 const {children}=entry
 if(!children.length)return '<p>Aucun tarif renseigné pour ce contrat.</p>'
 const max=Math.max(...children.map(r=>Math.abs(r.data.amount)),1)
 return `<div class="pat-history">${children.map(r=>{
  const d=r.data
  return `<div class="pat-history-line"><div>${entryDate(d.date)}<small>${esc(d.source)}</small>${supporting(p,r)}</div>
   <div><b>${money(d.amount)}</b><progress aria-hidden="true" class="${d.amount<0?'negative':''}" max="${max}" value="${Math.abs(d.amount)}"></progress></div>
   ${edit('price',r.id,'Modifier le tarif')}</div>`
 }).join('')}</div>`
}

function relatedTasks(kind,id){
 if(!S.data.user.edit||!enabled('action'))return ''
 const active=rows('action').filter(r=>r.data[kind]===id&&r.data.status!=='Terminé')
 if(!active.length)return canEdit()?follow('task',id,'Planifier une action','action'):''
 return `<div class="pat-tasks">${active.map(({data:d})=>`<div>${icon('action')}<div><b>${esc(d.title)}</b>
  <small>${esc(d.status)} · ${esc(d.owner)||'Non attribuée'} · ${d.due?date(d.due):'Date à définir'}</small></div></div>`).join('')}
  <a href="#action">Ouvrir les actions →</a></div>`
}

function contractCard({p},entry){
 const {d,row,id,key,label,children}=entry,price=children[0]?.data
 const [year,month,day]=d.due.split('-')
 const shortMonth=['janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'][Number(month)-1]
 const tone={past:'red',soon:'gold',later:'blue'}[key]
 const meeting=relatedTasks('contract',id)
 return `<article class="pat-card pat-contract" data-asset="${esc(id)}">
  <div class="pat-contract-body">
   <div class="pat-calendar ${tone}" aria-hidden="true"><span>${shortMonth}</span><strong>${esc(day)}</strong><small>${esc(year)}</small></div>
   <div class="pat-name"><h3>${esc(d.title)}</h3><small>${esc(d.supplier)}</small></div>
   <div class="pat-due">${chip(label,tone)}<small>Échéance du ${entryDate(d.due)}</small></div>
   ${fact('Fin du contrat',entryDate(d.end))}
   ${fact('Dernier tarif saisi',price?money(price.amount)+`<small>du ${date(price.date)}</small>`:'—')}
  </div>
  <div class="pat-folds">
   ${drawer('Conditions et préavis',`<div class="pat-terms">${fact('Début',date(d.start))}${fact('Fin',date(d.end))}${fact('Renouvellement',esc(d.renewal))}${fact('Préavis',esc(d.notice))}</div>${supporting(p,row)}${meeting}`)}
   ${drawer('Historique tarifaire <b>'+children.length+'</b>',priceList(p,entry),'price')}
   <div class="pat-actions">${canEdit()?follow('price',id,'Ajouter un tarif'):''}${edit('contract',id)}</div>
  </div>
 </article>`
}

function savingCard({p},entry){
 const {d,row,id}=entry,done=d.status==='Réalisé'
 return `<article class="pat-card pat-saving" data-asset="${esc(id)}">
  <div class="pat-saving-head">
   <span class="pat-emblem ${done?'green':'gold'}">${icon(done?'saving':'clock')}</span>
   <div class="pat-name"><h3>${esc(d.title)}</h3><small>${icon('year')}${esc(d.period)}</small></div>
   <div class="pat-amount ${done?'green':'gold'}">${chip(done?'Réalisée':'Estimée',done?'green':'gold')}<strong>${money(d.amount)}</strong></div>
  </div>
  <div class="pat-baseline">${icon('compare')}<div><small>Base de comparaison</small><span>${esc(d.baseline)}</span></div></div>
  <div class="pat-folds">
   ${drawer('Calcul et justificatifs',`<p>${esc(d.method)}</p>${d.source?`<small>Source · ${esc(d.source)}</small>`:''}${supporting(p,row)}`)}
   <div class="pat-actions">${!done&&canEdit()?follow('confirm',id,'Confirmer le gain','checked'):''}${edit('saving',id)}</div>
  </div>
 </article>`
}

function quoteList(p,{children,remaining}){
 if(!children.length)return '<p>Aucun devis associé à ce chantier.</p>'
 return children.map(r=>`<div class="pat-quote">
   <div><b>${esc(r.data.supplier)}</b><small>${date(r.data.date)}</small></div>
   ${chip(r.data.accepted?'Retenu':'Non retenu',r.data.accepted?'green':'neutral')}
   <b>${money(r.data.amount)}</b>${edit('quote',r.id,'Modifier le devis')}
   ${supporting(p,r)}</div>`).join('')+
  (remaining==null?'':`<div class="pat-balance">${remaining<0?'Devis au-delà du budget':'Reste à engager sur devis'} <b>${money(Math.abs(remaining))}</b></div>`)
}

function workCard({p,internal},entry){
 const {d,row,id,voted,accepted,cost,delta,children,tickets,partial}=entry
 const study=d.status==='À étudier'
 const ratio=delta!=null&&voted>0&&cost>=0?cost/voted*100:null
 const deltaLabel=delta==null?'':delta===0?'Budget atteint':delta>0?'Dépassement de '+money(delta):money(-delta)+' sous le budget'
 const pct=ratio!=null?ratio.toLocaleString('fr-FR',{maximumFractionDigits:1})+' % du budget':''
 const bar=ratio==null?'':`<progress value="${Math.min(ratio,100)}" max="100" aria-label="Budget consommé" aria-valuetext="${pct}"></progress>`
 const action=relatedTasks('work',id)
 // Les anciens imports de PV rangeaient la date prévue dans le champ de décision.
 // N'afficher une date d'AG que si le même PDF permet de la retrouver sans ambiguïté.
 const legacy=!d.plannedDate&&!study&&(d.source==='Résolutions du procès-verbal'||!internal&&!d.source)
 const dates=legacy&&internal?[...new Set(rows('meeting').filter(m=>m.data.references?.some(ref=>
  d.references?.some(r=>r.document===ref.document&&r.file===ref.file))).map(m=>m.data.date))]:[]
 const heading=legacy?(dates.length===1?'AG du '+entryDate(dates[0]):'Date du vote à vérifier'):
  (study?(d.source==='Chantier repéré sur le relevé de dépenses'?'Écriture du ':'Étude du '):'Décision du ')+entryDate(d.date)
 // Les références du relevé suivent les tickets visibles et leurs droits,
 // quel que soit l'ordre d'import. Le vote garde ses propres preuves.
 const ledger=new Set(p.documents.filter(doc=>doc.category==='Relevé de dépenses').map(doc=>doc.id))
 const pages=tickets.flatMap(t=>t.data.references||[]).filter(ref=>ledger.has(ref.document))
 const proof={...row,data:{...d,references:[...(d.references||[]),...pages]}}
 const postings=[...new Set(tickets.map(t=>t.data.date))].sort()
 const decision=`<p>${esc(d.decision)}</p>
   ${postings.length?`<p>${postings.length===1?'Écriture du ':'Écritures du '}${entryDate(postings[0])}${postings.length>1?' au '+entryDate(postings.at(-1)):''}</p>`:''}
   ${d.source?`<small>Source · ${esc(d.source)}</small>`:''}${supporting(p,proof)}${action}`
 return `<article class="pat-card pat-work" data-asset="${esc(id)}">
  <div class="pat-work-head"><span class="pat-emblem green">${icon('work')}</span>
   <div class="pat-name"><h3>${esc(d.title)}</h3><small>${heading}</small>
    ${d.plannedDate?`<small>Travaux prévus le ${entryDate(d.plannedDate)}</small>`:''}
    ${legacy?`<small>Date importée à vérifier · ${entryDate(d.date)}</small>`:''}</div>
   ${pill(d.status)}</div>
  <div class="pat-money">
   ${fact(study?'Montant à l’étude':'Budget voté',money(d.amount))}
   ${internal?fact('Devis retenus',money(accepted)):''}
   ${fact(partial?'Dépenses publiées':'Dépenses',money(cost))}
  </div>
  <div class="pat-spend ${delta>0?'red':'green'}">
   ${bar}<div><span>${pct}</span><b>${deltaLabel||(
    partial?'Seules les dépenses partagées sont détaillées.':study?'En attente du vote':voted==null?'Budget voté à préciser':'Aucune dépense enregistrée')}</b></div>
  </div>
  <div class="pat-folds">
   ${drawer('Décision et justificatifs',decision)}
   ${internal?drawer('Devis <b>'+children.length+'</b>',quoteList(p,entry),'quote'):''}
   ${tickets.length?follow('tickets',id,'Voir '+quantity(tickets.length,'ticket'),'expense','pat-tickets'):''}
  </div>
  ${canEdit()?`<div class="pat-actions">${follow('quote',id,'Ajouter un devis')}${follow('expense',id,'Saisir une dépense')}${edit('work',id)}</div>`:''}
 </article>`
}

function leads({kind,entries,p},items){
 if(!items.length||!canEdit())return ''
 const saving=kind==='saving'
 const heading=saving?'Postes sous le budget':'Contrats à vérifier'
 const note=saving?'Un écart peut venir d’une facture manquante. Vérifiez les tickets avant de chiffrer une économie.':
  'Vérifiez les dates sur le contrat signé. Une facture peut être répartie sur plusieurs écritures et une référence peut revenir chaque mois.'
 const lead=(item,i)=>{
  if(item.mandate)return `<div class="pat-lead pat-mandate">
   <div><b>Mandat de syndic</b><small>${esc(item.supplier||'Prestataire à préciser')} · du ${date(item.start)} au ${date(item.end)}</small>
   ${sourceLinks(p,[item],true)}</div>
   <div class="pat-actions">${follow('lead',i,'Vérifier le mandat','review','button-confirm')}</div>
  </div>`
  const count=quantity(item.n,'écriture')+(item.identified?' · '+quantity(item.referencesCount,'référence')+
    (item.identified<item.n?' sur '+quantity(item.identified,'ligne'):''):'')
  return `<div class="pat-lead">
   <div><b>${esc(item.name)}</b><small>${saving?money(item.actual)+' dépensés sur '+money(item.budget):count}</small></div>
   ${saving?`<div class="pat-lead-chart"><progress max="${item.budget}" value="${item.actual}" aria-label="Budget consommé"></progress>
    <small>Écart de ${money(item.gap)}</small></div>`:''}
   <div class="pat-actions">${follow('inspect',i,'Voir les tickets','expense')}${follow('lead',i,saving?'Étudier une économie':'Créer un contrat')}</div>
  </div>`
 }
 return `<details class="pat-leads" ${entries.length?'':'open'}>
  <summary>${icon(saving?'compare':'search')}${heading}<span>${quantity(items.length,'piste')}</span></summary>
  <div><p>${note}</p>${items.map(lead).join('')}</div>
 </details>`
}

const savedLabels={saving:'Économie enregistrée',quote:'Devis enregistré',work:'Chantier enregistré',price:'Tarif enregistré',contract:'Contrat enregistré',action:'Action enregistrée',expense:'Dépense enregistrée'}
function contextual(button,model,leads){
 const key=button.dataset.follow,id=button.dataset.ref
 const {kind,p,entries}=model
 const entry=entries.find(x=>x.id===id)
 const item=leads[id]
 if(key==='tickets'||key==='inspect'){
  S.expensePost=key==='tickets'?{view:S.data.view,work:id}:item.category?
   {view:S.data.view,category:item.category}:{view:S.data.view,supplier:item.name}
  location.hash='expense'
  return
 }
 if(!canEdit())return
 if(S.locked)return notify('Terminez l’enregistrement en cours avant de continuer.')
 const form=S.handlers.form
 if(key==='lead'&&item.mandate)return form('contract',undefined,{title:item.name,supplier:item.supplier,
  start:item.start,end:item.end,references:item.references})
 if(key==='lead')return form(kind,undefined,kind==='saving'?
   {title:item.name,period:p.exercise.id,baseline:'Budget de référence · '+item.category,status:'Estimé'}:{supplier:item.name})
 if(!entry)return
 if(key==='confirm')return form('saving',id,{status:'Réalisé'})
 if(key==='quote'||key==='price')return form(key,undefined,{[kind]:id})
 if(key==='expense')return form('expense',undefined,{work:id})
 if(key==='task'&&enabled('action'))return form('action',undefined,{[kind]:id,due:entry.d.due,
  title:((kind==='contract'?'Vérifier le renouvellement · ':'Faire le point · ')+entry.d.title).slice(0,500)})
}

function toolbar(page,entries,kind){
 const count=status=>status?entries.filter(e=>e.key===status).length:entries.length
 return `<div class="pat-tools">
  <div class="pat-filters" role="group" aria-label="Filtrer les fiches">
   ${page.filters.map(([id,label])=>`<button type="button" data-pat-filter="${id}" aria-pressed="${!id}">${label}<span>${count(id)}</span></button>`).join('')}
  </div>
  <div class="pat-query">${searchBox(kind,page.search,'')}
   <select class="exp-choice" aria-label="Filtrer les fiches" data-pat-select>${choices(page.filters.map(([id,label])=>[id,label+' ('+count(id)+')']))}</select>
   <select class="exp-choice" aria-label="Trier les fiches" data-pat-sort>${choices(page.sorts)}</select>
  </div>
 </div>`
}

export function patrimoine(){
 const kind=S.page,page=pages[kind],view=S.data.view
 const model=prepareAssets(view,kind,S.data.user.edit),{entries,p,internal}=model
 const proofs=evidenceFor(model)
 const items=suggestions(model)
 const saved=S.savedAsset
 delete S.savedAsset
 const hasData=entries.length>0
 const cards={saving:savingCard,contract:contractCard,work:workCard}
 const hints={
  saving:internal?'Les estimations restent séparées du gain réalisé.':'Seules les économies publiées figurent ici.',
  work:internal?'Les devis retenus représentent les engagements. Les dépenses excluent les provisions.':'Les totaux de l’exercice incluent les travaux dont le détail reste privé.',
  contract:'Les échéances suivent les dates d’action indiquées par le Conseil.'
 }
 const publicOnly=!hasData&&kind==='work'&&!internal&&(p.numbers.workBudget!=null||p.numbers.works!=null)
 queueMicrotask(()=>{
  const root=document.querySelector('[data-patrimoine]')
  if(!root||S.page!==kind||S.data.view!==view)return
  if(kind==='saving')mountSavingsComparison(root,model,view)
  const get=selector=>root.querySelector(selector)
  const list=get('.pat-list'),input=get('[data-find]'),sort=get('[data-pat-sort]'),filter=get('[data-pat-select]')
  let status=''
  function draw(){
   const query=input.value
   const values=selectAssets(entries,{query,status,sort:sort.value})
   get('[data-pat-result]').textContent=quantity(values.length,page.label)
   get('[data-pat-reset]').hidden=!status&&!query
   filter.value=status
   list.innerHTML=values.map(entry=>cards[kind](model,entry)).join('')||
    `<div class="fin-empty">${icon('search')}Aucune fiche ne correspond à ces filtres.</div>`
   for(const el of root.querySelectorAll('[data-pat-filter]'))el.setAttribute('aria-pressed',String(el.dataset.patFilter===status))
  }
  if(hasData){
   input.oninput=sort.onchange=draw
   filter.onchange=()=>{status=filter.value;draw()}
   draw()
   if(saved?.year===S.id&&saved.kind===kind){
    const entry=[...list.children].find(el=>el.dataset.asset===saved.id)
    if(entry){
     const details=entry.querySelector('[data-section="'+(saved.child==='action'?'detail':saved.child)+'"]')
     if(details)details.open=true
     entry.classList.add('pat-saved')
     entry.scrollIntoView({block:'nearest'})
     notify(savedLabels[saved.child])
    }
   }
  }
  root.onclick=event=>{
   const el=event.target.closest('button')
   if(!el||S.data.view!==view||view.exercise.id!==S.id)return
   if(el.hasAttribute('data-pat-proof')){
    const refs=proofs[Number(el.dataset.patProof)]
    modal('Justificatifs de l’exercice '+view.exercise.id,`<div class="pat-proof-list">${refs.map(ref=>
     `<a href="${esc(ref.href)}" target="_blank" rel="noopener">${icon('document')}${esc(ref.text)} ↗</a>`).join('')}</div>`)
   }
   if(el.dataset.contractReview)reviewLegacy(view,el.dataset.contractReview)
   if(el.dataset.follow)contextual(el,model,items)
   if(el.hasAttribute('data-pat-filter')){status=el.dataset.patFilter;draw()}
   if(el.hasAttribute('data-pat-reset')){
    input.value=status=''
    sort.selectedIndex=0
    draw()
    input.focus({preventScroll:true})
   }
  }
 })
 return `<section class="fin-page pat-page" data-patrimoine="${kind}">
  ${banner(model,proofs)}
  ${kind==='saving'?savingsComparison(p,S.data.years):''}
  ${hasData?`<div class="pat-toolbar">
    <div><h2>${({saving:'Suivi des économies',work:'Chantiers',contract:'Échéancier'})[kind]}</h2><small>${hints[kind]}</small></div>
    ${canEdit()?button('form:'+kind,page.create,'add','button-confirm'):''}
   </div>
   ${toolbar(page,entries,kind)}
   <div class="pat-match"><b role="status" data-pat-result></b><button type="button" data-pat-reset hidden>Tout afficher</button></div>
   <div class="pat-list"></div>`:publicOnly?'<p class="pat-public">Le Conseil a publié la synthèse des travaux. Aucune fiche détaillée n’est partagée pour cet exercice.</p>':''}
  ${leads(model,items)}
  ${kind==='contract'?legacyPanel(view):''}
 </section>`
}
