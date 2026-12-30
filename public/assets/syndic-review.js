import {t as l10n} from './i18n.js'
import {normalize} from './finance-ui.js'
import {amountInCents} from './expense-form.js'
import {isoDate,decimal,analyze,detect,individualCall,postalReceipt,councilHeading,workComparisonText,workComparisonTitle} from './document-analysis.js'
import {councilFigures} from './council-report.js'
import {readLedger,statementLimit,isWorkAccount} from './syndic-tables.js'
import {readNativeStatement} from './native-statement.js'
import {proposeAnnex} from './syndic-annex.js'
import {mandateFromMinutes} from './contract-leads.js'

export function collectionKind(cover){
 if(individualCall(cover)||postalReceipt(cover))return null
 const s=normalize(cover).replace(/\s+/g,' ')
 if(/proces-?verbaldel['’](?:assembleegenerale|agdu\d)/.test(s.replace(/\s+/g,'')))return 'minutes'
 if(councilHeading(cover))return 'report'
 if(/nous vous informons que l['’]assemblee generale/.test(s)||/^\s*convocation\s+(?:a|de)\s+l['’]assemblee\s+generale/m.test(normalize(cover))||
    /\bconvocation du \d{1,2}(?:er)? [a-z]+ \d{4} et annexes comptables\b/.test(s))return 'invitation'
 if(/assemblee generale constitutive/.test(s))return 'annexes'
 return null
}
const compact=t=>normalize(t).replace(/\s+/g,' ').replace(/\bd u\b/g,'du')
 .replace(/\b(question|resolution) n\s*(?:[°º]|o?(?=\s*\d))/g,'$1 n°')
const euros=s=>amountInCents(s?.trim()||'')
// Dans les votes, ne réunir les groupes de chiffres que par milliers.
const votedAmount=s=>/^\d+(?: \d{3})*(?:,\d{2})?$/.test(s.trim())?euros(s):null
const pretty=n=>decimal(n)+' €'
const meetingDate=cover=>{
 // Quand la couverture manque, la date d'intervention d'une résolution
 // ne peut pas servir de date de réunion par défaut.
 const header=compact(cover).split(/\bdate des travaux\b/,1)[0]
 return isoDate(header.match(/(?:lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche) \d{1,2}(?:er)? [a-z]+ \d{4}/)?.[0]||header)
}
// Une page masquée rapproche parfois deux votes sans lien. Ne jamais emprunter
// le résultat d'une autre question, même si le scan a perdu le symbole « ° ».
const voteBoundary=/\bresolution (?:adoptee|rejetee|refusee|non soumise|non adoptee|ajournee|reportee|retiree|sans objet|annulee)\b|\b(?:question|resolution) n[°º]/
const consecutive=(originalPages,index)=>!originalPages||originalPages[index+1]===originalPages[index]+1
// Le résultat figure parfois après la liste des votants, en haut de la page suivante.
// Arrêter la recherche à la première décision ou au changement de résolution.
function adoption(pages,i,after,originalPages){
 const following=after+' '+(consecutive(originalPages,i)?compact(pages[i+1]||''):'')
 const result=following.slice(0,6000).split(/arrete(?:e)? a la somme de/,1)[0].match(voteBoundary)
 return result?.[0]==='resolution adoptee'?i+1+Number(result.index>=after.length):null
}
function period(text){
 const dates=[...text.matchAll(/\bdu (\d{1,2}(?:er)?[ ./-]+(?:[a-z]+|\d{1,2})[ ./-]+\d{4}) au (\d{1,2}(?:er)?[ ./-]+(?:[a-z]+|\d{1,2})[ ./-]+\d{4})\b/g)]
 const parsed=dates.map(([,s,e])=>({start:isoDate(s),end:isoDate(e)}))
 const pair=parsed.find(d=>d.start&&d.end)
 if(!pair||parsed.some(d=>(d.start&&d.start!==pair.start)||(d.end&&d.end!==pair.end)))return {}
 return pair
}
function accountsDecision(pages,ex,originalPages){
 const found=[]
 for(const [i,t] of pages.entries()){
  const page=compact(t)
  for(const match of page.matchAll(/assemblee generale approuve\b(?:(?!question n[°º]|resolution |n['’]approuve).){0,180}?les comptes de l['’]exercice du (?:(?!question n[°º]|resolution ).){1,350}?charges courantes\s*\/\s*budget general\s*:\s*un montant total de ([\d ]+(?:,\d\d)?)\s*€ pour un budget previsionnel de ([\d ]+(?:,\d\d)?)\s*€/g)){
   const {start,end}=period(match[0])
   const decisionPage=adoption(pages,i,page.slice(match.index+match[0].length),originalPages)
   const amount=votedAmount(match[1]),budget=votedAmount(match[2])
   if(start&&end&&start===ex.start&&end===ex.end&&decisionPage&&Number.isSafeInteger(amount)&&Number.isSafeInteger(budget)){
    found.push({start,end,page:i+1,decisionPage,amount,budget})
   }
  }
 }
 return found.length===1?found[0]:null
}
function resolution(pages,ex,originalPages){
 const decisions=[]
 for(const [i,t] of pages.entries()){
  const page=compact(t)
  for(const match of page.matchAll(/arrete(?:e)? a la somme de ([\d ]+(?:,\d\d)?)\s*€/g)){
   const context=page.slice(Math.max(0,match.index-650),match.index).split(voteBoundary).at(-1)
   if(!context.includes('budget')||!context.includes(ex.start.slice(0,4))||!context.includes(ex.end.slice(0,4)))continue
   const decisionPage=adoption(pages,i,page.slice(match.index+match[0].length),originalPages)
   const amount=votedAmount(match[1])
   if(!decisionPage||!Number.isSafeInteger(amount))continue
   const {start,end}=period(context)
   if(!start||!end||start>=end||end!==ex.end||start.slice(0,4)!==ex.start.slice(0,4))continue
   decisions.push({page:i+1,decisionPage,amount,revision:/modification du budget/.test(context),start,end})
  }
 }
 return decisions
}
function workVote(pages,date,originalPages){
 // Sur une même page, le premier vote peut échouer et la seconde lecture
 // être adoptée avec un montant différent. Isoler chaque résultat avant
 // de chercher le prix de l'entreprise ou les honoraires correspondants.
 const jobs=[],fees=[]
 for(const [index,s] of pages.entries()){
  const body=compact(s),page=index+1
  let start=0
  for(const result of body.matchAll(new RegExp(voteBoundary,'g'))){
   const section=body.slice(start,result.index)
   start=result.index+result[0].length
   if(result[0]!=='resolution adoptee'||!section.includes('installation de cameras'))continue
   const vote=section.match(/decide la realisation des travaux d['’]installation de cameras[^€]{1,250}?pour un montant de ([\d ]+,\d\d)\s*€ ttc/)
   if(vote){
    const tail=section.slice(vote.index+vote[0].length)
    if(/non soumise|rejetee|choix de l['’]entreprise/.test(tail))continue
    const plannedDate=isoDate(tail.match(/date des travaux\s*:\s*(\d\d\/\d\d\/\d{4})/)?.[1])
    jobs.push({cost:votedAmount(vote[1]),plannedDate,page})
   }else if(section.includes('honoraires du syndic')){
    // Dans un scan, le deuxième T de TTC peut être lu I. N'admettre
    // « TIC » qu'après un prix HT explicite, sans jamais calculer la TVA.
    for(const fee of section.matchAll(/ht soit (\d+(?: \d{3})*(?:[.,]\d{1,2})?)\s*€?\s*(ttc|tic)\b/g)){
     if(fee[2]==='tic'&&!/\d\s*€?\s*$/.test(section.slice(0,fee.index)))continue
     fees.push({fee:euros(fee[1]),feePage:page})
    }
   }
  }
 }
 if(jobs.length!==1||fees.length!==1)return null
 const [{cost,plannedDate,page}]=jobs,[{fee,feePage}]=fees
 if(!plannedDate||!cost||!fee||feePage<page)return null
 for(let i=page-1;i<feePage-1;i++)if(!consecutive(originalPages,i))return null
 return {title:l10n("Installation de caméras"),date,plannedDate,cost,fee,amount:cost+fee,page,feePage}
}
// Un rapport peut comparer plusieurs exercices sur la même page. La proposition
// doit suivre la période exacte. Pour un millésime court, utiliser le siècle de l'exercice.
function proposalPeriod(context,ex){
 const ranges=context.matchAll(/\b(\d{1,2})[./-](\d{1,2})[./-](\d{4}|\d{2})\s+au\s+(\d{1,2})[./-](\d{1,2})[./-](\d{4}|\d{2})\b/g)
 const range=Array.from(ranges).at(-1)
 if(!range)return false
 const matches=(day,month,year,iso)=>iso?.endsWith('-'+month.padStart(2,'0')+'-'+day.padStart(2,'0'))&&iso.slice(0,4).endsWith(year)
 return matches(range[1],range[2],range[3],ex.start)&&matches(range[4],range[5],range[6],ex.end)
}
function reviewCollection(pdf,a,ex,names){
 const kind=pdf.bundle
 const date=meetingDate(pdf.cover||pdf.pages[0])
 const item={type:'document',date,collection:true,privateReview:true,uncertain:false,
  note:l10n('Pièce collective à relire. Écartez les pages individuelles avant toute intégration.')}
 if(kind==='report'){
  const heading=councilHeading(pdf.cover||pdf.pages[0])
  const preparation=/prepar/.test(heading)&&!/^rapport\b/.test(heading)
  const meeting=isoDate(heading)
  item.council=true
  item.figures=councilFigures(pdf.pages,ex)
  item.memberList=pdf.pages.some(p=>/\bmembres (?:du )?(?:c\.?\s?s\.?|conseil syndical)\s*[:–-]/.test(compact(p)))
  const notes=[]
  item.proposals=[]
  for(const [i,p] of preparation?[]:pdf.pages.entries()){
   const page=compact(p)
   for(const hit of page.matchAll(/(?:budget vote [^€]{0,80}?|proposition de l['’]ajuster a |budget pour un montant de )([\d ]+(?:,\d{2})?)\s*€/g)){
    const value=euros(hit[1])
    if(value>0){
     notes.push(pretty(value)+' p. '+(i+1))
     if(/proposition de l['’]ajuster/.test(hit[0])&&proposalPeriod(page.slice(Math.max(0,hit.index-350),hit.index),ex))item.proposals.push({amount:value,page:i+1})
    }
   }
  }
  item.note=notes.length?l10n('Rapport du Conseil. Les propositions restent à confirmer par un vote.')+' '+notes.join(' · '):''
  item.title=(preparation?'Préparation du conseil syndical':'Rapport du conseil syndical')+(meeting?' du '+meeting.split('-').reverse().join('/'):'')
  if(meeting)a.drafts.meeting=[{title:item.title,date:meeting,page:1,agenda:'',minutes:'',next:''}]
 }else if(kind==='minutes'){
  item.type='meeting'
  // Les objets d'un PDF ne sont pas forcément enregistrés dans l'ordre visuel.
  // En particulier, un titre de résolution peut précéder le résultat imprimé au-dessus.
  const ordered=pdf.pages.map((text,i)=>{
   const native=pdf.positions?.[i]?.map(cell=>cell.s).join(' ')
   return native&&native.replace(/\s+/g,'').length>=32?native:text
  })
  item.decisions=resolution(ordered,ex,pdf.originalPages)
  item.approval=accountsDecision(ordered,ex,pdf.originalPages)
  item.mandate=mandateFromMinutes(ordered,ex,date,pdf.originalPages)
  item.note=l10n('Procès-verbal collectif. Les mentions d’appels de fonds nécessitent une vérification de confidentialité.')
  // Le vote peut précéder l’exercice où l’intervention est prévue.
  const work=workVote(ordered,date,pdf.originalPages)
  if(work&&work.plannedDate>=ex.start&&work.plannedDate<=ex.end)item.work=work
  const notes=item.decisions.map(v=>`Budget ${ex.id} · ${pretty(v.amount)} · p. ${v.page} ${l10n("· vote à vérifier")}`)
  for(const d of item.decisions)if(d.start!==ex.start){
   item.note+=` ${l10n("Attention, la période du vote commence le")} ${d.start.split('-').reverse().join('/')} ${l10n("et celle de l’exercice le")} ${ex.start.split('-').reverse().join('/')}${l10n(". Vérifiez la résolution p.")} ${d.page} ${l10n("et le résultat p.")} ${d.decisionPage}.`
  }
  const approval=item.approval
  if(approval){
   notes.push(`${l10n("Approbation")} ${ex.id} · ${pretty(approval.amount)} ${l10n("de charges courantes · budget")} ${pretty(approval.budget)} · p. ${approval.page} ${l10n("· résultat p.")} ${approval.decisionPage}`)
   item.note+=' '+l10n('Approbation repérée. Les montants seront comparés aux comptes. Seul un administrateur peut confirmer leur approbation.')
  }
  if(item.work)notes.push(`${work.title} ${l10n("· travaux prévus le")} ${work.plannedDate.split('-').reverse().join('/')} · ${pretty(work.cost)} p. ${work.page} · ${l10n('honoraires')} ${pretty(work.fee)} p. ${work.feePage}`)
  item.title=l10n("Procès-verbal de l’assemblée générale")+(date?' du '+date.split('-').reverse().join('/'):'')
  a.drafts.meeting=[{title:item.title,date,page:item.decisions[0]?.page||approval?.page||1,agenda:'Assemblée générale des copropriétaires',minutes:notes.join('\n'),next:''}]
 }else if(kind==='invitation'){
  const proposal=proposeAnnex(pdf.annex,names,ex,date)
  item.addressed=/^(?:m\.?|monsieur)\s+(?:ou|et)\s+(?:mme\.?|madame)\s+\p{L}/mu.test(normalize(pdf.cover||pdf.pages[0]))
  item.title=l10n("Convocation et annexes de l’assemblée générale")+(date?' du '+date.split('-').reverse().join('/'):'')
  if(proposal)Object.assign(item,proposal)
  else item.note=l10n('Convocation et annexes. Aucun tableau complet vérifié pour cet exercice. Sélectionnez les pages à relire ou conservez seulement le document.')
 }else item.note=l10n('Annexes de l’assemblée générale. Les estimations restent séparées du budget voté.')
 return item
}
export function analyzePdf(pdf,filename,ex,names,history){
 if(!pdf.bundle&&councilHeading(pdf.cover||pdf.pages[0]))pdf={...pdf,bundle:'report'}
 // La couverture peut avoir été retirée. Exiger à la fois un résultat de vote
 // et le texte de l'assemblée sur les seules pages encore présentes.
 if(!pdf.bundle&&pdf.pages.some(t=>/\bresolution (?:adoptee|rejetee)\b/.test(compact(t)))&&
    pdf.pages.some(t=>/\bassemblee generale\b/.test(compact(t))))pdf={...pdf,bundle:'minutes'}
 const ledger=pdf.selection||pdf.bundle==='report'?null:readLedger(pdf.positions,ex,names)
 const text=pdf.pages.join('\n')
 const workComparison=ledger?.workComparison||(!pdf.bundle&&ledger?.type!=='statement'&&
  ledger?.type!=='budget'&&workComparisonText(text,filename))
 const type=workComparison?'document':ledger?.type|| (pdf.bundle?'document':detect(text))
 const a=analyze(pdf.pages,filename,names,history,type)
 if(pdf.selection&&pdf.cover){
  const cover=analyze([pdf.cover],filename)
  if(cover.personal)a.personal=a.confidential=true
  if(cover.call)a.call=true
 }
 const collection=pdf.bundle&&!a.personal&&!/appels? (de |des )?(fonds|provisions)|individuel/i.test(normalize(filename.replace(/[_-]/g,' ')))
 if(a.confidential&&!collection)return {...a,type:'document',drafts:{document:[]}}
 if(workComparison){
  // Ne jamais recycler un total ou une ligne de ce tableau comme brouillon de facture.
  const title=workComparisonTitle(a.title)?a.title:('Comparatif de travaux · '+a.title).slice(0,150)
  return {...a,...ledger,type:'document',title,workComparison:true,blocked:true,uncertain:true,total:'',
   note:l10n('Comparatif de travaux hors budget courant. Conservez ce PDF comme justificatif. Utilisez le PV pour le vote et le relevé détaillé pour les dépenses.'),
   drafts:{document:[],budget:[],statement:[],expense:[],quote:[],meeting:[],contract:[]}}
 }
 // Les modèles existants et les tableaux délimités reconnus gardent la priorité.
 const native=!ledger&&!pdf.bundle&&a.type==='statement'&&a.uncertain&&!a.ambiguous?readNativeStatement(pdf,ex,names):null
 if(native?.items&&a.total&&native.total!==a.total)return {...a,blocked:true,type:'document',total:'',
  drafts:{...a.drafts,budget:[],statement:[]},note:l10n('Plusieurs totaux de dépenses différents. Vérifiez le relevé.')}
 const proposal=ledger||native||(collection?reviewCollection(pdf,a,ex,names):null)
 // Un tableau simple ne comporte pas les colonnes datées du modèle du syndic.
 // En cas d'en-tête contradictoire, ne pas proposer ses lignes dans cet exercice.
 if(!proposal&&['budget','statement'].includes(a.type)){
  const headings=pdf.pages.join('\n').split('\n').map(normalize).filter(line=>/^(?:exercice|(?:projet de )?budget|(?:etat|releve|detail) (?:general )?des depenses)\b/.test(line))
  const different=headings.some(h=>{
   const years=[...h.matchAll(/\b(\d{4})\s*[-–/]\s*(\d{4})\b/g)]
   const dates=period(h)
   return years.some(([,s,e])=>s+'-'+e!==ex.id)||dates.start&&(dates.start!==ex.start||dates.end!==ex.end)
  })
  if(different)return {...a,blocked:true,type:'document',total:'',drafts:{...a.drafts,budget:[],statement:[]},
   note:l10n('Les dates du tableau ne correspondent pas à cet exercice. Vérifiez le dossier de destination.')}
 }
 if(proposal){
  Object.assign(a,proposal,{confidential:false,ambiguous:false,uncertain:false})
  a.drafts.budget=[];a.drafts.statement=[]
  if(proposal.items){
   a.drafts[a.type]=proposal.items
   a.controlled=true
   a.printedTotal=amountInCents(proposal.total)
   delete a.items
  }
  if(proposal.blocked){a.uncertain=true;a.total=''}
 }else if(pdf.partial||a.uncertain){
  a.type='document'
  a.note=l10n('Tableau non reconnu ou lecture incomplète. Classement seul par défaut. Vérifiez le format et les montants avant toute saisie.')
  if(a.uncertain){a.drafts.budget=[];a.drafts.statement=[];a.total=''}
 }else if(a.type==='document'){
  a.note=l10n('Type de pièce incertain. Vous pouvez conserver ce PDF et le compléter plus tard.')
 }
 if(a.type==='statement'&&!a.uncertain&&!a.controlled){
  const list=a.drafts.statement
  if(list.length>statementLimit)return {...a,blocked:true,type:'document',total:'',drafts:{...a.drafts,statement:[]},
   note:`${l10n("Limite de")} ${statementLimit} ${l10n("lignes par relevé dépassée. Aucune écriture ajoutée.")}`}
  const jobs=list.filter(x=>isWorkAccount(x.accountCode))
  a.workCount=jobs.length
  a.workTotal=jobs.reduce((s,x)=>s+amountInCents(x.amount),0)
  a.currentTotal=amountInCents(a.total)-a.workTotal
  a.printedTotal=amountInCents(a.total)
  a.controlled=true
  a.note=`${list.length} ${l10n("écritures. Total du relevé vérifié. Contrôlez les colonnes et les comptes avant intégration.")}`
 }
 if(pdf.selection){a.privateReview=true;a.sourcePage??=pdf.selection[0]}
 return a
}

// Conserver les propositions en mémoire pour la saisie facultative. Une
// suggestion ne vaut jamais consigne de créer un contrat ou une fiche vide.
export function reviewType(a,ex){
 const t=a.type
 if(t==='contract'||a.discrepancy||a.uncertain||a.blocked)return 'document'
 if(t==='document')return t
 const required={
  expense:['date','supplier','reference','amount','category'],quote:['supplier','date','amount','project'],
  meeting:['title','date','agenda'],statement:['date','supplier','reference','amount','category'],budget:['category','amount']
 }
 const lines=a.drafts[t]
 if(!lines?.length||lines.some(row=>required[t].some(k=>!String(row[k]??'').trim())))return 'document'
 if(t==='budget'&&!a.date)return 'document'
 if(['expense','statement'].includes(t)&&lines.some(row=>row.date<ex.start||row.date>ex.end))return 'document'
 return t
}
