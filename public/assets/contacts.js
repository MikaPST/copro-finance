import {t as l10n, trHtml} from './i18n.js'
import {$,state as S,api,esc,icon,modal,notify} from './ui.js'
import {guideBand} from './section-art.js'

const categories={
 council:[l10n("Conseil syndical"),'person'],owner:[l10n("Copropriétaire"),'home'],
 syndic:[l10n("Syndic"),'work'],professional:[l10n("Artisan / Professionnel"),'briefcase'],admin:[l10n("Administrateur"),'admin'],
 inactive:[l10n("Profil à confirmer"),'lock']
}
const destinations={council:l10n("Conseil syndical"),owners:l10n("Copropriétaires"),syndic:l10n("Syndic")}
const businessReaders={syndic:l10n("Tous les profils"),professional:l10n("Conseil, syndic et administrateurs")}
const methods={mobile:[l10n("Portable"),'mobile'],phone:[l10n("Fixe"),'phone'],email:['E-mail','mail']}
const nameOf=d=>[d.firstName,d.lastName].filter(Boolean).join(' ')
const titleOf=d=>d.company||nameOf(d)
const initials=d=>(d.company?d.company.split(/\s+/):[d.firstName,d.lastName]).slice(0,2).map(x=>x[0]||'').join('').toLocaleUpperCase('fr')
const normalize=s=>s.toLocaleLowerCase('fr').normalize('NFD').replace(/[\p{M}\s]/gu,'')
const tag=kind=>`<span class="ct-tag">${icon(categories[kind][1])}${esc(categories[kind][0])}</span>`
const action=(key,title,symbol,cls='')=>`<button type="button" class="${cls}" data-ct="${key}">${icon(symbol)}${title}</button>`

export function contactsPage(syndic=false){
 const buttons=syndic?'':action('mine',l10n("Ma fiche"),'person','guide-primary')+
    (S.data.user.edit?action('create',l10n("Ajouter un contact"),'add'):'')
 return `<section data-contacts>
  ${syndic?`<div class="heading"><h1>${trHtml("Contacts partagés")}</h1></div>`:''}
  ${guideBand('contacts',syndic?l10n("Vos interlocuteurs dans la résidence"):l10n("Le carnet de la résidence"),
   syndic?l10n("Consultez les coordonnées des cabinets, des artisans et des professionnels, ainsi que les fiches personnelles partagées avec le syndic."):
    S.data.user.admin?l10n("Vous pouvez consulter, corriger ou supprimer toutes les fiches. Chaque personne choisit avec qui partager ses coordonnées."):
    l10n("Votre fiche est accessible aux administrateurs. Vous choisissez si vous souhaitez aussi la partager avec d’autres groupes."),buttons)}
  <div class="ct-alert" role="status"></div>
  <div class="ct-toolbar" hidden>
   <div class="ct-filters" role="group" aria-label="${trHtml("Filtrer par type de contact")}"></div>
   <div class="ct-tools"><label class="ct-search">${icon('search')}<input type="search" autocomplete="off" placeholder="${trHtml("Nom, fonction, entreprise…")}" aria-label="${trHtml("Rechercher un contact")}"></label>
    <button type="button" data-ct="refresh" title="${trHtml("Actualiser le carnet")}" aria-label="${trHtml("Actualiser le carnet")}">${icon('refresh')}</button></div>
  </div>
  <div class="ct-list" aria-live="polite"><p>${trHtml("Ouverture du carnet…")}</p></div>
 </section>`
}

function channels(d){
 return Object.entries(methods).map(([field,[label,symbol]])=>{
  const value=d[field]
  if(!value)return ''
  const href=field==='email'?'mailto:'+encodeURIComponent(value).replace('%40','@'):'tel:'+value.replace(/^(\+\d{1,3})\s*\(0\)/,'$1').replace(/[^+\d]/g,'')
  return `<a href="${esc(href)}">${icon(symbol)}<span><small>${label}</small>${esc(value)}</span></a>`
 }).join('')
}

