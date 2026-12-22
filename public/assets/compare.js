import {bannerArt} from './section-art.js'
import {$,state as S,api,esc,icon,button,choices,date,money,canEdit} from './ui.js'
import {versions,difference,duration,periodStatus,profile} from './dashboard-model.js'
import {euros,relative,rate,sourceLinks} from './dashboard-tables.js'
import {alphabet,metric} from './finance-ui.js'

// L’enveloppe retenue vaut pour tout l’exercice, même pour un poste sans montant.
function valuesFor(data,version,category,supplier){
 return data.map(({exercise:e,totals:t})=>{
  const index=supplier?1:version==='auto'?t.referenceIndex:Number(version)
  const lines=category?t.byCategory.find(x=>x.category===category)?.values:t.budgets
  const actual=supplier?(Object.hasOwn(t.suppliers,supplier)?t.suppliers[supplier]:null):lines?.[1]??null
  const n=index===1?actual:index==null?null:lines?.[index]??null
  const diff=index===1||n==null||actual==null?null:actual-n
  return {e,n,actual,diff,index,period:actual==null?'Réalisé absent':periodStatus(e,t,false),days:duration(e)}
 })
}

const dateRange=e=>e.start&&e.end?date(e.start)+' – '+date(e.end):'Dates à préciser'
const dataLink=(url,title)=>`<a href="#${url}">${title} ${icon('arrow')}</a>`
const versionName=row=>row.index==null?'Sans référence':versions[row.index]

function welcome(e){
 const editable=canEdit()
 const steps=[
  ['budget','Budget','Le budget de référence sert de point de départ. Le budget révisé est prioritaire, puis le voté et enfin l’initial.','Voir les budgets'],
  ['expense','Dépenses','Les charges courantes sont comparées au budget, hors provisions et travaux.','Voir les dépenses'],
  ['year','Évolution','Dès que deux exercices sont renseignés, comparez les montants par poste ou par fournisseur.','Voir les exercices']
 ]
 return `<div id="trend">
  <section class="cmp-welcome illustrated-band">
   <div><div class="cmp-kicker">${icon('year')} ${esc(e.id)} · ${dateRange(e)}</div>
   <h2>${editable?'Préparez votre première comparaison':'Les chiffres de la résidence'}</h2>
   <p>${editable?'Importez le budget et le relevé des dépenses du syndic. Après vérification, vous pourrez déjà suivre les écarts sur cet exercice.':'Aucun budget ni relevé de dépenses n’est disponible pour le moment. Les comparaisons apparaîtront dès que les chiffres seront disponibles.'}</p>
   ${editable?button('intake','Importer des documents','upload','cmp-cta'):`<a href="#year" class="btn cmp-cta">${icon('year')} Voir les exercices</a>`}</div>
   ${bannerArt('compare')}
  </section>
  <div class="cmp-cards">${steps.map(([key,title,description,link])=>`<article>
   <span>${icon(key)}</span><div><h3>${title}</h3><p>${description}</p>${dataLink(key,link)}</div>
  </article>`).join('')}</div>
 </div>`
}

const unique=items=>[...new Set(items.filter(Boolean))].sort(alphabet.compare)
function filters(data){
 const categories=unique(data.flatMap(r=>r.totals.byCategory.map(x=>x.category)))
 const suppliers=unique(data.flatMap(r=>Object.keys(r.totals.suppliers)))
 const options=versions.map((x,i)=>[i,i===1?'Dépenses seules':'Budget '+x.toLowerCase()])
 return `<div class="cmp-filters" role="group" aria-label="Filtres du comparatif">
  <label>Montant à comparer<select id="version">${choices([['auto','Budget de référence'],...options],'auto')}</select></label>
  <label>Poste<select id="poste" ${categories.length?'':'disabled'}>${choices([['','Tous les postes'],...categories])}</select></label>
  <label>Fournisseur · dépenses<select id="supplier" aria-describedby="cmp-help" ${suppliers.length?'':'disabled'}>${choices([['','Tous les fournisseurs'],...suppliers])}</select></label>
  <button type="button" data-cmp-reset disabled>${icon('undo')} Réinitialiser</button>
  <span id="cmp-help" class="cmp-name">Choisir un fournisseur affiche uniquement ses dépenses, tous postes confondus. Choisir un poste efface le filtre fournisseur.</span>
 </div>
 <div role="status" class="cmp-name" data-cmp-status></div>
 <div id="trend"></div>`
}

