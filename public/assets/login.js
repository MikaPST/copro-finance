// Le fragment du courriel ne doit pas survivre à l'ouverture du formulaire.
const loginAction=new URLSearchParams(location.search).get('action')
if(loginAction==='redeem'){
 const link=/^#(activation|recuperation)=([a-f0-9]{64})$/.exec(location.hash)
 history.replaceState(null,'',location.pathname+location.search)
 document.addEventListener('DOMContentLoaded',()=>redeem(link?.[1],link?.[2]),{once:true})
 // Si un autre lien est ouvert dans ce même onglet, ne pas réutiliser le premier.
 window.addEventListener('hashchange',()=>location.reload())
}
const newPassword=loginAction==='login'&&location.hash==='#nouveau-mot-de-passe'
if(loginAction==='oidcCallback'||newPassword)history.replaceState(null,'','/')
// Appliquer le thème choisi avant le premier affichage, y compris pour WordPress.
const themeKey='copro-finance-login-theme'
const root=document.documentElement
try{if(localStorage.getItem(themeKey)==='dark')root.dataset.theme='dark'}catch{}
document.addEventListener('DOMContentLoaded',()=>{
 const redirect=document.getElementById('repair-continue')
 if(redirect){location.replace(redirect.href);return}
 const themeButton=document.querySelector('.login-theme')
 const label=()=>{
  themeButton.title=root.dataset.theme==='dark'?'Passer au thème clair':'Passer au thème sombre'
  themeButton.setAttribute('aria-label',themeButton.title)
 }
 label()
 themeButton.hidden=false
 themeButton.onclick=()=>{
  root.dataset.theme=root.dataset.theme==='dark'?'light':'dark'
  label()
  try{localStorage.setItem(themeKey,root.dataset.theme)}catch{}
 }
 const form=document.querySelector('#login-form')
 if(form)passwordControls(form)
 const intro=document.getElementById('login-intro')
 if(newPassword&&intro){
  intro.setAttribute('role','status')
  intro.textContent='Connectez-vous avec votre nouveau mot de passe.'
 }
})

function redeem(purpose,token){
 const intro=document.getElementById('redeem-intro')
 if(!intro)return // Une session est déjà ouverte.
 const form=document.getElementById('login-form')
 const submit=form.querySelector('[type=submit]')
 const error=document.getElementById('redeem-error')
 const reopen='Rouvrez le lien de votre e-mail pour choisir votre mot de passe.'
 const stop=message=>{
  token=''
  form.reset()
  form.hidden=intro.hidden=true
  error.textContent=message
  error.hidden=false
 }
 if(!token){stop(reopen);return}
 if(purpose==='activation'){
  document.querySelector('.login-content h1').textContent='Bienvenue'
  intro.textContent='Choisissez un mot de passe pour activer votre compte.'
  submit.querySelector('span').textContent='Activer mon compte'
 }
 form.hidden=intro.hidden=false
 window.addEventListener('pagehide',()=>stop(reopen),{once:true})
 form.addEventListener('submit',async event=>{
  event.preventDefault()
  if(!token||submit.disabled)return
  submit.disabled=true
  error.hidden=true
  const body=new URLSearchParams(new FormData(form))
  body.set('token',token)
  try{
   const response=await fetch(form.action,{method:'POST',body,mode:'same-origin',redirect:'error'})
   if(response.status===204){
    token=''
    form.reset()
    location.replace('/?action=login#nouveau-mot-de-passe')
    return
   }
   const {error:message}=await response.json()
   if(response.status===410){
    const help=purpose==='activation'
     ?'Demandez une nouvelle invitation à votre administrateur.'
     :'Demandez un nouveau lien depuis « Mot de passe oublié ? ».'
    stop((message||'Ce lien est indisponible.')+' '+help)
    return
   }
   if(response.status===403||response.status===409){
    stop(message||reopen)
    return
   }
   error.textContent=message||'Vérifiez votre mot de passe, puis réessayez.'
  }catch{
   error.textContent='Réponse du portail indisponible. Vérifiez votre connexion, puis réessayez.'
  }
  error.hidden=false
  submit.disabled=false
 })
}

function passwordControls(form){
for(const button of form.querySelectorAll('.login-eye')){
 const field=document.getElementById(button.getAttribute('aria-controls'))
 const label=button.getAttribute('aria-label')
 button.hidden=false
 button.addEventListener('click',()=>{
  const reveal=field.type==='password'
  field.type=reveal?'text':'password'
  button.setAttribute('aria-label',reveal?label.replace('Afficher','Masquer'):label)
 })
}

const {password,repeated}=form.elements
if(repeated){
 const validate=()=>repeated.setCustomValidity(repeated.value&&repeated.value!==password.value
  ?'Les deux mots de passe ne correspondent pas.':'')
 for(const field of [password,repeated])field.addEventListener('input',validate)
}
}
