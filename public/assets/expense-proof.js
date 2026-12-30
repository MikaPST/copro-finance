import {t as l10n, trHtml} from './i18n.js'
import {state as S,rows,canEdit,choices,esc,icon,money,date,modal,field,notify} from './ui.js'
import {amountInCents} from './expense-form.js'
import {key,workComparisonTitle} from './document-analysis.js'
import {destination} from './import-guide.js'
import {documentFormats,isDocument} from './receipt-image.js'

// Une facture peut avoir un numéro explicite sur un relevé. Seule la catégorie
// des pièces réellement jointes permet de distinguer le relevé de la facture.
export function invoiceState(d,docs,restricted={}){
 if(d.type!=='Facture'||!(d.amount>0)||d.nature&&d.nature!=='Charge')return ''
 const refs=[...(d.references||[])]
 if(d.document)refs.push({document:d.document})
 if(!refs.length)return 'none'
 const kinds=refs.map(ref=>{
  const doc=docs.get(ref.document)
  if(!doc?.file||restricted[doc.file]||ref.file&&ref.file!==doc.file)return ''
  return doc.category
 })
 if(kinds.includes('Facture ou avoir'))return 'linked'
 return kinds.every(k=>k==='Relevé de dépenses')?'statement':''
}

function ticketInfo({data:d}){
 return `<div class="invoice-target"><b>${esc(d.supplier)} · ${money(d.amount)}</b>
 <span>${esc(d.reference)} · ${esc(d.category)}</span><small>${trHtml("Écriture du")} ${date(d.date)}${d.ledgerReference?(" "+l10n("· Référence relevée")+" ")+esc(d.ledgerReference):''}</small></div>`
}

// Conserver la ponctuation du numéro. Un identifiant de contrat réutilisé
// plusieurs mois ne permet pas de relier des écritures de dates différentes.
const exact=value=>String(value??'').trim().toUpperCase()
function invoiceGroup(target){
 const t=target.data,source=t.references?.[0]
 if(!source?.file||!/\d/.test(t.ledgerReference||''))return
 const docs=new Map(rows('document').map(r=>[r.id,r.data]))
 const candidates=rows('expense').filter(({data:d})=>exact(d.ledgerReference)===exact(t.ledgerReference)&&
  key(d.supplier)===key(t.supplier)&&d.date===t.date&&d.references?.some(r=>r.document===source.document&&r.file===source.file))
 if(candidates.length<2||candidates.some(({data:d})=>d.document||d.references.length!==1||
  invoiceState(d,docs,S.data.view.library?.restricted)!=='statement'))return
 const total=candidates.reduce((n,r)=>n+r.data.amount,0)
 if(!Number.isSafeInteger(total))return
 return {source,rows:candidates,total}
}

function groupInfo(group){
 const lines=group.rows.map(({data:d})=>`<li>${esc(d.category)} · p. ${d.references[0].page} · ${money(d.amount)}</li>`)
 return `<details class="invoice-group"><summary>${group.rows.length} ${trHtml("tickets sur le même relevé ·")} ${money(group.total)}</summary>
  <ul>${lines.join('')}</ul></details>`
}

export function availableInvoices(){
 const used=new Set()
 for(const {data:d} of rows('expense')){
  if(d.document)used.add(d.document)
  for(const ref of d.references||[])used.add(ref.document)
 }
 return rows('document').filter(({id,data:d})=>d.file&&!used.has(id)&&!S.data.view.library?.restricted?.[d.file]&&
  (d.category==='Facture ou avoir'||d.category==='Autre document'&&!workComparisonTitle(d.title)))
}

