import {t as l10n, trHtml} from './i18n.js'
import {$,api,esc,icon,modal,state as S} from './ui.js'
import {languageOption,editLanguage} from './language-settings.js'

const initials=name=>name.trim().split(/\s+/).slice(0,2).map(word=>Array.from(word)[0]).join('').toUpperCase()
export function profileButton(user){
 if(user.syndic)return `<button type="button" class="profile-launch" data-act="localProfile">${icon('person')} ${trHtml("Mon profil")}</button>`
 const name=user.name||l10n('Compte n° ')+user.id
 return `<button type="button" class="profile-launch" data-act="localProfile" aria-label="${trHtml("Mon profil")}">
  <span class="profile-initials" aria-hidden="true">${esc(initials(name))}</span>
  <span><b>${esc(name)}</b><span>${trHtml(user.role)}</span><strong>${trHtml("Mon profil")}</strong></span>${icon('arrow')}
 </button>`
}

const password=(name,label,autocomplete='current-password')=>`<div class="profile-secret">
 <label for="profile-${name}">${esc(label)}</label>
 <input id="profile-${name}" type="password" name="${name}" autocomplete="${autocomplete}" required>
 <button type="button" aria-label="${trHtml("Afficher le champ")} ${esc(label)}" aria-pressed="false" data-show="${name}">
  <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12Q12 -4 22 12Q12 28 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="profile-slash" d="M4 4l16 16"/></svg>
 </button></div>`
const current=password('current',l10n("Mot de passe actuel"))
const changeNotice=trHtml("Les autres appareils seront déconnectés et les accès MCP et délégations associés seront révoqués.")
const option=(action,symbol,title,detail)=>`<button type="button" data-profile="${action}">
 <span>${icon(symbol)}</span><span><b>${esc(title)}</b><small>${esc(detail)}</small></span>${icon('arrow')}</button>`

