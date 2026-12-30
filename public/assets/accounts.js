import {t as l10n, trHtml, locale} from './i18n.js'
import {$,api,button,choices,esc,icon,modal,notify,state as S} from './ui.js'

const mcpConsequence=role=>role==='administrator'?(" "+l10n("Ses éventuels accès MCP et les autorisations accordées aux membres du conseil seront révoqués.")):
 role==='copro_finance_conseil_syndical'?(" "+l10n("Son éventuelle autorisation MCP sera révoquée.")):''
const modes={
 local:[l10n("Comptes locaux"),l10n("Créez les comptes et attribuez les profils directement dans cette application."),l10n("Les membres se connectent au portail avec leur adresse e-mail et leur mot de passe.")],
 wordpress_oidc:['Copro Finance Connect',l10n("Associez vos rôles WordPress aux profils du portail et gérez les exceptions compte par compte."),l10n("Copro Finance et WordPress peuvent utiliser deux hébergements distincts.")],
}
const roles=[
 ['copro_finance_coproprietaire',l10n("Copropriétaire"),l10n("Consulte les exercices publiés et les documents partagés.")],
 ['copro_finance_conseil_syndical',l10n("Conseil syndical"),l10n("Prépare les exercices, gère les pièces et suit les échanges du Conseil.")],
 ['copro_finance_syndic',l10n("Syndic"),l10n("Consulte les questions qui lui sont transmises et y répond dans un espace dédié.")],
 ['administrator',l10n("Administrateur"),l10n("Gère tous les exercices, les publications, les réglages et les comptes de la résidence.")]
]
const profile=key=>roles.find(([value])=>key===value)
const delays=[[15,l10n("15 minutes")],[30,l10n("30 minutes")],[60,l10n("1 heure")],[120,l10n("2 heures")],[240,l10n("4 heures")],[360,l10n("6 heures")]]
function sessionSettings(local){
 const current=S.data.sessionPolicy
 if(!current)return ''
 return `<form class="accounts-session" data-session-settings>
  <div>
   <h3>${icon('clock')} ${trHtml("Durée de session")}</h3>
   <p>${trHtml("Ce délai s’applique à tous les comptes de la résidence. Une nouvelle connexion est demandée après 8 heures au maximum.")}${local?'':(" "+l10n("WordPress peut fermer la session plus tôt."))}</p>
   <small>${trHtml("Sur un ordinateur partagé, privilégiez 15 ou 30 minutes.")}</small>
  </div>
  <div class="session-controls">
   <label for="session-delay">${trHtml("Déconnexion après une inactivité de")}</label>
   <select id="session-delay" name="minutes">${choices(delays,current.minutes)}</select>
   <button type="submit" class="button-confirm" disabled>${trHtml("Enregistrer")}</button>
  </div>
  ${!local&&!current.renewable?`<p class="notice" role="note">${trHtml("Cette connexion reste limitée à 30 minutes. Après avoir vérifié l’extension ci-dessous, déconnectez-vous du portail puis reconnectez-vous.")}</p>`:''}
  <p role="status" hidden></p>
 </form>`
}

export function setupSessionSettings(root){
 const form=root.querySelector('[data-session-settings]')
 if(!form)return
 const select=form.elements.minutes,save=form.querySelector('button'),status=form.querySelector('[role=status]')
 const policy=S.data.sessionPolicy
 select.onchange=()=>{
  save.disabled=Number(select.value)===policy.minutes
  status.hidden=true
 }
 form.onsubmit=async e=>{
  e.preventDefault()
  if(save.disabled)return
  save.disabled=select.disabled=true
  try{
   const saved=await api('sessionPolicySave',{minutes:Number(select.value),rev:policy.rev})
   Object.assign(policy,saved)
   status.textContent=l10n("Durée enregistrée pour toute la résidence.")
  }catch(error){
   save.disabled=false
   status.textContent=error.message
  }finally{
   status.hidden=false
   select.disabled=false
  }
 }
}
const people=`<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/>
 <path d="M2 20v-1a6 5 0 0 1 6-5h2a6 5 0 0 1 6 5v1M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 4 5v1"/></svg>`

export function accountsAdmin(){
 if(!S.data.user?.admin)return ''
 const mode=S.data.authMode
 const known=Object.hasOwn(modes,mode),local=mode==='local'
 const [title,description]=known?modes[mode]:[l10n("Mode inconnu"),l10n("Vérifiez la configuration privée de cette installation.")]
 const active=`<span>${icon('checked')} ${trHtml("Actif")}</span>`
 return `<article class="accounts-card" aria-labelledby="accounts-title">
  <h2 id="accounts-title">${trHtml("Utilisateurs et connexion")}</h2>
  <div class="accounts-current">
   <span class="accounts-symbol">${local?people:icon('connections')}</span>
   <div class="accounts-summary"><h3>${known&&!local?(l10n("WordPress ·")+" "):''}${title}</h3><p>${esc(description)}</p></div>
   ${local?button('localUsers',l10n("Gérer les utilisateurs"),'admin','button-confirm'):known?`<div class="wp-buttons">
    ${button('wordpressAccess',l10n("Associer les rôles"),'admin','button-confirm')}
    <button type="button" data-act="wordpressAccess:members">${people}${trHtml("Gérer les comptes")}</button>
   </div>`:''}
  </div>
  ${known?sessionSettings(local):''}
  ${mode==='wordpress_oidc'?`<div class="wp-update" hidden></div>
   <section class="wp-connector" aria-label="${trHtml("Version de Copro Finance Connect")}">${connectorPanel(S.data.wordpressConnect)}</section>`:''}
  <details><summary>${trHtml("Comparer les modes de connexion")}</summary>
   <div class="accounts-modes">
    <section><b>${trHtml("Comptes locaux")}</b>${local?active:''}
     <p>${modes.local[2]} ${trHtml("L’administrateur gère les profils ici.")}</p></section>
    <section><b>WordPress</b>${known&&!local?active:''}
     <p>${trHtml("L’extension")} <b>Copro Finance Connect</b> ${trHtml("relie votre site au portail via OpenID Connect. Vérifiez les profils du portail dans « Gérer les comptes ».")}</p></section>
   </div>
   <small>${icon('lock')} ${trHtml("L’assistant fixe le mode de connexion à l’installation. La connexion WordPress exige que les deux sites utilisent HTTPS.")}</small>
   ${button('prepareAuth',l10n("Préparer une installation"),'admin')}
  </details>
 </article>`
}

const canManage=id=>S.data.authMode==='local'&&S.data.user?.admin&&S.data.user.id===id
const roleIcon=role=>({administrator:'admin',copro_finance_syndic:'briefcase',copro_finance_conseil_syndical:'contacts'})[role]||'home'
const normalize=text=>text.normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase('fr')
const adminPassword=`<label class="accounts-verify"><span>${icon('lock')}${trHtml("Votre mot de passe administrateur")}</span>
 <input type="password" name="adminPassword" maxlength="128" autocomplete="current-password" required></label>`

// Les données du répertoire et les secrets restent dans cette fenêtre uniquement.
function showPanel(title,body,submit,label){
 const dialog=$('#dialog')
 for(const field of dialog.querySelectorAll('[name=adminPassword],[name=secret],[name=proof]'))field.value=''
 modal(title,body,submit,label)
 const clear=dialog.onclose
 dialog.onclose=()=>{
  clear()
  if(!dialog.open){
   for(const field of dialog.querySelectorAll('[name=proof]'))field.value=''
   dialog.replaceChildren()
   dialog.onclose=null
  }
 }
 dialog.scrollTop=0
 const heading=dialog.querySelector('#modalTitle')
 if(dialog.querySelector('.accounts-directory,.accounts-edit')){
  heading.insertAdjacentHTML('beforebegin',`<span class="account-emblem">${icon(dialog.querySelector('.accounts-directory')?'contacts':'person')}</span>`)
 }
 heading.tabIndex=-1
 heading.focus()
 return dialog.querySelector('form')
}