export function openInvoice(target,analyzeFiles,bindFileDrop){
 const {view,user}=S.data
 const current=()=>view===S.data.view&&user.id===S.data.user.id&&S.id===view.exercise.id&&canEdit()&&!S.locked&&
  rows('expense').some(r=>r.id===target.id&&r.rev===target.rev)
 if(!current())return notify(l10n("Vérifiez l’exercice et terminez les enregistrements en cours."))
 const docs=availableInvoices()
 const group=invoiceGroup(target)
 modal(l10n("Rattacher la facture"),`<div class="expense-import">
 ${destination(view)}
 ${ticketInfo(target)}
 ${group?groupInfo(group)+`<p>${trHtml("Si la facture correspond au total ventilé, vous pourrez la rattacher à ces tickets en une seule fois.")}</p>`:
 `<p>${trHtml("La dépense et les justificatifs déjà associés seront conservés.")}</p>`}
 <section class="intake-drop expense-drop" data-invoice-drop>
  <div class="intake-icon">${icon('document')}</div>
  <div><h3>${trHtml("Glissez la facture ici")}</h3><p>${trHtml("Un PDF, JPG ou PNG · 20 Mio maximum. Les photos sont converties en PDF.")}</p></div>
  <button type="button" class="button-confirm" data-browse>${trHtml("Parcourir")}</button>
  <input type="file" name="file" hidden aria-label="${trHtml("Facture PDF ou photo")}" accept="${documentFormats}">
 </section>
 ${docs.length?`<div class="invoice-library"><label>${trHtml("Ou choisir un PDF de cet exercice")}
  <select name="existing">${choices([['',l10n("Choisir un PDF")],...docs.map(r=>[r.id,r.data.title])])}</select></label>
  <button type="button" data-use-invoice disabled>${trHtml("Vérifier le PDF")}</button></div>`:''}
 <p>${trHtml("Vérifiez les données lues sur la facture avant le rattachement. Aucune écriture supplémentaire ne sera créée.")}</p></div>`)
 const form=document.querySelector('#dialog form')
 const picker=form.elements.file,library=form.elements.existing
 const warn=form.querySelector('.warn')
 function select(files,existing=false){
  if(!files.length||!form.isConnected||!form.closest('dialog').open)return
  if(!current())return warn.textContent=l10n("Exercice ou ticket modifié. Rouvrez ce ticket.")
  if(files.length!==1||!existing&&!isDocument(files[0]))return warn.textContent=l10n("Déposez un seul fichier PDF, JPG ou PNG pour cette facture.")
  analyzeFiles(files,null,existing,target)
 }
 form.querySelector('[data-browse]').onclick=()=>picker.click()
 picker.onchange=()=>{select([...picker.files]);picker.value=''}
 bindFileDrop(form,select)
 if(library){
  const button=form.querySelector('[data-use-invoice]')
  library.onchange=()=>{button.disabled=!library.value}
  button.onclick=()=>{
   const doc=docs.find(r=>r.id===library.value)
   if(doc)select([{name:doc.data.title+'.pdf',source:{...doc.data,id:doc.id,year:view.exercise.id}}],true)
  }
 }
}

export function proofForm(target,item){
 const a=item.analysis,d=a.drafts.expense[0]||{}
 // Seule la lecture du PDF peut proposer la somme ventilée. Une correction
 // manuelle ou un retour arrière ne doit pas élargir le rattachement.
 if(!a.proofRead){
  a.proofRead={...d,partial:item.partial}
  const group=invoiceGroup(target)
  if(group&&amountInCents(d.amount||'')===group.total)a.proofGroup=group
 }
 const unrecognized=a.type!=='expense'
 return `${ticketInfo(target)}
 ${a.proofGroup?groupInfo(a.proofGroup)+`<small>${trHtml("Contrôlez le numéro de facture, le fournisseur et le total sur le PDF. Chaque ligne conservera son montant.")}</small>`:
 `<small>${trHtml("Comparez les champs de la facture avec ce ticket. Vous pouvez corriger la lecture du PDF. Les données comptables ne seront pas modifiées.")}</small>`}
 ${unrecognized||item.partial?`<p class="intake-alert">${trHtml("Lecture incertaine. Vérifiez la nature du PDF et chaque valeur sur la page source.")}</p>`:''}
 ${a.note?`<p class="intake-info">${esc(a.note)}</p>`:''}
 <div class="intake-fields" data-intake-row="0">
  ${field('supplier',l10n("Fournisseur"),d.supplier,'text',true)}
  ${field('reference',l10n("Référence de facture"),d.reference,'text',true)}
  ${field('amount',l10n("Montant TTC (€)"),d.amount,'text',true)}
  ${field('date',l10n("Date de facture"),d.date,'date',true)}
  <label>${trHtml("Page PDF *")}<input name="page" type="number" min="1" max="${item.count}" required value="${esc(d.page||1)}"></label>
  <input type="hidden" name="type" value="Facture">
  <input type="hidden" name="attach" value="${esc(target.id)}">
 </div>
 <div data-proof-check role="status"></div>
 ${a.proofGroup?field('reviewGroup',(l10n("Je confirme le rattachement de la même facture aux")+" ")+a.proofGroup.rows.length+(" "+l10n("lignes de cette ventilation, pour")+" ")+money(a.proofGroup.total)+(" "+l10n("au total.")),false,'checkbox',true):''}
 ${field('reviewPrivacy',l10n("J’ai vérifié cette facture collective et l’absence de pièce individuelle."),false,'checkbox',true)}`
}

