import {bannerArt} from './section-art.js'
import {state as S, rows, esc, button, choices, date, canEdit, url,icon,notify,api,modal,enabled} from './ui.js'
import {importArea,mountDrop,decisionHints} from './document-intake.js'
import {decisionNotice} from './document-checks.js'
import {mountReviewList} from './review-list.js'
import {importGuide,periodText,alreadyStarted,unlinkedDocuments} from './import-guide.js'
import {canReviewReferences,reviewLegacy} from './contract-review.js'
import {mountIndicatorReport} from './import-indicators.js'
import {pageMap} from './collective-review.js'

const collator = new Intl.Collator('fr', {sensitivity:'base', numeric:true})
const searchable = text => String(text ?? '').normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase('fr')
const codeFrom = text => /^(D\d{2,})(?![\p{L}\d])/iu.exec(text?.trim() || '')?.[1].toUpperCase()
const statuses = {
 published:'Version publiée',
 ready:'Partage autorisé',
 restricted:'Diffusion bloquée',
 internal:'Version interne',
 archived:'Exercice archivé'
}

function statusOf(doc, exercise, editor) {
 if (!editor) return 'published'
 if (S.data.view?.library?.restricted?.[doc.file]) return 'restricted'
 if (exercise.state === 'Archivé') return 'archived'
 return doc.share ? 'ready' : 'internal'
}

function pdfLink(doc, {file=doc.data.file, page, download=false, label, action=false}={}) {
 const query = url('pdf', {file:doc.id, version:file, ...(download ? {download:1} : {})})
 const fragment = page ? '#page='+page : ''
 const name = label+' · '+doc.data.title
 return `<a ${action ? `class="doc-action${download ? '' : ' button-confirm'}"` : ''} href="${esc(query+fragment)}" aria-label="${esc(name)}" ${download ? '' : 'target="_blank" rel="noopener"'}>${esc(label)}</a>`
}

function indexReferences(view, docs, editor) {
 const byId = new Map(docs.map(doc=>[doc.id,doc]))
 const byFilename = new Map(docs.filter(doc=>doc.data.filename).map(doc=>[doc.data.filename,doc]))
 const references = new Map()
 const data = Object.values(view.records).flatMap(records=>records.map(record=>record.data))
 for (const entry of [...(view.initial.items || []), ...data, ...Object.values(view.totals?.evidence||{})]) {
  const refs = [...(entry.references || [])]
  if (entry.document && entry.page) refs.push({document:entry.document, page:entry.page})
  for (const ref of refs) {
   if (!Number.isInteger(ref.page) || ref.page < 1) continue
   const doc = ref.document ? byId.get(ref.document) : byFilename.get(ref.file)
   if (!doc) continue
   const file = (ref.document && ref.file) || doc.data.file
   if (!file || (!editor && file !== doc.data.file)) continue
   if (!references.has(doc.id)) references.set(doc.id, new Map())
   const versions = references.get(doc.id)
   if (!versions.has(file)) versions.set(file, new Set())
   versions.get(file).add(ref.page)
  }
 }
 return references
}

function pageLinks(doc, file, pages) {
 return `<div class="refs">${[...pages].sort((a,b)=>a-b).map(page=>pdfLink(doc, {file, page, label:'Page '+page})).join('')}</div>`
}

const shortId=id=>esc(id.slice(0,8).toUpperCase())

function documentTrash(view) {
 const trash=view.library?.trash||[]
 if(!canEdit()||!trash.length)return ''
 return `<details class="doc-trash"><summary>${icon('trash')}Corbeille <b>${trash.length}</b></summary>
  <p>Les documents restaurés restent internes au conseil syndical.</p>
  <ul>${trash.map(item=>`<li>
   <div><strong>${esc(item.title)}</strong>
    <small>${esc(item.category)} · Version ${esc(item.version)} · N° ${shortId(item.id)} · Supprimé le ${date(item.changed)}</small>
   </div>
   ${button('restorePdf:'+item.id,'Restaurer','history')}
  </li>`).join('')}</ul></details>`
}