async function localUsers(){
 const actor=S.data.user?.id
 if(!canManage(actor))return
 const opener=$('[data-act=localUsers]')
 opener.disabled=true
 let users,canInvite
 try{({users,canInvite}=await api('localUsers'))}
 finally{opener.disabled=false}
 if(!opener.isConnected||!canManage(actor))return
 let search='',filter='',statusFilter=''
 const inviteLabel=u=>u.invitation?l10n("Renvoyer l’invitation"):l10n("Envoyer l’invitation")
 const mayInvite=u=>canInvite&&u.id!==actor&&u.enabled&&u.mustChange
 function directory(message='',failed=false){
  const statusOf=u=>!u.enabled?'disabled':u.mustChange?'waiting':'active'
  const counts=[['',l10n("Tous")],['active',l10n("Actifs")],['waiting',l10n("En attente")],['disabled',l10n("Désactivés")]]
  const form=showPanel(l10n("Utilisateurs locaux"),`<div class="accounts-directory">
   <div class="accounts-tools">
    <label>${trHtml("Rechercher")}<span>${icon('search')}<input type="search" placeholder="${trHtml("Nom ou adresse e-mail")}" autocomplete="off" value="${esc(search)}"></span></label>
    <label>${trHtml("Profil")}<select>${choices([['',l10n("Tous les profils")],...roles],filter)}</select></label>
    <button type="button" class="button-confirm" data-create>${icon('add')}${trHtml("Ajouter un utilisateur")}</button>
   </div>
   <div class="accounts-filters" role="group" aria-label="${trHtml("État du compte")}">
    ${counts.map(([value,label])=>`<button type="button" data-status="${value}" aria-pressed="${statusFilter===value}">${esc(label)}
     <span>${value?users.filter(u=>statusOf(u)===value).length:users.length}</span></button>`).join('')}
   </div>
   ${message?`<p class="accounts-feedback${failed?' accounts-danger':''}" role="${failed?'alert':'status'}">${icon(failed?'mail':'checked')} ${esc(message)}</p>`:''}
   <p role="status" data-count></p><ul aria-label="${trHtml("Comptes de la résidence")}"></ul>
  </div>`)
  const list=form.querySelector('ul'),count=form.querySelector('[data-count]')
  const sorted=[...users].sort((a,b)=>a.name.localeCompare(b.name,locale))
  const render=()=>{
   const term=normalize(search.trim())
   const results=sorted.filter(u=>(!statusFilter||statusFilter===statusOf(u))&&(!filter||filter===u.role)&&normalize(u.name+' '+u.email).includes(term))
   const filtered=results.length!==users.length
   count.textContent=!results.length?l10n("Aucun compte ne correspond à ces filtres."):filtered?`${results.length} ${l10n(results.length>1?"résultats sur":"résultat sur")} ${users.length}`:''
   list.innerHTML=results.map((u,index)=>{
    const parts=u.firstName&&u.lastName?[u.firstName,u.lastName]:u.name.trim().split(/\s+/).slice(0,2)
    const initials=parts.map(part=>Array.from(part)[0]).join('').toUpperCase()
    const status=!u.enabled?l10n("Désactivé"):!u.mustChange?l10n("Actif"):u.invitation==='pending'?l10n("Invitation en attente"):
     u.invitation==='expired'?l10n("Invitation expirée"):u.invitation==='failed'?l10n("Échec de l’envoi"):l10n("Mot de passe provisoire")
    const tone=!u.enabled?'is-off':!u.mustChange?'':u.invitation==='failed'?'is-failed':'is-pending'
    return `<li data-role="${esc(roleIcon(u.role))}">
     <div class="accounts-person"><span aria-hidden="true">${esc(initials)}</span><div><b>${esc(u.name)}</b><small>${esc(u.email)}</small></div></div>
     <span class="accounts-profile">${icon(roleIcon(u.role))}${esc(profile(u.role)?.[1]||l10n("Profil inconnu"))}</span>
     <div class="accounts-access">
      <span class="accounts-state ${tone}">${esc(status)}</span>
      ${mayInvite(u)?`<button type="button" data-invite="${index}" aria-label="${esc(inviteLabel(u))} · ${esc(u.name)}">${esc(inviteLabel(u))}</button>`:''}
     </div>
     ${u.id===actor?button('localProfile',l10n("Mon profil"),'person'):`<button type="button" data-edit="${index}" aria-label="${trHtml("Modifier le compte de")} ${esc(u.name)}">${icon('pencil')} ${trHtml("Modifier")}</button>`}
    </li>`
   }).join('')
   list.scrollTop=0
   list.onclick=event=>{
    const target=event.target.closest('button[data-edit],button[data-invite]')
    if(target?.hasAttribute('data-invite'))invite(results[Number(target.dataset.invite)])
    else if(target)edit(results[Number(target.dataset.edit)])
   }
  }
  form.querySelector('input').oninput=e=>{search=e.target.value;render()}
  form.querySelector('select').onchange=e=>{filter=e.target.value;render()}
  const filters=form.querySelectorAll('[data-status]')
  for(const tab of filters)tab.onclick=()=>{
   statusFilter=tab.dataset.status
   for(const option of filters)option.setAttribute('aria-pressed',String(tab===option))
   render()
  }
  form.querySelector('[data-create]').onclick=()=>edit()
  render()
 }

 function edit(user){
  if(user?.id===actor)return
  const legacy=user&&!(user.firstName&&user.lastName)
  const form=showPanel(user?l10n("Modifier un utilisateur"):l10n("Ajouter un utilisateur"),`<div class="accounts-edit">
   ${legacy?`<div class="accounts-legacy">
    <div><small>${trHtml("Nom actuel")}</small><b>${esc(user.name)}</b></div>
    <button type="button" data-split-name aria-controls="account-names" aria-expanded="false">${trHtml("Préciser le prénom et le nom")}</button>
   </div>`:''}
   <fieldset id="account-names" aria-label="${trHtml("Identité")}" ${legacy?'hidden disabled':''}>
    <label>${trHtml("Prénom")}<input name="firstName" maxlength="100" required autocomplete="off" value="${esc(user?.firstName)}"></label>
    <label>${trHtml("Nom")}<input name="lastName" maxlength="100" required autocomplete="off" value="${esc(user?.lastName)}"></label>
   </fieldset>
   <label>${trHtml("Adresse e-mail")}<input name="email" type="email" maxlength="254" required placeholder="prenom.nom@exemple.fr" autocomplete="off" spellcheck="false" value="${esc(user?.email)}"></label>
   <div class="account-permissions">
    <label>${trHtml("Profil")}<select name="role" required aria-describedby="account-scope">${choices(roles,user?.role||roles[0][0])}</select></label>
    <p id="account-scope" role="status"></p>
   </div>
   ${user?`<div class="accounts-options">
    <label><input type="checkbox" name="enabled" ${user.enabled?'checked':''}>${trHtml("Compte actif")}</label>
    ${mayInvite(user)?`<button type="button" data-invite>${icon('mail')}${inviteLabel(user)}</button>`:''}
    <button type="button" data-reset>${icon('lock')}${trHtml("Réinitialiser le mot de passe")}</button>
   </div>
   <label class="accounts-danger" hidden><input type="checkbox" name="deactivate">
    ${trHtml("Je confirme la désactivation de ce compte. La personne perdra l’accès à cette application.")}</label>
   <small data-consequence hidden>${user.invitation==='pending'?l10n("L’enregistrement annulera le lien d’invitation."):l10n("L’enregistrement déconnectera cet utilisateur.")}${mcpConsequence(user.role)}</small>
   <small data-address hidden>${trHtml("Pour une autre personne, créez un nouveau compte. Modifier cette adresse conserve le mot de passe actuel.")}</small>`:
    `<div class="account-delivery">${canInvite?`<label class="accounts-invite"><input name="invite" type="checkbox" checked aria-describedby="account-delivery">${trHtml("Envoyer une invitation par e-mail")}</label>`:`<b>${icon('lock')}${trHtml("Mot de passe provisoire")}</b>`}
    <small id="account-delivery" role="status"></small></div>`}
   ${adminPassword}
  </div>`,async(data,form)=>{
   const fields={email:data.email.trim(),role:data.role}
   if(names.disabled)fields.name=user.name
   else Object.assign(fields,{firstName:data.firstName.trim(),lastName:data.lastName.trim()})
   if(user)Object.assign(fields,{id:user.id,rev:user.rev,enabled:form.elements.enabled.checked})
   else fields.invite=!!form.elements.invite?.checked
   return save(form,user?'localUserUpdate':'localUserCreate',fields,data.adminPassword)
  },user?l10n("Enregistrer"):l10n("Créer le compte"))
  const names=form.querySelector('#account-names')
  const {firstName,lastName}=form.elements
  const submit=form.querySelector('.primary')
  names.oninput=()=>{
   const first=firstName.value.trim(),last=lastName.value.trim()
   firstName.setCustomValidity(!first?l10n("Indiquez le prénom."):'')
   lastName.setCustomValidity(!last?l10n("Indiquez le nom."):Array.from(first+' '+last).length>100?l10n("Limitez le prénom et le nom à 100 caractères, espace compris."):'')
  }
  const scope=()=>{
   const role=form.elements.role.value
   form.querySelector('#account-scope').innerHTML=icon(roleIcon(role))+esc(profile(role)?.[2]||'')
  }
  form.elements.role.onchange=scope
  scope()
  if(user){
   const reset=form.querySelector('[data-reset]')
   const send=form.querySelector('[data-invite]')
   const update=()=>{
    const disable=user.enabled&&!form.elements.enabled.checked
    const confirmation=form.elements.deactivate
    confirmation.required=disable
    confirmation.closest('label').hidden=!disable
    if(!disable)confirmation.checked=false
    submit.classList.toggle('button-danger',disable)
    submit.textContent=disable?l10n("Désactiver le compte"):l10n("Enregistrer")
    const newAddress=form.elements.email.value.trim().toLowerCase()!==user.email
    const renamed=!names.disabled&&(firstName.value.trim()!==user.firstName||lastName.value.trim()!==user.lastName)
    const changed=renamed||newAddress||form.elements.enabled.checked!==user.enabled||form.elements.role.value!==user.role
    form.querySelector('[data-address]').hidden=!newAddress
    form.querySelector('[data-consequence]').hidden=!changed||!user.enabled
    submit.disabled=!changed
    reset.disabled=!user.enabled||changed
    reset.title=reset.disabled?l10n("Enregistrez d’abord les modifications avec un compte actif."):''
    if(send){send.disabled=reset.disabled;send.title=reset.title}
   }
   form.oninput=update
   update()
   if(legacy)form.querySelector('[data-split-name]').onclick=event=>{
    names.hidden=names.disabled=!names.disabled
    event.currentTarget.setAttribute('aria-expanded',String(!names.disabled))
    event.currentTarget.textContent=names.disabled?l10n("Préciser le prénom et le nom"):l10n("Conserver le nom actuel")
    update()
    if(!names.disabled)firstName.focus()
   }
   if(send)send.onclick=()=>invite(user,true)
   reset.onclick=()=>resetPassword(user)
  }else{
   const delivery=()=>{
    const send=form.elements.invite?.checked
    submit.textContent=send?l10n("Créer et inviter"):l10n("Créer le compte")
    form.querySelector('#account-delivery').textContent=send?
     l10n("Le lien permet de choisir son mot de passe. Il est valable 24 h et utilisable une seule fois."):
     (canInvite?l10n("Le mot de passe provisoire"):l10n("Sans envoi par e-mail, le mot de passe"))+(" "+l10n("s’affichera une seule fois. Transmettez-le en privé. Il est valable 24 h."))
   }
   if(canInvite)form.elements.invite.onchange=delivery
   delivery()
  }
  form.querySelector('footer [data-act=close]').onclick=e=>{e.stopPropagation();directory()}
 }

 function invite(user,fromEdit=false){
  if(!mayInvite(user))return
  const form=showPanel(inviteLabel(user),`<div class="accounts-reset">
   <p><b>${esc(user.name)}</b><br>${esc(user.email)}</p>
   <p>${trHtml("Cette personne recevra un lien à usage unique valable 24 h pour choisir son mot de passe.")}</p>
   <p class="accounts-danger">${trHtml("Le nouveau lien remplacera tout lien ou mot de passe provisoire précédent.")}</p>
   ${adminPassword}
  </div>`,({adminPassword},form)=>save(form,'localUserInvite',{id:user.id,rev:user.rev},adminPassword),inviteLabel(user))
  form.querySelector('footer [data-act=close]').onclick=e=>{e.stopPropagation();fromEdit?edit(user):directory()}
 }

 function resetPassword(user){
  const form=showPanel(l10n("Réinitialiser le mot de passe"),`<div class="accounts-reset">
   <p><b>${esc(user.name)}</b><br>${esc(user.email)}</p>
   <p class="accounts-danger">${user.invitation?l10n("Le lien d’invitation ne sera plus valable. Vous devrez transmettre le mot de passe provisoire en privé."):l10n("L’ancien mot de passe cessera de fonctionner. Cette personne sera déconnectée.")}${mcpConsequence(user.role)}</p>
   ${adminPassword}
  </div>`,({adminPassword},form)=>save(form,'localUserReset',{id:user.id,rev:user.rev},adminPassword),l10n("Confirmer la réinitialisation"))
  form.querySelector('footer [data-act=close]').onclick=e=>{e.stopPropagation();edit(user)}
 }

 async function save(form,action,fields,password){
  if(!canManage(actor)||fields.id===actor)throw Error(l10n("Action interdite."))
  form.inert=true
  form.elements.adminPassword.value=''
  const sending=fields.invite||action==='localUserInvite'
  const button=form.querySelector('footer .primary')
  const label=button.textContent
  if(sending)button.textContent=l10n("Envoi en cours…")
  let result
  try{result=await api(action,{...fields,adminPassword:password})}
  finally{form.inert=false;button.textContent=label}
  if(!form.isConnected||!$('#dialog').open||!canManage(actor)){
   notify(sending?(result.invitationSent?l10n("Invitation envoyée."):l10n("Échec de l’envoi. Consultez la liste des utilisateurs.")):l10n("Compte mis à jour. Réinitialisez le mot de passe si nécessaire."))
   return false
  }
  users=result.users
  canInvite=result.canInvite
  search=filter=''
  const user=users.find(u=>u.id===fields.id)
  if(result.temporaryPassword){
   temporary(fields.email||user?.email,result.temporaryPassword,action==='localUserCreate')
  }else if(sending){
   const email=fields.email||user?.email
   if(result.invitationSent)directory(`${l10n("Invitation envoyée à")} ${email}${l10n(". Le lien est valable 24 h.")}`)
   else directory(`${l10n("Le compte est enregistré. Échec de l’envoi à")} ${email}${l10n(". Réessayez ou utilisez « Modifier » pour réinitialiser le mot de passe.")}`,true)
  }else if(user?.enabled&&user.invitation==='expired'){
   directory((l10n("Compte mis à jour. Le lien précédent n’est plus valable.")+" ")+(canInvite?l10n("Renvoyez l’invitation."):l10n("Réinitialisez le mot de passe.")))
  }else directory(l10n("Compte mis à jour."))
  return false
 }

 function temporary(email,password,created){
  const form=showPanel(created?l10n("Compte créé"):l10n("Mot de passe réinitialisé"),`<div class="accounts-temporary">
   <p>${trHtml("Transmettez ce mot de passe en privé à")} <b>${esc(email)}</b>${trHtml(". Il est valable")} <strong>${trHtml("24 h")}</strong> ${trHtml("et devra être remplacé à la prochaine connexion.")}</p>
   <label>${trHtml("Mot de passe provisoire")}<input type="password" name="secret" readonly autocomplete="off" spellcheck="false"></label>
   <div class="actions">
    <button type="button" data-reveal aria-pressed="false">${trHtml("Afficher")}</button>
    <button type="button" data-copy class="button-confirm">${trHtml("Copier le mot de passe")}</button>
   </div>
   <p role="status"></p>
   <p class="accounts-danger">${trHtml("Ce mot de passe ne pourra plus être consulté après la fermeture.")}</p>
   <footer><button type="button" data-return>${trHtml("Retour aux utilisateurs")}</button></footer>
  </div>`)
  const input=form.elements.secret
  input.value=password
  password=''
  form.querySelector('[data-reveal]').onclick=event=>{
   const visible=input.type==='password'
   input.type=visible?'text':'password'
   event.currentTarget.textContent=visible?l10n("Masquer"):l10n("Afficher")
   event.currentTarget.setAttribute('aria-pressed',String(visible))
  }
  form.querySelector('[data-copy]').onclick=async()=>{
   const status=form.querySelector('[role=status]')
   try{await navigator.clipboard.writeText(input.value);status.textContent=l10n("Mot de passe copié dans le presse-papiers.")}
   catch{input.focus();input.select();status.textContent=l10n("Copie automatique indisponible. Affichez le mot de passe et copiez-le manuellement.")}
  }
  form.querySelector('[data-return]').onclick=()=>directory()
 }
 directory()
}

