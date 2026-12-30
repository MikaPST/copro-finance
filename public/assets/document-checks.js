import {t as l10n, trHtml, formatText} from './i18n.js'
import {state as S,button,canEdit,api,esc,date,money,modal,url,notify,enabled} from './ui.js'
import {analyzePdf} from './syndic-review.js'
import {fingerprint} from './document-reader.js'

// Ne proposer que les décisions de la période visée par la résolution.
function neighbours(exercise,years){
 const available=years.filter(y=>y.state!=='Archivé'&&y.id!==exercise.id)
 return [available.filter(y=>y.end<exercise.start).sort((a,b)=>b.end.localeCompare(a.end))[0],
  available.filter(y=>y.start>exercise.end).sort((a,b)=>a.start.localeCompare(b.start))[0]].filter(Boolean)
}
const matches=(p,e)=>p?.start===e.start&&p.end===e.end
export function otherDecisions(pdf,name,exercise,years=[]){
 return neighbours(exercise,years).flatMap(e=>{
  const a=analyzePdf(pdf,name,e,[],[])
  if(a.type!=='meeting'||a.confidential)return []
  if(e.end<exercise.start&&matches(a.approval,e))return [{kind:'approval',target:e.id,label:'Approbation des comptes'}]
  if(e.start>exercise.end&&a.decisions?.some(p=>!p.revision&&matches(p,e)))return [{kind:'initial',target:e.id,label:'Budget initial'}]
  return []
 })
}

export function decisionNotice(related=[]){
 if(!canEdit()||!S.data.view?.records?.document?.some(r=>['Budget','Relevé de dépenses','Réunion'].includes(r.data.category)))return ''
 const links=related.map(item=>`${trHtml(item.label)} · ${esc(item.target)}`)
 return `<aside class="guide-hint"><div><strong>${links.length?trHtml('Votes repérés dans un autre exercice'):trHtml('Votes et dates des documents')}</strong>
 <p>${links.length?links.join(' · ')+'. '+trHtml('Ouvrez l’exercice concerné pour comparer les pièces.'):trHtml('Comparez les dates d’édition, les votes des AG voisines et les travaux avec cet exercice. Chaque correction reste à confirmer.')}</p></div>
 ${button('checkDocuments',l10n('Vérifier les votes et les dates'),'review')}</aside>`
}

export function candidates(a,view,doc,sourceYear){
 const {exercise:e,totals:t}=view
 const local=e.id===sourceYear.id,d=doc.data
 if(a.confidential||view.library?.restricted?.[d.file])return []
 if(local&&a.editionDate&&a.editionDate!==d.date&&
   ((a.type==='statement'&&d.category==='Relevé de dépenses')||(a.type==='budget'&&d.category==='Budget'))){
  return [{kind:'date',date:a.editionDate,before:d.date||''}]
 }
 if(a.type!=='meeting'||d.category!=='Réunion'||!a.date)return []
 const items=[]
 if(e.actual_status!=='Approuvé'&&matches(a.approval,e)&&(local||sourceYear.start>e.end)){
  const p=a.approval
  const error=p.amount!==t.budgets[1]||p.budget!==t.referenceAmount?l10n('Les charges ou le budget diffèrent du PV. Vérifiez le détail des comptes.'):''
  items.push({kind:'approval',date:a.date,...p,error})
 }
 for(const p of a.decisions||[]){
  if(local&&p.end===e.end&&p.start&&p.start!==e.start&&p.amount===t.referenceAmount&&t.budgets[4]==null){
   items.push({kind:'period',...p,error:l10n('Dates différentes. Contrôlez la période avec le syndic avant de rattacher le vote dans le brouillon.')})
   continue
  }
  if(p.revision||t.budgets[0]!=null||t.budgets[2]==null||!matches(p,e)||(!local&&sourceYear.end>=e.start))continue
  items.push({kind:'initial',date:a.date,...p})
 }
 if(local&&a.work&&enabled('work')){
  const pending=(view.records.work||[]).filter(r=>r.data.title===a.work.title)
  if(pending.length===1&&pending[0].rev===1&&pending[0].data.status==='À étudier'&&pending[0].data.amount==null)
   items.push({kind:'work',...a.work,project:pending[0].id})
 }
 return items
}