export function movePdf(id,restore=false) {
 if(!canEdit())return
 const {view}=S.data
 const {exercise:e,library}=view
 const row=restore?library?.trash.find(item=>item.id===id):rows('document').find(doc=>doc.id===id)
 if(!row)return
 const info=restore?row:row.data
 const reason=library?.protected?.[id]
 if(!restore&&reason)return modal('Document protégé',`<p>${esc(reason)} La suppression est bloquée pour conserver les justificatifs.</p>`)
 const body=`<div class="doc-confirm">
  <strong>${esc(info.title)}</strong>
  <span>${esc(info.category)} · Version ${esc(info.version)} · N° ${shortId(id)}</span>
  ${restore?'':pdfLink(row,{label:'Vérifier le PDF ↗'})}
  </div><p>${restore?'Ce document retrouvera sa place dans la bibliothèque. Son partage restera désactivé.':
   'Toutes les versions de ce document seront retirées de la bibliothèque. Vous pourrez les restaurer depuis la corbeille de cet exercice.'}</p>
  ${e.state!=='Brouillon'?'<p>La modification remettra cet exercice en brouillon. La publication existante restera accessible.</p>':''}`
 modal((restore?'Restaurer dans ':'Supprimer de ')+e.id+' ?',body,async()=>{
  if(S.id!==e.id)throw Error('L’exercice a changé. Rouvrez le document.')
  await api(restore?'documentRestore':'documentTrash',{destination:e.id,exerciseRev:e.rev,id,rev:row.rev,confirm:true})
  await S.load()
  notify(restore?'Document restauré dans la bibliothèque interne.':'Document déplacé dans la corbeille de '+e.id+'.')
 },restore?'Restaurer le document':'Mettre à la corbeille')
 if(!restore)document.querySelector('#dialog footer .primary').classList.replace('button-confirm','button-danger')
}

const canRestrict=()=>S.data.user.edit&&S.data.view?.exercise.state!=='Archivé'
export function restrictPdf(id,file){
 const view=S.data.view,e=view.exercise,doc=rows('document').find(r=>r.id===id)
 if(!canRestrict()||!doc||view.library?.restricted?.[file])return
 const current=file===doc.data.file
 modal('Bloquer la diffusion de cette version ?',`<p><b>${esc(doc.data.title)}</b> · ${esc(e.id)}</p>
  <p>Cette version ${current?'actuelle':'antérieure'} restera consultable par le Conseil. Le syndic et les copropriétaires ne pourront plus ouvrir le fichier avec les liens du portail, même déjà publiés. Les copies déjà téléchargées ne sont pas récupérables.</p>
  <p>Cette restriction est définitive pour cette version. Les écritures et les preuves restent en place. ${current&&canEdit()?'Vous pourrez préparer une copie collective depuis Détails.':''}</p>
  ${!canEdit()?'<p>L’exercice restera publié.</p>':e.state!=='Brouillon'?'<p>L’exercice repassera en brouillon.</p>':''}`,async()=>{
   if(S.data.view!==view||S.id!==e.id)throw Error('Rouvrez le bon exercice.')
   await api('documentRestrict',{destination:e.id,exerciseRev:e.rev,id,file,rev:doc.rev,confirm:true})
   await S.load()
   const row=[...document.querySelectorAll('.doc-item')].find(el=>el.dataset.id===id)
   if(row?.querySelector('.doc-details'))row.querySelector('.doc-details').open=true
   notify('Diffusion bloquée pour cette version. Les montants sont inchangés.')
  },'Bloquer la diffusion')
}

