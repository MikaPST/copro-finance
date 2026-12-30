import {t as l10n, trHtml} from './i18n.js'
import {state as S,rows,api,esc,icon,button,modal,field,choices,canEdit,enabled,money,date,url,notify} from './ui.js'
import {exerciseCategories,amountInCents,workFields} from './expense-form.js'
import {availableInvoices,proofForm,proofIssue,groupConfirmation,groupAlerts,groupSummary} from './expense-proof.js'
import {detect,key,types,decimal} from './document-analysis.js'
import {matchModels,modelHints,chooseAccount,usedSuggestions,discardSuggestions,learningChoices,learningPanel,collectLearning} from './document-models.js'
import {analyzePdf,reviewType} from './syndic-review.js'
import {isWorkAccount} from './syndic-tables.js'
import {fingerprint,readPdf,previewPage} from './document-reader.js'
import {reviewSlot} from './review-draft.js'
import {privateDetails} from './pdf-mask-hints.js'
import {documentFormats,isPhoto,photoPdf} from './receipt-image.js'
import {reviewRows,setupRows} from './statement-review.js'
import {reviewCopy,sensitivePages,pageAlerts,checkCopyAlerts,sameInk,pageMap,readingProgress} from './collective-review.js'
import {prepareRedactions,redactionSummary,redactionModels,compareRedactions,recognized} from './redaction-memory.js'
import {pdfViewer,mountPdfViewer} from './pdf-viewer.js'
import {changedProof,checkSelection,forecast,pending,reviewCard,reportComparison,ledgerOverlap,samePrintedCode} from './document-recap.js'
import {importGuide,destination,alreadyStarted,unlinkedDocuments} from './import-guide.js'
import {mountIndicatorReport} from './import-indicators.js'
import {votable} from './dashboard-model.js'
import {intakePeriod,periodPanel,canRedirect} from './intake-period.js'
import {otherDecisions,decisionNotice} from './document-checks.js'

const limit=20*1024*1024
const dialog=()=>document.querySelector('#dialog')
const q=selector=>dialog().querySelector(selector)
const pick=(id,text,options,value)=>field(id,text,value,options,true)
const input=(id,text,value='',type='text',required=true)=>field(id,text,value,type,required)
const custom=(attr,label,cls='')=>`<button type="button" class="${cls}" ${attr}>${label}</button>`
const control=(fn,label,cls='')=>custom('data-intake="'+fn+'"',label,cls)
const pageField=(page,max)=>`<label>${trHtml("Page PDF *")}<input name="page" type="number" min="1" max="${max}" required value="${esc(page??1)}"></label>`
const selectPost=value=>`<label>${trHtml("Catégorie *")}<input name="category" list="intake-posts" required placeholder="${trHtml("Choisir ou saisir un poste")}" value="${esc(value)}"></label>`
const financeRows=()=>rows('expense').map(r=>r.data)
const moduleActive=t=>t==='quote'?enabled('work'):t==='contract'?enabled('contract'):true
const permittedType=(item,t)=>Object.hasOwn(types,t)&&moduleActive(t)&&(t==='document'||!item.period?.blocked&&!item.analysis?.workComparison)
const messages={
 expense:l10n("Analyse de la facture ou de l’avoir · fournisseur, date et montant TTC"),
 statement:l10n("Analyse des écritures · factures, avoirs et ventilation des charges"),
 budget:l10n("Analyse des chiffres du budget · version et montants par poste"),
 quote:l10n("Analyse du devis · prestataire, chantier et montant TTC"),
 meeting:l10n("Lecture du compte rendu · date, décisions et actions à suivre"),
 contract:l10n("Recherche des dates et du prestataire du contrat"),
 report:l10n("Lecture du rapport du Conseil · période, dépenses et budget"),
 document:l10n("Recherche des informations utiles au classement")
}
const pauseForDisplay=()=>new Promise(resolve=>document.hidden?setTimeout(resolve,0):requestAnimationFrame(()=>setTimeout(resolve,0)))
const newWork=()=>[['',l10n("Nouveau chantier à étudier")],...rows('work').map(r=>[r.id,r.data.title])]
const pdfUrl=ref=>url('pdf',{file:ref.id,version:ref.file})

export function importArea(){
 if(!canEdit())return ''
 return `<section class="intake-drop" data-drop>
  <div class="intake-icon">${icon('document')}</div>
  <div><h2>${trHtml("Déposer et analyser pour")} ${esc(S.id)}</h2><p>${trHtml("Glissez les pièces collectives ici. Gardez les documents individuels à part.")}</p>
  <small>${trHtml("PDF, JPG ou PNG · 20 Mio par fichier")}</small></div>
  <div class="intake-choices">${button('intake',l10n("Choisir les fichiers"),'add','button-confirm')}
  ${S.data.years.length>1?button('reusePdf',l10n("Depuis un autre exercice"),'document'):''}</div>
 </section>`
}
export function mountDrop(root){
 const drop=root.querySelector('[data-drop]')
 if(drop)bindFileDrop(drop,analyzeFiles)
}
export function bindFileDrop(drop,receive){
 drop.ondragenter=drop.ondragover=e=>{
  if(!e.dataTransfer?.types.includes('Files'))return
  e.preventDefault()
  e.dataTransfer.dropEffect='copy'
  drop.classList.add('receiving')
 }
 drop.ondragleave=e=>{
  if(!drop.contains(e.relatedTarget))drop.classList.remove('receiving')
 }
 drop.ondrop=e=>{
  drop.classList.remove('receiving')
  if(!e.dataTransfer?.files.length)return
  e.preventDefault()
  e.stopPropagation()
  receive([...e.dataTransfer.files])
 }
}
export function chooseFiles(){
 if(!canEdit())return
 const year=S.id
 const picker=document.createElement('input')
 picker.type='file';picker.accept=documentFormats;picker.multiple=true
 picker.onchange=()=>{
  if(year!==S.id)return notify(l10n("L’exercice a changé. Sélectionnez à nouveau vos documents."))
  if(picker.files.length)analyzeFiles([...picker.files])
 }
 picker.click()
}
export function reusePdf(){
 if(!canEdit()||S.locked)return
 const view=S.data.view,e=view.exercise
 const periods=S.data.years.filter(other=>other.id!==e.id).map(other=>[other.id,other.id])
 const controller=new AbortController()
 const catalog=async year=>(await api('documentCatalog',null,null,{exercise:year})).documents
 const current=()=>!controller.signal.aborted&&canEdit()&&S.id===e.id&&S.data.view===view&&dialog().open
 let selected=[],generation=0
 modal(l10n("Réutiliser un PDF collectif"),destination(view)+
  `<p>${trHtml("Choisissez le PDF d’origine. Seul ce fichier sera relu pour")} ${esc(e.id)}${trHtml(". Les écritures et les validations de l’autre exercice resteront dans leur dossier.")}</p>
   <div class="intake-origin">${pick('fromYear',l10n("Exercice d’origine"),[['',l10n("Choisir un exercice")],...periods],'')}
   ${pick('fromPdf',l10n("Document collectif"),[['',l10n("Choisir d’abord l’exercice")]],'')}
   <div role="status" data-catalog></div></div>`,async data=>{
   const doc=selected.find(r=>r.id===data.fromPdf)
   if(!doc||!current())throw Error(l10n("Choisissez une pièce disponible."))
   const version=generation
   const list=await catalog(data.fromYear)
   if(!list.some(r=>r.id===doc.id&&r.file===doc.file))throw Error(l10n("Cette version a changé. Rouvrez la sélection."))
   const file=await storedPdf({id:doc.id,data:doc},controller.signal,data.fromYear)
   if(!current()||version!==generation||q('[name=fromPdf]').value!==doc.id)return false
   await analyzeFiles([file])
   return false
  },(l10n("Analyser pour")+" ")+e.id)
 dialog().addEventListener('close',()=>controller.abort(),{once:true})
 const from=q('[name=fromYear]'),pdf=q('[name=fromPdf]'),message=q('[data-catalog]'),submit=q('footer .primary')
 pdf.disabled=submit.disabled=true
 from.onchange=async()=>{
  const id=++generation
  selected=[];pdf.disabled=submit.disabled=true
  pdf.innerHTML=choices([['',l10n("Sélectionner un PDF")]])
  message.textContent=from.value?l10n("Lecture de la bibliothèque…"):''
  if(!from.value)return
  try{
   const list=await catalog(from.value)
   if(!current()||id!==generation)return
   selected=list
   pdf.innerHTML=choices([['',l10n("Sélectionner un PDF")],...list.map(d=>[d.id,d.title])])
   pdf.disabled=!list.length
   message.textContent=list.length?'':l10n("Aucun PDF disponible dans cet exercice.")
  }catch{if(id===generation)message.textContent=l10n("Impossible de charger la bibliothèque.")}
 }
 pdf.onchange=()=>{
  const doc=selected.find(d=>d.id===pdf.value)
  submit.disabled=!doc
  message.innerHTML=doc?`<a href="${esc(url('pdf',{exercise:from.value,file:doc.id,version:doc.file}))}" target="_blank" rel="noopener">${trHtml("Ouvrir le PDF d’origine ·")} ${esc(from.value)} ↗</a>`:''
 }
}
export async function analyzeExisting(id){
 if(!canEdit())return
 const item=rows('document').find(r=>r.id===id)
 if(!item)return
 const view=S.data.view
 if(view.library?.restricted?.[item.data.file])return notify(l10n("Cette version est signalée. Préparez une copie collective depuis Documents."))
 const file=await storedPdf(item)
 if(view===S.data.view&&canEdit())analyzeFiles([file],item)
}
export async function storedPdf(item,signal,exercise=S.id){
 const res=await fetch(url('pdf',{exercise,file:item.id,version:item.data.file}),{cache:'no-store',credentials:'same-origin',redirect:'error',signal})
 if(!res.ok)throw Error(l10n("Document indisponible."))
 const blob=await res.blob()
 if(blob.size>limit)throw Error(l10n("PDF supérieur à 20 Mio."))
 const file=new File([blob],item.data.title+'.pdf',{type:'application/pdf'})
 file.originalPages=item.data.originalPages
 file.originalCount=item.data.originalCount
 return file
}

// Une vérification hors import a sa propre barre. Les pièces complémentaires
// relues à la fin d'un import partagent les derniers points de la barre globale.
export async function readWithProgress(file,status,signal,selection=null){
 signal.throwIfAborted()
 const main=status.closest('.intake-running')
 const bar=main?.querySelector('[data-progress]')||document.createElement('progress')
 const rate=main?.querySelector('[data-rate]')
 if(main){
  main.querySelector('[data-item]').textContent=l10n("Pièce associée")
  main.querySelector('[data-filename]').textContent=file.name
 }else{
  bar.value=0
  bar.className='intake-read-bar'
  bar.setAttribute('aria-label',l10n("Progression de la lecture du PDF"))
  status.after(bar)
 }
 const start=main?bar.value/bar.max:0
 const span=main?(1-start)/2:1
 try{
  return await readPdf(file,(label,f,n,count)=>{
   if(!signal.aborted)readingProgress(bar,rate,status,label,start+f*span,n,count)
  },signal,selection)
 }finally{if(!main)bar.remove()}
}

// Le classement manuel ne doit pas permettre d’envoyer la version signalée
// par le lecteur, ni d'en autoriser la diffusion par simple modification.
export async function checkManualPdf(upload,doc,form){
 const owner=dialog(),view=S.data.view,year=S.id
 const controller=new AbortController(),{signal}=controller
 const cancel=()=>controller.abort()
 const status=form.querySelector('[data-pdf-check]')
 const current=()=>owner.open&&form.isConnected&&!signal.aborted&&canEdit()&&S.id===year&&view===S.data.view
 let pdf
 owner.addEventListener('close',cancel,{once:true})
 try{
  status.textContent=l10n("Vérification du PDF sur cet appareil…")
  const file=upload||await storedPdf(doc,signal,year)
  if(file.size>limit)throw Error(l10n("Choisissez un PDF de 20 Mio maximum."))
  pdf=await readWithProgress(file,status,signal)
  if(!current())throw Error(l10n("Rouvrez le bon exercice."))
  const pages=sensitivePages(pdf)
  const result=analyzePdf(pdf,file.name,view.exercise,exerciseCategories(),financeRows())
  if(pages.length||result.confidential||result.addressed){
   throw Error(l10n("Informations personnelles possibles")+(pages.length?' · p. '+pages.join(', '):'')+'. '+
    (upload?l10n("Utilisez « Déposer et analyser » pour écarter ce PDF, retirer des pages ou masquer des zones dans une copie collective."):
     l10n("Dans Détails, bloquez la diffusion de cette version avant de préparer une copie collective.")))
  }
 }catch(err){
  if(['PasswordException','InvalidPDFException'].includes(err.name))throw Error(l10n("Le PDF ne peut pas être contrôlé. Vérifiez le fichier et sa protection."))
  throw err
 }finally{
  status.textContent=''
  owner.removeEventListener('close',cancel)
  pdf?.close()
  controller.abort()
 }
}

// Une version déjà enregistrée doit d'abord être retirée de la diffusion.
// La copie ne crée aucune seconde écriture et ne remplace jamais une publication.
export async function copyStored(id,expectedSlot=null){
 const view=S.data.view,year=S.id,doc=rows('document').find(r=>r.id===id)
 if(!doc||!canEdit()||view.exercise.state!=='Brouillon'||!view.library?.restricted?.[doc.data.file])return
 const controller=new AbortController(),{signal}=controller
 const current=()=>!signal.aborted&&canEdit()&&!S.locked&&view===S.data.view&&year===S.id
 const cited=new Set()
 for(const d of [...Object.values(view.records).flatMap(rs=>rs.map(r=>r.data)),...view.initial.items,...Object.values(view.initial.evidence||{})]){
  for(const ref of d.references||[])if(ref.document===id&&(!ref.file||ref.file===doc.data.file)&&ref.page)cited.add(ref.page)
  if(d.document===id&&d.page)cited.add(d.page)
 }
 modal(l10n("Vérifier la version interne"),`<p>${esc(doc.data.title)}</p><p data-copy-load role="status">${trHtml("Ouverture du PDF…")}</p>${button('close',l10n("Annuler"))}`)
 dialog().addEventListener('close',()=>controller.abort(),{once:true})
 let pdf
 try{
  const file=await storedPdf(doc,signal),hash=await fingerprint(file)
  if(expectedSlot&&await reviewSlot(hash,doc.data.file)!==expectedSlot)throw Error(l10n("La version du PDF a changé. Rouvrez ce document depuis la bibliothèque."))
  pdf=await readWithProgress(file,q('[data-copy-load]'),signal)
  if(!current())return
  const alerts=await prepareRedactions(pdf,pageAlerts(pdf)),draft={}
  if(!current())return
  const ctx={files:[file],batch:[],seen:new Set(),year,user:S.data.user.id,abort:controller}
  const open=()=>reviewCopy({file,hash,source:doc.data.file,year,alerts,draft,existing:true,required:[...cited],onBack:()=>dialog().close(),
   onReady:async(copyFile,copy,token,report,exceptions,redactionRules)=>{
    if(!current())throw Error(l10n("Rouvrez le bon exercice."))
    copyFile.originalPages=copy.kept.map(n=>file.originalPages?.[n-1]??n)
    const result=await inspect({...ctx,seen:new Set()},copyFile,0,null,token,report)
    token.throwIfAborted()
    if(!current())throw Error(l10n("L’exercice a changé."))
    const pending=checkCopyAlerts(result,copy,exceptions,redactionRules,draft.flagged)
    if(pending.size)return pending
    if(result.skipped||!result.analysis||result.count!==copy.kept.length)throw Error(result.status||l10n("Vérifiez la copie."))
    report(l10n("Copie analysée"),1)
    const links=[...cited].sort((a,b)=>a-b).map(n=>`p. ${n} → p. ${copy.kept.indexOf(n)+1}`)
    const title=(l10n("Copie collective ·")+" ")+doc.data.category+' · '+year
    modal(l10n("Vérifier le remplacement"),destination(view)+
     `<p>${copy.kept.length} ${trHtml("page")}${copy.kept.length>1?'s':''} ${trHtml("sur")} ${copy.count} ${trHtml("· Copie → version précédente ·")} ${pageMap(copy.kept)}</p>
      ${maskSummary(copyFile)}
      ${redactionSummary(redactionRules)}
      ${uncertainPages(result)}
      ${exceptions.size?`<p>${trHtml("Alertes vérifiées et pages conservées · p.")} ${[...exceptions.keys()].join(', ')}</p>`:''}
      <p>${links.length?(l10n("Justificatifs à mettre à jour ·")+" ")+links.join(', '):l10n("Aucune page citée à déplacer.")}</p>
      <p>${result.partial&&!result.incomplete.length?(l10n("Lecture partielle. Vérifiez visuellement les pages et les montants.")+" "):''}${trHtml("La copie restera interne. L’ancienne version restera réservée au Conseil. Aucun montant ne sera ajouté. Les textes saisis manuellement restent à relire.")}</p>
      ${input('title',l10n("Nom de la copie"),title)}
      ${field('confirmed',l10n("Je confirme le remplacement de cette version et la correspondance des justificatifs."),false,'checkbox',true)}
      ${result.probe.others.length?field('reuse',l10n("Je confirme la réutilisation de la copie déjà présente dans un autre exercice."),false,'checkbox',true):''}
      ${control('back-copy',l10n("Revoir les pages"))}`,async data=>{
       if(!current()||!data.confirmed)throw Error(l10n("Vérifiez la version et l’exercice."))
       try{
        await api('documentApply',{type:'document',items:[],title:data.title,copy,pages:result.count,hash:result.hash,
         ...(redactionRules.length?{redactionRules}:{}),
         replace:{id,file:doc.data.file,rev:doc.rev,hash,confirmed:true},reuse:!!data.reuse,confirm:true,destination:year,rev:view.exercise.rev},copyFile)
       }catch(error){
        if(!error.staleRedaction||!current())throw error
        resetCorrections(draft,copy,redactionRules,cited)
        draft.notice=error.message
        open()
        return false
       }
       await draft.journal?.forget()
       await S.load()
       notify(l10n("Copie enregistrée. Les justificatifs ont été actualisés sans modifier les montants."))
      },l10n("Enregistrer la copie interne"))
    q('[data-intake=back-copy]').onclick=open
   }})
  open()
 }catch(err){
  if(current())q('[data-copy-load]').textContent=err.message
 }finally{pdf?.close()}
}

