import {state as S,rows,esc,date,money,icon} from './ui.js'
import {amountInCents} from './expense-form.js'
import {types,key} from './document-analysis.js'
import {pageMap} from './collective-review.js'
import {redactionSummary} from './redaction-memory.js'
import {versions,ratio,monthly,votable,difference as compare} from './dashboard-model.js'

const isJob=d=>d.work||d.workTitle
const charge=d=>!d.attach&&d.type!=='Provision'&&!isJob(d)
const sum=list=>list.reduce((total,d)=>total+amountInCents(d.amount),0)
const line=(name,value)=>`<div><span>${esc(name)}</span><b>${esc(value)}</b></div>`
const display=n=>n==null?'Non renseigné':money(n)
const percent=n=>n==null?'Non renseigné':n.toLocaleString('fr-FR',{maximumFractionDigits:2})+' %'
const difference=(a,b,format=display)=>a===b?format(a):format(a)+' → '+format(b)
const period=(x)=>x.date?date(x.date):''
const work=id=>rows('work').find(w=>w.id===id)?.data.title||''
export const pending=x=>x.payload&&!x.skipped&&!x.done

export function reportComparison(a,reference,actual,source=null){
 const f=a.figures
 const page=f?.page||1
 const tag=source?`data-report-source="${source.index}" aria-expanded="false"`:`data-report-page="${page}"`
 const compareLine=(label,n,other)=>{
  if(n==null)return ''
  const mismatch=other!=null&&other!==n
  const message=other==null?'À rapprocher':mismatch?money(other)+' '+(source?'après import':'dans le brouillon'):'Concorde'
  return `<div class="report-amount"><span>${label}</span><b>${money(n)}</b><span class="${mismatch?'differs':other!=null?'agrees':''}">${esc(message)}</span></div>`
 }
 return `<section class="intake-report">
  <div class="intake-line"><strong>${icon('review')} Rapport du Conseil · ${esc(S.id)}</strong>
   <button type="button" ${tag} aria-label="Afficher le rapport page ${page}">Voir p. ${page} ↗</button></div>
  ${source?`<small>${esc(source.title)}</small><div data-report-preview hidden></div>`:''}
  ${f&&!f.warning?`${compareLine('Budget',f.budget,reference)}${compareLine('Dépenses',f.expense,actual)}
   ${f.delta!=null?`<div class="report-amount"><span>${f.delta>0?'Dépassement':f.delta<0?'Sous le budget':'Écart'}</span><b>${money(Math.abs(f.delta))}</b></div>`:''}`:
   `<p>${esc(f?.warning||'Aucun total annuel certain pour la période sélectionnée.')}</p>`}
  <p>Chiffres de contrôle uniquement. Ce rapport ne crée ni dépense ni budget.</p>
 </section>`
}

