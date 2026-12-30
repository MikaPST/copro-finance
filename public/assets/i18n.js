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
// Les clés du protocole et les noms des fichiers réimportables ne dépendent pas de la langue.
export function exportFileName(format,year,editor,prefix,suggested=''){
 const report={tasksPdf:'pdf',tasksXlsx:'xlsx',tasksCsv:'csv'}[format]
 if(report)return `${t('bilan-actions')}-${year}.${report}`
 if(format==='annual'||format==='annualPublic'){
  if(/^[a-z0-9-]+\.pdf$/i.test(suggested)&&suggested.endsWith('-'+year+'.pdf'))return suggested
  const title=editor&&format==='annual'?t('bilan-interne'):t('bilan-publie')
  return `${title}-${year}.pdf`
 }
 const pdf={summary:t('summary'),report:t('report'),minutes:locale==='fr-FR'?'minutes':t('compte-rendu')}[format]
 return pdf?`${prefix}-${year}-${pdf}.pdf`:`${prefix}-${year}-${format}.${format}`
}

// Les valeurs sont du texte brut. Échapper le résultat à l’insertion dans le HTML.
export const formatText=(text,values)=>t(text).replace(/\{(\w+)\}/g,(token,key)=>Object.hasOwn(values,key)?String(values[key]):token)