function card(item,index){
 const {kind,details:d,mine,member,id,share}=item
 const subtitle=[d.company&&nameOf(d),d.position].filter(Boolean).join(' · ')
 const readers=mine||member?share.map(k=>destinations[k]).join(', '):businessReaders[kind]
 return `<article class="ct-card ct-${kind}">
  <div class="ct-cap">${tag(kind)}${mine?`<b>${trHtml("Ma fiche")}</b>`:''}</div>
  <div class="ct-identity"><span class="ct-avatar" aria-hidden="true">${esc(initials(d))}</span>
   <div><h2>${esc(titleOf(d))}</h2>${subtitle?`<p>${esc(subtitle)}</p>`:''}</div>
  </div>
  <div class="ct-channels">${channels(d)}</div>
  ${id||readers?`<div class="ct-bottom"><span>${icon(readers?'share':'lock')}${esc(readers||l10n("Titulaire et administrateurs"))}</span>
   ${id?`<button type="button" data-edit-contact="${index}" aria-label="${trHtml("Modifier la fiche de")} ${esc(titleOf(d))}">${icon('pencil')}${trHtml("Modifier")}</button>`:''}</div>`:''}
 </article>`
}

function field(d,key,label,required=false,type='text',limit=120,placeholder=''){
 return `<label class="ct-${key}">${label}${required?' *':''}
 <input name="${key}" type="${type}" value="${esc(d[key])}" maxlength="${limit}" ${placeholder?'placeholder="'+esc(placeholder)+'"':''} ${required?'required':''} autocomplete="off"></label>`
}

function clearOnClose(){
 const dialog=$('#dialog')
 dialog.onclose=()=>{if(!dialog.open)dialog.replaceChildren()}
}