function detailsFor(doc, refs, editor) {
 const data = doc.data
 const details = []
 if (data.source) details.push(['Origine',data.source])
 if (editor&&data.originalPages) details.push(['Pages de la copie → original ('+data.originalCount+' pages)',pageMap(data.originalPages)])
 if (editor && data.filename) details.push(['Nom d’origine',data.filename])
 if (editor && doc.changed) details.push(['Dernière modification',date(doc.changed)])
 if (editor && doc.rev != null) details.push(['Révision de la fiche',doc.rev])
 if (editor) details.push(['N° du document',shortId(doc.id)])
 const previous = [...(refs || [])].filter(([file])=>file!==data.file)
 const restricted=S.data.view.library?.restricted||{}
 const protect=file=>restricted[file]?'<b>Diffusion bloquée</b>':button('restrictPdf:'+doc.id+':'+file,'Bloquer la diffusion')
 const metadata = details.length?`<dl class="doc-metadata">
  ${details.map(([label,value])=>`<div><dt>${label}</dt><dd>${esc(value)}</dd></div>`).join('')}
 </dl>`:''
 const versions = previous.map(([file,pages])=>`<div class="doc-old-version">
  <span>Version antérieure citée</span>
  ${pdfLink(doc,{file,label:'Ouvrir cette version'})}
  ${canRestrict()?protect(file):''}
  ${pageLinks(doc,file,pages)}
 </div>`).join('')
 const reason=S.data.view.library?.protected?.[doc.id]
 const modify = canEdit()?`<div class="doc-edit-actions">
  ${restricted[data.file]?button('copyStored:'+doc.id,'Créer une copie collective','document','button-confirm'):
    button('analyzePdf:'+doc.id,'Analyser cette version','question')+protect(data.file)}
  ${canReviewReferences(S.data.view,doc)?`<button type="button" data-review-source="${esc(doc.id)}">${icon('review')}${data.category==='Réunion'?'Rechercher le mandat':'Compléter les références'}</button>`:''}
  ${button('form:document:'+doc.id,'Modifier')}
  ${reason?`<span class="doc-protected"><b>Suppression bloquée</b> ${esc(reason)}</span>`:button('trashPdf:'+doc.id,'Supprimer','trash','button-danger')}
 </div>`:canRestrict()?`<div class="doc-edit-actions">${protect(data.file)}</div>`:''
 if (!metadata && !versions && !modify) return ''
 return `<details class="doc-details"><summary>Détails${versions?' et versions citées':''}</summary>
  <div class="doc-details-body">${metadata}${versions}${modify}</div>
 </details>`
}

// Une écriture ventilée ou une ligne de budget peut citer plusieurs pages.
// Compter les fiches distinctes liées à la version consultée.
function effects(view,docs){
 const current=new Map(docs.map(d=>[d.id,d.data.file]))
 const counts=new Map()
 for(const [kind,label] of [['budget','ligne de budget'],['expense','écriture']]){
  for(const {data} of view.records[kind]||[]){
   const ids=new Set((data.references||[]).filter(r=>current.has(r.document)&&(!r.file||r.file===current.get(r.document))).map(r=>r.document))
   if(data.document&&!data.references?.some(r=>r.document===data.document))ids.add(data.document)
   for(const id of ids){
    if(!counts.has(id))counts.set(id,new Map())
    const map=counts.get(id)
    map.set(label,(map.get(label)||0)+1)
   }
  }
 }
 const single=new Set(unlinkedDocuments(view).map(d=>d.id))
 return doc=>{
  if(view.library?.restricted?.[doc.data.file])return ''
  if(single.has(doc.id))return 'Classé sans fiche'
  return [...counts.get(doc.id)||[]].map(([label,n])=>n+' '+(n>1?label.replace(/^\S+/,'$&s'):label)).join(' · ')
 }
}

