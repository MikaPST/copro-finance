import {t as l10n,formatText} from './i18n.js'
// Exports comptables ICS du syndic. Les coordonnées sont en points PDF, origine en bas à gauche.
import {normalize,numberOf,workAccounts} from './finance-ui.js'
import {amountInCents} from './expense-form.js'
import {decimal,editionDate,isoDate} from './document-analysis.js'

export const labels={
 '601':'Eau','602':'Électricité','603':'Énergie de chauffage et ECS','604':'Fournitures et équipements',
 '611':'Nettoyage','613':'Locations et téléphonie','614':'Contrats de maintenance','615':'Entretien et réparations',
 '616':'Assurances','627':'Banque','6211':'Forfait du syndic','6212':'Convocations et PV',
 '6213':'Envois électroniques','6222':'Honoraires d’AG'
}
export function category(code,names){
 const specific={'61200000':'Location de salle','66200200':'Arrondi de répartition',...workAccounts}
 if(specific[code])return names.find(s=>numberOf(s)===code)||code+' · '+specific[code]
 const prefix=labels[code.slice(0,4)]?code.slice(0,4):code.slice(0,3)
 const found=names.filter(s=>numberOf(s)===prefix)
 return found.length===1?found[0]:labels[prefix]?prefix+' · '+labels[prefix]:code+' · Compte à classer'
}
const num=c=>/^[+-]?\d[\d ]*[,.]\d{2}$/.test(c?.s||'')?amountInCents(c.s):null
const sum=items=>items.reduce((acc,r)=>acc+(amountInCents(r.amount)||0),0)
const center=c=>(c.x+c.end)/2
const same=(c,y)=>Math.abs(c.y-y)<=2
const byPosition=(a,b)=>Math.abs(b.y-a.y)<1?a.x-b.x:b.y-a.y
const invalid=note=>({type:'document',note:l10n(note),blocked:true})
export function layout(items){
 return items.filter(t=>t.str?.trim()).map(t=>({x:t.transform[4],y:t.transform[5],end:t.transform[4]+t.width,
  s:t.str.trim().replace(/[−–]/g,'-').replace(/[\u202f\u00a0]/g,' ')})).sort(byPosition)
}
function cellsOf(cells,header){
 const left=header.x-12
 const next=cells.find(c=>same(c,header.y)&&c.x>header.end)
 const right=next?(center(header)+center(next))/2+4:Infinity
 return cells.filter(c=>num(c)!=null&&c.end>=left&&c.end<right)
}
const col=(cells,label)=>cells.find(c=>normalize(c.s)===label)
const periodOf=(cells,header)=>{
 const at=pattern=>cells.find(c=>pattern.test(c.s)&&Math.abs(center(c)-center(header))<20&&header.y>c.y&&header.y-c.y<42)
 return [isoDate(at(/^Du \d/i)?.s),isoDate(at(/^Au \d/i)?.s)]
}
const inPeriod=(a,b,ex)=>a===ex.start&&b===ex.end
function budget(pages,ex,names,compare){
 const first=pages[0]
 const headers=first.filter(c=>/^(?:Budget|REGUL BUD)$/i.test(c.s))
 const matching=headers.filter(c=>inPeriod(...periodOf(first,c),ex))
 if(!compare&&matching.length>1)return invalid('Plusieurs colonnes portent les mêmes dates. Vérifiez la version du budget.')
 const header=compare?headers[0]:matching[0]
 if(!header)return invalid('Aucune colonne budgétaire ne correspond aux dates de cet exercice.')
 if(compare){
  const range=first.find(c=>/exercice du/i.test(c.s))?.s.match(/\d\d\/\d\d\/\d{4}/g)||[]
  if(!inPeriod(isoDate(range[0]),isoDate(range[1]),ex))return invalid('Le comparatif concerne un autre exercice.')
 }
 const index=headers.indexOf(header)
 if(!compare&&index<headers.findIndex(h=>/REGUL/i.test(h.s)))return invalid('Cette colonne rappelle un budget antérieur. Choisissez le budget source de cet exercice.')
 let version=compare?'Initial':/REGUL/i.test(header.s)?'Révisé':'Proposé'
 const ledger=new Map(),seen=new Set()
 let control=null,sourcePage=0,actual=null
 for(const [i,cells] of pages.entries()){
  const head=cells.filter(c=>/^(?:Budget|REGUL BUD)$/i.test(c.s))[index]
  if(!head||normalize(header.s)!==normalize(head.s)||(!compare&&!inPeriod(...periodOf(cells,head),ex)))return invalid('Les en-têtes ou les périodes changent entre les pages. Vérifiez le tableau.')
  const column=cellsOf(cells,head)
  const codes=cells.filter(c=>/^\d{8}\s/.test(c.s)&&c.x<head.x&&c.y<head.y)
  for(const entry of codes){
   const code=entry.s.slice(0,8),name=category(code,names)
   const values=column.filter(c=>same(c,entry.y))
   if(values.length>1||seen.has(code)||(!values.length&&compare))return invalid(l10n('Compte ambigu ou montant manquant. Vérifiez la page')+' '+(i+1)+'.')
   seen.add(code)
   const item=ledger.get(name)||{category:name,amount:'0,00',page:i+1,pages:[]}
   // Les cellules non chiffrées d’une colonne ICS sont laissées vides. Les totaux imprimés font foi.
   if(values.length){
    const value=num(values[0])
    if(!item.pages.length||(!amountInCents(item.amount)&&value))item.page=i+1
    item.amount=decimal(amountInCents(item.amount)+value)
    if(!item.pages.includes(i+1))item.pages.push(i+1)
   }
   ledger.set(name,item)
  }
  if(i===pages.length-1){
   const printed=compare?column.at(-1):column.find(c=>cells.some(k=>Math.abs(k.y-c.y)<4&&normalize(k.s).replaceAll(' ','')==='totalgeneral'))
   if(!printed||codes.some(c=>c.y<=printed.y))return invalid('Le total imprimé de la colonne est introuvable.')
   const totals=cells.filter(c=>same(c,printed.y)&&num(c)!=null)
   if(compare&&(totals.length!==6||num(totals[0])-num(printed)!==num(totals[2])))return invalid('Le total du comparatif est incohérent.')
   // Le comparatif reprend le dernier budget applicable, sans en préciser la version.
   if(compare&&num(totals[4])!==0)version=''
   control=num(printed);sourcePage=i+1
   actual=num(totals[0])
  }
 }
 const items=[...ledger.values()].sort((a,b)=>a.category.localeCompare(b.category,'fr'))
 if(!items.length||control==null||sum(items)!==control)return invalid('Les lignes du budget ne correspondent pas au total imprimé. Aucune ventilation proposée.')
 if([...seen].some(isWorkAccount))return {...invalid('Comparatif comprenant des travaux hors budget courant. Conservez cette pièce comme justificatif. Le vote vient du PV et les dépenses du relevé détaillé.'),
  workComparison:true,actual,workControl:control,sourcePage}
 return {type:'budget',version,comparative:compare,total:decimal(control),items,actual,sourcePage,
  note:formatText('{accounts} comptes regroupés en {count} postes · {year} · total de la colonne p. {page}.',
   {accounts:seen.size,count:items.length,year:ex.id,page:sourcePage})+
   (compare?' '+l10n('Seul le budget est repris. Les dépenses viennent du relevé détaillé.'):'')}
}

