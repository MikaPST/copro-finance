import {t as l10n, trHtml} from './i18n.js'
import {bannerArt} from './section-art.js'
import {state as S,rows,canEdit,enabled,icon,esc,button,date,choices} from './ui.js'
import {normalize,quantity} from './finance-ui.js'

const drafts=[
 ['expense',l10n("Facture manquante"),l10n("Dépenses"),l10n("Pouvez-vous transmettre la facture correspondant à cette dépense ?")],
 ['budget',l10n("Écart au budget"),'Budget',l10n("Qu’est-ce qui explique l’écart entre le montant prévu et les dépenses de ce poste ?")],
 ['contract',l10n("Tarif d’un contrat"),l10n("Contrats"),l10n("Quelle clause du contrat justifie cette évolution du tarif ?")]
]
export function reviewDraft(index){
 const draft=drafts[Number(index)]
 if(!draft)return
 const [,title,category,question]=draft
 return {title,category,question,priority:'Normale'}
}

const states=['À traiter','En cours',"Traité"]
const proofStates=['Attendu','Reçu','Terminé']
const cleared=()=>({query:'',status:'',category:''})
let view={}
function section(name,label,symbol,total){
 return `<button type="button" data-review-tab="${name}" aria-controls="review-${name}" aria-pressed="${view.panel===name}">${icon(symbol)}${label}${total!=null?`<span>${total}</span>`:''}</button>`
}
function starters(){
 return `<div class="review-starters">
  <h2>${trHtml("Quel point souhaitez-vous vérifier ?")}</h2>
  <p>${trHtml("Choisissez un exemple et adaptez la question à votre situation. Vous pourrez ensuite décider de la transmettre au syndic.")}</p>
  <div>${drafts.map(([symbol,title,,prompt],i)=>`<button type="button" data-act="reviewDraft:${i}">
   <span class="review-symbol">${icon(symbol)}</span><strong>${title}</strong>${icon('arrow')}<span>${prompt}</span>
  </button>`).join('')}</div>
 </div>`
}
function proofs(topics,legacy,checks,control,evidence){
 const list=legacy.map((label,i)=>`<div class="review-proof" data-proof>
   <div>${control('doc:'+i,label,'check')}</div><span class="analysis-chip analysis-status" data-proof-status></span>
  </div>`)
 const byId=new Map(topics.map((q,i)=>[q.id,i]))
 for(const row of checks){
  const d=row.data,topic=byId.get(d.question)
  list.push(`<div class="review-proof" data-proof>
   <div><h3>${esc(d.title)}</h3>
    ${d.due?`<small>${icon('year')} ${trHtml("Échéance du")} ${date(d.due)}</small>`:''}
    ${topic!=null?`<button type="button" data-review-topic="${topic}">${icon('chat')}${esc(topics[topic].title)}</button>`:''}
    ${evidence(d)}
   </div>
   <span class="analysis-chip analysis-status" data-proof-status="${esc(d.status||proofStates[0])}"></span>
   ${canEdit()?button('form:check:'+row.id,l10n("Modifier"),'pencil'):''}
  </div>`)
 }
 return `<section class="review-block" id="review-proofs" hidden>
  <div class="review-intro">
   <div><h2>${list.length?l10n("Pièces à suivre"):l10n("Aucun justificatif demandé")}</h2>
   <p>${canEdit()?l10n("Ajoutez une pièce à obtenir, puis indiquez sa réception. Le suivi ne déclenche aucun envoi au syndic."):l10n("Retrouvez les pièces demandées pour cet exercice.")}</p></div>
   ${canEdit()?button('form:check',l10n("Ajouter une pièce"),'add','button-confirm'):''}
  </div>
  ${list.join('')}
  ${enabled('document')?`<a href="#document">${icon('document')} ${trHtml("Consulter les documents de l’exercice")} ${icon('arrow')}</a>`:''}
 </section>`
}
export function reviewWorkspace(topics,control,evidence,cards){
 const internal=S.data.user.edit
 const scope=JSON.stringify([S.data.user.id,S.id,internal])
 if(view.scope!==scope)view={scope,panel:'topics',topics:cleared(),proofs:cleared()}
 const legacy=internal?S.data.view.initial.documents||[]:[],checks=internal?rows('check'):[]
 const categories=[...new Set(topics.map(q=>q.category).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'fr'))
 return `<section class="analysis-page review-page" aria-label="${trHtml("Revue des comptes")}">
  <div class="review-hero illustrated-band">
   <div>
    <div class="review-kicker">${icon('review')} ${internal?l10n('Conseil syndical'):l10n("Questions partagées")} · ${esc(S.id)}</div>
    <h2 data-review-title>${internal?l10n("Préparez la revue des comptes"):l10n("Aucune question publiée")}</h2>
    ${!topics.length&&internal?`<p>${trHtml("Regroupez les questions à poser au syndic et suivez ses réponses.")}</p>`:''}
    ${canEdit()?`<div class="actions">${button('form:question',l10n("Nouvelle question"),'add')}</div>`:''}
   </div>
   ${topics.length?`<div class="review-progress"><div><span data-review-count></span><b data-review-percent></b></div><progress aria-label="${trHtml("Sujets traités")}" value="0" max="${topics.length}"></progress></div>`:''}
   ${bannerArt('review')}
  </div>
  ${internal?`<div role="group" aria-label="${trHtml("Rubriques de la revue")}" class="review-nav">
   ${section('topics',l10n("Sujets"),'chat',topics.length)}
   ${section('proofs',l10n("Justificatifs"),'document',legacy.length+checks.length)}
   ${section('notes',l10n("Notes privées"),'lock')}
  </div>`:''}
  <div class="review-tools" hidden>
   <label>${trHtml("Rechercher")}<span>${icon('search')}<input type="search" data-review-find></span></label>
   <label>${trHtml("Catégorie")}<select data-review-category>${choices([['',l10n("Toutes")],...categories])}</select></label>
   <label>${trHtml("Statut")}<select data-review-state></select></label>
   <button type="button" data-review-clear hidden>${icon('close')} ${trHtml("Effacer les filtres")}</button>
   <span data-review-counts aria-live="polite"></span>
  </div>
  <div class="review-no-result" hidden><h2>${trHtml("Aucun résultat")}</h2><p>${trHtml("Modifiez votre recherche ou effacez les filtres pour tout afficher.")}</p></div>
  <section id="review-topics" aria-label="${trHtml("Sujets à vérifier")}">
   ${topics.length?`<div class="analysis-list">${cards}</div>`:canEdit()?starters():internal?`<p class="review-block">${trHtml("Aucun sujet pour cet exercice.")}</p>`:''}
  </section>
  ${internal?proofs(topics,legacy,checks,control,evidence)+`
  <section class="review-block" id="review-notes" hidden>
   <div class="review-intro"><span class="review-symbol">${icon('lock')}</span><div><h2>${trHtml("Bloc-notes du Conseil")}</h2>
   <p>${trHtml("Seuls les administrateurs et le conseil syndical ont accès à ces notes.")}${canEdit()?(" "+l10n("Vos modifications sont enregistrées automatiquement.")):''}</p></div></div>
   ${control('general',l10n("Notes générales du Conseil"))}
  </section>`:''}
 </section>`
}

