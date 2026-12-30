import {t as l10n, trHtml, locale, unitLabel} from './i18n.js'
// Le visiteur ne reçoit que les données publiques. Aucune dépendance au portail connecté.
import {hex,paintChip} from './task-colors.js'
import {taskBanner} from './task-card.js'
const esc=v=>String(v).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;')
const lanes=['À faire','En cours','Terminé'].map(label=>l10n(label))
const month=new Intl.DateTimeFormat(locale,{month:'long',year:'numeric',timeZone:'UTC'})
const shortMonth=new Intl.DateTimeFormat(locale,{month:'short',timeZone:'UTC'})
export const deadline=value=>new Date(value*1000).toLocaleString(locale,{timeZone:'Europe/Paris',dateStyle:'long',timeStyle:'short'})+' (Paris)'
function cardHtml({title,description,labels,status,photos=[]}){
 const keys=photos.filter(key=>/^[a-f0-9]{64}$/.test(key))
 const count=keys.length?' · '+keys.length+' '+esc(unitLabel(keys.length,'photo')):''
 return `<article class="task-public-card">
   ${taskBanner(esc(title),status)}
   ${labels.length?`<div class="task-public-tags"${labels.length>2?` data-extra="+${labels.length-2}"`:''}>${labels.map(({name,color})=>
    `<span class="task-chip" data-public-color="${hex(color)}">${esc(name)}</span>`).join('')}</div>`:''}
   ${description?`<p>${esc(description)}</p>`:''}
   <button type="button" class="task-public-open" aria-haspopup="dialog" data-photos="${keys.join(' ')}"
    aria-label="${trHtml("Voir le détail de")} ${esc(title).replaceAll('"','&quot;')}${count}">${trHtml("Voir le détail")}${count}<span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4.5 12h15m-6.5-6.5 6.5 6.5-6.5 6.5"/></svg></span></button>
  </article>`
}

