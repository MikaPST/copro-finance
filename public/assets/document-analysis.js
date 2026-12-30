import {t as l10n} from './i18n.js'
import {normalize,shortName,numberOf,workCode} from './finance-ui.js'
import {amountInCents} from './expense-form.js'

export const types={expense:'Facture ou avoir',quote:'Devis',meeting:'Réunion ou procès-verbal',budget:'Budget par poste',statement:'Relevé de dépenses',contract:'Contrat',document:'Document seul'}
export const key=value=>normalize(value).replace(/[^\p{L}\d]/gu,'')
const first=(s,re)=>s.match(re)?.[1]?.trim()||''
const moneyPattern=/([+-]?\s*(?:\d{1,3}(?: \d{3})+|\d{1,10})(?:[,.]\d{1,2})?)\s*(?:€|eur(?:os?)?)?\s*$/i
export const decimal=n=>n==null?'':(n/100).toFixed(2).replace('.',',')
function amount(s){
 const clean=s.replace(/[−–]/g,'-')
 const match=clean.match(moneyPattern)
 if(!match||/[\d.,]$/.test(clean.slice(0,match.index)))return null
 const value=match[1]
 return value?amountInCents(value):null
}
function invoiceCheck(lines,amountTTC,ambiguous){
 const read=pattern=>lines.filter(r=>pattern.test(normalize(r.text))).map(r=>amount(r.text)).filter(n=>n!=null)
 const ht=read(/^(?:(?:total|montant|net)(?: net)?\s+)?(?:h\.?\s*t\.?|hors taxes)\s*(?:[:\-]|[0-9])/)
 const tax=read(/^(?:(?:total|montant)(?: de la)?\s+)?t\.?\s*v\.?\s*a\.?\s*(?:[:\-]|[0-9])/)
 const due=read(/^(?:net|montant|solde|reste) a payer\b/)
 const refs=lines.filter(r=>/^(?:facture|avoir)\s*(?:n[°ºo.]|numero|#)/.test(normalize(r.text)))
 if(new Set(refs.map(r=>key(r.text))).size>1)return {block:true,note:l10n('Plusieurs références de facture détectées. Séparez les pièces avant la saisie.')}
 if(ambiguous||amountTTC==null)return {block:true,note:l10n('Le lecteur ne trouve pas de total TTC unique. Vérifiez le montant sur la pièce.')}
 if(ht.length===1&&tax.length===1&&Math.abs(ht[0]+tax[0])!==Math.abs(amountTTC))return {block:true,note:l10n('Le HT et la TVA ne correspondent pas au TTC. Vérifiez les remises, acomptes et montants avant de saisir le total.')}
 if(due.some(n=>Math.abs(n)!==Math.abs(amountTTC)))return {block:true,note:l10n('Le net à payer diffère du TTC. Vérifiez les acomptes et avoirs avant de saisir le montant à comptabiliser.')}
 return {block:false,note:ht.length===1&&tax.length===1?l10n('HT + TVA concordent avec le montant détecté. Vérifiez le fournisseur et la date.'):l10n('Contrôle HT + TVA indisponible. Comparez le montant proposé avec la facture.')}
}
const months=['janvier','fevrier','mars','avril','mai','juin','juillet','aout','septembre','octobre','novembre','decembre']
export function isoDate(str){
 const s=normalize(str)
 let m=s.match(/\b(\d{4})-(\d{2})-(\d{2})\b/)
 if(!m){
  const found=s.match(/\b(\d{1,2})(?:er)?[ .\/-]+([a-z]+|\d{1,2})[ .\/-]+(\d{4})\b/)
  if(!found)return ''
  m=['',found[3],Number(found[2])||months.indexOf(found[2])+1,found[1]]
 }
 const iso=[m[1],String(m[2]).padStart(2,'0'),String(m[3]).padStart(2,'0')].join('-')
 return !isNaN(Date.parse(iso))&&new Date(iso).toISOString().slice(0,10)===iso?iso:''
}
// Le tirage peut être postérieur à la clôture. Lire seulement la date suivant
// son libellé, même si la période du tableau figure sur la même ligne.
export function editionDate(header){
 const top=normalize(header).slice(0,2000).replace(/[^\S\n]+/g,' ')
  .split(/\n *(?:(?:\d{8}|montant|date comptable|date d['’]ecriture)\b|.*[;|])/,1)[0]
 const marker=/(?:\b(?:date (?:d['’ ](?:edition|impression|emission)|du (?:releve|document|comparatif))|edition|editee?|imprimee?|emise?)\b\s*[:–-]?\s*(?:(?:du|le)\s+)?|(?:^|,)\s*le\s+|^date *(?::\s*| +))(\d{4}-\d\d-\d\d|\d{1,2}(?:er)?[ ./-]+(?:[a-z]+|\d{1,2})[ ./-]+\d{4})\b(?!\s+au\b)/gm
 const dates=new Set([...top.matchAll(marker)].map(m=>isoDate(m[1])))
 return dates.size===1?[...dates][0]:''
}
// Une note préparatoire peut citer des contrats, des factures et même des
// résolutions. Seul un titre dans l'en-tête peut établir sa nature.
export function councilHeading(text){
 const top=normalize(text).slice(0,800).replace(/[\t\u00a0\u202f ]+/g,' ')
 const heading=top.match(/(?:^|\n) *(?:(?:note (?:de |pour la )?)?preparation(?: de la)?[\s:–—-]+reunion|(?:note |reunion )preparatoire(?: a la reunion)?|rapport(?: preparatoire)?)(?:\s+du)?\s+(?:conseil\s+syndical|c\.?\s?s\.?)\b/)
 if(!heading||/^(?:facture|avoir|devis|contrat|proces[ -]verbal|convocation|assemblee generale|budget|etat des depenses)\b/m.test(top.slice(0,heading.index)))return ''
 return top.slice(heading.index).trim().split('\n').slice(0,2).join(' ').slice(0,180)
}
// Un intitulé ne suffit pas pour bloquer une facture. Il peut seulement aider au classement.
export function workComparisonTitle(title){
 const t=normalize(title).replace(/[_–—-]+/g,' ')
 return /\bcomparatif\s+(?:budgetaire\s+)?(?:(?:des|de|sur|pour|les)\s+)*(?:travaux|tvx)\b/.test(t)
}
export function workComparisonText(text,filename=''){
 const t=normalize(text).replace(/[ \t]+/g,' ')
 const heading=t.match(/^[ \t]*(?:\d+[\s.-]+)?comparatif\s+(?:budgetaire|(?:des? )?(?:travaux|tvx))\b/m)
 const grid=t.match(/\bbudget\s+immeuble\b/)
 if(!heading&&!(grid&&/\bcharges\b/.test(t)&&/\b(?:chg[-/]bud|ecart|chg\/ant)\b/.test(t)))return false
 // Un relevé peut lui aussi contenir un bloc travaux et des libellés de factures.
 const prefix=t.slice(0,(heading||grid).index)
 if(/^\s*(?:(?:etat|releve|detail) (?:general )?des depenses|grand livre|facture|avoir|devis|contrat|proces[- ]verbal)\b/m.test(prefix))return false
 const works=/\b671\d{5}\b|^\s*(?:\d{4}\s+)?tvx\b/m.test(t)
 if(works)return true
 if(!heading)return false
 return workComparisonTitle(t.slice(heading.index,heading.index+100))||
  workComparisonTitle(filename)&&/\b(?:travaux|tvx)\b/.test(t)
}
export function detect(text){
 if(councilHeading(text))return 'document'
 if(workComparisonText(text))return 'document'
 const lines=normalize(text).split('\n').map(l=>l.trim()).filter(Boolean)
 for(const [index,line] of lines.entries()){
  if(/^(?:proces[- ]verbal|p\.?\s*v\.? (?:d|de|du)|compte[ -]rendu|reunion|convocation (?:a|du)|assemblee generale)/.test(line))return 'meeting'
  if(/^(?:etat|releve|detail) (?:general )?des depenses|^grand livre/.test(line))return 'statement'
  if(/^(?:projet de )?budget\b/.test(line))return 'budget'
  if(/^(?:devis|offre de prix|proposition commerciale)\b/.test(line))return 'quote'
  if(/^(?:facture|avoir|note de credit)\b/.test(line))return 'expense'
  if(index<10&&/^contrat(?:$| (?:de |d['’]|n[°ºo]|numero |collectif\b|annuel\b|:))/.test(line))return 'contract'
 }
 return 'document'
}
function resolveCategory(raw,names){
 if(!raw)return ''
 const code=raw.match(/^(\d{3,8})\b/)?.[1]
 if(code?.length===8){
  const exact=names.filter(name=>numberOf(name)===code)
  if(exact.length===1)return exact[0]
 }
 // Le mot « Travaux » seul ne permet pas de déduire un compte à huit chiffres.
 const matches=names.filter(name=>key(name)===key(raw)||(!workCode(name)&&key(shortName(name))===key(raw))||
  (code&&numberOf(name)&&(numberOf(name)===code||(code.length===8&&code.startsWith(numberOf(name))))))
 return matches.length===1?matches[0]:raw
}
function guessCategory(text,supplier,names,history){
 const norm=normalize(text)
 const supplied=first(text,/^(?:catégorie|categorie|poste|rubrique)\s*[:\-]\s*(.+)$/im)
 const code=first(norm,/^compte(?: du syndic)?\s*[:\-]?\s*(\d{8})\b/m)
 if(supplied)return [resolveCategory(supplied,names),'Poste indiqué dans la pièce']
 if(code&&names.includes(resolveCategory(code,names)))return [resolveCategory(code,names),'Compte du syndic']
 const previous=new Set(history.filter(d=>supplier&&key(d.supplier)===key(supplier)&&!d.work&&d.type!=='Provision').map(d=>d.category))
 if(previous.size===1)return [[...previous][0],'Suggestion fondée sur les tickets de ce fournisseur dans cet exercice']
 const rules=[['602',/electricite|kilowatt|kwh/],['603',/chauffage|chaufferie/],['601',/eau froide|eau potable/],['611',/nettoyage/],['616',/assurance/],['614',/maintenance/]]
 const results=rules.filter(([,test])=>test.test(norm)).map(([code])=>resolveCategory(code,names)).filter(name=>names.includes(name))
 return results.length===1?[results[0],'Suggestion fondée sur le libellé de la pièce']:['','']
}
// Un état exporté par un autre logiciel peut permuter les colonnes. Ne retenir
// une disposition qu'avec des en-têtes explicites et une seule colonne de montant.
const headers={
  date:['date','date comptable','date ecriture','date d ecriture'],
  supplier:['fournisseur','prestataire','entreprise','tiers'],
  reference:['reference','ref','reference facture','numero de facture','piece','n de piece','n facture','n piece'],
  category:['categorie','poste','rubrique','poste de charges'],
  accountCode:['compte','compte comptable','compte du syndic','n compte'],
  workTitle:['chantier','operation travaux'],
  amount:['montant','montant ttc','total ttc','ttc','montant ttc eur']
}
export function statementColumn(text){
 const label=normalize(text).replace(/[^a-z0-9]+/g,' ').trim()
 return Object.keys(headers).find(k=>headers[k].includes(label))
}
export function statementEntry(d,names,page){
 const date=isoDate(d.date),n=amount(d.amount)
 if(!date||!d.supplier||!d.reference||!d.category&&!d.accountCode||
   (d.accountCode&&!/^\d{8}$/.test(d.accountCode))||
   n==null||!/^[+\-−–]?\s*(?:\d{1,3}(?: \d{3})+|\d+)(?:[,.]\d{2})?\s*(?:€|eur)?$/i.test(d.amount))return null
 const accountCode=d.accountCode||d.category?.match(/^(\d{8})\b/)?.[1]
 if(d.workTitle&&!/^671\d{5}$/.test(accountCode))return null
 const category=resolveCategory(d.category||accountCode,names)
 return {...d,date,accountCode,category,amount:decimal(n),type:n<0?'Régularisation':'Facture',page}
}
function namedStatement(lines,names){
 let schema=null
 const found=[]
 for(const {text,page} of lines){
  if(!/[;|]/.test(text)){
   if(schema&&isoDate(text)&&amount(text)!=null)return []
   continue
  }
  const parts=text.split(/\s*[;|]\s*/)
  const cols=parts.map(statementColumn)
  if(cols.includes('date')&&(cols.includes('supplier')||cols.includes('reference')||cols.includes('amount'))){
   if(cols.includes(undefined)||new Set(cols).size!==cols.length||
    !['date','supplier','reference','amount'].every(k=>cols.includes(k))||
    !cols.includes('category')&&!cols.includes('accountCode')||
    (schema&&schema.join()!==cols.join())||(!schema&&found.length))return []
   schema=cols
   continue
  }
  if(/^(total|sous.total|cumul|solde|report)\b/i.test(text))continue
  if(!schema){found.push(null);continue}
  if(parts.length!==schema.length)return []
  const d=Object.fromEntries(schema.map((k,i)=>[k,parts[i]]))
  const entry=statementEntry(d,names,page)
  if(!entry)return []
  found.push(entry)
 }
 return schema?found:null
}
function tableEntries(lines,names,type){
 const found=[]
 for(const {text,page} of lines){
  if(/^(?:t[eé]l(?:[eé]phone)?|fax|siret|siren|r\.?c\.?s|contact|mobile|portable|iban|bic|page|adresse|site web|capital)\b/i.test(text)||/@|https?:|www\./i.test(text))continue
  if((text.match(/(?:^|\s)[+-]?\d[\d ]*[,.]\d{2}\b/g)||[]).length>1)continue
  if(/^(total|sous.total|cumul|solde|report)/i.test(text))continue
  if(type==='statement'){
   // Colonnes explicites uniquement. Ne pas deviner une ventilation du syndic.
   const parts=text.split(/\s*[;|]\s*/)
   if(parts.length!==5||!isoDate(parts[0])||amount(parts[4])==null)continue
   const n=amount(parts[4])
   found.push({date:isoDate(parts[0]),supplier:parts[1],reference:parts[2],category:resolveCategory(parts[3],names),accountCode:parts[3].match(/^(\d{8})\b/)?.[1],
    amount:decimal(n),type:n<0?'Régularisation':'Facture',page})
  }else{
   const match=text.match(/^(.{2,110}?)\s*(?:[;|:]|\s)\s*([+-]?\d[\d ]*(?:[,.]\d\d)?)\s*(?:€|EUR)?$/i)
   if(!match||amount(match[2])==null||!/^[+-]?(?:\d{1,3}(?: \d{3})+|\d+)(?:[,.]\d{2})?$/.test(match[2].trim()))continue
   const label=match[1].trim()
   if(!/^\d{3,8}\b/.test(label)&&!names.includes(resolveCategory(label,names))&&!/[;|:]/.test(text))continue
   if(/^(budget|exercice|date|version|page|montant|annexe|réf)/i.test(label)||/\d[,.]\d\d/.test(label))continue
   found.push({category:resolveCategory(label,names),amount:decimal(amount(match[2])),page})
  }
 }
 return found
}
// Un appel peut citer une convocation dans sa notice légale. Inversement, un PV
// collectif peut expliquer un appel futur. Chercher le destinataire ou le titre.
export function individualCall(text){
 const s=normalize(text).replace(/[_\t\u00a0\u202f]+/g,' ')
 const flat=s.replace(/\s+/g,' ')
 if(/\b(?:votre (?:appel|quote[ -]?part|part a regler)|solde de votre compte|montant de vos appels)\b/.test(flat))return true
 const call=/\bappels? (?:de |des |pour )?(?:fonds|provisions?|travaux|charges)\b/
 if(!call.test(flat))return false
 if(/\b(?:total a payer|montant a regler|coupon de paiement|reference coproprietaire|compte coproprietaire)\b/.test(flat))return true
 return s.split(/\r?\n/).slice(0,20).some(line=>/^(?:avis d['’]?(?: )?)?appels? (?:de |des |pour )?(?:fonds|provisions?|travaux|charges)\b/.test(line.trim().replace(/ +/g,' ')))&&
  /(?:tantiemes|quote[ -]?part|exigible|prelevement|m\. ou mme)/.test(flat)
}
export function postalReceipt(text){
 const body=normalize(text).replace(/\s+/g,' ')
 if(!/\bexpediteur\b/.test(body)||!/\bdestinataire\b/.test(body))return false
 const proof=/\bcontenu (?:du|de votre) pli\b/.test(body)&&/\b(?:preuve|justificatif) de depot\b/.test(body)
 const electronic=/\bpieces? jointes?\b/.test(body)&&/\bcourrier a ete depose\b/.test(body)&&
  /\breception(?: ou de refus)? de ce pli\b/.test(body)&&/\bsignature electronique\b/.test(body)
 return proof||electronic
}
export function analyze(pages,filename,names=[],history=[],type=detect(pages.join('\n'))){
 const lines=pages.flatMap((page,i)=>page.split(/\r?\n/).map(x=>({page:i+1,text:x.replace(/\s+/g,' ').trim().slice(0,1500)})).filter(r=>r.text))
 const text=lines.map(r=>r.text).join('\n'),norm=normalize(text)
 const fileLabel=normalize(filename.replace(/[_-]/g,' ')).trim()
 const privateTerms=fileLabel+'\n'+norm
 const named=/^(?:m\.?|monsieur)\s+(?:ou|et)\s+(?:mme\.?|madame)\s+\p{L}/u.test(fileLabel)
 const call=pages.some(individualCall)||/\bappels? (?:de |des |pour )?(?:fonds|provisions?|travaux|charges)\b/.test(fileLabel)
 const privateContent=call||pages.some(postalReceipt)||/appel (?:individuel|personnel)|decompte individuel|releve de compte (?:individuel|coproprietaire)|compte personnel/.test(privateTerms)
 const personal=privateContent||named
 const restricted=privateContent||/appels? (?:de |des )?(?:fonds|provisions|travaux)/.test(privateTerms)
 const confidential=restricted||named
 const label=regex=>lines.find(l=>regex.test(normalize(l.text)))?.text||''
 const supplier=first(text,/^(?:fournisseur|prestataire|émetteur|emetteur|entreprise|société|raison sociale|vendeur)\s*[:\-]\s*(.+)$/im)||
  [...new Set(history.map(d=>d.supplier))].find(s=>s.length>=4&&lines.slice(0,8).some(l=>key(l.text)===key(s)))||''
 const dateLine=label(/^(?:date(?!.*(?:echeance|fin|expiration|limite))|emis(?:e)? le|facture du|reunion du|assemblee generale du|seance du|le \d|compte.rendu .*du|proces.verbal .*du)/)
 const table=type==='statement'||type==='budget'||type==='document'&&/^comparatif budgetaire\b/m.test(normalize(pages[0]))
 const printed=table?editionDate(pages[0]):''
 const date=type==='statement'?printed:printed||isoDate(dateLine)
 const reference=first(text,/^(?:facture|avoir|devis|note de crédit|réf(?:érence)?(?: facture)?\.?|numéro de facture)\s*(?:n[°ºo.]|numéro|#|:|-)\s*[:.]?\s*([a-z0-9][a-z0-9./_-]*)/im)||
  first(text,/^(?:facture|avoir|devis)\s+([a-z0-9._/-]*\d[a-z0-9._/-]*)\s*$/im)
 const totals=lines.filter(r=>/^(?:(?:montant |prix |total |net )*(?:t\.?\s*t\.?\s*c\.?|toutes taxes comprises)|total general|total des (?:depenses|charges)|total budget|total\b(?!.*\b(?:ht|tva|hors taxes)\b)|net a payer|montant a payer|net a deduire)/.test(normalize(r.text))&&amount(r.text)!=null)
 const preferred=totals.filter(r=>/ttc|toutes taxes/i.test(r.text))
 const candidates=preferred.length?preferred:totals
 const ambiguous=new Set(candidates.map(r=>amount(r.text))).size>1
 const total=ambiguous?null:candidates.at(-1),n=total?amount(total.text):null
 const check=['quote','expense'].includes(type)?invoiceCheck(lines,n,ambiguous):null
 const page=total?.page||1
 const credit=/^(avoir|note de credit)\b/m.test(norm)
 const [category,reason]=guessCategory(text,supplier,names,history)
 const title=filename.replace(/\.pdf$/i,'').replace(/[_]+/g,' ').trim().slice(0,150)||types[type]
 const subject=first(text,/^(?:objet|intitulé|chantier|titre)\s*[:\-]\s*(.+)$/im)||title
 const head={date,supplier,page}
 const invoice={...head,category,reference,type:credit?'Avoir':'Facture',amount:decimal(credit&&n!=null?-Math.abs(n):n),accountCode:first(norm,/^compte(?: du syndic)?\s*[:\-]?\s*(\d{8})\b/m)}
 const quote={...head,amount:decimal(n),project:subject}
 if(check?.block){invoice.amount='';quote.amount=''}
 const meeting={title:subject,date,page:1,agenda:first(text,/^ordre du jour\s*[:\-]?\s*([^\n]+)/im),
  minutes:first(text,/^(?:décisions?|compte rendu|résolutions?)\s*[:\-]\s*([^\n]+)/im),next:first(text,/^(?:suites? à donner|actions?)\s*[:\-]\s*([^\n]+)/im)}
 const contract={title:subject,supplier,start:isoDate(label(/^(date (de debut|d.effet)|debut|prise d.effet)/)),
  end:isoDate(label(/^(fin|date de fin|expiration)/)),due:isoDate(label(/^(echeance|date limite)/)),
  renewal:first(text,/^(?:reconduction|renouvellement)\s*[:\-]\s*(.+)$/im),notice:first(text,/^pr[eé]avis\s*[:\-]\s*(.+)$/im),page:1}
 const version=/budget revise/.test(norm)?'Révisé':/budget vote/.test(norm)?'Voté':/budget initial/.test(norm)?'Initial':'Proposé'
 const budget=tableEntries(lines,names,'budget')
 const mapped=type==='statement'?namedStatement(lines,names):null
 const statement=mapped??tableEntries(lines,names,'statement')
 const docName=['quote','expense'].includes(type)&&reference?[type==='quote'?'Devis':invoice.type,reference,supplier].filter(Boolean).join(' · ').slice(0,150):title
 const uncertain=type==='budget'&&(!budget.length||ambiguous||n==null||budget.reduce((s,d)=>s+amountInCents(d.amount),0)!==n)||
  type==='statement'&&(!statement.length||ambiguous||n==null||statement.reduce((s,d)=>s+amountInCents(d.amount),0)!==n)
 return {personal,confidential,namedInvoice:type==='expense'&&named&&!restricted,call,type,title:docName,reason,date,editionDate:printed,total:decimal(n),ambiguous,version,uncertain,note:check?.note,discrepancy:check?.block,
  drafts:{expense:[invoice],quote:[quote],meeting:[meeting],contract:[contract],statement,budget,document:[]}}
}
