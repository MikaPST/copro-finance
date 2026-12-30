import {t as l10n, trHtml, locale} from './i18n.js'
export const $=s=>document.querySelector(s)
export const $$=s=>[...document.querySelectorAll(s)]
export const esc=v=>String(v??'').replace(/[<>"'&]/g,c=>({'<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;','&':'&amp;'}[c]))
export const money=n=>n==null?'—':(n/100).toLocaleString(locale,{style:'currency',currency:'EUR'})
export const date=s=>s?new Date(s.length===10?s+'T12:00:00Z':s).toLocaleDateString(locale,{timeZone:'Europe/Paris'}):'—'
export const choices=(values,current)=>values.map(x=>{const [key,label]=Array.isArray(x)?x:[x,x];return `<option value="${esc(key)}" ${String(key)===String(current)?'selected':''}>${esc(label)}</option>`}).join('')
const paths={
 contacts:'M6 3h13a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2M2 7h4m-4 5h4m-4 5h4M15 9a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0M8.5 17a4 4 0 1 1 8 0',
 person:'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0',
 mobile:'M7 2h10a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1M11 18h2',
 phone:'M6 3H4a2 2 0 0 0-2 2c1 9 8 16 17 17a2 2 0 0 0 2-2v-3l-5-2-2 2a15 15 0 0 1-7-7l2-2-2-5z',
 briefcase:'M3 7h18v13H3zM9 7V4h6v3M3 12q9 3 18 0M12 12v3',
 refresh:'M20 5v6h-6M4 19v-6h6M5 8a8 8 0 0 1 14-1l1 4M4 13l1 4a8 8 0 0 0 14-1',
 mask:'M3 5h18v14H3zM6 9h6M6 13h12v2H6z',
 undo:'M9 5l-6 6 6 6M3 11h11a6 6 0 0 1 6 6v2',
 minus:'M4 12h16',previous:'M15 5l-7 7 7 7',next:'M9 5l7 7-7 7',
 pageFit:'M6 3h12v18H6zM9 7h6M9 11h6M9 15h3',
 pageWidth:'M2 5v14M22 5v14M5 12h14M9 8l-4 4 4 4M15 8l4 4-4 4',
 expand:'M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5',
 collapse:'M4 9h5V4M15 4v5h5M4 15h5v5M15 20v-5h5',
 kanban:'M3 4h18v16H3zM9 4v16M15 4v16',
 embed:'M4 3h16a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM2 8h20M6 5.5h.2M9 5.5h.2M9 12l-3 2.5L9 17m6-5 3 2.5-3 2.5m-2-6-2 7',
 pin:'M14 3l7 7-2 2-1-1-4 4v4l-1 1-9-9 1-1h4l4-4-1-1zM8 16l-5 5',
 tag:'M4 3h7l10 10-8 8L3 11V4zM8 7a1 1 0 1 1 0 2 1 1 0 0 1 0-2z',
 share:'M8 11l8-5M8 13l8 5M3 12a3 3 0 1 1 6 0 3 3 0 0 1-6 0M15 5a3 3 0 1 1 6 0 3 3 0 0 1-6 0M15 19a3 3 0 1 1 6 0 3 3 0 0 1-6 0',
 pencil:'M4 16 16 4l4 4L8 20H4zM14 6l4 4',flag:'M5 21V4c6-4 8 4 15 0v10c-7 4-9-4-15 0',
 clock:'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M12 6v6l4 2',
 checked:'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M7 12l3 3 7-7',
 chat:'M21 11a9 8 0 0 1-9 8l-4-1-5 2 1-5a9 8 0 1 1 17-4M8 11h8',
 trash:'M3 6h18M9 6V3h6v3m-10 0 1 15h12l1-15M10 10v7m4-7v7',
 syndic:'M4 3h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-6 4v-4a2 2 0 0 1-1-2V5a2 2 0 0 1 2-2ZM7 8h10M7 12h6',
 logout:'M10 4H4v16h6M10 12h11m-5-5 5 5-5 5',
 menu:'M3 5h18M3 12h18M3 19h18',home:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
 year:'M4 5h16v16H4zM8 3v5M16 3v5M4 11h16',budget:'M4 5h15v4H4a2 2 0 0 1 0-4M2 7v12h19V9h-3M21 12h-6v4h6',
 expense:'M5 3l3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2-3 2zM9 10h6M9 14h4',
 question:'M20 11a8 8 0 1 1-16 0 8 8 0 1 1 16 0M18 17l4 4M8 13v-2m4 2V7m4 6v-3',
 compare:'M3 3v18h18M7 16v-6m6 6V5m6 11V8',review:'M5 4h14v17H5zM9 3h6v4H9zM8 13l3 3 5-6',
 action:'M19 11v9H4V5h11M8 11l4 4L22 4',assembly:'M3 9l9-6 9 6zM5 18V12m7 6V12m7 6V12M3 21h18',
 document:'M2 6h8l2 3h10v11H2z',history:'M4 5v5h5M4 10a9 9 0 1 1 2 8M12 7v5l3 2',
 work:'M3 21h18M5 21V9l7-6 7 6v12M9 21v-8h6v8',saving:'M4 20L17 7M7 18C-2 8 14 4 21 3c0 11-2 20-14 15z',
 contract:'M5 3h10l4 4v14H5zM14 3v6h5M9 13h6M9 17h4',admin:'M4 5h16M4 12h16M4 19h16M8 3v4m8 3v4m-6 3v4',
 theme:'M19 16A9 9 0 0 1 8 4a9 9 0 1 0 11 12z',bell:'M4 17h16l-2-4V9a6 6 0 0 0-12 0v4zM10 20h4',
 export:'M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5',add:'M12 4v16M4 12h16',close:'M5 5l14 14M5 19L19 5',
 upload:'M12 15V3m-5 5 5-5 5 5M4 16v5h16v-5',lock:'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0v3M12 14v3',
 drive:'M2 14l3-9h14l3 9v5H2zm0 0h20M6 17h1m3 0h1',
 search:'M18 10a8 8 0 1 1-16 0 8 8 0 1 1 16 0M16 16l6 6',
 mail:'M3 5h18v14H3zM3 6l9 7 9-7',connections:'M8 3v5m8-5v5M5 8h14v2a7 7 0 0 1-14 0zM12 17v5',
 meeting:'M3 4h18v13H3zM12 17v4M7 21h10',arrow:'M4 12h16m-6-6 6 6-6 6'
}
export const icon=k=>`<svg aria-hidden="true" viewBox="0 0 24 24"><path d="${paths[k]||paths.document}"/></svg>`
export const button=(act,label,ic='',style='')=>`<button type="button" class="${style}" data-act="${esc(act)}">${ic?icon(ic):''}${esc(label)}</button>`
export const empty=label=>`<p class="empty">${esc(label)}</p>`
export const table=(headers,rows)=>rows.length?`<div class="scroll" tabindex="0"><table><thead><tr>${headers.map(x=>`<th>${esc(x)}</th>`).join('')}</tr></thead><tbody>${rows.map(r=>`<tr>${r.map(x=>`<td>${x}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`:empty(l10n("Aucune donnée pour cette sélection."))
export function modal(title,body,submit=null,label=l10n("Enregistrer")){
 const d=$('#dialog')
 d.onclose=()=>{if(!d.open)for(const input of d.querySelectorAll('input[type=password],input[name=secret]')){input.value='';input.type='password'}}
 d.innerHTML=`<div class="row"><h2 id="modalTitle">${esc(title)}</h2><button aria-label="${trHtml("Fermer")}" data-act="close">${icon('close')}</button></div><form>${body}<p class="warn" role="alert"></p>${submit?`<footer><button type="button" data-act="close">${trHtml("Annuler")}</button><button class="primary button-confirm">${esc(label)}</button></footer>`:''}</form>`
 d.querySelector('form').onsubmit=async e=>{
  e.preventDefault()
  const form=e.currentTarget
  if(!submit)return
  const b=form.querySelector('footer .primary')
  b.disabled=true
  try {if((await submit(Object.fromEntries(new FormData(form)),form))!==false && form.isConnected)d.close()}
  catch(err){form.querySelector('.warn').textContent=err.message}
  finally{b.disabled=false}
 }
 if(!d.open)d.showModal()
}
let timer
export function notify(msg){
 const el=$('#notice')
 el.hidden=false;el.textContent=msg;clearTimeout(timer);timer=setTimeout(()=>el.hidden=true,6500)
}
export const field=(key,label,value='',type='text',required=false)=>`<label>${trHtml(label)}${required?' *':''}${type==='textarea'?`<textarea name="${key}" ${required?'required':''}>${esc(value)}</textarea>`:Array.isArray(type)?`<select name="${key}" ${required?'required':''}>${choices(type.map(x=>Array.isArray(x)?x:[x,l10n(x)]),value)}</select>`:`<input type="${type}" name="${key}" value="${esc(value)}" ${type==='checkbox'&&value?'checked':''} ${required?'required':''}>`}</label>`
export const state={data:{},page:'home',id:'',locked:false}
// Un geste réel compte aussi pendant une longue relecture locale, même sans enregistrement.
// Aucun minuteur ni rafraîchissement automatique ne simule une présence.
if(typeof window!=='undefined'){
 let last=Date.now()
 const activity=event=>{
  if(!event.isTrusted||document.hidden||!state.data.nonce||Date.now()-last<30000)return
  last=Date.now()
  api('sessionActivity',{}).catch(()=>{})
 }
 for(const type of ['pointerdown','keydown','wheel','touchstart']){
  window.addEventListener(type,activity,{capture:true,passive:true})
 }
}
export function accountLinks(data){
 const codex=data.user?.mcpDelegated&&data.user.edit&&!data.user.admin?button('mcpPersonal',l10n("Mon accès IA"),'review','mcp-account'):''
 return codex+`
 <form method="post" action="/?action=logout" class="local-signout">
 <input type="hidden" name="nonce" value="${esc(data.logoutNonce)}"><button type="submit">${icon('logout')} ${trHtml("Se déconnecter")}</button></form>`
}
export const enabled=key=>state.data.modules?.enabled?.[key]!==false
// Masquer les pages Analyses et Mode réunion préserve les fiches communes.
export const recordEnabled=kind=>['question','meeting'].includes(kind)||enabled(({price:'contract',quote:'work',check:'review'})[kind]||kind)
export function questionPage(preferred='question'){
 const order=preferred==='review'?['review','question']:['question','review']
 if(state.data.user?.edit)order.push('meeting')
 return order.find(enabled)||''
}
export const rows=kind=>state.data.view?.records[kind]||[]
export const canEdit=()=>state.data.user.edit && state.data.view?.exercise.state!=='Archivé'
 && (state.data.user.admin||state.data.view?.exercise.state!=='Publié')
export function url(action,params={}) {
 return '?'+new URLSearchParams({v:'1',action,exercise:state.id,...params})
}
// Les lignes intermédiaires ne valident jamais l’étape. Une coupure impose une relecture du statut.
async function updateStream(res,onProgress){
 const reader=res.body.getReader(),decoder=new TextDecoder()
 let buffer=''
 try{
  for(;;){
   const {value,done}=await reader.read()
   buffer+=decoder.decode(value,{stream:!done})
   const lines=buffer.split('\n')
   buffer=done?'':lines.pop()
   for(const line of lines){
    if(!line.trim())continue
    const event=JSON.parse(line)
    if(event.result)return event.result
    if(event.error)throw new Error(event.error)
    onProgress(event.phase,event.percent)
   }
   if(done)throw new Error(l10n("Suivi de la mise à jour interrompu."))
  }
 }finally{reader.releaseLock()}
}
export async function api(action,p=null,file=null,params={},onProgress=null) {
 const options={cache:'no-store',credentials:'same-origin',redirect:'error',headers:{}}
 if(action==='updatesStep'&&onProgress&&typeof ReadableStream!=='undefined')options.headers.Accept='application/x-ndjson'
 if(p!==null){
  options.method='POST';options.headers['X-Finance-Nonce']=state.data.nonce
  if(file){
   options.body=new FormData();options.body.append('payload',JSON.stringify(p))
   if(Array.isArray(file)){for(const pdf of file)options.body.append('files[]',pdf)}
   else options.body.append('file',file)
  }
  else{options.headers['Content-Type']='application/json';options.body=JSON.stringify(p)}
  if(action==='documentReview'&&options.body.length<60000)options.keepalive=true
 }
 const res=await fetch(url(action,params),options)
 if(res.ok&&onProgress&&res.headers.get('content-type')?.startsWith('application/x-ndjson'))return updateStream(res,onProgress)
 if(res.ok&&action==='export'&&['annual','annualPublic'].includes(p?.format)){
  const suggested=/^attachment;\s*filename="([a-z0-9-]+\.pdf)"$/i.exec(res.headers.get('content-disposition')||'')?.[1]
  const blob=await res.blob()
  return suggested?new File([blob],suggested,{type:blob.type}):blob
 }
 if(res.ok && ['export','transferExport','wordpressPlugin'].includes(action))return res.blob()
 const data=await res.json()
 if(!res.ok){
  if(res.status===401&&['local','wordpress_oidc'].includes(state.data.authMode)&&!state.locked)location.replace('/')
  const sync=res.status===401?$('#sync'):null
  if(sync)sync.textContent=l10n("Session expirée")
  throw Object.assign(new Error(data.error||l10n("Échec de la requête")),{status:res.status,...data.details})
 }
 return data
}
if(typeof window!=='undefined')window.addEventListener('pageshow',event=>{if(event.persisted)location.reload()})
