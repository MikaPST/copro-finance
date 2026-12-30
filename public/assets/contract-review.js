import {t as l10n, trHtml} from './i18n.js'
import {state as S,api,canEdit,date,enabled,esc,icon,modal,money,notify,url} from './ui.js'
import {amountInCents,exerciseCategories} from './expense-form.js'
import {analyzePdf} from './syndic-review.js'
import {sensitivePages} from './collective-review.js'
import {fingerprint} from './document-reader.js'

function associated(view,doc,kind){
 return (view.records[kind]||[]).filter(({data:d})=>{
  const r=d.references?.[0]
  return r?.document===doc.id&&r.file===doc.data.file
 })
}
export function canReviewReferences(view,doc){
 const {category,file}=doc.data
 if(!canEdit()||view.exercise.state!=='Brouillon'||!file||view.library?.restricted?.[file])return false
 if(category==='Réunion')return enabled('contract')&&associated(view,doc,'meeting').some(r=>!r.data.mandateStart&&/proc[eè]s.verbal/i.test(r.data.title))
 return category==='Relevé de dépenses'&&associated(view,doc,'expense').some(({data:d})=>
  !d.ledgerReference&&d.type==='Facture'&&/^Relevé \d{4}-\d\d-\d\d · /.test(d.reference))
}
export function legacyPanel(view){
 const docs=(view.records.document||[]).filter(doc=>canReviewReferences(view,doc)&&
  (doc.data.category==='Réunion'||!associated(view,doc,'expense').some(r=>r.data.ledgerReference)))
 if(!docs.length)return ''
 return `<details class="pat-leads"><summary>${icon('review')}${trHtml("Compléter les anciens imports")}</summary>
  <div><p>${trHtml("Relisez les PDF déjà classés pour retrouver les références fournisseur ou les dates d’un mandat. Vous vérifierez les propositions avant de les enregistrer.")}</p>
  ${docs.map(doc=>`<div class="pat-lead"><div>${esc(doc.data.title)}</div><button type="button" data-contract-review="${esc(doc.id)}">${trHtml("Relire ce PDF")}</button></div>`).join('')}</div>
 </details>`
}

export function completeDraft(view,doc,a){
 if(doc.data.category==='Réunion'&&a.type==='meeting'&&a.mandate){
  const found=associated(view,doc,'meeting').filter(r=>r.data.date===a.date&&!r.data.mandateStart)
  if(found.length===1)return [{id:found[0].id,rev:found[0].rev,date:a.date,...a.mandate}]
 }
 if(doc.data.category!=='Relevé de dépenses'||a.type!=='statement'||!a.controlled)return []
 const source=associated(view,doc,'expense')
 const result=[]
 for(const d of a.drafts.statement){
  if(!d.ledgerReference||d.type!=='Facture')continue
  const amount=amountInCents(d.amount)
  const rows=source.filter(({data:r})=>!r.ledgerReference&&r.type==='Facture'&&d.date===r.date&&
    d.supplier===r.supplier&&d.reference===r.reference&&d.accountCode===r.accountCode&&amount===r.amount&&
    d.page===r.references[0].page)
  if(rows.length!==1)continue
  const {id,rev}=rows[0]
  const {date,supplier,reference,accountCode,page,ledgerReference}=d
  result.push({id,rev,date,supplier,reference,accountCode,amount,page,ledgerReference})
 }
 return result
}

export async function reviewLegacy(view,id){
 if(S.locked||!canEdit()||view!==S.data.view||view.exercise.state!=='Brouillon')return
 const doc=view.records.document.find(d=>d.id===id)
 if(!doc||!canReviewReferences(view,doc))return
 const year=view.exercise.id,abort=new AbortController()
 const current=()=>view===S.data.view&&S.id===year&&canEdit()&&!S.locked
 modal((l10n("Relire le PDF ·")+" ")+year,`<p>${esc(doc.data.title)}</p><p data-recheck role="status">${trHtml("Récupération du PDF…")}</p>`)
 const dialog=document.querySelector('#dialog')
 const status=dialog.querySelector('[data-recheck]')
 const active=()=>current()&&status.isConnected&&dialog.open&&!abort.signal.aborted
 const cancel=()=>abort.abort()
 dialog.addEventListener('close',cancel,{once:true})
 let pdf
 try{
  const {storedPdf,readWithProgress}=await import('./document-intake.js')
  const file=await storedPdf(doc,abort.signal,year)
  const hash=await fingerprint(file)
  pdf=await readWithProgress(file,status,abort.signal)
  if(!active())return
  const a=analyzePdf(pdf,file.name,view.exercise,exerciseCategories(),[])
  if(a.confidential||a.personal||sensitivePages(pdf).length)throw Error(l10n("Cette version peut contenir des informations individuelles. Vérifiez la copie collective dans Documents."))
  const items=completeDraft(view,doc,a)
  if(!items.length)throw Error(l10n("Aucune référence manquante n’a pu être rattachée avec certitude. Les fiches restent inchangées."))
  const meeting=a.type==='meeting'
  const pages=pdf.count
  const link=n=>`<a href="${esc(url('pdf',{exercise:year,file:id,version:doc.data.file}))}#page=${n}" target="_blank" rel="noopener">p. ${n} ↗</a>`
  const preview=meeting?`<p>${trHtml("Mandat de syndic ·")} ${esc(items[0].supplier||l10n("Prestataire à préciser"))} · ${trHtml("du")} ${date(items[0].start)} ${trHtml("au")} ${date(items[0].end)} · ${items[0].pages.map(link).join(' ')}</p>`:
   `<details><summary>${trHtml("Vérifier les")} ${items.length} ${trHtml("lignes du relevé")}</summary>
   <div class="scroll"><table><thead><tr><th>${trHtml("Page")}</th><th>${trHtml("Fournisseur")}</th><th>${trHtml("Référence")}</th><th>${trHtml("Montant")}</th></tr></thead>
   <tbody>${items.map(i=>`<tr><td>${link(i.page)}</td><td>${esc(i.supplier)}</td><td>${esc(i.ledgerReference)}</td><td>${money(i.amount)}</td></tr>`).join('')}</tbody></table></div></details>`
  modal((l10n("Compléter les références ·")+" ")+year,`<p>${esc(doc.data.title)}</p>${preview}
    <p>${meeting?l10n("La piste sera visible dans Contrats. Vous déciderez ensuite de créer la fiche."):l10n("Seules les références manquantes seront ajoutées aux tickets existants. Les montants resteront inchangés.")}</p>`,async()=>{
    if(!current())throw Error(l10n("L’exercice a changé. Relancez la relecture."))
    await api('documentApply',{id,file:doc.data.file,hash,rev:view.exercise.rev,destination:year,type:a.type,items,pages,completeReferences:true,confirm:true})
    if(S.id===year)await S.load()
    notify(meeting?l10n("Mandat à vérifier dans Contrats."):items.length+(" "+l10n("références ajoutées aux tickets.")))
  },meeting?l10n("Conserver la piste"):l10n("Compléter les références"))
 }catch(e){if(active())status.textContent=e.message}
 finally{dialog.removeEventListener('close',cancel);pdf?.close()}
}