// Génération locale de paramètres à remettre à l’installateur. Aucun changement de fournisseur à chaud.
function prepareAuth(){
 if(!S.data.user?.admin)return
 const form=showPanel(l10n("Préparer une installation"),`<div class="auth-setup">
  <p>${trHtml("Cet aperçu ne modifie aucun accès.")}</p>
  <label>${trHtml("Mode de connexion")}<select name="provider">
   ${choices([['local',l10n("Comptes locaux")],['wordpress_oidc',l10n("WordPress · Copro Finance Connect")]],S.data.authMode)}
  </select></label>
  <div class="auth-guide"><strong></strong><p></p></div>
  <ol class="auth-connect" hidden>
   <li>${trHtml("À l’étape « Connexion », choisissez")} <b>WordPress</b>${trHtml(". Saisissez l’adresse HTTPS de WordPress et téléchargez")} <code>copro-finance-connect.zip</code>.</li>
   <li>${trHtml("Installez et activez le ZIP dans WordPress. Sous")} <b>${trHtml("Réglages → Copro Finance Connect")}</b>${trHtml(", vérifiez les adresses, autorisez votre compte administrateur et cliquez sur")} <b>${trHtml("Créer la liaison")}</b>.</li>
   <li>${trHtml("Copiez l’identifiant et le secret dans l’assistant, puis testez la connexion. Le secret ne s’affiche qu’une fois.")}</li>
   <li>${trHtml("Dans le portail, ouvrez")} <b>${trHtml("Administration → Utilisateurs et connexion → Gérer les accès WordPress")}</b>${trHtml(". Vérifiez les rôles et les exclusions avant d’appliquer les règles.")}</li>
  </ol>
  <div class="auth-result"><label>${trHtml("Paramètres pour config/local.php")}<textarea readonly rows="2" spellcheck="false"></textarea></label>
   <small>${trHtml("Remplacez les clés correspondantes dans la configuration privée. Conservez les autres paramètres et vérifiez les accès en recette.")}</small></div>
  <p class="auth-feedback" role="status"></p>
  <footer>${button('close',l10n("Fermer"))}<button type="button" class="button-confirm" data-copy>${trHtml("Copier les paramètres")}</button></footer>
 </div>`)
 const {provider}=form.elements
 const result=form.querySelector('textarea'),copy=form.querySelector('[data-copy]')
 const feedback=form.querySelector('.auth-feedback')
 function refresh(){
  const key=provider.value
  const oidc=key==='wordpress_oidc'
  form.querySelector('.auth-connect').hidden=!oidc
  copy.hidden=oidc
  form.querySelector('strong').textContent=modes[key][2]
  form.querySelector('.auth-guide p').textContent=oidc?
   l10n("Utilisez l’assistant de première installation pour associer le portail à WordPress avec OpenID Connect."):
   l10n("Créez le premier administrateur dans l’assistant de première installation ou avec la commande local-admin. Les autres comptes se créent ensuite dans Administration.")
  result.value=oidc?'':"'auth_mode' => 'local',"
  copy.disabled=oidc
  form.querySelector('.auth-result').hidden=oidc
  feedback.textContent=''
 }
 provider.onchange=refresh
 copy.onclick=async()=>{
  try{await navigator.clipboard.writeText(result.value);feedback.textContent=l10n("Paramètres copiés.")}
  catch{result.select();feedback.textContent=l10n("Copiez les paramètres sélectionnés.")}
 }
 refresh()
}

