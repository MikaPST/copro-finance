import {preferenceKey} from './preferences.js'
import {$,$$,state as S,api,esc,icon,button,modal,notify,choices,empty,canEdit,enabled,accountLinks} from './ui.js'
import {dashboard} from './dashboard.js'
import {openNewExercise,exercises,filterYears,transition,deleteExercise,reopenAccess} from './exercise.js'
import {readingGuide} from './reading.js'
import {initRecords} from './records.js'
import {mountExpenseDrop} from './expense-import.js'
import {initPortfolio} from './portfolio.js'
import {initReview} from './review.js'
import {initExchanges} from './exchanges.js'
import {contactsPage,mountContacts} from './contacts.js'
import {discoverUpdates} from './admin-page.js'
const sections={'':['home'],'Finances':['year','budget','expense','question','compare'],'Conseil syndical':['review','syndic','meeting','action','assembly'],'Patrimoine':['contract','work','saving'],'Ressources':['document','contacts','history','admin']}
const labels={home:'Vue d’ensemble',year:'Exercices',budget:'Budgets',expense:'Dépenses',question:'Analyses',compare:'Comparatifs',review:'Revue des comptes',syndic:'Échanges syndic',meeting:'Mode réunion',action:'Actions',assembly:'Préparation AG',contract:'Contrats',work:'Travaux',saving:'Économies',document:'Documents',history:'Historique',admin:'Administration'}
labels.contacts='Contacts'
const screens={home:dashboard,year:exercises,contacts:contactsPage}
const handlers={}
const permitted=k=>enabled(k)&&(['admin','history'].includes(k)?S.data.user.admin:['meeting','action','contract','syndic'].includes(k)?S.data.user.edit:true)
const preferences=[
 ['theme','Thème',[['auto','Système'],['light','Clair'],['dark','Sombre']]],
 ['density','Densité',[['auto','Confortable'],['compact','Compacte']]]
]
for(const [name,,options] of preferences){
 const current=localStorage.getItem(preferenceKey(localStorage,name))
 document.documentElement.dataset[name]=options.some(([value])=>value===current)?current:options[0][0]
}
function appearance(){
 const groups=preferences.map(([name,label,options])=>`<fieldset>
 <legend>${label}</legend>
 <div class="appearance-options">${options.map(([value,text])=>`<label>
  <input type="radio" name="${name}" value="${value}" ${value===document.documentElement.dataset[name]?'checked':''}>
  <span>${text}</span>
 </label>`).join('')}</div>
 </fieldset>`).join('')
 modal('Apparence',`<div class="appearance-settings">${groups}</div>`,values=>{
  for(const [name] of preferences){
   localStorage.setItem(preferenceKey(localStorage,name),values[name])
   document.documentElement.dataset[name]=values[name]
  }
 })
}
$('#menu').innerHTML=icon('menu')
$('#menu').onclick=()=>{
 const mobile=matchMedia('(max-width: 860px)').matches
 document.body.classList.toggle(mobile?'open':'fold')
 $('#menu').setAttribute('aria-expanded',mobile?document.body.classList.contains('open'):!document.body.classList.contains('fold'))
}
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.body.classList.remove('open')})
function render(){
 const {user,view,years}=S.data
 // Une navigation juste après la connexion peut précéder la première réponse de state.
 // load() relira alors le fragment courant une fois le profil disponible.
 if(!user)return
 const key=location.hash.slice(1)
 S.page=key in labels && Object.hasOwn(labels,key)&&permitted(key)?key:'home'
 if(key&&Object.hasOwn(labels,key)&&!enabled(key))history.replaceState(null,'',location.pathname+location.search+'#home')
 if(!view&&!['admin','contacts'].includes(S.page))S.page='year'
 $('#nav').innerHTML=Object.entries(sections).map(([group,items])=>{
  const list=items.filter(k=>permitted(k)&&(view||['year','admin','contacts'].includes(k)))
  return list.length?`${group?`<small>${group}</small>`:''}${list.map(k=>`<a href="#${k}" title="${labels[k]}" ${k===S.page?'aria-current="page"':''}>${icon(k)}<span>${labels[k]}</span></a>`).join('')}`:''
 }).join('')
 $('#account').innerHTML=`<b>${esc(user.name||'Compte n° '+user.id)}</b><small>${esc(user.role)}</small>${accountLinks(S.data)}`
 $('#year').innerHTML=choices(years.map(e=>e.id),S.id)||'<option>Aucun exercice</option>'
 $('#year').disabled=!years.length
 $('#menu').setAttribute('aria-expanded',String(matchMedia('(max-width:860px)').matches?document.body.classList.contains('open'):!document.body.classList.contains('fold')))
 $('#crumb').textContent=document.documentElement.dataset.appName+'   /   '+labels[S.page]
 $('#tools').innerHTML=`${user.edit&&enabled('notifications')?`<button data-act="notifications" aria-label="Notifications">${icon('bell')}</button>`:''}<button data-act="settings" aria-label="Apparence">${icon('theme')}</button>`
 const e=S.page==='contacts'?null:view?.exercise
 const today=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Paris',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date())
 const inProgress=e?.start&&e.start<=today&&today<=e.end
 const period=S.page==='home'&&e?.state==='Publié'?
  (e.actual_status==='Approuvé'?'Comptes approuvés':!e.start||!e.end?'Dates à vérifier':
   inProgress?'Exercice en cours':e.end<today?'Exercice clos':'Budget prévisionnel'):e?.state
 const help=['home','budget','expense','compare'].includes(S.page)?button('reading','Comprendre les chiffres'):''
 const heading=S.page==='admin'?'':`<div class="heading"><div><div class="eyebrow">${e?esc(e.id)+' · '+esc(period):esc(document.documentElement.dataset.residence)}</div><h1>${labels[S.page]}</h1></div><div class="actions">${help}${view&&!['syndic','action','contacts'].includes(S.page)?button('export','Exporter','export'):''}</div></div>`
 const access=e?.state==='Publié'&&user.edit&&!user.admin&&!['year','compare','home'].includes(S.page)?
  `<div class="year-readonly">${icon('lock')}<span>${user.canReopen?'Pour corriger cet exercice publié, choisissez « Repasser en brouillon ».':'Pour corriger cet exercice publié, demandez sa réouverture à un administrateur.'}</span><a href="#year">Exercices ${icon('arrow')}</a></div>`:''
 $('#main').innerHTML=heading+access+(screens[S.page]||(()=>empty('Aucune donnée disponible.')))()
 if(S.page==='contacts')mountContacts($('[data-contacts]'))
 if(S.page==='year'){
  filterYears()
  if(years.length&&user.admin)$('#main .heading .actions').insertAdjacentHTML('beforeend',button('create','Créer un exercice','add','button-confirm'))
 }
 if(view&&S.page==='home'){
  $('#main .heading .actions').insertAdjacentHTML('beforeend',button('annual',user.edit?'Bilan interne PDF':'Bilan PDF','export','primary'))
 }
 if(canEdit()&&S.page==='document'){
  $('#main .heading .actions').insertAdjacentHTML('afterbegin',button('documentModels','Modèles de lecture','document'))
 }
 if(canEdit()&&S.page==='expense')mountExpenseDrop($('[data-expenses]'))
 if(canEdit()&&['work','budget','meeting','contract'].includes(S.page)){
  $('#main .heading .actions').insertAdjacentHTML('afterbegin',button('intake','Analyser un document','document'))
 }
 document.title=labels[S.page]+' · '+document.documentElement.dataset.appName
 S.updateSyndicCount?.(S.data.syndicPending)
 S.afterRender?.()
}
async function load(id=S.id,firstVisit=false){
 const old=S.id
 S.id=id
 try{
  S.data=await api('state')
  if(!id){
   const last=sessionStorage.getItem(preferenceKey(sessionStorage,'year-'+S.data.user.id))
   if(last&&last!==S.data.view?.exercise.id&&S.data.years.some(e=>e.id===last)){
    S.id=last;S.data=await api('state')
   }
  }
  S.id=S.data.view?.exercise.id||''
  sessionStorage.setItem(preferenceKey(sessionStorage,'year-'+S.data.user.id),S.id)
  if(firstVisit)discoverUpdates()
  history.replaceState(null,'',location.pathname+(S.id?'?exercise='+encodeURIComponent(S.id):'')+location.hash)
  $('#sync').textContent=S.data.user.edit?'Enregistré':'Lecture seule'
  render()
 }catch(err){S.id=old;throw err}
}
function changeYear(id){
 if(S.locked){$('#year').value=S.id;throw Error('Terminez les enregistrements avant de changer d’exercice.')}
 return load(id)
}
Object.assign(handlers,{
 close:()=>$('#dialog').close(),
 settings:appearance,
 year:async id=>{
  await changeYear(id)
  if(S.page==='year'){
   $('.exercise-selected')?.focus({preventScroll:true})
   window.scrollTo(0,0)
  }
 },
 create:openNewExercise,
 reading:()=>modal('Comprendre les chiffres',readingGuide()),
 transition,deleteExercise,reopenAccess
})
window.addEventListener('hashchange',()=>{document.body.classList.remove('open');render();$('#main').focus();window.scrollTo(0,0)})
$('#year').onchange=e=>{try{changeYear(e.target.value).catch(err=>notify(err.message))}catch(err){notify(err.message)}}
document.addEventListener('click',async e=>{
 const el=e.target.closest('[data-act]')
 if(!el)return
 const [action,...args]=el.dataset.act.split(':')
 try{
  if(S.locked&&!['resolve','discard','close','settings'].includes(action))throw Error('Enregistrement en attente. Résolvez les conflits ou attendez la reconnexion.')
  if(handlers[action])await handlers[action](...args)
 }
 catch(err){notify(err.message)}
})
Object.assign(S,{load,render,handlers,screens})
initRecords()
initReview()
initExchanges()
initPortfolio()
try{
 await load(new URLSearchParams(location.search).get('exercise')||'',true)
}
catch(err){$('#main').innerHTML=`<article><h1>Accès au dossier</h1><p>${esc(err.message)}</p><a href="/">Revenir à l’accueil</a></article>`}