// Une version budgétaire pour l’exercice entier, selon la priorité de Finance::referenceIndex.
export function forecast(items){
 const {budgets,referenceAmount,works}=S.data.view.totals
 const projected=[...budgets]
 const entries=items.filter(x=>['expense','statement'].includes(x.type)).flatMap(x=>x.payload.items)
 const current=entries.filter(charge)
 const jobs=entries.filter(d=>!d.attach&&d.type!=='Provision'&&isJob(d))
 const provisions=entries.filter(d=>!d.attach&&d.type==='Provision')
 const corrected=budgets[1]!=null&&!rows('expense').some(r=>charge(r.data))&&current.length>0
 if(current.length)projected[1]=(corrected?0:budgets[1]??0)+sum(current)
 for(const x of items.filter(x=>x.type==='budget'))projected[versions.indexOf(x.payload.items[0].version)]=sum(x.payload.items)
 for(const x of items){
  const vote=x.payload.vote||x.payload.budgetLink?.vote
  if(!vote)continue
  if(x.payload.budgetLink?.reclassifyInitial){
   projected[2]=projected[0]
   projected[0]=null
  }
  projected[4]=vote.amount
  if(['Voté','Proposé'].includes(vote.version))projected[0]=vote.amount
  if(vote.proposal)projected[3]=vote.amount
 }
 const ref=[2,4,0].find(i=>projected[i]!=null)
 const reference=projected[ref]
 const effect=[]
 for(const i of [0,2,3,4]){
  if(projected[i]!==budgets[i])effect.push(line('Budget '+versions[i].toLocaleLowerCase('fr'),difference(budgets[i],projected[i])))
 }
 const voted=items.filter(x=>x.payload.work).map(x=>x.payload.work)
 if(voted.length)effect.push(line('Travaux votés à ajouter, hors dépenses',money(sum(voted))))
 const message=corrected?'La première saisie détaillée remplacera le total de synthèse. Vérifiez que toutes les écritures sont reprises.':''
 if(current.length)effect.push(line('Charges courantes',difference(budgets[1],projected[1])))
 if(jobs.length)effect.push(line('Dépenses de travaux',difference(works,(works??0)+sum(jobs))))
 if(reference!==referenceAmount&&reference!=null)effect.push(line('Budget de référence · '+versions[ref],difference(referenceAmount,reference)))
 if(current.length){
  const exercise=S.data.view.exercise
  const existing=rows('expense').map(r=>r.data).filter(charge)
  const after=[...existing,...current.map(d=>({...d,amount:amountInCents(d.amount)}))]
  for(const [scope,label] of [['before','Parking avant répartition'],['net','Parking net'],['residence','Électricité de la résidence']]){
   const old=monthly({exercise,current:existing},scope).total
   const total=monthly({exercise,current:after},scope).total
   if(old!==total)effect.push(line(label,difference(old,total)))
  }
 }
 if((current.length||reference!==referenceAmount)&&reference!=null&&projected[1]!=null){
  effect.push(line('Écart au budget',difference(compare(budgets[1],referenceAmount).delta,compare(projected[1],reference).delta)))
  if(reference)effect.push(line('Budget consommé',difference(ratio(budgets[1],referenceAmount),ratio(projected[1],reference),percent)))
 }
 if(provisions.length)effect.push(line('Provisions hors dépenses',money(sum(provisions))))
 if(!current.length&&!jobs.length)effect.push(line('Dépenses','Inchangées'))
 for(const x of items){
  const proof=x.type==='meeting'&&x.analysis?.approval
  if(!proof)continue
  const agrees=proof.amount===projected[1]&&proof.budget===reference
  effect.push(line('Approbation · PV p. '+proof.page+' et '+proof.decisionPage,agrees?'Montants concordants · à confirmer':'Montants différents ou incomplets'))
  effect.push('<p>Le statut des comptes reste à vérifier par l’administrateur après l’import.</p>')
 }
 const decisions=items.filter(x=>x.type==='meeting').flatMap(x=>x.analysis?.decisions||[])
 if(decisions.length&&!items.some(x=>x.payload.vote||x.payload.budgetLink)){
  for(const d of decisions)effect.push(line('Vote repéré · PV p. '+d.page,money(d.amount)+' · à rapprocher'))
  effect.push('<p>Le PV seul ne détaille pas les postes. Utilisez « Compléter les indicateurs » dans Documents pour relire le budget correspondant. Vérifiez le vote avant de le rattacher.</p>')
 }else if(!current.length&&!items.some(x=>x.type==='budget'||x.payload.budgetLink||x.analysis?.approval)&&(reference==null||projected[1]==null)){
  effect.push('<p>Ce lot ne renseigne ni le budget ni les dépenses courantes. Pour ces indicateurs, ajoutez le budget par poste et l’état des dépenses.</p>')
 }
 const checks=items.map((x,index)=>x.type==='document'&&x.analysis?.council?
  reportComparison(x.analysis,reference,projected[1],{index,title:x.payload.title||x.file.name}):'').join('')
 return `<div class="intake-forecast"><h3>Effet prévu sur les indicateurs</h3>${effect.join('')}</div>${checks}
  ${message?`<div class="intake-alert">${message}</div>`:''}`
}

export function changedProof(item){
 const {pv,page,amount,revision,decisionPage,start,end}=item.vote
 if(pv.skipped||pv.risks?.length||pv.type!=='meeting'||!pv.analysis?.decisions?.some(d=>d.page===page&&d.amount===amount&&
  d.revision===revision&&d.decisionPage===decisionPage&&d.start===start&&d.end===end))
  return 'Le procès-verbal a changé ou a été écarté. Revoyez ce budget.'
 if(item.proposal){
  const {doc,page}=item.proposal
  if((doc.skipped&&!doc.support)||doc.risks?.length||doc.type!=='document'||!doc.analysis?.proposals?.some(p=>p.page===page&&p.amount===amount))
   return 'Le rapport préparatoire a été écarté ou reclassé. Revoyez ce budget.'
 }
}

