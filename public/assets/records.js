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
const names={budget:'un budget',expense:'une dépense',document:'un document',question:'une analyse',meeting:'une réunion',comment:'un commentaire',action:'une action',assembly:'un point d’AG',contract:'un contrat',price:'un tarif',work:'un chantier',quote:'un devis',saving:'une économie',check:'un justificatif'}
const title=d=>d.title||d.supplier||d.category||d.reference||'Élément'
const linked=(kind,id)=>rows(kind).find(r=>r.id===id)
const links=kind=>[...rows(kind).map(r=>[r.id,title(r.data)]),...(kind==='question'?S.data.view.initial.items.map(q=>[q.id,q.title]):[])]
export function pdf(id,page='',version=null,label='Ouvrir le PDF',tooltip=''){
 const href=url('pdf',version?{file:id,version}:{file:id})+(Number.isInteger(page)?'#page='+page:'')
 return `<a href="${esc(href)}"${tooltip?` title="${esc(tooltip)}"`:''} target="_blank" rel="noopener">${esc(label)}${page?' · p. '+esc(page):''}</a>`
}
const display=(type,v)=>type==='money'?money(v):type==='checkbox'?(v?'Oui':'Non'):type==='date'?date(v):String(type).startsWith('@')?esc(links(type.slice(1)).find(x=>x[0]===v)?.[1]||'—'):esc(v)
function assemblyForm(data,year,input){
 const documents=links('document')
 const refs=data.references?.length||0
 const day=data.date||new Date().toLocaleDateString('sv-SE',{timeZone:'Europe/Paris'})
 return `<div class="ag-form">
  <div class="ag-intro">${icon('assembly')}<div><strong>Assemblée générale · ${esc(year)}</strong>
   <span>Préparez le point à discuter. Le vote aura lieu en assemblée.</span></div></div>
  <div class="ag-pair">${input('title','Sujet')}${field('date','Date de préparation',day,'date',true)}</div>
  ${input('proposal','Question ou proposition à présenter')}
  <details class="ag-options"${data.decision||data.source?' open':''}>
   <summary>${icon('pencil')}Précisions du conseil <small>Facultatif</small></summary>
   ${input('decision','Position du conseil avant le vote')}
   ${input('source','Origine de la demande')}
   <small>Vous pouvez préciser qui a proposé ce point, sans citer de nom. Si vous joignez un document, inutile de le recopier ici.</small>
  </details>
  <details class="ag-options question-sources"${data.document||refs?' open':''}>
   <summary>${icon('document')}Justificatif et pages PDF <small>Facultatif</small></summary>
   ${field('document','Document principal',data.document||'',[['','Aucun justificatif'],...documents])}
   ${!documents.length?'<small>Aucun PDF disponible dans cet exercice. Vous pourrez en ajouter plus tard depuis Documents.</small>':''}
   <div id="refs"></div>
   <button type="button" id="addRef" ${documents.length?'':'disabled'}>${icon('add')}Ajouter une page PDF</button>
  </details>
  <div class="ag-share">${input('share','Partager ce point avec les copropriétaires à la publication')}
   <small>Le texte et la position du conseil seront visibles. Les PDF privés restent privés.</small>
  </div>
 </div>`
}
export function formRecord(kind,id,defaults={}){
 if(!recordEnabled(kind))return notify('Cette fonctionnalité est désactivée.')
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
 const mandate=kind==='meeting'&&enabled('contract')&&data.mandateStart?`<details><summary>Mandat de syndic à vérifier</summary>
   ${input('mandateSupplier')}${input('mandateStart')}${input('mandateEnd')}${input('mandatePages')}
   ${field('omitMandate','Retirer cette piste de la page Contrats',false,'checkbox')}</details>`:''
 const question=kind==='question'?`<div class="question-form">
  <div class="question-privacy"><strong>Conseil syndical · ${esc(year)}</strong>
   <span>Enregistrer cette fiche ne l’envoie pas au syndic.</span></div>
  ${input('title','Sujet')}<div class="question-pair">${input('category')}${input('priority')}</div>
  ${input('finding','Constat et montants')}${input('question','Question à poser')}${input('source')}
  <details${data.hypothesis||data.document||data.page?' open':''}><summary>Précisions et justificatif principal</summary>
   ${input('hypothesis')}${input('method')}${input('document')}${input('page')}</details>
  ${input('share','Partager cette question avec les copropriétaires à la publication')}
 </div>`:''
 const assembly=kind==='assembly'?assemblyForm(data,year,input):''
 const inputs=expense?expenseForm(input,data.category||selectedExpenseCategory()):kind==='action'?actionForm(input,data):asset||question||assembly||defaultInputs()+mandate
 const file=kind==='document'?`<label>PDF · 20 Mio maximum ${row?'(facultatif pour les métadonnées)':''}<input name="file" type="file" accept=".pdf" ${row?'':'required'}></label>
  <small>Relisez toutes les pages avant le dépôt. La détection automatique peut manquer un nom, une adresse ou une signature.</small>
  <div role="status" data-pdf-check></div>`:''
 const hasRefs=kind!=='document'
 const refs=hasRefs&&!expense&&!asset&&!assembly&&kind!=='action'?`<h3>Références précises</h3><div id="refs"></div><button type="button" id="addRef">Ajouter une page PDF</button>`:''
 const persist=async (p,form)=>{
  if(S.id!==year||S.data.view?.exercise.id!==year)throw Error('L’exercice a changé. Rouvrez la fiche dans le bon exercice.')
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
    modal('Modification concurrente',`<h3>Version du serveur</h3><pre>${esc(JSON.stringify(e.current.value,null,2))}</pre><h3>Votre saisie</h3><pre>${esc(JSON.stringify(data,null,2))}</pre>${button('reload','Conserver la version du serveur')}`,async()=>{payload.rev=e.current.rev;return send()},'Appliquer ma saisie')
    return false
   }
  }
  return send()
 }
 const isDoc=kind==='document'
 const proof=question&&data.references?.length?`<details class="question-sources"><summary>Pages PDF associées (${data.references.length})</summary>${refs}</details>`:refs
 modal(confirming?'Confirmer une économie':(row?'Modifier ':'Ajouter ')+(question?'une question':names[kind]),(isDoc?destination(S.data.view):'')+inputs+file+proof,persist,
   isDoc?'Enregistrer en '+year:'Enregistrer')
 if(assembly){
  const fields=$('#dialog form').elements
  fields.title.placeholder='Ex. Éclairage du hall'
  fields.proposal.placeholder='Ex. Faut-il remplacer les luminaires du hall par des LED ?'
  fields.source.placeholder='Ex. Réunion du conseil ou demande d’un copropriétaire'
 }
 if(isDoc&&row&&S.data.view.library?.restricted?.[data.file]){
  const share=$('#dialog [name=share]')
  share.disabled=true
  share.closest('label').insertAdjacentHTML('beforebegin','<p class="intake-alert">Diffusion bloquée pour cette version. Pour retirer des pages, utilisez « Créer une copie collective » dans Détails.</p>')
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
   el.innerHTML=field('refDoc','Document',ref.document,[['','Choisir…'],...links('document')],true)+field('refPage','Page PDF',ref.page||1,'number',true)+'<button type="button">Retirer</button>'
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
 const add=editable?button('form:'+kind,'Ajouter '+names[kind],'add','primary'):''
 const upload=S.data.user.admin&&['budget','expense'].includes(kind)&&editable?button('import:'+kind,'Importer','','button-warm'):''
 const categories=[...new Set(records.map(r=>r.data.category).filter(Boolean))]
 const filters=`<div class="filters"><input type="search" aria-label="Rechercher" placeholder="Rechercher…" data-search="${kind}">${categories.length?`<select aria-label="Poste" data-category="${kind}">${choices([['','Tous les postes'],...categories])}</select>`:''}${upload}${add}</div>`
 return `${extra}${filters}<div class="grid" data-list="${kind}">${records.map(r=>{
  const d=r.data
  const lines=Object.entries(schema).filter(([k])=>k!=='title'&&d[k]!=null).map(([k,[label,type]])=>`<div class="line"><small>${esc(label)}</small><span>${display(type,d[k])}</span></div>`).join('')
  const docs=d.document?`<p>${pdf(d.document,d.page)}</p>`:''
  return `<article data-group="${esc(d.category)}"><div class="row"><h3>${esc(title(d))}</h3>${editable?button('form:'+kind+':'+r.id,'Modifier'):''}</div>${lines}${docs}${tags([r])}${r.changed?`<small>Compte n° ${r.author} · ${date(r.changed)} · rév. ${r.rev}</small>`:''}${S.extraRecord?.(kind,r)||''}</article>`
 }).join('')||empty('Aucun élément pour le moment.')}</div>`
}
export function tags(records){
 const refs=records.flatMap(r=>r.data.references||[])
 if(!refs.length)return ''
 const links=[...new Set(refs.map(x=>pdf(x.document||x.file,x.page,x.document?x.file:null)))].join(' ')
 return refs.length>2?`<details><summary>${refs.length} références PDF</summary><div class="refs">${links}</div></details>`:`<span class="refs">${links}</span>`
}
async function downloadExport(format){
 const year=S.id,editor=S.data.user.edit
 if(!year||year!==S.data.view?.exercise.id)throw Error('Attendez la fin du changement d’exercice.')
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
 target.textContent='Préparation du PDF…'
 try{await downloadExport('annual')}
 finally{target.innerHTML=label;target.disabled=false}
}
function exportMenu(preferred='annual'){
 const edit=S.data.user.edit
 if(S.page==='action'&&edit&&enabled('action')&&preferred!=='full'){
  const year=S.id
  const formats=[['tasksPdf','PDF · Bilan avec graphiques'],['tasksXlsx','Excel · Indicateurs et tâches'],['tasksCsv','CSV · Indicateurs et tâches']]
  modal('Rapport des actions · '+year,`<p>Document interne du Conseil. Le rapport couvre toutes les actions de l’exercice, quels que soient les filtres, hors corbeille.</p>
   ${field('format','Format du rapport','tasksPdf',formats)}<p>Les échéances indiquent les dates prévues. Les pièces jointes et les commentaires restent dans l’application.</p>
   ${button('export:full','Autres exports de l’exercice')}`,async({format})=>{
    if(S.id!==year)throw Error('Rouvrez le rapport dans le bon exercice.')
    await downloadExport(format)
   },'Télécharger')
  return
 }
 if(preferred==='full')preferred='annual'
 const formats=[['annual',edit?'Bilan de l’exercice · PDF interne':'Bilan de l’exercice · PDF publié']]
 if(edit&&S.data.view.hasPublication)formats.push(['annualPublic','Bilan copropriétaires · dernière publication PDF'])
 formats.push(['report','Rapport d’analyse · PDF'])
 if(enabled('meeting')||enabled('review'))formats.push(['minutes','Compte rendu de revue · PDF'])
 formats.push(['summary','Synthèse copropriétaires · PDF publié'],['xlsx','Excel'],['csv','CSV'],['json','JSON'],['zip','Dossier avec PDF · ZIP'])
 modal('Exporter le dossier',field('format','Format',preferred,formats)+`<p>${edit?'Le bilan interne reprend les données actuelles. Les versions copropriétaires utilisent seulement la dernière publication disponible.':'Contenu publié uniquement.'}</p>${button('print','Imprimer la page')}`,({format})=>downloadExport(format),'Télécharger')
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
   if(result.already){modal('Import déjà effectué','Ce fichier a déjà été intégré.');return}
   const {columns,changes,errors,warnings,token}=result
   const inputs=json?'':Object.entries(S.data.schema[kind]).filter(([k])=>!['share','work','document'].includes(k)).map(([k,[label]])=>field(k,label,mapping[k]??k,[['','Ignorer'],...columns])).join('')
   const info=`<p>${changes.length} modification(s) · ${errors.length} erreur(s)</p><p class="warn">${esc([...warnings,...errors].join('\n'))}</p>`
   const diff=json?table(['Champ','Avant','Après','Rév.'],changes.map(x=>[esc(x.field),esc(x.before),esc(x.value),x.rev])):`<pre>${esc(JSON.stringify(changes,null,2))}</pre>`
   const ready=!errors.length&&changes.length>0
   modal('Vérifier l’import',info+(inputs?`<details ${errors.length?'open':''}><summary>Associer les colonnes</summary>${inputs}<button type="button" id="remap">Recalculer l’aperçu</button></details>`:'')+diff+(ready?'<label><input required type="checkbox">J’ai relu toutes les différences et alertes.</label>':''),ready?async()=>{
    await api('import',{...req,token,confirm:true},file);await S.load();notify('Import enregistré.')
   }:null,'Confirmer l’import')
   if($('#remap')){
    $('#remap').onclick=async()=>{try{await preview(Object.fromEntries(new FormData($('#dialog form'))))}catch(e){$('#dialog .warn').textContent=e.message}}
    $('#dialog form').onchange=e=>{if(e.target.matches('select')&&$('#dialog footer .primary'))$('#dialog footer .primary').disabled=true}
   }
  }
  await preview();return false
 }
 if(kind==='expense')return expenseImport(previewFile,files)
 modal(json?'Corriger les réponses et les notes':'Importer des lignes',`<p>${json?'Seules les réponses, notes, cases et statuts seront comparés.':'CSV UTF-8 ou première feuille XLSX · dates AAAA-MM-JJ · 2 000 lignes maximum.'}</p><label>Fichier · 4 Mio maximum<input name="file" type="file" required accept="${json?'.json':'.csv,.xlsx'}"></label>`,({file})=>previewFile(file),'Prévisualiser')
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
  modal('État technique',`<p>${esc(document.documentElement.dataset.appName)} ${esc(t.release)} · PHP ${esc(t.php)} · ${esc(t.driver)} ${esc(t.databaseVersion)} · E-mails ${t.mail?'activés':'désactivés'}</p><p>Schéma ${esc(t.schema.map(s=>s.version).join(', '))}</p><p>${esc(t.backup||'Aucune sauvegarde vérifiée')}</p><h3>Imports actifs</h3>${t.imports.map(x=>`<p>${esc(x.batch)} ${button('undo:'+x.batch,'Annuler cet import','','button-danger')}</p>`).join('')||empty('Aucun import.') }`)
 },
 undo:batch=>modal('Annuler le lot','<p>Les modifications seront inversées si les révisions concordent encore.</p>',async()=>{await api('undo',{batch});await S.load()},'Confirmer')})
 document.addEventListener('input',e=>{
  const kind=e.target.dataset.search||e.target.dataset.category
  if(!kind)return
  const q=$(`[data-search="${kind}"]`).value.toLowerCase(),cat=$(`[data-category="${kind}"]`)?.value
  for(const el of $$(`[data-list="${kind}"] article`))el.hidden=!el.textContent.toLowerCase().includes(q)||!!cat&&cat!==el.dataset.group
 })
}
