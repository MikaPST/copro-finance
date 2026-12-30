import {t as l10n, trHtml} from './i18n.js'
import {state as S,api,field,modal} from './ui.js'
import {assembly} from './assembly.js'
import {patrimoine} from './patrimoine.js'
import {compare} from './compare.js'
export function initPortfolio(){
 Object.assign(S.screens,{compare,work:patrimoine,contract:patrimoine,saving:patrimoine,assembly})
 S.handlers.metadata=()=>{
  const e=S.data.view.exercise
  modal((l10n("Exercice")+" ")+e.id,field('title',l10n("Libellé"),e.title,'text',true)+field('start',l10n("Début"),e.start,'date',true)+field('end',l10n("Fin"),e.end,'date',true)+field('scope',l10n("Périmètre comparable"),e.scope)+field('actual_status',l10n("Nature du réalisé"),e.actual_status,['À vérifier',"Partiel",'Approuvé'])+`<p>${trHtml("Réserver « Approuvé » aux comptes justifiés par une décision. Toute modification des dépenses annule ce marquage.")}</p>`,async p=>{await api('metadata',{...p,rev:e.rev});await S.load()})
 }
}
