import {preferenceKey} from './preferences.js'
import {contactsPage,mountContacts} from './contacts.js'
import {$,state as S,api,esc,icon,modal,notify,accountLinks} from './ui.js'
import {mount,control,block,answerInput,checked,pdfTags} from './exchange-ui.js'

const filters={tab:'all',search:'',year:''}
const root=$('#syndic-inbox'),refresh=$('#syndic-refresh'),dialog=$('#dialog')
let loading=false,last=null
const theme=$('#syndic-theme'),systemTheme=matchMedia('(prefers-color-scheme: dark)')
const savedTheme=localStorage.getItem(preferenceKey(localStorage,'syndic-theme'))
if(['light','dark'].includes(savedTheme))document.documentElement.dataset.theme=savedTheme
function renderTheme(){
 const mode=document.documentElement.dataset.theme
 theme.setAttribute('aria-pressed',String(mode==='dark'||(mode==='auto'&&systemTheme.matches)))
}
theme.innerHTML=icon('theme')+' Mode sombre'
theme.onclick=()=>{
 const chosen=theme.getAttribute('aria-pressed')==='true'?'light':'dark'
 document.documentElement.dataset.theme=chosen
 localStorage.setItem(preferenceKey(localStorage,'syndic-theme'),chosen)
 renderTheme()
}
systemTheme.addEventListener('change',renderTheme)
renderTheme()
function locked(){
 return loading||dialog.open||document.hidden||document.activeElement?.matches('input,textarea,select')
}
function actions(row){
 if(row.status!=='open')return ''
 return control('reply',row.answer?'Compléter ma réponse':'Répondre','button-confirm','syndic')
}
function respond(op,row){
 if(op!=='reply'||row.status!=='open')return
 const before=row.answer||''
 modal(row.answer?'Compléter ma réponse':'Répondre au conseil',`<div class="sx-form">
  <small>Exercice ${esc(row.exercise)}</small>
  ${block(row.title,row.question)}
  ${pdfTags(row,false)}
  ${answerInput('answer','Votre réponse',before)}
  <label>Joindre des PDF<input name="pdfs" type="file" accept=".pdf,application/pdf" multiple></label>
  <p class="caption">Jusqu’à 5 PDF, 20 Mio au total. Les pièces seront remises au Conseil avec cette réponse.</p>
  <p class="caption">Votre réponse sera transmise au conseil syndical. Il pourra vous demander un complément. Évitez les informations personnelles.</p>
 </div>`,async (data,form)=>{
  const answer=checked(data.answer)
  const pdfs=[...form.elements.pdfs.files]
  if(pdfs.length>5||pdfs.reduce((sum,pdf)=>sum+pdf.size,0)>20971520)throw Error('Joignez au plus 5 PDF, pour un total de 20 Mio.')
  if(row.answer&&answer===row.answer&&!pdfs.length)throw Error('Ajoutez le complément demandé avant de répondre.')
  try{
   await api('syndicReply',{id:row.id,rev:row.rev,answer},pdfs.length?pdfs:null)
  }catch(e){
   if([401,403,404].includes(e.status)){dialog.close();await load();return}
   if(e.status===409)throw Error('Cet échange a changé. Copiez votre texte, fermez la fenêtre et actualisez les questions.')
   throw e
  }
  dialog.close()
  await load()
  notify('Réponse transmise au conseil syndical.')
 },'Envoyer ma réponse')
 $('#dialog [name=answer]').focus()
}
let updatesRequested=false
async function load(silent=false){
 if(loading||dialog.open)return
 loading=true
 refresh.disabled=true
 try{
  const fresh=await api('syndicInbox')
  if(!fresh.user?.syndic||S.data.user&&S.data.user.id!==fresh.user.id){location.replace('/');return}
  S.data=fresh
  if(!updatesRequested){
   updatesRequested=true
   api('updatesDiscover',{}).catch(()=>{})
  }
  if(dialog.open)return
  const token=(fresh.logoutNonce||'')+(fresh.disabled?'disabled':JSON.stringify(fresh.rows.map(r=>[r.id,r.rev,r.attachments])))
  if(silent&&token===last)return
  last=token
  $('#syndic-account').innerHTML=`<span>${esc(fresh.user.name||'Syndic')}</span>${accountLinks(fresh)}`
  if(fresh.disabled){
   root.setAttribute('aria-busy','false')
   root.innerHTML='<p role="status">L’administrateur a désactivé les échanges avec le conseil syndical.</p>'
   return
  }
  const order={open:0,answered:1,closed:2}
  mount(root,[...fresh.rows].sort((a,b)=>order[a.status]-order[b.status]),filters,false,actions,respond)
 }catch(e){
  if(e.status===401||e.status===403){location.replace('/');return}
  last=null
  root.setAttribute('aria-busy','false')
  root.innerHTML='<p role="alert" class="warn">Les questions sont indisponibles. Utilisez Actualiser pour réessayer.</p>'
 }finally{loading=false;refresh.disabled=false}
}
function dirty(){
 const el=$('#dialog [name=answer]')
 return dialog.open&&el&&(el.value!==el.defaultValue||$('#dialog [name=pdfs]').files.length>0)
}
function close(){
 if(!dirty()||confirm('Abandonner la réponse en cours de rédaction ?'))dialog.close()
}
dialog.addEventListener('click',e=>{if(e.target.closest('[data-act=close]'))close()})
dialog.addEventListener('cancel',e=>{e.preventDefault();close()})
window.addEventListener('beforeunload',e=>{if(dirty()){e.preventDefault();e.returnValue=''}})
refresh.onclick=()=>load()
setInterval(()=>{if(!locked())load(true)},30000)
document.addEventListener('visibilitychange',()=>{if(!locked())load(true)})
await load()
function showSection(){
 const contacts=location.hash==='#contacts'
 const block=$('#syndic-contacts')
 $('#syndic-questions').hidden=contacts
 block.hidden=!contacts
 document.querySelectorAll('.ct-navigation a').forEach(a=>{
  if(a.hash===(contacts?'#contacts':'#questions'))a.setAttribute('aria-current','page')
  else a.removeAttribute('aria-current')
 })
 block.innerHTML=contacts?contactsPage(true):''
 if(contacts)mountContacts(block.querySelector('[data-contacts]'))
}
window.addEventListener('hashchange',showSection)
showSection()