export function mountReview(root,topics,value){
 if(!root)return
 const find=s=>root.querySelector(s),all=s=>[...root.querySelectorAll(s)]
 const query=find('[data-review-find]'),status=find('[data-review-state]'),category=find('[data-review-category]')
 const cards=all('[data-topic]'),proofs=all('[data-proof]'),tabs=all('[data-review-tab]')
 const topicStates=()=>cards.map((card,i)=>card.querySelector('select[data-field]')?.value||value(topics[i].id+':status')||states[0])
 function progress(){
  const current=topicStates()
  if(!current.length)return
  const n=current.filter(x=>x===states[2]).length,left=current.length-n
  find('[data-review-title]').textContent=left?quantity(left,'sujet')+(" "+l10n("à suivre")):l10n("Tous les sujets sont traités")
  find('[data-review-count]').textContent=(l10n("Sujets traités ·")+" ")+n+(' '+l10n('sur')+' ')+current.length
  find('[data-review-percent]').textContent=Math.round(100*n/current.length)+' %'
  find('progress').value=n
  cards.forEach((card,i)=>{
   const chip=card.querySelector('[data-status-chip]')
   chip.textContent=l10n(current[i])
   chip.dataset.tone=['todo','ongoing','done'][states.indexOf(current[i])]||'todo'
  })
 }
 function proofStatus(row,i){
  const chip=row.querySelector('[data-proof-status]')
  const current=chip.dataset.proofStatus||((row.querySelector('input')?.checked??value('doc:'+i))?'Reçu':'Attendu')
  chip.dataset.tone=current==='Attendu'?'todo':current==='Reçu'?'ongoing':'done'
  chip.textContent=l10n(current)
  return current
 }
 function filter(){
  if(view.panel==='notes')return
  const subject=view.panel==='topics',items=subject?cards:proofs
  if(!items.length)return
  const term=normalize(query.value)
  view[view.panel]={query:query.value,status:status.value,category:category.value}
  const current=subject?topicStates():proofs.map(proofStatus)
  let visible=0
  items.forEach((item,i)=>{
   const q=topics[i]
   const terms=term&&subject?[q.title,q.finding,q.question,q.category,q.hypothesis,q.method,q.source,
    item.querySelector('textarea')?.value??value(q.id+':answer')].join(' '):''
   item.hidden=!!((term&&!normalize(subject?terms:item.textContent).includes(term))||
    (status.value&&current[i]!==status.value)||(subject&&category.value&&category.value!==q.category))
   if(!item.hidden)visible++
  })
  const waiting=current.filter(x=>x==='Attendu').length
  const count=visible<items.length?visible+(' '+l10n('sur')+' ')+items.length:quantity(visible,subject?'sujet':l10n("pièce"))
  find('[data-review-counts]').textContent=count+(subject?'':' · '+waiting+(" "+l10n("en attente au total")))
  find('[data-review-clear]').hidden=!(query.value||status.value||category.value)
  find('.review-no-result').hidden=visible!==0
 }
 function show(panel){
  view.panel=panel
  for(const tab of tabs)tab.setAttribute('aria-pressed',String(tab.dataset.reviewTab===panel))
  for(const section of all(':scope > section'))section.hidden=section.id!=='review-'+panel
  const subject=panel==='topics',items=subject?cards:proofs
  find('.review-tools').hidden=panel==='notes'||!items.length
  find('.review-no-result').hidden=true
  if(panel==='notes')return
  const saved=view[panel]
  query.value=saved.query
  query.placeholder=subject?l10n("Sujet, question, source ou réponse"):l10n("Pièce ou sujet associé")
  category.parentElement.hidden=!subject||category.options.length<3
  category.value=category.parentElement.hidden?'':saved.category
  status.innerHTML=choices([['',l10n("Tous")],...(subject?states:proofStates).map(x=>[x,l10n(x)])],saved.status)
  filter()
 }
 root.addEventListener('input',e=>{
  if([query,status,category].includes(e.target))return filter()
  if(!e.target.hasAttribute('data-field'))return
  if(e.target.tagName==='SELECT'){progress();filter()}
  if(e.target.type==='checkbox')filter()
 })
 root.addEventListener('click',e=>{
  const btn=e.target.closest('button')
  if(!btn)return
  if(btn.dataset.reviewTab)return show(btn.dataset.reviewTab)
  if(btn.hasAttribute('data-review-clear')){
   view[view.panel]=cleared()
   show(view.panel)
   query.focus()
  }
  if(btn.dataset.reviewTopic){
   view.topics=cleared()
   show('topics')
   const heading=cards[btn.dataset.reviewTopic].querySelector('h2')
   heading.tabIndex=-1
   heading.focus({preventScroll:true})
   heading.scrollIntoView({block:'center'})
  }
 })
 progress()
 show(view.panel)
}
