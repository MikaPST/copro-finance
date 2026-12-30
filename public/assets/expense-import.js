import {t as l10n, trHtml} from './i18n.js'
import {state as S,canEdit,icon,modal,notify} from './ui.js'
import {analyzeFiles,bindFileDrop} from './document-intake.js'
import {destination} from './import-guide.js'
import {documentFormats,isDocument} from './receipt-image.js'

// La page et la fenêtre de dépôt utilisent le même tri, y compris sans ticket.
export function mountExpenseDrop(root){
 if(!root||!canEdit())return
 const year=S.id
 root.dataset.dropHint=l10n("Déposer pour l’exercice")+" "+year
 bindFileDrop(root,files=>{
  if(year!==S.id||!root.isConnected)return notify(l10n("L’exercice a changé. Déposez à nouveau vos fichiers."))
  S.handlers.import('expense',files)
 })
}

export function expenseImport(previewSheet,initial=[]){
 const {view,user}=S.data
 if(!canEdit()||S.locked||S.id!==view?.exercise.id)return notify(l10n("Vérifiez l’exercice et terminez les enregistrements en cours."))
 const available=()=>S.data.view===view&&S.id===view.exercise.id&&S.data.user.id===user.id&&canEdit()&&!S.locked
 const acceptsSheet=()=>user.admin&&S.data.user.admin
 let sheet=null
 modal(l10n(user.admin?"Importer des dépenses":"Déposer une facture"),`<div class="expense-import">
  ${destination(view)}
  <section class="intake-drop expense-drop" data-expense-drop>
   <div class="intake-icon">${icon('document')}</div>
   <div><h3>${trHtml("Glissez vos factures ici")}</h3><p>${trHtml("PDF, JPG ou PNG · 20 Mio par fichier")}</p></div>
   <button type="button" class="button-confirm" data-browse>${trHtml("Parcourir")}</button>
   <input type="file" name="file" multiple hidden aria-label="${trHtml("Fichiers à importer")}" accept="${documentFormats}${user.admin?',.csv,.xlsx':''}">
  </section>
  <p>${trHtml("Les photos sont converties en PDF sur cet appareil. Vérifiez les montants proposés avant tout enregistrement.")}</p>
  ${user.admin?`<details><summary>${trHtml("Importer un tableur CSV ou Excel")}</summary>
   <p>${trHtml("Déposez un seul fichier CSV ou XLSX dans la même zone, sans autre document. Utilisez un CSV en UTF-8 ou la première feuille du classeur, avec les dates au format AAAA-MM-JJ. Maximum de 4 Mio et 2 000 lignes.")}</p></details>`:''}
  <div data-sheet-name role="status"></div>
 </div>`,async()=>{
  if(!available()||!acceptsSheet()||!sheet)throw Error(l10n("Vérifiez la sélection et l’exercice de destination."))
  browse.disabled=true
  try{return await previewSheet(sheet)}finally{browse.disabled=false}
 },l10n("Prévisualiser"))
 const form=document.querySelector('#dialog form')
 const picker=form.elements.file,browse=form.querySelector('[data-browse]')
 const submit=form.querySelector('footer .primary'),status=form.querySelector('[data-sheet-name]')
 const warn=form.querySelector('.warn')
 submit.hidden=true
 function select(files){
  if(!files.length||browse.disabled||!form.isConnected||!form.closest('dialog').open)return
  sheet=null
  submit.hidden=true
  status.textContent=warn.textContent=''
  if(!available())return warn.textContent=l10n("L’exercice ou la session a changé. Rouvrez l’import.")
  const pdfs=files.filter(isDocument)
  if(pdfs.length===files.length)return analyzeFiles(files)
  if(!acceptsSheet())return warn.textContent=l10n("Sélectionnez uniquement des factures PDF, JPG ou PNG. L’import de tableurs est réservé aux administrateurs.")
  if(pdfs.length)return warn.textContent=l10n("Déposez les PDF et les photos séparément des autres fichiers. Aucun fichier n’a été importé.")
  if(files.length!==1)return warn.textContent=l10n("Déposez un seul tableur à la fois ou plusieurs factures PDF, JPG ou PNG.")
  const [file]=files
  if(!/\.(csv|xlsx)$/i.test(file.name))return warn.textContent=l10n("Choisissez une facture PDF, JPG ou PNG ou un tableur CSV ou XLSX.")
  if(!file.size||file.size>4*1024*1024)return warn.textContent=l10n("Le tableur est vide ou dépasse 4 Mio.")
  sheet=file
  status.textContent=(l10n("Tableur sélectionné ·")+" ")+file.name
  submit.hidden=false
 }
 browse.onclick=()=>picker.click()
 picker.onchange=()=>{
  const files=[...picker.files]
  picker.value=''
  select(files)
 }
 bindFileDrop(form,select)
 if(initial.length)select(initial)
}