function progress(ctx,i,label,fraction=0,page=0,count=0){
 if(ctx.abort.signal.aborted||!q('[data-progress]'))return
 readingProgress(q('[data-progress]'),q('[data-rate]'),q('[data-step]'),label,.96*(i+fraction)/ctx.files.length,page,count)
 const phase=fraction<.1?0:fraction<.84?1:fraction<.97?2:3
 q('[data-phases]').querySelectorAll('li').forEach((el,k)=>{
  el.className=k<phase?'past':k===phase?'current':''
  if(k===phase)el.setAttribute('aria-current','step')
  else el.removeAttribute('aria-current')
 })
 const name=ctx.files[i].name,index=`PDF ${i+1} ${l10n("sur")} ${ctx.files.length}`
 if(q('[data-filename]').textContent!==name)q('[data-filename]').textContent=name
 if(q('[data-item]').textContent!==index)q('[data-item]').textContent=index
}
async function inspect(ctx,file,i,existing,signal=ctx.abort.signal,report=null){
 const show=report||((...args)=>progress(ctx,i,...args))
 if(!file.size||file.size>limit)throw Error(l10n("Fichier vide ou supérieur à 20 Mio."))
 if(!file.name.toLowerCase().endsWith('.pdf')||await file.slice(0,5).text()!=='%PDF-')throw Error(l10n("Format non reconnu. Choisissez un PDF ou une photo JPG ou PNG."))
 const hash=await fingerprint(file)
 signal.throwIfAborted()
 show(l10n("Recherche de doublons dans la sélection et dans la bibliothèque"),.04)
 if(ctx.seen.has(hash))return {status:'Doublon dans la sélection',skipped:true}
 if(ctx.year!==S.id||ctx.user!==S.data.user.id)throw Error(l10n("Exercice ou session modifié."))
 const probe=await api('documentProbe',{hash})
 signal.throwIfAborted()
 if(probe.inTrash)return {status:'Ce PDF est dans la corbeille de cet exercice. Restaurez-le depuis Documents.',skipped:true}
 if(existing&&(!probe.duplicate?.current||probe.duplicate.id!==existing.id||probe.duplicate.file!==existing.data.file))
  throw Error(l10n("La version du PDF a changé. Relancez la vérification."))
 if(probe.duplicate&&!existing)return {status:(l10n("Déjà présent ·")+" ")+probe.duplicate.title,skipped:true,duplicate:probe.duplicate}
 ctx.seen.add(hash)
 show(l10n("Ouverture et lecture du PDF"),.1)
 const pdf=await readPdf(file,(label,f,n,count)=>show(label,.1+f*.73,n,count),signal)
 try{
  show(l10n("Identification du type de document"),.84)
  await pauseForDisplay()
  signal.throwIfAborted()
  const type=pdf.bundle?(pdf.bundle==='minutes'?'meeting':pdf.bundle==='report'?'report':'document'):detect(pdf.pages.join('\n'))
  show(messages[type],.89)
  await pauseForDisplay()
  signal.throwIfAborted()
  const analysis=analyzePdf(pdf,file.name,S.data.view.exercise,exerciseCategories(),financeRows())
  if(analysis.type==='meeting'&&!analysis.confidential&&!pdf.selection){
   analysis.related=otherDecisions(pdf,file.name,S.data.view.exercise,S.data.years)
  }
  const alerts=await prepareRedactions(pdf,pageAlerts(pdf,analysis.addressed))
  if(alerts.size&&!file.maskedPages&&!existing&&!ctx.recovering&&!analysis.confidential){
   await compareRedactions({file,alerts,signal,models:redactionModels(S.data.documentModels),
    progress:(page,fraction)=>show(l10n("Comparaison avec les corrections du Conseil"),.90+.06*fraction,page,pdf.count)})
  }
  signal.throwIfAborted()
  // Un simple indice de coordonnées ne change pas le classement interne
  // d'un rapport. Pour une copie collective, la relecture traite chaque indice.
  const risks=[...alerts.keys()].filter(n=>!alerts.get(n).advisory||file.maskedPages)
  if(analysis.confidential){
   // Un nom dans le titre du fichier peut suffire à isoler une facture.
   // Proposer uniquement la copie si son contenu seul est collectif.
   const canMask=pdf.count===1&&analysis.namedInvoice&&!analysis.call&&privateDetails(alerts.get(1))
   if(canMask&&!existing)return {status:'Facture à vérifier. Masquez le destinataire et son adresse dans une copie collective.',skipped:true,confidential:true,canMask,alerts,risks,count:pdf.count,hash,probe}
   const reason=analysis.call?(l10n("Appel de fonds ou quote-part personnelle détectée. Aucune dépense à créer.")+" "):''
   return {status:reason+(l10n("Pièce potentiellement individuelle.")+" ")+(existing?l10n("Vérifiez ce PDF déjà classé et retirez-le de la bibliothèque collective si nécessaire."):l10n("À conserver hors de la bibliothèque collective.")),skipped:true,confidential:true,alerts,risks,count:pdf.count,hash,probe}
  }
  if(ctx.proofTarget&&analysis.workComparison)return {status:'Ce comparatif récapitule des travaux. Sélectionnez la facture correspondant au ticket.',skipped:true}
  const period=ctx.proofTarget?null:intakePeriod(pdf,analysis,S.data.view.exercise,S.data.years)
  if(ctx.recovering&&existing&&analysis.proposals?.length){
   return {type:'document',analysis,hash,skipped:true,support:true,status:'Rapport déjà classé · vérification avec le budget révisé'}
  }
  if(ctx.recovering&&analysis.type==='document'&&analysis.blocked){
   const note=period?.blocked?period.title+'. '+period.detail:analysis.note
   return {status:note+(" "+l10n("Aucun ajout.")),skipped:true}
  }
  show(l10n("Préparation des informations à vérifier"),.97)
  await pauseForDisplay()
  const partial=pdf.partial||!pdf.pages.join('').trim()
  const copy=!existing&&file.originalCount?{count:file.originalCount,kept:file.originalPages,reviewed:true}:undefined
  const model=risks.length||partial||ctx.recovering||ctx.proofTarget||period?.blocked?null:await matchModels(pdf,analysis)
  if(model?.kind?.rule&&!moduleActive(model.kind.rule.type))delete model.kind
  const suggestion=reviewType(analysis,S.data.view.exercise)
  const choice=permittedType({period,analysis},suggestion)?suggestion:'document'
  return {hash,probe,analysis,model,period,partial,incomplete:pdf.incomplete,alerts,risks,count:pdf.count,scans:pdf.scans,type:choice,copy,
   status:analysis.workComparison?l10n("Comparatif de travaux · justificatif"):partial?l10n("Lecture partielle · à compléter"):analysis.council?l10n("Rapport du Conseil"):types[choice]}
 }finally{pdf.close()}
}

export async function analyzeFiles(files,existing=null,recovering=false,proofTarget=null,resumeSlot=null){
 if(!canEdit()||S.locked)return notify(l10n("Terminez les enregistrements en cours."))
 if(!S.id||S.id!==S.data.view?.exercise.id)return notify(l10n("Attendez la fin du changement d’exercice."))
 if(proofTarget&&files.length!==1)return notify(l10n("Choisissez une seule facture pour ce ticket."))
 const ctx={files,recovering,proofTarget,year:S.id,user:S.data.user.id,seen:new Set(),batch:[],abort:new AbortController(),before:S.data.view}
 modal(l10n("Analyse des documents"),`<div class="intake-progress">
  ${destination(S.data.view)}
  <div class="intake-running">
   <div class="intake-file">${icon('contract')}<div><b data-item></b><p data-filename></p></div><strong data-rate>0 %</strong></div>
   <progress data-progress max="100" value="0" aria-label="${trHtml("Progression de l’analyse")}"></progress>
   <div role="status" data-step>${trHtml("Vérification des fichiers")}</div>
  </div>
  <ol data-phases><li>${trHtml("Doublons")}</li><li>${trHtml("Lecture")}</li><li>${trHtml("Analyse")}</li><li>${trHtml("Préparation")}</li></ol>
  <div data-results></div>
  <div class="intake-wait"><small>${trHtml("Gardez cet onglet ouvert. Vous pourrez vérifier chaque PDF avant l’enregistrement.")}</small>${button('close',l10n("Annuler l’analyse"))}</div></div>`)
 dialog().addEventListener('close',()=>{ctx.abort.abort();ctx.preview?.abort()},{once:true})
 dialog().querySelector('form').onsubmit=e=>e.preventDefault()
 for(const [i,input] of files.entries()){
  if(ctx.abort.signal.aborted||!q('[data-progress]'))return
  progress(ctx,i,l10n("Récupération des informations du fichier"))
  let result,file=input,local=existing
  const source=recovering?input.source:null
  try{
   if(source){
    if(ctx.before!==S.data.view||ctx.year!==S.id||ctx.user!==S.data.user.id||!canEdit())throw Error(l10n("Exercice ou session modifié."))
    const doc={id:source.id,data:source}
    if(source.year===ctx.year)local=doc
    file=await storedPdf(doc,ctx.abort.signal,source.year)
   }
   if(!source&&!local&&isPhoto(file)){
    progress(ctx,i,l10n("Préparation de la photo en PDF sur cet appareil"))
    file=await photoPdf(file,ctx.abort.signal)
   }
   result=await inspect(ctx,file,i,local)
   // Un dépôt déjà classé et libre peut être relu, sans déposer une seconde copie.
   if(proofTarget&&result.duplicate?.current&&!local){
    const doc=availableInvoices().find(r=>r.id===result.duplicate.id&&r.data.file===result.duplicate.file)
    if(doc){
     local=doc
     file=await storedPdf(doc,ctx.abort.signal,ctx.year)
     result=await inspect(ctx,file,i,local)
    }
   }
  }catch(err){
   const msg=err.name==='PasswordException'?l10n("PDF protégé par mot de passe"):err.name==='InvalidPDFException'?'PDF illisible':err.message||l10n("Lecture impossible")
   result={skipped:true,failed:true,status:msg}
  }
  if(ctx.abort.signal.aborted||!q('[data-progress]'))return
  ctx.batch.push({...result,file,existing:local,origin:source?.year})
  progress(ctx,i,result.status,1)
  q('[data-results]').innerHTML=summary(ctx)
 }
 if(!ctx.abort.signal.aborted)await findStoredBudget(ctx)
 if(!ctx.abort.signal.aborted)await findStoredDecisions(ctx)
 if(ctx.abort.signal.aborted||!q('[data-progress]'))return
 readingProgress(q('[data-progress]'),q('[data-rate]'),q('[data-step]'),l10n("Analyse terminée"),1)
 await pauseForDisplay()
 if(!ctx.abort.signal.aborted){
  for(const entry of ctx.batch)matchDecision(ctx,entry)
  if(ctx.previousBudget){
   const entry=ctx.previousBudget
   matchDecision(ctx,entry)
   if(entry.vote&&!entry.vote.pv.stored)entry.vote.pv.relatedBudget=entry
  }
  if(resumeSlot){
   const first=ctx.batch[0]
   if(ctx.year!==S.id||ctx.user!==S.data.user.id||!canEdit()||S.locked)return dialog().close()
   // Repasser par les contrôles du dépôt normal, y compris les alertes et
   // les doublons. Ne jamais ouvrir un nouveau brouillon à la place du bon.
   if(first?.hash===resumeSlot&&(first.analysis||first.confidential&&(first.count>1||first.canMask))){
    if(first.probe?.hasReview)return prepareCopy(ctx,first,()=>reviewNext(ctx))
    dialog().close()
    document.querySelector('[data-review-list]')?.dispatchEvent(new Event('reviews-changed'))
    return notify(l10n("Cette relecture n’est plus disponible. Vérifiez la liste des importations."))
   }
  }
  reviewNext(ctx)
 }
}

// Une réunion déjà enregistrée peut désigner le PV à relire. Seul le PDF de la
// version citée peut fournir une décision, jamais les notes éditables de la réunion.
async function findStoredDecisions(ctx){
 const budgets=[...ctx.batch,ctx.previousBudget].filter(x=>x?.type==='budget'&&x.analysis.controlled)
 if(!budgets.length)return
 const docs=new Map(rows('document').filter(d=>d.data.category==='Réunion').map(d=>[d.id,d]))
 const candidates=new Map()
 for(const {data} of rows('meeting')){
  for(const ref of data.references||[]){
   const doc=docs.get(ref.document)
   if(!doc||!ref.file||doc.data.file!==ref.file||ctx.batch.some(x=>x.existing?.id===doc.id))continue
   const indexed=budgets.some(b=>data.minutes?.includes(`Budget ${ctx.year} · ${decimal(b.analysis.printedTotal)} € · p. `))
   if(indexed||/^proc[eè]s[- ]verbal|^pv\b/i.test(doc.data.title))candidates.set(doc.id,doc)
  }
 }
 ctx.storedMinutes=[]
 const signal=ctx.abort.signal
 for(const doc of candidates.values()){
  if(signal.aborted||S.id!==ctx.year||ctx.user!==S.data.user.id||!canEdit())return
  q('[data-step]').textContent=l10n("Vérification du vote dans un procès-verbal déjà déposé")
  let pdf
  try{
   const file=await storedPdf(doc,signal)
   const hash=await fingerprint(file)
   pdf=await readWithProgress(file,q('[data-step]'),signal)
   if(pdf.bundle!=='minutes')continue
   const analysis=analyzePdf(pdf,file.name,S.data.view.exercise,[],[])
   if(!analysis.confidential&&analysis.decisions?.length){
    ctx.storedMinutes.push({type:'meeting',file,hash,analysis,stored:{id:doc.id,file:doc.data.file}})
   }
  }catch{
   if(signal.aborted)return
   for(const b of budgets)b.voteWarning=l10n("Un procès-verbal déjà déposé n’a pas pu être relu. Vérifiez la décision avant de poursuivre.")
  }finally{pdf?.close()}
 }
 if(ctx.previousBudget||!budgets.some(b=>b.analysis.version==='Révisé'||b.analysis.comparative)||S.data.view.totals.budgets[3]!=null)return
 ctx.storedReports=[]
 for(const doc of rows('document')){
  if(!reportCandidate(doc)||ctx.batch.some(x=>x.existing?.id===doc.id))continue
  if(signal.aborted||S.id!==ctx.year||ctx.user!==S.data.user.id||!canEdit())return
  q('[data-step]').textContent=l10n("Recherche de la proposition dans le rapport déjà classé")
  let pdf
  try{
   const file=await storedPdf(doc,signal)
   pdf=await readWithProgress(file,q('[data-step]'),signal)
   if(pdf.bundle!=='report')continue
   const analysis=analyzePdf(pdf,file.name,S.data.view.exercise,[],[])
   if(!analysis.confidential&&analysis.proposals?.length)
    ctx.storedReports.push({type:'document',file,hash:await fingerprint(file),analysis,existing:doc,support:true})
  }catch{
   if(signal.aborted)return
   for(const b of budgets)if(b.analysis.version==='Révisé')b.voteWarning=l10n("Le rapport déjà déposé reste à vérifier. La proposition ne peut pas être confirmée.")
  }finally{pdf?.close()}
 }
}

