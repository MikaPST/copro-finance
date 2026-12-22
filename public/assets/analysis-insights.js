import {bannerArt} from './section-art.js'
import {button,esc,icon,money} from './ui.js'
import {profile} from './dashboard-model.js'
import {categoryIcon,quantity,shortName} from './finance-ui.js'

// Les montants, la version de référence et les exclusions sont ceux du tableau de bord.
// Seules les pièces courantes de cet exercice peuvent être reprises dans une question.
function pages(view,p,category){
 const seen=new Set(),links=[]
 for(const [kind,lines] of [['Budget',p.lines[p.budgetIndex]||[]],['Dépenses',p.current]]){
  for(const d of lines){
   if(d.category!==category)continue
   const refs=[...(d.references||[])]
   if(d.document&&!refs.some(ref=>ref.document===d.document&&ref.page===d.page))refs.push({document:d.document,page:d.page})
   for(const {document,file,page} of refs){
    const doc=p.documents.find(d=>d.id===document)
    if(!doc?.file||(file&&file!==doc.file)||view.library?.restricted?.[doc.file]||!Number.isInteger(page)||page<1||page>100000)continue
    const key=document+':'+page
    if(seen.has(key))continue
    seen.add(key)
    links.push({kind,title:doc.title,ref:{document,file:doc.file,page}})
   }
  }
 }
 return links.sort((a,b)=>a.kind.localeCompare(b.kind,'fr')||a.ref.document.localeCompare(b.ref.document)||a.ref.page-b.ref.page)
}

export function insights(view,internal=false){
 const p=profile(view)
 const items=p.overruns.map(r=>{
  const name=shortName(r.category),budget=r.values[p.budgetIndex],actual=r.values[1]
  const source=('Écart par poste · '+p.exercise.id+' · '+r.category).slice(0,500)
  const title=('Dépassement · '+r.category).slice(0,500)
  const existing=p.topics.findIndex(q=>q.source===source||q.title===title)
  const links=internal?pages(view,p,r.category):[]
  const draft={
   title,source,category:'Budget',priority:'Normale',share:false,
   finding:`Sur ${p.exercise.id}, le poste « ${name} » atteint ${money(actual)} pour un budget de ${money(budget)}, soit ${money(r.delta)} de plus.`,
   method:'Dépenses courantes du poste moins budget de référence, hors travaux et provisions.',
   question:budget===0?`Quelles interventions expliquent les ${money(actual)} du poste « ${name} », dont le budget était nul ? Pourriez-vous joindre les justificatifs correspondants ?`:
    `Qu’est-ce qui explique le dépassement de ${money(r.delta)} sur le poste « ${name} » ? Pouvez-vous détailler les principales dépenses concernées et transmettre les justificatifs ?`,
   references:links.slice(0,25).map(l=>l.ref)
  }
  return {name,category:r.category,budget,actual,delta:r.delta,existing,links,draft}
 })
 return {n:p.numbers,items,compared:p.comparable.length,year:p.exercise.id}
}

function row(item,index,edit,pdf){
 const {name,category,budget,actual,delta,existing,links}=item
 const rate=budget>0?'+'+(100*delta/budget).toLocaleString('fr-FR',{maximumFractionDigits:2})+' %':budget===0?'Budget nul':''
 const action=existing>=0?button('seeQuestion:'+existing,'Voir la question','arrow'):
  edit?button('askVariance:'+index,'Préparer une question','chat'):''
 const evidence=links.length?`<details class="insight-proof"><summary>${quantity(links.length,'page')} PDF</summary>
   <div class="analysis-links">${links.map(({kind,ref,title})=>pdf(ref.document,ref.page,ref.file,kind,title)).join('')}</div>
   ${links.length>25?'<small>La fiche reprend les 25 premières pages. Vous pouvez ajuster cette sélection.</small>':''}</details>`:''
 return `<article class="insight-row">
   <div class="insight-post">${categoryIcon(category)}<div><h3>${esc(name)}</h3>
    <span>Budget <b>${money(budget)}</b> · Dépenses <b>${money(actual)}</b></span>${evidence}</div></div>
   <div class="insight-delta"><strong>+${money(delta)}</strong><small>${rate}</small></div>
   ${action}
  </article>`
}

export function insightsPanel(view,{edit,internal,match,pdf}){
 const {n,items,compared,year}=insights(view,internal)
 const count=items.length
 const missing=n.actual==null||n.reference==null
 const title=missing?(n.actual==null&&n.reference==null?'Budget et dépenses à renseigner':n.actual==null?'Dépenses à vérifier':'Budget à renseigner'):
  !compared?'Aucun poste comparable':!count?'Aucun dépassement sur les postes comparables':quantity(count,'poste')+' au-dessus du budget'
 const lead=missing?(match?'Un PDF déjà classé peut compléter les chiffres. Vérifiez les lignes avant de les enregistrer.':
  edit?'Renseignez le budget et les dépenses par poste pour faire apparaître les écarts.':'Les chiffres disponibles ne permettent pas encore de comparer les postes.'):
  !compared?'Le budget et les dépenses doivent concerner les mêmes postes.':
  `${quantity(compared,'poste')} comparé${compared>1?'s':''} · Charges courantes hors travaux et provisions${view.exercise.actual_status==='Partiel'?' · Dépenses partielles':''}`
 const balance=n.variance==null?'':n.variance===0?'Budget atteint':n.variance<0?'Sous le budget':'Au-dessus du budget'
 const next=edit&&(missing||!compared)?(match?button('analyzePdf:'+match.doc.id,'Vérifier '+match.label,'document'):
  '<a href="#document">Ouvrir les documents '+icon('arrow')+'</a>'):''
 const lines=items.map((item,i)=>row(item,i,edit,pdf))
 return `<section class="insights" aria-label="Écarts budgétaires par poste">
  <div class="insight-summary illustrated-band">
   <div><small>Lecture des comptes · ${esc(year)}</small><h2>${title}</h2><p>${lead}</p>
    ${next?`<div class="actions">${next}</div>`:''}
   </div>
   ${count?`<div class="insight-total"><span>Dépassements cumulés</span><strong>${money(n.excess)}</strong></div>`:''}
   ${balance?`<div class="insight-total"><span>Au total · ${balance.toLocaleLowerCase('fr')}</span><strong>${money(Math.abs(n.variance))}</strong></div>`:''}
   ${bannerArt('question')}
  </div>
  ${count?`<div class="insight-list">
   <div class="insight-label"><h2>Les écarts à examiner</h2><span>Du plus élevé au plus faible</span></div>
   ${lines.slice(0,3).join('')}
   ${count>3?`<details class="insight-more"><summary>${count===4?'1 autre poste':(count-3)+' autres postes'} en dépassement</summary>${lines.slice(3).join('')}</details>`:''}
  </div>`:''}
 </section>`
}
