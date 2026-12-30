// Chargé avant les styles de la connexion, de l’installation et des deux espaces privés.
;(()=>{
 const key='copro-finance-theme',system=matchMedia('(prefers-color-scheme: dark)')
 const root=document.documentElement
 const valid=mode=>mode==='dark'||mode==='light'
 let chosen=null
 try{
  const saved=localStorage.getItem(key)??localStorage.getItem('origine-theme')
  if(valid(saved))chosen=saved
  else if(saved===null){
   chosen=['copro-finance-syndic-theme','origine-syndic-theme','copro-finance-login-theme']
    .map(name=>localStorage.getItem(name)).find(valid)
  }
  if(chosen)localStorage.setItem(key,chosen)
 }catch{ /* Le thème reste utilisable quand le stockage est bloqué. */ }
 function apply(){
  const dark=chosen?chosen==='dark':system.matches
  root.dataset.theme=dark?'dark':'light'
  for(const button of document.querySelectorAll('.login-theme,.install-theme,#theme-switch,#syndic-theme')){
   button.hidden=false
   const label=dark?'Passer au thème clair':'Passer au thème sombre'
   button.title=globalThis.CoproI18n?.t(label)??label
   if(button.id==='syndic-theme')button.setAttribute('aria-pressed',String(dark))
   else button.setAttribute('aria-label',button.title)
   button.onclick=()=>{
    chosen=dark?'light':'dark'
    try{localStorage.setItem(key,chosen)}catch{}
    apply()
   }
  }
 }
 apply()
 document.addEventListener('DOMContentLoaded',apply,{once:true})
 window.addEventListener('copro:locale',apply)
 system.addEventListener('change',apply)
 window.addEventListener('storage',event=>{
  if(event.key===key||event.key===null){
   chosen=valid(event.newValue)?event.newValue:null
   apply()
  }
 })
})()
