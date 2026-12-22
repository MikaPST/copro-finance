// Le visiteur ne reçoit que les données publiques. Aucune dépendance au portail connecté.
import {hex,paintChip} from './task-colors.js'
const esc=v=>String(v).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;')
const lanes=['À faire','En cours','Terminé']
const month=new Intl.DateTimeFormat('fr-FR',{month:'long',year:'numeric',timeZone:'UTC'})
const shortMonth=new Intl.DateTimeFormat('fr-FR',{month:'short',timeZone:'UTC'})
export const deadline=value=>new Date(value*1000).toLocaleString('fr-FR',{timeZone:'Europe/Paris',dateStyle:'long',timeStyle:'short'})+' (Paris)'
function cardHtml({title,description,labels}){
 return `<article class="task-public-card">
   <h3>${esc(title)}</h3>
   ${labels.length?`<div class="task-public-tags">${labels.map(({name,color})=>
    `<span class="task-chip" data-public-color="${hex(color)}">${esc(name)}</span>`).join('')}</div>`:''}
   ${description?`<p>${esc(description)}</p>`:''}
  </article>`
}

export function paintBoard(root,view='board',onView){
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
 return `<div class="task-public-board">${lanes.map((label,i)=>
  `<section class="task-public-lane" data-column="${i}">
   <h2>${label} <span>${counts[i]}</span></h2>
   ${counts[i]?cards.filter(card=>card.status===i).map(cardHtml).join(''):'<p>Aucune action</p>'}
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
 return `<section class="task-public-calendar"><h2>Échéances par mois</h2>
  <p>Les actions sont classées par échéance et par statut actuel.</p>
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
  <div class="task-public-outside"><strong>Hors période · ${before+after}</strong>
   ${before||after?`<span>${before} avant · ${after} après</span>`:''}<span>Sans échéance · ${undated}</span></div>
 </section>`
}

function calendar(months,stats){
 if(stats?.calendar)return exerciseCalendar(months,stats.calendar,stats.undated)
 const dates=Object.entries(months)
 if(!dates.length)return ''
 const max=Math.max(1,...dates.map(([,counts])=>counts.reduce((s,n)=>s+n,0)))
 return `<section class="task-public-calendar"><h2>Échéances par mois</h2>
  <p>Nombre d’actions selon leur échéance, quel que soit leur statut.</p>
  ${dates.map(([date,c])=>{const n=c.reduce((s,x)=>s+x,0)
   return `<div class="task-public-month"><span>${month.format(new Date(date+'-01T00:00:00Z'))}</span>
    <progress max="${max}" value="${n}" aria-label="Actions prévues"></progress><b>${n}</b></div>`}).join('')}</section>`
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
  ['Ouvertes',counts[0]+counts[1],'À faire ou en cours'],
  ['En retard',stats.late,'Échéance dépassée'],
  ['D’ici 7 jours',stats.week,'Dont '+stats.dueToday+' aujourd’hui'],
  ['Priorité haute',stats.high,'Actions ouvertes'],
  ['Sans échéance',stats.undated,'Tous statuts']
 ]:[]
 return `<div class="task-public-dashboard"${scope==='dashboard'?'':' hidden'}>
  ${stats?`<h2>Situation au ${esc(stats.today.split('-').reverse().join('/'))}</h2>
   <div class="task-public-metrics">${metrics.map(([caption,value,hint])=>
    `<div><span>${caption}</span><b>${value}</b><small>${hint}</small></div>`).join('')}</div>`:''}
  <div class="task-public-plots">
   <section><h2>Répartition par statut</h2>
    ${lanes.map((lane,i)=>`<div class="task-public-bar"><span>${lane}</span>
      <progress max="${total||1}" value="${counts[i]}" aria-label="${lane}"></progress><b>${counts[i]}</b></div>`).join('')}
   </section>
   ${tags.length?`<section class="task-public-tags"><h2>Avancement par étiquette</h2>
    <p>Actions terminées sur le total. Une tâche peut avoir plusieurs étiquettes.</p>
    ${tags.map(tag=>`<div class="task-public-bar"><span class="task-chip" data-public-color="${hex(tag.color)}">${esc(tag.name)}</span>
      <progress max="${tag.total}" value="${tag.done}" aria-label="Actions terminées"></progress><b>${tag.done} / ${tag.total}</b></div>`).join('')}
   </section>`:''}
   ${calendar(months,stats)}
  </div></div>`
}