function focus(values,current,other,actualOnly){
 const year=esc(current.e.id)
 if(!other){
  if(actualOnly)return ''
  const use=current.n>0&&current.actual!=null&&current.actual>=0?rate(current.actual/current.n*100)+' du budget':''
  const first=metric('Budget · '+year,money(current.n),versionName(current),'budget','fin-primary')
  const spent=metric('Dépenses',money(current.actual),[current.period,use].filter(Boolean).join(' · '),'expense')
  const delta=metric('Écart au budget',euros(current.diff),'Dépenses − budget','compare',current.diff>0?'fin-over':'')
  return `<div class="fin-metrics">${first+spent+delta}</div>`
 }
 const title=actualOnly?'Dépenses':'Budget'
 const note=row=>actualOnly?row.period:row.index==null?'Aucune version de référence':row.n==null?'Montant non renseigné':'Budget '+versionName(row).toLowerCase()
 const picker=`<label class="cmp-against">Comparer à<select aria-label="Comparer à un autre exercice" data-cmp-base>
 ${choices(values.filter(row=>row!==current).map(row=>row.e.id),other.e.id)}</select></label>`
 const {delta,percent}=difference(current.n,other.n)
 const hint=delta==null?'Deux montants sont nécessaires':other.n===0?'Base à zéro · taux indisponible':
  other.n<0?'Par rapport à '+esc(other.e.id):`<b>${relative(percent)}</b> par rapport à ${esc(other.e.id)}`
 return `<div class="fin-metrics">
  ${metric(title+' · '+year,money(current.n),note(current),actualOnly?'expense':'budget','fin-primary')}
  ${metric(picker,money(other.n),note(other),'year')}
  ${metric('Écart entre exercices',euros(delta),hint,'compare',delta>0?'fin-up':delta<0?'fin-down':'')}
 </div>`
}

function caution(values){
 if(values.length===1)return 'Un seul exercice est disponible. L’évolution apparaîtra dès qu’un second exercice sera renseigné.'
 const scope=new Set(values.map(x=>x.e.scope?.trim()))
 const days=new Set(values.map(x=>x.days))
 return [values.some(x=>!x.e.scope?.trim())?'Certains périmètres ne sont pas précisés.':scope.size>1?'Les périmètres diffèrent.':'',
  days.has(null)?'Certaines durées sont inconnues.':days.size>1?'Les durées diffèrent. Les montants ne sont pas annualisés.':''
 ].filter(Boolean).join(' ')
}

