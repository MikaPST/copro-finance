import {t as l10n} from './i18n.js'
import {trHtml} from './i18n.js'
import {date,esc,money} from './ui.js'
import {amountInCents} from './expense-form.js'
import {key} from './document-analysis.js'
import {isWorkAccount} from './syndic-tables.js'

// Les lignes repliées et filtrées font toujours partie du contrôle de somme
// et du lot. Les champs restent dans le formulaire, dans l’ordre du PDF.
export function reviewRows(type,rows){
 if(rows.length<8||!['statement','budget'].includes(type))return rows.join('')
 const budget=type==='budget'
 return `<section class="statement-list" aria-label="${trHtml("Vérification des lignes")}">
  <div data-line-tools>
   <input type="search" aria-label="${trHtml("Chercher dans les lignes")}" placeholder="${budget?trHtml('Poste, montant…'):trHtml('Fournisseur, référence, compte…')}">
   <select aria-label="${trHtml("Afficher les lignes")}">
    <option value="all">${trHtml("Toutes les lignes")}</option>
    <option value="invalid">${trHtml("À corriger")}</option>
    ${budget?'':`<option value="similar">${trHtml("Similaires")}</option><option value="work">${trHtml("Travaux")}</option>`}
    <option value="credit">${trHtml("Montants négatifs")}</option>
   </select>
   <small role="status"></small>
  </div>
  ${rows.map(html=>`<details data-entry><summary><span><b></b><small></small></span><strong></strong></summary>${html}</details>`).join('')}
 </section>`
}

export function setupRows(root,showPage){
 const list=root.querySelector('.statement-list')
 if(!list)return
 const tools=list.querySelector('[data-line-tools]'),search=tools.querySelector('input'),choice=tools.querySelector('select')
 const entries=[...list.querySelectorAll('[data-entry]')]
 let data=[]
 function filter(){
  const term=key(search.value),test=choice.value
  let visible=0
  for(const [i,entry]of entries.entries()){
   const d=data[i]
   // Ne pas faire disparaître un champ pendant que l’on le corrige.
   entry.hidden=!entry.contains(document.activeElement)&&(!d.search.includes(term)||test!=='all'&&!d[test])
   if(!entry.hidden)visible++
  }
  tools.querySelector('small').textContent=visible+(' '+l10n('sur')+' ')+entries.length+' · '+l10n('Le contrôle porte sur toutes les lignes.')
 }
 tools.oninput=e=>{e.stopPropagation();filter()}
 tools.onkeydown=e=>{if(e.key==='Enter')e.preventDefault()}
 function reset(){
  if(choice.value==='all'&&!search.value)return
  choice.value='all';search.value='';filter()
 }
 // Une erreur hors du filtre doit rester accessible au clavier.
 list.addEventListener('invalid',e=>{
  const entry=e.target.closest('[data-entry]')
  if(entry){reset();entry.open=true}
 },true)
 for(const entry of entries)entry.ontoggle=()=>{
  if(entry.open&&entry.isConnected)showPage(Number(entry.querySelector('[name=page]').value))
 }
 list.showGroup=group=>{
  search.value='';choice.value=group;filter()
  list.scrollIntoView({block:'start'})
  entries.find(e=>!e.hidden)?.querySelector('summary').focus({preventScroll:true})
 }
 list.sync=(lines,similar)=>{
  data=lines.map((d,i)=>{
   const entry=entries[i],amount=amountInCents(d.amount),work=!!d.work||isWorkAccount(d.accountCode)
   const invalid=!!entry.querySelector(':invalid'),duplicate=similar.has(i)||!!entry.querySelector('.intake-match:not([hidden])')
   const name=d.supplier||d.category||l10n('À compléter')
   const ref=d.ledgerReference||(!d.reference?.startsWith('Relevé ')?d.reference:'')
   const hint=['L. '+(i+1),'p. '+(d.page||'—'),d.date&&date(d.date),ref,d.supplier&&d.category,
    work&&!/travaux/i.test(d.category)&&l10n('Travaux'),duplicate&&l10n('Similaire'),invalid&&l10n('À corriger')].filter(Boolean).join(' · ')
   const signature=JSON.stringify([name,hint,amount])
   if(entry.dataset.signature!==signature){
    entry.dataset.signature=signature
    entry.classList.toggle('is-invalid',invalid)
    entry.querySelector('summary').innerHTML=`<span><b>${esc(name)}</b><small>${esc(hint)}</small></span><strong>${money(amount)}</strong>`
   }
   return {work,similar:duplicate,invalid,credit:amount<0,search:key([name,hint,d.reference,d.accountCode,d.workTitle,d.amount].join(' '))}
  })
  for(const opt of choice.options){
   if(opt.value==='all')continue
   opt.dataset.label??=opt.textContent
   opt.textContent=opt.dataset.label+' ('+data.filter(d=>d[opt.value]).length+')'
  }
  filter()
 }
}
