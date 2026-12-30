import {t as l10n, formatText} from './i18n.js'
import {date,esc,icon} from './ui.js'
import {normalize} from './finance-ui.js'
import {detect,isoDate} from './document-analysis.js'
import {readLedger} from './syndic-tables.js'

const headings=/^(?:exercice|(?:projet de |comparatif )?budget(?:aire)?|(?:etat|releve|detail) (?:general )?des depenses|grand livre|periode|du)\b/
const stamp=String.raw`(?:\d{4}-\d\d-\d\d|\d{1,2}(?:er)?[ ./-]+(?:[a-z]+|\d{1,2})[ ./-]+\d{4})`
const range=new RegExp(`\\b(${stamp})\\s+(?:au|a|-)\\s+(${stamp})\\b`,'g')
const within=(day,ex)=>!!(ex.start&&ex.end&&day>=ex.start&&day<=ex.end)
const span=(start,end)=>date(start)+' au '+date(end)
const unique=candidates=>candidates.length===1?candidates[0].id:null

// Les dates de tirage, d’assemblée et d’échéance ne désignent pas l’exercice d’un tableau.
// Ne jamais se fonder sur le seul nom du fichier ni sur une année civile isolée.
export function printedPeriods(lines){
 const periods=new Map()
 for(const line of lines){
  if(!headings.test(line))continue
  for(const [,s,e] of line.matchAll(range)){
   const start=isoDate(s),end=isoDate(e)
   if(start&&end&&start<end)periods.set(start+end,{start,end,id:start.slice(0,4)+'-'+end.slice(0,4)})
  }
  for(const [,s,e] of line.matchAll(/\b((?:19|20|21)\d{2})\s*[-–/]\s*((?:19|20|21)\d{2})\b/g)){
   if(+e>=+s&&+e-+s<=2)periods.set(s+'-'+e,{id:s+'-'+e})
  }
 }
 const all=[...periods.values()]
 return all.filter(p=>p.start||!all.some(q=>q.start&&q.id===p.id))
}

function columns(pdf,analysis,ex,years){
 // Réutiliser le lecteur comptable avec les dates de chaque exercice accessible.
 // Il ignore les colonnes de rappel et contrôle les totaux de la colonne retenue.
 const choices=[]
 for(const y of years){
  const read=y.id===ex.id?analysis:readLedger(pdf.positions,y,[])
  if(read?.type==='budget'&&!read.blocked)choices.push({id:y.id,version:read.version})
 }
 const selected=choices.find(y=>y.id===ex.id)
 if(selected)return {title:l10n('Plusieurs exercices dans le tableau'),detail:formatText('Seule la colonne « {version} » de {year} est proposée. Les autres périodes restent inchangées.',{version:l10n(selected.version),year:ex.id})}
 const targets=choices.map(y=>y.id+' ('+y.version+')').join(' et ')
 return {blocked:true,title:l10n('Plusieurs exercices dans le tableau'),target:unique(choices),
  detail:targets?formatText('Colonnes disponibles pour {years}.',{years:targets}):l10n('Aucune colonne vérifiée ne correspond à cet exercice.')}
}

export function intakePeriod(pdf,a,ex,years){
 if(a.collection||a.confidential||pdf.bundle)return null
 const first=pdf.positions?.[0]||[]
 if(!pdf.selection&&first.some(c=>/^regul bud$/i.test(c.s))&&first.some(c=>/^budget$/i.test(c.s)))return columns(pdf,a,ex,years)
 const text=pdf.cover||pdf.pages[0]||''
 const lines=normalize(text).split(/\r?\n/).map(s=>s.trim().replace(/\s+/g,' '))
 const type=a.workComparison?'budget':a.type==='document'?detect(text):a.type
 const invoice=type==='expense'
 const statement=type==='statement'
 if(!invoice&&!statement&&type!=='budget'&&!lines.some(s=>/^comparatif budgetaire\b/.test(s)))return null
 const periods=invoice?[]:printedPeriods(lines)
 if(periods.length>1)return {blocked:true,title:l10n('Plusieurs périodes à distinguer'),
  detail:l10n('Impossible de choisir une seule période. Vérifiez le tableau ou séparez les exercices.')}
 const period=periods[0]
 if(period){
  const matches=y=>period.start?(y.start===period.start&&y.end===period.end):y.id===period.id
  if(!matches(ex)){
   const target=unique(years.filter(matches))
   return {blocked:true,target,title:period.start?l10n('Période du PDF')+' · '+span(period.start,period.end):l10n('Exercice du PDF')+' · '+period.id,
    detail:target?formatText('Ce tableau concerne {year}.',{year:target}):l10n('Aucun exercice accessible ne correspond exactement à cette période.')}
  }
 }
 const days=(invoice||statement)?(a.drafts[type]||[]).map(d=>d.date).filter(Boolean):[]
 if(days.some(day=>!within(day,ex))){
  const target=unique(years.filter(y=>days.every(day=>within(day,y))))
  return {blocked:true,target,title:invoice?formatText('Facture ou avoir du {date}',{date:date(days[0])}):l10n('Écritures hors exercice'),
   detail:target?formatText('Les dates correspondent à {year}.',{year:target}):l10n('Aucun exercice accessible ne couvre toutes les dates. Vérifiez les pièces et les périodes.')}
 }
 if(invoice&&a.type==='expense'&&days.length)return {title:l10n('Date de la pièce')+' · '+date(days[0]),detail:formatText('Dans l’exercice {year}.',{year:ex.id})}
 if(period)return {title:l10n('Période vérifiée')+' · '+period.id,detail:period.start?span(period.start,period.end):''}
 return null
}

export function canRedirect(ctx,item,years){
 return !ctx.recovering&&!ctx.proofTarget&&ctx.files.length===1&&!item.existing&&!item.copy&&!item.risks?.length&&
  item.period?.blocked&&item.period.target!==ctx.year&&years.some(y=>y.id===item.period.target&&y.state==='Brouillon')
}

export function periodPanel(ctx,item,years){
 const p=item.period
 if(!p||ctx.proofTarget||item.risks?.length)return ''
 const target=years.find(y=>y.id===p.target)
 const redirect=canRedirect(ctx,item,years)
 const advice=redirect?l10n('Le PDF sera relu dans ce brouillon. Rien ne sera enregistré avant validation.'):
  target?.state==='Archivé'?l10n('L’exercice correspondant est archivé.'):
  target?l10n('Écartez ce PDF et relisez-le dans le bon exercice.'):l10n('Vérifiez les dates dans Exercices ou écartez ce PDF.')
 return `<div class="intake-period${p.blocked?' is-outside':''}" data-period-check>
  <div>${icon('year')}<b>${esc(p.title)}</b>${p.detail?' <span>'+esc(p.detail)+'</span>':''}</div>
  ${p.blocked?`<span>${esc(formatText('Aucune écriture possible dans {year}.',{year:ctx.year}))} ${esc(advice)}</span>`:''}
  ${redirect?`<button type="button" data-intake="redirect">${esc(formatText('Relire dans {year}',{year:p.target}))} ${icon('arrow')}</button>`:''}
 </div>`
}
