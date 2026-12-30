import {t as l10n, trHtml} from './i18n.js'
import {esc,icon,state as S,button} from './ui.js'
import {bindFileDrop,checkManualPdf} from './document-intake.js'
import {documentFormats,isDocument,isPhoto,photoPdf} from './receipt-image.js'

const selections=new WeakMap()
const limit=20*1024*1024
export function taskFilePicker(){
 return `<fieldset class="task-files">
  <legend>${trHtml("Documents et photos")}</legend>
  <button type="button" class="task-pick">${icon('document')}<span>${trHtml("Déposer ou choisir des fichiers")}
   <small>${trHtml("PDF, JPG ou PNG · 5 fichiers et 20 Mio par envoi")}</small></span></button>
  <input type="file" multiple hidden accept="${documentFormats}" aria-label="${trHtml("Pièces de l’action")}">
  <div class="task-queue"></div>
  <div class="task-consent" hidden>${trHtml("Les photos seront converties en PDF. Ces pièces resteront dans les Documents internes de l’exercice, même après suppression de l’action.")}
   <label><input type="checkbox">${trHtml("J’ai vérifié ces pièces collectives et l’absence de données personnelles.")}</label>
  </div>
  <p role="status" data-pdf-check></p><div role="alert" class="task-file-error"></div>
 </fieldset>`
}

export function bindTaskFiles(dialog){
 const form=dialog.querySelector('form'),root=form.querySelector('.task-files')
 const picker=root.querySelector('input[type=file]'),drop=root.querySelector('.task-pick')
 const box=root.querySelector('.task-queue'),alert=root.querySelector('.task-file-error')
 const consent=root.querySelector('.task-consent'),check=consent.querySelector('input')
 const items=[]
 selections.set(form,items)
 const changed=()=>{
  check.checked=false
  consent.hidden=items.length===0
  check.required=items.length>0
  alert.textContent=''
 }
 function receive(files){
  if(form.inert)return
  if(!files.every(f=>isDocument(f)&&f.size))return alert.textContent=l10n("Choisissez un PDF, un JPG ou un PNG non vide.")
  if(items.length+files.length>5||[...items.map(r=>r.file),...files].reduce((n,f)=>n+f.size,0)>limit)
   return alert.textContent=l10n("Limite par envoi atteinte. Joignez jusqu’à 5 fichiers, pour 20 Mio au total.")
  for(const file of files){
   const el=document.createElement('div')
   const title=file.name.replace(/\.[^.]+$/,'').replace(/[_\s]+/g,' ').trim().slice(0,150)
   el.innerHTML=`<label>${isPhoto(file)?l10n("Photo"):'PDF'} ${trHtml("· Titre dans Documents")}<input required maxlength="150" value="${esc(title)}"></label>${button('',l10n("Retirer"),'trash')}`
   const item={file,title:el.querySelector('input')}
   items.push(item)
   const remove=el.querySelector('button')
   remove.removeAttribute('data-act')
   remove.setAttribute('aria-label',(l10n("Retirer")+" ")+file.name)
   remove.onclick=()=>{items.splice(items.indexOf(item),1);el.remove();changed();drop.focus()}
   box.append(el)
  }
  changed()
 }
 drop.onclick=()=>picker.click()
 bindFileDrop(drop,receive)
 picker.onchange=()=>{receive([...picker.files]);picker.value=''}
}

export async function prepareTaskFiles(form,year,refs){
 const selected=selections.get(form)
 if(!selected?.length)return null
 if(!form.querySelector('.task-consent input').checked)throw Error(l10n("Vérifiez les pièces de l’action."))
 if(refs.length+selected.length>25)throw Error(l10n("Limite de 25 pages et pièces par action."))
 const view=S.data.view,dialog=form.closest('dialog')
 const files=[],attachments=[],controller=new AbortController()
 const abort=()=>controller.abort()
 dialog.addEventListener('close',abort,{once:true})
 form.inert=true
 try{
  for(const {file,title} of selected){
   const pdf=isPhoto(file)?await photoPdf(file,controller.signal):file
   files.push(pdf)
   if(files.reduce((n,f)=>n+f.size,0)>limit)throw Error(l10n("Les PDF dépassent 20 Mio après conversion. Réduisez la sélection."))
   await checkManualPdf(pdf,null,form)
   if(!dialog.open||!form.isConnected||view!==S.data.view||year!==S.id||controller.signal.aborted)
    throw Error(l10n("Rouvrez l’action dans son exercice."))
   attachments.push({title:title.value.trim()})
  }
  return {files,params:{attachments,destination:year,exerciseRev:view.exercise.rev,confirm:true}}
 }finally{
  form.inert=false
  dialog.removeEventListener('close',abort)
 }
}
