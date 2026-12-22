import {state as S,button,canEdit,date,enabled,esc,icon,money,questionPage,rows} from './ui.js'
import {audit,normalize,quantity,searchBox} from './finance-ui.js'
import {pdf,tags} from './records.js'
import {guideBand} from './section-art.js'

function finances(totals){
 const figures=[
  ['expense','Dépenses courantes',totals.budgets[1],'green','Dépenses'],
  ['budget','Budget proposé',totals.budgets[3],'blue','Budgets'],
  ['work','Dépenses de travaux',totals.works,'purple','Travaux']
 ]
 return `<section class="ag-figures" aria-label="Repères financiers de l’exercice">${figures.map(([key,title,value,tone,target])=>{
  const label=`<span class="fin-icon fin-${tone}">${icon(key)}</span>${title}`
  return `<div><div class="fin-title">${label}</div>
    <strong class="${value==null?'ag-missing':''}">${value==null?'Non renseigné':money(value)}</strong>
    ${enabled(key)?`<a href="#${key}">${target} ${icon('arrow')}</a>`:''}</div>`
 }).join('')}</section>`
}

const decided=record=>!!record.data.decision?.trim()

function point(record,index){
 const {data:d,id}=record
 const decision=decided(record)
 const links=(d.document?pdf(d.document,d.page,null,'Justificatif'):'')+tags([record])
 return `<article class="ag-point" data-ag-point>
  <div class="ag-head">
   <span class="ag-number">${String(index+1).padStart(2,'0')}</span>
   <div><h3>${esc(d.title)}</h3><span class="ag-date">${date(d.date)}</span></div>
   <span class="ag-state ${decision?'ag-ready':''}">${icon(decision?'pencil':'chat')}${decision?'Décision préparatoire':'À discuter'}</span>
   ${canEdit()?button('form:assembly:'+id,'Modifier','pencil'):''}
  </div>
  <p>${esc(d.proposal)}</p>
  ${decision?`<div class="ag-decision"><strong>Position du Conseil</strong><p>${esc(d.decision)}</p></div>`:''}
  <div class="ag-source">${d.source?`<span>Origine · ${esc(d.source)}</span>`:''}${links}${audit(record)}</div>
 </article>`
}

function bindPoints(root,records){
 const search=root.querySelector('[data-find="assembly"]')
 const select=root.querySelector('[data-ag-filter]')
 const cards=[...root.querySelectorAll('[data-ag-point]')]
 const reset=root.querySelector('[data-ag-reset]')
 const texts=records.map(({data:d})=>normalize([d.title,d.proposal,d.decision,d.source,date(d.date)].join(' ')))
 function filter(){
  const q=normalize(search.value)
  let count=0
  cards.forEach((card,i)=>{
   const matches=select.value==='all'||(select.value==='prepared')===decided(records[i])
   card.hidden=!matches||!texts[i].includes(q)
   if(!card.hidden)count++
  })
  root.querySelector('[data-ag-results]').textContent=quantity(count,'point')+(count===records.length?'':' sur '+records.length)
  reset.hidden=!q&&select.value==='all'
  root.querySelector('[data-ag-empty]').hidden=count>0
 }
 reset.onclick=()=>{search.value='';select.value='all';filter();search.focus()}
 search.oninput=select.onchange=filter
}

export function assembly(){
 const view=S.data.view,records=rows('assembly'),n=records.length
 const internal=S.data.user.edit,edit=canEdit()
 const questions=questionPage('review')
 const title=n?quantity(n,'point')+(edit?' en préparation':internal?' à consulter':n===1?' publié':' publiés'):
  edit?'Préparer l’assemblée générale':internal?'Aucun point enregistré':'Aucun point publié'
 const help=n?'Les propositions et les décisions préparatoires ne valent pas vote de l’assemblée générale.':
  edit?'Rassemblez les questions, les propositions et les justificatifs à présenter aux copropriétaires.':
  internal?'Cet exercice est archivé. Les repères financiers restent consultables.':'Vous retrouverez ici les points partagés par le Conseil à la publication.'
 const actions=(edit?button('form:assembly','Ajouter un point d’AG','add','guide-primary'):'')+
  (questions?`<a href="#${questions}">Questions ${icon('arrow')}</a>`:'')+
  `<a href="#document">Documents ${icon('arrow')}</a>`
 if(n)queueMicrotask(()=>{
  const root=document.querySelector('[data-ag]')
  if(root&&S.data.view===view)bindPoints(root,records)
 })
 return `<div class="fin-page ag-page" data-ag>
  ${guideBand('assembly',title,help,actions)}
  ${finances(view.totals)}
  ${n?`<section class="ag-agenda" aria-label="Points de l’assemblée générale">
   <div class="ag-tools">
    <h2>${edit?'Points à présenter':internal?'Points de l’exercice':'Points publiés'}</h2>
    ${searchBox('assembly','Rechercher un sujet ou une proposition…','')}
    <select class="exp-choice" aria-label="Avancement des points" data-ag-filter>
     <option value="all">Tous les points</option><option value="open">À discuter</option>
     <option value="prepared">Avec décision préparatoire</option>
    </select>
    <button type="button" data-ag-reset hidden>Réinitialiser</button>
    <span role="status" data-ag-results>${quantity(n,'point')}</span>
   </div>
   <div data-list="assembly">${records.map(point).join('')}</div>
   <p class="empty" data-ag-empty hidden>Aucun point ne correspond à ces filtres.</p>
  </section>`:''}
 </div>`
}
