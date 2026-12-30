import {t as l10n} from './i18n.js'
import {normalize} from './finance-ui.js'
import {amountInCents} from './expense-form.js'
import {isoDate} from './document-analysis.js'

// Repères pour la relecture seulement. Ne jamais produire de fiche, de preuve
// de vote ou de total comptable à partir d'un commentaire sur les comptes.
const frenchDate=String.raw`\b\d{1,2}(?:er)?[ ./-]+(?:[a-z]+|\d{1,2})[ ./-]+\d{4}\b`
const euros=String.raw`([+-]?(?:\d{1,3}(?: \d{3})+|\d{1,10})(?:[,.]\d{2})?)\s*(?:€|eur(?:os?)?\b)`
const section=new RegExp(String.raw`\bexercice\s*(?:du |:\s*)?(${frenchDate})\s+au\s+(${frenchDate})`,'g')
const spent=new RegExp(String.raw`\b(?:montant des )?depenses(?: de fonctionnement| courantes)?(?: au (${frenchDate}))?\s*(?:s['’ ]eleve(?:nt)? a|est de|sont de|:)\s*${euros}`,'g')
const planned=new RegExp(String.raw`\bbudget(?: previsionnel| vote)?\s*(?:avait ete fixe a|a ete fixe a|etait de|s['’ ]eleve a|est de|:)\s*${euros}`,'g')
const overrun=new RegExp(String.raw`\bdepassement(?: budgetaire)? de\s*${euros}`,'g')

export function councilFigures(pages,ex){
 const result=[],other=[]
 for(const [index,text] of pages.entries()){
  // Le « er » en exposant est parfois séparé du 1 ou lu « °’ » par l'OCR.
  const body=normalize(text).replace(/\s+/g,' ').replace(/\b1(?: er| ?[°º]['’]?)(?= [a-z]+ \d{4}\b)/g,'1er')
  const periods=[...body.matchAll(section)]
  for(const [i,m] of periods.entries()){
   const page=index+1
   if(isoDate(m[1])!==ex.start||isoDate(m[2])!==ex.end){other.push(page);continue}
   // Ne pas rattacher la comparaison avec N-1 ni extrapoler sur la page suivante.
   const part=body.slice(m.index+m[0].length,periods[i+1]?.index).split(/\b(?:exercice (?:suivant|precedent|du|\d{4})|projet de budget|budget (?:de |pour )?l['’]exercice)\b/)[0]
   const actuals=[...part.matchAll(spent)].filter(hit=>!hit[1]||isoDate(hit[1])===ex.end)
   const plans=[...part.matchAll(planned)],overruns=[...part.matchAll(overrun)]
   const expense=actuals.length===1?amountInCents(actuals[0][2]):null
   const budget=plans.length===1?amountInCents(plans[0][1]):null
   const delta=expense!=null&&budget!=null?expense-budget:null
   const conflict=actuals.length>1||plans.length>1||overruns.length>1||
    (delta!=null&&overruns.length===1&&amountInCents(overruns[0][1])!==delta)
   if(expense!=null||budget!=null||conflict)result.push({page,expense,budget,delta,conflict})
  }
 }
 if(result.length===1&&!result[0].conflict)return result[0]
 if(result.length)return {page:result[0].page,warning:l10n("Plusieurs chiffres ou un écart incohérent. Vérifiez le rapport.")}
 if(other.length)return {page:other[0],warning:l10n("Vérifiez la période du rapport. Aucun chiffre retenu pour cet exercice.")}
 return null
}