function documentRow(doc, refs, exercise, editor, effect) {
 const data = doc.data
 const status = statusOf(data,exercise,editor)
 const code = codeFrom(data.title) || codeFrom(data.filename) || codeFrom(data.source)
 const title = code && codeFrom(data.title)
  ? data.title.trim().slice(code.length).replace(/^[\s·:–—_-]+/u,'') || data.title
  : data.title
 const pages = refs?.get(data.file)
 const info = [data.category,data.date?date(data.date):'',data.version!=null?'Version '+data.version:''].filter(Boolean)
 return `<li class="doc-item" data-id="${esc(doc.id)}" data-group="${esc(data.category)}" data-diffusion="${status}" data-code="${esc(code)}">
  <div class="doc-row">
   <div class="doc-symbol" aria-hidden="true">PDF</div>
   <div class="doc-label">
    <h3>${code?`<span class="doc-code">${esc(code)}</span> `:''}${esc(title)}</h3>
    <div class="doc-info">
     <ul class="doc-summary">${info.map(label=>`<li>${esc(label)}</li>`).join('')}</ul>
     <span class="doc-status" data-status="${status}">${statuses[status]}</span>
     ${effect?`<span class="doc-effect" data-linked="${effect!=='Classé sans fiche'}">${esc(effect)}</span>`:''}
    </div>
   </div>
   <div class="doc-actions">
    ${pdfLink(doc,{label:'Ouvrir le PDF',action:true})}
    ${pdfLink(doc,{download:true,label:'Télécharger',action:true})}
   </div>
  </div>
  <div class="doc-more">
   ${pages?.size?`<details class="doc-pages"><summary>${pages.size} ${pages.size===1?'page liée':'pages liées'}</summary>${pageLinks(doc,data.file,pages)}</details>`:''}
   ${detailsFor(doc,refs,editor)}
  </div>
 </li>`
}

function periodBanner(view){
 const e=view.exercise
 const n=rows('document').length
 const choicesByYear=S.data.years.map(y=>[y.id,`${y.id} · ${y.state}`])
 const change=choicesByYear.length>1?`<label class="doc-period-choice">Changer d’exercice <span aria-hidden="true">⌄</span>
  <select data-doc-period aria-label="Changer d’exercice">${choices(choicesByYear,e.id)}</select></label>`:''
 const content=!canEdit()?'Consultation uniquement':!alreadyStarted(view)?'Exercice vide':
  n?`${n} PDF déjà enregistré${n>1?'s':''}`:'Exercice déjà renseigné'
 return `<section class="doc-period illustrated-band" aria-label="Exercice actif">
  <div class="doc-period-main">${icon('year')}<div><small>${canEdit()?'Exercice de destination':'Exercice consulté'}</small>
   <div><strong>${esc(e.id)}</strong><span>${esc(e.state)}</span></div></div></div>
  <div class="doc-period-dates"><b>${periodText(e)}</b><span>${content}</span></div>
  <div class="doc-period-actions">${change}${S.data.user.admin?'<a href="#year">Gérer les exercices</a>':''}</div>
  ${bannerArt('document')}
 </section>`
}

function mountLibrary(root, docs) {
 mountDrop(root)
 mountReviewList(root)
 mountIndicatorReport(root)
 const view=S.data.view
 for(const btn of root.querySelectorAll('[data-review-source]')){
  btn.onclick=()=>reviewLegacy(view,btn.dataset.reviewSource)
 }
 const period=root.querySelector('[data-doc-period]')
 if(period)period.onchange=async()=>{
  const id=period.value
  root.inert=true
  try{await S.handlers.year(id)}
  catch(error){period.value=S.id;notify(error.message)}
  finally{root.inert=false}
 }
 const form = root.querySelector('form')
 const list = root.querySelector('[data-list="document"]')
 const indexed = new Map(docs.map(doc=>[doc.id,doc]))
 const items = [...list.children].map(element=>{
  const {data, changed} = indexed.get(element.dataset.id)
  const search = searchable([data.title,data.category,data.source,element.dataset.code].join(' '))
  return {element, search, title:data.title, recent:changed || data.date || '', pages:element.querySelectorAll('.doc-pages a').length}
 })
 const order = {
  recent:(a,b)=>b.recent.localeCompare(a.recent),
  pages:(a,b)=>b.pages-a.pages,
  title:(a,b)=>collator.compare(a.title,b.title)
 }
 function sortItems() {
  const compare = order[form.elements.sortBy.value]
  items.sort((a,b)=>compare(a,b) || collator.compare(a.title,b.title))
  list.append(...items.map(item=>item.element))
 }
 function applyFilters() {
  const terms = searchable(form.elements.search.value).trim().split(/\s+/).filter(Boolean)
  const category = form.elements.category.value
  const status = form.elements.status?.value
  let shown = 0
  for (const {element, search} of items) {
   const matches = (!category || element.dataset.group === category)
    && (!status || element.dataset.diffusion === status)
    && terms.every(term=>search.includes(term))
   element.hidden = !matches
   if (matches) shown++
  }
  root.querySelector('[data-doc-count]').textContent = shown===items.length
   ? `${shown} ${shown===1?'document':'documents'}`
   : `${shown} sur ${items.length} ${items.length===1?'document':'documents'}`
  root.querySelector('[data-doc-empty]').hidden = shown > 0
 }
 form.addEventListener('submit', event=>event.preventDefault())
 form.elements.search.addEventListener('input', applyFilters)
 form.addEventListener('change', event=>{
  if (event.target.name==='sortBy') sortItems()
  else applyFilters()
 })
 sortItems()
 applyFilters()
}

