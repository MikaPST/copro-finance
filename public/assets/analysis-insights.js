import {t as l10n, trHtml, locale} from './i18n.js'
import {bannerArt} from './section-art.js'
import {button,esc,icon,money} from './ui.js'
import {profile} from './dashboard-model.js'
import {categoryIcon,quantity,shortName} from './finance-ui.js'

// Les montants, la version de référence et les exclusions sont ceux du tableau de bord.
// Seules les pièces courantes de cet exercice peuvent être reprises dans une question.
function pages(view,p,category){
 const seen=new Set(),links=[]
 for(const [kind,lines] of [['Budget',p.lines[p.budgetIndex]||[]],[l10n("Dépenses"),p.current]]){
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
  const source=((l10n("Écart par poste ·")+" ")+p.exercise.id+' · '+r.category).slice(0,500)
  const title=((l10n("Dépassement ·")+" ")+r.category).slice(0,500)
  const existing=p.topics.findIndex(q=>q.source===source||q.title===title)
  const links=internal?pages(view,p,r.category):[]
  const draft={
   title,source,category:'Budget',priority:'Normale',share:false,
   finding:`${l10n("Sur")} ${p.exercise.id}${l10n(", le poste «")} ${name} ${l10n("» atteint")} ${money(actual)} ${l10n("pour un budget de")} ${money(budget)}, ${l10n("soit")} ${money(r.delta)} ${l10n("de plus.")}`,
   method:l10n("Dépenses courantes du poste moins budget de référence, hors travaux et provisions."),
   question:budget===0?`${l10n("Quelles interventions expliquent les")} ${money(actual)} ${l10n("du poste «")} ${name} ${l10n("», dont le budget était nul ? Pourriez-vous joindre les justificatifs correspondants ?")}`:
    `${l10n("Qu’est-ce qui explique le dépassement de")} ${money(r.delta)} ${l10n("sur le poste «")} ${name} ${l10n("» ? Pouvez-vous détailler les principales dépenses concernées et transmettre les justificatifs ?")}`,
   references:links.slice(0,25).map(l=>l.ref)
  }
  return {name,category:r.category,budget,actual,delta:r.delta,existing,links,draft}
 })
 return {n:p.numbers,items,compared:p.comparable.length,year:p.exercise.id}
}

function row(item,index,edit,pdf){
 const {name,category,budget,actual,delta,existing,links}=item
 const rate=budget>0?'+'+(100*delta/budget).toLocaleString(locale,{maximumFractionDigits:2})+' %':budget===0?l10n("Budget nul"):''
 const action=existing>=0?button('seeQuestion:'+existing,l10n("Voir la question"),'arrow'):
  edit?button('askVariance:'+index,l10n("Préparer une question"),'chat'):''
 const evidence=links.length?`<details class="insight-proof"><summary>${quantity(links.length,'page')} PDF</summary>
   <div class="analysis-links">${links.map(({kind,ref,title})=>pdf(ref.document,ref.page,ref.file,kind,title)).join('')}</div>
   ${links.length>25?`<small>${trHtml("La fiche reprend les 25 premières pages. Vous pouvez ajuster cette sélection.")}</small>`:''}</details>`:''
 return `<article class="insight-row">
   <div class="insight-post">${categoryIcon(category)}<div><h3>${esc(name)}</h3>
    <span>${trHtml("Budget")} <b>${money(budget)}</b> ${trHtml("· Dépenses")} <b>${money(actual)}</b></span>${evidence}</div></div>
   <div class="insight-delta"><strong>+${money(delta)}</strong><small>${rate}</small></div>
   ${action}
  </article>`
}

export function insightsPanel(view,{edit,internal,match,pdf}){
 const {n,items,compared,year}=insights(view,internal)
 const count=items.length
 const missing=n.actual==null||n.reference==null
 const title=missing?(n.actual==null&&n.reference==null?l10n("Budget et dépenses à renseigner"):n.actual==null?l10n("Dépenses à vérifier"):l10n("Budget à renseigner")):
  !compared?l10n("Aucun poste comparable"):!count?l10n("Aucun dépassement sur les postes comparables"):quantity(count,'poste')+' '+l10n('au-dessus du budget')
 const lead=missing?(match?l10n("Un PDF déjà classé peut compléter les chiffres. Vérifiez les lignes avant de les enregistrer."):
  edit?l10n("Renseignez le budget et les dépenses par poste pour faire apparaître les écarts."):l10n("Les chiffres disponibles ne permettent pas encore de comparer les postes.")):
  !compared?l10n("Le budget et les dépenses doivent concerner les mêmes postes."):
  `${quantity(compared,'poste comparé')} ${l10n("· Charges courantes hors travaux et provisions")}${view.exercise.actual_status==='Partiel'?(" "+l10n("· Dépenses partielles")):''}`
 const balance=n.variance==null?'':n.variance===0?l10n("Budget atteint"):n.variance<0?l10n("Sous le budget"):l10n('Au-dessus du budget')
 const next=edit&&(missing||!compared)?(match?button('analyzePdf:'+match.doc.id,(l10n("Vérifier")+" ")+match.label,'document'):
  `<a href="#document">${trHtml("Ouvrir les documents")} `+icon('arrow')+'</a>'):''
 const lines=items.map((item,i)=>row(item,i,edit,pdf))
 return `<section class="insights" aria-label="${trHtml("Écarts budgétaires par poste")}">
  <div class="insight-summary illustrated-band">
   <div><small>${trHtml("Lecture des comptes ·")} ${esc(year)}</small><h2>${title}</h2><p>${lead}</p>
    ${next?`<div class="actions">${next}</div>`:''}
   </div>
   ${count?`<div class="insight-total"><span>${trHtml("Dépassements cumulés")}</span><strong>${money(n.excess)}</strong></div>`:''}
   ${balance?`<div class="insight-total"><span>${trHtml("Au total ·")} ${balance.toLocaleLowerCase('fr')}</span><strong>${money(Math.abs(n.variance))}</strong></div>`:''}
   ${bannerArt('question')}
  </div>
  ${count?`<div class="insight-list">
   <div class="insight-label"><h2>${trHtml("Les écarts à examiner")}</h2><span>${trHtml("Du plus élevé au plus faible")}</span></div>
   ${lines.slice(0,3).join('')}
   ${count>3?`<details class="insight-more"><summary>${count===4?l10n("1 autre poste"):(count-3)+(" "+l10n("autres postes"))} ${trHtml("en dépassement")}</summary>${lines.slice(3).join('')}</details>`:''}
  </div>`:''}
 </section>`
}
