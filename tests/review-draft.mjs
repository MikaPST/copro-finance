import assert from 'node:assert/strict'
import {restoreReview} from '../public/assets/review-draft.js'

const rect=[[.1,.2,.4,.7]]
const draft={format:1,count:139,page:138,stamp:{84:'a',120:'b'},followup:[],
 masks:[[84,rect]],frames:[[79,rect]],remaining:[],ignored:[],exceptions:[[120,'identity']],
 removed:[1,79],checked:[25,64,84,120,139]}
const flags=new Map([[84,{code:'attendance',requiresMask:true}],[120,{code:'identity'}]])
const restore=(data={},stamp=draft.stamp,alerts=flags,locked=new Set())=>
 restoreReview({...draft,...data},139,alerts,locked,stamp)
const same=restore()
assert.equal(same.page,138)
assert.deepEqual([...same.checked],draft.checked)
assert.deepEqual(same.masks.get(84),rect)
assert.deepEqual(same.candidates.get(79),rect)
assert.equal(same.exceptions.get(120),'identity')
assert.equal(same.changed,false)
assert(!restore({},draft.stamp,flags,new Set([1])).rejected.has(1))
assert(!restore({masks:[],exceptions:[[84,'attendance']]}).checked.has(84))
const alerts=new Map([...flags,[25,{code:'personal',fixed:true}],[84,{code:'signature',requiresMask:true}]])
const updated=restore({masks:[[25,rect],[84,rect]],followup:[[84,{code:'identity'}]]},{...draft.stamp,25:'d',84:'e'},alerts)
assert(updated.changed&&updated.rejected.has(25)&&!updated.masks.has(25))
assert.deepEqual([...updated.checked],[64,120,139])
assert(updated.remaining.has(84)&&updated.masks.has(84)&&updated.flagged.get(84).requiresMask)
const details=new Map([...flags,[1,{code:'recipient',requiresMask:true,targets:rect}]])
const retry=restore({},{...draft.stamp,1:'nouveau'},details)
assert(!retry.rejected.has(1)&&!retry.checked.has(1)&&retry.changed)
const former=restore({followup:[[1,{code:'recipient',fixed:true}]]})
assert(former.changed&&!former.rejected.has(1)&&former.flagged.get(1).requiresMask)
const prior=restore({followup:[[1,{code:'identity'}]]},{...draft.stamp,1:'nouveau'},details)
assert.deepEqual(prior.flagged.get(1).targets,rect)
assert(restore({},draft.stamp,details).rejected.has(1),'retrait volontaire conservé')
const masked={removed:[],masks:[[1,rect]],checked:[1]}
assert(restore(masked,draft.stamp,details).checked.has(1))
assert(!restore({...masked,masks:[[1,[[.1,.2,.4,.3]]]]},draft.stamp,details).checked.has(1))
for(const w of [{code:'recipient',fixed:true},{code:'signature',other:'recipient'}]){
 const next=restore({followup:[[64,w]]})
 assert(next.flagged.get(64).requiresMask&&!next.flagged.get(64).fixed&&!next.checked.has(64)&&!next.rejected.has(64))
}
const ocr=restore({followup:[[64,{code:'postal'}],[139,{code:'identity'}]]})
assert(ocr.flagged.get(64).fixed&&ocr.rejected.has(64)&&!ocr.checked.has(139))
assert(!restore({exceptions:[]}).checked.has(120))
for(const bad of [{format:2},{count:138},{page:0},{page:140},{removed:[-1]},{checked:[1.1]},
 {masks:[[5,[[0,0,1.1,.2]]]]},{masks:[[5,[]]]},{frames:[[2,[[.8,0,.4,.5]]]]},{followup:[[8,{code:'inconnu'}]]}]){
 assert.throws(()=>restore(bad))
}
console.log('Reprise de 139 pages fictives · vérifications, pages citées, alertes modifiées, protections et brouillons invalides OK')