export async function localProfile(){
 const local=S.data.authMode==='local'
 if(!local&&S.data.authMode!=='wordpress_oidc')return
 const dialog=$('#dialog'),actor=S.data.user.id,trigger=document.activeElement,wasOpen=dialog.open
 if(trigger instanceof HTMLButtonElement)trigger.disabled=true
 let profile
 try{profile=local?await api('localProfile'):{...S.data.user,name:S.data.user.name||l10n('Compte n° ')+actor}}
 finally{if(trigger instanceof HTMLButtonElement)trigger.disabled=false}
 if(actor!==S.data.user?.id||dialog.open!==wasOpen)return
 function screen(title,body,save,label){
  modal(title,`<div class="profile-panel">${body}</div>`,save,label)
  const form=dialog.querySelector('form')
  dialog.onclose=()=>{if(!dialog.open&&form.isConnected)dialog.replaceChildren()}
  if(save){
   const back=form.querySelector('footer [data-act=close]')
   back.removeAttribute('data-act')
   back.textContent=l10n("Retour")
   back.onclick=()=>home()
   form.querySelectorAll('[data-show]').forEach(button=>button.onclick=()=>{
    const field=form.elements[button.dataset.show]
    field.type=field.type==='password'?'text':'password'
    button.setAttribute('aria-pressed',String(field.type==='text'))
   })
  }
  dialog.scrollTop=0
  const heading=dialog.querySelector('h2')
  heading.tabIndex=-1
  heading.focus()
 }
 function home(message=''){
  screen(l10n("Mon profil"),`<div class="profile-card">
   <span class="profile-initials" aria-hidden="true">${esc(initials(profile.name))}</span>
   <div><small>${trHtml(local?'Compte local':'Compte WordPress')}</small><h3>${esc(profile.name)}</h3><span>${trHtml(profile.role)}</span></div>
  </div>
  ${message?`<div class="profile-success" role="status">${icon('checked')}${esc(message)}</div>`:''}
  <div class="profile-choices">
   ${local?option('Name','person',l10n("Prénom et nom"),profile.name)
    +option("Email",'mail',l10n("Adresse de connexion"),profile.email)
    +option("Password",'lock',l10n("Mot de passe"),l10n("Changer mon mot de passe")):''}
   ${languageOption()}
  </div>
  <small>${trHtml(local?'Votre rôle est géré par l’administration. Les coordonnées du carnet de contacts restent indépendantes.':'Votre identité et votre mot de passe sont gérés dans WordPress.')}</small>`)
  if(local)for(const button of dialog.querySelectorAll('[data-profile]'))button.onclick=()=>edit(button.dataset.profile)
  const language=dialog.querySelector('[data-profile-language]')
  if(language)language.onclick=()=>editLanguage(screen)
 }
 function edit(mode,email=''){
  const codes=mode==='Confirm'
  const options={
   Name:[l10n("Prénom et nom"),`${!profile.firstName?`<p>${trHtml("Nom actuel ·")} ${esc(profile.name)}</p>`:''}
    <div class="profile-pair">
     <label>${trHtml("Prénom")}<input name="firstName" required maxlength="100" autocomplete="given-name" value="${esc(profile.firstName)}"></label>
     <label>${trHtml("Nom")}<input name="lastName" required maxlength="100" autocomplete="family-name" value="${esc(profile.lastName)}"></label>
    </div><small>${trHtml("Votre nom apparaît dans le portail. Les actions passées conservent le nom utilisé à l’époque.")}</small>`,l10n("Nom enregistré.")],
   Email:[l10n("Adresse de connexion"),`<small>${trHtml("Adresse actuelle ·")} ${esc(profile.email)}</small>
    <label>${trHtml("Nouvelle adresse e-mail")}<input name="email" type="email" required autocomplete="off" maxlength="254"></label>
    <label>${trHtml("Confirmez votre nouvelle adresse")}<input name="repeated" type="email" required autocomplete="off" maxlength="254"></label>
    ${current}
    ${profile.confirmEmail?`<p>${trHtml("Vous recevrez un code à chaque adresse. Les deux sont nécessaires pour confirmer le changement.")}</p>`:''}
    <small>${changeNotice}</small>`,l10n("Adresse de connexion modifiée.")],
   Confirm:[l10n("Vérifier mes adresses"),`<p>${trHtml("Saisissez les deux codes reçus par e-mail. Ils sont valables 10 minutes.")}</p>
    <label>${trHtml("Adresse actuelle ·")} ${esc(profile.email)}<input name="oldCode" required inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="off"></label>
    <label>${trHtml("Nouvelle adresse ·")} ${esc(email)}<input name="newCode" required inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="off"></label>
    <small>${changeNotice}</small>`,l10n("Adresse de connexion vérifiée et modifiée.")],
   Password:[l10n("Changer mon mot de passe"),`${current}${password('password',l10n("Nouveau mot de passe"),'new-password')}
     <small>${trHtml("De 15 à 128 caractères.")}</small>${password('repeated',l10n("Confirmez le mot de passe"),'new-password')}
     <small>${changeNotice}</small>`,l10n("Mot de passe modifié.")]
  }
  const [title,body,message]=options[mode]
  screen(title,body,async(values,form)=>{
   if(mode==='Password'&&values.password!==values.repeated)throw Error(l10n("Les mots de passe ne correspondent pas."))
   if(mode==='Email'&&values.email.trim().toLowerCase()!==values.repeated.trim().toLowerCase())throw Error(l10n("Les adresses ne correspondent pas."))
   if(codes)values.email=email
   const back=form.querySelector('footer button')
   back.disabled=true
   let result
   try{result=await api('localProfile'+mode,{rev:profile.rev,...values})}
   finally{
    back.disabled=false
    for(const input of form.querySelectorAll('.profile-secret input,[inputmode=numeric]'))input.value=''
   }
   if(result.pending){
    if(form.isConnected&&dialog.open)edit("Confirm",values.email.trim())
    return false
   }
   if(actor!==S.data.user?.id)return false
   profile=result
   S.data.user.name=result.name
   S.data.nonce=result.nonce
   S.data.logoutNonce=result.logoutNonce
   const launch=$('.profile-launch')
   if(launch)launch.outerHTML=profileButton(S.data.user)
   const logout=$('.local-signout [name=nonce]')
   if(logout)logout.value=result.logoutNonce
   if(form.isConnected&&dialog.open)home(message)
   return false
  },codes?l10n("Confirmer"):mode==='Email'&&profile.confirmEmail?l10n("Recevoir les codes"):l10n("Enregistrer"))
 }
 home()
}
