// Les préférences sont migrées seulement pour le compte et l’écran qui les lisent.
export function preferenceKey(storage,name){
 const key='copro-finance-'+name
 const previous='origine-'+name
 try{
  const value=storage.getItem(previous)
  if(value!==null){
   if(storage.getItem(key)===null)storage.setItem(key,value)
   storage.removeItem(previous)
  }
 }catch{ /* Une préférence ne doit pas bloquer l’écran. */ }
 return key
}
