import {normalize,alphabet} from './finance-ui.js'
import {isoDate,key} from './document-analysis.js'

// Le PV permet de proposer des dates, jamais d'inventer une clause du contrat signé.
// Une copie collective peut avoir conservé la période et masqué le prestataire.
export function mandateFromMinutes(pages,exercise,meeting,originalPages){
 if(!meeting||meeting<exercise.start||meeting>exercise.end)return null
 const found=[]
 const text=pages.map(s=>String(s||'').replace(/\s+/g,' '))
 const boundary=/\bquestion n[°º]|\bresolution (?:adoptee|rejetee|refusee|non soumise|non adoptee|ajournee|retiree|reportee|sans objet)/
 const vendor=/\b[Dd][eé]signe (?:comme|en qualit[eé] de) [Ss]yndic\s*[:\-]?\s*(?:[Ll]a soci[eé]t[eé] )?(?:SASU?|SARL|SA|EURL|SNC) ([\p{Lu}0-9][\p{Lu}\d&.'’\-]*(?: [\p{Lu}\d&.'’\-]+){0,5})(?=\s+(?:Immeuble|[Ss]i[eè]ge|[Dd]omicili[eé]|[Cc]apital|[Ll]e |[Ss]on |[Pp]age |\d+[, ]|[Qq]uestion)|[.,;]|$)/u
 for(const [i,raw] of text.entries()){
  const page=normalize(raw)
  const hit=page.match(/\b(?:le )?syndic (?:professionnel )?est designe\b[^.]{0,160}\.\s*(?:son|le) (?:contrat|mandat) prendra effet le (\d{1,2}\/\d{1,2}\/\d{4}),?\s*pour se terminer le (\d{1,2}\/\d{1,2}\/\d{4})\b/)
  if(!hit)continue
  const start=isoDate(hit[1]),end=isoDate(hit[2])
  const designated=isoDate(hit[0].split('.')[0])
  if(!start||!end||start>=end||start>exercise.end||end<exercise.start||designated&&designated!==meeting)continue
  const adjacent=(a,b)=>a>=0&&b<text.length&&(!originalPages||originalPages[b]===originalPages[a]+1)
  const next=adjacent(i,i+1)?' '+normalize(text[i+1]):''
  const after=(page.slice(hit.index+hit[0].length)+next).slice(0,6000)
  const decision=after.match(boundary)?.[0]
  if(decision!=='resolution adoptee'&&!(after.split(boundary)[0].includes('contrat de syndic professionnel adopte au cours de la presente reunion')&&
    (!decision||decision.startsWith('question'))))continue
  const prior=adjacent(i-1,i)?text[i-1]:''
  const context=prior+' '+raw.slice(0,hit.index)
  const firm=context.match(vendor)
  const supplier=firm&&!boundary.test(normalize(context.slice(firm.index+firm[0].length)))?firm[1]:''
  const refs=supplier&&firm.index<prior.length?[i,i+1]:[i+1]
  found.push({start,end,supplier,pages:refs})
 }
 return found.length===1?found[0]:null
}

// Une référence peut être un identifiant récurrent. Elle n’est pas une preuve de facture unique.
export function contractLeads(view,entries,current){
 const contracts=entries.map(e=>e.d)
 const known=new Set(contracts.map(d=>key(d.supplier)))
 const leads=[],periods=new Set()
 for(const {data:m} of view.records.meeting||[]){
  if(!m.mandateStart||!m.mandateEnd||!m.mandatePages)continue
  const period=m.mandateStart+'/'+m.mandateEnd
  const pages=m.mandatePages.split(',').map(Number)
  const source=m.references?.[0]
  const refs=(m.references||[]).filter(r=>r.document===source.document&&r.file===source.file&&pages.includes(r.page))
  if(pages.some(page=>!refs.some(r=>r.page===page))||refs.some(r=>view.library?.restricted?.[r.file]))continue
  if(periods.has(period)||contracts.some(d=>d.start===m.mandateStart&&
     ((m.mandateSupplier&&key(d.supplier)===key(m.mandateSupplier))||/\bsyndic\b/.test(normalize(d.title)))))continue
  periods.add(period)
  const supplier=m.mandateSupplier||''
  if(supplier)known.add(key(supplier))
  leads.push({name:'Mandat de syndic',mandate:true,supplier,start:m.mandateStart,end:m.mandateEnd,references:refs})
 }
 const suppliers=new Map()
 for(const d of current){
  if(d.type!=='Facture'||!d.supplier||known.has(key(d.supplier)))continue
  const group=suppliers.get(d.supplier)||{name:d.supplier,n:0,identified:0,refs:new Set()}
  group.n++
  const ref=d.ledgerReference||(!/^Relevé \d{4}-\d\d-\d\d · \d{8} · p\. \d+ L\d+$/.test(d.reference)?d.reference:'')
  if(key(ref)){group.refs.add(key(ref));group.identified++}
  suppliers.set(d.supplier,group)
 }
 return leads.concat([...suppliers.values()].filter(g=>g.n>=2).sort((a,b)=>b.n-a.n||alphabet.compare(a.name,b.name))
  .slice(0,4).map(({name,n,identified,refs})=>({name,n,identified,referencesCount:refs.size})))
}