const reportCandidate=doc=>doc.data.category==='Autre document'&&/\brapport.*conseil/i.test(doc.data.title)
function matchDecision(ctx,entry){
 const a=entry.analysis
 if(!a?.controlled||a.type!=='budget'||entry.period?.blocked)return
 const candidates=[...ctx.batch,...(ctx.storedMinutes||[])].filter(pv=>!pv.skipped&&!pv.risks?.length&&pv.type==='meeting').flatMap(pv=>(pv.analysis?.decisions||[])
  .filter(v=>v.amount===a.printedTotal).map(v=>({pv,...v})))
 // Le comparatif ne distingue pas un montant de départ d’une révision. Seule
 // une décision unique de la même période peut suggérer le reclassement.
 if(a.comparative&&candidates.length===1&&!dateWarning(candidates[0],S.data.view.exercise)){
  if(!entry.storedBudget)a.version=candidates[0].revision?'Révisé':'Initial'
  else if(candidates[0].revision&&a.version==='Initial'){
   entry.storedBudget.reclassifyInitial=true
   a.version='Révisé'
  }
 }
 const votes=candidates.filter(v=>v.revision===(a.version==='Révisé'))
 if(votes.length>1)entry.voteWarning=l10n("Plusieurs décisions correspondent au montant. Vérifiez le PV et la version du budget.")
 if(votes.length!==1)return
 const vote=votes[0]
 if(a.version==='Proposé'&&dateWarning(vote,S.data.view.exercise)){
  entry.voteWarning=(l10n("Le projet reste une proposition.")+" ")+dateWarning(vote,S.data.view.exercise)
  return
 }
 if(a.version==='Révisé'&&!ctx.previousBudget&&S.data.view.totals.budgets[3]==null){
  const proposals=[...ctx.batch,...(ctx.storedReports||[])].filter(doc=>doc.type==='document'&&!doc.risks?.length&&(!doc.skipped||doc.support))
   .flatMap(doc=>(doc.analysis?.proposals||[]).filter(p=>p.amount===vote.amount).map(p=>({doc,page:p.page})))
  if(proposals.length===1)entry.proposal=proposals[0]
  if(proposals.length>1)entry.voteWarning=l10n("Plusieurs propositions concordent. Vérifiez le rapport du Conseil avant de retenir une proposition.")
 }
 if(vote.pv.analysis.date)a.date=vote.pv.analysis.date
 if(a.version==='Proposé'&&!entry.storedBudget)a.version='Voté'
 entry.vote={...vote,version:a.version}
}

function voteCandidate(needsMinutes=true){
 const {exercise:e,totals:t}=S.data.view
 const reportOnly=needsMinutes&&t.evidence?.revisionVote&&t.budgets[3]==null&&rows('document').some(reportCandidate)
 const target=reportOnly?{version:'Révisé',amount:t.budgets[2],index:2}:votable(t)
 if(!canEdit()||e.state!=='Brouillon'||!target)return
 const series=rows('budget').filter(r=>r.data.version===target.version)
 if(!series.length||(needsMinutes&&!reportOnly&&!rows('meeting').some(r=>r.data.minutes?.includes(`Budget ${e.id} · ${decimal(target.amount)} € · p. `))))return
 const docs=rows('document').filter(doc=>doc.data.category==='Budget'&&series.every(row=>
  row.data.references?.some(ref=>ref.document===doc.id&&ref.file===doc.data.file)))
 if(docs.length===1)return {doc:docs[0],series,target,reportOnly}
}

function dateWarning(v,e){
 if(v.start===e.start&&v.end===e.end)return ''
 return `${l10n("Périodes différentes. Le PV indique du")} ${date(v.start)} ${l10n("au")} ${date(v.end)}${l10n(". L’exercice va du")} ${date(e.start)} ${l10n("au")} ${date(e.end)}${l10n(". Vérifiez le périmètre avant de confirmer. En cas de doute, laissez le vote en attente.")}`
}
const voteProof=(v,checked)=>({confirmed:true,amount:v.amount,hash:v.pv.hash,page:v.page,decisionPage:v.decisionPage,
 version:v.version,start:v.start,end:v.end,periodChecked:!!checked})
async function verifiedBudget({doc,series,target},view,signal){
 const file=await storedPdf(doc,signal)
 const hash=await fingerprint(file)
 const pdf=await readWithProgress(file,q('[data-step]'),signal)
 try{
  const a=analyzePdf(pdf,file.name,view.exercise,exerciseCategories(),[])
  if(a.comparative&&['Initial','Révisé'].includes(target.version))a.version=target.version
  if(a.type!=='budget'||a.confidential||!a.controlled||a.version!==target.version||
     a.printedTotal!==target.amount)throw Error(l10n("La version ou le total du PDF ne correspond pas au budget enregistré."))
  const amounts=Object.fromEntries(a.drafts.budget.map(d=>[d.category,amountInCents(d.amount)]))
  if(Object.keys(amounts).length!==series.length||a.drafts.budget.length!==series.length||series.some(r=>amounts[r.data.category]!==r.data.amount))
   throw Error(l10n("Les postes enregistrés diffèrent de la ventilation lue sur le PDF."))
  return {type:'budget',analysis:a,file,hash,storedBudget:{id:doc.id,file:doc.data.file,hash,amounts,pages:pdf.count,controlPage:a.sourcePage}}
 }finally{pdf.close()}
}
async function findStoredBudget(ctx){
 const candidate=voteCandidate(false)
 if(!candidate||ctx.batch.some(x=>x.type==='budget'))return
 const {amount,index}=candidate.target
 const minutes=ctx.batch.filter(x=>x.type==='meeting'&&x.analysis.decisions?.some(d=>d.amount===amount&&(d.revision===(index===2)||index===0&&d.revision)))
 if(!minutes.length)return
 q('[data-step]').textContent=l10n("Comparaison du PV avec le budget déjà déposé, poste par poste")
 try{
  ctx.previousBudget=await verifiedBudget(candidate,ctx.before,ctx.abort.signal)
 }catch{
  for(const entry of minutes)entry.voteWarning=l10n("Le budget déposé ne peut pas être rapproché de ce PV. Vérifiez sa version et sa ventilation.")
 }
}

function voteHint(){
 const candidate=voteCandidate()
 if(!candidate)return ''
 if(candidate.reportOnly)return `<aside class="guide-hint"><div><strong>${trHtml("Proposition du Conseil à vérifier")}</strong>
  <p>${trHtml("Un rapport déjà classé peut préciser la proposition. Comparez sa période et son montant avec le budget révisé et le PV.")}</p></div>
  ${button('checkVote',l10n("Vérifier la proposition"),'review')}</aside>`
 return `<aside class="guide-hint"><div><strong>${trHtml("Budget voté à confirmer")}</strong>
  <p>${trHtml("Un procès-verbal mentionne le montant du budget. Vérifiez la décision avant de relier les deux pièces.")}</p></div>
  ${button('checkVote',l10n("Vérifier le vote"),'review')}</aside>`
}

const findings={
 noRevision:[l10n("Aucune révision identifiée"),l10n("Le budget et les résolutions de la période ne montrent aucune révision."),[l10n("Budget ou résolution")]],
 proposalOptions:[l10n("Plusieurs estimations"),l10n("Les hypothèses présentées ne permettent pas de retenir un seul budget proposé."),[l10n("Tableau des estimations")]],
 noWorks:[l10n("Travaux sans objet"),l10n("Les deux annexes ne font apparaître ni travaux votés ni dépenses de travaux pour cet exercice."),[l10n("Annexe 4"),l10n("Annexe 5")]]
}
export function documentFinding(finding){
 const view=S.data.view,e=view.exercise
 if(!Object.hasOwn(findings,finding)||!canEdit()||e.state!=='Brouillon')return
 const [title,claim,labels]=findings[finding]
 const docs=rows('document').filter(doc=>doc.data.file)
 const existing=view.totals.evidence?.[finding]?.references
 const options=[['',l10n("Choisir le PDF")],...docs.map(d=>[d.id,d.data.title])]
 const controller=new AbortController(),signal=controller.signal
 const verified=new Map()
 const save=async(remove,references=[])=>{
  if(S.id!==e.id||view!==S.data.view||signal.aborted)throw Error(l10n("Rouvrez le bon exercice."))
  await api('documentFinding',{destination:e.id,rev:e.rev,finding,remove,references,confirmed:true})
  await S.load()
  notify(remove?l10n("Justification retirée. Le PDF reste disponible."):l10n("Justification enregistrée. Aucun montant créé."))
 }
 modal(title,destination(view)+`<p>${claim} ${trHtml("Ouvrez les pages qui le confirment. L’absence de pièce ne suffit pas.")}</p>
   ${labels.map((label,i)=>`<div class="finding-row" data-finding="${i}">
    ${pick('doc'+i,label,options,existing?.[i]?.document||'')}
    ${pageField(existing?.[i]?.page,100000)}
    ${control('verify',l10n("Afficher la page"))}
    <div data-preview role="status"></div>
   </div>`).join('')}
   ${field('confirmed',l10n("J’ai vérifié ces pages et ce constat pour cet exercice."),false,'checkbox',true)}
   ${existing?control('remove',l10n("Retirer la justification"),'button-danger'):''}`,async(_,form)=>{
    if(!form.elements.confirmed.checked||verified.size!==labels.length)throw Error(l10n("Affichez chaque page et vérifiez le constat avant de confirmer."))
    await save(false,labels.map((_,i)=>verified.get(i)))
   },l10n("Enregistrer la justification"))
 dialog().addEventListener('close',()=>controller.abort(),{once:true})
 for(const [index,row] of dialog().querySelectorAll('[data-finding]').entries()){
  const input=row.querySelector('input'),select=row.querySelector('select'),preview=row.querySelector('[data-preview]')
  const check=row.querySelector('button')
  let generation=0
  const reset=()=>{
   generation++;verified.delete(index);preview.replaceChildren()
   q('[name=confirmed]').checked=false
  }
  row.oninput=reset
  check.onclick=async()=>{
   reset()
   const current=generation,doc=docs.find(d=>d.id===select.value),page=input.valueAsNumber
   if(!doc||!input.checkValidity()){preview.textContent=l10n("Choisissez un PDF et sa page.");return}
   check.disabled=true;preview.textContent=l10n("Lecture de la page…")
   try{
    const file=await storedPdf(doc,signal),hash=await fingerprint(file)
    const canvas=await previewPage(file,page,signal)
    if(current!==generation||signal.aborted)return
    const ref={id:doc.id,file:doc.data.file,page,hash}
    verified.set(index,ref)
    preview.innerHTML=`<a href="${esc(pdfUrl(ref))}#page=${page}" target="_blank" rel="noopener">${trHtml("Ouvrir en grand · p.")} ${page} ↗</a>`
    preview.append(canvas)
   }catch{if(current===generation)preview.textContent=l10n("Page indisponible. Vérifiez le numéro et le PDF.")}
   finally{check.disabled=false}
  }
 }
 const remove=q('[data-intake=remove]')
 if(remove)remove.onclick=()=>modal(l10n("Retirer la justification"),`<p>${title} · ${esc(e.id)}</p><p>${trHtml("La carte repassera en attente. Le document et les montants sont conservés.")}</p>`,()=>save(true),l10n("Confirmer le retrait"))
}

// Une note est uniquement un index. Le bouton relit le PDF courant avant tout rapprochement.
function approvalCandidates(){
 const e=S.data.view.exercise
 if(!canEdit()||e.state!=='Brouillon'||e.actual_status==='Approuvé')return []
 const candidates=[]
 for(const r of rows('meeting')){
  if(!r.data.minutes?.includes(`${l10n("Approbation")} ${e.id} · `))continue
  for(const doc of rows('document')){
   if(doc.data.category!=='Réunion')continue
   const refs=r.data.references?.filter(ref=>ref.document===doc.id&&ref.file===doc.data.file)
   if(refs?.length)candidates.push({doc,meeting:r.id,pages:refs.map(ref=>ref.page)})
  }
 }
 return candidates
}
export function decisionHints(){
 const votes=voteHint()
 const found=approvalCandidates().length
 if(!found)return votes
 const text=found>1?l10n("Plusieurs PV mentionnent l’approbation des comptes. Vérifiez les versions dans Réunions."):
  l10n("Comparez les dates, les charges courantes et le budget du PV avec cet exercice. La confirmation est réservée à l’administrateur.")
 return votes+`<aside class="guide-hint"><div><strong>${trHtml("Approbation des comptes à vérifier")}</strong><p>${text}</p></div>
  ${found===1?button('checkApproval',l10n("Comparer avec le PV"),'review'):''}</aside>`
}
export async function checkApproval(){
 const candidates=approvalCandidates()
 if(candidates.length!==1)return
 const [{doc,meeting,pages}]=candidates
 const view=S.data.view,e=view.exercise,t=view.totals
 const controller=new AbortController(),signal=controller.signal
 modal(l10n("Vérifier l’approbation"),destination(view)+`<p data-step role="status">${trHtml("Relecture de la résolution et du résultat du vote…")}</p>${button('close',l10n("Annuler"))}`)
 dialog().addEventListener('close',()=>controller.abort(),{once:true})
 let pdf
 try{
  const file=await storedPdf(doc,signal),hash=await fingerprint(file)
  pdf=await readWithProgress(file,q('[data-step]'),signal)
  if(signal.aborted||S.data.view!==view||!dialog().open)return
  const a=analyzePdf(pdf,file.name,e,[],[])
  const proof=a.approval
  if(a.confidential||!proof||!pages.includes(proof.page)||!pages.includes(proof.decisionPage))
   throw Error(l10n("Aucune résolution adoptée unique ne correspond aux dates et aux pages de cette réunion."))
  const link=(page,label)=>`<a class="stored-vote" href="${esc(pdfUrl({id:doc.id,file:doc.data.file}))}#page=${page}" target="_blank" rel="noopener">${label} · p. ${page} ↗</a>`
  const rows=[['Charges courantes',proof.amount,t.budgets[1]],[l10n("Budget de référence"),proof.budget,t.referenceAmount]]
  const ok=rows.every(([,value,n])=>value===n)
  const confirm=ok&&S.data.user.admin
  const message=!ok?l10n("Les chiffres diffèrent ou sont incomplets. Contrôlez les pièces avant toute approbation."):
   !confirm?l10n("Les montants concordent. Un administrateur doit confirmer l’approbation."):
   l10n("Les deux montants concordent au centime près. Vérifiez aussi le détail des comptes et le résultat du vote. Seul le statut du réalisé changera, sans publication.")
  modal(l10n("Approbation des comptes"),destination(view)+`<div class="intake-forecast">
   <h3>${trHtml("Comparaison avec le PV")}</h3>
   ${rows.map(([name,value,n])=>`<div><span>${name} · PV ${money(value)}</span><b>${n==null?l10n("À renseigner"):money(n)} ${n===value?'✓':l10n("· à vérifier")}</b></div>`).join('')}</div>
   <p>${link(proof.page,l10n("Résolution"))} ${link(proof.decisionPage,l10n("Résultat du vote"))}</p>
   <p class="${ok?'intake-info':'intake-alert'}">${message}</p>
   ${confirm?field('checkedApproval',l10n("J’ai vérifié la résolution adoptée et les comptes de cet exercice."),false,'checkbox',true):button('close',l10n("Fermer"))}`,
   confirm?async(_,form)=>{
    if(S.id!==e.id||S.data.view!==view||!form.elements.checkedApproval.checked)throw Error(l10n("Relancez la vérification pour cet exercice."))
    await api('documentApproval',{...proof,destination:e.id,rev:e.rev,id:doc.id,file:doc.data.file,hash,meeting,confirmed:true})
    await S.load()
    notify(l10n("Approbation enregistrée dans le brouillon. Aucune publication."))
   }:null,l10n("Confirmer l’approbation"))
 }catch(err){
  if(!signal.aborted&&dialog().open)modal(l10n("Approbation à vérifier"),`<p>${esc(err.message)}</p>${button('close',l10n("Fermer"))}`)
 }finally{pdf?.close()}
}