function connectorPanel(info,failed=false){
 const check=button('wordpressPluginStatus',l10n("Vérifier"),'refresh')
 if(!info||failed)return `<div class="wp-version-row"><b role="alert">${trHtml("Impossible de vérifier la version sur WordPress.")}</b>${check}</div>
  ${info?`<p>${trHtml("ZIP du portail ·")} ${esc(info.available)}${trHtml(". Vérifiez la liaison avant de remplacer l’extension.")}</p>`:''}`
 const {installed,available,status,adminUrl}=info
 const [major,minor]=String(installed).split('.').map(Number)
 const native=major>1||major===1&&minor>=3
 const labels={unknown:l10n("Version à vérifier"),update:native?l10n("Mise à jour disponible"):l10n("Mise à jour manuelle"),current:l10n("À jour"),newer:l10n("Version plus récente sur WordPress")}
 const link=(path,label)=>`<a href="${esc(adminUrl+path)}" target="_blank" rel="noopener noreferrer">${label} <span aria-hidden="true">↗</span></a>`
 const plugins=link('plugins.php',l10n("Voir les extensions dans WordPress"))
 const upload=link('plugin-install.php?tab=upload',l10n("Téléverser le ZIP dans WordPress"))
 const guidance={
  unknown:`${l10n("Les anciennes versions ne transmettent pas leur numéro. Si la vôtre est antérieure à")} ${esc(available)}${l10n(", mettez-la à jour manuellement.")} ${plugins}`,
  update:native?l10n("Lancez la recherche de mises à jour dans WordPress."):`${l10n("Remplacez la version")} ${esc(installed)} ${l10n("par la version")} ${esc(available)} ${l10n("sans désactiver l’extension.")}`,
  current:'',newer:`${l10n("Conservez la version installée sur WordPress. Le ZIP du portail est plus ancien.")} ${plugins}`
 }
 return `<div class="wp-version-row">
   <h3>${icon('connections')} Copro Finance Connect</h3>
   <span class="wp-version-badge" data-connect-status="${esc(status)}">${icon(status==='current'?'checked':'flag')}${esc(labels[status])}</span>
   <div class="wp-version-check"><span role="status"></span>${check}</div>
  </div>
  <div class="wp-versions">
   <dl><div><dt>${trHtml("Version active sur WordPress")}</dt><dd data-wp-installed>${esc(installed??l10n("Non communiquée"))}</dd></div>
    <div><dt>${trHtml("ZIP du portail")}</dt><dd data-wp-available>${esc(available)}</dd></div></dl>
   ${status==='newer'?'':button('wordpressPlugin',(l10n("Télécharger le ZIP ·")+" ")+available,'export',status==='current'?'':'button-confirm')}
  </div>
  ${guidance[status]?`<p>${guidance[status]}</p>`:''}
  ${native?`<p>${trHtml("Dans WordPress, choisissez")} <b>${trHtml("Activer les mises à jour auto")}</b> ${trHtml("sur la ligne de Copro Finance Connect pour recevoir les prochaines versions.")} ${plugins}</p>`:''}
  ${status==='newer'?'':`<details class="wp-help"><summary>${status==='current'?l10n("Comment réinstaller cette version ?"):l10n("Comment mettre à jour l’extension ?")}</summary>
   <ol>
    <li>${trHtml("Téléchargez le ZIP")} ${esc(available)} ${trHtml("ci-dessus et conservez-le tel quel.")}</li>
    <li>${upload} ${trHtml("via")} <b>${trHtml("Extensions → Ajouter une extension → Téléverser une extension")}</b>.</li>
    <li>${trHtml("Cliquez sur")} <b>${trHtml("Installer maintenant")}</b>${trHtml(", puis confirmez le remplacement.")} <b>${trHtml("Gardez l’extension active")}</b> ${trHtml("pour conserver la liaison.")}</li>
    <li>${trHtml("Revenez ici et cliquez sur")} <b>${trHtml("Vérifier")}</b>.</li>
   </ol>
  </details>`}`
}

async function wordpressPluginStatus(){
 const panel=$('.wp-connector'),actor=S.data.user
 if(!panel||!actor?.admin||S.data.authMode!=='wordpress_oidc')return
 const check=panel.querySelector('[data-act=wordpressPluginStatus]')
 const stillHere=()=>panel.isConnected&&S.data.user?.id===actor.id&&S.data.user.admin&&S.data.authMode==='wordpress_oidc'
 check.disabled=true
 check.textContent=l10n("Vérification…")
 panel.setAttribute('aria-busy','true')
 try{
  const info=await api('wordpressPluginStatus',{})
  if(!stillHere())return
  S.data.wordpressConnect=info
  panel.innerHTML=connectorPanel(info)
  $('.wp-update').hidden=true
  const time=new Date().toLocaleTimeString(locale,{hour:'2-digit',minute:'2-digit'})
  panel.querySelector('[role=status]').textContent=(l10n("Vérification à")+" ")+time
 }catch{
  if(stillHere())panel.innerHTML=connectorPanel(S.data.wordpressConnect,true)
 }finally{
  panel.removeAttribute('aria-busy')
  if(stillHere())panel.querySelector('[data-act=wordpressPluginStatus]').focus({preventScroll:true})
 }
}
async function wordpressPlugin(){
 if(!S.data.user?.admin||S.data.authMode!=='wordpress_oidc'||S.data.wordpressConnect?.status==='newer')return
 const version=S.data.wordpressConnect?.available
 const zip=await api('wordpressPlugin',{})
 const url=URL.createObjectURL(zip)
 const link=document.createElement('a')
 link.href=url
 link.download='copro-finance-connect'+(version?'-'+version:'')+'.zip'
 link.click()
 setTimeout(()=>URL.revokeObjectURL(url),30000)
}

