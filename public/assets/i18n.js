// Les modules de calcul sont aussi exécutés sans navigateur lors de la recette.
export const t=(text,code)=>globalThis.CoproI18n?.t(text,code)??text
export const locale=({en:'en-GB',it:'it-IT',es:'es-ES',de:'de-DE',pt:'pt-PT'})[globalThis.CoproI18n?.code()]??'fr-FR'
const plurals=new Intl.PluralRules(locale)
export function unitLabel(count,unit){
 const plural={'poste financé':'postes financés','poste comparé':'postes comparés'}[unit]??(unit.endsWith('s')?unit:unit+'s')
 const key=plurals.select(count)==='one'?unit:plural
 const label=t(key)
 return label===key && key!==unit && t(unit)!==unit?t(unit)+'s':label
}
export const trHtml=text=>String(t(text)).replace(/[<>"'&]/g,c=>({'<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;','&':'&amp;'}[c]))