function edit(data,contact,personal,reload){
 const d=contact?.details||{},creating=!contact
 const managed=!!contact?.member
 const kind=managed?contact.kind:personal?data.personalKind:contact?.kind||'syndic'
 const choice=managed?'member':personal?'personal':kind
 const ref={id:contact?.id||'',rev:contact?.rev||0,kind:choice}
 const options=kind==='owner'?['council','syndic']:['council','owners','syndic']
 const allow=!personal||data.canShare
 const optionsHtml=options.map(key=>`<label><input type="checkbox" name="share" value="${key}" ${contact?.share.includes(key)?'checked':''}>${destinations[key]}</label>`).join('')
 const body=`<div class="ct-form ct-${kind}">
  ${!personal&&creating?`<fieldset class="ct-choice"><legend>${trHtml("Type de contact")}</legend>
   ${['syndic','professional'].map(k=>`<label><input type="radio" name="type" value="${k}" ${k===kind?'checked':''}>${categories[k][0]}</label>`).join('')}</fieldset>`:
   `<div class="ct-kind">${tag(kind)}${managed?`<small>${trHtml("Gestion par un administrateur")}</small>`:personal?`<small>${trHtml("Profil lié à votre compte")}</small>`:''}</div>`}
  <div class="ct-fields">
  ${personal?'':field(d,'company',l10n("Cabinet ou entreprise"),true,'text',180)+field(d,'position',l10n("Fonction ou métier"))}
  ${field(d,'firstName',l10n("Prénom"),personal)}${field(d,'lastName',l10n("Nom"),personal)}
  ${personal&&['admin','council'].includes(kind)?field(d,'position',l10n("Fonction au conseil syndical (facultatif)"),false,'text',120,l10n("Ex. Président, vice-présidente, secrétaire…")):''}
  </div>
  <h3>${managed?l10n("Coordonnées du membre"):personal?l10n("Mes coordonnées"):l10n("Coordonnées professionnelles")}</h3>
  <p>${trHtml("Indiquez au moins un numéro ou une adresse e-mail.")}</p>
  <div class="ct-fields">
   ${field(d,'mobile',personal?l10n("Portable"):l10n("Portable pro"),false,'tel',32)}
   ${field(d,'phone',l10n("Téléphone fixe"),false,'tel',32)}
   ${field(d,'email',personal?l10n("Adresse e-mail"):l10n("Adresse e-mail professionnelle"),false,'email',254)}
  </div>
  <div class="ct-consent">
   ${managed?`<h3>${icon('lock')} ${trHtml("Correction administrative")}</h3>
    <p>${trHtml("Enregistrer cette fiche retire ses partages. Seul le titulaire pourra partager à nouveau ses coordonnées. Son compte et son profil resteront inchangés.")}</p>`:
    personal?`<h3>${icon('lock')} ${trHtml("Qui peut voir ma fiche ?")}</h3>
    <p>${trHtml("Les administrateurs peuvent toujours consulter, corriger ou supprimer votre fiche.")}</p>
    ${allow?`<p>${trHtml("Les groupes cochés verront toutes vos coordonnées. Vous devrez renouveler ces choix si votre profil change.")}</p>${optionsHtml}`:
    `<p>${trHtml("Partage indisponible. Enregistrer retire les partages précédents.")}</p>`}`:
    `<h3>${icon('lock')} ${trHtml("Visibilité de la fiche")}</h3>
     <p data-ct-visibility aria-live="polite"></p>`}
  </div>
  ${creating?'':action('delete',l10n("Supprimer la fiche"),'trash','ct-remove')}
 </div>`
 modal(managed?l10n("Modifier la fiche du membre"):personal?(creating?l10n("Créer ma fiche"):l10n("Ma fiche de contact")):(creating?l10n("Ajouter un contact"):l10n("Modifier le contact")),body,async(values,form)=>{
  const {type,share,...details}=values
  const selected=type||choice
  const groups=selected==='personal'?new FormData(form).getAll('share'):[]
  await api('contactSave',{...ref,op:'save',kind:selected,details,share:groups})
  notify(managed?l10n("Fiche corrigée. Le titulaire pourra renouveler ses partages."):l10n("Fiche enregistrée."))
  await reload()
 })
 clearOnClose()
 const form=$('#dialog .ct-form')
 if(!personal){
  const showAudience=()=>{
   const value=form.querySelector('input[name=type]:checked')?.value||kind
   form.querySelector('[data-ct-visibility]').textContent=value==='syndic'?
    l10n("Tous les profils de la résidence verront cette fiche, y compris les copropriétaires et le syndic. Indiquez uniquement des coordonnées professionnelles."):
    l10n("Le conseil syndical et les administrateurs gèrent cette fiche. Le syndic peut la consulter. Les copropriétaires ne la voient pas.")
  }
  form.querySelectorAll('input[name=type]').forEach(el=>el.onchange=showAudience)
  showAudience()
 }
 if(contact)form.querySelector('[data-ct=delete]').onclick=()=>{
  modal(l10n("Supprimer la fiche ?"),`<p>${trHtml("Les coordonnées de")} <strong>${esc(titleOf(d))}</strong> ${trHtml("seront retirées du carnet pour tout le monde. Cette action est définitive.")}</p>`,async()=>{
   await api('contactSave',{...ref,op:'delete'})
   notify(l10n("Fiche supprimée."))
   await reload()
  },l10n("Supprimer"))
  $('#dialog footer .primary').classList.add('delete-confirm')
  clearOnClose()
 }
}

