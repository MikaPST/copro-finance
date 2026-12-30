import {t as l10n, trHtml, locale} from './i18n.js'
import {state as S,rows,button,canEdit,enabled,choices,esc,icon,money,date,notify,modal} from './ui.js'
import {audit,quantity,searchBox} from './finance-ui.js'
import {sourceLinks,sourceReferences} from './dashboard-tables.js'
import {prepareAssets,selectAssets,suggestions,workSteps} from './patrimoine-model.js'
import {bannerArt} from './section-art.js'
import {legacyPanel,reviewLegacy} from './contract-review.js'
import {savingsComparison,mountSavingsComparison} from './savings-comparison.js'

const pages={
 saving:{
  label:l10n("économie"),create:l10n("Ajouter une économie"),search:l10n("Économie, période, référence…"),
  filters:[['',l10n("Toutes")],["Estimé",l10n("Estimées")],['Réalisé',l10n("Réalisées")]],
  sorts:[['amount',l10n("Montant décroissant")],['name',l10n("Nom de A à Z")]],
  start:l10n("Suivre les économies de la résidence"),intro:l10n("Comparez deux périodes, notez le gain attendu puis confirmez-le à partir des factures."),
  steps:[['compare',l10n("Comparer"),l10n("Choisissez la période et le montant de référence.")],['saving',l10n("Estimer"),l10n("Décrivez le calcul du gain attendu.")],['checked',l10n("Confirmer"),l10n("Actualisez la même fiche avec le montant obtenu.")]]
 },
 work:{
  label:l10n("chantier"),create:l10n("Ajouter un chantier"),search:l10n("Chantier, prestataire, facture…"),
  filters:[['',l10n("Tous")],...workSteps.map((status,i)=>[status,[l10n("À étudier"),l10n("Votés"),l10n("En cours"),l10n("Terminés")][i]])],
  sorts:[['progress',l10n("Par avancement")],['recent',l10n("Plus récents")],['amount',l10n("Budget décroissant")],['name',l10n("Nom de A à Z")]],
  start:l10n("Suivre un chantier de A à Z"),intro:l10n("Regroupez la décision d’assemblée, les devis et les factures de chaque chantier hors charges courantes."),
  steps:[['assembly',l10n("Décision"),l10n("Créez le projet à l’étude ou indiquez le montant voté.")],['contract',l10n("Devis"),l10n("Ajoutez les offres et marquez celles retenues.")],['expense',l10n("Factures"),l10n("Reliez les dépenses au chantier pour suivre le budget.")]]
 },
 contract:{
  label:l10n("contrat"),create:l10n("Ajouter un contrat"),search:l10n("Contrat, prestataire, tarif…"),
  filters:[['',l10n("Tous")],['soon',l10n("Sous 30 jours")],['past',l10n("Échéance passée")],['later',l10n("Plus tard")]],
  sorts:[['due',l10n("Par échéance")],['supplier',l10n("Par prestataire")],['name',l10n("Nom de A à Z")]],
  start:l10n("Anticiper les renouvellements"),intro:l10n("Rassemblez les contrats de la résidence, leurs échéances et les tarifs de chaque prestataire."),
  steps:[['contract',l10n("Contrat"),l10n("Ajoutez le prestataire et les dates du contrat.")],['bell',l10n("Échéance"),l10n("Choisissez le jour où le Conseil doit agir.")],['history',l10n("Tarifs"),l10n("Conservez chaque nouveau tarif avec sa date et sa source.")]]
 }
}
const edit=(kind,id,label=l10n("Modifier"))=>canEdit()?button('form:'+kind+':'+id,label,'pencil','pat-edit'):''
const follow=(key,id,label,glyph='add',style='')=>`<button type="button" class="${style}" data-follow="${key}" data-ref="${esc(id)}">${glyph?icon(glyph):''}${esc(label)}</button>`
const chip=(label,tone)=>`<span class="pat-chip ${tone}">${esc(label)}</span>`
const fact=(label,value)=>`<div class="pat-fact"><small>${label}</small><b>${value}</b></div>`
const supporting=(p,row)=>`<div class="pat-support">${sourceLinks(p,[row.data],true)}${audit(row)}</div>`
const entryDate=iso=>`<time datetime="${esc(iso)}">${date(iso)}</time>`
const pill=(status)=>chip(l10n(status),({'À étudier':'gold','Voté':'purple','En cours':'blue','Terminé':'green'})[status])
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
 const title=esc((l10n("Justificatifs ·")+" ")+name+' · '+(refs.length===1?refs[0].text:quantity(refs.length,'référence')))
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
  const title=na?l10n("Aucun chantier signalé"):!internal?(l10n("Aucune")+" ")+(kind==='saving'?l10n("économie"):l10n("fiche de travaux"))+(" "+l10n("publiée")):page.start
  const hint=na?l10n("Les annexes 4 et 5 ne signalent aucune opération de travaux."):
    !internal?l10n("Le Conseil n’a publié aucune fiche pour cet exercice."):page.intro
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
  stats=metric(l10n("Économies réalisées"),money(realized),done?quantity(done,'fiche')+(done>1?(" "+l10n("confirmées")):(" "+l10n("confirmée"))):l10n("Aucun gain confirmé"),'saving')+
   metric(l10n("Estimations"),money(estimated),estimated==null?l10n("Aucune estimation"):quantity(n-done,'fiche')+(" "+l10n("à confirmer")),'clock')+
   metric(l10n("Fiches confirmées"),done+' / '+n,`<progress value="${done}" max="${n}" aria-label="${trHtml("Fiches confirmées")}"></progress>`,'checked')
 }else if(kind==='contract'){
  stats=metric(l10n("Contrats suivis"),String(n),l10n('Au')+' '+date(today),'contract')+
   metric(l10n("Sous 30 jours"),String(soon),next?(l10n("Prochaine le")+" ")+date(next):l10n("Aucune échéance proche"),'bell')+
   metric(l10n("Échéances passées"),String(past),past?l10n("Renouvellement à vérifier"):l10n("Aucune date dépassée"),'history')
 }else{
  const count=totals.collective?.workCount??p.projects.length
  stats=metric(l10n("Budget voté"),money(numbers.workBudget),count?quantity(count,'chantier')+(" "+l10n("avec budget")):l10n("Montant non renseigné"),'budget')+
   (internal?metric(l10n("Devis retenus"),money(accepted),accepted==null?l10n("Aucun devis retenu"):l10n("Engagements sur devis"),'contract'):'')+
   metric(l10n("Dépenses"),money(numbers.works),numbers.works==null?l10n("Aucune dépense connue"):l10n("Travaux hors provisions"),'expense')
 }
 return `<div class="pat-banner illustrated-band">${stats}${art}</div>`
}