const referenceCode=ref=>String(ref||'').trim().toUpperCase()
export function samePrintedCode(ticket,invoice){
 return !!referenceCode(ticket.ledgerReference)&&referenceCode(ticket.ledgerReference)===referenceCode(invoice.reference)&&
  key(ticket.supplier)===key(invoice.supplier)
}
// Un numéro récurrent (p. ex. un abonnement) ne suffit pas à lui seul.
// Les lignes déjà ventilées entre comptes doivent être additionnées par date.
export function ledgerOverlap(invoice,tickets){
 if(invoice.type!=='Facture'||invoice.ledgerReference||!invoice.reference)return []
 const days=new Map()
 for(const r of tickets){
  if(r.type!=='Facture'||!samePrintedCode(r,invoice))continue
  if(!days.has(r.date))days.set(r.date,[])
  days.get(r.date).push(r)
 }
 return [...days.values()].filter(group=>group[0].date===invoice.date||
  group.reduce((n,r)=>n+r.amount,0)===invoice.amount).flat()
}

// Une référence commune à deux PDF ou un budget concurrent doivent être résolus avant l’envoi.
export function checkSelection(items){
 const alerts=new Map()
 const tickets=rows('expense').map(r=>r.data)
 const seenVersions=new Set(versions.filter((_,i)=>S.data.view.totals.budgets[i]!=null))
 const links=items.filter(x=>x.payload.budgetLink||x.payload.vote)
 for(const item of items){
  const put=msg=>{if(!alerts.has(item))alerts.set(item,msg)}
  const data=item.payload.items
  if(item.error)put(item.error)
  if(item.risks?.length||item.copy&&!item.payload.copy?.reviewed)put('Vérifiez les pages ou écartez le PDF avant de continuer.')
  if(links.includes(item)&&links.length>1&&!(links.length===2&&links.some(x=>x.payload.vote?.version==='Initial')&&links.some(x=>x.payload.vote?.version==='Révisé')))
   put('Plusieurs votes à rattacher. Vérifiez le dernier budget adopté et sa ventilation.')
  if(item.payload.budgetLink){
   const t=votable(S.data.view.totals),v=item.payload.budgetLink.vote
   const reclassify=item.payload.budgetLink.reclassifyInitial&&t?.version==='Initial'&&v.version==='Révisé'
   if(t?.amount!==v.amount||(!reclassify&&t?.version!==v.version)||items.some(x=>x.type==='budget'))
    put('Le budget de référence a changé. Vérifiez le vote après l’import.')
  }
  if(item.payload.vote){
   const warning=changedProof(item)
   if(warning)put(warning)
  }
  if(item.type==='budget'){
   const v=data[0].version
   if(seenVersions.has(v))put(`Budget « ${v} » déjà présent dans l’exercice ou la sélection.`)
   seenVersions.add(v)
   if(new Set(data.map(d=>key(d.category))).size!==data.length)put('Plusieurs lignes portent le même poste budgétaire.')
  }
  if(!['expense','statement'].includes(item.type))continue
  const printed=item.type==='statement'?data.filter(d=>d.ledgerReference).map(d=>({...d,amount:amountInCents(d.amount)})):
   tickets.filter(d=>d.ledgerReference)
  if(item.type==='statement'&&tickets.some(t=>ledgerOverlap(t,printed).length))
   put('Une facture semble déjà comptabilisée séparément. Vérifiez le relevé et le ticket avant de continuer.')
  for(const d of data){
   if(d.attach){
    const target=rows('expense').find(r=>r.id===d.attach)?.data
    if(!target||target.amount!==amountInCents(d.amount)||key(target.supplier)!==key(d.supplier)||
     (key(target.reference)!==key(d.reference)&&target.date!==d.date&&!samePrintedCode(target,d)))put('Le ticket à rattacher a changé. Vérifiez le justificatif.')
    continue
   }
   const amount=amountInCents(d.amount)
   if(item.type==='expense'&&ledgerOverlap({...d,amount},printed).length)
    put('Cette facture figure déjà sur le relevé. Rattachez son PDF depuis le ticket dans Dépenses.')
   for(const r of tickets){
    if(key(d.supplier)!==key(r.supplier))continue
    if(key(d.reference)===key(r.reference))put(`La référence ${d.reference} existe déjà dans l’exercice ou la sélection. Vérifiez les deux pièces.`)
    else if(d.date===r.date&&amount===r.amount&&!d.distinct)put(`Même fournisseur, date et montant que le ticket ${r.reference}. Vérifiez les deux pièces.`)
   }
   tickets.push({...d,amount})
  }
 }
 return alerts
}
function details(t,d){
 const price=d.amount?money(amountInCents(d.amount)):''
 switch(t){
  case 'statement':case 'expense':{
   const action=d.attachmentCount>1?`Justificatif des ${d.attachmentCount} tickets · aucun montant ajouté`:
    d.attach?'Justificatif du ticket '+(rows('expense').find(r=>r.id===d.attach)?.data.reference||'')+' · aucun montant ajouté':
    d.type==='Provision'?'Provision hors charges':isJob(d)?'Travaux · '+(d.work?work(d.work):d.workTitle):'Charges courantes'
   return [t==='statement'?d.type+' '+d.reference:'Réf. '+d.reference,d.supplier,period(d),t==='statement'?price:'',d.attach?'':d.category,action,d.accountCode?'Compte '+d.accountCode:'']
  }
  case 'budget':return [d.category,price,'Budget '+d.version.toLocaleLowerCase('fr'),period(d)]
  case 'quote':return [d.supplier,period(d),d.work?work(d.work):'Nouveau chantier · '+d.project,'Devis à étudier, sans dépense']
  case 'meeting':return [d.title,period(d),d.agenda,d.minutes,d.next?'Suite prévue · '+d.next:'',
   d.mandateStart?`Mandat à vérifier dans Contrats · ${d.mandateSupplier||'prestataire à préciser'} · du ${date(d.mandateStart)} au ${date(d.mandateEnd)} · p. ${d.mandatePages}`:'']
  case 'contract':return [d.title,d.supplier,date(d.start)+' au '+date(d.end),'Préavis de '+d.notice,d.renewal,'Échéance le '+date(d.due)]
  default:return []
 }
}
export function reviewCard(x,index,issue){
 const {items,title,total}=x.payload
 const detail=items.map(d=>`<li><b>p. ${d.page}</b> ${details(x.type,d).filter(Boolean).map(esc).join(' · ')}</li>`).join('')
 const multi=['budget','statement'].includes(x.type)
 const name=x.type==='expense'?items[0].type:types[x.type]
 const amount=['expense','quote'].includes(x.type)?' · '+money(amountInCents(items[0].amount)):''
 const info=multi?`${items.length} ligne${items.length>1?'s':''} · Total vérifié ${money(amountInCents(total))}`:
  x.type==='document'?'Classement seul · aucune écriture':x.type==='contract'?'Création d’une fiche contrat et de son échéance':''
 const body=items.length>4?`<details><summary>Voir les ${items.length} lignes</summary><ul>${detail}</ul></details>`:detail?`<ul>${detail}</ul>`:''
 return `<div class="intake-entry">
  <div class="intake-line"><strong>${icon(({statement:'expense',quote:'work'})[x.type]||x.type)}${esc(name+amount)}</strong>
   <div><button type="button" data-revise="${index}">Corriger</button> <button type="button" data-omit="${index}" class="button-danger">Écarter ce PDF</button></div>
  </div>
  <b>${esc(title||x.file.name)}</b>
  ${x.copy?`<small>Copie collective · ${x.copy.count-x.count} page(s) retirée(s) · Copie → original · ${pageMap(x.copy.kept)}</small>`:''}
  ${x.reviewedPages?.length?`<small>Alertes vérifiées et pages d’origine conservées · p. ${x.reviewedPages.join(', ')}</small>`:''}
  ${redactionSummary(x.redactionRules)}
  <small>${esc(x.file.name)} · ${x.count} page${x.count>1?'s':''}${x.scans?' · Scan':''}</small>
  ${info?`<b>${info}</b>`:''}
  ${x.type==='document'&&x.analysis?.type!=='document'?'<small>Pour compléter la fiche plus tard, ouvrez Documents → Détails → Analyser cette version. Seul le PDF est conservé.</small>':''}
  ${x.existing?`<small>PDF déjà classé · aucune nouvelle copie${x.payload.classify?' · catégorie mise à jour':''}</small>`:x.origin?`<small>Copie depuis ${esc(x.origin)} · exercice d’origine inchangé</small>`:''}
  ${x.payload.vote?`<small>Vote confirmé · ${esc(x.vote.pv.file.name)} · p. ${x.vote.page}</small>`:''}
  ${x.payload.vote?.proposal&&x.proposal?`<small>Proposition · ${esc(x.proposal.doc.file.name)} · p. ${x.proposal.page}</small>`:''}
  ${x.payload.budgetLink?`<small>Vote à rattacher · ${money(x.payload.budgetLink.vote.amount)} · budget existant, sans ajouter de ligne</small>`:''}
  ${(x.payload.vote||x.payload.budgetLink?.vote)?.periodChecked?'<small>Écart de dates vérifié · les dates de l’exercice sont conservées.</small>':''}
  ${x.payload.work?`<b>Travaux votés · ${esc(x.payload.work.title)} · ${money(amountInCents(x.payload.work.amount))} · aucune dépense</b>`:''}${body}
  ${issue?`<div class="intake-alert" role="alert">${esc(issue)}</div>`:''}
 </div>`
}