function showChecks(view,results,skipped){
 const {exercise:e}=view
 const draft=e.state==='Brouillon'
 const allowed=[]
 const cards=results.map(({change:c,title},i)=>{
  const label={
   date:`${l10n('Date d’édition du PDF')} · ${date(c.before)} → ${date(c.date)}`,
   period:formatText('Début du budget · {minutes} dans le PV, {year} dans l’exercice',{minutes:date(c.start),year:date(e.start)}),
   work:c.title+' · '+formatText('{cost} + {fee} d’honoraires = {amount}',{cost:money(c.cost),fee:money(c.fee),amount:money(c.amount)}),
   approval:formatText('Approbation des comptes · charges {amount} · budget {budget}',{amount:money(c.amount),budget:money(c.budget)}),
   initial:formatText('Budget initial · {amount} avant révision',{amount:money(c.amount)})
  }[c.kind]
  const details={date:l10n('La date des écritures et celle du vote restent inchangées.'),work:l10n('Compléter le chantier existant sans ajouter de dépense.'),
   period:formatText('Le total voté de {amount} correspond au budget de référence.',{amount:money(c.amount)}),
   approval:l10n('Confirmer le statut « Approuvé » après vérification des comptes et du vote.')+(c.sourceYear!==e.id?' '+l10n('La réunion sera référencée dans cet exercice.'):''),
   initial:l10n('Conserver uniquement le total voté, sans créer de lignes par poste.')}[c.kind]
  const error=c.error||(c.kind!=='date'&&results.filter(r=>r.change.kind===c.kind).length>1?l10n('Plusieurs votes possibles. Vérifiez les PV avant de poursuivre.'):
   c.kind==='approval'&&!S.data.user.admin?l10n('Seul un administrateur peut confirmer l’approbation.'):'')
  const urlPdf=url('pdf',{exercise:c.sourceYear,file:c.id,version:c.file})
  const refs=[...new Set([c.page||1,c.decisionPage,c.feePage].filter(Boolean))]
  const choose=draft&&!error
  if(choose)allowed.push(i)
  return `<section class="intake-report"><strong>${esc(label)}</strong><p>${esc(title)} · ${esc(c.sourceYear)}
   ${refs.map(n=>`<a target="_blank" rel="noopener" class="stored-vote" href="${esc(urlPdf)}#page=${n}">p. ${n} ↗</a>`).join(' ')}</p>
   <p>${esc(details)} ${c.sourceYear!==e.id?trHtml('Une copie privée du PV sera rattachée à cet exercice si nécessaire.'):''}</p>
   ${error?`<p class="intake-alert">${esc(error)}</p>`:''}
   ${choose?`<label><input type="checkbox" name="check${i}"> ${trHtml('J’ai vérifié cette proposition et je la confirme.')}</label>`:''}</section>`
 }).join('')
 modal(l10n('Votes et dates')+' · '+e.id,`${!draft?'<p class="intake-info">'+trHtml('Consultation seule. Pour enregistrer une correction, remettez la version de travail en brouillon dans Exercices.')+'</p>':''}
 ${skipped?'<p class="intake-alert">'+trHtml('Certains documents n’ont pas pu être relus. Relancez le contrôle avant de conclure.')+'</p>':''}
 ${cards||'<p>'+trHtml('Aucune nouvelle correction proposée pour les pièces relues.')+'</p>'}
 ${allowed.length?'<p>'+trHtml('Seules les propositions cochées seront enregistrées dans le brouillon. Aucune publication.')+'</p>':button('close','Fermer')}`,
 allowed.length?async(_,form)=>{
  if(S.id!==e.id||S.data.view!==view||!canEdit())throw Error(l10n('Relancez la vérification de cet exercice.'))
  const changes=allowed.filter(i=>form.elements['check'+i].checked).map(i=>results[i].change)
  if(!changes.length)throw Error(l10n('Cochez au moins une correction vérifiée.'))
  if(changes.length>24)throw Error(l10n('Enregistrez au maximum 24 corrections à la fois.'))
  await api('documentReconcile',{destination:e.id,rev:e.rev,confirmed:true,changes})
  await S.load()
  notify(l10n('Corrections enregistrées dans le brouillon.'))
 }:null,l10n('Enregistrer ma sélection'))
}

export async function checkDocuments(){
 if(!canEdit())return
 const view=S.data.view,e=view.exercise
 const controller=new AbortController(),signal=controller.signal
 modal(l10n('Vérifier les votes et les dates'),`<p data-check-doc></p><p data-step role="status">${trHtml('Recherche des pièces…')}</p>${button('close','Annuler')}`)
 const dialog=document.querySelector('#dialog'),step=dialog.querySelector('[data-step]')
 dialog.addEventListener('close',()=>controller.abort(),{once:true})
 const active=()=>!signal.aborted&&dialog.open&&step.isConnected&&S.data.view===view&&S.id===e.id
 const results=[],seen=new Set()
 let skipped=false
 try{
  const {storedPdf,readWithProgress}=await import('./document-intake.js')
  const queue=(view.records.document||[]).filter(r=>!view.library?.restricted?.[r.data.file]&&['Réunion','Budget','Relevé de dépenses'].includes(r.data.category)).map(doc=>[e,doc])
  for(const y of neighbours(e,S.data.years)){
   if(!active())return
   const {documents}=await api('documentCatalog',null,null,{exercise:y.id})
   for(const data of documents)if(data.category==='Réunion')queue.push([y,{id:data.id,data}])
  }
  for(const [index,[year,doc]] of queue.entries()){
   if(!active())return
   dialog.querySelector('[data-check-doc]').textContent=`${index+1} / ${queue.length} · ${year.id} · ${doc.data.title}`
   let pdf
   try{
    const file=await storedPdf(doc,signal,year.id),hash=await fingerprint(file)
    if(seen.has(hash))continue
    pdf=await readWithProgress(file,step,signal)
    const a=analyzePdf(pdf,file.name,e,[],[])
    seen.add(hash)
    for(const c of candidates(a,view,doc,year))results.push({title:doc.data.title,change:{
     ...c,sourceYear:year.id,id:doc.id,file:doc.data.file,hash,pages:pdf.count
    }})
   }catch{skipped=true}finally{pdf?.close()}
  }
  if(active())showChecks(view,results,skipped)
 }catch(err){
  if(active())modal(l10n('Vérification interrompue'),`<p>${esc(err.message)}</p>${button('close','Fermer')}`)
 }
}