export function boardHtml(snapshot){
 const {year,counts,months,cards,scope}=snapshot
 const total=counts.reduce((sum,n)=>sum+n,0)
 const rate=total?Math.round(counts[2]*100/total):0
 if(scope==='kanban')return `<section class="task-public" aria-label="Tableau Kanban">
  <header><span>Suivi des actions · ${esc(year)}</span><h1>Tableau Kanban · ${total} action${total===1?'':'s'}</h1></header>
  ${columns(cards,counts)}
 </section>`
 return `<section class="task-public" aria-label="${scope==='dashboard'?'Bilan et KPI':'Tableau partagé des actions'}">
  <header><span>Suivi des actions · ${esc(year)}</span>
   <h1>Actions terminées · ${counts[2]} sur ${total}</h1>
   <div><progress max="100" value="${rate}" aria-label="Avancement"></progress><b>${rate} %</b></div></header>
  ${scope==='dashboard'?dashboard(snapshot,total):scope==='board'?`<div class="task-public-switch" role="group" aria-label="Affichage des actions">
    <button type="button" data-public-view="board" aria-pressed="true"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 4h18v16H3zM9 4v16M15 4v16"/></svg>Tableau</button>
    <button type="button" data-public-view="dashboard" aria-pressed="false"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 3v18h18M8 16v-5m5 5V5m5 11V8"/></svg>Bilan et KPI</button>
   </div>${columns(cards,counts)}${dashboard(snapshot,total)}`:
   `<div class="task-public-counts">${lanes.map((label,i)=>`<div><span>${label}</span><b>${counts[i]}</b></div>`).join('')}</div>
    ${calendar(months)}
    ${cards.length?`<section><h2>Actions partagées</h2>
      ${cards.map(c=>`<div class="task-public-item"><span>${esc(c.label)}</span><b>${lanes[c.status]}</b></div>`).join('')}</section>`:''}`}
 </section>`
}

const guest=document.getElementById('shared-board')
if(guest){
 const token=location.hash.slice(1)
 const params=new URLSearchParams(location.search)
 const embed=params.get('embed')
 const url=embed?'?action=publicActions&embed='+encodeURIComponent(embed):'?action=publicActions'
 if(embed)document.body.classList.add('task-embedded')
 let end=0,poll=0,stop=0,request=0,last='',pending,activeView
 const clear=()=>{
  ++request
  pending?.abort()
  clearTimeout(poll)
  clearTimeout(stop)
  last=''
  guest.textContent='Ce lien est indisponible ou a expiré.'
 }
 const schedule=delay=>{
  clearTimeout(poll)
  if(!document.hidden)poll=setTimeout(load,delay)
 }
 const reconnect=()=>{
  last=''
  guest.textContent='Connexion interrompue. Nouvelle tentative dans 10 secondes…'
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
   const r=await fetch(url,{method:'POST',credentials:'omit',cache:'no-store',redirect:'error',referrerPolicy:'no-referrer',body:token,signal:controller.signal})
   if(current!==request)return
   if(r.status>=500)return reconnect()
   if(!r.ok)return clear()
   const {snapshot,expires,now,live,permanent,embedView}=await r.json()
   if(current!==request)return
   const unlimited=!!embed&&permanent===true&&expires===null
   if(!unlimited&&(!Number.isSafeInteger(expires)||!Number.isSafeInteger(now)||expires<=now))return clear()
   end=unlimited?0:Date.now()+(expires-now)*1000
   const status=live?'<span class="task-sync">Suivi automatique · Toutes les 30 s</span>':'Instantané en lecture seule'
   const duration=unlimited?'Sans date d’expiration':'Disponible jusqu’au '+deadline(expires)
   const html=boardHtml(snapshot)+'<p>'+status+' · '+duration+'</p>'
   // Éviter de faire relire un bilan identique par les lecteurs d’écran.
   if(last!==html){
    // Une seule initialisation par ouverture, même après une reconnexion.
    if(snapshot.scope!=='board')activeView=undefined
    else activeView??=embed&&embedView==='dashboard'?'dashboard':'board'
    const focused=guest.contains(document.activeElement)?document.activeElement?.dataset.publicView:null
    guest.innerHTML=html
    paintBoard(guest,activeView,next=>{activeView=next})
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