export async function checkVote(){
 const candidate=voteCandidate()
 if(!candidate)return
 const {doc,series}=candidate
 const view=S.data.view,e=view.exercise
 const ctx={year:e.id,user:S.data.user.id,batch:[],abort:new AbortController()}
 const {signal}=ctx.abort
 const note=l10n("Aucun montant ne sera ajouté ou remplacé.")
 modal(l10n("Vérifier le vote"),destination(view)+`<p data-step role="status">${trHtml("Relecture de la ventilation du budget…")}</p>${button('close',l10n("Annuler"))}`)
 dialog().addEventListener('close',()=>ctx.abort.abort(),{once:true})
 try{
  const item=await verifiedBudget(candidate,view,signal)
  const a=item.analysis
  ctx.batch.push(item)
  await findStoredDecisions(ctx)
  if(signal.aborted||S.data.view!==view||!dialog().open)return
  matchDecision(ctx,item)
  const vote=item.vote
  if(!vote?.pv.stored)throw Error(item.voteWarning||l10n("Aucune décision d’adoption unique ne correspond à la période et au montant."))
  const proposal=item.proposal,report=proposal?.doc.existing
  if(candidate.reportOnly&&!report)throw Error(item.voteWarning||l10n("Aucune proposition unique ne correspond aux dates et au montant adoptés. Vérifiez le rapport du Conseil."))
  const warning=dateWarning(vote,e)
  const link=(ref,page,label)=>`<a href="${esc(pdfUrl(ref))}#page=${page}" target="_blank" rel="noopener">${label} · p. ${page} ↗</a>`
  modal(candidate.reportOnly?l10n("Rattacher la proposition du Conseil"):l10n("Rattacher le vote au budget"),`${destination(view)}
   <p><b>${money(vote.amount)}</b> · ${series.length} ${trHtml("postes concordants avec le budget")} ${a.version.toLowerCase()}.</p>
   <p>${link(vote.pv.stored,vote.page,l10n("Résolution du procès-verbal"))}</p>
   ${vote.decisionPage!==vote.page?`<p>${link(vote.pv.stored,vote.decisionPage,l10n("Résultat du vote"))}</p>`:''}
   <p>${link({id:doc.id,file:doc.data.file},a.sourcePage,l10n("Total du budget"))}</p>
   ${report?`<p>${link({id:report.id,file:report.data.file},proposal.page,l10n("Rapport du Conseil"))}</p>
    ${field('proposalChecked',(l10n("J’ai vérifié la période et la proposition de")+" ")+money(vote.amount)+(" "+l10n("sur le rapport. Renseigner le budget proposé.")),false,'checkbox',!!candidate.reportOnly)}`:''}
   ${item.voteWarning?`<div class="intake-alert">${esc(item.voteWarning)}</div>`:''}
   ${item.storedBudget.reclassifyInitial?`<div class="intake-alert">${trHtml("En confirmant, vous déplacerez la grille « Initial » vers « Révisé » sans modifier les montants. Le budget de départ restera à compléter.")}</div>`:''}
   <p>${a.version==='Proposé'?l10n("Un projet adopté sans modification alimente les cartes « Budget initial » et « Budget voté »."):l10n("La carte « Budget voté » reprendra les postes existants.")} ${note} ${trHtml("L’approbation des comptes reste une décision distincte.")}</p>
   ${warning?`<div class="intake-alert">${esc(warning)}</div>${field('periodChecked',l10n("J’ai vérifié que le vote concerne cet exercice malgré l’écart de dates."),false,'checkbox',true)}`:''}
   ${field('confirmed',l10n("J’ai vérifié la résolution adoptée, la période et la ventilation du budget."),false,'checkbox',true)}`,
   async(data,form)=>{
    const checked=form.elements.periodChecked?.checked
    if(S.id!==e.id||S.data.view!==view||!form.elements.confirmed.checked||(warning&&!checked))throw Error(l10n("Rouvrez la vérification dans le bon exercice."))
    const proof=voteProof(vote,checked)
    if(report&&form.elements.proposalChecked.checked)
     proof.proposal={hash:proposal.doc.hash,page:proposal.page,amount:vote.amount,start:e.start,end:e.end}
    await api('documentVote',{destination:e.id,rev:e.rev,...item.storedBudget,vote:proof})
    await S.load()
    notify(proof.proposal?l10n("Proposition rapprochée du vote. Les postes restent inchangés."):l10n("Vote rattaché. Le budget voté est visible dans la vue d’ensemble."))
   },candidate.reportOnly?l10n("Confirmer la proposition"):l10n("Confirmer le vote"))
 }catch(err){
  if(!signal.aborted&&dialog().open)modal(l10n("Vote à vérifier"),`<p>${esc(err.message)}</p><p>${trHtml("Le budget reste inchangé.")}</p>${button('close',l10n("Fermer"))}`)
 }
}

function summary(ctx,reviewBatch){
 return ctx.batch.map(x=>`<div class="intake-result"><span>${esc(x.file.name)}</span><b>${esc(x.status)}</b>
 ${x.confidential&&x.existing?`<a href="${esc(pdfUrl({id:x.existing.id,file:x.existing.data.file}))}" target="_blank" rel="noopener">${trHtml("Vérifier le PDF déjà classé ↗")}</a>`:''}
 ${x.duplicate?`<a href="${esc(pdfUrl(x.duplicate))}" target="_blank" rel="noopener">${trHtml("Ouvrir l’original ↗")}</a>`:''}
 ${reviewBatch&&x.manualSkip?custom(`data-reconsider="${reviewBatch.indexOf(x)}"`,l10n("Revoir")):''}
 ${reviewBatch&&x.confidential&&!x.existing&&(x.count>1||x.canMask)?custom(`data-copy-skipped="${reviewBatch.indexOf(x)}"`,x.probe?.hasReview?l10n("Reprendre la copie"):x.canMask?l10n("Masquer les coordonnées"):l10n("Créer une copie collective")):''}
 ${x.edit?button(x.edit,l10n("Corriger la fiche")):''}
 ${x.resume&&!reviewBatch?button('analyzePdf:'+x.resume,l10n("Compléter la fiche"),'question'):''}</div>`).join('')
}
function group(items,label,reviewBatch){
 return items.length?`<section><h3>${label} · ${items.length}</h3>${summary({batch:items},reviewBatch)}</section>`:''
}
function outcomes(ctx,reviewBatch){
 return group(ctx.batch.filter(x=>x.done),l10n("Intégrés"))+group(ctx.batch.filter(x=>x.support||x.unchanged),l10n("Déjà classés"),reviewBatch)+
  group(ctx.batch.filter(x=>x.skipped&&!x.failed&&!x.support&&!x.unchanged),l10n("Écartés"),reviewBatch)+
  group(ctx.batch.filter(x=>x.failed||pending(x)),l10n("À reprendre"))
}
function allowReconsider(ctx){
 for(const b of dialog().querySelectorAll('[data-copy-skipped]')){
  const item=ctx.batch[Number(b.dataset.copySkipped)]
  b.onclick=()=>prepareCopy(ctx,item,()=>recap(ctx))
 }
 for(const b of dialog().querySelectorAll('[data-reconsider]')){
  const item=ctx.batch[Number(b.dataset.reconsider)]
  b.onclick=()=>{if(item?.manualSkip)reviewNext(ctx,item)}
 }
}
function finish(ctx,warning=''){
 const accepted=ctx.batch.filter(x=>x.done).length
 if(ctx.proofTarget){
  const grouped=ctx.batch[0]?.payload?.proofTarget?.group
  modal(l10n("Rattachement de la facture"),`<div class="intake-summary"><h3>${esc(ctx.year)} · ${accepted?l10n("Facture rattachée"):l10n("Aucun rattachement")}</h3>
   ${warning?`<div class="intake-alert">${esc(warning)}</div>`:''}
   <p>${accepted?(grouped?grouped.rows.length+(" "+l10n("tickets conservent leurs références précédentes.")+" "):(l10n("Le ticket conserve ses références précédentes.")+" "))+l10n("Les montants sont inchangés."):l10n("Aucune nouvelle dépense enregistrée.")}</p>
   <div data-results>${outcomes(ctx,!accepted&&!warning?ctx.batch:null)}</div>
   <div class="actions">${button('close',l10n("Terminer"),'','button-confirm')}</div></div>`)
  allowReconsider(ctx)
  return
 }
 const financial=ctx.batch.some(x=>x.done&&(x.type==='budget'||['statement','expense'].includes(x.type)&&x.payload.items.some(d=>!d.attach&&d.type!=='Provision'&&!d.work)))
 const note=financial?l10n("Les lignes ont été intégrées au brouillon. Aucune publication automatique."):l10n("Ce lot n’a ajouté aucune ligne de budget ni de dépense courante.")
 modal(l10n("Bilan de l’import"),`<div class="intake-summary"><h3>${esc(ctx.year)} · ${accepted} ${trHtml("PDF validé")}${accepted===1?'':'s'} ${trHtml("sur")} ${ctx.batch.length}</h3>
 ${warning?`<div class="intake-alert">${esc(warning)}</div>`:`<p>${accepted?note:l10n("Aucune modification de l’exercice.")}</p>`}
 ${ctx.batch.some(x=>x.confidential&&x.existing)?`<div class="intake-alert">${trHtml("Un PDF déjà classé semble individuel. Contrôlez les pièces signalées ci-dessous avant tout partage. Aucun fichier existant n’a été retiré.")}</div>`:''}
 ${!accepted&&!warning&&S.data.view.exercise.state==='Brouillon'&&unlinkedDocuments(S.data.view).some(d=>ctx.batch.some(x=>x.duplicate?.file===d.data.file))?`<div>${trHtml("Déjà classé ici ? Relisez les pièces sans les déposer une seconde fois.")}</div>${button('recoverIndicators',l10n("Compléter les indicateurs"),'review')}`:''}
 ${!accepted&&!warning&&ctx.batch.some(x=>x.support)?decisionHints():''}
 ${accepted&&!warning?importGuide(S.data.view,'summary',ctx.before)+decisionHints():''}
 ${accepted&&!warning?decisionNotice(ctx.batch.filter(x=>x.done&&x.type==='meeting').flatMap(x=>x.analysis.related||[])):''}
 <div data-results>${outcomes(ctx,!accepted&&!warning?ctx.batch:null)}</div>
 <div class="actions">${accepted&&!warning?button('annual',l10n("Bilan interne PDF"),'export'):''}${button('close',l10n("Terminer"),'','button-confirm')}</div></div>`)
 mountIndicatorReport(dialog())
 allowReconsider(ctx)
 const more=q('[data-intake=more]')
 if(more)more.onclick=()=>{dialog().close();chooseFiles()}
}
function article(type,x,count,idx,size){
 const dates=input('date',l10n("Date"),x.date,'date')
 const supplier=input('supplier',l10n("Fournisseur"),x.supplier)
 const euro=input('amount',l10n("Montant TTC (€)"),x.amount)
 const page=pageField(x.page,count)
 const isJob=type==='statement'&&isWorkAccount(x.accountCode)
 const matching=isJob&&x.workTitle?rows('work').filter(w=>key(w.data.title)===key(x.workTitle)):[]
 const selected=x.work??(matching.length===1?matching[0].id:'')
 const work=isJob?field('work',l10n("Chantier à rattacher"),selected,[['',l10n("D’après le titre du relevé")],...newWork().slice(1)])+
  input('workTitle',l10n("Chantier indiqué sur le relevé"),x.workTitle):field('work',l10n("Chantier"),x.work,[['','Charges courantes'],...newWork().slice(1)])
 let content=''
 switch(type){
  case 'statement':case 'expense':
   content=`${supplier}${input('reference',l10n("Référence"),x.reference)}${selectPost(x.category)}${dates}
    ${pick('type',l10n("Nature"),['Facture','Avoir','Régularisation','Provision'],x.type)}${euro}${page}${work}
    ${input('accountCode',l10n("Compte du syndic"),x.accountCode,'text',false)}
    ${type==='statement'&&x.ledgerReference?input('ledgerReference',l10n("Référence lue sur le relevé"),x.ledgerReference,'text',false):''}
    ${x.nature?field('nature',l10n("Traitement"),x.nature,["Charge","Charge estimée","Estimation créditrice","Régularisation créditrice","Ventilation interne"]):''}
    ${x.transferGroup?input('transferGroup',l10n("Groupe de transfert"),x.transferGroup)+field('garageShare',l10n("Part des garages individuels"),x.garageShare,'checkbox'):''}
    <div class="intake-match" hidden></div>`
   break
  case 'budget':content=selectPost(x.category)+input('amount',l10n("Budget (€)"),x.amount)+page;break
  case 'quote':
   content=`${supplier}${dates}${euro}${page}${field('work',l10n("Chantier"),x.work,newWork())}${input('project',l10n("Nouveau chantier"),x.project)}`
   break
  case 'meeting':
   content=`${input('title',l10n("Réunion"),x.title)}${dates}${page}${input('agenda',l10n("Ordre du jour"),x.agenda,'textarea')}
    ${input('minutes',l10n("Compte rendu"),x.minutes,'textarea',false)}${input('next',l10n("Suites à donner"),x.next,'textarea',false)}`
   break
  case 'contract':
   content=`${input('title','Contrat',x.title)}${supplier}${input('start',l10n("Début"),x.start,'date')}${input('end',l10n("Fin"),x.end,'date')}
   ${input('notice',l10n("Préavis"),x.notice)}${input('renewal',l10n("Renouvellement"),x.renewal)}${input('due',l10n("Échéance"),x.due,'date')}${page}`
   break
 }
 const several=['budget','statement'].includes(type)
 return `<div data-intake-row="${idx}" class="intake-fields">
 ${several?`<div class="intake-line"><b>${trHtml("Ligne")} ${idx+1}${isJob?' · Travaux':''}</b>${custom('data-showpage="'+idx+'"',(l10n("Voir p.")+" ")+(x.page||1))}${size>1?custom('data-remove="'+idx+'"',l10n("Retirer")):''}</div>`:''}
 ${content}</div>`
}
const multi=type=>['statement','budget'].includes(type)
const offers={contract:l10n("Créer une fiche contrat"),expense:l10n("Compléter la facture ou l’avoir"),quote:l10n("Compléter le devis"),
 meeting:l10n("Compléter la réunion"),budget:l10n("Compléter le budget"),statement:l10n("Compléter le relevé")}