function graph(values,current,other,actualOnly,label){
 const amounts=values.flatMap(x=>actualOnly?[x.actual]:[x.n,x.actual]).filter(n=>n!=null)
 const min=Math.min(0,...amounts),max=Math.max(0,...amounts),span=max-min||1
 const zero=-min/span*100
 const line=(n,kind,title)=>{
  const width=Math.abs(n??0)/span*100
  return `<div class="cmp-bar cmp-${kind}">
   <span class="cmp-name">${title}</span>
   <svg class="trend" width="100%" height="12" aria-hidden="true">
     <rect class="cmp-track" x="0" y="0" width="100%" height="12" rx="5"/>
     ${n==null?'':`<rect class="cmp-value" x="${Math.max(0,zero-(n<0?width:0))}%" width="${width}%" y="0" height="12" rx="5"/>`}
     ${min<0?`<line x1="${zero}%" x2="${zero}%" y1="0" y2="12"/>`:''}
   </svg>
   <b>${money(n)}</b>
  </div>`
 }
 const chart=values.map(row=>`<div class="cmp-line ${row===current?'cmp-current':row===other?'cmp-base':''}">
  <div class="cmp-label"><b>${esc(row.e.id)}</b>${row===current?'<small>Exercice actif</small>':row===other?'<small>Comparé</small>':''}</div>
  <div>${actualOnly?'':line(row.n,'budget','Budget')}${line(row.actual,'actual','Dépenses')}</div>
 </div>`).join('')
 const note=caution(values)
 return `<article class="cmp-graphic">
  <div class="row"><div><h2>${values.length>1?'Évolution par exercice':actualOnly?'Dépenses de l’exercice':'Budget et dépenses'}</h2>
   <p>${esc(label)}</p></div>
   <div class="cmp-key">${actualOnly?'':'<span class="cmp-budget">Budget</span>'}<span class="cmp-actual">Dépenses</span></div>
  </div>
  ${amounts.length?chart:'<p class="cmp-no-amount">Aucun montant pour cette sélection. Essayez une autre version du budget ou réinitialisez les filtres.</p>'}
  ${note?`<div class="cmp-advice">${icon('year')}<span>${note}</span></div>`:''}
 </article>`
}

function details(values,current,actualOnly){
 const headers=['Exercice','Périmètre','Version',actualOnly?'Dépenses':'Budget','Évolution','Dépenses','Écart au budget','Situation']
 const rows=values.map(({e,index,n,actual,diff,period,days},i)=>{
  const {delta,percent}=difference(n,values[i-1]?.n)
  const refs=n==null&&actual==null?'':`<details data-evidence="${i}"><summary>Justificatifs</summary><div aria-live="polite"></div></details>`
  const cells=[
   `<b>${esc(e.id)}</b><small>${dateRange(e)}</small>${refs}`,esc(e.scope)||'Non précisé',
   versionName(values[i]),`<b>${money(n)}</b>`,
   delta==null?'—':euros(delta)+(percent!=null&&values[i-1].n>0?`<small>${relative(percent)}</small>`:''),
   money(actual),`<b class="${diff>0?'cmp-over':''}">${euros(diff)}</b>`,
   `<span class="cmp-status">${esc(period)}</span><small>${days==null?'Durée inconnue':days+' jours'}</small>`
  ]
  return `<tr${values[i]===current?' class="cmp-current"':''}>${cells.map((s,k)=>`<td data-label="${headers[k]}">${s}</td>`).join('')}</tr>`
 })
 return `<div class="scroll cmp-detail${actualOnly?' cmp-only':''}${values.length===1?' cmp-single':''}">
  <h2>Détail par exercice</h2>
  <p>${values.length>1?'L’évolution compare '+(actualOnly?'les dépenses':'le budget')+' à la ligne précédente. ':''}${actualOnly?'':'L’écart au budget correspond aux dépenses moins le budget. '}Un tiret indique un montant absent ou non applicable.</p>
  <table aria-label="Montants par exercice"><thead><tr>${headers.map(h=>`<th scope="col">${h}</th>`).join('')}</tr></thead>
  <tbody>${rows.join('')}</tbody></table>
  <details class="cmp-legend"><summary>Comment lire ces chiffres ?</summary>
   <p>Les charges courantes excluent les travaux et les provisions. Le budget de référence retient une seule version par exercice, dans l’ordre révisé, voté, initial. Un réalisé partiel peut encore évoluer. Le pourcentage de variation est affiché si le montant de départ est positif.</p></details>
 </div>`
}

