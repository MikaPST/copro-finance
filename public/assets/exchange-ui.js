import {unitLabel} from './i18n.js'
import {t as l10n, trHtml, locale} from './i18n.js'
import {esc,choices,icon,url} from './ui.js'

const paris=new Intl.DateTimeFormat(locale,{dateStyle:'short',timeStyle:'short',timeZone:'Europe/Paris'})
export const when=stamp=>paris.format(new Date(stamp))
export const normalize=s=>s.normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase('fr').trim()
export const control=(name,label,style='',i='')=>`<button type="button" data-sx="${name}" class="${style}">${i?icon(i):''}${esc(label)}</button>`
export const block=(title,text,kind='')=>`<div class="sx-copy ${kind}"><strong>${esc(title)}</strong><p>${esc(text)}</p></div>`
export function pdfTags(row,internal,received=false){
 const refs=received?row.received:row.attachments
 if(!refs?.length)return ''
 return `<div class="sx-pdf-tags" aria-label="${received?l10n("PDF transmis par le syndic"):l10n("Références PDF")}">${refs.map(ref=>{
  const parameters={exercise:internal?row.exercise:'',reference:ref.id}
  const href=received?url(internal?'syndicCouncilPdf':'syndicPdf',parameters):internal?
   url('pdf',{exercise:row.exercise,file:ref.document,version:ref.file}):url('syndicPdf',parameters)
  const link=href+(received?'':'#page='+ref.page)
  const download=received?`<a href="${esc(href+'&download=1')}" class="sx-pdf-download" aria-label="${trHtml("Télécharger")} ${esc(ref.title)}">${icon('export')}</a>`:''
  return `<span><a href="${esc(link)}" target="_blank" rel="noopener" title="${esc(ref.title)}">${icon('document')} ${esc(ref.title)}${received?'':' · p. '+esc(ref.page)}</a>${download}</span>`
 }).join('')}</div>`
}
export function answerInput(name,label,text,limit=30000){
 return `<label>${esc(label)}<textarea class="sx-area" name="${name}" required maxlength="${limit}" rows="5">${esc(text)}</textarea></label>`
}
export function checked(text,bytes=30000){
 const clean=text.trim()
 if(!clean)throw Error(l10n("Complétez tous les champs avant de confirmer."))
 if(new TextEncoder().encode(clean).length>bytes)throw Error((l10n("Ce texte dépasse la limite de")+" ")+bytes+(" "+l10n("octets. Merci de le raccourcir.")))
 return clean
}
export function history(row){
 const list=row?.history||[]
 if(!list.length)return ''
 const pdfCount=list.reduce((count,entry)=>count+(entry.received?.length||0),0)
 const pdfLabel=pdfCount?' · '+pdfCount+(pdfCount===1?(" "+l10n("PDF reçu")):(" "+l10n("PDF reçus"))):''
 return `<details class="sx-history"><summary>${trHtml("Historique des réponses (")}${list.length})${pdfLabel}</summary>${list.map(entry=>
  `<section><small>${when(entry.changed)} ${trHtml("· Heure de Paris")}</small>${block(l10n("Question"),entry.question)}${block(l10n("Réponse"),entry.answer,'sx-answered')}${pdfTags({...entry,exercise:row.exercise},true,true)}</section>`
 ).join('')}</details>`
}
export function mount(root,items,filters,internal,actions,onAction){
 const labels=internal?{all:l10n("Toutes"),draft:l10n("À préparer"),open:l10n('En attente'),answered:l10n('À relire'),closed:l10n("Clôturées"),withdrawn:l10n("Retirées")}:
  {all:l10n("Toutes"),open:l10n("À répondre"),answered:l10n("Répondues"),closed:l10n("Clôturées")}
 const one=internal?{draft:l10n("À préparer"),open:l10n("En attente du syndic"),answered:l10n("Réponse à relire"),closed:l10n("Clôturée"),withdrawn:l10n("Retirée")}:
  {open:l10n("À répondre"),answered:l10n("Réponse envoyée"),closed:l10n("Clôturée")}
 const years=[...new Set(items.map(x=>x.exercise))].sort().reverse()
 if(!years.includes(filters.year))filters.year=''
 if(!Object.hasOwn(labels,filters.tab))filters.tab='all'
 const yearFilter=internal?'':`<label>${trHtml("Exercice")}<select data-sx-year>${choices([['',l10n("Tous les exercices")],...years],filters.year)}</select></label>`
 const search=`<label>${trHtml("Rechercher")}<input data-sx-search type="search" value="${esc(filters.search)}" placeholder="${trHtml("Sujet, question ou réponse…")}"></label>`
 root.innerHTML=`<section class="sx-body" aria-label="${trHtml("Suivi des échanges")}">
  <div class="sx-toolbar">
   <div class="sx-tabs" role="group" aria-label="${trHtml("Filtrer les questions par statut")}">${Object.entries(labels).map(([k,v])=>`<button type="button" data-sx-tab="${k}">${v}<b></b></button>`).join('')}</div>
   <div class="sx-search">${search}${yearFilter}</div>
  </div>
  <div class="sx-summary"><span role="status"></span><small>${trHtml("Heure de Paris")}</small></div>
  <div class="sx-list"></div></section>`
 const list=root.querySelector('.sx-list')
 function card(row,i){
  const title=row.status==='open'&&row.answer?l10n("Complément demandé"):one[row.status]
  return `<article class="sx-card" data-sx-index="${i}" data-sx-status="${row.status}">
    <div class="sx-meta">
     <span class="sx-tag">${title}</span>${internal?'':`<b>${esc(row.exercise)}</b>`}
     ${row.changed?`<small>${trHtml("Mis à jour le")} ${when(row.changed)}</small>`:''}
    </div>
    <h2>${esc(row.title)}</h2>
    <p class="sx-question">${esc(row.question)||l10n("Précisez la question avant de la transmettre.")}</p>
    ${pdfTags(row,internal)}
    ${row.answer?block(row.status==='open'?l10n("Réponse précédente"):internal?l10n("Réponse du syndic"):l10n("Votre réponse"),row.answer,'sx-answered'):''}
    ${internal?'':pdfTags(row,false,true)}
    ${internal?history(row):''}
    <div class="sx-actions">${actions(row)}</div>
   </article>`
 }
 function draw(){
  const q=normalize(filters.search)
  const included=items.map((x,i)=>[x,i]).filter(([x])=>(!filters.year||x.exercise===filters.year)&&
   (!q||normalize([x.title,x.question,x.answer].join(' ')).includes(q)))
  for(const tab of root.querySelectorAll('[data-sx-tab]')){
   const key=tab.dataset.sxTab
   tab.setAttribute('aria-pressed',String(key===filters.tab))
   tab.querySelector('b').textContent=included.filter(([x])=>key==='all'||x.status===key).length
  }
  const visible=included.filter(([x])=>filters.tab==='all'||x.status===filters.tab)
  const count=visible.length
  root.querySelector('.sx-summary span').textContent=count+' '+unitLabel(count,'question')+(count!==items.length?(' '+l10n('sur')+' ')+items.length:'')
  const empty=items.length?l10n("Aucune question avec ces filtres"):l10n("Aucune question reçue")
  list.innerHTML=visible.map(([x,i])=>card(x,i)).join('')||`<div class="sx-empty">${icon('syndic')}<h2>${empty}</h2>
    ${items.length?control('reset',l10n("Réinitialiser les filtres")):`<p>${trHtml("Les questions apparaîtront ici dès que le conseil syndical vous les aura transmises.")}</p>`}
   </div>`
 }
 root.oninput=e=>{
  if(e.target.matches('[data-sx-search]')){filters.search=e.target.value;draw()}
 }
 root.onchange=e=>{
  if(e.target.matches('[data-sx-year]')){filters.year=e.target.value;draw()}
 }
 root.onclick=async e=>{
  const btn=e.target.closest('button')
  if(!btn||btn.disabled)return
  if(btn.dataset.sxTab){filters.tab=btn.dataset.sxTab;return draw()}
  const op=btn.dataset.sx
  if(op==='reset'){
   Object.assign(filters,{tab:'all',search:'',year:''})
   root.querySelector('[data-sx-search]').value=''
   const select=root.querySelector('[data-sx-year]')
   if(select)select.value=''
   return draw()
  }
  if(op)await onAction(op,items[Number(btn.closest('[data-sx-index]').dataset.sxIndex)])
 }
 root.setAttribute('aria-busy','false')
 draw()
}
