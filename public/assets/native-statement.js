import {t as l10n, formatText} from './i18n.js'
// Relevés natifs simples. Une colonne explicite par champ, une cellule par valeur.
// Ne jamais compléter des lignes perdues avec le solde de la dernière page.
import {normalize,numberOf} from './finance-ui.js'
import {amountInCents} from './expense-form.js'
import {decimal,key,statementColumn,statementEntry} from './document-analysis.js'
import {printedPeriods} from './intake-period.js'
import {statementLimit} from './syndic-tables.js'
import {sensitivePages} from './collective-review.js'

const invalid=note=>({type:'document',blocked:true,note})
const title=/^(?:etat|releve|detail) (?:general )?des depenses\b/
const money=/^([+\-−–]?\s*(?:\d{1,3}(?: \d{3})+|\d+)[,.]\d{2})\s*(?:€|eur)?$/i
const total=/^total(?: general| des (?:depenses|charges)(?: courantes)?)?(?: ttc)?\s*:?$/
const special=/\b(?:travaux|tvx|chantiers?|fonds|provisions?|estimations?|ventilation|transfert|repartition|reaffectation|quote[ -]?part|tantiemes|individuel(?:le)?s?|coproprietaires?|solde|report|cumul|sous[ -]?total)\b/
const unsafeHeading=/[$£¥%]|\b(?:usd|chf|gbp|cad|ht|tva|hors taxes)\b|^(?:monsieur|madame|mme|m\.)\s/
const label=row=>normalize(row.map(c=>c.s).join(' ')).replace(/\s+/g,' ')
const column=s=>/^(?:nature|type)(?: de piece)?$/.test(normalize(s))?'kind':statementColumn(s)
const touches=(cell,head)=>cell.end>=head.x-2&&cell.x<=head.end+2
const aligned=(cell,head,headers)=>touches(cell,head)&&!headers.some(other=>other!==head&&touches(cell,other))

function rows(cells){
 const result=[]
 for(const c of [...cells].sort((a,b)=>b.y-a.y||a.x-b.x)){
  if(![c.x,c.end,c.y].every(Number.isFinite)||c.end<=c.x||!c.s?.trim())return []
  const line=result.at(-1)
  if(!line||line[0].y-c.y>2)result.push([c])
  else line.push(c)
 }
 return result.map(line=>line.sort((a,b)=>a.x-b.x))
}

function movement(row,headers,cols,names,page,ex){
 if(row.length!==headers.length||row.some((cell,i)=>!aligned(cell,headers[i],headers)))return null
 const raw=Object.fromEntries(cols.map((k,i)=>[k,row[i].s.trim()]))
 const {kind,...data}=raw
 if(!/^(?:\d{4}-\d\d-\d\d|\d{1,2}[ ./-]\d{1,2}[ ./-]\d{4})$/.test(data.date)||
    !money.test(data.amount)||!key(data.reference)||!key(data.supplier)||data.category&&!key(data.category))return null
 const d=statementEntry(data,names,page)
 if(!d||d.date<ex.start||d.date>ex.end)return null
 const post=data.category?.match(/^(\d{3,8})\b/)?.[1]||numberOf(d.category)
 if(d.accountCode&&!/^6[0-6]\d{6}$/.test(d.accountCode)||post&&!/^6[0-6]/.test(post)||
    post&&d.accountCode&&!d.accountCode.startsWith(post)||special.test(normalize(d.category)))return null
 const cents=amountInCents(d.amount)
 if(kind){
  const type=['Facture','Avoir','Régularisation'].find(t=>normalize(t)===normalize(kind))
  if(!type||type==='Avoir'&&cents>=0||type==='Facture'&&cents<0)return null
  d.type=type
 }
 return d
}