function priceList(p,entry){
 const {children}=entry
 if(!children.length)return `<p>${trHtml("Aucun tarif renseigné pour ce contrat.")}</p>`
 const max=Math.max(...children.map(r=>Math.abs(r.data.amount)),1)
 return `<div class="pat-history">${children.map(r=>{
  const d=r.data
  return `<div class="pat-history-line"><div>${entryDate(d.date)}<small>${esc(d.source)}</small>${supporting(p,r)}</div>
   <div><b>${money(d.amount)}</b><progress aria-hidden="true" class="${d.amount<0?'negative':''}" max="${max}" value="${Math.abs(d.amount)}"></progress></div>
   ${edit('price',r.id,l10n("Modifier le tarif"))}</div>`
 }).join('')}</div>`
}

function relatedTasks(kind,id){
 if(!S.data.user.edit||!enabled('action'))return ''
 const active=rows('action').filter(r=>r.data[kind]===id&&r.data.status!=='Terminé')
 if(!active.length)return canEdit()?follow('task',id,l10n("Planifier une action"),'action'):''
 return `<div class="pat-tasks">${active.map(({data:d})=>`<div>${icon('action')}<div><b>${esc(d.title)}</b>
  <small>${trHtml(d.status)} · ${esc(d.owner)||l10n("Non attribuée")} · ${d.due?date(d.due):l10n("Date à définir")}</small></div></div>`).join('')}
  <a href="#action">${trHtml("Ouvrir les actions →")}</a></div>`
}

