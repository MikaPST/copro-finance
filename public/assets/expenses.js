import {t as l10n, trHtml, locale} from './i18n.js'
import {bannerArt} from './section-art.js'
import {state as S,button,canEdit,choices,esc,icon,money,date} from './ui.js'
import {sourceReferences,referenceLinks} from './dashboard-tables.js'
import {alphabet,normalize,shortName,categoryIcon,quantity,searchBox,tools,audit} from './finance-ui.js'
import {invoiceState,openInvoice} from './expense-proof.js'
import {analyzeFiles,bindFileDrop} from './document-intake.js'

const pageSize=12
const scopeNames={current:l10n('Charges courantes'),work:l10n('Travaux'),provision:l10n("Provisions")}
const scopeOf=d=>d.type==='Provision'?'provision':d.work?'work':'current'
const monthLabel=month=>new Date(month+'-01T12:00:00Z').toLocaleDateString(locale,{month:'long',year:'numeric',timeZone:'Europe/Paris'})
const defaultFilters=()=>({search:'',category:'',month:'',type:'',proof:'',scope:'',work:'',supplier:'',sort:'recent',page:1})
const countBy=(items,get)=>{
 const counts=new Map()
 for(const row of items){const key=get(row);counts.set(key,(counts.get(key)||0)+1)}
 return counts
}

export function prepareTickets(view){
 const works=new Map((view.records.work||[]).map(r=>[r.id,r.data.title]))
 const docs=new Map((view.records.document||[]).map(r=>[r.id,r.data]))
 return (view.records.expense||[]).map(r=>{
  const d=r.data
  const workTitle=works.get(d.work)||''
  const terms=[shortName(d.category),d.category,d.supplier,d.reference,d.ledgerReference,d.accountCode,d.type,d.nature,d.source,workTitle,
   d.reconciliation,d.transferGroup,d.date,date(d.date),money(d.amount),(d.amount/100).toFixed(2).replace('.',','),d.garageShare?l10n("garages parking"):'']
  return {...r,scope:scopeOf(d),workTitle,terms:normalize(terms.join(' ')),proof:invoiceState(d,docs,view.library?.restricted)}
 })
}
export function selectTickets(all,s){
 const query=normalize(s.search).split(/\s+/)
 const subset=all.filter(({data:d,scope,terms,proof})=>{
  if(s.proof&&s.proof!==proof)return false
  if(s.work&&d.work!==s.work||s.supplier&&d.supplier!==s.supplier)return false
  if(s.scope&&s.scope!==scope||s.month&&!d.date?.startsWith(s.month))return false
  if(s.type==='negative'&&d.amount>=0)return false
  if(s.type==='transfer'&&d.nature!=='Ventilation interne')return false
  if(s.type&&s.type!=='negative'&&s.type!=='transfer'&&s.type!==d.type)return false
  return query.every(word=>terms.includes(word))
 })
 const counts=countBy(subset,r=>r.data.category)
 const selected=s.category?subset.filter(r=>r.data.category===s.category):subset
 selected.sort(({data:a},{data:b})=>{
  const recent=(b.date||'').localeCompare(a.date||'')||alphabet.compare(b.reference,a.reference)
  switch(s.sort){
   case 'old': return -recent
   case 'high': return b.amount-a.amount||recent
   case 'low': return a.amount-b.amount||recent
   case 'name': return alphabet.compare(a.supplier,b.supplier)||recent
   default: return recent
  }
 })
 // Un travail ou une provision n’entre jamais dans le total des charges courantes.
 const subtotals=new Map()
 for(const r of selected)subtotals.set(r.scope,(subtotals.get(r.scope)??0)+r.data.amount)
 return {counts,selected,subtotals,categoryTotal:subset.length}
}