// La preuve de contrôle de l’hébergement ne quitte cette fenêtre qu’à la confirmation.
function hostingProof(panel,submit){
 panel.innerHTML=`<h3>${icon('lock')} ${trHtml("Confirmer avec l’hébergement de Copro Finance")}</h3>
  <div class="wp-proof-methods" role="group" aria-label="${trHtml("Obtenir le code de confirmation")}">
   <button type="button" data-method="file" aria-pressed="true">${trHtml("Fichier .key")}</button>
   <button type="button" data-method="ssh" aria-pressed="false">${trHtml("Terminal SSH")}</button>
  </div>
  <div data-file>
   <p>${trHtml("Installation classique ·")} <code>config/administrator.key</code><br>
    ${trHtml("Déposez le fichier sans le renommer, à côté de")} <b>local.php</b>${trHtml(", hors du dossier public.")}</p>
   <button type="button" data-download>${icon('export')}<span>${trHtml("Générer et télécharger administrator.key")}</span></button>
   <p role="alert" hidden></p>
   <div data-deposited hidden><label>${trHtml("J’ai déposé le fichier à côté de local.php.")}<input type="checkbox"></label></div>
   <small>${trHtml("Aucun code à saisir. Confirmez sous 5 minutes, puis supprimez la copie téléchargée.")}</small>
  </div>
  <p data-ssh hidden>${trHtml("Depuis le dossier privé du portail, lancez")} <code>php bin/owner.php</code>${trHtml(", puis collez le code de 64 caractères.")}</p>
  <div data-proof-field hidden>
   <label for="wp-proof-value">${trHtml("Code à usage unique")}</label>
   <div class="wp-proof-field">
    <input id="wp-proof-value" type="password" maxlength="120" name="proof" autocomplete="one-time-code" spellcheck="false" autocapitalize="off" readonly>
    <button type="button" data-reveal>${trHtml("Afficher")}</button>
   </div>
   <small>${trHtml("Confirmez sous 5 minutes. Le code reste valable 10 minutes. Gardez-le confidentiel.")}</small>
  </div>`
 const find=s=>panel.querySelector(s)
 const field=find('[data-proof-field]'),input=find('[name=proof]'),reveal=find('[data-reveal]'),download=find('[data-download]')
 const deposited=find('[data-deposited]'),ready=deposited.querySelector('input'),error=find('[role=alert]')
 const toggle=hidden=>{
  input.type=hidden?'password':'text'
  reveal.textContent=hidden?l10n("Afficher"):l10n("Masquer")
 }
 // En mode fichier, aucun code à recopier ni à exposer dans le formulaire.
 let fileCode=''
 const valid=()=>field.hidden?!!fileCode&&ready.checked:/^[a-f0-9]{64}$/i.test(input.value.trim())
 const update=()=>{submit.disabled=!valid()}
 const reset=()=>{
  fileCode=''
  input.value=''
  ready.checked=false
  deposited.hidden=true
  toggle(true)
  update()
 }
 for(const option of panel.querySelectorAll('[data-method]'))option.onclick=()=>{
  if(option.getAttribute('aria-pressed')==='true')return
  reset()
  for(const item of panel.querySelectorAll('[data-method]'))item.setAttribute('aria-pressed',String(item===option))
  const file=option.dataset.method==='file'
  input.readOnly=field.hidden=find('[data-ssh]').hidden=file
  find('[data-file]').hidden=!file
  error.hidden=true
  download.querySelector('span').textContent=l10n("Générer et télécharger administrator.key")
  if(!file)input.focus()
 }
 download.onclick=()=>{
  let url
  try{
   if(!fileCode){
    const bytes=window.crypto.getRandomValues(new Uint8Array(32))
    fileCode=Array.from(bytes,n=>n.toString(16).padStart(2,'0')).join('')
    bytes.fill(0)
   }
   url=URL.createObjectURL(new Blob([fileCode],{type:'application/octet-stream'}))
   const link=document.createElement('a')
   link.href=url
   link.download='administrator.key'
   panel.append(link)
   try{link.click()}finally{link.remove()}
   deposited.hidden=false
   error.hidden=true
   download.querySelector('span').textContent=l10n("Télécharger à nouveau le même fichier")
   ready.focus()
  }catch{
   error.textContent=l10n("Téléchargement impossible. Utilisez un navigateur récent en HTTPS ou le terminal SSH.")
   error.hidden=false
  }finally{if(url)setTimeout(()=>URL.revokeObjectURL(url),10000)}
 }
 reveal.onclick=()=>toggle(input.type!=='password')
 input.oninput=ready.onchange=update
 update()
 return ()=>{
  if(!valid())return ''
  const code=field.hidden?fileCode:input.value.trim().toLowerCase()
  reset()
  return code
 }
}