function party(label,nature){
 if(nature==='Ventilation interne')return nature
 if(/^Prov\./i.test(label))return 'Estimation · promoteur'
 if(/^(Commission|Frais Adhésion)/i.test(label))return 'Banque'
 if(/^0021/.test(label))return 'Eau · estimation'
 return label.split(/\s+-\s+/)[0].trim().slice(0,120)
}
function movement(label,cents){
 if(/^(quote-part|repartition|rechauffage)\b/.test(normalize(label)))return 'Ventilation interne'
 if(/\bProv\./i.test(label))return cents<0?'Estimation créditrice':'Charge estimée'
 return cents<0?'Régularisation créditrice':'Charge'
}
function printedReference(label){
 // Le fournisseur peut être suivi de son agence ou de son ancienne enseigne.
 // « FAC » est une légende si elle est séparée du code, un préfixe sinon.
 for(const tail of label.split(/\s+-\s+/).slice(1)){
  const code=tail.replace(/^(?:facture|fac|avoir)(?:\s+|(?=n[°º]))(?:n[°º]\s*)?/i,'').split(/\s+/,1)[0]
  if(validLedgerCode(code))return code
 }
 return ''
}
function validLedgerCode(code){
 // Comme DocumentIntake::validLedgerCode, limiter la barre oblique aux
 // séries de facturation identifiées, avec année puis numéro séquentiel.
 if(code.includes('/'))return /^(?:F(?:A|AC|ACT|C|CV|V|T)?|INV)\d{2}(?:\d{2})?\/(?!(?:19|20)\d{2}$)\d{4,16}$/i.test(code)
 if(!/^[A-Z0-9][A-Z0-9._-]{1,46}[A-Z0-9]$/i.test(code)||!/\d/.test(code)||/\.\.|\.(?:pdf|xlsx?|docx?|csv)$/i.test(code))return false
 // 26-05-2026 est une date, 26-05-1103 peut être une série AA-MM-NNNN.
 return !/^(?:\d{1,2}[.-]\d{1,2}(?:[.-](?:\d{2}|(?:19|20)\d{2}))?|\d{1,2}[.-](?:19|20)\d{2}|(?:19|20)\d{2}(?:[.-](?:\d{1,2}(?:[.-]\d{1,2})?|(?:19|20)\d{2}))?|(?:T|TRIM|S|SEM|Q)[1-4][.-]?(?:\d{2}|(?:19|20)\d{2}))$/i.test(code)
}
export const isWorkAccount=code=>/^671\d{5}$/.test(code)
export const statementLimit=1000
function statement(pages,ex,names){
 const range=pages[0].find(c=>/^du \d\d\/\d\d\/\d{4} au /i.test(c.s))?.s.match(/\d\d\/\d\d\/\d{4}/g)||[]
 if(!inPeriod(isoDate(range[0]),isoDate(range[1]),ex))return invalid('La période du relevé diffère de l’exercice sélectionné.')
 const items=[],transfers=new Map()
 let account='',control=null,sourcePage=0,project=''
 for(const [index,cells] of pages.entries()){
  const page=index+1
  const head=col(cells,'montant')
  if(!head)return invalid(l10n('La colonne Montant est introuvable p.')+' '+page+'.')
  const column=cellsOf(cells,head)
  const dates=cells.filter(c=>/^\d\d\/\d\d\/\d{4}$/.test(c.s)&&c.y<head.y&&c.x<head.x)
  for(const c of cells){
   const section=c.s.match(/^\d{4}\s+(?:TVX|TRAVAUX)\s+(.+)$/i)
   if(/^\d{4}\s/.test(c.s)&&c.x<head.x)project=section?section[1].trim():''
   if(/^\d{8}\s/.test(c.s)&&c.x<head.x)account=c.s.slice(0,8)
   if(!dates.includes(c))continue
   const values=column.filter(v=>same(v,c.y))
   const date=isoDate(c.s)
   if(!account||!date||values.length!==1||date<ex.start||date>ex.end)return invalid(l10n('Écriture ou date ambiguë p.')+' '+page+l10n('. Vérifiez le relevé.'))
   const amount=num(values[0])
   const label=cells.filter(x=>x.x>c.end&&x.x<values[0].x&&same(x,c.y)).map(x=>x.s).join(' ')
   const nature=movement(label,amount)
   const transfer=nature==='Ventilation interne'
   // Repère de ligne stable, distinct d’un numéro de facture fournisseur.
   const invoice=isWorkAccount(account)&&label.match(/\s+-\s+(?:facture\s+(?:n°\s*)?)?(\d{4,12})\s+(?=[a-zÀ-ÿ])/i)
   const reference=invoice?.[1]||`${l10n("Relevé")} ${date} · ${account} · p. ${page} L${dates.indexOf(c)+1}`
   // Plusieurs comptes peuvent reprendre la même facture. Conserver le repère
   // unique de l’écriture et, séparément, le code imprimé après le fournisseur.
   const printed=nature==='Charge'&&!invoice&&printedReference(label)
   const entry={date,supplier:party(label,nature),category:category(account,names),amount:decimal(amount),page,accountCode:account,
    type:transfer||amount<0||nature!=='Charge'?'Régularisation':'Facture',reference,nature,
    garageShare:transfer&&account==='60201500'&&amount<0&&/garages? individuels?/i.test(label)}
   if(printed)entry.ledgerReference=printed
   if(isWorkAccount(account))entry.workTitle=/^installation (?:de )?cameras?$/.test(normalize(project))?'Installation de caméras':project
   if(transfer){
    const group='Ventilation '+date+' · '+Math.abs(amount)
    entry.transferGroup=group
    if(!transfers.has(group))transfers.set(group,[])
    transfers.get(group).push(entry)
   }
   items.push(entry)
  }
  const total=cells.find(c=>normalize(c.s)==='total des charges')
  if(total){
   if(control!=null)return invalid('Plusieurs totaux de charges. Séparez les exercices.')
   control=num(column.find(c=>same(c,total.y)));sourcePage=page
  }
 }
 if(!items.length)return invalid('Aucune écriture datée détectée. Vérifiez le format du relevé.')
 if(control==null)return invalid('Total des charges introuvable. Vérifiez que le relevé est complet.')
 if(sum(items)!==control)return invalid(formatText('Les {count} écritures totalisent {sum} € et le PDF indique {total} € p. {page}. Vérifiez les lignes du relevé.',
  {count:items.length,sum:decimal(sum(items)),total:decimal(control),page:sourcePage}))
 if(items.length>statementLimit)return invalid(`${items.length} ${l10n("écritures concordantes. Limite de")} ${statementLimit} ${l10n("lignes par relevé dépassée. Aucune écriture ajoutée.")}`)
 for(const pair of transfers.values())if(pair.length!==2||sum(pair)!==0||pair[0].accountCode===pair[1].accountCode)return invalid('Ventilation interne non équilibrée. Vérifiez les deux comptes.')
 const workItems=items.filter(d=>isWorkAccount(d.accountCode))
 return {type:'statement',items,total:decimal(control),sourcePage,workCount:workItems.length,workTotal:sum(workItems),currentTotal:control-sum(workItems),
  note:`${items.length} ${l10n("écritures datées ·")} ${transfers.size} ${l10n("transferts équilibrés · total vérifié p.")} ${sourcePage}${l10n(". Les repères « Relevé » indiquent la page et la ligne. Les factures d’origine restent à rapprocher.")}`}
}
export function readLedger(pages,exercise,names){
 if(!pages?.length||!pages[0])return null
 const first=pages[0].map(c=>normalize(c.s))
 const isStatement=first.some(s=>/^etat des depenses/.test(s))
 const compare=first.some(s=>/^comparatif budgetaire/.test(s))
 // Reconnaître la structure sans dépendre de l’identité de l’émetteur.
 // Les lecteurs contrôlent ensuite les périodes, les écritures et les totaux.
 if(isStatement){
  if(!first.some(s=>/^\d{8}\s/.test(s))||!first.some(s=>/^du \d\d\/\d\d\/\d{4} au /.test(s))||
     !pages.every(cells=>col(cells,'montant')&&(col(cells,'tva')||col(cells,'dont tva')))||
     !pages.at(-1)?.some(c=>normalize(c.s)==='total des charges'))return null
 }else if(compare){
  if(!first.includes('budget')||!first.some(s=>/exercice du \d\d\/\d\d\/\d{4}/.test(s)))return null
 }else if(!first.includes('regul bud')||!first.includes('budget')||
          !pages[0].some(c=>/^(?:Budget|REGUL BUD)$/i.test(c.s)&&periodOf(pages[0],c).every(Boolean)))return null
 // Ne jamais prendre une écriture ou la période d'une colonne pour le tirage.
 const head=col(pages[0],isStatement?'montant':'budget')
 const header=pages[0].filter(c=>head&&c.y>head.y).map(c=>c.s).join('\n')
 const date=editionDate(header)
 const result=isStatement?statement(pages,exercise,names):budget(pages,exercise,names,compare)
 return {...result,date,editionDate:date}
}
