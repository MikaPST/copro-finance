// Appliquer le thème choisi avant le premier affichage, y compris pour WordPress.
if(new URLSearchParams(location.search).get('action')==='oidcCallback')history.replaceState(null,'','/')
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
})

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
