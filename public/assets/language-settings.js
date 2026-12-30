import {api,esc,icon,state as S} from './ui.js'
import {t} from './i18n.js'

// Les noms restent reconnaissables même si la langue active est inconnue du lecteur.
const names=globalThis.CoproI18n?.names??{fr:'Français'}
const globe='<svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg>'
const options=current=>Object.entries(names).map(([code,name])=>
 `<option lang="${esc(code)}" value="${esc(code)}"${code===current?' selected':''}>${esc(name)}</option>`).join('')
const follow=site=>t('Suivre la langue du portail')+' · '+names[site]
const unavailable=()=>`<p role="alert" class="warn">${esc(t('Les réglages de langue sont indisponibles. Vérifiez le stockage privé.'))}</p>`

async function save(action,locale){
 if(S.locked)throw Error(t('Terminez les enregistrements avant de changer de langue.'))
 await api(action,{locale})
 // Le serveur fournit aussi les libellés de la page, le titre et la langue HTML.
 location.reload()
}

export function languageOption(){
 const language=S.data.language
 if(!language)return ''
 if(language.unavailable)return unavailable()
 const detail=language.personal?names[language.personal]:follow(language.site)
 return `<button type="button" data-profile-language><span>${globe}</span>
  <span><b>${esc(t('Langue d’affichage'))}</b><small>${esc(detail)}</small></span>${icon('arrow')}</button>`
}

export function editLanguage(screen){
 const {site,personal}=S.data.language
 screen(t('Langue d’affichage'),`<label class="language-field">${esc(t('Ma langue'))}
  <select name="locale" aria-describedby="language-help">
   <option value=""${personal===null?' selected':''}>${esc(follow(site))}</option>${options(personal)}
  </select></label>
  <p id="language-help" class="language-note">${esc(t('Ce choix suit votre compte sur tous vos appareils. La page se rechargera.'))}</p>`,
  ({locale})=>save('userLanguage',locale||null),t('Enregistrer'))
}

export function languageCard(){
 const language=S.data.language
 if(!language)return ''
 const {site,canChange,needsProof}=language
 const help=t('Cette langue s’applique aux visiteurs et aux membres sans préférence personnelle.')
 const active=`<span class="language-current" lang="${esc(site)}">${esc(names[site])}</span>`
 const locked=needsProof?`<p>${esc(t('Le titulaire n’est pas encore vérifié. Confirmez votre numéro de compte depuis le terminal du serveur.'))}
  <code dir="ltr">php bin/owner.php language ${esc(S.data.user.id)}</code></p>`:
  `<p>${esc(t('Seul l’administrateur principal peut changer la langue du portail.'))}</p>`
 return `<article class="language-card"><div class="admin-flex">
  <span class="admin-icon">${globe}</span><div><h2>${esc(t('Langue du portail'))}</h2><p>${esc(help)}</p></div>
  ${!canChange&&!language.unavailable?active:''}
 </div>
 ${language.unavailable?unavailable():canChange?`<form data-site-language>
  <label class="language-field">${esc(t('Langue par défaut'))}
   <select name="locale">${options(site)}</select>
  </label>
  <button type="submit" class="primary" disabled>${esc(t('Enregistrer et recharger'))}</button>
  <p role="alert" class="warn"></p>
 </form>`:`<div class="admin-line">${icon('lock')}${locked}</div>`}</article>`
}

export function setupLanguage(root){
 const form=root.querySelector('[data-site-language]')
 if(!form)return
 const select=form.elements.locale,submit=form.querySelector('button')
 const warning=form.querySelector('[role=alert]')
 select.onchange=()=>{
  warning.textContent=''
  submit.disabled=select.value===S.data.language.site
 }
 form.onsubmit=async event=>{
  event.preventDefault()
  if(submit.disabled)return
  submit.disabled=select.disabled=true
  warning.textContent=''
  try{await save('siteLanguage',select.value)}
  catch(error){
   warning.textContent=error.message
   submit.disabled=select.disabled=false
  }
 }
}
