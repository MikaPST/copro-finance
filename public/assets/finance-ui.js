import {unitLabel} from './i18n.js'
import {t as l10n, trHtml} from './i18n.js'
import {state as S,button,canEdit,esc,icon,date} from './ui.js'

export const normalize=value=>String(value??'').normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase('fr').trim()
export const alphabet=new Intl.Collator('fr',{numeric:true,sensitivity:'base'})
export const quantity=(n,unit)=>n+' '+unitLabel(n,unit)
export const shortName=name=>name.replace(/^\d+\s*·\s*/,'').replace(/^Énergie de chauffage et ECS$/,'Chauffage et eau chaude')
export const numberOf=name=>name.match(/^(\d+)\s*·/)?.[1]||''
export const workAccounts={'67100000':'Honoraires sur travaux','67100100':'Travaux'}
export const workCode=label=>String(label??'').trim().match(/^(671\d{5})(?=\s|·|$)/)?.[1]||''
const symbols={
 '601':['blue','M12 2C10 6 5 10 5 14a7 7 0 0 0 14 0c0-4-5-8-7-12ZM8 14a4 4 0 0 0 3 4'],
 '602':['gold','M14 2 4 14h7l-1 8 10-13h-7z'],
 '603':['ember','M12 2c1 6-7 8-7 13a7 7 0 1 0 14 0c0-3-1-5-3-7l-1 3c0-4-1-7-3-9ZM12 13c-1 2-3 3-3 5a3 3 0 0 0 6 0c0-2-2-3-3-5Z'],
 '604':['blue','M3 7l9-4 9 4v10l-9 4-9-4ZM3 7l9 4 9-4M12 11v10M8 5l9 4'],
 '611':['mint','M9 4c0 5-2 8-7 8 5 0 7 2 7 8 0-6 2-8 7-8-5 0-7-3-7-8ZM18 2v6m-3-3h6m-3 10v6m-3-3h6'],
 '613':['blue','M6 3H3c0 10 8 18 18 18v-6l-5-2-2 2c-2-1-4-3-5-5l2-2-2-5Z'],
 '614':['purple','contract'],'615':['gold','M20 6l-4 4-2-2 4-4a6 6 0 0 0-8 7l-7 7 3 3 7-7a6 6 0 0 0 7-8Z'],
 '616':['mint','M12 2 4 5v6c0 5 4 8 8 11 4-3 8-6 8-11V5ZM8 11l3 3 5-5'],
 '6211':['blue','work'],'6212':['purple','contract'],'6213':['mint','M3 5h18v14H3ZM3 5l9 8 9-8'],
 '6222':['gold','assembly'],'627':['blue','assembly']
}
export function categoryIcon(name){
 const [style,d]=symbols[numberOf(name)]||['mint','budget']
 const glyph=d.startsWith('M')?`<svg aria-hidden="true" viewBox="0 0 24 24"><path d="${d}"/></svg>`:icon(d)
 return `<span class="fin-icon fin-${style}">${glyph}</span>`
}
export function tools(kind){
 if(!canEdit())return ''
 if(kind==='expense')return `<div class="exp-entry"><div class="fin-tools">
  ${button('import:expense',S.data.user.admin?l10n("Importer"):l10n("Déposer une facture"),'document','button-confirm')}
  ${button('form:expense',l10n("Saisir manuellement"),'add','button-warm')}</div>
  <small>${trHtml("Vous pouvez aussi glisser vos factures PDF, JPG ou PNG sur cette page.")}</small></div>`
 return `<div class="fin-tools">${S.data.user.admin?button('import:'+kind,l10n("Importer"),'','button-warm'):''}
 ${button('form:'+kind,l10n("Ajouter un budget"),'add','button-confirm')}</div>`
}
export function audit(row){
 if(!S.data.user.edit)return ''
 const status=row.data.share?l10n("Partage autorisé"):l10n("Interne")
 return `<small>${status}${row.changed?` ${l10n("· Compte n°")} ${esc(row.author)} · ${date(row.changed)} ${l10n("· rév.")} ${esc(row.rev)}`:''}</small>`
}
export function searchBox(where,label,value){
 return `<div class="fin-search"><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
 <input type="search" data-find="${where}" autocomplete="off" placeholder="${label}" aria-label="${label}" value="${esc(value)}"></div>`
}
export function metric(title,value,hint,glyph,style=''){
 return `<div class="fin-metric ${style}"><div class="fin-title">${icon(glyph)}${title}</div>
 ${value==null?`<strong class="fin-na">${trHtml("Données non disponibles")}</strong>`:`<strong>${value}</strong>`}
 <div class="fin-note">${hint}</div></div>`
}