function evidence(root,values,category,supplier){
 for(const panel of root.querySelectorAll('[data-evidence]')){
  panel.ontoggle=async()=>{
   const slot=panel.querySelector('div')
   if(!panel.open||slot.textContent)return
   const {e,index}=values[Number(panel.dataset.evidence)]
   slot.textContent='Chargement…'
   try{
    const view=await api('dashboard',null,null,{exercise:e.id})
    if(!panel.isConnected)return
    if(view.exercise.id!==e.id||view.exercise.rev!==e.rev)throw Error('Exercice modifié. Actualisez le comparatif.')
    const p=profile(view)
    const lines=[...(index==null||index===1?[]:p.lines[index]),...p.current]
    const subset=lines.filter(d=>(!category||d.category===category)&&(!supplier||d.supplier===supplier))
    slot.innerHTML=sourceLinks(p,subset)||'Aucun justificatif lié à cette sélection.'
   }catch(err){slot.textContent=err.message}
  }
 }
}

function bind(root,data){
 root.innerHTML=filters(data)
 const find=s=>root.querySelector(s)
 const version=find('#version'),poste=find('#poste'),supplier=find('#supplier'),reset=find('[data-cmp-reset]')
 const trend=find('#trend'),i=data.findIndex(x=>x.exercise.id===S.id)
 const initialBase=(data[i-1]||data[i+1])?.exercise.id
 const collective=data.some(row=>row.totals.collective)
 let base=initialBase,chosen='auto'
 function draw(){
  version.disabled=!!supplier.value
  version.value=supplier.value?'1':chosen
  reset.disabled=chosen==='auto'&&!poste.value&&!supplier.value&&base===initialBase
  const values=valuesFor(data,version.value,poste.value,supplier.value)
  const current=values[i],other=values.find(row=>row.e.id===base),actualOnly=version.value==='1'
  const label=supplier.value?supplier.value+' · Tous les postes'+(collective?' · Uniquement les dépenses partagées individuellement':''):
   poste.value?'Poste · '+poste.value:'Charges courantes hors travaux et provisions'
  trend.innerHTML=focus(values,current,other,actualOnly)+graph(values,current,other,actualOnly,label)+details(values,current,actualOnly)
  const summary=row=>row.e.id+' · '+(row.n==null?'montant indisponible':money(row.n))
  find('[data-cmp-status]').textContent=[version.selectedOptions[0].textContent,label,summary(current),other&&summary(other)].filter(Boolean).join('. ')
  const picker=find('[data-cmp-base]')
  if(picker)picker.onchange=()=>{
   base=picker.value
   draw()
   find('[data-cmp-base]').focus({preventScroll:true})
  }
  evidence(trend,values,poste.value,supplier.value)
 }
 version.onchange=()=>{chosen=version.value;draw()}
 poste.onchange=()=>{supplier.value='';draw()}
 supplier.onchange=()=>{poste.value='';draw()}
 reset.onclick=()=>{poste.value=supplier.value='';chosen='auto';base=initialBase;draw();version.focus({preventScroll:true})}
 draw()
}

export function compare(){
 const token=S.id
 queueMicrotask(async()=>{
  const root=$('#comparisons')
  if(!root)return
  try{
   const data=(await api('compare')).reverse()
   if(!root.isConnected||S.id!==token)return
   const active=data.find(row=>row.exercise.id===token)
   if(!active)throw Error('Exercice indisponible. Actualisez la page.')
   if(data.some(r=>r.totals.budgets.some(n=>n!=null)||r.totals.byCategory.some(c=>c.values.some(n=>n!=null))))bind(root,data)
   else root.innerHTML=welcome(active.exercise)
  }catch(err){
   if(root.isConnected)root.innerHTML=`<article><p role="alert">${esc(err.message)}</p><button data-cmp-retry>Réessayer</button></article>`
   const retry=root.querySelector('[data-cmp-retry]')
   if(retry)retry.onclick=()=>S.render()
  }
 })
 return '<section class="fin-page cmp-page" id="comparisons"><article role="status">Chargement des exercices…</article></section>'
}
