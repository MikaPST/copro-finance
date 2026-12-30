import {t as l10n, trHtml, locale} from './i18n.js'
import {esc,money,choices,url,empty} from './ui.js'
import {versions,breakdown,categories,compareRows,difference} from './dashboard-model.js'
const number=new Intl.NumberFormat(locale,{minimumFractionDigits:2,maximumFractionDigits:2})
export const sign=n=>n>0?'+':''
export const rate=n=>n==null?'—':number.format(n)+' %'
export const relative=n=>n==null?'N/A':sign(n)+rate(n)
export const euros=n=>n==null?'—':sign(n)+money(n)
export function sourceReferences(p,lines){
 const unique=new Map()
 for(const line of lines){
  const refs=[...(line.references||[])]
  if(line.document)refs.push({document:line.document,page:line.page})
  for(const ref of refs){
   const doc=p.documents.find(d=>ref.document?d.id===ref.document:d.filename===ref.file)
   if(!doc)continue
   const params={exercise:p.exercise.id,file:doc.id}
   if(ref.document&&ref.file)params.version=ref.file
   else if(doc.file)params.version=doc.file
   const page=Number.isInteger(ref.page)&&ref.page>0?ref.page:null
   const href=url('pdf',params)+(page?'#page='+page:'')
   const text=doc.title+(page?' · p. '+page:'')
   unique.set(href,{href,title:doc.title,page,text,year:p.exercise.id})
  }
 }
 return [...unique.values()]
}
export function referenceLinks(refs,{compact=false,singleLabel=''}={}){
 if(!refs.length)return ''
 const label=refs.length===1?singleLabel:''
 const links=refs.map(({href,title,page,text,year})=>{
  const short=label||(compact&&page?title.split(' · ')[0]:'')
  const tag=short?`${esc(short)}${page?' · p. '+page:''} ↗`:esc(text)
  return `<a href="${esc(href)}" target="_blank" rel="noopener" title="${esc(text)}" aria-label="${esc(text)} · ${esc(year)} · ${trHtml("Ouvrir le PDF")}">${tag}</a>`
 })
 const content=`<span class="refs">${links.join(' ')}</span>`
 return refs.length>1?`<details><summary>${refs.length} ${trHtml("références PDF")}</summary>${content}</details>`:content
}
export function sourceLinks(p,lines,compact=false){
 return referenceLinks(sourceReferences(p,lines),{compact})
}
export function picker(name,label,options,value,owner){
 return `<label>${esc(label)}<select data-option="${name}" aria-label="${esc(label)} · ${esc(owner)}">${choices(options,value)}</select></label>`
}
const versionChoices=p=>[['auto',(l10n("Référence ·")+" ")+l10n(versions[p.budgetIndex]||'absente')],...versions.map((name,i)=>[i,l10n(name)+(p.budgets[i]==null?' '+l10n('(absent)'):'')])]
const selected=(p,v)=>v==='auto'?p.budgetIndex:Number(v)
// Si le réalisé manque, montrer d'abord le budget disponible, puis l'initial s'il est distinct.
function versionsFor(a,b,opt){
 const budgetFirst=!b&&a.numbers.actual==null&&a.budgetIndex!=null
 const initial=budgetFirst&&a.budgetIndex!==0&&a.budgets[0]!=null
 return [opt.version??(b||budgetFirst?'auto':1),opt.baseVersion??(budgetFirst?(initial?0:1):'auto')]
}
const groups={supplier:l10n("Fournisseur"),category:l10n("Poste"),type:l10n("Nature"),month:l10n("Mois"),quarter:l10n("Trimestre")}
const filterChoices=(a,b,key)=>[['',l10n("Tous")],...new Set([...a.current,...(b?.current||[])].map(d=>d[key]).filter(Boolean))]
export function tableFilters(key,a,b,opt,title){
 const pick=(name,label,values,defaultValue='')=>picker(name,label,values,opt[name]??defaultValue,title)
 const grouped=key==='breakdown'
 let filters
 if(grouped&&(a.totals.collective||b?.totals.collective)){
  const options=Object.entries(groups).filter(([id])=>['category','month','quarter'].includes(id))
  if(!options.some(([id])=>id===opt.group))opt.group='category'
  opt.supplier=opt.category=''
  filters=pick('group',l10n("Ventiler par"),options,'category')
 }else if(grouped){
  const posts=filterChoices(a,b,'category'),suppliers=filterChoices(a,b,'supplier')
  if(!posts.includes(opt.category))opt.category=''
  if(!suppliers.includes(opt.supplier))opt.supplier=''
  filters=pick('group',l10n("Ventiler par"),Object.entries(groups),'supplier')+pick('category',l10n("Poste"),posts)+pick('supplier',l10n("Fournisseur"),suppliers)
 }else{
  const [col1,col2]=versionsFor(a,b,opt)
  filters=pick('version',l10n("Montant affiché"),versionChoices(a),col1)+pick('baseVersion',l10n("Comparer avec"),versionChoices(b||a),col2)
 }
 const show=(!grouped||b)?pick('show',l10n("Écarts"),[['',l10n("Tous")],['over',l10n("Positifs")],['under',l10n("Négatifs")],['missing',l10n("Donnée manquante")]]):''
 return `<div class="dash-filters">${filters}${show}<label>${trHtml("Rechercher")}<input data-option="search" type="search" aria-label="${trHtml("Rechercher ·")} ${esc(title)}" placeholder="${trHtml("Filtrer les lignes")}" value="${esc(opt.search)}"></label></div>`
}
function cell(p,row){
 return row?`<b>${money(row.n)}</b>${sourceLinks(p,row.lines)}`:`<span class="missing">${trHtml("Absent")}</span>`
}
export function renderTable(key,a,b,opt){
 const grouped=key==='breakdown'
 const ref=b||a
 const compare=!grouped||!!b
 const [col1,col2]=versionsFor(a,b,opt)
 const v=selected(a,col1),bv=selected(ref,col2)
 const collective=!!(a.totals.collective||b?.totals.collective)
 const group=opt.group||(collective?'category':'supplier')
 const rollup=p=>breakdown(p,group,opt.category,opt.supplier,!!b)
 const left=grouped?rollup(a):categories(a,v)
 const right=grouped?(b?rollup(b):new Map()):categories(ref,bv)
 const rows=compareRows(left,right,compare?opt:{...opt,show:'',sort:['label','amount'].includes(opt.sort)?opt.sort:'label'})
 const title=grouped?groups[group]:l10n("Poste")
 const header=(id,label)=>{
  const sorted=(opt.sort||'label')===id
  const dir=sorted?(opt.dir===-1?'descending':'ascending'):'none'
  return `<th scope="col" aria-sort="${dir}"><button type="button" data-sort="${id}" aria-label="${trHtml("Trier par")} ${esc(label)}">${esc(label)} <span aria-hidden="true">${sorted?(opt.dir===-1?'↓':'↑'):'↕'}</span></button></th>`
 }
 const leftTitle=(l10n(versions[grouped?1:v])||l10n("Référence absente"))+' · '+a.exercise.id
 const rightTitle=(l10n(versions[grouped?1:bv])||l10n("Référence absente"))+' · '+ref.exercise.id
 const sum=(list,k)=>list.reduce((n,r)=>r[k]==null?n:(n??0)+r[k],null)
 const total=sum(rows,'amount'),otherTotal=sum(rows,'reference')
 const matched=rows.filter(r=>r.delta!=null)
 const {delta,percent}=difference(sum(matched,'amount'),sum(matched,'reference'))
 const intro=`<p class="caption">${rows.length} ${rows.length>1?l10n("lignes affichées"):l10n("ligne affichée")}. ${compare&&matched.length<rows.length?(l10n("L’écart porte sur les lignes renseignées des deux côtés.")+" "):''}${compare&&(matched.some(r=>r.reference===0)||delta!=null&&percent==null)?l10n("Le pourcentage est indisponible (N/A) quand la référence vaut zéro."):''}</p>`
 const period=['month','quarter'].includes(group)?(" "+l10n("Regroupement par date d’écriture, selon le calendrier civil.")):''
 const hint=grouped?`<p class="caption">${collective?l10n("Totaux des charges courantes"):l10n("Charges courantes détaillées uniquement")}${trHtml(", hors travaux et provisions.")}${period}</p>`:
  `<p class="caption">${trHtml("La référence est choisie pour tout l’exercice, dans l’ordre révisé, voté, initial. Un poste absent reste vide.")}</p>`
 if(!rows.length)return hint+empty(l10n("Aucune ligne disponible pour ces exercices et ces filtres."))
 const body=rows.map(r=>`<tr><th scope="row">${esc(r.label)}</th><td>${cell(a,r.current)}</td>${compare?
   `<td>${cell(ref,r.base)}</td><td>${euros(r.delta)}</td><td>${r.delta==null?'—':relative(r.percent)}</td>`:
   `<td>${r.current.count??r.current.lines.length}</td><td>${total===0?'N/A':rate(100*r.amount/total)}</td>`}</tr>`).join('')
 const comparable=matched.length>1?l10n("lignes comparables"):l10n("ligne comparable")
 const summary=`<div class="dash-totals"><div><small>${leftTitle}</small><b>${money(total)}</b></div>${compare?`<div><small>${rightTitle}</small><b>${money(otherTotal)}</b></div><div><small>${matched.length?(l10n("Écart sur")+" ")+matched.length+' '+comparable:l10n("Aucune ligne comparable")}</small><b>${delta==null?'—':euros(delta)+' · '+relative(percent)}</b></div>`:''}</div>`
 return `${summary}${intro}${hint}<div class="scroll" tabindex="0" role="region" aria-label="${trHtml("Tableau par")} ${esc(title)}"><table>
  <thead><tr>${header('label',title)}${header('amount',leftTitle)}
  ${compare?header('reference',rightTitle)+header('delta',l10n("Écart €"))+header('percent',l10n("Écart %")):`<th scope="col">${trHtml("Écritures")}</th><th scope="col">${trHtml("Part affichée")}</th>`}
  </tr></thead><tbody>${body}</tbody></table></div>`
}
