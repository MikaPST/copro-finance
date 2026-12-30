import {t as l10n, trHtml} from './i18n.js'
// 64 caractères. Chaque index reçoit exactement six bits aléatoires.
const alphabet='ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%_-'
const groups=value=>[/\p{Ll}/u,/\p{Lu}/u,/\p{N}/u,/[^\p{L}\p{N}\s]/u].filter(re=>re.test(value)).length
export function randomPassword(){
 let value
 do {
  const bytes=crypto.getRandomValues(new Uint8Array(24))
  value=Array.from(bytes,b=>alphabet[b&63]).join('')
 }while(groups(value)!==4)
 return value
}

// Indication locale. Aucun envoi à un service d’évaluation.
export function passwordRating(value){
 const length=Array.from(value).length
 if(!length)return 0
 const text=value.normalize('NFKD').toLowerCase().replace(/[\p{M}\s]/gu,'')
 if(length<12||new Set(text).size<6||/^(.{1,12})\1+$/u.test(text)||
    /motdepasse|password|azerty|qwerty|123456|abcdef|originefinance|coprofinance|(.)\1{5}/u.test(text))return 1
 const variety=groups(value)
 const words=new Set(value.trim().toLowerCase().split(/\s+/)).size
 if(length>=20&&variety>=3&&new Set(text).size>=10||length>=32&&words>=5)return 4
 if(length>=16&&variety>=2||length>=24&&new Set(text).size>=12)return 3
 return 2
}

export function archivePassword(){
 return `<section class="archive-password" aria-label="${trHtml("Protection de la sauvegarde")}">
  <div class="archive-row"><label for="archive-secret">${trHtml("Mot de passe")}</label>
   <button type="button" class="archive-generate">${trHtml("Générer un mot de passe")}</button></div>
  <input id="archive-secret" name="secret" type="password" minlength="12" maxlength="512" autocomplete="new-password" spellcheck="false" autocapitalize="off" required aria-describedby="archive-hint">
  <div class="archive-row">
   <div class="archive-rating" data-level="0"><span role="status"></span>
    <div aria-hidden="true"><i></i><i></i><i></i><i></i></div></div>
   <div class="actions"><button type="button" class="archive-show" aria-pressed="false">${trHtml("Afficher")}</button>
    <button type="button" class="archive-copy" disabled>${trHtml("Copier")}</button></div>
  </div>
  <label>${trHtml("Confirmer le mot de passe")}<input name="repeated" type="password" minlength="12" maxlength="512" autocomplete="new-password" required></label>
  <div class="archive-message" role="status"></div>
  <small id="archive-hint">${trHtml("12 caractères minimum. Gardez ce mot de passe séparément du fichier. Il sera indispensable pour importer la sauvegarde.")}</small>
 </section>`
}

export function bindPassword(root){
 const field=root.querySelector('[name=secret]'),repeat=root.querySelector('[name=repeated]')
 const copy=root.querySelector('.archive-copy'),show=root.querySelector('.archive-show')
 const rating=root.querySelector('.archive-rating'),message=root.querySelector('.archive-message')
 const mask=hidden=>{
  field.type=hidden?'password':'text'
  show.textContent=hidden?l10n("Afficher"):l10n("Masquer")
  show.setAttribute('aria-pressed',String(!hidden))
 }
 const update=()=>{
  const level=passwordRating(field.value)
  rating.dataset.level=level
  rating.querySelector('span').textContent=(l10n("Robustesse estimée ·")+" ")+[l10n("À saisir"),l10n("Faible"),l10n("Moyenne"),l10n("Bonne"),l10n("Très bonne")][level]
  rating.querySelectorAll('i').forEach((el,i)=>el.classList.toggle('filled',i<level))
  copy.disabled=!field.value
  const mismatch=repeat.value&&repeat.value!==field.value
  message.textContent=mismatch?l10n("Les mots de passe ne correspondent pas."):''
  message.classList.toggle('warn',!!mismatch)
  repeat.setCustomValidity(message.textContent)
 }
 field.oninput=repeat.oninput=update
 show.onclick=()=>mask(field.type==='text')
 root.querySelector('.archive-generate').onclick=()=>{
  if(!globalThis.crypto?.getRandomValues){message.textContent=l10n("Génération indisponible. Saisissez votre mot de passe.");return}
  mask(true)
  field.value=repeat.value=randomPassword()
  update()
  message.textContent=l10n("Mot de passe de 24 caractères généré et confirmé. Pensez à le conserver avant le téléchargement.")
 }
 copy.onclick=async()=>{
  try{
   await navigator.clipboard.writeText(field.value)
   message.textContent=l10n("Mot de passe copié dans le presse-papiers.")
  }catch{
   message.textContent=l10n("Copie indisponible. Utilisez « Afficher » pour le copier manuellement.")
  }
 }
 update()
}