function contractCard({p},entry){
 const {d,row,id,key,label,children}=entry,price=children[0]?.data
 const [year,month,day]=d.due.split('-')
 const shortMonth=Array.from({length:12},(_,i)=>new Intl.DateTimeFormat(locale,{month:'short'}).format(new Date(2024,i,1)))[Number(month)-1]
 const tone={past:'red',soon:'gold',later:'blue'}[key]
 const meeting=relatedTasks('contract',id)
 return `<article class="pat-card pat-contract" data-asset="${esc(id)}">
  <div class="pat-contract-body">
   <div class="pat-calendar ${tone}" aria-hidden="true"><span>${shortMonth}</span><strong>${esc(day)}</strong><small>${esc(year)}</small></div>
   <div class="pat-name"><h3>${esc(d.title)}</h3><small>${esc(d.supplier)}</small></div>
   <div class="pat-due">${chip(l10n(label),tone)}<small>${trHtml("Échéance du")} ${entryDate(d.due)}</small></div>
   ${fact(l10n("Fin du contrat"),entryDate(d.end))}
   ${fact(l10n("Dernier tarif saisi"),price?money(price.amount)+`<small>${trHtml("du")} ${date(price.date)}</small>`:'—')}
  </div>
  <div class="pat-folds">
   ${drawer(l10n("Conditions et préavis"),`<div class="pat-terms">${fact(l10n("Début"),date(d.start))}${fact(l10n("Fin"),date(d.end))}${fact(l10n("Renouvellement"),esc(d.renewal))}${fact(l10n("Préavis"),esc(d.notice))}</div>${supporting(p,row)}${meeting}`)}
   ${drawer(`${trHtml("Historique tarifaire")} <b>`+children.length+'</b>',priceList(p,entry),'price')}
   <div class="pat-actions">${canEdit()?follow('price',id,l10n("Ajouter un tarif")):''}${edit('contract',id)}</div>
  </div>
 </article>`
}

function savingCard({p},entry){
 const {d,row,id}=entry,done=d.status==='Réalisé'
 return `<article class="pat-card pat-saving" data-asset="${esc(id)}">
  <div class="pat-saving-head">
   <span class="pat-emblem ${done?'green':'gold'}">${icon(done?'saving':'clock')}</span>
   <div class="pat-name"><h3>${esc(d.title)}</h3><small>${icon('year')}${esc(d.period)}</small></div>
   <div class="pat-amount ${done?'green':'gold'}">${chip(done?l10n("Réalisée"):l10n("Estimée"),done?'green':'gold')}<strong>${money(d.amount)}</strong></div>
  </div>
  <div class="pat-baseline">${icon('compare')}<div><small>${trHtml("Base de comparaison")}</small><span>${esc(d.baseline)}</span></div></div>
  <div class="pat-folds">
   ${drawer(l10n("Calcul et justificatifs"),`<p>${esc(d.method)}</p>${d.source?`<small>${trHtml("Source ·")} ${esc(d.source)}</small>`:''}${supporting(p,row)}`)}
   <div class="pat-actions">${!done&&canEdit()?follow('confirm',id,l10n("Confirmer le gain"),'checked'):''}${edit('saving',id)}</div>
  </div>
 </article>`
}

function quoteList(p,{children,remaining}){
 if(!children.length)return `<p>${trHtml("Aucun devis associé à ce chantier.")}</p>`
 return children.map(r=>`<div class="pat-quote">
   <div><b>${esc(r.data.supplier)}</b><small>${date(r.data.date)}</small></div>
   ${chip(r.data.accepted?l10n('Retenu'):l10n("Non retenu"),r.data.accepted?'green':'neutral')}
   <b>${money(r.data.amount)}</b>${edit('quote',r.id,l10n("Modifier le devis"))}
   ${supporting(p,r)}</div>`).join('')+
  (remaining==null?'':`<div class="pat-balance">${remaining<0?l10n("Devis au-delà du budget"):l10n("Reste à engager sur devis")} <b>${money(Math.abs(remaining))}</b></div>`)
}