export function readNativeStatement(pdf,ex,names=[]){
 const sheets=pdf.positions
 if(!sheets?.[0]?.length||pdf.bundle||pdf.selection||pdf.scans||pdf.partial||pdf.incomplete?.length||
    sheets.length!==pdf.pages.length||pdf.count!=null&&pdf.count!==sheets.length||
    pdf.pages.some(text=>!text.trim()||/[;|]/.test(text))||sensitivePages(pdf).length)return null
 const items=[],seen=new Set()
 let control=null,schema='',numbered=0
 for(const [index,cells] of sheets.entries()){
  const page=index+1
  const lines=rows(cells||[])
  const start=lines.findIndex(row=>row.some(c=>column(c.s)==='date')&&row.some(c=>column(c.s)==='supplier'))
  if(start<0||!index&&!lines.slice(0,start).some(row=>title.test(label(row))))return null
  const head=lines[start],cols=head.map(c=>column(c.s))
  const layout=[...cols].sort().join(',')
  if(cols.includes(undefined)||cols.includes('workTitle')||new Set(cols).size!==cols.length||
     !cols.includes('reference')||!cols.includes('amount')||!cols.includes('accountCode')&&!cols.includes('category')||
     schema&&schema!==layout)return invalid(formatText('Les colonnes du relevé sont incomplètes ou ambiguës p. {page}.',{page}))
  schema=layout
  const intro=lines.slice(0,start).map(label)
  const periods=printedPeriods(intro)
  if(!index&&!periods.length||periods.some(p=>p.start?p.start!==ex.start||p.end!==ex.end:p.id!==ex.id)||
     intro.some(t=>/^(?:du|exercice|periode)\b/.test(t)&&!printedPeriods([t]).length))
   return invalid(l10n('Vérifiez la période imprimée du relevé et les dates de l’exercice.'))
  const before=items.length
  let pagination=false
  for(const [i,row] of lines.entries()){
   const text=label(row)
   const marker=text.match(/^(?:page )?(\d+)\s*(?:sur|\/)\s*(\d+)$/)
   if(marker){
    if(pagination||+marker[1]!==page||+marker[2]!==sheets.length)return invalid(l10n('Pagination incohérente. Vérifiez que le PDF est complet.'))
    pagination=true;numbered++;continue
   }
   if(special.test(text)||i<=start&&unsafeHeading.test(text)||row.some((c,j)=>j&&c.x<row[j-1].end-1))
    return invalid(formatText('Ce relevé contient des mentions ou cellules à vérifier p. {page}. Aucune ventilation proposée.',{page}))
   if(i<start){
    if(/(?:^|\s)[+-]?\d+[,.]\d{2}(?:€|$|\s)/.test(text)||/^total\b/.test(text))return invalid(formatText('Montant hors tableau p. {page}. Vérifiez le relevé complet.',{page}))
    continue
   }
   if(i===start)continue
   if(control!==null)return invalid(l10n('D’autres lignes suivent le total du relevé.'))
   if(row.length===2&&row.some(c=>total.test(normalize(c.s)))){
    const printed=row.find(c=>money.test(c.s))
    if(!printed||!aligned(printed,head[cols.indexOf('amount')],head)||page!==sheets.length)
     return invalid(l10n('Vérifiez la position du total sur la dernière page.'))
    control=amountInCents(printed.s.match(money)[1].replace(/[−–]/g,'-'))
    if(control===null)return invalid(l10n('Montant du total invalide.'))
    continue
   }
   const d=movement(row,head,cols,names,page,ex)
   if(!d)return invalid(formatText('Écriture ou colonne ambiguë p. {page}. Vérifiez les dates, pièces, postes et montants.',{page}))
   const id=key(d.supplier)+'/'+key(d.reference)
   if(seen.has(id))return invalid(l10n('Même fournisseur et même référence sur plusieurs lignes. Vérifiez la ventilation.'))
   seen.add(id)
   items.push(d)
   if(items.length>statementLimit)return invalid(formatText('Le relevé dépasse la limite de {count} lignes.',{count:statementLimit}))
  }
  if(items.length===before)return invalid(formatText('Aucune écriture lisible p. {page}.',{page}))
 }
 if(numbered&&numbered!==sheets.length)return invalid(l10n('La pagination du relevé est incomplète.'))
 if(control===null||items.reduce((sum,d)=>sum+amountInCents(d.amount),0)!==control)
  return invalid(l10n('Le total imprimé est absent ou diffère de la somme des écritures. Vérifiez le relevé complet.'))
 return {type:'statement',items,total:decimal(control),sourcePage:sheets.length,workCount:0,workTotal:0,currentTotal:control,
  note:formatText('{count} écritures. Total vérifié p. {page}. Contrôlez les colonnes, les postes et la nature des mouvements.',{count:items.length,page:sheets.length})}
}
