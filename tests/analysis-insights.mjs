import assert from 'node:assert/strict'
import {insights,insightsPanel} from '../public/assets/analysis-insights.js'

const row=(category,budget,actual)=>({category,values:[budget,actual,null,null,budget],delta:actual==null?null:actual-budget})
const ref={document:'doc',file:'current',page:3}
const expense={category:'602 · Électricité',amount:9800,type:'Facture',references:[ref,ref,{...ref,file:'old',page:5}]}
const view={
 exercise:{id:'2040-2041'},initial:{items:[]},fields:{},
 totals:{budgets:[8000,10100,null,null,8000],referenceIndex:4,aliases:{4:0},
  byCategory:[row('Honoraires',0,300),row(expense.category,8000,9800)]},
 records:{
  document:[{id:'doc',data:{title:'Interne',file:'current'}}],
  budget:[{data:{category:expense.category,version:'Initial',amount:8000,references:[{...ref,page:1}]}}],
  expense:[{data:expense},{data:{...expense,work:'abc',references:[{...ref,page:6}]}},
   {data:{...expense,type:'Provision',references:[{...ref,page:7}]}}]
 }
}
const {items,n}=insights(view,true)
assert.equal(n.excess,2100)
assert.equal(items[0].delta,1800)
assert.equal(items[0].draft.share,false)
assert.deepEqual(items[0].draft.references,[{...ref,page:1},ref])
assert.deepEqual(insights(view).items[0].links,[])
const reader=insightsPanel(view,{internal:false,edit:false})
assert.match(reader,/Budget nul/)
assert.doesNotMatch(reader,/Interne|PDF|askVariance|Infinity|NaN/)
view.records.question=[{id:'follow',data:{...items[0].draft,title:'Sujet modifié'}}]
assert.equal(insights(view,true).items[0].existing,0)
view.library={restricted:{current:true}}
assert.deepEqual(insights(view,true).items[0].links,[])
view.totals.byCategory=[row('Banque',100,null)]
view.totals.budgets[1]=null
assert.equal(insights(view).n.excess,null)
assert.match(insightsPanel(view,{edit:true,match:{doc:{id:'ledger'},label:'le relevé'}}),/analyzePdf:ledger/)
assert.doesNotMatch(insightsPanel(view,{edit:false}),/dépassement|askVariance|analyzePdf/)
console.log('Analyses · montants, sources, versions, travaux, questions, lecture seule et données manquantes OK')