function workCard({p,internal},entry){
 const {d,row,id,voted,accepted,cost,delta,children,tickets,partial}=entry
 const study=d.status==='À étudier'
 const ratio=delta!=null&&voted>0&&cost>=0?cost/voted*100:null
 const deltaLabel=delta==null?'':delta===0?l10n("Budget atteint"):delta>0?(l10n("Dépassement de")+" ")+money(delta):money(-delta)+(" "+l10n("sous le budget"))
 const pct=ratio!=null?ratio.toLocaleString(locale,{maximumFractionDigits:1})+(" "+l10n("% du budget")):''
 const bar=ratio==null?'':`<progress value="${Math.min(ratio,100)}" max="100" aria-label="${trHtml("Budget consommé")}" aria-valuetext="${pct}"></progress>`
 const action=relatedTasks('work',id)
 // Les anciens imports de PV rangeaient la date prévue dans le champ de décision.
 // N'afficher une date d'AG que si le même PDF permet de la retrouver sans ambiguïté.
 const legacy=!d.plannedDate&&!study&&(d.source==='Résolutions du procès-verbal'||!internal&&!d.source)
 const dates=legacy&&internal?[...new Set(rows('meeting').filter(m=>m.data.references?.some(ref=>
  d.references?.some(r=>r.document===ref.document&&r.file===ref.file))).map(m=>m.data.date))]:[]
 const heading=legacy?(dates.length===1?l10n("AG du")+' '+entryDate(dates[0]):l10n("Date du vote à vérifier")):
  (study?(d.source==='Chantier repéré sur le relevé de dépenses'?(l10n("Écriture du")+" "):(l10n("Étude du")+" ")):(l10n("Décision du")+" "))+entryDate(d.date)
 // Les références du relevé suivent les tickets visibles et leurs droits,
 // quel que soit l'ordre d'import. Le vote garde ses propres preuves.
 const ledger=new Set(p.documents.filter(doc=>doc.category==='Relevé de dépenses').map(doc=>doc.id))
 const pages=tickets.flatMap(t=>t.data.references||[]).filter(ref=>ledger.has(ref.document))
 const proof={...row,data:{...d,references:[...(d.references||[]),...pages]}}
 const postings=[...new Set(tickets.map(t=>t.data.date))].sort()
 const decision=`<p>${esc(d.decision)}</p>
   ${postings.length?`<p>${postings.length===1?(l10n("Écriture du")+" "):(l10n("Écritures du")+" ")}${entryDate(postings[0])}${postings.length>1?' au '+entryDate(postings.at(-1)):''}</p>`:''}
   ${d.source?`<small>${trHtml("Source ·")} ${esc(d.source)}</small>`:''}${supporting(p,proof)}${action}`
 return `<article class="pat-card pat-work" data-asset="${esc(id)}">
  <div class="pat-work-head"><span class="pat-emblem green">${icon('work')}</span>
   <div class="pat-name"><h3>${esc(d.title)}</h3><small>${heading}</small>
    ${d.plannedDate?`<small>${trHtml("Travaux prévus le")} ${entryDate(d.plannedDate)}</small>`:''}
    ${legacy?`<small>${trHtml("Date importée à vérifier ·")} ${entryDate(d.date)}</small>`:''}</div>
   ${pill(d.status)}</div>
  <div class="pat-money">
   ${fact(study?l10n("Montant à l’étude"):l10n("Budget voté"),money(d.amount))}
   ${internal?fact(l10n("Devis retenus"),money(accepted)):''}
   ${fact(partial?l10n("Dépenses publiées"):l10n("Dépenses"),money(cost))}
  </div>
  <div class="pat-spend ${delta>0?'red':'green'}">
   ${bar}<div><span>${pct}</span><b>${deltaLabel||(
    partial?l10n("Seules les dépenses partagées sont détaillées."):study?l10n("En attente du vote"):voted==null?l10n("Budget voté à préciser"):l10n("Aucune dépense enregistrée"))}</b></div>
  </div>
  <div class="pat-folds">
   ${drawer(l10n("Décision et justificatifs"),decision)}
   ${internal?drawer(`${trHtml("Devis")} <b>`+children.length+'</b>',quoteList(p,entry),'quote'):''}
   ${tickets.length?follow('tickets',id,(l10n("Voir")+" ")+quantity(tickets.length,'ticket'),'expense','pat-tickets'):''}
  </div>
  ${canEdit()?`<div class="pat-actions">${follow('quote',id,l10n("Ajouter un devis"))}${follow('expense',id,l10n("Saisir une dépense"))}${edit('work',id)}</div>`:''}
 </article>`
}

function leads({kind,entries,p},items){
 if(!items.length||!canEdit())return ''
 const saving=kind==='saving'
 const heading=saving?l10n("Postes sous le budget"):l10n("Contrats à vérifier")
 const note=saving?l10n("Un écart peut venir d’une facture manquante. Vérifiez les tickets avant de chiffrer une économie."):
  l10n("Vérifiez les dates sur le contrat signé. Une facture peut être répartie sur plusieurs écritures et une référence peut revenir chaque mois.")
 const lead=(item,i)=>{
  if(item.mandate)return `<div class="pat-lead pat-mandate">
   <div><b>${trHtml("Mandat de syndic")}</b><small>${esc(item.supplier||l10n("Prestataire à préciser"))} · ${trHtml("du")} ${date(item.start)} ${trHtml("au")} ${date(item.end)}</small>
   ${sourceLinks(p,[item],true)}</div>
   <div class="pat-actions">${follow('lead',i,l10n("Vérifier le mandat"),'review','button-confirm')}</div>
  </div>`
  const count=quantity(item.n,'écriture')+(item.identified?' · '+quantity(item.referencesCount,'référence')+
    (item.identified<item.n?(' '+l10n('sur')+' ')+quantity(item.identified,'ligne'):''):'')
  return `<div class="pat-lead">
   <div><b>${esc(item.name)}</b><small>${saving?money(item.actual)+(" "+l10n("dépensés sur")+" ")+money(item.budget):count}</small></div>
   ${saving?`<div class="pat-lead-chart"><progress max="${item.budget}" value="${item.actual}" aria-label="${trHtml("Budget consommé")}"></progress>
    <small>${trHtml("Écart de")} ${money(item.gap)}</small></div>`:''}
   <div class="pat-actions">${follow('inspect',i,l10n("Voir les tickets"),'expense')}${follow('lead',i,saving?l10n("Étudier une économie"):l10n("Créer un contrat"))}</div>
  </div>`
 }
 return `<details class="pat-leads" ${entries.length?'':'open'}>
  <summary>${icon(saving?'compare':'search')}${heading}<span>${quantity(items.length,'piste')}</span></summary>
  <div><p>${note}</p>${items.map(lead).join('')}</div>
 </details>`
}

