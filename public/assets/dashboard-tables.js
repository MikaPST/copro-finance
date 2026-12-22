import {esc,money,choices,url,empty} from './ui.js'
import {versions,breakdown,categories,compareRows,difference} from './dashboard-model.js'
const number=new Intl.NumberFormat('fr-FR',{minimumFractionDigits:2,maximumFractionDigits:2})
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
  return `<a href="${esc(href)}" target="_blank" rel="noopener" title="${esc(text)}" aria-label="${esc(text)} · ${esc(year)} · ouvrir le PDF">${tag}</a>`
 })
 const content=`<span class="refs">${links.join(' ')}</span>`
 return refs.length>1?`<details><summary>${refs.length} références PDF</summary>${content}</details>`:content
}
export function sourceLinks(p,lines,compact=false){
 return referenceLinks(sourceReferences(p,lines),{compact})
}
export function picker(name,label,options,value,owner){
 return `<label>${esc(label)}<select data-option="${name}" aria-label="${esc(label)} · ${esc(owner)}">${choices(options,value)}</select></label>`
}
const versionChoices=p=>[['auto','Référence · '+(versions[p.budgetIndex]||'absente')],...versions.map((name,i)=>[i,name+(p.budgets[i]==null?' (absent)':'')])]
const selected=(p,v)=>v==='auto'?p.budgetIndex:Number(v)
// Si le réalisé manque, montrer d'abord le budget disponible, puis l'initial s'il est distinct.
function versionsFor(a,b,opt){
 const budgetFirst=!b&&a.numbers.actual==null&&a.budgetIndex!=null
 const initial=budgetFirst&&a.budgetIndex!==0&&a.budgets[0]!=null
 return [opt.version??(b||budgetFirst?'auto':1),opt.baseVersion??(budgetFirst?(initial?0:1):'auto')]
}
const groups={supplier:'Fournisseur',category:'Poste',type:'Nature',month:'Mois',quarter:'Trimestre'}
const filterChoices=(a,b,key)=>[['','Tous'],...new Set([...a.current,...(b?.current||[])].map(d=>d[key]).filter(Boolean))]
export function tableFilters(key,a,b,opt,title){
 const pick=(name,label,values,defaultValue='')=>picker(name,label,values,opt[name]??defaultValue,title)
 const grouped=key==='breakdown'
 let filters
 if(grouped&&(a.totals.collective||b?.totals.collective)){
  const options=Object.entries(groups).filter(([id])=>['category','month','quarter'].includes(id))
  if(!options.some(([id])=>id===opt.group))opt.group='category'
  opt.supplier=opt.category=''
  filters=pick('group','Ventiler par',options,'category')
 }else if(grouped){
  const posts=filterChoices(a,b,'category'),suppliers=filterChoices(a,b,'supplier')
  if(!posts.includes(opt.category))opt.category=''
  if(!suppliers.includes(opt.supplier))opt.supplier=''
  filters=pick('group','Ventiler par',Object.entries(groups),'supplier')+pick('category','Poste',posts)+pick('supplier','Fournisseur',suppliers)
 }else{
  const [col1,col2]=versionsFor(a,b,opt)
  filters=pick('version','Montant affiché',versionChoices(a),col1)+pick('baseVersion','Comparer avec',versionChoices(b||a),col2)
 }
 const show=(!grouped||b)?pick('show','Écarts',[['','Tous'],['over','Positifs'],['under','Négatifs'],['missing','Donnée manquante']]):''
 return `<div class="dash-filters">${filters}${show}<label>Rechercher<input data-option="search" type="search" aria-label="Rechercher · ${esc(title)}" placeholder="Filtrer les lignes" value="${esc(opt.search)}"></label></div>`
}
function cell(p,row){
 return row?`<b>${money(row.n)}</b>${sourceLinks(p,row.lines)}`:'<span class="missing">Absent</span>'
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
 const title=grouped?groups[group]:'Poste'
 const header=(id,label)=>{
  const sorted=(opt.sort||'label')===id
  const dir=sorted?(opt.dir===-1?'descending':'ascending'):'none'
  return `<th scope="col" aria-sort="${dir}"><button type="button" data-sort="${id}" aria-label="Trier par ${esc(label)}">${esc(label)} <span aria-hidden="true">${sorted?(opt.dir===-1?'↓':'↑'):'↕'}</span></button></th>`
 }
 const leftTitle=(versions[grouped?1:v]||'Référence absente')+' · '+a.exercise.id
 const rightTitle=(versions[grouped?1:bv]||'Référence absente')+' · '+ref.exercise.id
 const sum=(list,k)=>list.reduce((n,r)=>r[k]==null?n:(n??0)+r[k],null)
 const total=sum(rows,'amount'),otherTotal=sum(rows,'reference')
 const matched=rows.filter(r=>r.delta!=null)
 const {delta,percent}=difference(sum(matched,'amount'),sum(matched,'reference'))
 const intro=`<p class="caption">${rows.length} ${rows.length>1?'lignes affichées':'ligne affichée'}. ${compare&&matched.length<rows.length?'L’écart porte sur les lignes renseignées des deux côtés. ':''}${compare&&(matched.some(r=>r.reference===0)||delta!=null&&percent==null)?'Le pourcentage est indisponible (N/A) quand la référence vaut zéro.':''}</p>`
 const period=['month','quarter'].includes(group)?' Regroupement par date d’écriture, selon le calendrier civil.':''
 const hint=grouped?`<p class="caption">${collective?'Totaux des charges courantes':'Charges courantes détaillées uniquement'}, hors travaux et provisions.${period}</p>`:
  '<p class="caption">La référence est choisie pour tout l’exercice, dans l’ordre révisé, voté, initial. Un poste absent reste vide.</p>'
 if(!rows.length)return hint+empty('Aucune ligne disponible pour ces exercices et ces filtres.')
 const body=rows.map(r=>`<tr><th scope="row">${esc(r.label)}</th><td>${cell(a,r.current)}</td>${compare?
   `<td>${cell(ref,r.base)}</td><td>${euros(r.delta)}</td><td>${r.delta==null?'—':relative(r.percent)}</td>`:
   `<td>${r.current.count??r.current.lines.length}</td><td>${total===0?'N/A':rate(100*r.amount/total)}</td>`}</tr>`).join('')
 const comparable=matched.length>1?'lignes comparables':'ligne comparable'
 const summary=`<div class="dash-totals"><div><small>${leftTitle}</small><b>${money(total)}</b></div>${compare?`<div><small>${rightTitle}</small><b>${money(otherTotal)}</b></div><div><small>${matched.length?'Écart sur '+matched.length+' '+comparable:'Aucune ligne comparable'}</small><b>${delta==null?'—':euros(delta)+' · '+relative(percent)}</b></div>`:''}</div>`
 return `${summary}${intro}${hint}<div class="scroll" tabindex="0" role="region" aria-label="Tableau par ${esc(title)}"><table>
  <thead><tr>${header('label',title)}${header('amount',leftTitle)}
  ${compare?header('reference',rightTitle)+header('delta','Écart €')+header('percent','Écart %'):'<th scope="col">Écritures</th><th scope="col">Part affichée</th>'}
  </tr></thead><tbody>${body}</tbody></table></div>`
}
