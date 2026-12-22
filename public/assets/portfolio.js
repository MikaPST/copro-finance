import {state as S,api,field,modal} from './ui.js'
import {assembly} from './assembly.js'
import {patrimoine} from './patrimoine.js'
import {compare} from './compare.js'
export function initPortfolio(){
 Object.assign(S.screens,{compare,work:patrimoine,contract:patrimoine,saving:patrimoine,assembly})
 S.handlers.metadata=()=>{
  const e=S.data.view.exercise
  modal('Exercice '+e.id,field('title','Libellé',e.title,'text',true)+field('start','Début',e.start,'date',true)+field('end','Fin',e.end,'date',true)+field('scope','Périmètre comparable',e.scope)+field('actual_status','Nature du réalisé',e.actual_status,['À vérifier','Partiel','Approuvé'])+'<p>Réserver « Approuvé » aux comptes justifiés par une décision. Toute modification des dépenses annule ce marquage.</p>',async p=>{await api('metadata',{...p,rev:e.rev});await S.load()})
 }
}
