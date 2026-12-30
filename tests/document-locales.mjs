import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {maskPixels} from '../public/assets/collective-pdf.js'
import {intakePeriod,periodPanel} from '../public/assets/intake-period.js'
import {formatText} from '../public/assets/i18n.js'

// Le document et ses valeurs restent en français. Seules les indications changent.
const catalogue={}
for(const name of ['portal','technical','documents']){
 const messages=JSON.parse(readFileSync(new URL('../app/Locales/'+name+'.json',import.meta.url)))
 Object.assign(catalogue,messages)
}
const exercise={id:'2040-2041',start:'2040-10-01',end:'2041-09-30'}
const pdf={pages:['Relevé de dépenses']}
const statement={type:'statement',drafts:{statement:[{date:'2041-11-29',supplier:'Budget initial',amount:'1193,78'}]}}
const before=JSON.stringify(statement)
const expected=['Écritures hors exercice','Entries outside the financial year','Registrazioni fuori esercizio',
 'Asientos fuera del ejercicio','Buchungen außerhalb des Geschäftsjahres','Lançamentos fora do exercício']
for(const [index,code] of ['fr','en','it','es','de','pt'].entries()){
 const t=key=>catalogue[key]?.[index-1]??key
 globalThis.CoproI18n={code:()=>code,t}
 const period=intakePeriod(pdf,statement,exercise,[exercise])
 assert.equal(period.blocked,true)
 assert.equal(period.title,expected[index])
 const html=periodPanel({year:exercise.id,files:[]},{period},[exercise])
 assert(html.includes('2040-2041')&&html.includes(expected[index]))
 assert(!html.includes('{year}'))
 assert.equal(JSON.stringify(statement),before)
 const label=formatText('Seule la colonne « {version} » de {year} est proposée. Les autres périodes restent inchangées.',
  {version:'$& {year}',year:exercise.id})
 assert(label.includes('$& {year}')&&label.includes('2040-2041'))
 const error='Impossible de masquer cette page. Réessayez.'
 assert.throws(()=>maskPixels({width:0,height:0,getContext:()=>null},[]),{message:t(error)})
 if(index>0)assert.notEqual(t(error),error)
}
delete globalThis.CoproI18n
console.log('Documents · six langues, paramètres, masquage et refus hors exercice vérifiés')