// Conserver le texte tel quel. Seules les adresses web explicites deviennent des liens.
function showDescription(container,text){
 let cursor=0
 for(const match of text.matchAll(/(?:^|[\s([«“"'])(https?:\/\/[^\s<>"«»“”]+)/giu)){
  const raw=match[1]
  const start=match.index+match[0].length-raw.length
  let value=raw.replace(/[.,;:!?'\]}…]+$/u,'')
  if(value.endsWith(')')&&value.split(')').length>value.split('(').length)value=value.slice(0,-1)
  let url
  try{url=new URL(value)}catch{continue}
  if(!['http:','https:'].includes(url.protocol)||url.username||url.password||/[\\\u0000-\u001f\u202a-\u202e\u2066-\u2069]/u.test(value))continue
  const link=document.createElement('a')
  link.textContent=value
  link.href=url.href
  link.target='_blank'
  link.rel='noopener noreferrer nofollow ugc'
  link.referrerPolicy='no-referrer'
  link.title=l10n("Ouvrir dans un nouvel onglet")
  container.append(text.slice(cursor,start),link)
  cursor=start+value.length
  if(window.self!==window.top){
   // Les anciennes intégrations ne permettent pas d’ouvrir un onglet.
   const copy=document.createElement('button')
   copy.type='button'
   copy.className='task-copy-address'
   copy.textContent=l10n("Copier le lien")
   copy.setAttribute('aria-live','polite')
   copy.onclick=async()=>{
    try{
     await navigator.clipboard.writeText(link.href)
     copy.textContent=l10n("Lien copié")
    }catch{
     const range=document.createRange(),selection=window.getSelection()
     range.selectNodeContents(link)
     selection.removeAllRanges()
     selection.addRange(range)
     copy.textContent=l10n("Lien sélectionné · Copier")
    }
   }
   container.append(copy)
  }
 }
 container.append(text.slice(cursor))
}

// Uniquement les champs déjà rendus sur la carte publique, y compris dans l’aperçu administrateur.
function showDetail(button,loadPhoto){
 const card=button.closest('.task-public-card')
 const lane=card.closest('.task-public-lane')
 const keys=button.dataset.photos.split(' ').filter(Boolean)
 const dialog=document.createElement('dialog')
 dialog.className='task-public-detail'
 dialog.setAttribute('aria-labelledby','task-detail-title')
 dialog.innerHTML=`<div class="task-detail-bar"><strong>${lanes[lane.dataset.column]}</strong>
   <button type="button" autofocus aria-label="${trHtml("Fermer le détail")}">×</button></div>
  <div class="task-detail-body"><h2 id="task-detail-title"></h2>
   <p></p></div>`
 const body=dialog.querySelector('.task-detail-body')
 body.querySelector('h2').textContent=card.querySelector('h3').textContent
 const description=body.querySelector('p')
 const tags=card.querySelector('.task-public-tags')
 if(tags)description.before(tags.cloneNode(true))
 showDescription(description,card.querySelector('p')?.textContent||l10n("Aucune description pour cette action."))
 const close=()=>dialog.close()
 dialog.querySelector('button').onclick=close
 dialog.onclick=e=>{
  if(e.target!==dialog)return
  const {left,right,top,bottom}=dialog.getBoundingClientRect()
  if(e.clientX<left||e.clientX>right||e.clientY<top||e.clientY>bottom)close()
 }
 let pending
 dialog.onclose=()=>{
  pending?.abort()
  dialog.remove()
  if(button.isConnected)button.focus({preventScroll:true})
 }
 lane.append(dialog)
 dialog.showModal()
 if(!keys.length)return
 const gallery=document.createElement('div')
 gallery.className='task-detail-gallery'
 gallery.innerHTML=`<div><strong aria-live="polite"></strong>${keys.length>1?
  `<button type="button" aria-label="${trHtml("Photo précédente")}">←</button><button type="button" aria-label="${trHtml("Photo suivante")}">→</button>`:''}</div>
  <div class="task-detail-image" role="status"></div>`
 body.append(gallery)
 const imageBox=gallery.querySelector('.task-detail-image')
 let index=0
 async function display(step){
  pending?.abort()
  const controller=pending=new AbortController()
  index=(index+step+keys.length)%keys.length
  const label=`${l10n("Photo")} ${index+1} ${l10n("sur")} ${keys.length}`
  gallery.querySelector('strong').textContent=label
  imageBox.textContent=l10n("Chargement de la photo…")
  try{
   const {image}=await loadPhoto(keys[index],controller.signal)
   if(controller.signal.aborted||!dialog.isConnected)return
   if(!image?.startsWith('data:image/jpeg;base64,'))throw Error()
   const picture=new Image()
   picture.alt=label+' · '+body.querySelector('h2').textContent
   picture.src=image
   await picture.decode()
   if(!controller.signal.aborted&&dialog.isConnected)imageBox.replaceChildren(picture)
  }catch{
   if(!controller.signal.aborted&&dialog.isConnected)imageBox.textContent=l10n("Cette photo n’est plus disponible.")
  }
 }
 gallery.querySelectorAll('button').forEach((btn,i)=>btn.onclick=()=>display(i?1:-1))
 display(0)
}

export function paintBoard(root,view='board',onView,loadPhoto){
 for(const card of root.querySelectorAll('.task-public-card'))card.onclick=e=>{
  const selection=window.getSelection()
  if(!e.target.closest('button')&&selection&&!selection.isCollapsed&&card.contains(selection.anchorNode))return
  showDetail(card.querySelector('.task-public-open'),loadPhoto)
 }
 for(const tag of root.querySelectorAll('.task-public-tags .task-chip'))paintChip(tag,tag.textContent,hex(tag.dataset.publicColor))
 for(const panel of root.querySelectorAll('.task-public:has(.task-public-switch)')){
  const buttons=panel.querySelectorAll('[data-public-view]')
  const show=name=>{
   panel.querySelector('.task-public-board').hidden=name!=='board'
   panel.querySelector('.task-public-dashboard').hidden=name!=='dashboard'
   for(const btn of buttons)btn.setAttribute('aria-pressed',String(btn.dataset.publicView===name))
  }
  for(const btn of buttons)btn.onclick=()=>{
   show(btn.dataset.publicView)
   onView?.(btn.dataset.publicView)
  }
  show(view)
 }
}

function columns(cards,counts){
 return `<div class="task-public-board task-compact">${lanes.map((label,i)=>
  `<section class="task-public-lane" data-column="${i}">
   <h2>${label} <span>${counts[i]}</span></h2>
   ${counts[i]?cards.filter(card=>card.status===i).map(cardHtml).join(''):`<p>${trHtml("Aucune action")}</p>`}
  </section>`).join('')}</div>`
}

function exerciseCalendar(months,{first,last,before,after},undated){
 const dates=[]
 const start=new Date(first+'-01T00:00:00Z'),end=new Date(last+'-01T00:00:00Z')
 // Les exercices longs gardent une liste compacte, sans créer de colonne pour chaque mois vide.
 const span=(end.getUTCFullYear()-start.getUTCFullYear())*12+end.getUTCMonth()-start.getUTCMonth()+1
 if(span>0&&span<=24)for(const d=new Date(start);d<=end;d.setUTCMonth(d.getUTCMonth()+1))dates.push(d.toISOString().slice(0,7))
 else dates.push(...Object.keys(months))
 const series=dates.map(key=>{
  const date=new Date(key+'-01T00:00:00Z')
  const values=months[key]||[0,0,0]
  return {date,values,total:values.reduce((sum,n)=>sum+n,0)}
 })
 const peak=Math.max(1,...series.map(m=>m.total))
 return `<section class="task-public-calendar"><h2>${trHtml("Échéances par mois")}</h2>
  <p>${trHtml("Les actions sont classées par échéance et par statut actuel.")}</p>
  <div class="task-public-legend">${lanes.map((label,i)=>`<span data-column="${i}">${label}</span>`).join('')}</div>
  <div class="task-public-series">${series.map(({date,values,total})=>{
   const detail=month.format(date)+' · '+lanes.map((label,i)=>values[i]+' '+label.toLocaleLowerCase('fr')).join(', ')
   let top=80
   return `<div class="task-public-period" role="img" aria-label="${detail}" title="${detail}">
    <b>${total}</b><svg viewBox="0 0 18 80" aria-hidden="true">${values.map((n,i)=>{
     const height=n*80/peak
     top-=height
     return n?`<rect data-column="${i}" y="${top}" width="18" height="${height}"/>`:''
    }).join('')}</svg>
    <span>${shortMonth.format(date).replace('.','')}</span><span>${date.getUTCFullYear()}</span>
   </div>`
  }).join('')}</div>
  <div class="task-public-outside"><strong>${trHtml("Hors période ·")} ${before+after}</strong>
   ${before||after?`<span>${before} avant · ${after} ${trHtml("après")}</span>`:''}<span>${trHtml("Sans échéance ·")} ${undated}</span></div>
 </section>`
}

function calendar(months,stats){
 if(stats?.calendar)return exerciseCalendar(months,stats.calendar,stats.undated)
 const dates=Object.entries(months)
 if(!dates.length)return ''
 const max=Math.max(1,...dates.map(([,counts])=>counts.reduce((s,n)=>s+n,0)))
 return `<section class="task-public-calendar"><h2>${trHtml("Échéances par mois")}</h2>
  <p>${trHtml("Nombre d’actions selon leur échéance, quel que soit leur statut.")}</p>
  ${dates.map(([date,c])=>{const n=c.reduce((s,x)=>s+x,0)
   return `<div class="task-public-month"><span>${month.format(new Date(date+'-01T00:00:00Z'))}</span>
    <progress max="${max}" value="${n}" aria-label="${trHtml("Actions prévues")}"></progress><b>${n}</b></div>`}).join('')}</section>`
}

function dashboard({cards=[],counts,months,stats,tagTotals,scope},total){
 const labels=new Map()
 for(const {labels:tags,status} of cards)for(const {name,color} of tags){
  const key=name.toLocaleLowerCase('fr')
  if(!labels.has(key))labels.set(key,{name,color,total:0,done:0})
  const tag=labels.get(key)
  tag.total++
  if(status===2)tag.done++
 }
 const tags=[...(tagTotals??labels.values())].sort((a,b)=>b.total-a.total||a.name.localeCompare(b.name,'fr'))
 const metrics=stats?[
  [l10n("Ouvertes"),counts[0]+counts[1],l10n("À faire ou en cours")],
  [l10n("En retard"),stats.late,l10n("Échéance dépassée")],
  [l10n('D’ici 7 jours'),stats.week,(l10n("Dont")+" ")+stats.dueToday+' '+l10n('Aujourd’hui').toLocaleLowerCase()],
  [l10n("Priorité haute"),stats.high,l10n("Actions ouvertes")],
  [l10n("Sans échéance"),stats.undated,l10n("Tous statuts")]
 ]:[]
 return `<div class="task-public-dashboard"${scope==='dashboard'?'':' hidden'}>
  ${stats?`<h2>${trHtml("Situation au")} ${esc(new Date(stats.today+'T12:00:00Z').toLocaleDateString(locale,{timeZone:'Europe/Paris'}))}</h2>
   <div class="task-public-metrics">${metrics.map(([caption,value,hint])=>
    `<div><span>${caption}</span><b>${value}</b><small>${hint}</small></div>`).join('')}</div>`:''}
  <div class="task-public-plots">
   <section><h2>${trHtml("Répartition par statut")}</h2>
    ${lanes.map((lane,i)=>`<div class="task-public-bar"><span>${lane}</span>
      <progress max="${total||1}" value="${counts[i]}" aria-label="${lane}"></progress><b>${counts[i]}</b></div>`).join('')}
   </section>
   ${tags.length?`<section class="task-public-tags"><h2>${trHtml("Avancement par étiquette")}</h2>
    <p>${trHtml("Actions terminées sur le total. Une tâche peut avoir plusieurs étiquettes.")}</p>
    ${tags.map(tag=>`<div class="task-public-bar"><span class="task-chip" data-public-color="${hex(tag.color)}">${esc(tag.name)}</span>
      <progress max="${tag.total}" value="${tag.done}" aria-label="${trHtml("Actions terminées")}"></progress><b>${tag.done} / ${tag.total}</b></div>`).join('')}
   </section>`:''}
   ${calendar(months,stats)}
  </div></div>`
}

export function boardHtml(snapshot){
 const {year,counts,months,cards,scope}=snapshot
 const total=counts.reduce((sum,n)=>sum+n,0)
 const rate=total?Math.round(counts[2]*100/total):0
 if(scope==='kanban')return `<section class="task-public" aria-label="${trHtml("Tableau Kanban")}">
  <header><span>${trHtml("Suivi des actions ·")} ${esc(year)}</span><h1>${trHtml("Tableau Kanban ·")} ${total} ${esc(unitLabel(total,'action'))}</h1></header>
  ${columns(cards,counts)}
 </section>`
 return `<section class="task-public" aria-label="${scope==='dashboard'?l10n("Bilan et KPI"):l10n("Tableau partagé des actions")}">
  <header><span>${trHtml("Suivi des actions ·")} ${esc(year)}</span>
   <h1>${trHtml("Actions terminées ·")} ${counts[2]} ${trHtml("sur")} ${total}</h1>
   <div><progress max="100" value="${rate}" aria-label="${trHtml("Avancement")}"></progress><b>${rate} %</b></div></header>
  ${scope==='dashboard'?dashboard(snapshot,total):scope==='board'?`<div class="task-public-switch" role="group" aria-label="${trHtml("Affichage des actions")}">
    <button type="button" data-public-view="board" aria-pressed="true"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 4h18v16H3zM9 4v16M15 4v16"/></svg>${trHtml("Tableau")}</button>
    <button type="button" data-public-view="dashboard" aria-pressed="false"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 3v18h18M8 16v-5m5 5V5m5 11V8"/></svg>${trHtml("Bilan et KPI")}</button>
   </div>${columns(cards,counts)}${dashboard(snapshot,total)}`:
   `<div class="task-public-counts">${lanes.map((label,i)=>`<div><span>${label}</span><b>${counts[i]}</b></div>`).join('')}</div>
    ${calendar(months)}
    ${cards.length?`<section><h2>${trHtml("Actions partagées")}</h2>
      ${cards.map(c=>`<div class="task-public-item"><span>${esc(c.label)}</span><b>${lanes[c.status]}</b></div>`).join('')}</section>`:''}`}
 </section>`
}

// Le document reste en place pendant le rafraîchissement du tableau.
// Seul le site qui embarque l’iframe peut lui déléguer le plein écran.
function embedScreen(root){
 const page=document.documentElement
 if(window.self===window.top||!document.fullscreenEnabled||!page.requestFullscreen)return
 const button=document.createElement('button')
 button.type='button'
 button.className='task-screen-toggle'
 button.innerHTML='<svg aria-hidden="true" viewBox="0 0 24 24"><path/></svg><span></span>'
 const message=document.createElement('span')
 message.setAttribute('role','status')
 const active=()=>document.fullscreenElement===page
 function sync(){
  const label=active()?l10n("Quitter le plein écran"):l10n("Plein écran")
  button.querySelector('span').textContent=label
  button.setAttribute('aria-label',label)
  button.title=active()?label+(" "+l10n("(Échap)")):label
  button.querySelector('path').setAttribute('d',active()
   ?'M3 9h6V3m6 0v6h6M3 15h6v6m6 0v-6h6'
   :'M9 3H3v6m18 0V3h-6M3 15v6h6m6 0h6v-6')
  message.textContent=''
 }
 document.addEventListener('fullscreenchange',sync)
 button.onclick=async()=>{
  try{
   if(active())await document.exitFullscreen()
   else await page.requestFullscreen()
  }catch{
   message.textContent=active()?l10n("Appuyez sur Échap pour quitter."):l10n("Plein écran indisponible sur ce site.")
  }
 }
 return {
  attach(){
   const bar=document.createElement('div')
   bar.className='task-screen-bar'
   root.querySelector('.task-public>header').after(bar)
   const views=root.querySelector('.task-public-switch')
   if(views)bar.append(views)
   bar.append(button,message)
   sync()
  },
  close(){
   if(active())document.exitFullscreen().catch(()=>{})
  }
 }
}

const guest=document.getElementById('shared-board')
if(guest){
 const token=location.hash.slice(1)
 const params=new URLSearchParams(location.search)
 const embed=params.get('embed')
 const url=embed?'?action=publicActions&embed='+encodeURIComponent(embed):'?action=publicActions'
 const requestData=(body,signal)=>fetch(url,{method:'POST',credentials:'omit',cache:'no-store',redirect:'error',referrerPolicy:'no-referrer',body,signal})
 async function loadPhoto(key,signal){
  const response=await requestData(token+'\n'+key,signal)
  if(!response.ok)throw Error()
  return response.json()
 }
 if(embed)document.body.classList.add('task-embedded')
 const screenMode=embed?embedScreen(guest):null
 let end=0,poll=0,stop=0,request=0,last='',pending,activeView
 const clear=()=>{
  ++request
  pending?.abort()
  clearTimeout(poll)
  clearTimeout(stop)
  last=''
  screenMode?.close()
  guest.textContent=l10n("Ce lien est indisponible ou a expiré.")
 }
 const schedule=delay=>{
  clearTimeout(poll)
  if(!document.hidden)poll=setTimeout(load,delay)
 }
 const reconnect=()=>{
  last=''
  screenMode?.close()
  guest.textContent=l10n("Connexion interrompue. Nouvelle tentative dans 10 secondes…")
  schedule(10000)
 }
 async function load(){
  if(!/^[a-f0-9]{64}$/.test(token))return clear()
  const current=++request
  clearTimeout(poll)
  pending?.abort()
  const controller=pending=new AbortController()
  const timeout=setTimeout(()=>controller.abort(),15000)
  try{
   const r=await requestData(token,controller.signal)
   if(current!==request)return
   if(r.status>=500)return reconnect()
   if(!r.ok)return clear()
   const {snapshot,expires,now,live,permanent,embedView}=await r.json()
   if(current!==request)return
   const unlimited=!!embed&&permanent===true&&expires===null
   if(!unlimited&&(!Number.isSafeInteger(expires)||!Number.isSafeInteger(now)||expires<=now))return clear()
   end=unlimited?0:Date.now()+(expires-now)*1000
   const status=live?`<span class="task-sync">${trHtml("Suivi automatique · Toutes les 30 s")}</span>`:l10n("Instantané en lecture seule")
   const duration=unlimited?l10n("Sans date d’expiration"):(l10n("Disponible jusqu’au")+" ")+deadline(expires)
   const html=boardHtml(snapshot)+'<p>'+status+' · '+duration+'</p>'
   // Éviter de faire relire un bilan identique par les lecteurs d’écran.
   if(last!==html){
    // Une seule initialisation par ouverture, même après une reconnexion.
    if(snapshot.scope!=='board')activeView=undefined
    else activeView??=embed&&embedView==='dashboard'?'dashboard':'board'
    const focused=guest.contains(document.activeElement)?document.activeElement?.dataset.publicView:null
    const screenFocused=document.activeElement?.classList.contains('task-screen-toggle')
    guest.innerHTML=html
    paintBoard(guest,activeView,next=>{activeView=next},loadPhoto)
    screenMode?.attach()
    if(screenFocused)guest.querySelector('.task-screen-toggle')?.focus({preventScroll:true})
    if(focused)guest.querySelector('[data-public-view="'+focused+'"]')?.focus({preventScroll:true})
    last=html
   }
   clearTimeout(stop)
   // L’administrateur peut avoir rendu l’iframe permanente depuis le dernier contrôle.
   if(end&&end-Date.now()<=2147483647)stop=setTimeout(()=>{
    clear()
    if(embed&&!document.hidden)load()
   },Math.max(1,end-Date.now()))
   schedule(30000)
  }catch{if(current===request)reconnect()}
  finally{clearTimeout(timeout)}
 }
 addEventListener('pagehide',clear)
 addEventListener('pageshow',e=>{if(e.persisted)load()})
 addEventListener('hashchange',()=>{clear();location.reload()})
 document.addEventListener('visibilitychange',()=>{
  if(document.hidden){clearTimeout(poll);return}
  if(end&&Date.now()>=end)clear()
  load()
 })
 load()
}