function details(r,refs){
 const d=r.data
 const info=[
  [l10n("Poste"),d.category],[l10n("Compte"),d.accountCode],[l10n("Type"),l10n(d.type)],[l10n("Traitement"),l10n(d.nature)],
  [l10n("Réaffectation"),d.garageShare?l10n("Part des garages individuels"):''],[l10n("Groupe de transfert"),d.transferGroup],
  [l10n("Chantier"),r.workTitle],[l10n("Rapprochée"),d.matched==null?'':l10n(d.matched?'Oui':'Non')],[l10n("Rapprochement"),d.reconciliation],
  [l10n("Référence"),d.reference],[l10n("Référence sur le relevé"),d.ledgerReference],[l10n("Justificatif"),refs.length===1?refs[0].text:''],[l10n("Source"),d.source]
 ]
 return `<dl>${info.filter(([,v])=>v).map(([k,v])=>`<div><dt>${esc(k)}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>
 ${audit(r)}${canEdit()?button('form:expense:'+r.id,l10n("Modifier la dépense")):''}`
}
function ticket(r,docs){
 const d=r.data,scope=r.scope
 const nature=d.nature&&d.nature!=='Charge'?d.nature:''
 const special=[scope==='work'?l10n("Travaux"):'',d.garageShare?l10n("Part des garages"):nature===d.supplier?'':l10n(nature)].filter(Boolean).join(' · ')
 const refs=sourceReferences(docs,[d])
 const proof=referenceLinks(refs,{singleLabel:'PDF'})
 const invoice=canEdit()&&r.proof?(r.proof==='linked'?`<span class="exp-attached">${trHtml("Facture liée")}</span>`:
  `<button type="button" class="exp-attach" data-exp-attach="${esc(r.id)}">
   <span>${r.proof==='statement'?l10n("Relevé seul"):l10n("Sans PDF")}</span>${icon('add')}${trHtml("Rattacher la facture")}</button>`):''
 // Seul le repère généré par l’import est abrégé. La référence complète reste dans les détails.
 const row=/^Relevé (\d{4}-\d{2}-\d{2}) · (\d{8}) · p\. (\d+) L(\d+)$/.exec(d.reference)
 const reference=row&&row[1]===d.date&&row[2]===d.accountCode?`${l10n("Relevé p.")} ${row[3]}, ${l10n("ligne")} ${row[4]}`:d.reference
 return `<article class="exp-ticket">
 <div class="exp-stub">
 <div class="exp-top"><span class="exp-post" title="${esc(d.category)}">${categoryIcon(d.category)}${esc(shortName(d.category))}</span>
 <time datetime="${esc(d.date)}" title="${trHtml("Date d’écriture")}">${date(d.date)}</time></div>
 </div>
 <div class="exp-vendor"><h3>${esc(d.supplier)}</h3>
 <div class="exp-reference">${trHtml(d.type)}${reference?` · <span title="${esc(d.reference)}">${esc(reference)}</span>`:''}</div>
 ${special?`<span class="exp-special">${esc(special)}</span>`:''}
 </div>
 <div class="exp-tail">
 <div class="exp-total ${d.amount<0?'exp-credit':''}"><span>${d.amount<0?l10n("À déduire"):d.type==='Facture'?l10n("Total"):l10n("Montant")}</span><strong>${money(d.amount)}</strong></div>
 ${invoice}
 <div class="exp-bottom">
 <div class="exp-proof">${proof||`<small>${trHtml("Sans PDF lié")}</small>`}</div>
 <details class="exp-details"><summary>${trHtml("Détails")}<span class="exp-chevron"></span></summary>${details(r,refs)}</details>
 </div></div></article>`
}
function sidebar(all,s){
 const proofLabels={statement:l10n("Relevé seul"),none:l10n("Sans PDF"),linked:l10n("Facture liée")}
 const proofs=canEdit()?Object.entries(proofLabels).filter(([id])=>all.some(r=>r.proof===id)):[]
 const scopes=Object.entries(scopeNames).filter(([id])=>all.some(r=>r.scope===id))
 const jobs=[...new Map(all.filter(r=>r.scope==='work').map(r=>[r.data.work,r.workTitle])).entries()].sort((a,b)=>alphabet.compare(a[1],b[1]))
 const months=[...new Set(all.map(r=>r.data.date?.slice(0,7)).filter(Boolean))].sort().reverse()
 const types=[...new Set(all.map(r=>r.data.type))].sort(alphabet.compare)
 if(all.some(r=>r.data.amount<0))types.push(['negative',l10n("Montants négatifs")])
 if(all.some(r=>r.data.nature==='Ventilation interne'))types.push(['transfer',l10n("Ventilations internes")])
 const field=(k,label,options)=>`<label>${label}<select class="exp-choice" data-exp-field="${k}">${choices(options,s[k])}</select></label>`
 return `<details class="exp-panel exp-side" open><summary>${icon('admin')}${trHtml("Filtres")} <span data-exp-filter-count></span><i class="exp-chevron"></i></summary>
 <div class="exp-filters">
 <div class="exp-filter-heading"><h2>${trHtml("Filtres")}</h2><button type="button" data-exp-reset>${trHtml("Réinitialiser")}</button></div>
 ${scopes.length>1?field('scope',l10n("Périmètre"),[['',l10n("Tous les périmètres")],...scopes]):''}
 ${jobs.length?field('work',l10n("Chantier"),[['',l10n("Tous les chantiers")],...jobs]):''}
 ${field('month',l10n("Mois d’écriture"),[['',l10n("Tous les mois")],...months.map(m=>[m,monthLabel(m)])])}
 ${field('type',l10n("Type d’écriture"),[['',l10n("Tous les types")],...types.map(x=>Array.isArray(x)?x:[x,l10n(x)])])}
 ${proofs.length?field('proof',l10n("Justificatif de facture"),[['',l10n("Tous les tickets")],...proofs]):''}
 <h3>${trHtml("Catégories")}</h3><div class="exp-categories" role="group" aria-label="${trHtml("Filtrer par catégorie")}"></div>
 </div></details>`
}
function categories(names,result,s){
 const entry=(id,count)=>{
  const label=id?shortName(id):l10n("Toutes les catégories")
  return `<button type="button" data-exp-post="${esc(id)}" aria-pressed="${s.category===id}" title="${esc(id||label)}">
  ${id?categoryIcon(id):`<span class="fin-icon">${icon('home')}</span>`}<span>${esc(label)}</span><b>${count}</b></button>`
 }
 return entry('',result.categoryTotal)+names.map(name=>entry(name,result.counts.get(name)||0)).join('')
}
function pager(page,count){
 if(count<=pageSize)return ''
 const pages=Math.ceil(count/pageSize)
 const goto=(n,label,disabled=false)=>`<button type="button" data-exp-page="${n}" ${disabled?'disabled':''}>${label}</button>`
 return `<nav class="exp-pager" aria-label="${trHtml("Pages des tickets")}">
 ${goto(page-1,l10n("Précédent"),page<=1)}
 <label>${trHtml("Page")}<select data-exp-page-select>${choices(Array.from({length:pages},(_,i)=>i+1),page)}</select> ${trHtml("sur")} ${pages}</label>
 ${goto(page+1,l10n("Suivant"),page>=pages)}</nav>`
}
function summary(s,result){
 const {selected,subtotals}=result
 const n=selected.length
 const filtered=['category','scope','type','month','search','work','supplier','proof'].filter(k=>s[k])
 const project=s.work&&s.view.records.work?.find(r=>r.id===s.work)?.data.title
 const title=project||s.supplier||(s.category?shortName(s.category):l10n("Tous les tickets"))
 const amounts=[...subtotals].map(([key,v])=>`<span>${subtotals.size===1&&key==='current'?l10n("Total filtré"):scopeNames[key]} <b>${money(v)}</b></span>`).join('')
 const ranges=Array.from({length:Math.ceil(n/pageSize)},(_,i)=>[i+1,`${i*pageSize+1} – ${Math.min((i+1)*pageSize,n)}`])
 const tags=[s.month&&monthLabel(s.month),s.type==='negative'?l10n("Montants négatifs"):s.type==='transfer'?l10n("Ventilations internes"):l10n(s.type),scopeNames[s.scope]].filter(Boolean).join(' · ')
 return `<div class="exp-results-heading"><h2>${esc(title)} <span>${n}</span></h2>
 ${filtered.length?`<button type="button" data-exp-reset>${trHtml("Tout afficher")}</button>`:''}</div>
 ${tags?`<div class="exp-tags">${esc(tags)}</div>`:''}
 <div class="exp-results-note">${n>pageSize?`<label class="exp-range">${trHtml("Tickets")} <select data-exp-range aria-label="${trHtml("Aller aux tickets")}">${choices(ranges,s.page)}</select> ${trHtml("sur")} ${n}</label>`:`<span>${quantity(n,'ticket')}</span>`}
 ${filtered.length||subtotals.size>1||!subtotals.has('current')?`<div class="exp-sums">${amounts}</div>`:''}</div>`
}
function banner(view,all){
 const current=all.filter(r=>r.scope==='current')
 const n=view.totals.budgets[1]
 const status=view.exercise.actual_status
 const info=n==null?l10n("Hors provisions et travaux"):current.length?
  quantity(current.length,'écriture')+(" "+l10n("· Hors provisions et travaux")):l10n("Synthèse sans détail des écritures")
 const label=n==null?'':status==='Approuvé'?(" "+l10n("· Approuvées")):status==='Partiel'?' · '+l10n('Partielles'):(" "+l10n("· À vérifier"))
 return `<div class="fin-primary exp-banner illustrated-band">
  <div class="exp-summary"><div class="fin-title">${trHtml("Charges courantes")}${label}</div>
   <strong>${n==null?l10n("Données non disponibles"):money(n)}</strong><span>${info}</span>
   ${tools('expense')}
  </div>${bannerArt('expense')}
 </div>`
}
function noTickets(view){
 const another=S.data.years.find(y=>y.id!==view.exercise.id&&y.actual_status==='Approuvé')
 const otherYear=another?button('year:'+another.id,(l10n("Voir les dépenses")+" ")+another.id,'year'):''
 if(view.totals.budgets[1]!=null)return `${banner(view,[])}<div class="exp-panel fin-empty">
  <h2>${trHtml("Aucun ticket pour")} ${esc(view.exercise.id)}</h2>
  <p>${trHtml("Le total provient de la synthèse. Aucune écriture détaillée n’est disponible.")}</p>${otherYear}</div>`
 const edit=canEdit()
 return `<div class="fin-primary exp-banner exp-welcome illustrated-band">
  <div>
   <h2>${edit?l10n("Suivre les dépenses de l’exercice"):l10n("Aucune dépense disponible")}</h2>
   <p>${edit?l10n("Ajoutez une facture ou saisissez une première dépense pour"):l10n("Les dépenses ne sont pas encore disponibles pour l’exercice")} ${esc(view.exercise.id)}.</p>
   ${tools('expense')}
  </div>${bannerArt('expense')}
 </div>${otherYear}`
}

let state={}
export function selectedExpenseCategory(){
 return S.page==='expense'&&state.view===S.data.view?state.category:''
}
export function expenses(){
 const view=S.data.view,all=prepareTickets(view)
 const pending=S.expensePost
 const saved=S.savedExpense
 delete S.expensePost
 delete S.savedExpense
 const target=saved?.year===view.exercise.id&&all.find(r=>r.id===saved.id)
 if(target&&state.view?.exercise.id===view.exercise.id){
  const previous={...state,view}
  let index=selectTickets(all,previous).selected.indexOf(target)
  state=previous
  if(index<0){
   state={...defaultFilters(),view,category:target.data.category}
   index=selectTickets(all,state).selected.indexOf(target)
  }
  state.page=1+Math.floor(index/pageSize)
 }
 if(state.view!==view||pending?.view===view){
  state={...defaultFilters(),view}
  if(pending?.view===view){
   state.category=pending.category||''
   state.work=pending.work||''
   state.supplier=pending.supplier||''
   state.scope=state.work?'work':'current'
   if(state.supplier)state.type='Facture'
  }
 }
 const s=state
 const docs={exercise:view.exercise,documents:(view.records.document||[]).map(r=>({...r.data,id:r.id}))}
 const names=[...new Set(all.map(r=>r.data.category))].sort((a,b)=>alphabet.compare(shortName(a),shortName(b)))
 const sorters=[['recent',l10n("Plus récents")],['old',l10n("Plus anciens")],['high',l10n("Montant décroissant")],['low',l10n("Montant croissant")],['name',l10n("Fournisseur A à Z")]]
 if(!all.length)return `<section class="fin-page" data-expenses>${noTickets(view)}</section>`
 const header=banner(view,all)
 queueMicrotask(()=>{
  const root=document.querySelector('[data-expenses]')
  if(!root||S.data.view!==view)return
  const find=q=>root.querySelector(q)
  const side=find('.exp-side')
  const compact=()=>root.clientWidth<=740
  let narrow=compact()
  side.open=!narrow
  const size=new ResizeObserver(()=>{
   if(!root.isConnected)return size.disconnect()
   if(compact()!==narrow){narrow=compact();side.open=!narrow}
  })
  size.observe(root)
  function show(focus=false,highlight=null){
   const job=find('[data-exp-field=work]')
   if(job)job.closest('label').hidden=s.scope!=='work'&&!!find('[data-exp-field=scope]')
   const result=selectTickets(all,s)
   const {selected}=result
   s.page=Math.min(s.page,Math.max(1,Math.ceil(selected.length/pageSize)))
   const list=selected.slice((s.page-1)*pageSize,s.page*pageSize)
   const totalFilters=['category','scope','month','type','search','work','supplier','proof'].filter(k=>s[k]).length
   find('[data-exp-filter-count]').textContent=totalFilters?String(totalFilters):''
   find('.exp-filter-heading button').disabled=!totalFilters
   find('.exp-results').innerHTML=summary(s,result)
   const previous=document.activeElement?.dataset.expPost
   find('.exp-categories').innerHTML=categories(names,result,s)
   if(previous!==undefined&&!focus)find('[data-exp-post][aria-pressed=true]').focus({preventScroll:true})
   find('.exp-grid').innerHTML=list.length?list.map(r=>ticket(r,docs)).join(''):
    `<div class="exp-panel fin-empty">${trHtml("Aucun ticket ne correspond à ces filtres.")} <button type="button" data-exp-reset>${trHtml("Réinitialiser")}</button></div>`
   find('[data-exp-pager]').innerHTML=pager(s.page,selected.length)
   if(highlight){
    const item=root.querySelectorAll('.exp-ticket')[list.indexOf(highlight)]
    if(item){
     item.classList.add('exp-saved')
     const note=document.createElement('div')
     note.className='exp-confirm'
     note.setAttribute('role','status')
     item.querySelector('.exp-stub').prepend(note)
     note.textContent=saved.attached?l10n("Facture rattachée"):saved.edited?l10n("Dépense modifiée"):l10n("Dépense enregistrée")
     item.scrollIntoView({block:'nearest'})
    }
   }
   if(focus){
    const target=find('.exp-results')
    target.focus({preventScroll:true})
    target.scrollIntoView({block:'start'})
   }
  }
  function filter(key,v){
   if(key==='scope'&&v!=='work'){
    s.work=''
    const job=find('[data-exp-field=work]')
    if(job)job.value=''
   }
   s[key]=v
   s.page=1
   show()
  }
  root.oninput=e=>{if(e.target.matches('[data-find=expense]'))filter('search',e.target.value)}
  root.onchange=e=>{
   if(e.target.dataset.expField)filter(e.target.dataset.expField,e.target.value)
   if(e.target.matches('[data-exp-page-select],[data-exp-range]')){s.page=Number(e.target.value);show(true)}
  }
  root.onclick=e=>{
   const el=e.target.closest('button')
   if(!el)return
   if(el.dataset.expAttach&&canEdit()&&view===S.data.view){
    const target=all.find(r=>r.id===el.dataset.expAttach)
    if(target&&['statement','none'].includes(target.proof))openInvoice(target,analyzeFiles,bindFileDrop)
    return
   }
   if(el.hasAttribute('data-exp-post')){
    s.category=el.dataset.expPost
    s.page=1
    if(narrow)side.open=false
    show(narrow||find('.exp-results').getBoundingClientRect().top<65)
   }
   if(el.hasAttribute('data-exp-reset')){
    Object.assign(s,defaultFilters())
    find('[data-find=expense]').value=''
    for(const input of root.querySelectorAll('[data-exp-field]'))input.value=s[input.dataset.expField]
    if(narrow)side.open=false
    show(true)
   }
   if(el.dataset.expPage){s.page=Number(el.dataset.expPage);show(true)}
  }
  show(false,target)
 })
 return `<section class="fin-page" data-expenses>${header}
 <div class="exp-layout">${sidebar(all,s)}
 <section class="exp-list" aria-label="${trHtml("Tickets de dépenses")}">
 <div class="exp-controls">${searchBox('expense',l10n("Fournisseur, référence, compte…"),s.search)}
 <select data-exp-field="sort" aria-label="${trHtml("Trier les tickets")}" class="exp-choice">${choices(sorters,s.sort)}</select></div>
 <div class="exp-results" tabindex="-1" role="status"></div>
 <div class="exp-grid"></div><div data-exp-pager></div>
 </section></div></section>`
}
