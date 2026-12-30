// Le dictionnaire est livré avec la page. Aucun envoi vers un service de traduction.
;(()=>{
 const data=JSON.parse(document.getElementById('portal-languages').textContent)
 const names=Object.freeze(data.names)
 let current=data.code
 function use(code){
  if(!Object.hasOwn(names,code))return
  current=code
  document.documentElement.lang=code
 }
 function t(text,code=current){
  const dict=data.dict[code]
  return dict && typeof text==='string' && Object.hasOwn(dict,text)?dict[text]:text
 }
 globalThis.CoproI18n=Object.freeze({code:()=>current,names,t,use})
})()