// Afficher les comptes uniquement à la demande. Pas de copie dans l’état partagé.
async function wordpressAccess(initial='roles'){
 const actor=S.data.user?.id,opener=$('[data-act=wordpressAccess]')
 const controls=document.querySelectorAll('.wp-buttons button')
 const update=$('.wp-update')
 const active=()=>opener?.isConnected&&S.data.authMode==='wordpress_oidc'&&S.data.user?.admin&&S.data.user.id===actor
 if(!active())return
 for(const b of controls)b.disabled=true
 let catalog
 update.hidden=true
 try{catalog=await api('wordpressAccess',{op:'roles'})}
 catch(e){
  if(!active())return
  update.hidden=false
  update.innerHTML='<b role="alert">'+esc(e.message)+'</b>'
  if(e.message.includes('Copro Finance Connect')&&$('.wp-help'))$('.wp-help').open=true
  update.scrollIntoView({block:'nearest'})
  return
 }finally{for(const b of controls)b.disabled=false}
 if(!active()||$('#dialog').open)return
 let tab='roles',search='',role='',page=1,requestId=0
 const pending=new Map()
 const source={rule:l10n("Par rôle"),manual:l10n("Individuel"),excluded:l10n("Exclu du portail"),none:l10n("Aucune règle"),admin:l10n("Autorisation individuelle requise"),
  conflict:l10n("Rôles incompatibles"),blocked:l10n("Retrait à vérifier"),unavailable:l10n("Compte indisponible")}
 const name=value=>profile(value)?.[1]||l10n("Aucune règle")
 const adminName=value=>value==='administrator'?l10n("Administrateur secondaire"):value===''?l10n("Aucun accès"):profile(value)?.[1]||l10n("À vérifier")
 const adminOptions=[['',l10n("Aucun accès")],...roles.map(([id])=>[id,adminName(id)])]
 const adminCount=()=>catalog.roles.find(r=>r.slug==='administrator')?.count
 const principal=()=>catalog.authority?.state==='principal'
 const isOwner=m=>m.principal===true||principal()&&m.id===catalog.authority.self
 const canAssign=m=>principal()&&m.wpAdmin===true&&m.canAssign===true&&!isOwner(m)
 const label=slug=>catalog.roles.find(r=>r.slug===slug)?.label||slug
 const form=showPanel(l10n("Accès WordPress"),`<div class="wp-directory">
  <div class="wp-menu">
   <div role="group" aria-label="${trHtml("Vue des accès")}">
    <button type="button" data-tab="roles">${trHtml("Rôles WordPress")}</button>
    <button type="button" data-tab="members">${trHtml("Comptes")} <span>${esc(catalog.total)}</span></button>
    <button type="button" data-tab="admins" ${catalog.authority?'':'hidden'}>${trHtml("Administrateurs")}</button>
   </div>
   <button type="button" data-refresh>${trHtml("Actualiser")}</button>
  </div>
  <div role="status" class="accounts-feedback" hidden></div>
  <div class="wp-body"></div>
 </div>`)
 const find=key=>form.querySelector(key),body=find('.wp-body'),info=find('[role=status]'),error=find('.warn')
 const valid=()=>form.isConnected&&$('#dialog').open&&active()
 const message=text=>{info.hidden=!text;info.textContent=text;error.textContent=''}
 const run=async(p,done)=>{
  const seq=++requestId
  error.textContent=''
  form.setAttribute('aria-busy','true')
  try{
   const result=await api('wordpressAccess',p)
   if(valid()&&seq===requestId)done(result)
  }catch(e){
   if(valid()&&seq===requestId){
    error.textContent=e.message
    if(p.op==='apply')find('[data-apply]').disabled=true
    else for(const b of body.querySelectorAll('[data-member]:disabled,[data-review]:disabled'))b.disabled=false
   }
  }finally{if(seq===requestId)form.removeAttribute('aria-busy')}
 }
 const refresh=(text='')=>run({op:'roles'},data=>{
  catalog=data
  pending.clear()
  if(!catalog.roles.some(r=>r.slug===role))role=''
  find('[data-tab=members] span').textContent=catalog.total
  find('[data-tab=admins]').hidden=!catalog.authority
  if(tab==='admins'&&!catalog.authority)tab='members'
  display(tab,text)
 })
 const counts=n=>`${esc(n)} ${trHtml(n>1?"comptes":"compte")}`
 const roleLabel=r=>`<div><b>${esc(r.label)}</b><small>${esc(r.slug)}</small></div>`
 // Le titulaire et les accès individuels ne constituent pas une association de rôle.
 const hasMapping=()=>catalog.roles.some(r=>r.profile&&(!r.lock||r.slug==='subscriber'&&r.lock!=='admin'))
 function subscriberControl(r){
  if(r.lock==='admin')return `<small class="wp-lock">${icon('lock')}${trHtml("Rôle d’administration protégé")}</small>`
  if(catalog.subscriber==='network')return `<small class="wp-lock">${icon('lock')}${trHtml("Déblocage indisponible sur ce sous-site")}</small>
   <small>${trHtml("Activez aussi Copro Finance Connect sur le site principal WordPress pour suivre les réglages du réseau. Aucune liaison Finance n’est nécessaire sur ce site.")}</small>`
  if(catalog.subscriber==='protected')return `<small class="wp-lock">${icon('lock')}${trHtml("Déblocage indisponible")}</small>
   <small>${trHtml("Vérifiez les inscriptions dans WordPress → Réglages → Général et les réglages du réseau, puis cliquez sur « Actualiser ».")}</small>`
  if(!['closed','review'].includes(catalog.subscriber))return `<small class="wp-lock">${icon('lock')}${trHtml("Mise à jour nécessaire")}</small>
   <small>${trHtml("Installez Copro Finance Connect 1.1.1 ou ultérieur depuis « Utilisateurs et connexion » pour débloquer ce rôle.")}</small>`
  const editing=pending.has('subscriber'),on=!!(pending.get('subscriber')??r.profile)
  const title=on?l10n("Copropriétaire"):editing?l10n("Retrait en attente"):l10n("Verrouillé")
  const note=editing?l10n("À confirmer avec « Vérifier les changements »."):on?l10n("Lecture des publications."):
   catalog.subscriber==='review'?l10n("Règle suspendue. Vérifiez à nouveau les comptes."):l10n("Inscriptions fermées. Profil Copropriétaire uniquement.")
  return `<div class="wp-gate"><b>${icon(on?'checked':'lock')}${title}</b>
   <button type="button" data-subscriber>${editing?l10n("Annuler"):on?l10n("Reverrouiller"):l10n("Débloquer")}</button>
   </div><small>${note}</small>`
 }
 function roleList(){
  body.innerHTML=`<div class="wp-intro" data-role-guide role="status"></div>
  <div class="wp-grid wp-heading"><span>${trHtml("Rôle WordPress")}</span><span>${trHtml("Effectif")}</span><span>${trHtml("Profil du portail")}</span></div>
  <ul class="wp-list" aria-label="${trHtml("Correspondances des rôles")}">${catalog.roles.map((r,i)=>{
   if(r.slug==='subscriber')return `<li class="wp-grid wp-subscriber">${roleLabel(r)}
    <button class="wp-count" type="button" data-subscribers aria-label="${trHtml("Voir les comptes du rôle subscriber")}">${trHtml("Voir")} ${counts(r.count)}</button>
    <div data-gate>${subscriberControl(r)}</div></li>`
   const locked=r.lock==='admin'?l10n("Sur la fiche WordPress"):r.lock==='default'?l10n("Rôle par défaut protégé"):''
   const available=roles.filter(([key])=>key!=='administrator'&&(!r.dedicated||(r.dedicatedProfile||r.slug)===key))
   const next=pending.get(r.slug)??r.profile
   return `<li class="wp-grid">${roleLabel(r)}<span class="wp-count">${counts(r.count)}</span>
    ${r.lock==='admin'&&catalog.authority?`<button type="button" data-admin-settings>${icon('lock')}${trHtml("Gérer les administrateurs")}</button>`:
    locked&&!r.profile?`<small class="wp-lock">${icon('lock')}${locked}</small>`:
     `<select data-mapping="${i}" aria-label="${trHtml("Profil pour")} ${esc(r.label)}">${choices([['',l10n("Aucune règle")],...(locked?[[r.profile,l10n("Désactivé · rôle protégé")]]:available)],next)}</select>`}</li>`
  }).join('')}</ul>
  <div class="wp-actions"><small data-pending></small>
   <button type="button" data-review class="button-confirm">${trHtml("Vérifier les changements")}</button></div>`
  const update=()=>{
   const n=pending.size
   const guide=find('[data-role-guide]')
   const unconfigured=!hasMapping()&&!n
   guide.classList.toggle('wp-warning',unconfigured)
   guide.innerHTML=unconfigured?
    `<b>${trHtml("Aucun rôle WordPress n’est encore associé à un profil")}</b><p>${trHtml("Choisissez les rôles à autoriser, puis cliquez sur « Vérifier les changements ». Les accès individuels restent prioritaires.")}</p>`:
    n?`<b>${trHtml("Changements à confirmer")}</b><p>${trHtml("Vérifiez les changements, puis confirmez pour les appliquer aux membres actuels et futurs.")}</p>`:
    `<b>${trHtml("Un profil par rôle, pour les membres actuels et futurs")}</b><p>${trHtml("Les accès individuels restent prioritaires. Dans « Comptes », vous pouvez exclure une personne avant d’activer une règle.")}</p>`
   find('[data-pending]').textContent=n?`${n} ${l10n(n>1?"changements à valider":"changement à valider")}`:l10n("Les personnes ayant plusieurs rôles peuvent être comptées plusieurs fois.")
   find('[data-review]').disabled=!n
  }
  for(const item of body.querySelectorAll('[data-admin-settings]'))item.onclick=()=>display('admins')
  const subscriber=catalog.roles.find(r=>r.slug==='subscriber')
  if(subscriber){
   find('[data-subscribers]').onclick=()=>{
    role='subscriber'
    search=''
    page=1
    display('members')
   }
   find('[data-gate]').onclick=e=>{
    if(!e.target.closest('[data-subscriber]'))return
    if(pending.has('subscriber'))pending.delete('subscriber')
    else pending.set('subscriber',subscriber.profile?'':'copro_finance_coproprietaire')
    find('[data-gate]').innerHTML=subscriberControl(subscriber)
    find('[data-subscriber]').focus()
    message('')
    update()
   }
  }
  for(const select of body.querySelectorAll('[data-mapping]')){
   const r=catalog.roles[select.dataset.mapping]
   select.onchange=()=>{
    if(select.value===r.profile)pending.delete(r.slug)
    else pending.set(r.slug,select.value)
    message('')
    update()
   }
  }
  find('[data-review]').onclick=()=>{
   find('[data-review]').disabled=true
   const changes=Array.from(pending,([slug,profile])=>slug==='subscriber'&&profile?{slug,profile,unlock:true}:{slug,profile})
   run({op:'rules',revision:catalog.revision,changes},preview)
  }
  update()
 }
 function administratorSettings(){
  const {state,self,revision,defaultProfile,notify}=catalog.authority
  const legacy=state==='legacy'
  const count=adminCount()
  body.innerHTML=`<section class="wp-policy" aria-labelledby="wp-policy-title">
   <div class="wp-intro wp-policy-summary ${legacy?'wp-warning':''}">
    ${icon('lock')}
    <div><h3 id="wp-policy-title">${legacy?l10n("Désigner l’administrateur principal"):principal()?l10n("Vous êtes administrateur principal"):l10n("Vous êtes administrateur secondaire")}</h3>
     <p>${legacy?l10n("Choisissez votre propre compte pour gérer les accès des administrateurs WordPress. Vous devrez confirmer avec l’hébergement de Copro Finance."):
      l10n("Seul l’administrateur principal peut modifier les accès des autres administrateurs WordPress ou transmettre cette responsabilité.")}</p>
    </div>
   </div>
   ${legacy?`<h3>${trHtml("Votre compte · n°")} ${esc(self)}</h3>
    <p>${trHtml("Les autres administrateurs WordPress perdront leur accès au portail. Vous pourrez ensuite leur attribuer un profil dans « Comptes ». Les rôles sur le site WordPress resteront inchangés.")}</p>
    <button class="button-confirm" type="button" data-claim>${trHtml("Devenir administrateur principal")}</button>`:
    `<div class="wp-policy-form">
     <div><h3>${trHtml("Accès par défaut au portail")}</h3>
      <p>${trHtml("Ce réglage concerne les administrateurs WordPress actuels et futurs sans choix individuel. Les profils attribués dans « Comptes » restent prioritaires.")}</p>
     </div>
     <label>${trHtml("Profil dans Copro Finance")}
      <select name="defaultProfile" ${principal()?'':'disabled'}>${choices(adminOptions.filter(([v])=>v!=='copro_finance_syndic'),defaultProfile)}</select>
     </label>
    </div>
    <div class="wp-intro wp-warning" role="note" data-policy-warning hidden>${trHtml("Les administrateurs WordPress qui suivent ce réglage pourront gérer les exercices, les publications et les paramètres du portail.")}</div>
    <label class="wp-policy-notify">${trHtml("Prévenir l’administrateur principal par e-mail quand WordPress ajoute un administrateur")}
     <input type="checkbox" name="notify" ${notify?'checked':''} ${principal()?'':'disabled'}>
    </label>
    ${principal()?`<button type="button" data-policy-review class="button-confirm" disabled>${trHtml("Vérifier le réglage")}</button>`:''}`}
   <div class="wp-actions">
    <small>${Number.isInteger(count)?`${counts(count)} ${l10n("avec le rôle Administrateur dans WordPress")}`:l10n("Les rôles du site WordPress restent inchangés.")}</small>
    <button type="button" data-view-admins>${trHtml("Voir les comptes")} ${icon('arrow')}</button>
   </div>
  </section>`
  find('[data-view-admins]').onclick=()=>{
   role=catalog.roles.some(r=>r.slug==='administrator')?'administrator':''
   page=1
   search=''
   display('members')
  }
  if(legacy)find('[data-claim]').onclick=()=>reviewAdmin({op:'claim',revision})
  if(!principal())return
  const choice=find('[name=defaultProfile]'),email=find('[name=notify]'),review=find('[data-policy-review]')
  const update=()=>{
   review.disabled=choice.value===defaultProfile&&email.checked===notify
   find('[data-policy-warning]').hidden=choice.value!=='administrator'
  }
  choice.onchange=email.onchange=update
  review.onclick=()=>reviewAdmin({op:'adminPolicy',revision,defaultProfile:choice.value,notify:email.checked})
  update()
 }
 function adminMember(m,i){
  const {defaultProfile,self}=catalog.authority,own=isOwner(m)
  const label=own?l10n("Administrateur principal"):adminName(m.profile)
  const inherited=m.adminChoice==='inherit'
  const badge=m.id===self?l10n("Votre compte"):own?l10n("Individuel"):['blocked','unavailable','excluded'].includes(m.source)?source[m.source]:
   m.formerAdmin?l10n("Ancien administrateur"):catalog.authority.state==='legacy'?source[m.source]||l10n("À vérifier"):inherited?l10n("Par défaut"):l10n("Choix individuel")
  const settings=canAssign(m)?m.formerAdmin?`<button type="button" data-restore-roles="${i}">${trHtml("Revenir aux rôles")}</button>`:`<div class="wp-assign">
    <select data-admin-choice="${i}" aria-label="${trHtml("Profil Copro Finance de")} ${esc(m.name)} · n° ${esc(m.id)}">
     ${choices([['inherit',(l10n("Par défaut ·")+" ")+adminName(defaultProfile)],...adminOptions],m.adminChoice)}
    </select>
    <button type="button" class="button-confirm" data-admin-review="${i}" hidden>${trHtml("Modifier le profil")}</button>
    ${m.adminChoice==='administrator'?`<button type="button" data-transfer="${i}">${trHtml("Transférer la responsabilité")}</button>`:''}
   </div>`:`<small class="wp-lock">${icon('lock')}${own?l10n("Profil protégé"):catalog.authority.state==='legacy'?l10n("Désignation à confirmer"):l10n("Modification réservée")}</small>`
  return `<div><b>${esc(label)}</b><span class="accounts-state ${m.profile?'':'is-off'}">${esc(badge)}</span></div>${settings}`
 }
 function reviewAdmin(request){
  if(form.hasAttribute('aria-busy'))return
  if(pending.size){
   error.textContent=l10n("Validez ou annulez les changements dans « Rôles WordPress » avant de modifier les administrateurs.")
   error.scrollIntoView({block:'nearest'})
   return
  }
  run(request,result=>{
   const {op,member,review}=result
   const transfer=op==='transfer',claim=op==='claim',policy=op==='adminPolicy'
   if(op!==request.op||!review||(!policy&&!claim&&member?.id!==request.id)){
    error.textContent=l10n("La sélection a changé. Actualisez les comptes avant de réessayer.")
    return
   }
   const {self,defaultProfile}=catalog.authority
   const needsProof=result.requiresProof!==false
   const current=claim?(l10n("Votre compte WordPress · n°")+" ")+esc(self):policy?l10n("Administrateurs sans choix individuel"):esc(member.name)+' · n° '+esc(member.id)
   const heading=claim?l10n("Devenir administrateur principal ?"):policy?l10n("Vérifier les accès par défaut"):transfer?l10n("Transmettre l’administration du portail ?"):l10n("Changer le profil dans Copro Finance")
   const restore=member?.formerAdmin&&request.profile==='inherit'
   const next=restore?null:request.profile==='inherit'?defaultProfile:request.profile
   const action=claim?l10n("Devenir administrateur principal"):policy?l10n("Enregistrer le réglage"):transfer?l10n("Transférer et me déconnecter"):l10n("Confirmer le profil")
   const detail=claim?l10n("Vous seul administrerez le portail. Les autres administrateurs WordPress n’auront plus accès à Copro Finance."):
    transfer?l10n("Ce compte deviendra administrateur principal. Vous perdrez votre accès au portail et serez déconnecté."):
    restore?l10n("La restriction de cet ancien administrateur sera levée. Ses rôles WordPress actuels détermineront son accès au portail."):
    policy?`${esc(adminName(defaultProfile))} → <b>${esc(adminName(request.defaultProfile))}</b>${trHtml(". Notifications par e-mail")} ${request.notify?l10n("activées"):l10n("désactivées")}.`:
    `${esc(adminName(member.profile))} → <b>${esc(adminName(next))}</b> · ${request.profile==='inherit'?l10n("Suit le réglage par défaut"):l10n("Choix individuel")}.`
   const elevated=policy?request.defaultProfile==='administrator':next==='administrator'
   message('')
   body.innerHTML=`<section class="wp-sensitive">
    <h3 tabindex="-1">${heading}</h3>
    <div class="wp-intro ${claim||transfer||elevated?'wp-warning':''}">
     <b>${current}</b><p>${detail}</p>
     ${elevated?`<p>${trHtml("Un administrateur secondaire peut gérer les exercices, les publications et les paramètres du portail.")}</p>`:''}
     ${policy?`<p>${trHtml("Le changement concerne tous les comptes actuels et futurs qui suivent le réglage par défaut.")}</p>`:''}
     ${!needsProof?`<p>${trHtml("Son rôle WordPress ne change pas. Ses sessions sur le portail seront fermées et ses accès MCP révoqués.")}</p>`:
      `<p>${trHtml("Les rôles WordPress restent inchangés.")}${policy&&request.defaultProfile===defaultProfile?'':(" "+l10n("Les comptes concernés seront déconnectés et leurs accès MCP révoqués."))}</p>`}
    </div>
    ${needsProof?'<div class="wp-proof"></div>':''}
    <div class="wp-actions"><button type="button" data-back>${trHtml("Retour")}</button>
     <button type="submit" class="${transfer?'button-danger':'button-confirm'}" data-admin-apply ${needsProof?'disabled':''}>${action}</button></div>
   </section>`
   const submit=find('[data-admin-apply]'),read=needsProof?hostingProof(find('.wp-proof'),submit):null
   find('[data-back]').onclick=()=>display(tab)
   form.onsubmit=async e=>{
    e.preventDefault()
    if(submit.disabled||form.hasAttribute('aria-busy')||!valid())return
    const confirmation={op:'apply',review,confirm:true}
    if(read){
     confirmation.proof=read()
     if(!confirmation.proof)return
    }
    const controls=form.querySelectorAll('button,input,select')
    for(const element of controls)element.disabled=true
    form.setAttribute('aria-busy','true')
    try{
     const saved=await api('wordpressAccess',confirmation)
     if(saved.applied!==op)throw new Error(l10n("Résultat inattendu. Actualisez vos accès."))
     if(transfer){location.replace('/');return}
     if(!valid())return
     const feedback=claim?l10n("Désignation enregistrée. Les autres administrateurs WordPress sont sans accès au portail."):policy?l10n("Réglage enregistré."):l10n("Profil enregistré dans Copro Finance.")
     body.innerHTML=`<p>${trHtml("Actualisation des accès…")}</p>`
     form.onsubmit=e=>e.preventDefault()
     for(const el of controls)el.disabled=false
     await refresh(feedback)
    }catch(e){
     if(!valid())return
     for(const el of controls)el.disabled=false
     form.onsubmit=e=>e.preventDefault()
     find('.wp-proof')?.replaceChildren()
     submit.hidden=true
     error.textContent=e.message+(" "+l10n("Revenez à la liste et vérifiez de nouveau le changement avant de confirmer."))
     find('[data-back]').focus()
    }finally{form.removeAttribute('aria-busy')}
   }
   find('.wp-sensitive h3').focus()
   $('#dialog').scrollTop=0
  })
 }
 function memberList(){
  body.innerHTML=`<div class="accounts-tools">
    <label>${trHtml("Rechercher un compte")}<input name="search" type="search" maxlength="60" autocomplete="off" placeholder="${trHtml("Nom ou n° WordPress")}" value="${esc(search)}"></label>
    <label>${trHtml("Rôle WordPress")}<select name="role">${choices([['',l10n("Tous les rôles")],...catalog.roles.map(r=>[r.slug,r.label])],role)}</select></label>
    <button class="button-confirm" type="submit">${trHtml("Rechercher")}</button>
   </div>
   ${catalog.authority?.state==='legacy'?`<div class="wp-intro wp-warning">${trHtml("Désignez d’abord l’administrateur principal dans « Administrateurs » pour modifier les accès des autres administrateurs WordPress.")}</div>`:''}
   <p class="wp-hint">${pending.size?(l10n("Les changements de rôle en attente ne sont pas encore appliqués.")+" "):''}${trHtml("Les changements concernent uniquement Copro Finance. Le compte WordPress reste actif.")}${!catalog.authority?(" "+l10n("Pour gérer ici les administrateurs WordPress, installez Connect 1.6.0 ou ultérieur.")):''}</p>
   <div data-results aria-live="polite"></div>`
  const load=()=>{
   find('[data-results]').innerHTML=`<p>${trHtml("Lecture des comptes WordPress…")}</p>`
   run({op:'members',search,role,page},({members,more})=>{
    const explain=!pending.size&&members.some(m=>m.source==='none'&&!m.wpAdmin&&m.roles.length)
    find('[data-results]').innerHTML=`${explain?`<div class="wp-intro wp-rule-help">
     <span>${hasMapping()?l10n("« Aucune règle » signifie qu’aucun profil ne correspond aux rôles de ce compte."):l10n("Aucun rôle WordPress n’est encore associé à un profil du portail.")}</span>
     <button type="button" data-view-roles>${trHtml("Voir les rôles")} ${icon('arrow')}</button>
    </div>`:''}
    ${members.length?`<div class="wp-member-labels wp-heading"><span>${trHtml("Compte et rôle WordPress")}</span><span>${trHtml("Accès actuel au portail")}</span><span>${trHtml("Gestion du profil")}</span></div>
     <ul class="wp-list" aria-label="${trHtml("Comptes WordPress")}">${members.map((m,i)=>{
     const excluded=m.source==='excluded'
     return `<li class="wp-member">
      <div><b>${esc(m.name)}</b> <small>#${esc(m.id)}</small><small>${esc(m.roles.map(label).join(' · ')||l10n("Sans rôle"))}</small></div>
      ${catalog.authority&&m.wpAdmin?adminMember(m,i):`<div>${m.profile?`<b>${esc(name(m.profile))}</b>`:''}
       <span class="accounts-state ${excluded?'is-excluded':m.profile?'':'is-off'}">${esc(Object.hasOwn(source,m.source)?source[m.source]:l10n("À vérifier"))}</span>
      </div>
      ${m.canEdit?`<button type="button" data-member="${i}" class="${excluded?'':'wp-exclude'}">${excluded?l10n("Lever l’exclusion"):l10n("Exclure")}</button>`:
       `<small class="wp-lock">${icon('lock')}${trHtml("Géré dans WordPress")}</small>`}`}
     </li>`
    }).join('')}</ul>`:`<p>${trHtml("Aucun compte trouvé pour cette recherche.")}</p>`}
    <div class="wp-actions"><small>${trHtml("Page")} ${page}</small>
     ${page>1?`<button type="button" data-prev>${trHtml("Précédente")}</button>`:''}
     ${more?`<button type="button" data-next>${trHtml("Suivante")}</button>`:''}
    </div>`
    find('[data-view-roles]')?.addEventListener('click',()=>{
     display('roles')
     find('[data-tab=roles]').focus()
    })
    for(const b of body.querySelectorAll('[data-member]'))b.onclick=()=>{
     const m=members[b.dataset.member]
     b.disabled=true
     run({op:'exception',id:m.id,stamp:m.stamp,exclude:m.source!=='excluded'},preview)
    }
    for(const restore of body.querySelectorAll('[data-restore-roles]'))restore.onclick=()=>{
     const {id,stamp}=members[restore.dataset.restoreRoles]
     reviewAdmin({op:'adminProfile',id,stamp,profile:'inherit'})
    }
    for(const select of body.querySelectorAll('[data-admin-choice]')){
     const m=members[select.dataset.adminChoice],{id,stamp}=m
     const review=select.parentElement.querySelector('[data-admin-review]'),transfer=select.parentElement.querySelector('[data-transfer]')
     select.onchange=()=>{
      review.hidden=select.value===m.adminChoice
      if(transfer)transfer.hidden=!review.hidden
     }
     review.onclick=()=>reviewAdmin({op:'adminProfile',id,stamp,profile:select.value})
     if(transfer)transfer.onclick=()=>reviewAdmin({op:'transfer',id,stamp})
    }
    if(find('[data-prev]'))find('[data-prev]').onclick=()=>{page--;load()}
    if(find('[data-next]'))find('[data-next]').onclick=()=>{page++;load()}
   })
  }
  const filter=()=>{
   search=find('[name=search]').value.trim()
   role=find('[name=role]').value
   page=1
   message('')
   load()
  }
  form.onsubmit=e=>{e.preventDefault();filter()}
  find('[name=role]').onchange=filter
  find('[name=search]').onsearch=filter
  load()
 }
 function preview(result){
  message('')
  const {changes,member,exclude,review}=result
  form.onsubmit=e=>e.preventDefault()
  const unlocking=changes?.some(r=>r.slug==='subscriber'&&r.next==='copro_finance_coproprietaire')
  const confirmUnlock=changes?.length>1?`${l10n("Confirmer les")} ${changes.length} ${l10n("changements")}`:l10n("Confirmer le déblocage")
  const action=unlocking?confirmUnlock:changes?l10n("Appliquer les règles"):exclude?l10n("Confirmer l’exclusion"):l10n("Lever l’exclusion")
  body.innerHTML=`${changes?`<h3>${trHtml("Vérifiez les correspondances")}</h3>
   <ul class="wp-list">${changes.map(r=>`<li class="wp-grid">${roleLabel(r)}<span>${counts(r.count)}</span>
    <div>${esc(name(r.profile))} → <b>${esc(name(r.next))}</b></div></li>`).join('')}</ul>
   ${unlocking?`<div class="wp-intro wp-warning"><b>${trHtml("Les abonnés actuels et futurs pourront lire les publications.")}</b>
    <p>${trHtml("Vérifiez que ces comptes sont bien ceux de copropriétaires et qu’aucune autre extension ne permet de s’inscrire librement.")}</p>
    <p>${trHtml("Si vous rouvrez les inscriptions WordPress, la règle sera suspendue. Il faudra la valider à nouveau après fermeture.")}</p>
   </div>`:''}
   ${unlocking&&changes.length===1?'':`<p>${trHtml("Les règles s’appliquent aux membres actuels et futurs. Deux profils incompatibles bloquent l’accès automatique. Le syndic doit avoir un seul rôle.")}</p>`}
   <p>${trHtml("Les exclusions et les accès individuels restent en place.")}</p>`:
   `<h3>${exclude?l10n("Exclure ce compte du portail ?"):l10n("Lever l’exclusion du portail ?")}</h3>
   <div class="wp-intro"><b>${esc(member.name)} · #${esc(member.id)}</b>
    <p>${esc(member.roles.map(label).join(' · ')||l10n("Sans rôle"))}</p></div>
   <p>${exclude?l10n("L’accès sera révoqué. Avec Connect 1.5.1 ou ultérieur, la fiche personnelle, les partages et les brouillons de relecture de cette personne seront définitivement supprimés. Son compte WordPress reste intact."):
    l10n("Le compte devra se reconnecter. Son accès dépendra de ses droits individuels et des règles en vigueur.")}</p>`}
   <div class="wp-actions"><button type="button" data-back>${trHtml("Retour")}</button>
    <button type="button" class="${exclude?'wp-exclude':'button-confirm'}" data-apply>${action}</button></div>`
  find('[data-back]').onclick=()=>display(tab)
  find('[data-back]').focus()
  find('[data-apply]').onclick=()=>{
   for(const b of form.querySelectorAll('button'))b.disabled=true
   run({op:'apply',review,confirm:true},res=>{
    for(const b of form.querySelectorAll('button'))b.disabled=false
    if(res.applied==='rules'){refresh(l10n("Correspondances enregistrées dans WordPress."));return}
    display(tab,res.applied==='exclude'?l10n("Compte exclu du portail."):l10n("Exclusion levée. Les droits en vigueur s’appliquent."))
   }).finally(()=>{
    if(valid())for(const b of form.querySelectorAll('button:not([data-apply])'))b.disabled=false
   })
  }
 }
 function display(next,text=''){
  ++requestId
  form.removeAttribute('aria-busy')
  tab=next
  form.onsubmit=e=>e.preventDefault()
  for(const button of form.querySelectorAll('[data-tab]'))button.setAttribute('aria-pressed',String(button.dataset.tab===tab))
  message(text)
  if(tab==='roles')roleList()
  else if(tab==='admins'&&catalog.authority)administratorSettings()
  else memberList()
  $('#dialog').scrollTop=0
 }
 for(const button of form.querySelectorAll('[data-tab]'))button.onclick=()=>display(button.dataset.tab)
 find('[data-refresh]').onclick=()=>{
  if(pending.size&&!confirm(l10n("Actualiser et abandonner les changements de rôles en attente ?")))return
  refresh()
 }
 display(initial)
}

export const accountsHandlers={localUsers,prepareAuth,wordpressAccess,wordpressPlugin,wordpressPluginStatus}