export function mountContacts(root){
 const q=sel=>root.querySelector(sel)
 const search=q('input[type=search]'),list=q('.ct-list'),filters=q('.ct-filters'),toolbar=q('.ct-toolbar')
 let data=null,entries=[],filter='all',request=0
 function display(){
  const query=normalize(search.value)
  const rows=entries.map((item,i)=>{
   if(filter!=='all'&&filter!==item.kind)return ''
   if(query&&!normalize(Object.values(item.details).join(' ')).includes(query))return ''
   return card(item,i)
  }).join('')
  list.innerHTML=rows||`<div class="ct-empty">${icon(entries.length?'search':'contacts')}
   <h2>${entries.length?l10n("Aucun contact pour cette recherche"):l10n("Votre carnet est vide")}</h2>
   ${entries.length?action('reset',l10n("Effacer les filtres"),'refresh'):`<p>${data.personalKind?
    l10n("Commencez par créer votre fiche. Les contacts partagés avec vous apparaîtront aussi ici."):
    l10n("Les fiches des cabinets, des prestataires et des personnes qui partagent leurs coordonnées avec le syndic apparaîtront ici.")}</p>`}
  </div>`
  for(const btn of filters.querySelectorAll('button'))btn.setAttribute('aria-pressed',String(filter===btn.dataset.kind))
 }
 function draw(){
  entries=[...data.cards].sort((a,b)=>titleOf(a.details).localeCompare(titleOf(b.details),'fr'))
  if(data.mine)entries.unshift({...data.mine,mine:true})
  const keys=['all',...Object.keys(categories).filter(k=>entries.some(x=>x.kind===k))]
  if(!keys.includes(filter))filter='all'
  filters.innerHTML=keys.map(key=>`<button type="button" data-kind="${key}">${key==='all'?l10n("Tous"):categories[key][0]}
   <span>${entries.filter(x=>key==='all'||x.kind===key).length}</span></button>`).join('')
  toolbar.hidden=false
  const mine=q('[data-ct=mine]')
  if(mine)mine.innerHTML=icon('person')+(data.mine?l10n("Ma fiche"):l10n("Créer ma fiche"))
  q('.ct-alert').innerHTML=data.canShare?'':`<p>${icon('lock')}<span>${trHtml("Le partage des fiches personnelles est suspendu.")}
   ${S.data.user?.admin?`<a href="#admin">${trHtml("Vérifiez la liaison WordPress dans Administration")}</a> ${trHtml("et installez")}`:l10n("Demandez à un administrateur de vérifier la liaison WordPress et d’installer")} ${trHtml("Copro Finance Connect 1.5.0 ou ultérieur.")}</span></p>`
  display()
 }
 async function refresh(){
  const current=++request
  try{
   const next=await api('contacts')
   if(!root.isConnected||request!==current)return
   if(JSON.stringify(data)===JSON.stringify(next))return
   data=next
   draw()
  }catch(e){
   if(!root.isConnected||request!==current)return
   data=null;entries=[]
   toolbar.hidden=true
   q('.ct-alert').replaceChildren()
   list.innerHTML=`<div class="ct-empty" role="alert"><p>${esc(e.message)}</p>${action('refresh',l10n("Réessayer"),'refresh')}</div>`
  }finally{
   if(request===current)for(const b of root.querySelectorAll('.guide-band button'))b.disabled=!data
  }
 }
 search.oninput=display
 root.onclick=e=>{
  const btn=e.target.closest('button')
  if(!btn)return
  const act=btn.dataset.ct
  if(act==='refresh'){btn.disabled=true;refresh().finally(()=>btn.disabled=false);return}
  if(!data)return
  if(btn.dataset.kind){filter=btn.dataset.kind;display()}
  if(act==='reset'){filter='all';search.value='';display();search.focus()}
  if(act==='mine'||act==='create'){
   filter='all';search.value='';display()
   edit(data,act==='mine'?data.mine:null,act==='mine',refresh)
  }
  if(btn.dataset.editContact!==undefined){
   const item=entries[Number(btn.dataset.editContact)]
   if(item?.id)edit(data,item,!!(item.mine||item.member),refresh)
  }
 }
 for(const b of root.querySelectorAll('.guide-band button'))b.disabled=true
 refresh()
 const update=()=>{if(root.isConnected&&!document.hidden)refresh()}
 const timer=setInterval(update,30000)
 document.addEventListener('visibilitychange',update)
 const observer=new MutationObserver(()=>{
  if(!root.isConnected){
   clearInterval(timer)
   document.removeEventListener('visibilitychange',update)
   observer.disconnect()
  }
 })
 observer.observe(root.parentNode,{childList:true})
}
