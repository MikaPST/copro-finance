import {t as l10n, trHtml} from './i18n.js'
import {$,$$,state as S,rows,api,esc,button,field,modal,notify,choices,date,table,empty,money,canEdit,url,enabled,recordEnabled,icon} from './ui.js'
import {documents,movePdf,restrictPdf} from './documents.js'
import {checkDocuments} from './document-checks.js'
import {openModels} from './document-models.js'
import {destination} from './import-guide.js'
import {chooseFiles,reusePdf,analyzeExisting,checkVote,checkApproval,documentFinding,copyStored,checkManualPdf} from './document-intake.js'
import {recoverIndicators} from './document-recovery.js'
import {budget} from './budget.js'
import {actionForm,bindActionForm,confirmAction,purgeActions} from './actions.js'
import {prepareTaskFiles} from './task-files.js'
import {expenses,selectedExpenseCategory} from './expenses.js'
import {expenseImport} from './expense-import.js'
import {expenseForm,setupExpenseForm,exerciseCategories} from './expense-form.js'
import {patrimoineForm,bindPatrimoineForm} from './patrimoine-forms.js'
import {adminHandlers} from './admin-settings.js'
import {adminPage} from './admin-page.js'
const names={budget:l10n("un budget"),expense:l10n("une dépense"),document:l10n("un document"),question:l10n("une analyse"),meeting:l10n("une réunion"),comment:l10n("un commentaire"),action:'une action',assembly:l10n("un point d’AG"),contract:l10n("un contrat"),price:l10n("un tarif"),work:l10n("un chantier"),quote:l10n("un devis"),saving:l10n("une économie"),check:l10n("un justificatif")}
const title=d=>d.title||d.supplier||d.category||d.reference||l10n("Élément")
const linked=(kind,id)=>rows(kind).find(r=>r.id===id)
const links=kind=>[...rows(kind).map(r=>[r.id,title(r.data)]),...(kind==='question'?S.data.view.initial.items.map(q=>[q.id,q.title]):[])]
export function pdf(id,page='',version=null,label=l10n("Ouvrir le PDF"),tooltip=''){
 const href=url('pdf',version?{file:id,version}:{file:id})+(Number.isInteger(page)?'#page='+page:'')
 return `<a href="${esc(href)}"${tooltip?` title="${esc(tooltip)}"`:''} target="_blank" rel="noopener">${esc(label)}${page?' · p. '+esc(page):''}</a>`
}
const display=(type,v)=>type==='money'?money(v):type==='checkbox'?trHtml(v?'Oui':'Non'):type==='date'?date(v):String(type).startsWith('@')?esc(links(type.slice(1)).find(x=>x[0]===v)?.[1]||'—'):Array.isArray(type)?trHtml(v):esc(v)
function assemblyForm(data,year,input){
 const documents=links('document')
 const refs=data.references?.length||0
 const day=data.date||new Date().toLocaleDateString('sv-SE',{timeZone:'Europe/Paris'})
 return `<div class="ag-form">
  <div class="ag-intro">${icon('assembly')}<div><strong>${trHtml("Assemblée générale ·")} ${esc(year)}</strong>
   <span>${trHtml("Préparez le point à discuter. Le vote aura lieu en assemblée.")}</span></div></div>
  <div class="ag-pair">${input('title',l10n("Sujet"))}${field('date',l10n("Date de préparation"),day,'date',true)}</div>
  ${input('proposal',l10n("Question ou proposition à présenter"))}
  <details class="ag-options"${data.decision||data.source?' open':''}>
   <summary>${icon('pencil')}${trHtml("Précisions du conseil")} <small>${trHtml("Facultatif")}</small></summary>
   ${input('decision',l10n("Position du conseil avant le vote"))}
   ${input('source',l10n("Origine de la demande"))}
   <small>${trHtml("Vous pouvez préciser qui a proposé ce point, sans citer de nom. Si vous joignez un document, inutile de le recopier ici.")}</small>
  </details>
  <details class="ag-options question-sources"${data.document||refs?' open':''}>
   <summary>${icon('document')}${trHtml("Justificatif et pages PDF")} <small>${trHtml("Facultatif")}</small></summary>
   ${field('document',l10n("Document principal"),data.document||'',[['',l10n("Aucun justificatif")],...documents])}
   ${!documents.length?`<small>${trHtml("Aucun PDF disponible dans cet exercice. Vous pourrez en ajouter plus tard depuis Documents.")}</small>`:''}
   <div id="refs"></div>
   <button type="button" id="addRef" ${documents.length?'':'disabled'}>${icon('add')}${trHtml("Ajouter une page PDF")}</button>
  </details>
  <div class="ag-share">${input('share',l10n("Partager ce point avec les copropriétaires à la publication"))}
   <small>${trHtml("Le texte et la position du conseil seront visibles. Les PDF privés restent privés.")}</small>
  </div>
 </div>`
}
export function formRecord(kind,id,defaults={}){
 if(!recordEnabled(kind))return notify(l10n("Cette fonctionnalité est désactivée."))
 const year=S.id
 const row=linked(kind,id)
 const schema=S.data.schema[kind]
 const confirming=kind==='saving'&&row?.data.status==='Estimé'&&defaults.status==='Réalisé'
 const data=confirming?{...row.data,status:'Réalisé'}:row?.data||defaults
 const input=(k,caption)=>{
  let [label,type,required]=schema[k]
  let value=data[k]??''
  if(type==='money'&&value!=='')value=(value/100).toFixed(2).replace('.',',')
  if(type==='checkbox'&&k==='share'&&kind==='document')value=false
  if(Array.isArray(type)&&!required)type=[['','—'],...type]
  if(typeof type==='string'&&type.startsWith('@'))type=[['','—'],...links(type.slice(1))]
  return field(k,caption||label,value,type==='money'?'text':type,required)
 }
 const expense=kind==='expense'
 const asset=patrimoineForm(kind,input,data,confirming)
 const defaultInputs=()=>Object.keys(schema).filter(k=>!k.startsWith('mandate')).map(k=>input(k)).join('')
 const mandate=kind==='meeting'&&enabled('contract')&&data.mandateStart?`<details><summary>${trHtml("Mandat de syndic à vérifier")}</summary>
   ${input('mandateSupplier')}${input('mandateStart')}${input('mandateEnd')}${input('mandatePages')}
   ${field('omitMandate',l10n("Retirer cette piste de la page Contrats"),false,'checkbox')}</details>`:''
 const question=kind==='question'?`<div class="question-form">
  <div class="question-privacy"><strong>${trHtml("Conseil syndical ·")} ${esc(year)}</strong>
   <span>${trHtml("Enregistrer cette fiche ne l’envoie pas au syndic.")}</span></div>
  ${input('title',l10n("Sujet"))}<div class="question-pair">${input('category')}${input('priority')}</div>
  ${input('finding',l10n("Constat et montants"))}${input('question',l10n("Question à poser"))}${input('source')}
  <details${data.hypothesis||data.document||data.page?' open':''}><summary>${trHtml("Précisions et justificatif principal")}</summary>
   ${input('hypothesis')}${input('method')}${input('document')}${input('page')}</details>
  ${input('share',l10n("Partager cette question avec les copropriétaires à la publication"))}
 </div>`:''
 const assembly=kind==='assembly'?assemblyForm(data,year,input):''
 const inputs=expense?expenseForm(input,data.category||selectedExpenseCategory()):kind==='action'?actionForm(input,data):asset||question||assembly||defaultInputs()+mandate
 const file=kind==='document'?`<label>${trHtml("PDF · 20 Mio maximum")} ${row?l10n("(facultatif pour les métadonnées)"):''}<input name="file" type="file" accept=".pdf" ${row?'':'required'}></label>
  <small>${trHtml("Relisez toutes les pages avant le dépôt. La détection automatique peut manquer un nom, une adresse ou une signature.")}</small>
  <div role="status" data-pdf-check></div>`:''
 const hasRefs=kind!=='document'
 const refs=hasRefs&&!expense&&!asset&&!assembly&&kind!=='action'?`<h3>${trHtml("Références précises")}</h3><div id="refs"></div><button type="button" id="addRef">${trHtml("Ajouter une page PDF")}</button>`:''
 const persist=async (p,form)=>{
  if(S.id!==year||S.data.view?.exercise.id!==year)throw Error(l10n("L’exercice a changé. Rouvrez la fiche dans le bon exercice."))
  const data={}
  for(const [k,[,type]] of Object.entries(schema))data[k]=type==='checkbox'?form.elements[k].checked:p[k]
  if(assembly){
   data.source=data.source.trim()
   data.decision=data.decision.trim()
  }
  if(kind==='meeting'&&form.elements.omitMandate?.checked){
   for(const k of Object.keys(data))if(k.startsWith('mandate'))delete data[k]
  }
  if(hasRefs)data.references=$$('#refs .ref').map(div=>{
   const document=div.querySelector('select').value,page=Number(div.querySelector('input').value)
   return {document,page,file:div.dataset.doc===document?div.dataset.file:undefined}
  })
  const taskUpload=kind==='action'?await prepareTaskFiles(form,year,data.references):null
  const payload={kind,id,rev:row?.rev||0,data,...taskUpload?.params}
  const upload=taskUpload?.files||(p.file?.size?p.file:null)
  if(isDoc&&(upload||data.share))await checkManualPdf(upload,row,form)
  const send=async()=>{
   try{
    const saved=await api(taskUpload?'actionFiles':upload?'upload':'record',payload,upload)
    if(expense&&S.page==='expense')S.savedExpense={year:S.id,id:saved.id,edited:!!row}
    if(kind==='question'&&!row&&S.page==='syndic')S.savedSyndicQuestion={year,id:saved.id}
    if(['work','contract','saving'].includes(S.page)&&(asset||expense||kind==='action')){
     const parent=kind===S.page?saved.id:data[S.page]
     if(parent)S.savedAsset={year,kind:S.page,id:parent,child:kind}
    }
    await S.load()
    return true
   }
   catch(e){
    if(taskUpload||e.status!==409||!e.current)throw e
    modal(l10n("Modification concurrente"),`<h3>${trHtml("Version du serveur")}</h3><pre>${esc(JSON.stringify(e.current.value,null,2))}</pre><h3>${trHtml("Votre saisie")}</h3><pre>${esc(JSON.stringify(data,null,2))}</pre>${button('reload',l10n("Conserver la version du serveur"))}`,async()=>{payload.rev=e.current.rev;return send()},l10n("Appliquer ma saisie"))
    return false
   }
  }
  return send()
 }
 const isDoc=kind==='document'
 const proof=question&&data.references?.length?`<details class="question-sources"><summary>${trHtml("Pages PDF associées (")}${data.references.length})</summary>${refs}</details>`:refs
 modal(confirming?l10n("Confirmer une économie"):(row?(l10n("Modifier")+" "):(l10n("Ajouter")+" "))+(question?l10n("une question"):names[kind]),(isDoc?destination(S.data.view):'')+inputs+file+proof,persist,
   isDoc?(l10n("Enregistrer en")+" ")+year:l10n("Enregistrer"))
 if(assembly){
  const fields=$('#dialog form').elements
  fields.title.placeholder=l10n("Ex. Éclairage du hall")
  fields.proposal.placeholder=l10n("Ex. Faut-il remplacer les luminaires du hall par des LED ?")
  fields.source.placeholder=l10n("Ex. Réunion du conseil ou demande d’un copropriétaire")
 }
 if(isDoc&&row&&S.data.view.library?.restricted?.[data.file]){
  const share=$('#dialog [name=share]')
  share.disabled=true
  share.closest('label').insertAdjacentHTML('beforebegin',`<p class="intake-alert">${trHtml("Diffusion bloquée pour cette version. Pour retirer des pages, utilisez « Créer une copie collective » dans Détails.")}</p>`)
  $('#dialog [name=file]').closest('label').hidden=true
 }
 if(kind==='budget'){
  const categories=exerciseCategories('budget')
  if(categories.length){
   const category=$('#dialog [name="category"]')
   category.setAttribute('list','exercise-posts')
   category.insertAdjacentHTML('afterend','<datalist id="exercise-posts">'+choices(categories)+'</datalist>')
  }
 }
 if(hasRefs){
  if(question||assembly)$('#dialog form').addEventListener('invalid',e=>{const panel=e.target.closest('details');if(panel)panel.open=true},true)
  function addRef(ref={}){
   const el=document.createElement('div')
   el.className='ref row';el.dataset.doc=ref.document||'';el.dataset.file=ref.file||''
   el.innerHTML=field('refDoc','Document',ref.document,[['',l10n("Choisir…")],...links('document')],true)+field('refPage',l10n("Page PDF"),ref.page||1,'number',true)+`<button type="button">${trHtml("Retirer")}</button>`
   el.querySelector('input').min=1
   el.querySelector('input').max=100000
   el.querySelector('button').onclick=()=>el.remove()
   $('#refs').append(el)
   return el
  }
  $('#addRef').onclick=()=>{
   const el=addRef()
   if(assembly){
    const doc=$('#dialog [name=document]').value
    el.querySelector('select').value=doc
    el.querySelector(doc?'input':'select').focus()
   }
   if(expense||asset)el.querySelector('select').focus()
  }
  for(const ref of data.references||[])addRef(ref)
 }
 if(expense)setupExpenseForm($('#dialog'))
 if(asset)bindPatrimoineForm($('#dialog'),kind,confirming)
 if(kind==='action')bindActionForm($('#dialog'),row)
}
export function list(kind,extra='',records=rows(kind)){
 const schema=S.data.schema[kind]
 const editable=canEdit()
 const add=editable?button('form:'+kind,(l10n("Ajouter")+" ")+names[kind],'add','primary'):''
 const upload=S.data.user.admin&&['budget','expense'].includes(kind)&&editable?button('import:'+kind,l10n("Importer"),'','button-warm'):''
 const categories=[...new Set(records.map(r=>r.data.category).filter(Boolean))]
 const filters=`<div class="filters"><input type="search" aria-label="${trHtml("Rechercher")}" placeholder="${trHtml("Rechercher…")}" data-search="${kind}">${categories.length?`<select aria-label="${trHtml("Poste")}" data-category="${kind}">${choices([['',l10n("Tous les postes")],...categories])}</select>`:''}${upload}${add}</div>`
 return `${extra}${filters}<div class="grid" data-list="${kind}">${records.map(r=>{
  const d=r.data
  const lines=Object.entries(schema).filter(([k])=>k!=='title'&&d[k]!=null).map(([k,[label,type]])=>`<div class="line"><small>${trHtml(label)}</small><span>${display(type,d[k])}</span></div>`).join('')
  const docs=d.document?`<p>${pdf(d.document,d.page)}</p>`:''
  return `<article data-group="${esc(d.category)}"><div class="row"><h3>${esc(title(d))}</h3>${editable?button('form:'+kind+':'+r.id,l10n("Modifier")):''}</div>${lines}${docs}${tags([r])}${r.changed?`<small>${trHtml("Compte n°")} ${r.author} · ${date(r.changed)} ${trHtml("· rév.")} ${r.rev}</small>`:''}${S.extraRecord?.(kind,r)||''}</article>`
 }).join('')||empty(l10n("Aucun élément pour le moment."))}</div>`
}
export function tags(records){
 const refs=records.flatMap(r=>r.data.references||[])
 if(!refs.length)return ''
 const links=[...new Set(refs.map(x=>pdf(x.document||x.file,x.page,x.document?x.file:null)))].join(' ')
 return refs.length>2?`<details><summary>${refs.length} ${trHtml("références PDF")}</summary><div class="refs">${links}</div></details>`:`<span class="refs">${links}</span>`
}
async function downloadExport(format){
 const year=S.id,editor=S.data.user.edit
 if(!year||year!==S.data.view?.exercise.id)throw Error(l10n("Attendez la fin du changement d’exercice."))
 const blob=await api('export',{format})
 const a=document.createElement('a');a.href=URL.createObjectURL(blob)
 const taskType={tasksPdf:'pdf',tasksXlsx:'xlsx',tasksCsv:'csv'}[format]
 a.download=taskType?`bilan-actions-${year}.${taskType}`:['annual','annualPublic'].includes(format)
  ?`bilan-${editor&&format==='annual'?'interne':'publie'}-${year}.pdf`
  :`${document.documentElement.dataset.filePrefix}-${year}-${format}.${['summary','report','minutes'].includes(format)?'pdf':format}`
 a.click();setTimeout(()=>URL.revokeObjectURL(a.href),30000)
}
async function annual(){
 const target=$('#dialog[open] [data-act="annual"]')||$('[data-act="annual"]')
 if(!target||target.disabled)return
 target.disabled=true
 const label=target.innerHTML
 target.textContent=l10n("Préparation du PDF…")
 try{await downloadExport('annual')}
 finally{target.innerHTML=label;target.disabled=false}
}
function exportMenu(preferred='annual'){
 const edit=S.data.user.edit
 if(S.page==='action'&&edit&&enabled('action')&&preferred!=='full'){
  const year=S.id
  const formats=[['tasksPdf',l10n("PDF · Bilan avec graphiques")],['tasksXlsx',l10n("Excel · Indicateurs et tâches")],['tasksCsv',l10n("CSV · Indicateurs et tâches")]]
  modal((l10n("Rapport des actions ·")+" ")+year,`<p>${trHtml("Document interne du Conseil. Le rapport couvre toutes les actions de l’exercice, quels que soient les filtres, hors corbeille.")}</p>
   ${field('format',l10n("Format du rapport"),'tasksPdf',formats)}<p>${trHtml("Les échéances indiquent les dates prévues. Les pièces jointes et les commentaires restent dans l’application.")}</p>
   ${button('export:full',l10n("Autres exports de l’exercice"))}`,async({format})=>{
    if(S.id!==year)throw Error(l10n("Rouvrez le rapport dans le bon exercice."))
    await downloadExport(format)
   },l10n("Télécharger"))
  return
 }
 if(preferred==='full')preferred='annual'
 const formats=[['annual',edit?l10n("Bilan de l’exercice · PDF interne"):l10n("Bilan de l’exercice · PDF publié")]]
 if(edit&&S.data.view.hasPublication)formats.push(['annualPublic',l10n("Bilan copropriétaires · dernière publication PDF")])
 formats.push(['report',l10n("Rapport d’analyse · PDF")])
 if(enabled('meeting')||enabled('review'))formats.push(['minutes',l10n("Compte rendu de revue · PDF")])
 formats.push(['summary',l10n("Synthèse copropriétaires · PDF publié")],['xlsx',l10n("Excel")],['csv','CSV'],['json','JSON'],['zip',l10n("Dossier avec PDF · ZIP")])
 modal(l10n("Exporter le dossier"),field('format',l10n("Format"),preferred,formats)+`<p>${edit?l10n("Le bilan interne reprend les données actuelles. Les versions copropriétaires utilisent seulement la dernière publication disponible."):l10n("Contenu publié uniquement.")}</p>${button('print',l10n("Imprimer la page"))}`,({format})=>downloadExport(format),l10n("Télécharger"))
}
function importMenu(kind,files){
 const json=kind==='field'
 const previewFile=async file=>{
  const format=file.name.split('.').pop().toLowerCase()
  async function preview(mapping={}){
   const form=$('#dialog form'),view=S.data.view
   const req={kind,format,mapping}
   const result=await api('preview',req,file)
   if(!form.isConnected||!$('#dialog').open||S.data.view!==view||S.id!==view.exercise.id)return
   if(result.already){modal(l10n("Import déjà effectué"),l10n("Ce fichier a déjà été intégré."));return}
   const {columns,changes,errors,warnings,token}=result
   const inputs=json?'':Object.entries(S.data.schema[kind]).filter(([k])=>!['share','work','document'].includes(k)).map(([k,[label]])=>field(k,label,mapping[k]??k,[['',l10n("Ignorer")],...columns])).join('')
   const info=`<p>${changes.length} modification(s) · ${errors.length} erreur(s)</p><p class="warn">${esc([...warnings,...errors].join('\n'))}</p>`
   const diff=json?table([l10n("Champ"),l10n("Avant"),l10n("Après"),l10n("Rév.")],changes.map(x=>[esc(x.field),esc(x.before),esc(x.value),x.rev])):`<pre>${esc(JSON.stringify(changes,null,2))}</pre>`
   const ready=!errors.length&&changes.length>0
   modal(l10n("Vérifier l’import"),info+(inputs?`<details ${errors.length?'open':''}><summary>${trHtml("Associer les colonnes")}</summary>${inputs}<button type="button" id="remap">${trHtml("Recalculer l’aperçu")}</button></details>`:'')+diff+(ready?`<label><input required type="checkbox">${trHtml("J’ai relu toutes les différences et alertes.")}</label>`:''),ready?async()=>{
    await api('import',{...req,token,confirm:true},file);await S.load();notify(l10n("Import enregistré."))
   }:null,l10n("Confirmer l’import"))
   if($('#remap')){
    $('#remap').onclick=async()=>{try{await preview(Object.fromEntries(new FormData($('#dialog form'))))}catch(e){$('#dialog .warn').textContent=e.message}}
    $('#dialog form').onchange=e=>{if(e.target.matches('select')&&$('#dialog footer .primary'))$('#dialog footer .primary').disabled=true}
   }
  }
  await preview();return false
 }
 if(kind==='expense')return expenseImport(previewFile,files)
 modal(json?l10n("Corriger les réponses et les notes"):l10n("Importer des lignes"),`<p>${json?l10n("Seules les réponses, notes, cases et statuts seront comparés."):l10n("CSV UTF-8 ou première feuille XLSX · dates AAAA-MM-JJ · 2 000 lignes maximum.")}</p><label>${trHtml("Fichier · 4 Mio maximum")}<input name="file" type="file" required accept="${json?'.json':'.csv,.xlsx'}"></label>`,({file})=>previewFile(file),l10n("Prévisualiser"))
}
export function initRecords(){
 Object.assign(S.handlers,{
  taskCarry:async()=>{if(S.data.user.admin&&S.page==='action')await (await import('./task-carry.js')).openCarry()},
  taskShares:async()=>{if(S.data.user.admin&&S.page==='action')await (await import('./task-share.js')).openShare()}
 })
 Object.assign(S.handlers,{annual,documentModels:openModels})
 Object.assign(S.handlers,{trashAction:id=>confirmAction(id),restoreAction:id=>confirmAction(id,true),
  purgeAction:id=>id&&purgeActions(id),emptyActions:()=>purgeActions()})
 Object.assign(S.handlers,{intake:chooseFiles,reusePdf,recoverIndicators,analyzePdf:analyzeExisting,copyStored,restrictPdf,checkVote,checkApproval,checkDocuments,documentFinding,trashPdf:id=>movePdf(id),restorePdf:id=>movePdf(id,true)})
 Object.assign(S.screens,{budget,expense:expenses,document:documents,admin:adminPage})
 Object.assign(S.handlers,adminHandlers)
 Object.assign(S.handlers,{form:formRecord,export:exportMenu,print:()=>{$('#dialog').close();window.print()},import:importMenu,reload:async()=>{$('#dialog').close();await S.load()},yearPage:()=>location.hash='year',historyPage:()=>location.hash='history',
 technical:async()=>{
  const t=await api('technical')
  modal(l10n("État technique"),`<p>${esc(document.documentElement.dataset.appName)} ${esc(t.release)} · PHP ${esc(t.php)} · ${esc(t.driver)} ${esc(t.databaseVersion)} · E-mails ${t.mail?l10n("activés"):l10n("désactivés")}</p><p>${trHtml("Schéma")} ${esc(t.schema.map(s=>s.version).join(', '))}</p><p>${esc(t.backup||l10n("Aucune sauvegarde vérifiée"))}</p><h3>${trHtml("Imports actifs")}</h3>${t.imports.map(x=>`<p>${esc(x.batch)} ${button('undo:'+x.batch,l10n("Annuler cet import"),'','button-danger')}</p>`).join('')||empty(l10n("Aucun import.")) }`)
 },
 undo:batch=>modal(l10n("Annuler le lot"),`<p>${trHtml("Les modifications seront inversées si les révisions concordent encore.")}</p>`,async()=>{await api('undo',{batch});await S.load()},l10n("Confirmer"))})
 document.addEventListener('input',e=>{
  const kind=e.target.dataset.search||e.target.dataset.category
  if(!kind)return
  const q=$(`[data-search="${kind}"]`).value.toLowerCase(),cat=$(`[data-category="${kind}"]`)?.value
  for(const el of $$(`[data-list="${kind}"] article`))el.hidden=!el.textContent.toLowerCase().includes(q)||!!cat&&cat!==el.dataset.group
 })
}