const groupRows=group=>group.rows.map(({id,rev})=>({id,rev})).sort((a,b)=>a.id.localeCompare(b.id))
export function groupConfirmation(group){
 return {confirmed:true,document:group.source.document,file:group.source.file,rows:groupRows(group)}
}
export function groupSummary(items){
 const group=items[0]?.analysis.proofGroup
 return group?groupInfo(group):''
}
export function groupAlerts(target,items){
 const [item]=items
 const {proofTarget,items:lines}=item.payload
 const error=proofIssue(target,item.analysis,lines[0])
 if(error)return new Map([[item,error]])
 if(item.error||item.risks?.length||item.copy&&!item.payload.copy?.reviewed||items.length!==1||lines.length!==1||
  !proofTarget?.confirmed||JSON.stringify(proofTarget.group)!==JSON.stringify(groupConfirmation(item.analysis.proofGroup)))
  return new Map([[item,item.error||l10n("Revérifiez la facture et toutes les lignes de la ventilation.")]])
 return new Map()
}

export function proofIssue(target,analysis,invoice){
 const d=target.data,group=analysis.proofGroup,read=analysis.proofRead
 if(!['document','expense'].includes(analysis.type)||analysis.council||analysis.collection||analysis.blocked||read.type==='Avoir')
  return l10n("Ce PDF ne semble pas être une facture. Écartez-le puis sélectionnez la pièce du fournisseur.")
 if(target.id!==invoice.attach||!rows('expense').some(r=>r.id===target.id&&r.rev===target.rev))
  return l10n("Le ticket a changé. Rouvrez la dépense avant de continuer.")
 if(!invoice.supplier||!invoice.reference||!invoice.date||!invoice.amount)return l10n("Complétez les informations manquantes à partir de la facture.")
 if(!key(invoice.supplier)||key(invoice.supplier)!==key(d.supplier))return l10n("Le fournisseur diffère de celui du ticket. Vérifiez la lecture du PDF.")
 if(group){
  const current=invoiceGroup(target)
  if(!current||JSON.stringify(groupConfirmation(group))!==JSON.stringify(groupConfirmation(current)))return l10n("La ventilation a changé. Rouvrez ce ticket.")
  if(analysis.type!=='expense'||analysis.discrepancy||analysis.ambiguous||read.partial||
   !['supplier','reference','date','page','amount'].every(k=>invoice[k]===read[k])||
   exact(invoice.reference)!==exact(d.ledgerReference)||amountInCents(invoice.amount)!==current.total)
   return l10n("Rattachement groupé impossible. La lecture complète doit confirmer le fournisseur, le numéro de facture et le total exact.")
  if(invoice.date!==d.date&&rows('expense').some(({data:x})=>x.date!==d.date&&key(x.supplier)===key(d.supplier)&&exact(x.ledgerReference)===exact(d.ledgerReference)))
   return l10n("Cette référence revient à plusieurs dates. La date de facture doit correspondre à la ventilation.")
  return ''
 }
 if(amountInCents(invoice.amount)!==d.amount)return l10n("Le montant diffère du ticket. Une facture ventilée sur plusieurs lignes ne peut pas être rattachée en entier à une seule ligne.")
 const matches=rows('expense').filter(({data:x})=>x.type==='Facture'&&x.amount===d.amount&&key(x.supplier)===key(d.supplier)&&exact(x.ledgerReference)===exact(invoice.reference))
 const unique=matches.length===1&&matches[0].id===target.id
 if(!key(invoice.reference)||key(invoice.reference)!==key(d.reference)&&invoice.date!==d.date&&!unique)
  return l10n("La référence ou la date doit correspondre au ticket. Vérifiez les deux pièces.")
 return ''
}