const savedLabels={saving:l10n("Économie enregistrée"),quote:l10n("Devis enregistré"),work:l10n("Chantier enregistré"),price:l10n("Tarif enregistré"),contract:l10n("Contrat enregistré"),action:l10n("Action enregistrée"),expense:l10n("Dépense enregistrée")}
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
 if(S.locked)return notify(l10n("Terminez l’enregistrement en cours avant de continuer."))
 const form=S.handlers.form
 if(key==='lead'&&item.mandate)return form('contract',undefined,{title:item.name,supplier:item.supplier,
  start:item.start,end:item.end,references:item.references})
 if(key==='lead')return form(kind,undefined,kind==='saving'?
   {title:item.name,period:p.exercise.id,baseline:(l10n("Budget de référence ·")+" ")+item.category,status:'Estimé'}:{supplier:item.name})
 if(!entry)return
 if(key==='confirm')return form('saving',id,{status:'Réalisé'})
 if(key==='quote'||key==='price')return form(key,undefined,{[kind]:id})
 if(key==='expense')return form('expense',undefined,{work:id})
 if(key==='task'&&enabled('action'))return form('action',undefined,{[kind]:id,due:entry.d.due,
  title:((kind==='contract'?(l10n("Vérifier le renouvellement ·")+" "):(l10n("Faire le point ·")+" "))+entry.d.title).slice(0,500)})
}

function toolbar(page,entries,kind){
 const count=status=>status?entries.filter(e=>e.key===status).length:entries.length
 return `<div class="pat-tools">
  <div class="pat-filters" role="group" aria-label="${trHtml("Filtrer les fiches")}">
   ${page.filters.map(([id,label])=>`<button type="button" data-pat-filter="${id}" aria-pressed="${!id}">${trHtml(label)}<span>${count(id)}</span></button>`).join('')}
  </div>
  <div class="pat-query">${searchBox(kind,page.search,'')}
   <select class="exp-choice" aria-label="${trHtml("Filtrer les fiches")}" data-pat-select>${choices(page.filters.map(([id,label])=>[id,l10n(label)+' ('+count(id)+')']))}</select>
   <select class="exp-choice" aria-label="${trHtml("Trier les fiches")}" data-pat-sort>${choices(page.sorts)}</select>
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
  saving:internal?l10n("Les estimations restent séparées du gain réalisé."):l10n("Seules les économies publiées figurent ici."),
  work:internal?l10n("Les devis retenus représentent les engagements. Les dépenses excluent les provisions."):l10n("Les totaux de l’exercice incluent les travaux dont le détail reste privé."),
  contract:l10n("Les échéances suivent les dates d’action indiquées par le Conseil.")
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
    `<div class="fin-empty">${icon('search')}${trHtml("Aucune fiche ne correspond à ces filtres.")}</div>`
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
    modal((l10n("Justificatifs de l’exercice")+" ")+view.exercise.id,`<div class="pat-proof-list">${refs.map(ref=>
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
    <div><h2>${({saving:l10n("Suivi des économies"),work:l10n("Chantiers"),contract:l10n("Échéancier")})[kind]}</h2><small>${hints[kind]}</small></div>
    ${canEdit()?button('form:'+kind,page.create,'add','button-confirm'):''}
   </div>
   ${toolbar(page,entries,kind)}
   <div class="pat-match"><b role="status" data-pat-result></b><button type="button" data-pat-reset hidden>${trHtml("Tout afficher")}</button></div>
   <div class="pat-list"></div>`:publicOnly?`<p class="pat-public">${trHtml("Le Conseil a publié la synthèse des travaux. Aucune fiche détaillée n’est partagée pour cet exercice.")}</p>`:''}
  ${leads(model,items)}
  ${kind==='contract'?legacyPanel(view):''}
 </section>`
}