function linkedIndicators(docs){
 if(!docs.length)return ''
 const ids=new Set(docs.map(d=>d.id))
 const groups=[['expense','Tickets','expense'],['budget','Lignes de budget','budget'],['quote','Devis','work'],['meeting','Réunions','meeting'],['contract','Contrats','contract']]
 return `<details class="intake-indicators"><summary>Fiches liées aux documents de cet exercice</summary>
 <div>${groups.filter(([, ,screen])=>enabled(screen)).map(([kind,label,screen])=>{
  const n=rows(kind).filter(({data})=>ids.has(data.document)||data.references?.some(ref=>ids.has(ref.document))).length
  return `<a href="#${screen}">${label} <b>${n}</b></a>`
 }).join('')}</div></details>`
}

export function documents() {
 const {view,user} = S.data
 const docs = rows('document')
 const refs = indexReferences(view, docs, user.edit)
 const effect=user.edit?effects(view,docs):()=>''
 const categories = [...new Set(docs.map(doc=>doc.data.category).filter(Boolean))].sort(collator.compare)
 const statusKeys = [...new Set(docs.map(doc=>statusOf(doc.data,view.exercise,user.edit)))]
 const sortOptions = [['title','Titre, de A à Z'],['pages','Nombre de pages liées']]
 if(docs.some(d=>d.changed||d.data.date))sortOptions.push(['recent','Plus récents'])
 queueMicrotask(()=>{
  const root = document.querySelector('[data-document-library]')
  if (root && S.data.view===view && S.page==='document') mountLibrary(root, docs)
 })
 return `<section class="doc-library" data-document-library aria-label="Bibliothèque de PDF">
  ${periodBanner(view)}
  ${canEdit()?'<section class="review-list" data-review-list aria-label="Importations en cours" hidden></section>':''}
  ${importArea()}
  ${canEdit()?importGuide(view,'documents'):''}
  ${decisionHints()}
  ${decisionNotice()}
  ${user.edit?linkedIndicators(docs):''}
  ${documentTrash(view)}
  <div class="doc-library-head">
  <form class="doc-filters" aria-label="Filtrer les documents" ${docs.length?'':'hidden'}>
   <label>Rechercher<input name="search" type="search" placeholder="Titre, code ou origine"></label>
   <label ${categories.length<2?'hidden':''}>Catégorie<select name="category">${choices([['','Toutes les catégories'],...categories])}</select></label>
   ${user.edit && statusKeys.length>1?`<label>Diffusion<select name="status">${choices([['','Toutes les diffusions'],...statusKeys.map(key=>[key,statuses[key]])])}</select></label>`:''}
   <label>Trier par<select name="sortBy">${choices(sortOptions)}</select></label>
  </form>
  ${canEdit()?button('form:document','Ajouter manuellement','add'):''}
  </div>
  <p role="status" data-doc-count>${docs.length} ${docs.length===1?'document':'documents'}</p>
  <ul class="doc-files" data-list="document">${docs.map(doc=>documentRow(doc,refs.get(doc.id),view.exercise,user.edit,effect(doc))).join('')}</ul>
  <p class="doc-empty" data-doc-empty ${docs.length?'hidden':''}>${docs.length?'Aucun document ne correspond à ces filtres.':'Aucun document disponible pour cet exercice.'}</p>
 </section>`
}