function choiceActions(item){
 const t=item.type,a=item.analysis
 if(t!=='document')return control('defer',item.existing?l10n("Garder le PDF tel quel"):l10n("Compléter plus tard"))
 if(!offers[a.type]||a.blocked||!permittedType(item,a.type))return ''
 return control('complete',offers[a.type])
}
function formContent(item){
 const a=item.analysis,t=item.type
 const linked=t==='meeting'?item.relatedBudget:null
 const vote=t==='budget'?item.vote:linked?.vote
 const warning=vote?dateWarning(vote,S.data.view.exercise):''
 const budget=linked?.storedBudget
 const draft=a.drafts[t]
 if(!draft.length&&t!=='document')draft.push({page:1,type:'Facture'})
 const warnings=[]
 if(a.note&&(!a.discrepancy||t!=='document'))warnings.push(a.note)
 if(t==='meeting'&&a.related?.length)warnings.push(...a.related.map(d=>l10n(d.label)),l10n("Ces décisions sont à confirmer dans l’exercice concerné."))
 if(['budget','meeting'].includes(t)&&item.voteWarning)warnings.push(item.voteWarning)
 if(item.partial)warnings.push(l10n("Lecture partielle du PDF. Contrôlez les pages utiles avant tout ajout de données."))
 if(a.ambiguous&&['expense','quote','statement','budget'].includes(t))warnings.push(l10n("Plusieurs totaux repérés. Saisissez le montant après vérification."))
 if(t==='expense'&&a.reason)warnings.push(l10n(a.reason)+'.')
 if(t==='quote')warnings.push(l10n("Le devis reste à étudier. Il ne sera ni retenu ni comptabilisé en dépense."))
 if(t==='budget')warnings.push(l10n("Vérifiez la version et le total de toutes les lignes. Une version déjà saisie reste protégée."))
 if(t==='budget'&&a.comparative&&!vote)warnings.push(l10n("Ce comparatif ne précise pas si le budget a été révisé. Vérifiez le PV de cet exercice avant de choisir la version."))
 if(budget?.reclassifyInitial)warnings.push(l10n("Le vote de révision correspond exactement au comparatif enregistré comme « Initial ». Confirmer le rattachement déplacera ces postes vers « Révisé » sans changer leur montant. Le budget initial restera à compléter."))
 if(t==='statement')warnings.push(l10n("Vérifiez que toutes les écritures sont présentes. Le total de contrôle doit correspondre au relevé."))
 if(t==='document'&&a.type!=='document'&&!a.blocked&&!item.period?.blocked){
  if(!moduleActive(a.type))warnings.push((l10n("Le suivi des")+" ")+(a.type==='contract'?'contrats':'travaux')+(" "+l10n("est désactivé. Vous pouvez conserver ce PDF seul.")))
  else if(a.type==='contract')warnings.push(l10n("Contrat possible. Créez une fiche uniquement si vous souhaitez suivre ses échéances."))
  else if(a.type==='expense'&&!item.deferred){
   if(a.discrepancy&&a.note)warnings.push(a.note)
   const row=a.drafts.expense[0]||{}
   const missing=Object.entries({supplier:'fournisseur',date:'date',category:'poste',reference:'référence',amount:'montant'}).filter(([k])=>!row[k]).map(([,label])=>label)
   warnings.push(l10n("Pour mettre à jour les dépenses, choisissez « Compléter la facture ou l’avoir ».")+(missing.length?(" "+l10n("À vérifier ·")+" ")+missing.join(', ')+'.':''))
  }
  else if(a.discrepancy)warnings.push(a.note)
  else if(reviewType(a,S.data.view.exercise)==='document')warnings.push(l10n("Certaines informations sont à vérifier. Vous pouvez compléter la fiche maintenant ou plus tard."))
 }
 if(item.existing?.data.category==='Contrat'&&a.council)warnings.push(l10n("Ce rapport est classé « Contrat ». Vérifiez sa catégorie dans Documents → Détails → Modifier et contrôlez les fiches liées."))
 if(t==='meeting'&&a.decisions?.length&&!linked)warnings.push(l10n("Un vote a été repéré. Pour mettre à jour le budget, rapprochez le PV du tableau par poste de cet exercice."))
 if(t==='meeting')for(const v of a.related||[])warnings.push(v.label+' · '+v.target+l10n(". Après l’import, ouvrez cet exercice dans Documents pour vérifier le vote."))
 return `
  ${modelHints(item)}
  ${t==='document'&&a.council?reportComparison(a,S.data.view.totals.referenceAmount,S.data.view.totals.budgets[1]):''}
  ${warnings.length?`<div class="intake-info">${esc(warnings.join(' '))}</div>`:''}
  ${t==='document'&&!item.existing&&(item.period?.blocked||multi(a.type)&&a.drafts[a.type].length||a.type==='expense'&&!item.deferred)?
   field('onlyFile',item.period?.blocked?(l10n("Je confirme le classement de ce PDF dans")+" ")+S.id+(" "+l10n("uniquement comme pièce interne. Aucune écriture ne sera créée.")):
    (l10n("Je souhaite classer le PDF sans intégrer")+" ")+(a.type==='expense'?l10n("la facture ou l’avoir"):'les '+a.drafts[a.type].length+(" "+l10n("lignes détectées")))+l10n(". Les indicateurs resteront inchangés pour cette pièce."),false,'checkbox',true):''}
 ${multi(t)?`<div class="intake-fields" data-control>
  ${t==='budget'?pick('version',l10n("Version"),[['',l10n("Vérifier la version")],'Proposé','Initial','Voté','Révisé'],a.version)+input('date',l10n("Date du budget"),a.date,'date'):''}
 ${input('total',l10n("Total de contrôle (€)"),a.total)}
 ${input('editionDate',l10n("Date d’édition du PDF"),a.editionDate||'','date',false)}</div>`:''}
 ${(a.privateReview||item.copy)&&!(item.existing&&t==='document')?field('reviewPrivacy',item.copy?l10n("J’ai vérifié le contenu et les informations relues sur la copie collective."):l10n("J’ai vérifié que cette version peut être conservée dans l’espace interne du Conseil, sans pièce individuelle."),item.privacy,'checkbox',true):''}
 ${t==='meeting'&&a.mandate&&enabled('contract')?`<section class="intake-report">
   <strong>${trHtml("Mandat de syndic à vérifier · p.")} ${a.mandate.pages.join(' et ')}</strong>
   <p>${esc(a.mandate.supplier||l10n("Prestataire à préciser"))} · du ${date(a.mandate.start)} ${trHtml("au")} ${date(a.mandate.end)}.</p>
   ${field('keepMandate',l10n("Proposer ces dates dans Contrats. Le Conseil pourra compléter la fiche après vérification du contrat signé."),item.keepMandate!==false,'checkbox')}
  </section>`:''}
 ${a.discrepancy&&['expense','quote'].includes(t)?field('reviewPrice',l10n("J’ai vérifié le montant sur le PDF et les éventuelles régularisations."),item.priceOK,'checkbox',true):''}
 ${t==='budget'&&a.collection?field('reviewScan',l10n("J’ai vérifié sur l’annexe la période, les postes et les montants lus."),item.scanOK,'checkbox',true):''}
 ${t==='budget'&&item.vote?.pv.stored?`<a class="stored-vote" href="${esc(pdfUrl(item.vote.pv.stored))}#page=${item.vote.page}" target="_blank" rel="noopener">${trHtml("Ouvrir le PV déjà déposé · p.")} ${item.vote.page} ↗</a>`:''}
  ${t==='budget'&&item.proposal?.doc.existing?`<a class="stored-vote" href="${esc(pdfUrl({id:item.proposal.doc.existing.id,file:item.proposal.doc.existing.data.file}))}#page=${item.proposal.page}" target="_blank" rel="noopener">${trHtml("Ouvrir le rapport déjà déposé · p.")} ${item.proposal.page} ↗</a>`:''}
 ${budget?`<a class="stored-vote" href="${esc(pdfUrl(budget))}#page=${budget.controlPage}" target="_blank" rel="noopener">${trHtml("Budget déjà déposé ·")} ${Object.keys(budget.amounts).length} ${trHtml("postes concordants · p.")} ${budget.controlPage} ↗</a>`:''}
 ${warning?`<div class="intake-alert">${esc(warning)}</div>`:''}
 ${vote?field('reviewVote',`${linked?l10n("Rattacher au budget existant le"):l10n("Je confirme le")} ${l10n("vote de")} ${money(vote.amount)} dans « ${vote.pv.file.name} ${l10n("» p.")} ${vote.page}${vote.decisionPage!==vote.page?' et '+vote.decisionPage:''} ${l10n("et sa ventilation par poste.")}${vote.version==='Voté'?(" "+l10n("La proposition est adoptée à l’identique.")):''}${item.proposal?(" "+l10n("Proposition conforme p.")+" ")+item.proposal.page+(" "+l10n("du rapport du conseil.")):''}`,item.voteOK,'checkbox',!linked&&!warning):''}
 ${warning?field('periodChecked',l10n("Pour rattacher le vote, je confirme avoir vérifié l’écart de dates."),item.periodChecked,'checkbox'):''}
  ${t==='meeting'&&a.work?field('addWork',`${l10n("Reprendre les travaux votés ·")} ${money(a.work.cost)} p. ${a.work.page} ${l10n("et")} ${money(a.work.fee)} ${l10n("d’honoraires p.")} ${a.work.feePage}${l10n(". Le chantier provisoire du même nom sera complété. Aucun paiement ajouté.")}`,item.addWork,'checkbox'):''}
  ${t==='statement'&&a.workCount?`<section class="intake-report">
   <div class="intake-line"><strong>${a.workCount} ${trHtml("ligne(s) de travaux ·")} ${money(a.workTotal)}</strong>${control('showWorks',l10n("Voir les travaux"))}</div>
   <p>${esc([...new Set(draft.filter(d=>isWorkAccount(d.accountCode)).map(d=>d.workTitle||l10n("Chantier à préciser")))].join(' · '))}</p>
   <p>${trHtml("Le relevé reprend le chantier du même nom ou crée une fiche à étudier. Seul le vote confirmé du PV renseigne le budget du chantier.")}</p>
   ${field('confirmWorks',l10n("Je confirme le rattachement des travaux hors charges courantes."),false,'checkbox',true)}</section>`:''}
  <div data-similar hidden></div>
 ${reviewRows(t,draft.map((d,i)=>article(t,d,item.count,i,draft.length)))}
 ${multi(t)?control('add',icon('add')+l10n("Ajouter une ligne")):''}`
}
function values(container){
 return Object.fromEntries([...container.querySelectorAll('[name]')].filter(el=>!el.disabled).map(el=>
  [el.name,el.type==='checkbox'?el.checked:el.name==='page'&&el.value!==''?Number(el.value):el.value.trim()]))
}
function remember(item){
 const a=item.analysis
 const controls=q('form').elements
 if(controls.docTitle)a.title=controls.docTitle.value
 item.privacy=!!controls.reviewPrivacy?.checked
 item.reuse=!!controls.reuse?.checked
 item.priceOK=!!controls.reviewPrice?.checked
 item.scanOK=!!controls.reviewScan?.checked
 item.voteOK=!!controls.reviewVote?.checked
 item.periodChecked=!!controls.periodChecked?.checked
 item.addWork=!!controls.addWork?.checked
 if(controls.keepMandate)item.keepMandate=controls.keepMandate.checked
 item.similarOK=controls.reviewSimilar?.checked?q('[data-similar]').dataset.ids:null
 item.selectionText=q('[data-select-pages]')?.value
 item.formScroll=q('.intake-data').scrollTop
 item.panelScroll=q('.intake-review').scrollTop
 const original=a.drafts[item.type]
 a.drafts[item.type]=[...dialog().querySelectorAll('[data-intake-row]')].map((row,i)=>{
  const d=values(row)
  if(original[i]?.pages&&original[i].page===d.page&&original[i].category===d.category)d.pages=original[i].pages
  return d
 })
 if(q('[data-control]'))Object.assign(a,values(q('[data-control]')))
}
function ticketMatch(row,kind,ctx,item){
 const d=values(row),match=row.querySelector('.intake-match')
 if(!match)return
 const cents=amountInCents(d.amount)
 const previous=ctx.batch.filter(x=>x!==item&&pending(x)&&['expense','statement'].includes(x.type))
  .flatMap(x=>x.payload.items.filter(r=>!r.attach).map(r=>({data:{...r,amount:amountInCents(r.amount)}})))
 const candidates=[...rows('expense'),...previous]
 const printed=kind==='expense'?ledgerOverlap({...d,amount:cents},candidates.map(r=>r.data)):[]
 const similar=candidates.filter(({data:r})=>d.supplier&&key(d.supplier)===key(r.supplier)&&
  ((d.reference&&key(d.reference)===key(r.reference))||(d.date===r.date&&cents===r.amount)||printed.includes(r)))
 if(!similar.length){match.hidden=true;match.replaceChildren();return}
 const signature=JSON.stringify([d.supplier,d.reference,d.amount,d.date,similar.map(r=>r.id)])
 if(match.dataset.signature===signature&&match.childElementCount)return
 match.dataset.signature=signature
 match.hidden=false
 const duplicate=printed.length>0||similar.some(({data:r})=>key(r.reference)===key(d.reference))
 const same=similar.filter(({id,data:r})=>id&&r.amount===cents&&(!duplicate||key(r.reference)===key(d.reference)||
   (printed.length===1&&samePrintedCode(r,d))))
 const saved=item.analysis.drafts[kind][Number(row.dataset.intakeRow)]||{}
 const unchanged=saved.amount===d.amount&&saved.supplier===d.supplier&&saved.reference===d.reference&&d.date===saved.date
 match.innerHTML=`<b>${duplicate?l10n("Référence déjà enregistrée"):l10n("Ticket similaire à vérifier")}</b>
  ${printed.length>1?`<p>${trHtml("Plusieurs écritures correspondent à cette référence. Utilisez « Rattacher la facture » depuis Dépenses pour contrôler la ventilation.")}</p>`:''}
  ${similar.map(({data:r,id})=>`<div>${id?l10n("Exercice"):l10n("Sélection")} · ${esc(r.reference)} · ${date(r.date)} · ${money(r.amount)} · ${esc(r.category)}</div>`).join('')}
  ${kind==='expense'&&same.length?field('attach',l10n("Traitement"),unchanged?saved.attach:'',[['',duplicate?l10n("Choisir le ticket"):l10n("Créer un autre ticket")],...same.map(r=>[r.id,(l10n("Lier à")+" ")+r.data.reference+(" "+l10n("sans ajouter de dépense"))])],duplicate):''}
  ${!duplicate?field('distinct',l10n("Je confirme une dépense distincte"),unchanged&&saved.distinct,'checkbox'):''}`
}
function impact(ctx,item){
 const t=item.type
 const pieces=[...dialog().querySelectorAll('[data-intake-row]')]
 if(ctx.proofTarget){
  const issue=proofIssue(ctx.proofTarget,item.analysis,values(pieces[0]))
  const status=q('[data-proof-check]')
  status.className=issue?'intake-alert':'intake-info'
  status.textContent=issue||l10n("Montant et fournisseur concordants. Vérifiez la référence et la date avant de confirmer.")
  q('[data-impact]').textContent=item.analysis.proofGroup?l10n("Rattachement groupé · montants inchangés"):l10n("Rattachement au ticket · montant inchangé")
  q('footer .primary').disabled=!!issue||!!item.risks?.length
  return
 }
 for(const row of pieces){
  if(t==='quote'){
   const project=row.querySelector('[name=project]')
   project.disabled=!!row.querySelector('[name=work]').value
   project.closest('label').hidden=project.disabled
  }
  if(['expense','statement'].includes(t)){
   const title=row.querySelector('[name=workTitle]')
   if(title){
    title.disabled=!!row.querySelector('[name=work]').value
    title.closest('label').hidden=title.disabled
   }
   ticketMatch(row,t,ctx,item)
   if(!title){
    const work=row.querySelector('[name=work]')
    const job=workFields(row.querySelector('[name=category]').value,row.querySelector('[name=accountCode]'),work,!!row.querySelector('[name=attach]')?.value)
    work.options[0].text=job?(work.options.length>1?l10n("Choisir le chantier"):l10n("Créer un chantier dans Travaux")):'Charges courantes'
   }
   const check=row.querySelector('[name=distinct]')
   if(check){
    check.disabled=!!row.querySelector('[name=attach]')?.value
    check.required=!check.disabled
    check.closest('label').hidden=check.disabled
   }
  }
 }
 const list=pieces.map(values)
 const similar=q('[data-similar]')
 const compact=q('.statement-list')
 const duplicates=t==='statement'?withinStatement(list):new Set()
 if(t==='statement'){
  similar.hidden=!duplicates.size
  const signature=JSON.stringify([...duplicates].map(i=>[i,list[i].supplier,list[i].date,list[i].amount,list[i].reference]))
  if(similar.dataset.ids!==signature){
   similar.dataset.ids=signature
   similar.className='intake-info'
   const detail=compact?`${duplicates.size} ${l10n("lignes de même fournisseur, date et montant.")}`:`${l10n("Même fournisseur, date et montant aux lignes")} ${[...duplicates].map(i=>i+1).join(', ')}.`
   similar.innerHTML=duplicates.size?(compact?control('showSimilar',l10n("Voir les lignes similaires")):'')+field('reviewSimilar',detail+(" "+l10n("Je confirme après contrôle qu’il s’agit de mouvements distincts.")),item.similarOK===signature,'checkbox',true):''
  }
 }
 for(const row of pieces){
  const field=row.querySelector('[name=amount]')
  if(!field)continue
  const n=amountInCents(field.value)
  const kind=row.querySelector('[name=type]')?.value
  const invalid=n===null?l10n("Saisissez un montant avec deux décimales au maximum."):
   kind==='Avoir'&&n>0?l10n("Le montant d’un avoir doit être négatif."):
   ['Provision','Facture'].includes(kind)&&n<0?l10n("Vérifiez la nature du montant négatif."):''
  field.setCustomValidity(invalid)
 }
 compact?.sync(list,duplicates)
 const target=q('[data-impact]')
 const amounts=list.map(x=>amountInCents(x.amount||''))
 const sum=amounts.reduce((a,b)=>a+(b||0),0)
 const missing=amounts.some(x=>x==null)
 let text={document:item.existing?l10n("PDF déjà classé · aucune modification"):l10n("PDF interne · aucune écriture"),meeting:l10n("Compte rendu interne · aucune dépense"),contract:l10n("Fiche contrat et échéance · aucune dépense"),
  quote:l10n("Devis à étudier · aucune dépense")}[t]
 if(t==='expense'){
  const d=list[0]
  const before=S.data.view.totals.budgets[1]
   const job=pieces[0].querySelector('[name=work]').required
   text=d.attach?l10n("Justificatif lié · aucun montant ajouté"):job&&!d.work?l10n("Travaux · chantier à sélectionner"):d.type==='Provision'?l10n("Provision hors charges courantes"):d.work?l10n("Travaux · hors charges courantes"):missing?l10n("Montant à vérifier"):
   before==null?(l10n("Première charge courante ·")+" ")+money(sum):`${l10n("Charges courantes ·")} ${money(before)} → ${money(before+sum)}`
   if(before!=null&&!financeRows().some(e=>!e.work&&e.type!=='Provision')&&!d.attach&&!job&&!d.work&&d.type!=='Provision')
   text=l10n("Attention, la première écriture détaillée remplace le total de synthèse pour le calcul.")
 }
 if(multi(t)){
  const total=q('[name=total]'),expected=amountInCents(total.value)
  total.setCustomValidity(!missing&&sum!==expected?l10n("Le total doit correspondre à la somme des lignes."):'')
  text=`${list.length} ligne(s) · ${missing?l10n("Montants incomplets"):money(sum)} · ${expected===sum&&!missing?l10n("Total concordant"):l10n("Total à vérifier")}`
  if(t==='statement'&&!missing){
   const jobs=list.filter(x=>x.work||isWorkAccount(x.accountCode))
   const sumOf=rows=>rows.reduce((n,x)=>n+amountInCents(x.amount),0)
   if(jobs.length)text+=` ${l10n("· Charges courantes")} ${money(sumOf(list.filter(x=>!jobs.includes(x)&&x.type!=='Provision')))} · Travaux ${money(sumOf(jobs))}`
  }
 }
 target.textContent=text
}
function withinStatement(list){
 const seen=new Map(),doubles=new Set()
 for(const [i,d] of list.entries()){
  if(!d.supplier||!d.amount||!d.date)continue
  const k=[key(d.supplier),d.date,amountInCents(d.amount)].join('/')
  if(seen.has(k)){doubles.add(seen.get(k));doubles.add(i)}
  else seen.set(k,i)
 }
 return doubles
}
export function selectedPages(raw,count){
 const result=new Set()
 for(const section of raw.split(',')){
  const m=section.trim().match(/^(\d+)(?:\s*[-–]\s*(\d+))?$/)
  if(!m)throw Error(l10n("Indiquez les pages, par exemple 1, 5-7."))
  const start=Number(m[1]),end=Number(m[2]||m[1])
  if(start<1||start>end||end>count)throw Error(l10n("Pages hors du PDF."))
  for(let n=start;n<=end;n++){
   result.add(n)
   if(result.size>25)throw Error(l10n("Choisissez au plus 25 pages à la fois."))
  }
 }
 return [...result].sort((a,b)=>a-b)
}
async function reread(ctx,item){
 const status=q('[data-reread]')
 const panel=q('.intake-review'),buttons=dialog().querySelectorAll('form button:not(:disabled)')
 const controller=new AbortController(),cancel=()=>controller.abort()
 const meter=document.createElement('div')
 let pdf
 try{
  const pages=selectedPages(q('[data-select-pages]').value,item.count)
  for(const b of buttons)b.disabled=true
  panel.inert=true
  meter.className='intake-rechecking'
  meter.innerHTML=`<div><span role="status">${trHtml("Relecture de la sélection…")}</span></div><button type="button">${trHtml("Annuler la relecture")}</button>`
  panel.after(meter)
  meter.querySelector('button').onclick=cancel
  meter.querySelector('button').focus()
  ctx.abort.signal.addEventListener('abort',cancel,{once:true})
  pdf=await readWithProgress(item.file,meter.querySelector('span'),controller.signal,pages)
  controller.signal.throwIfAborted()
  const a=analyzePdf(pdf,item.file.name,S.data.view.exercise,exerciseCategories(),financeRows())
  const alerts=await prepareRedactions(pdf,pageAlerts(pdf,a.addressed))
  controller.signal.throwIfAborted()
  // La sélection remplace la proposition de saisie, pas les signalements
  // de qualité des autres pages du document.
  item.incomplete=[...item.incomplete.filter(n=>!pages.includes(n)),...pdf.incomplete].sort((a,b)=>a-b)
  for(const [n,warning] of alerts){
   if(item.alerts.get(n)?.fixed&&!warning.fixed)continue
   const remembered=item.redactionRules?.some(rule=>rule.page===n)
   if(!warning.fixed&&!warning.requiresMask&&warning.code===item.reviewedAlerts?.get(n)&&sameInk(item.alerts.get(n),warning)&&
      (!remembered||warning.signal&&warning.signal===item.alerts.get(n)?.signal))continue
   item.reviewedAlerts?.delete(n)
   if(remembered)item.redactionRules=item.redactionRules.filter(rule=>rule.page!==n)
   item.alerts.set(n,warning)
   const source=item.copySource||item
   if(source?.reviewDraft){
    const original=item.copySource?item.copy.kept[n-1]:n
    const page=item.copySource&&source.file.originalPages?source.file.originalPages.indexOf(original)+1:original
    const draft=source.reviewDraft
    draft.flagged.set(page,warning)
    draft.candidates?.delete(page)
    if(draft.masks?.has(page))draft.remaining.add(page)
    draft.exceptions.delete(page)
    draft.decisions?.delete(page)
    draft.ignored?.add(page)
    draft.checked.delete(page)
    if(privateDetails(warning))draft.rejected.delete(page)
    else draft.rejected.add(page)
    draft.page=page
   }
  }
  if(alerts.size)(item.copySource||item).reviewDraft?.journal?.save()
  const unresolved=[...item.alerts.keys()].filter(n=>item.alerts.get(n).fixed||item.alerts.get(n).requiresMask||item.alerts.get(n).code!==item.reviewedAlerts?.get(n))
  item.risks=[...new Set([...unresolved,...(item.stalePages||[])])].sort((a,b)=>a-b)
  if(a.confidential||item.risks.length){
   item.risks=[...new Set([...item.risks,...(a.confidential?pages:[])])]
   item.payload=null
   return reviewNext(ctx,item)
  }
  if(ctx.proofTarget&&a.workComparison)throw Error(l10n("Ce comparatif de travaux ne peut pas servir de facture."))
  if(item.analysis.workComparison&&!a.workComparison)throw Error(l10n("Ce PDF est un comparatif de travaux. Utilisez le relevé détaillé pour les dépenses."))
  if(item.analysis.collection&&!a.collection){
   a.collection=true;a.type='document'
   a.note=l10n("Lecture limitée aux pages choisies. Relisez le document complet avant de le classer.")
  }
  item.vote=null;item.relatedBudget=null;item.voteOK=false;item.periodChecked=false;item.proposal=null;item.payload=null;item.scanOK=false;item.privacy=false
  item.addWork=false;item.priceOK=false;item.similarOK=null
  item.previewPage=null;item.selectionText='';item.formScroll=0;item.panelScroll=0
  item.model=null;item.kindChosen=false
  // Une relecture partielle ne doit pas faire disparaître un conflit vu sur la couverture.
  if(!ctx.proofTarget&&!item.period?.blocked)item.period=intakePeriod(pdf,a,S.data.view.exercise,S.data.years)||item.period
  const suggestion=reviewType(a,S.data.view.exercise)
  item.analysis=a;item.type=permittedType(item,suggestion)?suggestion:'document';item.deferred=false;item.contractSelected=false;item.partial=true;item.scans=pdf.scans
  matchDecision(ctx,item)
  reviewNext(ctx,item)
 }catch(err){
  status.textContent=controller.signal.aborted?l10n("Relecture annulée. La proposition est conservée."):err.message
 }finally{
  ctx.abort.signal.removeEventListener('abort',cancel)
  pdf?.close()
  meter.remove()
  panel.inert=false
  for(const b of buttons)b.disabled=false
  if(panel.isConnected&&!ctx.abort.signal.aborted)q('[data-intake=reread]')?.focus()
 }
}
// Le retour ne soumet pas le formulaire. Les brouillons restent dans ce lot uniquement.
function previousPdf(ctx,current){
 const end=current?ctx.batch.indexOf(current):ctx.batch.length
 const previous=ctx.batch.slice(0,end).findLast(x=>x.analysis&&!x.done&&(!x.skipped||x.manualSkip))
 if(!previous)return
 const footer=q('footer')
 footer.insertAdjacentHTML('afterbegin',control('previous-pdf',icon('arrow')+l10n("PDF précédent")))
 const back=footer.querySelector('[data-intake=previous-pdf]')
 back.title=previous.file.name
 back.onclick=()=>{
  if(current)remember(current)
  reviewNext(ctx,previous)
 }
}
function omit(ctx,item){
 item.skipped=true;item.manualSkip=true;item.unchanged=false;item.status=l10n("Non importé");item.payload=null
 reviewNext(ctx)
}
// Une correction a été suspendue, retirée ou refusée pendant la relecture.
// Conserver les masques et les choix sur toutes les autres pages.
function resetCorrections(draft,copy,rules,cited=new Set(),sourcePages){
 for(const rule of rules){
  const original=copy.kept[rule.page-1]
  const n=sourcePages?sourcePages.indexOf(original)+1:original
  draft.ignored.add(n)
  draft.decisions.delete(n)
  draft.exceptions.delete(n)
  draft.checked.delete(n)
  draft.candidates.delete(n)
  if(!cited.has(n))draft.rejected.add(n)
  draft.page=n
 }
 draft.journal?.save()
}
function prepareCopy(ctx,item,back){
 const source=item.copySource||item
 const draft=source.reviewDraft??={}
 if(item.previewPage&&(!draft.page||item.copySource)){
  const n=item.copySource?item.copy.kept[item.previewPage-1]:item.previewPage
  const page=item.copySource&&source.file.originalPages?source.file.originalPages.indexOf(n)+1:n
  if(page>0&&!source.alerts?.get(page)?.fixed)draft.page=page
 }
 ctx.preview?.abort()
 const index=ctx.batch.indexOf(item)
 const active=()=>!ctx.abort.signal.aborted&&ctx.year===S.id&&ctx.user===S.data.user.id&&canEdit()&&!S.locked&&ctx.batch[index]===item
 reviewCopy({file:source.file,hash:source.hash,year:ctx.year,alerts:source.alerts,draft,onBack:back,
  onSkip:item.confidential?back:()=>omit(ctx,item),onReady:async(file,copy,signal,report,exceptions,redactionRules)=>{
   if(!active())throw Error(l10n("Rouvrez l’import dans le bon exercice."))
   // Vérification complète sur le nouveau fichier, aucune saisie, décision,
   // sélection de pages ou valeur OCR du PDF écarté n'est réutilisée.
   const seen=new Set(ctx.seen)
   if(item.copy)seen.delete(item.hash)
   file.originalPages=copy.kept.map(n=>source.file.originalPages?.[n-1]??n)
   const result=await inspect({...ctx,seen},file,index,null,signal,report)
   signal.throwIfAborted()
   if(!active())throw Error(l10n("L’exercice a changé. Annulez puis rouvrez l’import."))
   const pending=checkCopyAlerts(result,copy,exceptions,redactionRules,draft.flagged)
   if(pending.size)return pending
   if(result.skipped||!result.analysis)throw Error(result.status||l10n("Vérifiez les pages retenues."))
   if(result.count!==copy.kept.length)throw Error(l10n("La pagination de la copie a changé."))
   report(l10n("Copie analysée"),1)
   if(source.file.originalCount)copy={...copy,count:source.file.originalCount,kept:file.originalPages}
   const reviewedPages=copy.kept.filter((_,i)=>result.reviewedAlerts.has(i+1))
   const fresh={...result,file,copy,copySource:source,reviewedPages,redactionRules,previewPage:file.maskedPages?.[0]}
   // Le titre par défaut ne doit provenir ni du nom d'origine ni d'une fiche.
   fresh.analysis.title=copyTitle(fresh,ctx.year)
   item.skipped=true;item.payload=null
   ctx.batch[index]=fresh
   ctx.seen.add(result.hash)
   for(const other of ctx.batch){
    if(other.done)continue
    if(other.vote?.pv===item||other.proposal?.doc===item){
     if(other.vote?.version==='Voté'&&other.analysis.version==='Voté')other.analysis.version='Proposé'
     other.vote=null;other.proposal=null;other.voteOK=false;other.periodChecked=false;other.payload=null
     other.voteWarning=l10n("Une pièce a été remplacée. Vérifiez à nouveau le vote.")
    }
    if(!other.vote&&!other.payload)matchDecision(ctx,other)
   }
   if(ctx.previousBudget){
    const b=ctx.previousBudget
    b.vote=null;b.proposal=null
    matchDecision(ctx,b)
    if(b.vote&&!b.vote.pv.stored)b.vote.pv.relatedBudget=b
   }
   reviewNext(ctx,fresh)
  }})
}
function copyTitle(item,year){
 // Un titre dérivé uniquement d'une date ou d'un libellé générique.
 const name=item.analysis.council?item.analysis.title:types[item.type]
 return (l10n("Copie collective ·")+" ")+name+' · '+year
}
function maskSummary(file){
 return file.maskedPages?.length?`<p><b>${trHtml("Masquage appliqué dans la copie · p.")} ${file.maskedPages.join(', ')}</b> ${trHtml("Vérifiez les zones noires et les informations restées visibles.")}</p>`:''
}
function uncertainPages(item,viewer=false){
 const pages=item.incomplete
 if(!pages?.length)return ''
 const links=viewer?pages.map(n=>`<button type="button" aria-label="${trHtml("Afficher la page")} ${n}" data-uncertain-page="${n}">${n}</button>`).join(''):pages.join(', ')
 return `<details class="intake-uncertain" data-uncertain>
  <summary>${trHtml("Lecture incertaine ·")} ${pages.length} ${pages.length>1?'pages':'page'} ${trHtml("à vérifier")}</summary>
  <p>${trHtml("Ces pages sont peut-être vides ou difficiles à lire.")} ${viewer?l10n("Cliquez sur un numéro pour vérifier la page."):l10n("Vérifiez-les dans la copie.")}</p>
  <div>${links}</div>
 </details>`
}
function privacyPanel(item){
 const risks=item.risks||[]
 const models=redactionModels(S.data.documentModels)
 const checks=[...(item.alerts||[])].filter(([n])=>!item.reviewedAlerts?.has(n))
 const details=checks.some(([,warning])=>privateDetails(warning))
 const known=checks.filter(([,w])=>recognized(w,models)).map(([n])=>n)
 const signatures=checks.filter(([,w])=>w.ink).map(([n])=>n)
 const suggested=checks.filter(([n,w])=>w.zones?.length&&!known.includes(n)).map(([n])=>n)
 const unknown=risks.filter(n=>!known.includes(n))
 const copy=item.copy
 const resume=!copy&&!item.existing&&(item.probe?.hasReview||item.reviewDraft?.page)
 const members=item.analysis.memberList
 const a=item.analysis
 const evidence=[...(a.decisions||[]),a.approval].filter(Boolean).flatMap(d=>[d.page,d.decisionPage])
 const useful=[...new Set([...evidence,a.work?.page,a.work?.feePage,a.sourcePage,a.figures?.page].filter(p=>risks.includes(p)))].sort((a,b)=>a-b)
 if(item.existing&&!risks.length&&!members)return ''
 const message=risks.length&&!unknown.length?`<b>${trHtml("Pages à relire dans la copie collective")}</b>`:
  risks.length?`<b>${trHtml("Informations personnelles possibles · p.")} ${unknown.join(', ')}</b>
  <p>${item.existing?l10n("Analyse suspendue. Dans Documents, ouvrez Détails pour bloquer la diffusion de cette version et préparer une copie."):
   details?l10n("Vous pouvez garder ces pages. Masquez les informations personnelles, puis vérifiez les montants après la nouvelle lecture de la copie."):l10n("Import suspendu. Écartez le PDF ou vérifiez les alertes dans la copie collective.")}</p>`:
  copy?`<b>${icon('checked')} ${trHtml("Copie collective ·")} ${item.count} ${trHtml("sur")} ${copy.count} ${trHtml("pages")}</b>
   <p>${trHtml("Copie → original ·")} ${pageMap(copy.kept)}</p>
   ${maskSummary(item.file)}
   ${redactionSummary(item.redactionRules)}
   ${item.reviewedPages?.length?`<p>${trHtml("Alertes vérifiées et pages d’origine conservées · p.")} ${item.reviewedPages.join(', ')}</p>`:''}<p>${trHtml("Seule la copie sera déposée. Vérifiez la nouvelle lecture et les chiffres avant de valider.")}</p>`:
   members?'':`<b>${trHtml("Une page contient des informations personnelles ?")}</b>`
 return `<section class="intake-privacy${risks.length||members?' alert':''}${details?' private-details':''}">${message}
  ${resume?`<p><b>${trHtml("Relecture en cours")}</b> ${trHtml("Retrouvez vos masques et les pages déjà vérifiées.")}</p>`:''}
  ${risks.length?'<p data-page-warning role="status"></p>':''}
  ${known.length?`<p data-known-pages><b>${trHtml("Faux positifs reconnus · p.")} ${known.join(', ')}</b> ${trHtml("Ces pages seront présentées sans cadres. Relisez-les avant de les garder.")}</p>`:''}
  ${signatures.length?`<p data-signature-pages><b>${trHtml("Signature manuscrite possible · p.")} ${signatures.join(', ')}</b> ${trHtml("Vérifiez les tracés, notamment près des tampons. Ajustez les cadres avant de masquer.")}</p>`:''}
  ${suggested.length&&!item.existing?`<p><b>${trHtml("Masquage proposé · p.")} ${suggested.join(', ')}</b> ${trHtml("Ajustez les cadres dans la copie collective avant de les appliquer.")}</p>`:''}
  ${useful.length?`<p><b>${trHtml("Des chiffres ou des votes figurent aussi p.")} ${useful.join(', ')}.</b> ${trHtml("Sur les pages autorisées, masquez les informations personnelles et vérifiez les montants restés visibles.")}</p>`:''}
  ${members?`<div><b>${trHtml("Liste de membres détectée")}</b>${trHtml("Vérifiez les noms avant tout partage, même sur une copie.")}</div>`:''}
  ${!item.existing?`<div class="actions">
   ${control('copy',icon('document')+(copy?l10n("Modifier les pages"):resume?l10n("Reprendre la copie"):details?l10n("Masquer les informations"):l10n("Créer une copie collective")),risks.length||resume?'button-confirm':'')}
   ${risks.length?control('examine',risks.length>1?l10n("Alerte suivante"):l10n("Examiner la page")):''}
  </div>`:''}</section>`
}
// Un changement de brouillon relit le PDF depuis le début. Aucun choix du
// dossier précédent (fournisseur, poste, vote, justificatif) n'est reconduit.
async function redirectReview(ctx,item){
 const owner=dialog(),form=q('form'),target=item.period?.target
 if(!target||!canRedirect(ctx,item,S.data.years)||!canEdit()||ctx.abort.signal.aborted||
    S.locked||S.id!==ctx.year||ctx.user!==S.data.user.id||ctx.before!==S.data.view)return
 form.inert=true
 try{
  await S.handlers.year(target)
  if(!owner.open||!form.isConnected||ctx.abort.signal.aborted)return
  const ex=S.data.view?.exercise
  if(!canEdit()||S.locked||ex?.id!==target||ex.state!=='Brouillon'||ctx.user!==S.data.user.id){
   owner.close()
   return notify(l10n("Brouillon ou session modifié. Vérifiez la destination et sélectionnez à nouveau la pièce."))
  }
  ctx.abort.abort()
  await analyzeFiles([item.file])
 }catch(err){
  if(form.isConnected)form.querySelector('.warn').textContent=err.message
  else notify(err.message)
 }finally{form.inert=false}
}
function reviewNext(ctx,chosen){
 if(ctx.abort.signal.aborted||ctx.busy)return
 if(chosen){
  if(!chosen.analysis||chosen.done||(chosen.skipped&&!chosen.manualSkip))return
  // Ne jamais réutiliser une validation antérieure après avoir rouvert une fiche.
  chosen.payload=null
 }
 ctx.preview?.abort()
 const remaining=ctx.batch.filter(x=>!x.done&&!x.skipped&&!x.payload)
 const item=chosen||remaining[0]
 if(!item)return recap(ctx)
 const a=item.analysis
 if(ctx.proofTarget)item.type='expense'
 if(!permittedType(item,item.type))item.type='document'
 // Après retrait ou reclassement d'un justificatif, ne jamais reconduire son accord.
 if(item.vote&&changedProof(item)){
  if(item.vote.version==='Voté'&&a.version==='Voté')a.version='Proposé'
  item.vote=null;item.proposal=null;item.voteOK=false;item.periodChecked=false
  matchDecision(ctx,item)
 }
 const skipped=ctx.batch.filter(x=>x!==item&&x.skipped&&!x.unchanged&&!x.support)
 const position=ctx.batch.indexOf(item)+1
 const info=`${item.scans?l10n("Scan · OCR français"):'PDF'} · ${item.count} ${l10n("page")}${item.count>1?'s':''}`
 const title=ctx.proofTarget?l10n("Vérifier la facture"):item.existing&&ctx.files.length===1?l10n("Analyser le document"):`${l10n("Vérifier le PDF")} ${position} ${l10n("sur")} ${ctx.files.length}`
 modal(title,`<div class="intake-review">
  <div class="intake-source">
   <div class="intake-file">${icon('contract')}<div><div class="intake-caption">${esc(item.file.name)}</div><small>${info}</small></div></div>
   ${pdfViewer()}
   ${item.partial||item.count>25?`<div class="intake-line intake-pages"><label>${trHtml("Pages à relire")} <input data-select-pages placeholder="1, 5-7" maxlength="160"></label>${control('reread',l10n("Relire la sélection"))}</div><small data-reread role="status">${trHtml("Relecture facultative de 25 pages maximum. La sélection remplace la proposition en cours. Le PDF reste entier.")}</small>`:''}</div>
  <div class="intake-data">
   ${destination(S.data.view)}
   ${uncertainPages(item,true)}
   ${item.manualSkip&&!item.unchanged?`<div class="intake-alert">${trHtml("Ce PDF est écarté. Choisissez « Reprendre ce PDF » pour le remettre dans la sélection.")}</div>`:''}
   ${privacyPanel(item)}
   ${periodPanel(ctx,item,S.data.years)}
   ${skipped.length?`<details><summary>${skipped.length} ${trHtml("PDF écarté")}${skipped.length>1?'s':''}</summary>${summary({batch:skipped})}</details>`:''}
   ${item.error?`<div class="intake-alert">${esc(item.error)}</div>`:''}
   ${item.existing?`<small>${trHtml("PDF déjà classé ici · aucune nouvelle copie. Si sa catégorie est « Autre document », elle sera précisée après validation de la fiche.")}</small>`:''}
   ${item.probe.others.length&&!item.existing?field('reuse',(l10n("Pièce aussi présente en")+" ")+item.probe.others.join(', ')+l10n(". Confirmer son utilisation ici."),item.reuse,'checkbox',true):''}
   <div data-intake-fields ${item.risks?.length?'hidden inert':''}>
   <div class="intake-fields">${ctx.proofTarget?'':a.workComparison?
    `<label>${trHtml("Type de pièce")}<input name="kind" type="hidden" value="document"><input value="Comparatif de travaux" readonly></label>`:
    pick('kind',l10n("Type de pièce"),Object.entries(types).filter(([t])=>permittedType(item,t)),item.type)}
   ${item.existing?'':input('docTitle',l10n("Nom du document"),a.title)}</div>
   <datalist id="intake-posts"></datalist>
   <div class="intake-choice">
    <div data-impact role="status"></div>
    <div data-kind-action></div>
   </div>
   <div data-proposal></div>
   <small data-intake-help></small>
  </div></div></div>`,async(_values,form)=>{
   if(item.risks?.length)throw Error(l10n("Vérifiez les alertes dans la copie collective avant de continuer."))
   if(ctx.year!==S.id||ctx.user!==S.data.user.id||!canEdit()||S.locked)throw Error(l10n("Session ou exercice modifié. Rouvrez l’import."))
   if(!permittedType(item,item.type))throw Error(l10n("Ce type de fiche ne peut pas être enregistré ici."))
   if(item.period?.blocked&&!item.existing&&!form.elements.onlyFile?.checked)throw Error(l10n("Vérifiez la destination ou écartez ce PDF."))
   remember(item)
   if(item.existing&&item.type==='document'){
    item.skipped=true;item.manualSkip=true;item.unchanged=true;item.status=l10n("Aucune modification");item.payload=null
    reviewNext(ctx)
    return false
   }
   const items=a.drafts[item.type].map(x=>item.type==='budget'?{...x,date:a.date,version:a.version}:{...x})
   const payload={type:item.type,items,total:multi(item.type)?a.total:'',hash:item.hash,pages:item.count,destination:ctx.year,
    title:form.elements.docTitle?.value.trim(),date:multi(item.type)||item.type==='document'?a.editionDate||'':items[0]?.date||'',reuse:!!form.elements.reuse?.checked,
    id:item.existing?.id,file:item.existing?.data.file,classify:item.existing?.data.category==='Autre document'}
   if(ctx.proofTarget){
    const issue=proofIssue(ctx.proofTarget,a,items[0])
    if(issue)throw Error(issue)
    if(item.type!=='expense'||!item.privacy)throw Error(l10n("Confirmez cette facture et son rattachement au ticket."))
    payload.proofTarget={id:ctx.proofTarget.id,rev:ctx.proofTarget.rev,confirmed:true}
    if(a.proofGroup){
     if(!form.elements.reviewGroup?.checked)throw Error(l10n("Vérifiez la ventilation et confirmez le rattachement groupé."))
     payload.proofTarget.group=groupConfirmation(a.proofGroup)
     items[0].attachmentCount=a.proofGroup.rows.length
    }
   }
   if(item.type==='contract'){
    if(!item.contractSelected)throw Error(l10n("Choisissez explicitement de créer une fiche contrat."))
    payload.createContract=true
   }
   if(item.type==='statement'&&form.elements.reviewSimilar?.checked){
    for(const i of withinStatement(items))items[i].distinct=true
   }
   if(item.type==='statement'&&a.workCount){
    const jobs=items.filter(x=>isWorkAccount(x.accountCode))
    if(!form.elements.confirmWorks?.checked||jobs.length!==a.workCount||jobs.some(x=>(!x.work&&!x.workTitle)||x.type==='Provision')||
     jobs.reduce((n,x)=>n+amountInCents(x.amount),0)!==a.workTotal)
     throw Error(l10n("Vérifiez les lignes de travaux, les chantiers et le montant hors charges courantes."))
    payload.confirmWorks=true
    payload.workControl={count:a.workCount,amount:a.workTotal}
   }
   if(item.type==='meeting'&&a.work&&form.elements.addWork?.checked){
    payload.work={...a.work,date:items[0].date,cost:decimal(a.work.cost),fee:decimal(a.work.fee),amount:decimal(a.work.amount),confirmed:true}
   }
   const chosenVote=item.type==='meeting'?item.relatedBudget?.vote:item.vote
   if(item.voteOK&&chosenVote&&dateWarning(chosenVote,S.data.view.exercise)&&!item.periodChecked)
    throw Error(l10n("Vérifiez l’écart de dates ou décochez le rattachement pour le laisser en attente."))
   if(item.type==='meeting'){
    const decisions=[...(a.decisions||[]),a.approval].filter(Boolean)
    items[0].pages=[...new Set(decisions.flatMap(d=>[d.page,d.decisionPage]))]
    if(enabled('contract')&&a.mandate&&form.elements.keepMandate?.checked){
     const {start,end,supplier,pages}=a.mandate
     Object.assign(items[0],{mandateStart:start,mandateEnd:end,mandateSupplier:supplier,mandatePages:pages.join(', '),
      pages:[...new Set([...items[0].pages,...pages])]})
    }
    if(item.voteOK&&item.relatedBudget){
     payload.budgetLink={...item.relatedBudget.storedBudget,vote:voteProof(chosenVote,item.periodChecked)}
    }
   }
   if(a.controlled&&item.type===a.type&&multi(item.type)){
    payload.controlPage=a.sourcePage
    if(amountInCents(a.total)!==a.printedTotal)throw Error(l10n("Le total saisi diffère du total imprimé. Vérifiez le PDF et les lignes."))
    if(item.type==='budget'&&item.voteOK){
     if(item.vote.amount!==a.printedTotal||item.vote.version!==a.version)throw Error(l10n("Le montant ou la version ne correspond pas au vote."))
     const vote=item.vote
     payload.vote=voteProof(vote,item.periodChecked)
     if(a.version==='Voté')payload.vote.proposal=true
     if(item.proposal)payload.vote.proposal={hash:item.proposal.doc.hash,page:item.proposal.page}
    }
   }
   if(!item.existing&&!payload.title)throw Error(l10n("Indiquez le nom du document."))
   if(item.copy){
    if(!item.privacy)throw Error(l10n("Confirmez la vérification de la copie."))
    payload.copy=item.copy
    if(item.redactionRules?.length)payload.redactionRules=item.redactionRules
   }
   if(payload.title)a.title=payload.title
   const suggestions=usedSuggestions(item,items)
   if(suggestions.length)payload.suggestions=suggestions
   item.skipped=false;item.manualSkip=false;item.unchanged=false
   item.payload=payload
   item.error=''
   reviewNext(ctx)
   return false
  },item.manualSkip?l10n("Reprendre ce PDF"):remaining.length>1?'PDF suivant':l10n("Voir le résumé"))
 const root=q('.intake-review')
 const viewer=ctx.preview=mountPdfViewer(root,{
  count:item.count,settings:item.zoomSettings??={},
  render:(n,signal)=>previewPage(item.file,n,signal,2400),
  onPage:n=>{
   item.previewPage=n
   const info=root.querySelector('[data-page-warning]')
   const warning=item.alerts?.get(n)
   if(info)info.textContent=warning?`${l10n("Page")} ${n} · ${recognized(warning,redactionModels(S.data.documentModels))?l10n("Page reconnue par le Conseil."):warning.message}`:''
  }
 })
 const refresh=()=>{
  if(ctx.proofTarget){
   q('[data-proposal]').innerHTML=proofForm(ctx.proofTarget,item)
   q('[name=amount]').inputMode='decimal'
   impact(ctx,item)
   return
  }
  q('[data-intake-help]').textContent=a.workComparison?'':item.type==='document'?
   (item.existing?l10n("Pour ajouter une fiche, choisissez son type ci-dessus."):l10n("Vous pourrez créer une fiche depuis Documents → Détails → Analyser cette version.")):
   (item.existing?l10n("Vérifiez les champs préremplis avant de lier cette fiche au PDF."):l10n("Vérifiez les champs préremplis. « Compléter plus tard » conserve uniquement le PDF."))
  q('[data-kind-action]').innerHTML=choiceActions(item)
  q('#intake-posts').innerHTML=choices(exerciseCategories(item.type))
  q('[data-proposal]').innerHTML=formContent(item)
  setupRows(root,viewer.show)
  for(const el of root.querySelectorAll('[name=amount],[name=total]'))el.inputMode='decimal'
  if(['expense','statement'].includes(item.type))for(const el of root.querySelectorAll('[name=date]')){
   const ex=S.data.view.exercise
   if(ex.start)el.min=ex.start
   if(ex.end)el.max=ex.end
  }
  impact(ctx,item)
 }
 const setKind=kind=>{
  if(!permittedType(item,kind))return
  remember(item)
  const generic=item.copy&&a.title===copyTitle(item,ctx.year)
  item.type=kind
  item.deferred=kind==='document'
  item.contractSelected=kind==='contract'
  q('[name=kind]').value=kind
  if(generic&&q('[name=docTitle]'))q('[name=docTitle]').value=a.title=copyTitle(item,ctx.year)
  refresh()
 }
 const skip=document.createElement('button')
 skip.type='button';skip.textContent=l10n("Écarter ce PDF");skip.dataset.intake='skip'
 skip.title=l10n("Retirer ce PDF de la sélection. Aucun fichier ne sera effacé.")
 skip.className='button-danger'
 skip.onclick=()=>{
  if(!ctx.proofTarget)remember(item)
  omit(ctx,item)
 }
 q('footer').prepend(skip)
 if(item.risks?.length){
  q('footer .primary').disabled=true
  q('footer .primary').hidden=true
  q('[data-intake=reread]')?.closest('.intake-line').setAttribute('hidden','')
  q('[data-reread]')?.setAttribute('hidden','')
 }
 previousPdf(ctx,item)
 root.oninput=e=>{
  if(ctx.proofTarget&&e.target.matches('input:not([type=checkbox],[data-pageno])')){
   q('[name=reviewPrivacy]').checked=false
   if(q('[name=reviewGroup]'))q('[name=reviewGroup]').checked=false
  }
  if(!e.target.matches('[name=kind],[data-pageno]'))impact(ctx,item)
 }
 root.onchange=e=>{
  if(e.target.name==='kind'){item.kindChosen=true;setKind(e.target.value)}
  if(e.target.name==='page')viewer.show(Number(e.target.value))
 }
 root.onclick=e=>{
  const btn=e.target.closest('button')
  if(!btn)return
  const k=btn.dataset.intake
  if(k==='redirect')return redirectReview(ctx,item)
  if(k==='modelKind'){
   const rule=item.model?.kind?.rule
   if(rule?.enabled&&permittedType(item,rule.type)){item.model.kind.used=true;item.kindChosen=true;setKind(rule.type)}
   return
  }
  if(btn.dataset.accountModel!==undefined){
   remember(item)
   chooseAccount(item,Number(btn.dataset.accountModel))
   refresh()
   return
  }
  if((k==='showSimilar'||k==='showWorks')&&q('.statement-list')){
   q('.statement-list')?.showGroup(k==='showWorks'?'work':'similar')
   return
  }
  if(k==='showWorks'){
   const row=q('[name=workTitle]')?.closest('[data-intake-row]')
   if(row){
    row.scrollIntoView({block:'start'})
    viewer.show(Number(row.querySelector('[name=page]').value))
   }
   return
  }
  if(k==='complete'||k==='defer'){
   item.kindChosen=k==='complete'
   setKind(k==='defer'?'document':a.type)
   const focus=q('[data-proposal] input:invalid')||q('[name=kind]')
   focus.focus({preventScroll:true})
   return
  }
  if(btn.dataset.reportPage){
   viewer.show(Number(btn.dataset.reportPage))
   q('[data-sheet]').scrollIntoView({block:'nearest'})
   return
  }
  if(k==='copy'&&!item.existing){
   if(!ctx.proofTarget)remember(item)
   prepareCopy(ctx,item,()=>reviewNext(ctx,item))
   return
  }
  if(k==='examine'||btn.dataset.uncertainPage){
   const next=item.risks.indexOf(item.previewPage)+1
   viewer.show(Number(btn.dataset.uncertainPage)||item.risks[next]||item.risks[0])
   q('.pdf-viewer').scrollIntoView({block:'nearest'})
   q('[data-pageno]').focus({preventScroll:true})
  }
  if(btn.dataset.showpage!==undefined)viewer.show(Number(q(`[data-intake-row="${Number(btn.dataset.showpage)}"] [name=page]`).value))
  if(k==='reread')reread(ctx,item)
  if(k==='add'||btn.dataset.remove!==undefined){
   remember(item)
   if(k==='add')a.drafts[item.type].push({page:Number(q('[data-pageno]').value)||1,type:'Facture'})
   else a.drafts[item.type].splice(Number(btn.dataset.remove),1)
   refresh()
   if(k==='add'){
    const row=[...root.querySelectorAll('[data-intake-row]')].at(-1)
    const entry=row?.closest('[data-entry]')
    if(entry)entry.open=true
    row?.querySelector('input')?.focus()
   }
  }
 }
 refresh()
 if(item.selectionText&&q('[data-select-pages]'))q('[data-select-pages]').value=item.selectionText
 viewer.show(item.previewPage||item.risks?.[0]||a.drafts[item.type][0]?.page||a.sourcePage||1)
 q('.intake-data').scrollTop=item.formScroll||0
 root.scrollTop=item.panelScroll||0
 dialog().scrollTop=0
}
async function showReportPage(ctx,item,btn){
 const box=btn.closest('.intake-report').querySelector('[data-report-preview]')
 const page=item.analysis.figures?.page||1
 box.hidden=!box.hidden
 btn.setAttribute('aria-expanded',String(!box.hidden))
 btn.textContent=box.hidden?`${l10n("Voir p.")} ${page} ↗`:l10n("Masquer la page")
 btn.setAttribute('aria-label',box.hidden?`${l10n("Afficher le rapport page")} ${page}`:l10n("Masquer la page"))
 if(box.hidden||box.hasChildNodes())return
 box.textContent=l10n("Ouverture de la page…")
 try{
  const canvas=await previewPage(item.file,page,ctx.abort.signal)
  canvas.setAttribute('aria-label',(l10n("Rapport du Conseil · page")+" ")+page)
  if(box.isConnected)box.replaceChildren(canvas)
 }catch{box.textContent=l10n("Aperçu indisponible. Vérifiez le PDF d’origine.")}
}
function recap(ctx,notice=''){
 // Les justificatifs précèdent les budgets. Le vote révisé succède au vote initial.
 const order=x=>x.payload.vote?.version==='Révisé'?2:x.payload.vote?1:0
 const items=ctx.batch.filter(pending).sort((a,b)=>order(a)-order(b))
 if(!items.length)return finish(ctx)
 // Un seul justificatif peut couvrir la somme de plusieurs tickets.
 // Le contrôle générique s'applique aux rattachements unitaires.
 const group=ctx.proofTarget&&items[0].analysis.proofGroup
 const alerts=group?groupAlerts(ctx.proofTarget,items):checkSelection(items)
 const learning=alerts.size?[]:learningChoices(items)
 const revision=S.data.view.exercise.rev
 const count=items.length
 const info=ctx.batch.filter(x=>x.done).length
 const view=S.data.view
 const confirmYear=alreadyStarted(view)
 const n=rows('document').length
 const existing=n?`${n} ${l10n("PDF déjà enregistré")}${n>1?'s':''}`:l10n("Exercice déjà renseigné")
 const confirmLabel=`${existing}${l10n(". Je confirme l’ajout à l’exercice")} ${ctx.year}.`
 const text=info?`${info} ${l10n("PDF déjà enregistré")}${info>1?'s':''}${l10n(". Relisez les pièces restantes avant de continuer.")}`:
  l10n("Rien n’a encore été enregistré. Vous pouvez corriger ou écarter chaque pièce.")
 modal(l10n("Résumé avant intégration"),`<div class="intake-progress intake-recap">
  ${destination(view)}
  <b>${count} ${trHtml("PDF à intégrer")}</b>
  <p>${text}</p>${notice?`<div role="alert" class="intake-alert">${esc(notice)}</div>`:''}
  ${alerts.size?`<div role="alert" class="intake-alert">${trHtml("Corrigez ou écartez les pièces signalées avant de valider.")}</div>`:forecast(items)}
  ${items.map(x=>reviewCard(x,ctx.batch.indexOf(x),alerts.get(x))).join('')}
  ${group?groupSummary(items):''}
  ${learningPanel(learning)}
  ${outcomes({batch:ctx.batch.filter(x=>!pending(x))},ctx.batch)}
  <small>${trHtml("En validant, vous confirmez le caractère collectif des pièces. Chaque PDF et ses fiches seront enregistrés ensemble dans le brouillon. Aucune publication automatique.")}</small>
  ${confirmYear?`<div class="intake-check-year">${field('confirmYear',confirmLabel,false,'checkbox',true)}</div>`:''}
 </div>`,async(_values,form)=>{
  if(alerts.size||ctx.busy)return false
  if(confirmYear&&!form.elements.confirmYear.checked)return false
  if(revision!==S.data.view.exercise.rev){recap(ctx,l10n("L’exercice a changé. Vérifiez les nouveaux totaux."));return false}
  collectLearning(form,items,learning)
  await integrate(ctx,items,form,revision)
  return false
 },group?(l10n("Rattacher aux")+" ")+group.rows.length+' tickets':ctx.proofTarget?l10n("Rattacher la facture"):(l10n("Intégrer en")+" ")+ctx.year)
 q('footer .primary').disabled=alerts.size>0
 previousPdf(ctx)
 allowReconsider(ctx)
 q('.intake-recap').onclick=e=>{
  if(ctx.busy)return
  const b=e.target.closest('button')
  if(!b)return
  if(b.dataset.reportSource!==undefined)return showReportPage(ctx,items[Number(b.dataset.reportSource)],b)
  if(b.dataset.revise!==undefined)reviewNext(ctx,ctx.batch[Number(b.dataset.revise)])
  if(b.dataset.omit!==undefined){
   const item=ctx.batch[Number(b.dataset.omit)]
   item.skipped=true;item.manualSkip=true;item.status=l10n("Écarté avant validation")
   recap(ctx,notice)
  }
 }
 dialog().scrollTop=0
}
async function integrate(ctx,items,form,revision){
 const current=()=>ctx.year===S.id&&ctx.year===S.data.view?.exercise.id&&ctx.user===S.data.user.id&&canEdit()&&!S.locked
 if(!current())throw Error(l10n("Exercice ou session modifié. Rouvrez l’import."))
 if(items.some(item=>!permittedType(item,item.payload.type)))throw Error(l10n("Une fonctionnalité ou une période a changé. Vérifiez les pièces avant l’import."))
 ctx.busy=true
 const cancel=e=>e.preventDefault()
 dialog().addEventListener('cancel',cancel)
 const bar=document.createElement('div')
 bar.className='intake-saving'
 bar.innerHTML=`<div class="intake-line"><b></b><small></small></div>
  <progress aria-label="${trHtml("Intégration à l’exercice")}" value="0" max="${items.length+1}"></progress>
  <span role="status"></span>`
 form.prepend(bar)
 const panel=form.querySelector('.intake-recap')
 panel.inert=true
 const buttons=dialog().querySelectorAll('button:not(:disabled)')
 for(const b of buttons)b.disabled=true
 let notice='',n=0
 try{
  for(const item of items){
   if(!current()){notice=l10n("Session ou exercice modifié. Relancez l’import des documents restants.");break}
   bar.querySelector('b').textContent=`PDF ${n+1} ${l10n("sur")} ${items.length} · ${item.file.name}`
   bar.querySelector('span').textContent=`${l10n("Vérification des doublons et enregistrement ·")} ${types[item.type].toLocaleLowerCase('fr')}`
   try{
    const saved=await api('documentApply',{...item.payload,confirm:true,rev:revision},item.existing?null:item.file)
    revision=saved.rev
    item.done=true
    await item.copySource?.reviewDraft?.journal?.forget()
    if(item.type==='document'&&item.analysis.type!=='document')item.resume=saved.document
    item.status=saved.linked?l10n("Justificatif lié au ticket existant"):saved.count?`${types[item.type]} · ${saved.count} fiche${saved.count>1?'s':''}`:l10n("Classé en interne")
    if(saved.linked&&saved.count>1)item.status=(l10n("Facture liée à")+" ")+saved.count+' tickets'
    if(!saved.linked&&item.type==='expense'){
     const [d]=item.payload.items
     item.status=`${d.type} ${d.reference} · ${money(amountInCents(d.amount))} · p. ${d.page}`
    }
    if(item.payload.learn?.length){
     const n=item.payload.learn.length
     item.status+=' · '+n+(n===1?(" "+l10n("suggestion enregistrée")):(" "+l10n("suggestions enregistrées")))
    }
    if(item.payload.redactionRules?.some(r=>!r.rev))item.status+=(" "+l10n("· Correction de masquage mémorisée"))
    if(saved.count===1&&!ctx.proofTarget)item.edit='form:'+saved.kind+':'+saved.ids[0]
    if(saved.linked&&ctx.proofTarget&&S.page==='expense')S.savedExpense={year:ctx.year,id:ctx.proofTarget.id,attached:true}
    bar.querySelector('progress').value=++n
    bar.querySelector('small').textContent=`${n} ${l10n("intégré")}${n>1?'s':''}`
   }catch(error){
    if(error.duplicate){
     item.status=(l10n("Déjà présent ·")+" ")+error.duplicate.title
     item.duplicate=error.duplicate;item.skipped=true
     notice=l10n("Un autre membre a déjà déposé ce PDF. Vérifiez les documents restants.")
    }else if(error.staleRedaction&&item.copySource&&item.redactionRules?.length){
     const source=item.copySource
     resetCorrections(source.reviewDraft,item.copy,item.redactionRules,undefined,source.file.originalPages)
     item.risks=item.stalePages=item.redactionRules.map(r=>r.page)
     for(const n of item.risks)item.reviewedAlerts.delete(n)
     item.previewPage=item.risks[0]
     item.redactionRules=[]
     item.privacy=false
     item.payload=null
     item.error=notice=error.message
    }else if(error.staleModel){
     item.error=error.message
     discardSuggestions(item)
     item.payload=null
     notice=error.message
    }else if(error.stale)notice=l10n("Un autre membre a modifié l’exercice. Relisez le résumé actualisé avant de confirmer.")
    else{
     item.error=error.status?error.message:l10n("Connexion interrompue. Vérifiez la bibliothèque avant de réessayer.")
     notice=(l10n("Import interrompu sur")+" ")+item.file.name+l10n(". Les PDF déjà intégrés sont conservés.")
    }
    break
   }
  }
  bar.querySelector('b').textContent=(l10n("Exercice")+" ")+ctx.year
  bar.querySelector('span').textContent=l10n("Recalcul des indicateurs et préparation du bilan")
  try{
   await S.load()
   bar.querySelector('progress').value=items.length+1
  }catch{
   finish(ctx,l10n("Impossible de relire le brouillon. Actualisez la page pour vérifier les enregistrements avant toute nouvelle tentative."))
   return
  }
 }finally{
  dialog().removeEventListener('cancel',cancel)
  for(const b of buttons)b.disabled=false
  panel.inert=false
  bar.remove()
  ctx.busy=false
 }
 if(!current())return finish(ctx,l10n("La session ou l’exercice a changé. Rouvrez la bibliothèque."))
 const stale=items.find(item=>!item.done&&!item.skipped&&!item.payload&&item.error)
 if(stale)return reviewNext(ctx,stale)
 recap(ctx,notice)
}
